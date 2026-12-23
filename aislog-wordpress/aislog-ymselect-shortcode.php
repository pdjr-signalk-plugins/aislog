<?php
namespace PDJR\AisLogYmSelectShortcode;

function get_years($dir) {
  $files = scandir(wp_get_upload_dir()['path']);
  $years = array();
  foreach ($files as $file) { if (str_ends_with($file, '.zip')) $years[substr($file, 0, 4)] = ""; } 
  return(array_keys($years));
} 

function shortcode($atts, $content = null) {
  $months = array("January"=>"01", "February"=>"02", "March"=>"03", "April"=>"04", "May"=>"05", "June"=>"06", "July"=>"07", "August"=>"08", "September"=>"09", "October"=>"10", "November"=>"11", "December"=>"12");
  $years = get_years(wp_get_upload_dir()['path']);
?>
<form>
  <label for="year-select">Select year and month of travel:&nbsp;</label>
  <select name="year" id="year-select" onChange="updateYear();">
  <?php foreach ($years as $year): ?>
    <option value="<?= $year?>"><?= $year?></option>
  <?php endforeach; ?>
  </select>&nbsp;
  <select name="month" id="month-select" onChange="updateMonth();">
    <option value='00'>All months</option>
  <?php foreach ($months as $name => $value): ?>
    <option value="<?= $value?>"><?= $name?></option>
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

  selectYear.value = getCookie(cookieYear);
  selectMonth.value = getCookie(cookieMonth);

</script>
<?php
}

add_shortcode('ymselect', 'PDJR\AisLogYmSelectShortcode\shortcode');

?>
