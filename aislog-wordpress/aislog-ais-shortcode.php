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

defined('ABSPATH') || exit;

/** haversineGreatCircleDistance **************************************
 * array $position1   as [ latitude, longitude ] 
 * array $position2   as [ latitude, longitude ]
 * float $radius      defaults to Earth's radius in kilometres
 */
function haversineGreatCircleDistance(array $position1, array $position2, float $radius = 6371.0): float {
  $position1_lat = deg2rad($position1[0]);
  $position1_lon = deg2rad($position1[1]);
  $position2_lat = deg2rad($position2[0]);
  $position2_lon = deg2rad($position2[1]);

  $latDelta = $position1_lat - $position2_lat;
  $lonDelta = $position1_lon - $position2_lon;

  $angle = 2 * asin(sqrt(
    pow(sin($latDelta / 2), 2) +
    cos($position1_lat) * cos($position2_lat) * pow(sin($lonDelta / 2), 2)
  ));

  return $angle * $radius;
}

/** engine_runtime ****************************************************
 * array $log     JSON encoded AIS log as $log[day][position]
 */
function engine_runtime(array $log): int {
  $retval = 0;
  foreach ($log as $day) {
    if (is_array($day) && count($day) > 1) {
      $start = $stop = 0;
      for ($i = 0; $i < count($day); $i++) {
        if (($day[$i]['ais']['status']['value'] == 5) || ($i == (count($day)-1))) {
          if ($start == 0) {
            $start = ($i < (count($day)-1))?strtotime($day[$i+1]['timestamp']):strtotime($day[$i]['timestamp']);
          } else {
            if ($stop == 0) {
              $stop = strtotime($day[$i]['timestamp']);
              $retval += ($stop - $start);
              $start = ($i < (count($day)-1))?strtotime($day[$i+1]['timestamp']):strtotime($day[$i]['timestamp']);
              $stop = 0;
            }
          }
        }
      }
    }
  }
  return intdiv($retval, 60);
}

/** distance_travelled ************************************************
 * array $log     JSON encoded AIS log as $log[day][position]
 */
function distance_travelled(array $log): float {
  $retval = 0.0;
  foreach ($log as $day) {
    if (is_array($day) && count($day) > 1) {
      for ($i = 0; $i < (count($day) - 1); $i++) {
        $retval += haversineGreatCircleDistance(
          array($day[$i]['ais']['lat']['value'], $day[$i]['ais']['lon']['value']),
          array($day[$i + 1]['ais']['lat']['value'], $day[$i + 1]['ais']['lon']['value'])
        );
      }
    }
  }
  return $retval;
}

/** render_log_abstract ***********************************************
 * float $distance_travelled  in kilometres
 * int $engine_runtime        in minutes
 */
function render_log_abstract(float $distance_travelled, int $engine_runtime): string {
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
  return $retval;
}

/** render_line_popup *************************************************
 * array $log     JSON encoded AIS log as $log[day][position]
 * string $scope  the time interval of $log 'day', 'month' or 'year'          
 */
function render_line_popup(array $log, string $scope): string {
  $retval = "";
  $rows = array();

  switch ($scope) {
    case 'day':
      $rows = array(
        "Average speed" => sprintf("%0.2f kph", ($log[0]['ais']['sog']['value'] + $log[count($log) - 1]['ais']['sog']['value']) / 2)
      );
      break;
    case 'month':
    case 'year':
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
  return $retval;
}

/** position_count ****************************************************
 * array $log     JSON encoded AIS log as $log[day][position]
 * int $status    count positions with this status or all if 99
 */
function position_count(array $log, int $status = 99): int {
  $retval = 0;
  foreach ($log as $day) {
    if (is_array($day)) {
      foreach ($day as $position) {
        if (is_array($position) && isset($position['ais']['status']['value']) && is_numeric($position['ais']['status']['value'])) {
          $retval += ($status === 99) ? 1 : (($position['ais']['status']['value'] == $status) ? 1 : 0);
        }
      }
    }
  }
  return $retval;
}

/** render_leaflet_line ***********************************************
 * array $log     JSON encoded AIS log as $log[day][position]
 * string $scope  the time interval of $log 'day', 'month' or 'year'
 */
function render_leaflet_line(array $log, string $scope): string {
  $retval = "";
  if (position_count($log, 0) > 1) {
    foreach ($log as $day) {
      $chunks = array_chunk($day, ($scope == 'day') ? 5 : 1);
      for ($i = 0; $i < (count($chunks) - 1); $i++) {
        $chunks[$i][] = $chunks[$i + 1][0];
      }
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
  return $retval;
}

/** render_marker_popup ***********************************************
 * array $position  JSON encoded AIS position
 */
function render_marker_popup(array $position, int $type, array $adjacent_positions): string {
  $rows = array("Location" => sprintf("%0.4f,%0.4f", $position['ais']['lat']['value'], $position['ais']['lon']['value']));

  switch ($type) {
    case 1:
      $rows['Departure time'] = (count($adjacent_positions[1]) > 0)?((new \DateTimeImmutable($adjacent_positions[1]['timestamp']))->format('H:i:s')):"--";
      break;
    case 2:
      $rows['Arrival time'] = $arrival_time = (new \DateTimeImmutable($position['timestamp']))->format('H:i:s');
      $rows['Departure time'] = (count($adjacent_positions[1]) > 0)?((new \DateTimeImmutable($adjacent_positions[1]['timestamp']))->format('H:i:s')):"--";
      break;
    case 3:
      $rows['Arrival time'] = (new \DateTimeImmutable($position['timestamp']))->format('H:i:s');
      break;
  }

  $retval = "<div style='display: flex; flex-direction: column; width: 200px; background: #e0e0e0;'>";
  foreach ($rows as $key => $value) {
    $retval .= "<div style='display: flex; flex-direction: row; width: 100%;'>";
    $retval .= "<div style='flex: 0.5;'>{$key}</div>";
    $retval .= "<div style='flex: 0.5;'>{$value}</div>";
    $retval .= "</div>";
  }
  $retval .= "</div>";
  return $retval;
}

/** render_leaflet_marker *********************************************
 * array $position  JSON encoded AIS position
 * int $type        1 = start, 2 = intermediate or 3 = end
 */
function render_leaflet_marker(array $position, int $type, array $adjacent_positions = array()): string {
  $colors = array('', '#ffffff', '#7f7f7f', '#000000');

  if ($type < 1 || $type > 3) {
    return "invalid marker type";
  }

  return sprintf(
    "[leaflet-marker svg iconsize='12,18' iconanchor='6,18' background='%s' zindexoffset=3 lat=%f lng=%f]%s[/leaflet-marker]\n",
    $colors[$type],
    $position['ais']['lat']['value'],
    $position['ais']['lon']['value'],
    render_marker_popup($position, $type, $adjacent_positions)
  );
}

/** render_leaflet_markers ********************************************
 * array $log     JSON encoded AIS log as $log[day][position]
 * string $scope  the time interval of $log 'day', 'month' or 'year'
 */
function render_leaflet_markers(array $log, string $scope): string {
  $retval = "";
  $last_day = -1;
  $processed_so_far = '00';

  for ($day = 0; $day < count($log); $day++) {
    if (is_array($log[$day])) {
      for ($i = 0; $i < count($log[$day]); $i++) {
        if ($log[$day][$i]['ais']['status']['value'] == 5) {
          $position = $log[$day][$i];
          $month = (new \DateTimeImmutable($position['timestamp']))->format('m');

	  $previous_position = ($i < (count($log[$day])-1))?$log[$day][$i+1]:array();
	  $subsequent_position = ($i < (count($log[$day])-1))?$log[$day][$i+1]:array();
          $adjacent_positions = array($previous_position, $subsequent_position);

          switch ($scope) {
            case 'day':
              $retval .= render_leaflet_marker($position, ($i == 0) ? 1 : (($i == (count($log[$day][0]) - 1)) ? 3 : 2), $adjacent_positions);
              break;
            case 'month':
              if (($last_day != $day) && ($i == 0)) {
                $retval .= render_leaflet_marker($position, ($day == 0) ? 1 : (($day == (count($log)-1)) && ($i == (count($log[$day][0])-1))?3:2), $adjacent_positions);
		$last_day = $day;
              }
              break;
            case 'year':
              if (($i == 0) && ($month != $processed_so_far)) {
                $retval .= render_leaflet_marker($position, ($i == 0) ? 1 : 2);
                $processed_so_far = $month;
              }
              break;
            default:
              return "scope is invalid";
              break;
          }
        }
      }
    }
  }
  $last_day = end($log);
  $position = end($last_day);
  $retval .= (is_array($position))?render_leaflet_marker($position, 3):"";
  return $retval;
}

/** render_ais ********************************************************
 * array $log     JSON encoded AIS log as $log[day][position]
 * string $scope  the time interval of $log 'day', 'month' or 'year'
 * $zip           the zipped object from which $log derives
 */
function render_ais(array $log, string $scope, $zip = null): string {
  if (count($log) == 0) { return "log is empty"; }

  $retval = "[leaflet-map fitbounds]\n";
  $retval .= render_leaflet_line($log, $scope);
  $retval .= render_leaflet_markers($log, $scope);
  $retval .= render_log_abstract(distance_travelled($log), engine_runtime($log));

  return do_shortcode($retval);
}

add_shortcode('ais', function($atts) {
  return render_zipped_ais_helper($atts, 'ais', __NAMESPACE__ . '\render_ais');
});
