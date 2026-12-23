<?php

namespace PDJR\AisLogAisShortcode;

/**********************************************************************
 * aislog-ais-shortcode.php (c) 2026 Paul Reeve
 * WordPress plugin implements [ais url='...'] shortcode.
 * 
 * Renders AIS log data as a collection of Leaflet shortcodes showing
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

  public static function decode_array($array, $overrides = []) {
    $retval = array();
    foreach ($array as $line) {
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

function haversineGreatCircleDistance(float $latFrom, float $lonFrom, float $latTo, float $lonTo, float $earthRadius = 6371.0): float {
    // Convert degrees to radians
    $latFrom = deg2rad($latFrom);
    $lonFrom = deg2rad($lonFrom);
    $latTo   = deg2rad($latTo);
    $lonTo   = deg2rad($lonTo);

    $latDelta = $latTo - $latFrom;
    $lonDelta = $lonTo - $lonFrom;

    $angle = 2 * asin(sqrt(
        pow(sin($latDelta / 2), 2) +
        cos($latFrom) * cos($latTo) * pow(sin($lonDelta / 2), 2)
    ));

    return $angle * $earthRadius;
}

/**********************************************************************
 * Return engine run time in minutes.
 */
function engine_runtime($log) {
  $retval = 0;
  if (count($log) > 1) {
    $start_timestamp = strtotime($log[1]['timestamp']);
    $end_timestamp = strtotime($log[count($log)-1]['timestamp']);
    $retval = $end_timestamp - $start_timestamp;
    $retval = intdiv($retval, 60);
  }
  return($retval);
}

/**********************************************************************
 * Return distance travelled in kilometres.
 */
function distance_travelled($log) {
  $retval = 0;
  if (count($log) > 1) {
    for ($i = 1; $i < (count($log) - 1); $i++) {
      $retval += haversineGreatCircleDistance($log[$i]['ais']['lat']['value'], $log[$i]['ais']['lon']['value'], $log[$i + 1]['ais']['lat']['value'], $log[$i + 1]['ais']['lon']['value']);
    }
  }
  return($retval);
}

function render_log_abstract($distance_travelled, $engine_runtime) {
  $engine_runtime_minutes = ($engine_runtime % 60);
  $engine_runtime_hours = intdiv($engine_runtime, 60);
  $retval = "<div style='display: flex; flex-direction: column; width: 100%; background: #e0e0e0; margin-top: 20px;'>\n";
  $retval .= "  <div style='display: flex; flex-direction: row; width: 100%;'>\n";
  $retval .= "    <div style='flex: 0.5;'>Distance travelled</div>\n";
  $retval .= "    <div style='flex: 0.5;'>" . sprintf("%0.1f", $distance_travelled) . " km</div>\n";
  $retval .= "  </div>\n";
  $retval .= "  <div style='display: flex; flex-direction: row; width: 100%;'>\n";
  $retval .= "    <div style='flex: 0.5;'>Engine run-time</div>\n";
  $retval .= "    <div style='flex: 0.5;'>" . sprintf("%02d:%02d", $engine_runtime_hours, $engine_runtime_minutes) . " (hh:mm)</div>\n";
  $retval .= "  </div>\n";
  $retval .= "</div>\n";
  return($retval);
}

function render_log_item_popup($log_item) {
  $retval = "<div style='display: flex; flex-direction: column; width: 200px; background: #e0e0e0;'>";
  foreach ($log_item['ais'] as $key => $value) {
    $retval .= "<div style='display: flex; flex-direction: row; width: 100%;'>";
    $retval .= "<div style='flex: 0.5;'>{$key}</div>";
    $retval .= "<div style='flex: 0.5;'>{$value['value']}&nbsp;{$value['units']}</div>";
    $retval .= "</div>"; 
  }
  $retval .= "</div>";
  return($retval);
}

function render_marker_popup($log_item) {
  $rows = array(
    "Location"=>$log_item['ais']['lat']['value'] . ", " . $log_item['ais']['lon']['value'],
    "Arrival time"=>(new \DateTimeImmutable($log_item['timestamp']))->format('H:i:s')
  );
  $retval = "<div style='display: flex; flex-direction: column; width: 200px; background: #e0e0e0;'>";
    foreach ($rows as $key => $value) {
      $retval .= "<div style='display: flex; flex-direction: row; width: 100%;'>";
      $retval .= "<div style='flex: 0.5;'>{$key}</div>";
      $retval .= "<div style='flex: 0.5;'>{$value}</div>";
      $retval .= "</div>";
    } 
  $retval .= "</div>";
  return($retval);
}

function render_line_popup($log_chunk, $logdate, $scope) {
  $retval = "";
  $rows = array();

  switch ($scope) {
    case 'day':
      $rows = array(
        "Average speed"=>sprintf("%0.2d kph", ($log_chunk[0]['ais']['sog']['value'] + $log_chunk[count($log_chunk)-1]['ais']['sog']['value']) / 2)
      );
      break;
    case 'month':
      $rows =  array(
        date('l jS', strtotime($logdate))=>sprintf("<a href='%s/%s.zip'>Open</a>", wp_get_upload_dir(), $logdate)
      );
      break;
    case 'year':
      $rows = array(
        "January"=>sprintf("<a href='%s/%s.zip'>Open</a>", wp_get_upload_dir(), (substr(0,4,$logdate) . "01")),
        "February"=>sprintf("<a href='%s/%s.zip'>Open</a>", wp_get_upload_dir(), (substr(0,4,$logdate) . "02")),
        "March"=>sprintf("<a href='%s/%s.zip'>Open</a>", wp_get_upload_dir(), (substr(0,4,$logdate) . "03")),
        "April"=>sprintf("<a href='%s/%s.zip'>Open</a>", wp_get_upload_dir(), (substr(0,4,$logdate) . "04")),
        "May"=>sprintf("<a href='%s/%s.zip'>Open</a>", wp_get_upload_dir(), (substr(0,4,$logdate) . "05")),
        "June"=>sprintf("<a href='%s/%s.zip'>Open</a>", wp_get_upload_dir(), (substr(0,4,$logdate) . "06")),
        "July"=>sprintf("<a href='%s/%s.zip'>Open</a>", wp_get_upload_dir(), (substr(0,4,$logdate) . "07")),
        "August"=>sprintf("<a href='%s/%s.zip'>Open</a>", wp_get_upload_dir(), (substr(0,4,$logdate) . "08")),
        "September"=>sprintf("<a href='%s/%s.zip'>Open</a>", wp_get_upload_dir(), (substr(0,4,$logdate) . "09")),
        "October"=>sprintf("<a href='%s/%s.zip'>Open</a>", wp_get_upload_dir(), (substr(0,4,$logdate) . "10")),
        "November"=>sprintf("<a href='%s/%s.zip'>Open</a>", wp_get_upload_dir(), (substr(0,4,$logdate) . "11")),
        "December"=>sprintf("<a href='%s/%s.zip'>Open</a>", wp_get_upload_dir(), (substr(0,4,$logdate) . "12"))
      );
      break;
    default:
      break;
  }

  if (count($rows) > 0) {
    $retval = "<div style='display: flex; flex-direction: column; width: 200px; background: #e0e0e0;'>";
    foreach ($rows as $key => $value) {
      $retval .= "<div style='display: flex; flex-direction: row; width: 100%;'>";
      $retval .= "<div style='flex: 0.5;'>{$key}</div>";
      $retval .= "<div style='flex: 0.5;'>{$value}</div>";
      $retval .= "</div>";
    } 
    $retval .= "</div>";
  }
}


function render_leaflet_ais($log, $logdate, $scope) {
  $retval = "";

  /** Draw one or more lines representing the ship's path.
   */
  if (count($log) > 1) {
    $log_chunks = array_chunk($log, ($scope == 'day')?5:1);
    for ($i = 0; $i < (count($log_chunks)-1); $i++) $log_chunks[$i][] = $log_chunks[$i+1][0]; 
    foreach ($log_chunks as $log_chunk) {
      $popup = render_line_popup($log_chunk, $logdate, $scope);
      $retval .= "[leaflet-line latlngs='" . join(";", array_map(fn($value): string => $value['ais']['lat']['value'] . "," . $value['ais']['lon']['value'], $log_chunk)) . "' smoothfactor=0]{$popup}[/leaflet-line]\n";
    }
  }

  /** Add a marker for every moored position.
   */
  $moored_log = array_values(array_filter($log, function($log_item) { return($log_item['ais']['status']['value'] == 5); }));
  if (($scope != 'day') && (count($moored_log) > 2)) $moored_log = array($moored_log[0], $moored_log[count($moored_log) - 1]);
  for ($i = 0; $i < count($moored_log); $i++) {
    $log_item=$moored_log[$i];
    $marker_color=($i == 0)?((count($moored_log) == 1)?"#000000":"#ffffff"):(($i == count($moored_log)-1)?"#000000":"#7f7f7f");
    $marker_props = "svg iconsize='12,18' iconanchor='6,18' background='" . $marker_color . "'";
    $marker_popup = render_marker_popup($log_item);
    $marker = "[leaflet-marker {$marker_props} lat={$log_item['ais']['lat']['value']} lng={$log_item['ais']['lon']['value']}]{$marker_popup}[/leaflet-marker]\n";
    $retval .= $marker;
  }

  return($retval);
}

function url_scope($url) {
  $retval = 'day';
//  if (preg_match('/\d\d\d\d\d\d\.zip/' $url)) $retval = 'month';
//  if (preg_match('/\d\d\d\d\.zip/' $url)) $retval = 'year';
  return($retval);
}

/**********************************************************************
 * $atts['url'] - path to zip archive containing one or more ais files.
 * $atts['markers'] - which markers to render.
 * 
 *     $retval .= "[leaflet-map lat={$log[0]['ais']['lat']['value']} lng={$log[0]['ais']['lon']['value']} zoom=13]\n";
 */
function shortcode($atts, $content = null) {
  global $ais_decoder_overrides;
  $retval = "";
  $distance_travelled = 0;
  $engine_runtime = 0;

  /* If the 'cookies' attribute is true and the 'aislogyear' and
   * 'aislogmonth' cookies are defined, then modify the 'url' attribute
   * to the cookie selection.
   */
  if (($atts['cookies']??0 == 1) && (isset($_COOKIE['aislogyear'])) && (isset($_COOKIE['aislogmonth']))) {
    $replacement = sprintf("%s%s", $_COOKIE['aislogyear'], ($_COOKIE['aislogmonth'] == '00')?'':$_COOKIE['aislogmonth']);
    $atts['url'] = preg_replace('/\d\d\d\d\d?\d?/', $replacement, $atts['url']);
  }
  
  if (($atts['url']) && (str_starts_with($atts['url'], 'zip://'))) {
    $zipurl = array_shift(explode('#', $atts['url']));
    $zippath = str_replace('zip://', '', $zipurl);
    $zip = new \ZipArchive();
    if ($zip->open($zippath)) {
      $retval .= "[leaflet-map fitbounds]\n";
      for ($i = 0; $i < $zip->numFiles; $i++) {
        $filename = $zip->getNameIndex($i);
        if (str_ends_with($filename, '.ais')) {
	  $aisurl = "{$zipurl}#{$filename}";
          $log = SimpleAisDecoder::decode_file($aisurl, $ais_decoder_overrides);
	  if ($log) {
            $retval .= render_leaflet_ais($log, array_shift(explode('.', $filename)), url_scope($atts['url']));
	    $distance_travelled += distance_travelled($log);
	    $engine_runtime += engine_runtime($log);
          }
        }
      }
    }
  }
  $retval .= render_log_abstract($distance_travelled, $engine_runtime);
  return(do_shortcode($retval));
}

add_shortcode('ais', 'PDJR\AisLogAisShortcode\shortcode');

?>
