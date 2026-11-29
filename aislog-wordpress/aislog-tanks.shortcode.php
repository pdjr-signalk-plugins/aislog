<?php

namespace PDJR\AisLogTanksShortcode;

/**********************************************************************
 * aislog-tanks-shortcode.php (c) 2026 Paul Reeve
 * WordPress plugin implements [tanks url='...'] shortcode.
 */

function render_tanks_attachment($url) {
  $retval="";
  if ($json = json_decode(file_get_contents($url), true)) {
    foreach ($json as $tanktype => $tankids) {
      foreach ($tankids as $tankid => $tank) {
        if (array_key_exists('currentLevel', $tank)) {
          $retval .= "<div style='display: flex; flex-direction: row; width: 100%;'>\n";
          $retval .= "<div style='flex: 0.5;'>Tank {$tankid} ({$tanktype})</div>\n";
          $retval .= sprintf("<div style='flex: 0.5;'>%d %%</div>\n", ($tank['currentLevel']['value'] * 100));
          $retval .= "</div>\n";
        }
      }
    }
  }
  return($retval);
}

function shortcode($atts, $content = null) {
  $retval = "<div id='aislog-tanks' style='display: flex; flex-direction: column; width: 100%; background: #e0e0e0; margin-top: 20px;'>\n";
  if ($atts['url']) $retval .= render_tanks_attachment($atts['url']);
  $retval .= "</div>";
  return($retval);
}

add_shortcode('tanks', 'PDJR\AisLogTanksShortcode\shortcode');

?>
