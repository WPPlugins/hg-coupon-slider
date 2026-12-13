<?php
/**
 * Plugin Name:       HG Coupon Slider
 * Plugin URI:        https://hgcode.dev/product/hg-coupon-slider/
 * Description:       Show your WooCommerce coupons in a beautiful, animated slider with one-click apply.
 * Version:           2.0.0
 * Requires at least: 6.5
 * Requires PHP:      7.4
 * Requires Plugins:  woocommerce
 * Author:            HG
 * Author URI:        https://hgcode.dev
 * License:           GPLv2 or later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       hg-coupon-slider
 * Domain Path:       /languages
 *
 * @package HG_Coupon_Slider
 */

if (!defined('ABSPATH')) {
    exit;
}

define('HGCSF_VERSION', '2.0.0');
define('HGCSF_DB_VERSION', '2');
define('HGCSF_FILE', __FILE__);
define('HGCSF_DIR', plugin_dir_path(__FILE__));
define('HGCSF_URL', plugin_dir_url(__FILE__));

/*
 * Upgrade link configuration.
 *
 * Replace the placeholder below with the real Pro purchase page, or define
 * HGCSF_PRO_URL in wp-config.php before this plugin loads. While the value is
 * not a valid http(s) address, upgrade links stay inert (they point to "#").
 */
if (!defined('HGCSF_PRO_URL')) {
    define('HGCSF_PRO_URL', 'https://hgcode.dev/product/hg-coupon-slider/');
}

// Always loaded: small classes needed for activation and conflict detection.
require_once HGCSF_DIR . 'includes/class-hgcsf-install.php';
require_once HGCSF_DIR . 'includes/class-hgcsf-conflict.php';

register_activation_hook(__FILE__, array('HGCSF_Install', 'activate'));

/**
 * Starts the plugin unless the Pro edition is running.
 *
 * The Pro plugin defines HGCS_VERSION while it loads, which is before
 * plugins_loaded, so the check is reliable regardless of load order.
 */
function hgcsf_boot() {
    HGCSF_Conflict::init();

    if (HGCSF_Conflict::pro_is_running()) {
        return; // Stay inert: no hooks, shortcode, REST routes or cron events.
    }

    require_once HGCSF_DIR . 'includes/class-hgcsf-helpers.php';
    require_once HGCSF_DIR . 'includes/class-hgcsf-data.php';
    require_once HGCSF_DIR . 'includes/class-hgcsf-frontend.php';

    add_action('init', array('HGCSF_Install', 'maybe_upgrade'), 5);

    HGCSF_Frontend::init();

    if (is_admin()) {
        require_once HGCSF_DIR . 'includes/class-hgcsf-admin.php';
        HGCSF_Admin::init();
    }
}

add_action('plugins_loaded', 'hgcsf_boot', 20);
