<?php
/**
 * Uninstall handler.
 *
 * The Free edition shares its tables, options and settings with the Pro
 * edition. Data is therefore removed only when BOTH are true:
 *   1. "Delete all data on uninstall" was switched on in Settings, and
 *   2. the Pro plugin is not installed on this site (active or not).
 * Otherwise nothing is deleted, so switching between Free and Pro is safe.
 *
 * @package HG_Coupon_Slider
 */

if (!defined('WP_UNINSTALL_PLUGIN')) {
    exit;
}

/**
 * Removes the plugin data of the current site when allowed.
 */
function hgcsf_uninstall_site() {
    global $wpdb;

    delete_transient('hgcs_coupon_pool');

    // Never touch shared data while the Pro plugin is installed.
    if (file_exists(WP_PLUGIN_DIR . '/hg-coupon-slider-pro/hg-coupon-slider-pro.php')) {
        return;
    }

    $settings = get_option('hgcs_settings', array());

    if (!is_array($settings) || empty($settings['remove_data'])) {
        return;
    }

    $wpdb->query("DROP TABLE IF EXISTS {$wpdb->prefix}hgcs_stats"); // phpcs:ignore WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table names built from $wpdb->prefix
    $wpdb->query("DROP TABLE IF EXISTS {$wpdb->prefix}hgcs_slides"); // phpcs:ignore WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL.InterpolatedNotPrepared
    $wpdb->query("DROP TABLE IF EXISTS {$wpdb->prefix}hgcs_sliders"); // phpcs:ignore WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL.InterpolatedNotPrepared

    delete_option('hgcs_settings');
    delete_option('hgcs_db_version');
}

if (is_multisite()) {
    foreach (get_sites(array('fields' => 'ids', 'number' => 0)) as $hgcsf_site_id) {
        switch_to_blog($hgcsf_site_id);
        hgcsf_uninstall_site();
        restore_current_blog();
    }
} else {
    hgcsf_uninstall_site();
}
