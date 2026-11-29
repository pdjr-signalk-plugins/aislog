<?php

namespace PDJR\AisLogBatteriesShortcode;

/**********************************************************************
 * aislog-batteries-shortcode.php (c) 2026 Paul Reeve
 * WordPress plugin implements [batteries url='...'] shortcode.
 */

function render_attachment($url) {
  $retval=["", []];
  if ($json = json_decode(file_get_contents($url), true)) {
    foreach ($json as $batteryId => $battery) {
      if ((array_key_exists('capacity', $battery)) && (array_key_exists('stateOfCharge', $battery['capacity']))) {
        $retval[0] .= "<div style='display: flex; flex-direction: row; width: 100%;'>\n";
        $retval[0] .= sprintf("<div style='flex: 0.5;'>Battery %d</div>\n", $batteryId);
	      $retval[0] .= sprintf("<div style='flex: 0.5;'>%d %</div>\n", $battery['capacity']['stateOfCharge']['value'] * 100);
        $retval[0] .= "</div>\n";
      }
    }
  }
  return($retval);
}

function shortcode($atts, $content = null) {
  $retval = "<div id='aislog-batteries' style='display: flex; flex-direction: column; width: 100%; background: #e0e0e0; margin-top: 20px;'>\n";
  if ($atts['url']) $retval .= render_attachment($atts['url'])[0];
  $retval .= "</div>\n";
  return($retval);
}

add_shortcode('batteries', 'PDJR\AisLogBatteriesShortcode\shortcode');

?>
