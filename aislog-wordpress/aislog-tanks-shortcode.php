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
          $currentLevel = ($tank['currentLevel']['value'] * 100);
          $background = ($currentLevel < 0.1)?'#e00000':(($currentLevel < 0.2)?'#e0e000':'#e0e0e0)';
          $retval .= "<div style='display: flex; flex-direction: row; width: 100%;'>\n";
          $retval .= "<div style='flex: 0.5;'>Tank {$tankid} ({$tanktype})</div>\n";
          $retval .= sprintf("<div style='flex: 0.5;'>%d %%</div>\n", $currentLevel);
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
      $filenames = array(); for ($i = 0; $i < $zip->numFiles; $i++) if (str_ends_with($zip->getNameIndex($i), '.tanks')) $filenames[] = $zip->getNameIndex($i);
      for ($i = 0; $i < count($filenames); $i++) {
        $retval .= "<div id='aislog-tanks' style='display: flex; flex-direction: column; width: 100%; background: #e0e0e0; margin-top: 20px;'>\n";
        $retval .= render_tanks_attachment("{$zipurl}#{$filenames[$i]}");
        $retval .= "</div>\n";
      }
    }
  }
  return($retval);
}

add_shortcode('tanks', 'PDJR\AisLogTanksShortcode\shortcode');

?>
