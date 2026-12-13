<?php
// phpcs:disable WordPress.DB.DirectDatabaseQuery -- the plugin stores its data in its own custom tables; coupon data is cached with a transient.
if (!defined('ABSPATH')) {
    exit;
}

/**
 * Database access for the slider, its slides and the coupon pool.
 * This plugin collects no statistics.
 */
class HGCSF_Data {

    const POOL_KEY = 'hgcs_coupon_pool';

    public static function init() {
        add_action('save_post_shop_coupon', array(__CLASS__, 'flush_cache'));
        add_action('woocommerce_update_coupon', array(__CLASS__, 'flush_cache'));
        add_action('woocommerce_new_coupon', array(__CLASS__, 'flush_cache'));
        add_action('trashed_post', array(__CLASS__, 'maybe_flush'));
        add_action('untrashed_post', array(__CLASS__, 'maybe_flush'));
        add_action('before_delete_post', array(__CLASS__, 'on_delete_post'));
    }

    public static function table($name) {
        global $wpdb;
        return $wpdb->prefix . 'hgcs_' . $name;
    }

    /* Cache ------------------------------------------------------------- */

    public static function flush_cache() {
        delete_transient(self::POOL_KEY);
    }

    public static function maybe_flush($post_id) {
        if ('shop_coupon' === get_post_type($post_id)) {
            self::flush_cache();
        }
    }

    public static function on_delete_post($post_id) {
        global $wpdb;

        if ('shop_coupon' === get_post_type($post_id)) {
            $wpdb->delete(self::table('slides'), array('coupon_id' => (int) $post_id), array('%d'));
            self::flush_cache();
        }
    }

    /* Sliders ----------------------------------------------------------- */

    private static function hydrate_slider($row) {
        $settings      = json_decode($row->settings, true);
        $row->id       = (int) $row->id;
        $row->settings = wp_parse_args(is_array($settings) ? $settings : array(), HGCSF_Helpers::slider_defaults());
        return $row;
    }

    /**
     * The slider this plugin uses and edits. If the site has more than one
     * slider (for example from the Pro plugin), the configured default one is
     * used, otherwise the oldest. The others are left untouched.
     */
    public static function free_slider() {
        global $wpdb;

        $global = HGCSF_Helpers::get_global();
        $row    = $wpdb->get_row($wpdb->prepare(
            "SELECT * FROM {$wpdb->prefix}hgcs_sliders ORDER BY (id = %d) DESC, id ASC LIMIT 1", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
            absint($global['default_slider'])
        ));

        return $row ? self::hydrate_slider($row) : null;
    }

    /**
     * Saves the slider this plugin uses. Creates it only when none exists yet.
     *
     * @return int Slider ID.
     */
    public static function save_slider($name, $status, $settings) {
        global $wpdb;

        $current = self::free_slider();
        $table   = self::table('sliders');
        $now     = current_time('mysql', true);
        $data    = array(
            'name'       => $name,
            'status'     => 'active' === $status ? 'active' : 'draft',
            'settings'   => wp_json_encode($settings),
            'updated_at' => $now,
        );

        if ($current) {
            $wpdb->update($table, $data, array('id' => (int) $current->id));
            return (int) $current->id;
        }

        $data['created_at'] = $now;
        $wpdb->insert($table, $data);

        return (int) $wpdb->insert_id;
    }

    /* Slides ------------------------------------------------------------ */

    public static function get_slides($slider_id) {
        global $wpdb;

        $rows = $wpdb->get_results($wpdb->prepare(
            "SELECT * FROM {$wpdb->prefix}hgcs_slides WHERE slider_id = %d ORDER BY sort_order ASC, id ASC", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
            absint($slider_id)
        ));

        return $rows ? $rows : array();
    }

    /**
     * Saves the coupon, order and enabled state of each slide. Per-slide Pro
     * fields (texts, theme, images, schedule) of existing slides are left in
     * the database untouched.
     *
     * @param int   $slider_id Slider ID.
     * @param array $slides    Sanitized slides (id, coupon_id, status), in display order.
     */
    public static function save_slides($slider_id, $slides) {
        global $wpdb;

        $slider_id = absint($slider_id);
        $table     = self::table('slides');
        $existing  = array();

        foreach (self::get_slides($slider_id) as $row) {
            $existing[(int) $row->id] = true;
        }

        $keep  = array();
        $order = 0;

        foreach ($slides as $slide) {
            $data = array(
                'coupon_id'  => (int) $slide['coupon_id'],
                'sort_order' => $order++,
                'status'     => (int) $slide['status'],
            );

            if (!empty($slide['id']) && isset($existing[(int) $slide['id']])) {
                $wpdb->update($table, $data, array('id' => (int) $slide['id'], 'slider_id' => $slider_id));
                $keep[(int) $slide['id']] = true;
                continue;
            }

            $data['slider_id']   = $slider_id;
            $data['description'] = '';
            $wpdb->insert($table, $data);
            $keep[(int) $wpdb->insert_id] = true;
        }

        foreach (array_keys($existing) as $id) {
            if (!isset($keep[$id])) {
                $wpdb->delete($table, array('id' => $id), array('%d'));
            }
        }
    }

    /* Coupons ----------------------------------------------------------- */

    public static function get_coupon_options() {
        $posts   = get_posts(array(
            'post_type'        => 'shop_coupon',
            'post_status'      => 'publish',
            'posts_per_page'   => -1,
            'orderby'          => 'title',
            'order'            => 'ASC',
            'no_found_rows'    => true,
            'suppress_filters' => true,
        ));
        $options = array();

        foreach ($posts as $post) {
            $options[(int) $post->ID] = $post->post_title;
        }

        return $options;
    }

    public static function coupon_pool() {
        if (!class_exists('WC_Coupon')) {
            return array();
        }

        $settings = HGCSF_Helpers::get_global();
        $ttl      = (int) $settings['cache_minutes'];

        if ($ttl > 0) {
            $cached = get_transient(self::POOL_KEY);
            if (is_array($cached)) {
                return $cached;
            }
        }

        $ids = get_posts(array(
            'post_type'      => 'shop_coupon',
            'post_status'    => 'publish',
            'posts_per_page' => -1,
            'fields'         => 'ids',
            'orderby'        => 'date',
            'order'          => 'DESC',
            'no_found_rows'  => true,
        ));

        $pool = array();

        foreach ($ids as $id) {
            $coupon = new WC_Coupon($id);
            $expiry = $coupon->get_date_expires();
            $date   = $coupon->get_date_created();

            $pool[(int) $id] = array(
                'id'            => (int) $id,
                'code'          => (string) $coupon->get_code(),
                'amount'        => (float) $coupon->get_amount(),
                'type'          => (string) $coupon->get_discount_type(),
                'description'   => (string) $coupon->get_description(),
                'expires'       => $expiry ? (int) $expiry->getTimestamp() : 0,
                'created'       => $date ? (int) $date->getTimestamp() : 0,
                'min'           => (float) $coupon->get_minimum_amount(),
                'limit'         => (int) $coupon->get_usage_limit(),
                'used'          => (int) $coupon->get_usage_count(),
                'free_shipping' => (bool) $coupon->get_free_shipping(),
                'restricted'    => count((array) $coupon->get_email_restrictions()) > 0,
            );
        }

        if ($ttl > 0) {
            set_transient(self::POOL_KEY, $pool, $ttl * MINUTE_IN_SECONDS);
        }

        return $pool;
    }
}
