<?php
if (!defined('ABSPATH')) {
    exit;
}

/**
 * Defaults, sanitizers, themes and icons.
 *
 * The defaults list every setting the Pro edition stores, so rows written by
 * Free keep the same JSON layout. Only the keys returned by free_keys() are
 * ever read from a request; everything else is preserved untouched.
 */
class HGCSF_Helpers {

    /* ---------------------------------------------------------------------
     * Upgrade link
     * ------------------------------------------------------------------ */

    public static function upgrade_url() {
        $url = defined('HGCSF_PRO_URL') ? trim((string) HGCSF_PRO_URL) : '';

        if (!preg_match('#^https?://#i', $url)) {
            return '#';
        }

        return esc_url_raw($url);
    }

    public static function capability() {
        return apply_filters('hgcsf_capability', 'manage_woocommerce');
    }

    /* ---------------------------------------------------------------------
     * Global settings (option "hgcs_settings")
     * ------------------------------------------------------------------ */

    public static function global_defaults() {
        return array(
            'default_slider'     => 0,
            'stats_enabled'      => 1,
            'track_admins'       => 0,
            'stats_retention'    => 365,
            'cache_minutes'      => 5,
            'exclude_restricted' => 1,
            'exclude_exhausted'  => 1,
            'remove_data'        => 0,
        );
    }

    public static function get_global() {
        $saved = get_option('hgcs_settings', array());
        return wp_parse_args(is_array($saved) ? $saved : array(), self::global_defaults());
    }

    /**
     * Only the Free keys are taken from the request. All other stored keys
     * (analytics, retention, default slider) are kept as-is.
     */
    public static function merge_global($raw) {
        $raw    = is_array($raw) ? $raw : array();
        $stored = get_option('hgcs_settings', array());
        $out    = wp_parse_args(is_array($stored) ? $stored : array(), self::global_defaults());
        $d      = self::global_defaults();

        $out['exclude_restricted'] = self::flag($raw, 'exclude_restricted');
        $out['exclude_exhausted']  = self::flag($raw, 'exclude_exhausted');
        $out['cache_minutes']      = self::int_in($raw, 'cache_minutes', 0, 1440, $d['cache_minutes']);
        $out['remove_data']        = self::flag($raw, 'remove_data');

        return $out;
    }

    /* ---------------------------------------------------------------------
     * Slider settings (JSON in hgcs_sliders.settings)
     * ------------------------------------------------------------------ */

    public static function slider_defaults() {
        return array(
            'display_mode'     => 'inline',
            'popup_placement'  => 'shortcode',
            'popup_skip_woo'   => 1,
            'popup_trigger'    => 'delay',
            'popup_delay'      => 4,
            'popup_scroll'     => 40,
            'popup_frequency'  => 'session',
            'popup_days'       => 7,
            'popup_devices'    => 'all',
            'popup_size'       => 'medium',
            'popup_animation'  => 'zoom',
            'popup_overlay'    => 65,
            'popup_blur'       => 1,
            'popup_close_outside' => 1,
            'popup_button_label'  => 'Get my coupon',
            'popup_dismiss_text'  => 'No thanks, maybe later',

            'layout'         => 'split',
            'theme'          => 'ocean',
            'custom_color_1' => '#6d28d9',
            'custom_color_2' => '#db2777',
            'custom_color_3' => '#f59e0b',
            'custom_text'    => 'light',
            'animated'       => 1,
            'radius'         => 20,
            'shadow'         => 1,
            'decoration'     => 1,
            'bg_image'         => 0,
            'bg_overlay'       => 40,
            'bg_position'      => 'center',
            'side_image'       => 0,
            'side_image_size'  => 80,
            'side_image_shape' => 'contain',

            'badge_text'     => 'Special Seasonal Promotion',
            'badge_icon'     => 'fire',
            'description'    => 'Use the promo code at checkout or copy it instantly to unlock discounted pricing right away.',
            'default_suffix' => 'All Plans Today!',
            'copy_label'     => 'Copy',
            'copied_label'   => 'Copied!',
            'hint_text'      => 'Click to copy code to clipboard',
            'copied_hint'    => 'Coupon code copied to clipboard!',
            'show_apply'     => 1,
            'apply_label'    => 'Apply & shop',
            'apply_redirect' => 'cart',
            'show_expiry'    => 1,
            'show_countdown' => 1,
            'countdown_days' => 7,
            'show_usage'     => 1,
            'show_min_spend' => 1,

            'autoplay'       => 1,
            'delay'          => 6000,
            'speed'          => 600,
            'transition'     => 'slide',
            'loop'           => 1,
            'pause_hover'    => 1,
            'arrows'         => 1,
            'dots'           => 1,
            'progress'       => 1,
            'swipe'          => 1,
            'order_by'       => 'manual',
            'limit'          => 0,
            'include_all'    => 1,

            'custom_css'     => '',
        );
    }

    /**
     * Settings that the Free edition can read from a request and change.
     */
    public static function free_keys() {
        return array(
            'layout', 'theme', 'animated', 'radius', 'shadow', 'decoration',
            'badge_text', 'badge_icon', 'description', 'default_suffix',
            'copy_label', 'copied_label', 'hint_text', 'copied_hint',
            'show_apply', 'apply_label',
            'show_expiry', 'show_usage', 'show_min_spend',
            'autoplay', 'delay', 'speed', 'transition', 'loop', 'pause_hover',
            'arrows', 'dots', 'progress', 'swipe', 'include_all',
        );
    }

    /**
     * Settings this edition does not implement (popup, images, sorting, custom
     * CSS, countdown, checkout redirect, themes it does not ship) are ignored
     * while rendering. Their stored values are never modified, so they work
     * again if the Pro plugin is used later.
     */
    public static function effective($settings) {
        $s = wp_parse_args(is_array($settings) ? $settings : array(), self::slider_defaults());

        $s['display_mode']   = 'inline';
        $s['popup_placement'] = 'shortcode';
        $s['bg_image']       = 0;
        $s['side_image']     = 0;
        $s['order_by']       = 'manual';
        $s['limit']          = 0;
        $s['custom_css']     = '';
        $s['apply_redirect'] = 'cart';
        $s['show_countdown'] = 0;

        if (!in_array($s['theme'], self::free_theme_keys(), true)) {
            $s['theme'] = 'ocean';
        }

        return $s;
    }

    /**
     * Reads the Free fields from a request and merges them over the stored
     * settings so every Pro-only value stays exactly as it was.
     */
    public static function merge_settings($raw, $stored) {
        $raw    = is_array($raw) ? $raw : array();
        $stored = wp_parse_args(is_array($stored) ? $stored : array(), self::slider_defaults());
        $d      = self::slider_defaults();
        $eff    = self::effective($stored);
        $out    = $stored;

        $new = array(
            'layout'         => self::choice($raw, 'layout', array('split', 'centered'), $d['layout']),
            'theme'          => self::choice($raw, 'theme', self::free_theme_keys(), $eff['theme']),
            'animated'       => self::flag($raw, 'animated'),
            'radius'         => self::int_in($raw, 'radius', 0, 48, $d['radius']),
            'shadow'         => self::flag($raw, 'shadow'),
            'decoration'     => self::flag($raw, 'decoration'),

            'badge_text'     => self::str($raw, 'badge_text', $d['badge_text']),
            'badge_icon'     => self::choice($raw, 'badge_icon', array('none', 'fire', 'tag', 'star', 'bolt', 'gift', 'ticket'), $d['badge_icon']),
            'description'    => self::textarea($raw, 'description', $d['description'], 500),
            'default_suffix' => self::str($raw, 'default_suffix', $d['default_suffix']),
            'copy_label'     => self::str($raw, 'copy_label', $d['copy_label'], 40),
            'copied_label'   => self::str($raw, 'copied_label', $d['copied_label'], 40),
            'hint_text'      => self::str($raw, 'hint_text', $d['hint_text']),
            'copied_hint'    => self::str($raw, 'copied_hint', $d['copied_hint']),
            'show_apply'     => self::flag($raw, 'show_apply'),
            'apply_label'    => self::str($raw, 'apply_label', $d['apply_label'], 60),
            'show_expiry'    => self::flag($raw, 'show_expiry'),
            'show_usage'     => self::flag($raw, 'show_usage'),
            'show_min_spend' => self::flag($raw, 'show_min_spend'),

            'autoplay'       => self::flag($raw, 'autoplay'),
            'delay'          => self::int_in($raw, 'delay', 1500, 60000, $d['delay']),
            'speed'          => self::int_in($raw, 'speed', 150, 3000, $d['speed']),
            'transition'     => self::choice($raw, 'transition', array('slide', 'fade'), $d['transition']),
            'loop'           => self::flag($raw, 'loop'),
            'pause_hover'    => self::flag($raw, 'pause_hover'),
            'arrows'         => self::flag($raw, 'arrows'),
            'dots'           => self::flag($raw, 'dots'),
            'progress'       => self::flag($raw, 'progress'),
            'swipe'          => self::flag($raw, 'swipe'),
            'include_all'    => self::flag($raw, 'include_all'),
        );

        foreach (self::free_keys() as $key) {
            $out[$key] = $new[$key];
        }

        // Keep a stored theme this edition does not ship unless another one was picked.
        if ($new['theme'] === $eff['theme']) {
            $out['theme'] = $stored['theme'];
        }

        return $out;
    }

    public static function sanitize_slide($raw) {
        $raw       = is_array($raw) ? $raw : array();
        $coupon_id = isset($raw['coupon_id']) ? absint($raw['coupon_id']) : 0;

        if (!$coupon_id) {
            return null;
        }

        return array(
            'id'        => isset($raw['id']) ? absint($raw['id']) : 0,
            'coupon_id' => $coupon_id,
            'status'    => self::flag($raw, 'status'),
        );
    }

    /* ---------------------------------------------------------------------
     * Tiny sanitizing utilities
     * ------------------------------------------------------------------ */

    private static function flag($raw, $key) {
        return empty($raw[$key]) ? 0 : 1;
    }

    private static function int_in($raw, $key, $min, $max, $default) {
        if (!isset($raw[$key]) || !is_numeric($raw[$key])) {
            return $default;
        }
        return max($min, min($max, (int) $raw[$key]));
    }

    private static function choice($raw, $key, $allowed, $default) {
        $value = isset($raw[$key]) ? (string) $raw[$key] : '';
        return in_array($value, $allowed, true) ? $value : $default;
    }

    private static function cut($value, $max) {
        return function_exists('mb_substr') ? mb_substr($value, 0, $max) : substr($value, 0, $max);
    }

    private static function str($raw, $key, $default, $max = 190) {
        if (!isset($raw[$key])) {
            return $default;
        }
        return self::cut(sanitize_text_field((string) $raw[$key]), $max);
    }

    private static function textarea($raw, $key, $default, $max = 500) {
        if (!isset($raw[$key])) {
            return $default;
        }
        return self::cut(sanitize_textarea_field((string) $raw[$key]), $max);
    }

    /* ---------------------------------------------------------------------
     * Themes
     * ------------------------------------------------------------------ */

    /**
     * The themes included in this plugin.
     */
    public static function themes() {
        return array(
            'ocean'    => array('label' => __('Ocean', 'hg-coupon-slider'),    'colors' => array('#0d6efd', '#0a58ca', '#198754', '#20c997'), 'tone' => 'dark'),
            'midnight' => array('label' => __('Midnight', 'hg-coupon-slider'), 'colors' => array('#0f172a', '#1e293b', '#312e81', '#1e1b4b'), 'tone' => 'dark'),
            'light'    => array('label' => __('Light', 'hg-coupon-slider'),    'colors' => array('#ffffff', '#f1f5f9', '#e0e7ff', '#ffffff'), 'tone' => 'light'),
        );
    }

    public static function free_theme_keys() {
        return array_keys(self::themes());
    }

    public static function resolve_theme($key) {
        $themes = self::themes();
        $key    = in_array($key, self::free_theme_keys(), true) ? $key : 'ocean';
        $theme  = $themes[$key];

        return array('colors' => $theme['colors'], 'tone' => $theme['tone']);
    }

    /* ---------------------------------------------------------------------
     * Formatting and icons
     * ------------------------------------------------------------------ */

    public static function num($value) {
        $value = (float) $value;
        $text  = rtrim(rtrim(number_format($value, 2, '.', ''), '0'), '.');
        return '' === $text ? '0' : $text;
    }

    public static function icon_paths() {
        return array(
            'copy'    => '<rect x="9" y="9" width="13" height="13" rx="2"/><path d="M5 15H4a2 2 0 0 1-2-2V4a2 2 0 0 1 2-2h9a2 2 0 0 1 2 2v1"/>',
            'check'   => '<polyline points="20 6 9 17 4 12"/>',
            'clock'   => '<circle cx="12" cy="12" r="10"/><polyline points="12 6 12 12 16 14"/>',
            'tag'     => '<path d="M20.59 13.41l-7.17 7.17a2 2 0 0 1-2.83 0L2 12V2h10l8.59 8.59a2 2 0 0 1 0 2.82z"/><line x1="7" y1="7" x2="7.01" y2="7"/>',
            'star'    => '<polygon points="12 2 15.09 8.26 22 9.27 17 14.14 18.18 21.02 12 17.77 5.82 21.02 7 14.14 2 9.27 8.91 8.26 12 2"/>',
            'bolt'    => '<polygon points="13 2 3 14 12 14 11 22 21 10 12 10 13 2"/>',
            'gift'    => '<polyline points="20 12 20 22 4 22 4 12"/><rect x="2" y="7" width="20" height="5"/><line x1="12" y1="22" x2="12" y2="7"/><path d="M12 7H7.5a2.5 2.5 0 0 1 0-5C11 2 12 7 12 7z"/><path d="M12 7h4.5a2.5 2.5 0 0 0 0-5C13 2 12 7 12 7z"/>',
            'fire'    => '<path d="M8.5 14.5A2.5 2.5 0 0 0 11 12c0-1.38-.5-2-1-3-1.072-2.143-.224-4.054 2-6 .5 2.5 2 4.9 4 6.5 2 1.6 3 3.5 3 5.5a7 7 0 1 1-14 0c0-1.153.433-2.294 1-3a2.5 2.5 0 0 0 2.5 2.5z"/>',
            'ticket'  => '<path d="M2 9a3 3 0 0 1 0 6v2a2 2 0 0 0 2 2h16a2 2 0 0 0 2-2v-2a3 3 0 0 1 0-6V7a2 2 0 0 0-2-2H4a2 2 0 0 0-2 2z"/><line x1="13" y1="5" x2="13" y2="7"/><line x1="13" y1="17" x2="13" y2="19"/><line x1="13" y1="11" x2="13" y2="13"/>',
            'prev'    => '<polyline points="15 18 9 12 15 6"/>',
            'next'    => '<polyline points="9 18 15 12 9 6"/>',
            'cart'    => '<circle cx="9" cy="21" r="1"/><circle cx="20" cy="21" r="1"/><path d="M1 1h4l2.68 13.39a2 2 0 0 0 2 1.61h9.72a2 2 0 0 0 1.99-1.61L23 6H6"/>',
            'truck'   => '<rect x="1" y="3" width="15" height="13"/><polygon points="16 8 20 8 23 11 23 16 16 16 16 8"/><circle cx="5.5" cy="18.5" r="2.5"/><circle cx="18.5" cy="18.5" r="2.5"/>',
            'users'   => '<path d="M17 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M23 21v-2a4 4 0 0 0-3-3.87"/><path d="M16 3.13a4 4 0 0 1 0 7.75"/>',
            'wallet'  => '<path d="M21 12V7H5a2 2 0 0 1 0-4h14v4"/><path d="M3 5v14a2 2 0 0 0 2 2h16v-5"/><path d="M18 12a2 2 0 0 0 0 4h4v-4z"/>',
            'lock'    => '<rect x="3" y="11" width="18" height="11" rx="2"/><path d="M7 11V7a5 5 0 0 1 10 0v4"/>',
        );
    }

    public static function icon($name, $size = 18) {
        $paths = self::icon_paths();

        if (!isset($paths[$name])) {
            return '';
        }

        return sprintf(
            '<svg class="hgcs-i" viewBox="0 0 24 24" width="%1$d" height="%1$d" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false">%2$s</svg>',
            (int) $size,
            $paths[$name]
        );
    }
}
