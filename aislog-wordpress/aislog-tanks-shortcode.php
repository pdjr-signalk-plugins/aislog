<?php
/**
 * Plugin Name:       AIS Log Tanks Shortcode
 * Plugin URI:        https://github.com/pdjr-miscellaneous/aislog
 * Description:       Implements the [tanks url='...'] shortcode to display tank level data from zipped .tanks JSON logs.
 * Version:           1.0.0
 * Requires at least: 6.0
 * Requires PHP:      8.0
 * Author:            Paul Reeve
 * License:           GPL-2.0-or-later
 * License URI:       https://gnu.org
 * Text Domain:       aislog-tanks-shortcode
 */

namespace PDJR\AisLogTanksShortcode;
use function PDJR\AisLog\render_zipped_json_helper;

defined('ABSPATH') || exit;

/** render_tanks_data *************************************************
 * array $json  JSON encoded data from Signal K tanks API
 */
function render_tanks_data(array $json): string {
  $retval = "";

  foreach ($json as $tanktype => $tankids) {
	  if (is_array($tankids)) {
      foreach ($tankids as $tankid => $tank) {
        if (isset($tank['currentLevel']['value']) && is_numeric($tank['currentLevel']['value'])) {
          $currentLevel = ($tank['currentLevel']['value'] * 100);

          $retval .= "<div style='display: flex; flex-direction: row; width: 100%;'>\n";
          $retval .= sprintf("<div style='flex: 0.5;'>Tank %s (%s)</div>\n", esc_html($tankid), esc_html($tanktype));
          $retval .= sprintf("<div style='flex: 0.5;'>%d %%</div>\n", $currentLevel);
          $retval .= "</div>\n";
        }
      }
    }
  }
  return $retval;
}

add_shortcode('tanks', function($atts) {
  return render_zipped_json_helper($atts, 'tanks', __NAMESPACE__ . '\render_tanks_data');
});
