<?php
namespace PDJR\AisLogTanksShortcode;
use ZipArchive;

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
    $atts['url'] = sprintf("zip://%4s%2s.zip", $_COOKIE('aislogyear'), $_COOKIE('aislogmonth'));
  }

  if ($atts['url']) {
    if (str_starts_with($atts['url'], 'zip://')) {
      $atts['url'] = array_shift(explode('#', $atts['url']));
      $zippath = str_replace('zip://', '', $atts['url']);
      if (! str_starts_with($zippath, wp_get_upload_dir()['path'])) $zippath = sprintf("%s/%s", wp_get_upload_dir()['path'], $zippath);
      if (file_exists($zippath)) {
        $zip = new ZipArchive();
        if ($zip->open($zippath)) {
          $filenames = array(); for ($i = 0; $i < $zip->numFiles; $i++) if (str_ends_with($zip->getNameIndex($i), '.tanks')) $filenames[] = $zip->getNameIndex($i);
          for ($i = 0; $i < count($filenames); $i++) {
            $retval .= "<div id='aislog-tanks' style='display: flex; flex-direction: column; width: 100%; background: #e0e0e0; margin-top: 20px;'>\n";
            $retval .= render_tanks_attachment("zip://{$zippath}#{$filenames[$i]}");
            $retval .= "</div>\n";
          }
          $zip->close();
        }
      } else $retval = "missing zip file";
    } else $retval = "malformed url";
  } else $retval = "Malformed shortcode";
  return($retval);
}

add_shortcode('tanks', 'PDJR\AisLogTanksShortcode\shortcode');

?>
