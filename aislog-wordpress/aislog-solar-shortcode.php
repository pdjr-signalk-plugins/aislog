<?php
namespace PDJR\AisLogSolarShortcode;
use ZipArchive;

/**********************************************************************
 * aislog-solar-shortcode.php (c) 2026 Paul Reeve
 * WordPress plugin implements [solar url='...'] shortcode.
 */

function render_solar_attachment($url) {
  $retval = "";
  if ($json = json_decode(file_get_contents($url), true)) {
    $totalYield = 0;
    foreach ($json as $solarId => $solar) {
      if (array_key_exists('yieldYesterday', $solar)) {
        $yieldYesterday = ($solar['yieldYesterday']['value'] / 3600000);
        $totalYield += $yieldYesterday;
        $retval .= "<div style='display: flex; flex-direction: row; width: 100%;'>\n";
        $retval .= "<div style='flex: 0.5;'>Solar controller {$solarId}</div>\n";
        $retval .= sprintf("<div style='flex: 0.5;'>%0.2f&nbsp;kWh</div>\n", $yieldYesterday);
        $retval .= "</div>";
      }
    }
    if ($totalYield != $yieldYesterday) {
      $retval .= "<div style='display: flex; flex-direction: row; width: 100%;'>\n";
      $retval .= "<div style='flex: 0.5;'>Total</div>\n";
      $retval .= sprintf("<div style='flex: 0.5;'>%0.2f&nbsp;kWh</div>\n", $totalYield);
      $retval .= "</div>\n";
    }
  }
  return($retval);
}

function shortcode($atts, $content = null) {
  $retval = "";

   if ((($atts['cookies']??0) == 1) && (isset($_COOKIE['aislogyear'])) && (isset($_COOKIE['aislogmonth']))) {
    $atts['url'] = sprintf("zip://%s%s.zip", $_COOKIE['aislogyear'], ($_COOKIE['aislogmonth'] == '00')?'':$_COOKIE['aislogmonth']);
  }

  if (!empty($atts['url'])) {
    if (str_starts_with($atts['url'], 'zip://')) {
      $zippath = str_replace('zip://', '', explode('#', $atts['url'])[0]);
      if (! str_starts_with($zippath, wp_get_upload_dir()['path'])) $zippath = sprintf("%s/%s", wp_get_upload_dir()['path'], $zippath);
      if (file_exists($zippath)) {
        $zip = new ZipArchive();
        if ($zip->open($zippath) === true) {
          $filenames = array(); for ($i = 0; $i < $zip->numFiles; $i++) if (str_ends_with($zip->getNameIndex($i), '.solar')) $filenames[] = $zip->getNameIndex($i);
          $zip->close();
          for ($i = 0; $i < count($filenames); $i++) {
            $retval .= "<div class='aislog-solar' style='display: flex; flex-direction: column; width: 100%; background: #e0e0e0; margin-top: 20px;'>\n";
            $retval .= render_solar_attachment("zip://{$zippath}#{$filenames[$i]}");
            $retval .= "</div>\n";
          }
        }
      } else $retval = "missing zip file";
    } else $retval = "malformed url";
  } else $retval = "malformed shortcode";
  return($retval);
}

add_shortcode('solar', __NAMESPACE__ . '\shortcode');

?>
