<?php

namespace PDJR\AisLogConsumptionShortcode;

/**********************************************************************
 * aislog-consumption-shortcode.php (c) 2026 Paul Reeve
 * WordPress plugin implements [consumption url='...'] shortcode.
 */


function render_attachment($url) {
  $retval=["", []];
  $retval[0] .= "<div id='aislog-consumption' style='display: flex; flex-direction: column; width: 100%; background: #e0e0e0; margin-top: 20px;'>\n";
  if ($json = json_decode(file_get_contents($url), true)) {
    if ((array_key_exists('totals', $json)) && (array_key_exists('kwh', $battery['totals']))) {
      $retval[0] .= "<div style='display: flex; flex-direction: row; width: 100%;'>";
      $retval[0] .= "<div style='flex: 0.5;'>Power consumption</div>";
	    $retval[0] .= sprintf("<div style='flex: 0.5;'>%0.2f kWh</div>\n", $json['totals']['kwh']);
      $retval[0] .= "</div>";
    }
  }
  $retval[0] .= "</div>";
  return($retval);
}

function shortcode($atts, $content = null) {
  $retval = "";
  if ($atts['url']) {
    $retval = render_attachment($atts['url'])[0];
  }
  return($retval);
}

add_shortcode('consumption', 'PDJR\AisLogConsumptionShortcode\shortcode');

?>
