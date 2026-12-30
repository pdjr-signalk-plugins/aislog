<?php
/**
 * Plugin Name:       AIS Log Solar Shortcode
 * Plugin URI:        https://github.com/pdjr-miscellaneous/aislog
 * Description:       Implements the [solar url='...'] shortcode to display solar power data from zipped .solar JSON logs.
 * Version:           1.0.0
 * Requires at least: 6.0
 * Requires PHP:      8.0
 * Author:            Paul Reeve
 * License:           GPL-2.0-or-later
 * License URI:       https://gnu.org
 * Text Domain:       aislog-solar-shortcode
 */

namespace PDJR\AisLogSolarShortcode;
use ZipArchive;

defined('ABSPATH') || exit;

/**********************************************************************
 * aislog-solar-shortcode.php (c) 2026 Paul Reeve
 * WordPress plugin implements [solar url='...'] shortcode.
 */

function render_solar_attachment($url) {
  $retval = "";

  if (($contents = file_get_contents($url)) !== false) {
    $json = json_decode($contents, true);
    if (is_array($json)) {
      $yieldYesterday = 0;
      $totalYield = 0;
      $solarCount = 0;
      foreach ($json as $solarId => $solar) {
        if (isset($solar['yieldYesterday']['value']) && is_numeric($solar['yieldYesterday']['value'])) {
          $solarCount++;
          $yieldYesterday = ($solar['yieldYesterday']['value'] / 3600000);
          $totalYield += $yieldYesterday;
          $retval .= "<div style='display: flex; flex-direction: row; width: 100%;'>\n";
          $retval .= sprintf("<div style='flex: 0.5;'>Solar controller %s</div>\n", esc_html($solarId));
          $retval .= sprintf("<div style='flex: 0.5;'>%0.2f&nbsp;kWh</div>\n", $yieldYesterday);
          $retval .= "</div>";
        }
      }
      if ($solarCount > 1) {
        $retval .= "<div style='display: flex; flex-direction: row; width: 100%;'>\n";
        $retval .= "<div style='flex: 0.5;'>Total</div>\n";
        $retval .= sprintf("<div style='flex: 0.5;'>%0.2f&nbsp;kWh</div>\n", $totalYield);
        $retval .= "</div>\n";
      }
    }
  }
  return($retval);
}

function shortcode($atts, $content = null) {
  $atts = shortcode_atts(array('url' => '', 'cookies' => 0), $atts, 'solar');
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
          $filenames = array(); for ($i = 0; $i < $zip->numFiles; $i++) if (str_ends_with($zip->getNameIndex($i), '.solar')) $filenames[] = $zip->getNameIndex($i);
          $zip->close();
          foreach ($filenames as $filename) {
            $retval .= "<div class='aislog-solar' style='display: flex; flex-direction: column; width: 100%; background: #e0e0e0; margin-top: 20px;'>\n";
            $retval .= render_solar_attachment("zip://{$zippath}#{$filename}");
            $retval .= "</div>\n";
          }
        }
      } else $retval = "missing zip file";
    } else $retval = "malformed url";
  } else $retval = "malformed shortcode";
  return($retval);
}

add_shortcode('solar', __NAMESPACE__ . '\shortcode');
