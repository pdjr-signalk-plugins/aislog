<?php
namespace PDJR\AisLogConsumptionShortcode;
use ZipArchive;

/**********************************************************************
 * aislog-consumption-shortcode.php (c) 2026 Paul Reeve
 * WordPress plugin implements [consumption url='...'] shortcode.
 */

function render_consumption_attachment($url) {
  $retval="";
  if ($json = json_decode(file_get_contents($url), true)) {
    if ((array_key_exists('totals', $json)) && (array_key_exists('kwh', $json['totals']))) {
      $retval .= "<div style='display: flex; flex-direction: row; width: 100%;'>\n";
      $retval .= sprintf("<div style='flex: 0.5;'>%s</div>\n", "Power consumption");
	    $retval .= sprintf("<div style='flex: 0.5;'>%0.2f kWh</div>\n", $json['totals']['kwh']);
      $retval .= "</div>\n";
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
          $filenames = array(); for ($i = 0; $i < $zip->numFiles; $i++) if (str_ends_with($zip->getNameIndex($i), '.consumption')) $filenames[] = $zip->getNameIndex($i);
          for ($i = 0; $i < count($filenames); $i++) {
            $retval .= "<div id='aislog-consumption' style='display: flex; flex-direction: column; width: 100%; background: #e0e0e0; margin-top: 20px;'>\n";
            $retval .= render_consumption_attachment("zip://{$zippath}#{$filenames[$i]}");
            $retval .= "</div>\n";
          }
        }
      } else $retval = "missing zip file";
    } else $retval = "malformed url";
  } else $retval = "Malformed shortcode";
  return($retval);
}

add_shortcode('consumption', 'PDJR\AisLogConsumptionShortcode\shortcode');

?>
