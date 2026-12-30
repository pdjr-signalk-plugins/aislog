<?php
namespace PDJR\AisLog;
use ZipArchive;

defined('ABSPATH') || exit;

/**
 * Shared handler for shortcodes that extract and render files from a zip archive.
 *
 * @param array    $atts           Shortcode attributes passed by WordPress.
 * @param string   $shortcode_name Name of the shortcode (for shortcode_atts filtering).
 * @param callable $renderer       Callback receiving decoded JSON array and returning HTML.
 * @return string
 */
function render_zip_shortcode(array $atts, string $shortcode_name, string $extension, string $css_class, callable $renderer): string {
    $atts = shortcode_atts(['url' => '', 'cookies' => 0], $atts, $shortcode_name);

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

    if (empty($atts['url']) || !str_starts_with($atts['url'], 'zip://')) {
        return 'malformed shortcode';
    }

    $upload_dir = realpath(wp_get_upload_dir()['path']);
    if ($upload_dir === false) {
        return 'malformed url';
    }

    $raw_path = str_replace('zip://', '', explode('#', $atts['url'])[0]);
    if (!str_starts_with($raw_path, $upload_dir . DIRECTORY_SEPARATOR)) {
        $raw_path = sprintf('%s/%s', $upload_dir, ltrim($raw_path, '/'));
    }

    $zippath = realpath($raw_path);
    if ($zippath === false || !str_starts_with($zippath, $upload_dir . DIRECTORY_SEPARATOR)) {
        return 'missing zip file';
    }

    $zip = new ZipArchive();
    if ($zip->open($zippath) !== true) {
        return 'unable to open zip file';
    }

    $retval = '';
    for ($i = 0; $i < $zip->numFiles; $i++) {
        $filename = $zip->getNameIndex($i);
        if (str_ends_with($filename, '.' . $shortcode_name)) {
            $contents = $zip->getFromIndex($i);
            if ($contents !== false) {
                $json = json_decode($contents, true);
                if (is_array($json)) {
                    $retval .= sprintf(
                        "<div class='%s' style='display: flex; flex-direction: column; width: 100%%; background: #e0e0e0; margin-top: 20px;'>\n%s</div>\n",
                        esc_attr('aislog-' . $shortcode_name),
                        $renderer($json)
                    );
                }
            }
        }
    }

    $zip->close();
    return $retval;
}
