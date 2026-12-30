<?php
namespace PDJR\AisLogBatteriesShortcode;
use ZipArchive;

/**********************************************************************
 * aislog-batteries-shortcode.php (c) 2026 Paul Reeve
 * WordPress plugin implements [batteries url='...'] shortcode.
 */

function render_batteries_attachment($url) {
  $retval="";
  if ($json = json_decode(file_get_contents($url), true)) {
    foreach ($json as $batteryId => $battery) {
      if ((array_key_exists('capacity', $battery)) && (array_key_exists('stateOfCharge', $battery['capacity']))) {
        $retval .= "<div style='display: flex; flex-direction: row; width: 100%;'>\n";
        $retval .= sprintf("<div style='flex: 0.5;'>Battery %d</div>\n", $batteryId);
        $retval .= sprintf("<div style='flex: 0.5;'>%d %%</div>\n", ($battery['capacity']['stateOfCharge']['value'] * 100));
        $retval .= "</div>\n";
      }
    }
  }
  return($retval);
}

function shortcode($atts, $content = null) {
  $retval = "";

  if ((($atts['cookies']??0) == 1) && (isset($_COOKIE['aislogyear'])) && (isset($_COOKIE['aislogmonth']))) {
    $atts['url'] = sprintf("zip://%4s%2s.zip", $_COOKIE['aislogyear'], ($_COOKIE['aislogmonth'] == '00')?'':$_COOKIE['aislogmonth']);
  }

  if (!empty($atts['url'])) {
    if (str_starts_with($atts['url'], 'zip://')) {
      $zippath = str_replace('zip://', '', explode('#', $atts['url'])[0]);
      if (! str_starts_with($zippath, wp_get_upload_dir()['path'])) $zippath = sprintf("%s/%s", wp_get_upload_dir()['path'], $zippath);
      if (file_exists($zippath)) {
        $zip = new ZipArchive();
        if ($zip->open($zippath) === true) {
          $filenames = array(); for ($i = 0; $i < $zip->numFiles; $i++) if (str_ends_with($zip->getNameIndex($i), '.batteries')) $filenames[] = $zip->getNameIndex($i);
          for ($i = 0; $i < count($filenames); $i++) {
            $retval .= "<div id='aislog-batteries' style='display: flex; flex-direction: column; width: 100%; background: #e0e0e0; margin-top: 20px;'>\n";
            $retval .= render_batteries_attachment("zip://{$zippath}#{$filenames[$i]}");
            $retval .= "</div>\n";
          }
	  $zip->close();
	}
      } else $retval = "missing zip file";
    } else $retval = "malformed url";
  } else $retval = "malformed shortcode";
  return($retval);
}

add_shortcode('batteries', __NAMESPACE__ . '\shortcode');

?>
