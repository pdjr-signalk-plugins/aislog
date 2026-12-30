<?php
/**
 * Plugin Name:       AIS Log Solar Shortcode
 * Plugin URI:        https://github.com/pdjr-miscellaneous/aislog
 * Description:       Implements the [solar url='...'] shortcode to display solar power data from zipped .solar JSON logs.
 * Version:           1.0.0
 * Requires at least: 6.0
 * Requires PHP:      8.0
 * Author:            Paul Reeve
 * License:           GPL-2.0-or-later
 * License URI:       https://gnu.org
 * Text Domain:       aislog-solar-shortcode
 */

namespace PDJR\AisLogSolarShortcode;
use function PDJR\AisLog\render_zipped_json_helper;

defined('ABSPATH') || exit;

/**********************************************************************
 * aislog-solar-shortcode.php (c) 2026 Paul Reeve
 * WordPress plugin implements [solar url='...'] shortcode.
 */

function render_solar_data(array $json): string {
  $retval = "";
  $totalYield = 0;
  $solarCount = 0;

  foreach ($json as $solarId => $solar) {
    if (is_array($solar) && isset($solar['yieldYesterday']['value']) && is_numeric($solar['yieldYesterday']['value'])) {
      $solarCount++;
      $yieldYesterday = ($solar['yieldYesterday']['value'] / 3600000);
      $totalYield += $yieldYesterday;

      $retval .= "<div style='display: flex; flex-direction: row; width: 100%;'>\n";
      $retval .= sprintf("<div style='flex: 0.5;'>Solar controller %s</div>\n", esc_html($solarId));
      $retval .= sprintf("<div style='flex: 0.5;'>%0.2f&nbsp;kWh</div>\n", $yieldYesterday);
      $retval .= "</div>";
    }
  }

  if ($solarCount > 1) {
    $retval .= "<div style='display: flex; flex-direction: row; width: 100%;'>\n";
    $retval .= "<div style='flex: 0.5;'>Total</div>\n";
    $retval .= sprintf("<div style='flex: 0.5;'>%0.2f&nbsp;kWh</div>\n", $totalYield);
    $retval .= "</div>\n";
  }
  return($retval);
}

add_shortcode('solar', function($atts) { return render_zipped_json_helper($atts, 'solar', __NAMESPACE__ . '\render_solar_data'); });
  