<?php
namespace PDJR\AisLogPlacenamesShortcode;
use ZipArchive;

/**********************************************************************
 * aislog-placenames-shortcode.php (c) 2026 Paul Reeve
 * WordPress plugin implements [placenames url='...'] shortcode.
 * 
 * If the current post has no placename tags, then names of the start
 * and stop locations recorded in the log specified by <url> are
 * recovered using OpenStreetMap's nominatum reverse lookup service
 * and the recovered values are added to the post's tag collection.
 *
 * Start and stop placenames are recover from the post tags and
 * rendered as an <h2> heading.
 *
 * The plugin goes on to render any start and stop locationsRenders AIS log data as a collection of Leaflet shortcodes showing
 * vessel position and movement. The following CSS tweaks were
 * needed in the wordpress theme css.
 *
 * .leaflet-container *,
 * .leaflet-container *::before,
 * .leaflet-container *::after {
 *   box-sizing: content-box !important;
 * }
 * 
 * .leaflet-container img:not(.leaflet-marker-icon):not(.leaflet-marker-shadow),
 * .leaflet-container svg,
 * .leaflet-container .leaflet-tile {
 *   max-width: none !important;
 *   max-height: none !important;
 *   padding: 0 !important;
 *   margin: 0 !important;
 * }
 * 
 * .leaflet-container .leaflet-marker-icon,
 * .leaflet-container .leaflet-marker-shadow {
 *   max-width: none !important;
 *   max-height: none !important;
 *   padding: 0 !important;
 * }
 */

// Address of the OpenStreetMap reverse lookup service.
$nominatum_url = 'https://nominatim.openstreetmap.org/reverse?';
// Address properties in the order in which they should be returned.
$nominatum_address_properties = array('hamlet', 'village', 'town', 'suburb', 'city_district', 'municipality', 'city');
// AIS position report properties that should not be displayed.
$ais_decoder_overrides = array('timestamp' => null,'type' => null, 'repeat' => null, 'mmsi' => null, 'accuracy' => null);

class SimpleAisDecoder {

  /********************************************************************
   * Decodes the specified AIS log $file containing lines of the form
   *
   *   "timestamp !AIVDM-message"
   *
   * into an array of the form:
   *
   *   [
   *     'timestamp' => timestamp,
   *     'ais' => [
   *       string => [
   *         'value' => number,
   *         'units' => string
   *       ]
   *     ]
   *   ]
   *
   * where array is an associative array containing the fields of the
   * !AIVDM-message filtered by values passed in $overides.
   *
   * $overrides is an associative array.
   *
   * @param file - name of the AIS log file to be decoded.
   * @param overrides - an array of the form [ 'key' => 'value', ... ].
   * @return - [ 'timestamp' => timestamp, 'ais' => array, ... ]
    */
  public static function decode_file(string $file, $overrides = []) {
    $retval = array();
    if (($fn = fopen($file, "r")) !== false) {
      while (($line = fgets($fn)) !== false) {
        $timestamp = trim(strstr($line, ' ', true));
        $msg = trim(strstr($line, ' '));
        if (str_starts_with($msg, '!AIVDM,')) {
          if ($decoded_msg = SimpleAisDecoder::decode($msg, $overrides)) {
            $retval[] = array('timestamp' => $timestamp, 'ais' => $decoded_msg);
          } else {
            DebugEcho(">>> error decoding {$msg}");
          }
        } else {
          DebugEcho(">>> ignoring non AIS log message ({$line})");
        }
      }
      fclose($fn);
    } else {
      DebugEcho(">>> error opening {$file}");
    }
    return($retval);
  }

  public static function decode(string $nmea, $overrides = []): ?array {
    $retval = false;
    // Strip checksum and split fields
    $clean = explode('*', trim($nmea))[0];
    $parts = explode(',', $clean);

    if (count($parts) < 7 || !in_array($parts[0], ['!AIVDM', '!AIVDO'], true)) {
      return null;
    }

    // Multi-part messages (e.g., Type 5) require buffering payloads before decoding
    if ((int)$parts[1] > 1) {
      return ['error' => 'Multi-part message requires payload concatenation'];
    }

    $payload = $parts[5];
    $fillBits = (int)$parts[6];
    $bitString = self::payloadToBits($payload, $fillBits);

    $messageType = bindec(substr($bitString, 0, 6));

    // Decode Class A Position Reports (Types 1, 2, 3)
    if (in_array($messageType, [1, 2, 3], true)) {
      $retval = array();
      $retval['accuracy'] = array('value' => bindec(substr($bitString, 60, 1)), 'units' => '');
      $retval['cog'] = array('value' => bindec(substr($bitString, 116, 12)) / 10.0, 'units' => 'deg'); // Degrees
      $retval['heading'] = array('value' => bindec(substr($bitString, 128, 9)), 'units' => 'deg');
      $retval['lat'] = array('value' => round(self::signedInt(substr($bitString, 89, 27)) / 600000.0, 4), 'units' => 'deg');
      $retval['lon'] = array('value' => round(self::signedInt(substr($bitString, 61, 28)) / 600000.0, 4), 'units' => 'deg');
      $retval['mmsi'] = array('value' => bindec(substr($bitString, 8, 30)), 'units' => '');
      $retval['repeat'] = array('value' => bindec(substr($bitString, 6, 2)), 'units' => '');
      $retval['rot'] = array('value' => round(pow((self::signedInt(substr($bitString, 42, 8)) / 4.733), 2) * ((self::signedInt(substr($bitString,42,8)) < 0)?-1:1), 2), 'units' => 'deg/min');
      $retval['smi'] = array('value' => bindec(substr($bitString, 143, 2)), 'units' => '');
      $retval['sog'] = array('value' => (bindec(substr($bitString, 50, 10)) / 10.0) * 1.852, 'units' => 'kph'); // KPH
      $retval['status'] = array('value' => bindec(substr($bitString, 38, 4)), 'units' => '');
      $retval['timestamp'] = array('value' => bindec(substr($bitString, 137, 6)), 'units' => '');
      $retval['type'] = array('value' => $messageType, 'units' => '');

      foreach ($overrides as $key => $value) {
        if ($value == null) {
          unset($retval[$key]);
        } else {
          $retval[$key] = array('value' => $value, 'units' => '');
        }
      }
    }
    return($retval);
  }

  private static function payloadToBits(string $payload, int $fillBits): string {
    $bits = '';
    $len = strlen($payload);

    for ($i = 0; $i < $len; $i++) {
      $val = ord($payload[$i]) - 48;
      if ($val > 40) {
        $val -= 8;
      }
      $bits .= str_pad(decbin($val), 6, '0', STR_PAD_LEFT);
    }

    return $fillBits > 0 ? substr($bits, 0, -$fillBits) : $bits;
  }

  private static function signedInt(string $bits): int {
    $len = strlen($bits);
    $val = bindec($bits);
    if ($bits[0] === '1') {
      $val -= (1 << $len);
    }
    return $val;
  }
}

/**********************************************************************
 * Perform a reverse location search using the OpenStreetMap Nominatum
 * service.
 * 
 * @param location - as [lat, lon] array
 * @param return - recovered location name or "lat, lon" if mot found.
 */
function nominatum_query($lat, $lon) {
  global $nominatum_url, $nominatum_address_properties;
  $retval = null;
  $url = "{$nominatum_url}format=json&lat={$lat}&lon={$lon}";
  $context = stream_context_create([ 'http' => [ 'user_agent' => basename(__FILE__, '.php') ] ]);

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
      }
    }
  }
  return($retval);
}

function get_start_place($log) {
  $retval = false;
  $moored_log = array_values(array_filter($log, function($log_item) { return($log_item['ais']['status']['value'] == 5); }));
  if (count($moored_log) > 0) $retval = nominatum_query($moored_log[0]['ais']['lat']['value'], $moored_log[0]['ais']['lon']['value']);
  return($retval);
}

function get_stop_place($log) {
  $retval = false;
  $moored_log = array_values(array_filter($log, function($log_item) { return($log_item['ais']['status']['value'] == 5); }));
  if (count($moored_log) > 0) $retval = nominatum_query($moored_log[count($moored_log)-1]['ais']['lat']['value'], $moored_log[count($moored_log)-1]['ais']['lon']['value']);
  return($retval);
}

/**********************************************************************
 * Returns a string representing the start and stop locations of the
 * vessel as recorded in the log zip file specified by $atts['url'].
 *
 * A newly uploaded zipfile will not contain a record of the start/stops
 * names captured by positions in the log's ais data. The shortcode
 * addresses this omission by adding a 'start.txt' file to the zip
 * which includes the result of a nominatum lookup of the first
 * position in the zip's ais data. I the ais data shows the vessel was
 * in transit, then a similar 'stop.txt' file is created for the last
 * position recorded in the ais data.
 *
 * After this initial processing, the shortcode can subsequently
 * recover placenames by simply reading 'start.txt' and 'stop.txt'.
 */
 
function shortcode($atts, $content = null) {
  global $ais_decoder_overrides;
  $retval = ""; $startstop = array(false, false);
  $post = get_post(get_the_ID(), ARRAY_A);
  //return("");

  $post['post_content'] = preg_replace('/<span hidden id="start\-location">.*<\/span>\n/', "", $post['post_content']);
  $post['post_content'] = preg_replace('/<span hidden id="stop\-location">.*<\/span>\n/', "", $post['post_content']);
  wp_update_post($post);
  //return("processed");

  $zipurl = array_shift(explode('#', $atts['url']));
  $zippath = str_replace('zip://', '', $zipurl);
  $zip = new ZipArchive();
  $start_ais_file = "";
  $end_ais_file = "";
  $start_name_file = "";
  $end_name_file = "";
  if ($zip->open($zippath)) {
    $startstop[0] = $zip->getFromName('start.txt');
    $startstop[1] = $zip->getFromName('stop.txt');
    if ($startstop[0] === false) {
      for ($i = 0; $i < $zip->numFiles; $i++) {
        $name = $zip->getNameIndex($i);
        if (str_ends_with($name, '.ais')) {
	  if ($start_ais_file == "") $start_ais_file = $name;
          $stop_ais_file = $name;
	}
      }
      if ($start_ais_file != "") {
	$log = SimpleAisDecoder::decode_file("{$zipurl}#{$start_ais_file}");
	$startstop[0] = get_start_place($log);
      }
      if (($stop_ais_file != "") && ((($start_ais_file == $stop_ais_file) && (count($log) > 1)) || ($start_ais_file != $stop_ais_file))) {
	$log = SimpleAisDecoder::decode_file("{$zipurl}#{$stop_ais_file}");
	$startstop[1] = get_stop_place($log);
      }
      if ($startstop[0]) $zip->addFromString('start.txt', $startstop[0]);
      if ($startstop[1]) $zip->addFromString('stop.txt', $startstop[1]);
    }
    $zip->close();
  }
  if ($startstop[0]) $retval .= $startstop[0];
  if ($startstop[1]) $retval .= " to {$startstop[1]}";
  return($retval);
}

add_shortcode('placenames', 'PDJR\AisLogPlacenamesShortcode\shortcode');

?>
