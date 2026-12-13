<?php
// phpcs:disable WordPress.DB.DirectDatabaseQuery -- the plugin manages its own custom tables.
if (!defined('ABSPATH')) {
    exit;
}

/**
 * Activation and database setup.
 *
 * The tables, option names and JSON settings layout are intentionally the same
 * as the Pro edition, so either plugin can be swapped for the other without
 * losing sliders, slides or settings. Nothing here deletes data.
 */
class HGCSF_Install {

    public static function activate() {
        self::setup();
    }

    /**
     * Runs on every request (cheap option check) so file-replacement updates
     * also create or upgrade the tables.
     */
    public static function maybe_upgrade() {
        $current = (string) get_option('hgcs_db_version', '0');

        if (version_compare($current, HGCSF_DB_VERSION, '<')) {
            self::setup();
        }
    }

    private static function setup() {
        self::create_tables();
        self::create_default_slider();

        // Never lower a version number written by a newer Pro release.
        $current = (string) get_option('hgcs_db_version', '0');
        if (version_compare($current, HGCSF_DB_VERSION, '<')) {
            update_option('hgcs_db_version', HGCSF_DB_VERSION);
        }
    }

    public static function create_tables() {
        global $wpdb;

        require_once ABSPATH . 'wp-admin/includes/upgrade.php';

        $charset = $wpdb->get_charset_collate();
        $sliders = $wpdb->prefix . 'hgcs_sliders';
        $slides  = $wpdb->prefix . 'hgcs_slides';
        $stats   = $wpdb->prefix . 'hgcs_stats';

        dbDelta("CREATE TABLE {$sliders} (
            id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
            name varchar(190) NOT NULL DEFAULT '',
            status varchar(20) NOT NULL DEFAULT 'active',
            settings longtext NOT NULL,
            created_at datetime NOT NULL,
            updated_at datetime NOT NULL,
            PRIMARY KEY  (id),
            KEY status (status)
        ) {$charset};");

        dbDelta("CREATE TABLE {$slides} (
            id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
            slider_id bigint(20) unsigned NOT NULL,
            coupon_id bigint(20) unsigned NOT NULL,
            sort_order int(11) NOT NULL DEFAULT 0,
            status tinyint(1) NOT NULL DEFAULT 1,
            badge_text varchar(190) NOT NULL DEFAULT '',
            headline varchar(255) NOT NULL DEFAULT '',
            description text NOT NULL,
            theme varchar(30) NOT NULL DEFAULT '',
            link_url varchar(500) NOT NULL DEFAULT '',
            bg_image_id bigint(20) unsigned NOT NULL DEFAULT 0,
            side_image_id bigint(20) unsigned NOT NULL DEFAULT 0,
            show_from datetime DEFAULT NULL,
            show_until datetime DEFAULT NULL,
            PRIMARY KEY  (id),
            KEY slider_order (slider_id,sort_order),
            KEY coupon_id (coupon_id)
        ) {$charset};");

        // Created only so the schema matches Pro. The Free edition never reads or writes it.
        dbDelta("CREATE TABLE {$stats} (
            id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
            slider_id bigint(20) unsigned NOT NULL,
            coupon_id bigint(20) unsigned NOT NULL,
            stat_date date NOT NULL,
            event varchar(10) NOT NULL,
            total int(10) unsigned NOT NULL DEFAULT 0,
            PRIMARY KEY  (id),
            UNIQUE KEY uniq_stat (slider_id,coupon_id,stat_date,event),
            KEY stat_date (stat_date)
        ) {$charset};");
    }

    /**
     * Creates one default slider (showing all valid coupons) when none exists.
     */
    public static function create_default_slider() {
        global $wpdb;

        $table = $wpdb->prefix . 'hgcs_sliders';
        $count = (int) $wpdb->get_var("SELECT COUNT(*) FROM {$wpdb->prefix}hgcs_sliders"); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared

        if ($count > 0) {
            return;
        }

        // Defaults live in the helpers class, which may not be loaded during activation.
        require_once HGCSF_DIR . 'includes/class-hgcsf-helpers.php';

        $now = current_time('mysql', true);

        $wpdb->insert($table, array(
            'name'       => 'Default Slider',
            'status'     => 'active',
            'settings'   => wp_json_encode(HGCSF_Helpers::slider_defaults()),
            'created_at' => $now,
            'updated_at' => $now,
        ));

        $saved = get_option('hgcs_settings', array());
        $saved = is_array($saved) ? $saved : array();
        $saved = wp_parse_args($saved, HGCSF_Helpers::global_defaults());
        $saved['default_slider'] = (int) $wpdb->insert_id;
        update_option('hgcs_settings', $saved);
    }
}
