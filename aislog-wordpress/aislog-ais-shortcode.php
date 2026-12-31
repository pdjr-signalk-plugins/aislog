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

function haversineGreatCircleDistance(float $latFrom, float $lonFrom, float $latTo, float $lonTo, float $earthRadius = 6371.0): float {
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

function engine_runtime(array $log): int {
  $retval = 0;
  foreach ($log as $day) {
    if (is_array($day) && count($day) > 1) {
      $start_timestamp = strtotime($day[0]['timestamp']);
      $end_timestamp = strtotime($day[count($day) - 1]['timestamp']);
      $retval += ($end_timestamp - $start_timestamp);
    }
  }
  return intdiv($retval, 60);
}

function distance_travelled(array $log): float {
  $retval = 0.0;
  foreach ($log as $day) {
    if (is_array($day) && count($day) > 1) {
      for ($i = 0; $i < (count($day) - 1); $i++) {
        $retval += haversineGreatCircleDistance(
          $day[$i]['ais']['lat']['value'],
          $day[$i]['ais']['lon']['value'],
          $day[$i + 1]['ais']['lat']['value'],
          $day[$i + 1]['ais']['lon']['value']
        );
      }
    }
  }
  return $retval;
}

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

function render_log_item_popup(array $log_item): string {
  $retval = "<div style='display: flex; flex-direction: column; width: 200px; background: #e0e0e0;'>";
  foreach ($log_item['ais'] as $key => $value) {
    $retval .= "<div style='display: flex; flex-direction: row; width: 100%;'>";
    $retval .= "<div style='flex: 0.5;'>{$key}</div>";
    $retval .= "<div style='flex: 0.5;'>{$value['value']}&nbsp;{$value['units']}</div>";
    $retval .= "</div>";
  }
  $retval .= "</div>";
  return $retval;
}

function render_line_popup(array $log_chunk, string $scope): string {
  $retval = "";
  $rows = array();

  switch ($scope) {
    case 'day':
      $rows = array(
        "Average speed" => sprintf("%0.2f kph", ($log_chunk[0]['ais']['sog']['value'] + $log_chunk[count($log_chunk) - 1]['ais']['sog']['value']) / 2)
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

function position_count(array $log, $state = false): int {
  $retval = 0;
  foreach ($log as $day) {
    if (is_array($day)) {
      foreach ($day as $position) {
        if (is_array($position) && isset($position['ais']['status']['value']) && is_numeric($position['ais']['status']['value'])) {
          $retval += ($state === false) ? 1 : (($position['ais']['status']['value'] == $state) ? 1 : 0);
        }
      }
    }
  }
  return $retval;
}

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

function render_marker_popup(array $position): string {
  $rows = array(
    "Location" => sprintf("%f,%f", $position['ais']['lat']['value'], $position['ais']['lon']['value']),
    "Arrival time" => (new \DateTimeImmutable($position['timestamp']))->format('H:i:s')
  );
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

function render_leaflet_marker(array $position, int $type): string {
  $colors = array('', '#ffffff', '#7f7f7f', '#000000');

  if ($type < 1 || $type > 3) {
    return "invalid marker type";
  }

  return sprintf(
    "[leaflet-marker svg iconsize='12,18' iconanchor='6,18' background='%s' zindexoffset=3 lat=%f lng=%f]%s[/leaflet-marker]\n",
    $colors[$type],
    $position['ais']['lat']['value'],
    $position['ais']['lon']['value'],
    render_marker_popup($position)
  );
}

function render_leaflet_markers(array $log, string $scope): string {
  $retval = "";

  if (count($log) == 0) {
    return "position log is empty";
  }

  $moored = array();
  foreach ($log as $day) {
    if (is_array($day)) {
      $day_moored = array_values(array_filter($day, fn($item) => $item['ais']['status']['value'] == 5));
      if (count($day_moored) > 0) {
        $moored[] = $day_moored;
      }
    }
  }

  if (count($moored) == 0) {
    return "log contains no moored positions";
  }

  switch ($scope) {
    case 'day':
      for ($i = 0; $i < count($moored[0]); $i++) {
        $position = $moored[0][$i];
        $retval .= render_leaflet_marker($position, ($i == 0) ? 1 : (($i == (count($moored[0]) - 1)) ? 3 : 2));
      }
      break;
    case 'month':
      for ($i = 0; $i < count($moored); $i++) {
        $position = $moored[$i][0];
        $retval .= render_leaflet_marker($position, ($i == 0) ? 1 : 2);
      }
      $last_day = end($moored);
      $position = end($last_day);
      $retval .= render_leaflet_marker($position, 3);
      break;
    case 'year':
      $processed_so_far = '00';
      for ($i = 0; $i < count($moored); $i++) {
        $position = $moored[$i][0];
        $month = (new \DateTimeImmutable($position['timestamp']))->format('m');
        if ($month != $processed_so_far) {
          $retval .= render_leaflet_marker($position, ($i == 0) ? 1 : 2);
          $processed_so_far = $month;
        }
      }
      $last_day = end($moored);
      $position = end($last_day);
      $retval .= render_leaflet_marker($position, 3);
      break;
    default:
      return "scope is invalid";
  }
  return $retval;
}

function render_ais(array $log, string $scope, $zip = null): string {
  if (count($log) == 0) {
    return "log is empty";
  }

  $retval = "[leaflet-map fitbounds]\n";
  $retval .= render_leaflet_line($log, $scope);
  $retval .= render_leaflet_markers($log, $scope);
  $retval .= render_log_abstract(distance_travelled($log), engine_runtime($log));

  return do_shortcode($retval);
}

add_shortcode('ais', function($atts) {
  return render_zipped_ais_helper($atts, 'ais', __NAMESPACE__ . '\render_ais');
});
