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
use function PDJR\AisLog\render_zip_shortcode;

defined('ABSPATH') || exit;

function render_batteries_data(array $json): string {
  $retval="";
 
  foreach ($json as $batteryId => $battery) {
    if (is_array($battery) && isset($battery['capacity']['stateOfCharge']) && is_numeric($battery['capacity']['stateOfCharge'])) {
      $stateOfCharge = $battery['capacity']['stateOfCharge'];
      
      $retval .= "<div style='display: flex; flex-direction: row; width: 100%;'>\n";
      $retval .= sprintf("<div style='flex: 0.5;'>Battery %d</div>\n", $batteryId);
      $retval .= sprintf("<div style='flex: 0.5;'>%d %%</div>\n", $stateOfCharge * 100);
      $retval .= "</div>\n";
    }
  }
  return($retval);
}

add_shortcode('batteries', function($atts) { render_zip_shortcode($atts, 'batteries', __NAMESPACE__ . '\render_batteries_data'); });
