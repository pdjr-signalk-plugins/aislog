<?php

namespace PDJR\AisLogMakelogShortcode;
use ZipArchive;

function make_temp_dir($dir=NULL, $prefix=NULL) {
  $template = "{$prefix}XXXXXX";
  if (($dir) && (is_dir($dir))) {
    $tmpdir = "--tmpdir=$dir";
  } else {
    $tmpdir = '--tmpdir=' . sys_get_temp_dir();
  }
  return(exec("mktemp -d $tmpdir $template"));
}

function shortcode($atts, $content = null) {
  $retval = "";

  if (($atts['cookies']??0 == 1) && (isset($_COOKIE['aislogyear'])) && (isset($_COOKIE['aislogmonth']))) {
    $atts['name'] = sprintf("%s%s", $_COOKIE['aislogyear'], ($_COOKIE['aislogmonth'] == '00')?'':$_COOKIE['aislogmonth']);
  }

  if ((strlen($atts['name']) == 4) || (strlen($atts['name']) == 6)) {
    $wildcard = $atts['name']; while (strlen($wildcard) < 8) $wildcard .= '?';
    $glob = sprintf("%s/%s.zip", wp_get_upload_dir()['path'], $wildcard);
    $zipfile = sprintf("%s/%s.zip", wp_get_upload_dir()['path'], $atts['name']);
    $tmpdir = make_temp_dir();

    if (is_dir($tmpdir)) {
      $zip = new ZipArchive();
      unlink($zipfile);
      if ($zip->open($zipfile, ZipArchive::CREATE)) {
        foreach (glob($glob) as $filepath) {
          $filezip = new ZipArchive();
	  if ($filezip->open($filepath)) {
	    $aisnames = array();
            for ($i = 0; $i < $filezip->numFiles; $i++) {
              $filename = $filezip->getNameIndex($i);
	      if (str_ends_with($filename, '.ais')) $aisnames[] = $filename;
	    }
	    $filezip->extractTo($tmpdir, $aisnames);
	    $filezip->close();
	  }
        }
        $zip->addGlob("{$tmpdir}/*", 0, array('remove_all_path' => TRUE));
        $zip->close();
      } else {
	      print_r($zip);
      }
    }      
  }
  return($retval);
}

add_shortcode('makelog', 'PDJR\AisLogMakelogShortcode\shortcode');

?>
