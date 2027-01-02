<?php
/**
 * Plugin Name:       AIS Log Placenames Shortcode
 * Plugin URI:        https://github.com/pdjr-miscellaneous/aislog
 * Description:       Implements the [placenames url='...'] shortcode to display start and stop locations represented by zipped .ais AIS logs.
 * Version:           1.0.0
 * Requires at least: 6.0
 * Requires PHP:      8.0
 * Author:            Paul Reeve
 * License:           GPL-2.0-or-later
 * License URI:       https://gnu.org
 * Text Domain:       aislog-placenames-shortcode
 */

namespace PDJR\AisLogPlacenamesShortcode;
use function PDJR\AisLog\render_zipped_ais_helper;
use ZipArchive;

defined('ABSPATH') || exit;

// Address of the OpenStreetMap reverse lookup service.
$nominatum_url = 'https://nominatim.openstreetmap.org/reverse';
// Address properties in the order in which they should be returned.
$nominatum_address_properties = array('hamlet', 'village', 'town', 'suburb', 'city_district', 'municipality', 'city');

/** nominatum_query ***************************************************
 * array $position   as [latitude, longitude]
 */
function nominatum_query(array $position): string {
  global $nominatum_url, $nominatum_address_properties;
  $retval = null;
  $url = sprintf("%s?format=json&lat=%f&lon=%f", $nominatum_url, $position[0], $position[1]);
  $context = stream_context_create([ "http" => [ "method" => "GET", "header" => "User-Agent: aislog (aislog-user@pdjr.eu)\r\n" ] ]);

  $json_text = file_get_contents($url, false, $context);
  if ($json_text != null) {
    $json = json_decode($json_text);
    if ($json != null) {
      $address = $json->{'address'};
      if ($address != null) {
        foreach($nominatum_address_properties as $selector) {
          if (property_exists($address, $selector)) {
            $retval = $address->{$selector}; if (strlen($retval) < 2) $retval = null;
            if ($retval != null) break;
          }
        }
      }    }
  }
  return($retval);
}

/** get_start_place ***************************************************
 * array $log     JSON encoded AIS log as $log[day][position]
 * string $scope  the time interval of $log 'day', 'month' or 'year'
 */
function get_start_place(array $log): string {
  $retval = false;
  $moored_log = array_values(array_filter($log, function($log_item) { return($log_item['ais']['status']['value'] == 5); }));
  if (count($moored_log) > 0) $retval = nominatum_query([$moored_log[0]['ais']['lat']['value'], $moored_log[0]['ais']['lon']['value']]);
  return($retval);
}

/** get_stop_place ****************************************************
 * array $log     JSON encoded AIS log as $log[day][position]
 * string $scope  the time interval of $log 'day', 'month' or 'year'
 */
function get_stop_place(array $log): string {
  $retval = false;
  $moored_log = array_values(array_filter($log, function($log_item) { return($log_item['ais']['status']['value'] == 5); }));
  if (count($moored_log) > 0) $retval = nominatum_query([$moored_log[count($moored_log)-1]['ais']['lat']['value'], $moored_log[count($moored_log)-1]['ais']['lon']['value']]);
  return($retval);
}

/** render_placenames *************************************************
 * array $log     JSON encoded AIS log as $log[day][position]
 * string $scope  the time interval of $log 'day', 'month' or 'year'
 * $zip           the zipped object from which $log derives
 */
function render_placenames(array $json, string $scope, $zip): string {
  $retval = "";
  $start = $stop = "";

  //$post = get_post(get_the_ID(), ARRAY_A);
  //$post['post_content'] = preg_replace('/<span hidden id="start\-location">.*<\/span>\n/', "", $post['post_content']);
  //$post['post_content'] = preg_replace('/<span hidden id="stop\-location">.*<\/span>\n/', "", $post['post_content']);
  //wp_update_post($post);

  if (($start = $zip->getFromName('start.txt')) === false) {
    if (count($json) > 0) {
      $start = get_start_place($json[0]);
      if (count($json) == 1) {
        if (count($json[0]) > 1) $stop = get_stop_place($json[0]);
      } else {
        $stop = get_stop_place($json[count($json)-1]);
      }
      if ($start) $zip->addFromString('start.txt', $start);
      if ($stop) $zip->addFromString('stop.txt', $stop);
    }
  } else {
    $stop = $zip->getFromName('stop.txt');
  }

  if ($start) $retval = $start;
  if ($stop) $retval .= " to {$stop}";

  return($retval); 
}

add_shortcode('placenames', function($atts) {
  return render_zipped_ais_helper($atts, 'ais', __NAMESPACE__ . '\render_placenames');
});
