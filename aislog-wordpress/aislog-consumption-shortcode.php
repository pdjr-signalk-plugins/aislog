<?php
/**
 * Plugin Name:       AIS Log Consumption Shortcode
 * Plugin URI:        https://github.com/pdjr-miscellaneous/aislog
 * Description:       Implements the [consumption url='...'] shortcode to display power consumption data from zipped .solar JSON logs.
 * Version:           1.0.0
 * Requires at least: 6.0
 * Requires PHP:      8.0
 * Author:            Paul Reeve
 * License:           GPL-2.0-or-later
 * License URI:       https://gnu.org
 * Text Domain:       aislog-consumption-shortcode
 */

namespace PDJR\AisLogConsumptionShortcode;
use function PDJR\AisLog\render_zipped_json_helper;

defined('ABSPATH') || exit;

/** render_consumption_data *******************************************
 * array $json  JSON encoded Victron VRM stats API
 */
function render_consumption_data(array $json): string {
  if (isset($json['totals']['kwh']) && is_numeric($json['totals']['kwh'])) {
    $retval = "<div style='display: flex; flex-direction: row; width: 100%;'>\n";
    $retval .= sprintf("<div style='flex: 0.5;'>%s</div>\n", "Power consumption");
    $retval .= sprintf("<div style='flex: 0.5;'>%0.2f kWh</div>\n", $json['totals']['kwh']);
    $retval .= "</div>\n";
  }
  return($retval);
}

add_shortcode('consumption', function($atts) {
  return render_zipped_json_helper($atts, 'consumption', __NAMESPACE__ . '\render_consumption_data');
});
