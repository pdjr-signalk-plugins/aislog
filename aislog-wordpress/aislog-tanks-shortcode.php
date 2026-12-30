<?php
/**
 * Plugin Name:       AIS Log Tanks Shortcode
 * Plugin URI:        https://github.com/pdjr-miscellaneous/aislog
 * Description:       Implements the [tanks url='...'] shortcode to display tank level data from zipped .tanks JSON logs.
 * Version:           1.0.0
 * Requires at least: 6.0
 * Requires PHP:      8.0
 * Author:            Paul Reeve
 * License:           GPL-2.0-or-later
 * License URI:       https://gnu.org
 * Text Domain:       aislog-tanks-shortcode
 */

namespace PDJR\AisLogTanksShortcode;
use ZipArchive;

defined('ABSPATH') || exit;

function render_tanks_attachment($url) {
  $retval = "";

  if (($contents = file_get_contents($url)) !== false) {
    if ($json = json_decode($contents, true)) {
      foreach ($json as $tanktype => $tankids) {
	      if (is_array($tankids)) {
          foreach ($tankids as $tankid => $tank) {
            if (is_set($tank['currentLevel']['value'])) {
              $currentLevel = ($tank['currentLevel']['value'] * 100);
              $retval .= "<div style='display: flex; flex-direction: row; width: 100%;'>\n";
              $retval .= sprintf("<div style='flex: 0.5;'>Tank %s (%s)</div>\n", esc_html($tankid), esc_html($tanktype));
              $retval .= sprintf("<div style='flex: 0.5;'>%d %%</div>\n", $currentLevel);
              $retval .= "</div>\n";
            }
          }
        }
      }
    }
  }
  return $retval;
}

function shortcode($atts, $content = null) {
  $atts = shortcode_atts(array('url' => '', 'cookies' => 0), $atts, 'tanks');
  $retval = "";

  if ($atts['cookies'] == 1) {
    if (isset($_COOKIE['aislogyear']) && preg_match('/^\d\d\d\d\z/', $_COOKIE['aislogyear'])) {
      if (isset($_COOKIE['aislogmonth']) && preg_match('/^\d\d\z/', $_COOKIE['aislogmonth'])) {
        $atts['url'] = sprintf("zip://%s%s.zip", $_COOKIE['aislogyear'], ($_COOKIE['aislogmonth'] == '00')?'':$_COOKIE['aislogmonth']);
      }
    }
  }

  if (!empty($atts['url']) && str_starts_with($atts['url'], 'zip://')) {
    if (($upload_dir = realpath(wp_get_upload_dir()['path'])) !== false) {
      $raw_path = str_replace('zip://', '', explode('#', $atts['url'])[0]);
      if (!str_starts_with($raw_path, $upload_dir . DIRECTORY_SEPARATOR)) $raw_path = sprintf("%s/%s", $upload_dir, ltrim($raw_path, '/'));
      $zippath = realpath($raw_path);
      if ($zippath !== false && str_starts_with($zippath, $upload_dir . DIRECTORY_SEPARATOR)) {
        $zip = new ZipArchive();
        if ($zip->open($zippath) === true) {
          $filenames = array(); for ($i = 0; $i < $zip->numFiles; $i++) if (str_ends_with($zip->getNameIndex($i), '.tanks')) $filenames[] = $zip->getNameIndex($i);
          $zip->close();
          foreach ($filenames as $filename) {
            $retval .= "<div class='aislog-tanks' style='display: flex; flex-direction: column; width: 100%; background: #e0e0e0; margin-top: 20px;'>\n";
            $retval .= render_tanks_attachment("zip://{$zippath}#{$filename}");
            $retval .= "</div>\n";
          }
        }
      } else $retval = "missing zip file";
    } else $retval = "malformed url";
  } else $retval = "malformed shortcode";
  return $retval;
}

add_shortcode('tanks', __NAMESPACE__ . '\shortcode');
