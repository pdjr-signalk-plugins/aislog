<?php
/**
 * Plugin Name:       AIS Log MakeLog Shortcode
 * Plugin URI:        https://github.com/pdjr-miscellaneous/aislog
 * Description:       Implements the [makelog url='...'] shortcode to construct month and year logs.
 * Version:           1.0.0
 * Requires at least: 6.0
 * Requires PHP:      8.0
 * Author:            Paul Reeve
 * License:           GPL-2.0-or-later
 * License URI:       https://gnu.org
 * Text Domain:       aislog-makelog-shortcode
 */

namespace PDJR\AisLogMakelogShortcode;
use ZipArchive;

defined('ABSPATH') || exit;

/** make_temp_dir *****************************************************
 * string $dir    directory in which to create
 * string $prefix directory name prefix
 */
function make_temp_dir(?string $dir=NULL, ?string $prefix=NULL): string|false {
  $template = escapeshellarg("{$prefix}XXXXXX");
  if (($dir) && (is_dir($dir))) {
    $tmpdir = '--tmpdir=' . escapeshellarg($dir);
  } else {
    $tmpdir = '--tmpdir=' . escapeshellarg(sys_get_temp_dir());
  }
  return exec("mktemp -d $tmpdir $template");
}

function make_log(array $atts): string {
  $retval = "";
  $atts = shortcode_atts(['cookies' => 0, 'name' => ''], $atts, 'makelog');

  if ((int) ($atts['cookies']??0) === 1) {
    if (isset($_COOKIE['aislogyear'], $_COOKIE['aislogmonth']) && preg_match('/^\d{4}\z/', $_COOKIE['aislogyear']) && preg_match('/^\d{2}\z/', $_COOKIE['aislogmonth'])) {
      $atts['name'] = sprintf("%s%s", $_COOKIE['aislogyear'], ($_COOKIE['aislogmonth'] == '00')?'':$_COOKIE['aislogmonth']);
    }
  }

  $name = basename($atts['name']);
  if ($name === '') return "cannot create a usable archive name";

  $wildcard = str_pad($name, 8, '?');
  $glob = sprintf("%s/%s.zip", wp_get_upload_dir()['path'], $wildcard);

  $zipfile = sprintf("%s/%s.zip", wp_get_upload_dir()['path'], $name);
  if (file_exists($zipfile)) unlink($zipfile);
  
  $tmpdir = make_temp_dir();
  if (!$tmpdir || !is_dir($tmpdir)) return "error creating temp directory";

  $zip = new ZipArchive();
  if ($zip->open($zipfile, ZipArchive::CREATE)) {
    foreach (glob($glob) as $filepath) {
      $dayzip = new ZipArchive();
	    if ($dayzip->open($filepath)) {
	      $aisnames = array();
        for ($i = 0; $i < $dayzip->numFiles; $i++) {
          $filename = $dayzip->getNameIndex($i);
	        if (str_ends_with($filename, '.ais')) $aisnames[] = $filename;
	      }
	      $dayzip->extractTo($tmpdir, $aisnames);
	      $dayzip->close();
	    }
    }
    $zip->addGlob("{$tmpdir}/*", 0, array('remove_all_path' => TRUE));
    $zip->close();
  }
  
  array_map('unlink', glob("{$tmpdir}/*"));
  rmdir($tmpdir);

  return($retval);
}

add_shortcode('makelog', __NAMESPACE__ . '\make_log');
