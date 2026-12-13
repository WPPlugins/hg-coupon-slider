<?php
if (!defined('ABSPATH')) {
    exit;
}

/**
 * Free/Pro conflict detection.
 *
 * - If the Pro edition is running, this plugin stays completely inert and
 *   explains why. It never touches Pro.
 * - It offers a safe, user-initiated way to deactivate the Free plugin itself
 *   (never Pro, and never any data).
 */
class HGCSF_Conflict {

    const PRO_BASENAME = 'hg-coupon-slider-pro/hg-coupon-slider-pro.php';

    public static function init() {
        add_action('admin_notices', array(__CLASS__, 'notices'));
        add_action('admin_post_hgcsf_deactivate_self', array(__CLASS__, 'handle_deactivate_self'));
    }

    /**
     * Pro defines HGCS_VERSION and declares HGCS_* classes while it loads.
     */
    public static function pro_is_running() {
        return defined('HGCS_VERSION') || class_exists('HGCS_Install', false);
    }

    public static function pro_is_installed() {
        return file_exists(WP_PLUGIN_DIR . '/' . self::PRO_BASENAME);
    }

    public static function notices() {
        if (!current_user_can('activate_plugins')) {
            return;
        }

        if (self::pro_is_running()) {
            $url = wp_nonce_url(admin_url('admin-post.php?action=hgcsf_deactivate_self'), 'hgcsf_deactivate_self');
            ?>
            <div class="notice notice-error">
                <p>
                    <strong><?php esc_html_e('HG Coupon Slider is paused.', 'hg-coupon-slider'); ?></strong>
                    <?php esc_html_e('HG Coupon Slider (Pro) is active, so the Free edition is not running to avoid duplicate sliders and conflicts. Your sliders, slides and settings are shared and untouched. You can safely deactivate the Free edition; no data is deleted.', 'hg-coupon-slider'); ?>
                </p>
                <p><a href="<?php echo esc_url($url); ?>" class="button button-primary"><?php esc_html_e('Deactivate HG Coupon Slider', 'hg-coupon-slider'); ?></a></p>
            </div>
            <?php
            return;
        }

        if (!self::pro_is_installed()) {
            return;
        }

        $screen = function_exists('get_current_screen') ? get_current_screen() : null;
        $id     = $screen ? (string) $screen->id : '';

        if ('plugins' !== $id && false === strpos($id, 'hgcsf')) {
            return;
        }

        echo '<div class="notice notice-info"><p>' . esc_html__('HG Coupon Slider (Pro) is also installed but not active. To switch to Pro, deactivate this Free edition first, then activate Pro. Your sliders and settings are shared, so nothing is lost. Never run both at the same time.', 'hg-coupon-slider') . '</p></div>';
    }

    /**
     * Deactivates only this plugin, after a nonce and capability check.
     */
    public static function handle_deactivate_self() {
        if (!current_user_can('activate_plugins')) {
            wp_die(esc_html__('You do not have permission to do this.', 'hg-coupon-slider'), '', array('response' => 403));
        }

        check_admin_referer('hgcsf_deactivate_self');

        deactivate_plugins(plugin_basename(HGCSF_FILE));

        wp_safe_redirect(admin_url('plugins.php'));
        exit;
    }
}
