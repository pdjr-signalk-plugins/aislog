<?php

namespace PDJR\AisLogBatteriesShortcode;

/**********************************************************************
 * aislog-batteries-shortcode.php (c) 2026 Paul Reeve
 * WordPress plugin implements [batteries url='...'] shortcode.
 */

function render_batteries_attachment($url) {
  $retval=["", []];
  if ($json = json_decode(file_get_contents($url), true)) {
    foreach ($json as $batteryId => $battery) {
      if ((array_key_exists('capacity', $battery)) && (array_key_exists('stateOfCharge', $battery['capacity']))) {
        $retval[0] .= "<div style='display: flex; flex-direction: row; width: 100%;'>\n";
        $retval[0] .= sprintf("<div style='flex: 0.5;'>Battery %d</div>\n", $batteryId);
        $retval[0] .= sprintf("<div style='flex: 0.5;'>%d %%</div>\n", ($battery['capacity']['stateOfCharge']['value'] * 100));
        $retval[0] .= "</div>\n";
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
      $filenames = array(); for ($i = 0; $i < $zip->numFiles; $i++) if (str_ends_with($zip->getNameIndex($i), '.batteries')) $filenames[] = $zip->getNameIndex($i);
      for ($i = 0; $i < count($filenames); $i++) {
        $retval .= "<div id='aislog-batteries' style='display: flex; flex-direction: column; width: 100%; background: #e0e0e0; margin-top: 20px;'>\n";
        $retval .= render_batteries_attachment("{$zipurl}#{$filenames[$i]}")[0];
        $retval .= "</div>\n";
      }
    }
  }
  return($retval);
}

add_shortcode('batteries', 'PDJR\AisLogBatteriesShortcode\shortcode');

?>
