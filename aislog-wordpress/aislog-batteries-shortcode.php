<?php
/**
 * Plugin Name:       AIS Log Batteries Shortcode
 * Plugin URI:        https://github.com/pdjr-miscellaneous/aislog
 * Description:       Implements the [batteries url='...'] shortcode to display battery data from zipped .batteries JSON logs.
 * Version:           1.0.0
 * Requires at least: 6.0
 * Requires PHP:      8.0
 * Author:            Paul Reeve
 * License:           GPL-2.0-or-later
 * License URI:       https://gnu.org
 * Text Domain:       aislog-batteries-shortcode
 */

namespace PDJR\AisLogBatteriesShortcode;
use function PDJR\AisLog\render_zipped_json_helper;

defined('ABSPATH') || exit;

/** render_batteries_data *********************************************
 * array $json  JSON encoded data from Signal K electrical/batteries API
 */
function render_batteries_data(array $json): string {
  $retval = "";

  $batteries = isset($json['capacity']) ? [0 => $json] : $json;

  foreach ($batteries as $batteryId => $battery) {
    if (isset($battery['capacity']['stateOfCharge']['value']) && is_numeric($battery['capacity']['stateOfCharge']['value'])) {
      $safeId = htmlspecialchars((string) $batteryId, ENT_QUOTES, 'UTF-8');
      $soc = $battery['capacity']['stateOfCharge']['value'];

      $retval .= "<div style='display: flex; flex-direction: row; width: 100%;'>\n";
      $retval .= sprintf("<div style='flex: 0.5;'>Battery %s</div>\n", $safeId);
      $retval .= sprintf("<div style='flex: 0.5;'>%d %%</div>\n", round((float) $soc * 100));
      $retval .= "</div>\n";
    }
  }
  return $retval;
}

add_shortcode('batteries', function($atts) {
  return render_zipped_json_helper($atts, 'batteries', __NAMESPACE__ . '\render_batteries_data');
});
