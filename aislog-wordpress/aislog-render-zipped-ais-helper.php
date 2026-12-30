<?php
namespace PDJR\AisLog;
use ZipArchive;

defined('ABSPATH') || exit;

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

    if (($lines = file_get_contents($file)) !== false) {
      $retval = SimpleAisDecoder::decodeArray($lines);
    }
    return($retval);
  }

  public static function decode_array(array $lines, $overrides = []) {
    $retval = array();

    foreach ($lines as $line) {
      $timestamp = trim(strstr($line, ' ', true));
      $msg = trim(strstr($line, ' '));
      if (str_starts_with($msg, '!AIVDM,')) {
        if ($decoded_msg = SimpleAisDecoder::decode($msg, $overrides)) {
          $retval[] = array('timestamp' => $timestamp, 'ais' => $decoded_msg);
        }
      }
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

function scope($url) {
  if (preg_match('/\d\d\d\d\d\d\d\d\.zip/', $url)) return('day');
  if (preg_match('/\d\d\d\d\d\d\.zip/', $url)) return('month');
  if (preg_match('/\d\d\d\d\.zip/', $url)) return('year');
  return(false);
}

/**
 * Shared handler for shortcodes that extract and render AIS files from a zip archive.
 *
 * @param array    $atts      Shortcode attributes passed by WordPress.
 * @param string   $name      Name of the shortcode (for shortcode_atts filtering).
 * @param callable $renderer  Callback receiving decoded JSON array and returning HTML.
 * @return array
 */
function render_zipped_ais_helper(array $atts, string $name, callable $renderer): string {
  $atts = shortcode_atts(['url' => '', 'cookies' => 0], $atts, $name);

  if ((int) $atts['cookies'] === 1) {
    if (
      isset($_COOKIE['aislogyear'], $_COOKIE['aislogmonth']) &&
      preg_match('/^\d{4}\z/', $_COOKIE['aislogyear']) &&
      preg_match('/^\d{2}\z/', $_COOKIE['aislogmonth'])
    ) {
      $month = ($_COOKIE['aislogmonth'] === '00') ? '' : $_COOKIE['aislogmonth'];
      $atts['url'] = sprintf('zip://%s%s.zip', $_COOKIE['aislogyear'], $month);
    }
  }

  if (empty($atts['url']) || !str_starts_with($atts['url'], 'zip://')) return 'malformed shortcode';

  $upload_dir = realpath(wp_get_upload_dir()['path']);
  if ($upload_dir === false) return 'malformed url';

  $raw_path = str_replace('zip://', '', explode('#', $atts['url'])[0]);
  if (!str_starts_with($raw_path, $upload_dir . DIRECTORY_SEPARATOR)) {
    $raw_path = sprintf('%s/%s', $upload_dir, ltrim($raw_path, '/'));
  }

  $zippath = realpath($raw_path);
  if ($zippath === false || !str_starts_with($zippath, $upload_dir . DIRECTORY_SEPARATOR)) return 'missing zip file';

  $zip = new ZipArchive();
  if ($zip->open($zippath) !== true) return 'unable to open zip file';

  $json_array = array();
  for ($i = 0; $i < $zip->numFiles; $i++) {
    $filename = $zip->getNameIndex($i);
    if (str_ends_with($filename, '.' . $name)) {
      $contents = $zip->getFromIndex($i);
      if ($contents !== false) {
        $lines = preg_split('/\R/', $contents);
        $json = SimpleAisDecoder::decode_array($lines);
        if (is_array($json)) $json_array[] = $json;
      }
    }
  }

  $retval = $renderer($json_array, scope($atts['url']), $zip);

  $zip->close();
  return $retval;
}
