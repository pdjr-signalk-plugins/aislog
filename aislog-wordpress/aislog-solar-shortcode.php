<?php

namespace PDJR\AisLogSolarShortcode;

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
        if ($totalYield != $yieldYesterday) {
          $retval .= "<div style='display: flex; flex-direction: row; width: 100%;'>\n";
          $retval .= "<div style='flex: 0.5;'>Total</div>\n";
          $retval .= sprintf("<div style='flex: 0.5;'>%0.2f&nbsp;kWh</div>\n", $totalYield);
          $retval .= "</div>\n";
        }
      }
    }
  }
  return($retval);
}

function shortcode($atts, $content = null) {
  $retval = "";

  if (($atts['cookies']??0 == 1) && (isset($_COOKIE['aislogyear'])) && (isset($_COOKIE['aislogmonth']))) {
    $replacement = sprintf("%s%s", $_COOKIE['aislogyear'], ($_COOKIE['aislogmonth'] == '00')?'':$_COOKIE['aislogmonth']);
    $atts['url'] = preg_replace('/\d\d\d\d\d?\d?/', $replacement, $atts['url']);
  }
  
  if (($atts['url']) && (str_starts_with($atts['url'], 'zip://'))) {
    $zipurl = array_shift(explode('#', $atts['url']));
    $zippath = str_replace('zip://', '', $zipurl);
    $zip = new \ZipArchive();
    if ($zip->open($zippath)) {
      $filenames = array(); for ($i = 0; $i < $zip->numFiles; $i++) if (str_ends_with($zip->getNameIndex($i), '.solar')) $filenames[] = $zip->getNameIndex($i);
      for ($i = 0; $i < count($filenames); $i++) {
        $retval .= "<div id='aislog-solar' style='display: flex; flex-direction: column; width: 100%; background: #e0e0e0; margin-top: 20px;'>\n";
        $retval .= render_solar_attachment("{$zipurl}#{$filenames[$i]}")[0];
        $retval .= "</div>\n";
      }
    }
  }
  return($retval);
}

add_shortcode('solar', 'PDJR\AisLogSolarShortcode\shortcode');

?>