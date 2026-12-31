<?php
/**
 * Plugin Name:       AIS Log AIS Shortcode
 * Plugin URI:        https://github.com/pdjr-miscellaneous/aislog
 * Description:       Implements the [ais url='...'] shortcode to display maps represented by zipped .ais AIS logs.
 * Version:           1.0.0
 * Requires at least: 6.0
 * Requires PHP:      8.0
 * Author:            Paul Reeve
 * License:           GPL-2.0-or-later
 * License URI:       https://gnu.org
 * Text Domain:       aislog-ais-shortcode
 */

namespace PDJR\AisLogAisShortcode;
use function PDJR\AisLog\render_zipped_ais_helper;
use ZipArchive;

defined('ABSPATH') || exit;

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
        date('l jS', strtotime($logdate))=>sprintf("<a href='%s/%s.zip'>Open</a>", wp_get_upload_dir()['path'], $logdate)
      );
      break;
    case 'year':
      $rows = array(
        "December"=>sprintf("<a href='%s/%s.zip'>Open</a>", wp_get_upload_dir()['path'], (substr($logdate, 0, 4) . "12"))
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
  return($retval);
}

function position_count(array $log, $state = false): int {
  $retval = 0;
  foreach ($log as $day) {
    if (is_array($day)) {
      foreach ($day as $position) {
        if (is_array($position) && isset($position['ais']['status']['value']) && is_numeric($position['ais']['status']['value'])) {
          if ($state === false) {
            $retval += ($state === false)?1:(($position['ais']['status']['value'] == $state)?1:0);
        }
      }
    }
  }
  return $retval;
}

/** render_leaflet_line ***********************************************
 * array $log     array of JSON encoded AIS position data
 * string $scope  what $log represents, 'day', 'month' or 'year'
 */
function render_leaflet_line(array $log, int $scope): string {
  $retval = "";
  if (position_count($log, 0) < 2) {
    foreach ($log as $day) {
      $chunks = array_chunk($day, ($scope == 'day')?5:1);
      for ($i = 0; $i < (count($chunks)-1); $i++) $chunks[$i][] = $chunks[$i+1][0]; 
      foreach ($chunks as $chunk) {
        $popup = render_line_popup($chunk, $scope);
        $retval .= sprintf(
          "[leaflet-line latlngs='%s' smoothfactor=0]%s[/leaflet-line]\n",
          join(";", array_map(fn($value): string => $value['ais']['lat']['value'] . "," . $value['ais']['lon']['value'], $chunk)),
          $popup
        );
      }
    }
  }
  return($retval);
}

/** render_marker_popup ***********************************************
 * array $position    JSON encoded AIS position data for the marker
 */
function render_marker_popup(array $position): string {
  $rows = array(
    "Location"=>sprintf("%f,%f", $position['ais']['lat']['value'], $position['ais']['lon']['value']),
    "Arrival time"=>(new \DateTimeImmutable($position['timestamp']))->format('H:i:s')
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

/** render_leaflet_marker *********************************************
 * array $position    JSON encoded AIS position data for the marker
 * int $type          1 = start, 2 = intermediate, 3 = stop
 */
function render_leaflet_marker(array $position, int $type): string {
  $colors = array(''. '#ffffff', '#7f7f7f', '#000000');

  if (($type < 1) || ($type > 3)) return;

  return sprintf(
    "[leaflet-marker svg iconsize='12,18' iconanchor='6,18' background='%s' zindexoffset=3 lat=%f lng=%f}]%s[/leaflet-marker]\n",
    $color[$type],
    $position['ais']['lat']['value'],
    $position['ais']['lon']['value'],
    render_marker_popup($position)
  );
}

/** render_leaflet_markers ********************************************
 * array $log     array of JSON encoded AIS position data
 * string $scope  what $log represents, 'day', 'month' or 'year'
 */
function render_leaflet_markers(array $log, string $scope): string {
  $retval = "";

  if (count($log) == 0) return "position log is empty";

  // Create a copy of $log containing just moored data.
  $moored = array();
  foreach ($log as $day) {
    if (is_array($day)) {
      $moored[] = array_values(array_filter($day, function($log_item) { return($log_item['ais']['status']['value'] == 5); }));
    }
  }

  if (count($moored) == 0) return "log contains no moored positions";

  switch ($scope) {
    case 'day': // Preserve all moored positions
      if ((count($moored) > 0) && is_array($moored[0])) {
        for ($i = 0; $i < count($moored[0]); $i++) {
          $position = $moored[$i];
          $retval .= render_leaflet_marker($position['timestamp'], $position['ais']['lat']['value'], $position['ais']['lon']['value'], ($i == 0)?1:(($i == (count($moored[0])-1))?3:2));
        }
      }
      break;
    case 'month': // Iterate over around 30 days
      for ($i = 0; $i < count($moored); $i++) {
        $position = $moored[$i][0];
        $retval .= render_leaflet_marker($position['timestamp'], $position['ais']['lat']['value'], $position['ais']['lon']['value'], ($i == 0)?1:2);
      }
      $position = $moored[-1][-1];
      $retval .= render_leaflet_marker($position['timestamp'], $position['ais']['lat']['value'], $position['ais']['lon']['value'], 3);
      break;
    case 'year':
      $processed_so_far = '00';
      for ($i = 0; $i < count($moored); $i++) {
        $position = $moored[$i][0];
        if (substr($position['timestamp'], 6, 2) != $processed_so_far) {
          $retval .= render_leaflet_marker($position['timestamp'], $position['ais']['lat']['value'], $position['ais']['lon']['value'], ($i == 0)?1:2);
          $processed_so_far = substr($position['timestamp'], 6, 2);
        }
      }
      $position = $moored[-1][-1];
      $retval .= render_leaflet_marker($position['timestamp'], $position['ais']['lat']['value'], $position['ais']['lon']['value'], 3);
      break;
    default:
      return "scope is invalid";
      break;
  }
  return($retval);
}


/** render_ais ********************************************************
 * array $json  
 * string $scope
 * $zip
 */
function render_ais(array $json, string $scope, $zip = null): string {
  if (count($json) > 0) {
    $retval = "[leaflet-map fitbounds]\n";
    $retval .= render_leaflet_line($log, $scope);
    $retval .= render_leaflet_markers($log, $scope);
    $retval .= render_log_abstract(distance_travelled($log), engine_runtime($log));
  }
  return(do_shortcode($retval));
}

add_shortcode('ais', function($atts) { return render_zipped_ais_helper($atts, 'ais', _NAMESPACE__ . '\render_ais'); });
