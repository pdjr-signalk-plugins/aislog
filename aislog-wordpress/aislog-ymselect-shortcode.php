<?php
/**
 * Plugin Name:       AIS Log YM Select Shortcode
 * Plugin URI:        https://github.com/pdjr-miscellaneous/aislog
 * Description:       Implements the [ymselect] shortcode to allow user selection of year and month values.
 * Version:           1.0.0
 * Requires at least: 6.0
 * Requires PHP:      8.0
 * Author:            Paul Reeve
 * License:           GPL-2.0-or-later
 * License URI:       https://gnu.org
 * Text Domain:       aislog-ymselect-shortcode
 */
namespace PDJR\AisLogYmSelectShortcode;

defined('ABSPATH') || exit;

/** get_years *********************************************************
 */
function get_years(): array {
  $files = (is_dir(wp_get_upload_dir()['path']))?scandir(wp_get_upload_dir()['path']):[];
  $years = array();
  foreach ($files as $file) { if (str_ends_with($file, '.zip')) $years[substr($file, 0, 4)] = ""; } 
  return(array_keys($years));
} 

/** ymselect **********************************************************
 * array $atts  
 */
function ymselect(array|string $atts = []): string {
  $months = array("January"=>"01", "February"=>"02", "March"=>"03", "April"=>"04", "May"=>"05", "June"=>"06", "July"=>"07", "August"=>"08", "September"=>"09", "October"=>"10", "November"=>"11", "December"=>"12");
  $years = get_years();

  ob_start();
  ?>
  <form>
    <label for="year-select">Select year and month of travel:&nbsp;</label>
    <select name="year" id="year-select" onChange="updateYear();">
    <?php foreach ($years as $year): ?>
      <option value="<?= esc_attr($year)?>"><?= esc_html($year)?></option>
    <?php endforeach; ?>
    </select>&nbsp;
    <select name="month" id="month-select" onChange="updateMonth();">
      <option value='00'>All months</option>
    <?php foreach ($months as $name => $value): ?>
      <option value="<?= esc_attr($value)?>"><?= esc_html($name)?></option>
    <?php endforeach; ?>
    </select>
  </form>

  <script>
    const cookieYear = 'aislogyear';
    const cookieMonth = 'aislogmonth';
    const selectYear = document.getElementById('year-select');
    const selectMonth = document.getElementById('month-select');

    function setCookie(name, value, days = 30) {
      const maxAge = days * 86400;
      document.cookie = `${encodeURIComponent(name)}=${encodeURIComponent(value)}; max-age=${maxAge}; path=/; SameSite=Lax`;
    }

    function getCookie(name) {
      const match = document.cookie.split("; ").find((row) => row.startsWith(encodeURIComponent(name) + "="));
      return match ? decodeURIComponent(match.split("=").slice(1).join("=")) : null;
    }

    function updateYear() {
      setCookie(cookieYear, selectYear.value);
      setCookie(cookieMonth, '00');
      window.location.reload();
    }

    function updateMonth() {
      setCookie(cookieMonth, selectMonth.value);
      window.location.reload();
    }

    const savedYear = getCookie(cookieYear);
    if (savedYear) selectYear.value = savedYear;

    const savedMonth = getCookie(cookieMonth);
    if (savedMonth) selectMonth.value = savedMonth;

  </script>
  <?php
  return ob_get_clean();
}

add_shortcode('ymselect', __NAMESPACE__ . '\ymselect');
