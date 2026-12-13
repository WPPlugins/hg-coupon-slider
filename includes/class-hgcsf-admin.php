<?php
if (!defined('ABSPATH')) {
    exit;
}

/**
 * Admin panel. The plugin manages one slider; every handler reads only the
 * fields this edition provides and keeps any other stored value untouched.
 */
class HGCSF_Admin {

    public static function init() {
        add_action('admin_menu', array(__CLASS__, 'menu'));
        add_action('admin_enqueue_scripts', array(__CLASS__, 'assets'));
        add_action('admin_notices', array(__CLASS__, 'wc_notice'));
        add_filter('plugin_action_links_' . plugin_basename(HGCSF_FILE), array(__CLASS__, 'action_links'));

        foreach (array('save_slider', 'save_settings', 'flush_cache') as $action) {
            add_action('admin_post_hgcsf_' . $action, array(__CLASS__, 'handle_' . $action));
        }
    }

    /* ---------------------------------------------------------------------
     * Menu & assets
     * ------------------------------------------------------------------ */

    public static function menu() {
        $cap = HGCSF_Helpers::capability();

        add_menu_page(
            __('Coupon Slider', 'hg-coupon-slider'),
            __('Coupon Slider', 'hg-coupon-slider'),
            $cap,
            'hgcsf',
            array(__CLASS__, 'page_edit'),
            'dashicons-images-alt2',
            56
        );

        add_submenu_page('hgcsf', __('Slider', 'hg-coupon-slider'), __('Slider', 'hg-coupon-slider'), $cap, 'hgcsf', array(__CLASS__, 'page_edit'));
        add_submenu_page('hgcsf', __('Settings', 'hg-coupon-slider'), __('Settings', 'hg-coupon-slider'), $cap, 'hgcsf-settings', array(__CLASS__, 'page_settings'));

        if (self::has_pro_url()) {
            add_submenu_page(
                'hgcsf',
                __('Upgrade to Pro', 'hg-coupon-slider'),
                '<span style="color:#f59e0b;font-weight:600">&#9733; ' . esc_html__('Upgrade to Pro', 'hg-coupon-slider') . '</span>',
                $cap,
                'hgcsf-upgrade',
                array(__CLASS__, 'page_upgrade')
            );
        }
    }

    public static function assets($hook) {
        if (false === strpos((string) $hook, 'hgcsf')) {
            return;
        }

        wp_enqueue_style('hgcsf-frontend', HGCSF_URL . 'assets/css/frontend.css', array(), HGCSF_VERSION);
        wp_enqueue_style('hgcsf-admin', HGCSF_URL . 'assets/css/admin.css', array('hgcsf-frontend'), HGCSF_VERSION);
        wp_enqueue_script('hgcsf-admin', HGCSF_URL . 'assets/js/admin.js', array('jquery', 'jquery-ui-sortable'), HGCSF_VERSION, true);

        $themes = array();
        foreach (HGCSF_Helpers::themes() as $key => $theme) {
            $themes[$key] = array('colors' => $theme['colors'], 'tone' => $theme['tone']);
        }

        wp_localize_script('hgcsf-admin', 'HGCSFAdmin', array(
            'themes' => $themes,
            'icons'  => HGCSF_Helpers::icon_paths(),
            'i18n'   => array(
                'save'     => __('Save', 'hg-coupon-slider'),
                'on'       => __('On', 'hg-coupon-slider'),
                'expires'  => __('Expires:', 'hg-coupon-slider'),
                'minSpend' => __('Min. spend', 'hg-coupon-slider'),
                'usesLeft' => __('25 uses left', 'hg-coupon-slider'),
                'copied'   => __('Copied!', 'hg-coupon-slider'),
                'confirm'  => __('Are you sure?', 'hg-coupon-slider'),
            ),
        ));
    }

    public static function action_links($links) {
        $mine = array(
            '<a href="' . esc_url(self::url('hgcsf')) . '">' . esc_html__('Sliders', 'hg-coupon-slider') . '</a>',
            '<a href="' . esc_url(self::url('hgcsf-settings')) . '">' . esc_html__('Settings', 'hg-coupon-slider') . '</a>',
            self::has_pro_url() ? '<a href="' . esc_url(self::url('hgcsf-upgrade')) . '" style="color:#d97706;font-weight:600">' . esc_html__('Upgrade to Pro', 'hg-coupon-slider') . '</a>' : '',
        );
        return array_merge($mine, $links);
    }

    public static function wc_notice() {
        if (class_exists('WooCommerce')) {
            return;
        }
        $screen = function_exists('get_current_screen') ? get_current_screen() : null;
        if ($screen && false !== strpos((string) $screen->id, 'hgcsf')) {
            echo '<div class="notice notice-error"><p>' . esc_html__('HG Coupon Slider requires WooCommerce to be installed and active.', 'hg-coupon-slider') . '</p></div>';
        }
    }

    /* ---------------------------------------------------------------------
     * Small utilities
     * ------------------------------------------------------------------ */

    private static function url($page, $args = array()) {
        return add_query_arg(array_merge(array('page' => $page), $args), admin_url('admin.php'));
    }

    private static function redirect($page, $args, $notice) {
        $args['hgcsf_notice'] = $notice;
        wp_safe_redirect(self::url($page, $args));
        exit;
    }

    private static function require_cap() {
        if (!current_user_can(HGCSF_Helpers::capability())) {
            wp_die(esc_html__('You do not have permission to do this.', 'hg-coupon-slider'), '', array('response' => 403));
        }
    }

    private static function notices() {
        $map = array(
            'saved'   => array('success', __('Changes saved.', 'hg-coupon-slider')),
            'created' => array('success', __('Slider created.', 'hg-coupon-slider')),
            'flushed' => array('success', __('Coupon cache cleared.', 'hg-coupon-slider')),
            'error'   => array('error', __('Something went wrong. Please try again.', 'hg-coupon-slider')),
        );

        $key = isset($_GET['hgcsf_notice']) ? sanitize_key(wp_unslash($_GET['hgcsf_notice'])) : ''; // phpcs:ignore WordPress.Security.NonceVerification

        if (isset($map[$key])) {
            printf('<div class="notice notice-%s is-dismissible"><p>%s</p></div>', esc_attr($map[$key][0]), esc_html($map[$key][1]));
        }
    }

    private static function coupon_label($coupon_id) {
        $title = get_the_title($coupon_id);
        if ('' === $title) {
            /* translators: %d: coupon ID */
            return sprintf(__('#%d (deleted)', 'hg-coupon-slider'), $coupon_id);
        }
        return $title;
    }

    /* ---------------------------------------------------------------------
     * Shared layout
     * ------------------------------------------------------------------ */

    private static function header($title, $subtitle = '', $actions = '') {
        $current = isset($_GET['page']) ? sanitize_key(wp_unslash($_GET['page'])) : 'hgcsf'; // phpcs:ignore WordPress.Security.NonceVerification
        $nav     = array(
            'hgcsf'          => array(__('Slider', 'hg-coupon-slider'), 'dashicons-images-alt2'),
            'hgcsf-settings' => array(__('Settings', 'hg-coupon-slider'), 'dashicons-admin-generic'),
        );
        ?>
        <header class="hgcs-hero">
            <div class="hgcs-hero-main">
                <span class="hgcs-hero-icon dashicons dashicons-images-alt2" aria-hidden="true"></span>
                <div class="hgcs-hero-text">
                    <h1>
                        <?php echo esc_html($title); ?>
                        <span class="hgcs-version">v<?php echo esc_html(HGCSF_VERSION); ?></span>
                    </h1>
                    <?php if ('' !== $subtitle) : ?>
                        <p><?php echo esc_html($subtitle); ?></p>
                    <?php endif; ?>
                </div>
                <div class="hgcs-hero-actions">
                    <?php echo $actions; // phpcs:ignore WordPress.Security.EscapeOutput -- built by escaped code ?>
                </div>
            </div>
            <nav class="hgcs-nav" aria-label="<?php esc_attr_e('Coupon Slider', 'hg-coupon-slider'); ?>">
                <?php foreach ($nav as $page => $item) : ?>
                    <a href="<?php echo esc_url(self::url($page)); ?>" class="<?php echo $page === $current ? 'is-active' : ''; ?>">
                        <span class="dashicons <?php echo esc_attr($item[1]); ?>" aria-hidden="true"></span>
                        <?php echo esc_html($item[0]); ?>
                    </a>
                <?php endforeach; ?>
            </nav>
        </header>
        <hr class="wp-header-end">
        <?php
    }

    private static function footer() {
        ?>
        <footer class="hgcs-footer">
            <?php
            printf(
                /* translators: 1: plugin name and version, 2: developer link */
                esc_html__('%1$s, developed by %2$s', 'hg-coupon-slider'),
                esc_html('HG Coupon Slider v' . HGCSF_VERSION),
                '<a href="https://hgcode.dev" target="_blank" rel="noopener noreferrer">HG</a>'
            );
            ?>
        </footer>
        <?php
    }

    /* Field helpers --------------------------------------------------------- */

    private static function row($label, $control, $desc = '') {
        echo '<div class="hgcs-field"><div class="hgcs-field-label">' . esc_html($label) . '</div><div class="hgcs-field-control">';
        echo $control; // phpcs:ignore WordPress.Security.EscapeOutput -- built by escaped helpers
        if ('' !== $desc) {
            echo '<p class="description">' . esc_html($desc) . '</p>';
        }
        echo '</div></div>';
    }

    private static function f_text($key, $s) {
        return sprintf('<input type="text" class="regular-text" name="hgcs[%1$s]" value="%2$s">', esc_attr($key), esc_attr($s[$key]));
    }

    private static function f_number($key, $s, $min, $max, $step = 1) {
        return sprintf(
            '<input type="number" class="small-text" name="hgcs[%1$s]" value="%2$s" min="%3$d" max="%4$d" step="%5$d">',
            esc_attr($key),
            esc_attr($s[$key]),
            (int) $min,
            (int) $max,
            (int) $step
        );
    }

    private static function f_select($key, $s, $options) {
        $html = sprintf('<select name="hgcs[%s]">', esc_attr($key));
        foreach ($options as $value => $label) {
            $html .= sprintf('<option value="%s"%s>%s</option>', esc_attr($value), selected((string) $s[$key], (string) $value, false), esc_html($label));
        }
        return $html . '</select>';
    }

    private static function f_switch($key, $s) {
        return sprintf(
            '<label class="hgcs-switch"><input type="checkbox" name="hgcs[%s]" value="1"%s><span></span></label>',
            esc_attr($key),
            checked(!empty($s[$key]), true, false)
        );
    }

    private static function f_radios($key, $s, $options) {
        $html = '';
        foreach ($options as $value => $label) {
            $html .= sprintf(
                '<label class="hgcs-choice"><input type="radio" name="hgcs[%1$s]" value="%2$s"%3$s><span class="hgcs-choice-box">%4$s</span></label>',
                esc_attr($key),
                esc_attr($value),
                checked($s[$key], $value, false),
                esc_html($label)
            );
        }
        return $html;
    }

    private static function has_pro_url() {
        return '#' !== HGCSF_Helpers::upgrade_url();
    }

    /* ---------------------------------------------------------------------
     * Page: upgrade (read-only comparison, one link)
     * ------------------------------------------------------------------ */

    public static function page_upgrade() {
        if (!self::has_pro_url()) {
            return;
        }

        $yes  = '<span class="hgcsf-yes" aria-label="' . esc_attr__('Included', 'hg-coupon-slider') . '">&#10003;</span>';
        $no   = '<span class="hgcsf-no" aria-label="' . esc_attr__('Not included', 'hg-coupon-slider') . '">&ndash;</span>';
        $rows = array(
            array(__('Coupon slider with shortcode', 'hg-coupon-slider'), $yes, $yes),
            array(__('Pick coupons, reorder, include all valid coupons', 'hg-coupon-slider'), $yes, $yes),
            array(__('Copy button and one-click apply to cart', 'hg-coupon-slider'), $yes, $yes),
            array(__('Autoplay, arrows, dots, progress bar, swipe', 'hg-coupon-slider'), $yes, $yes),
            array(__('Expiry, remaining uses and minimum spend badges', 'hg-coupon-slider'), $yes, $yes),
            array(__('Color themes', 'hg-coupon-slider'), esc_html__('3', 'hg-coupon-slider'), esc_html__('8 + custom colors', 'hg-coupon-slider')),
            array(__('Popup display with triggers and rules', 'hg-coupon-slider'), $no, $yes),
            array(__('Per-slide text, theme, images and schedule', 'hg-coupon-slider'), $no, $yes),
            array(__('Background and side images', 'hg-coupon-slider'), $no, $yes),
            array(__('Countdown timer', 'hg-coupon-slider'), $no, $yes),
            array(__('Sorting, slide limit and checkout redirect', 'hg-coupon-slider'), $no, $yes),
            array(__('Analytics: views, copies, apply clicks, CSV export', 'hg-coupon-slider'), $no, $yes),
            array(__('Custom CSS', 'hg-coupon-slider'), $no, $yes),
        );
        ?>
        <div class="wrap hgcs-wrap">
            <?php self::header(
                __('Upgrade to Pro', 'hg-coupon-slider'),
                __('Compare Free and Pro, then upgrade when you are ready.', 'hg-coupon-slider'),
                '<a href="' . esc_url(HGCSF_Helpers::upgrade_url()) . '" class="hgcsf-upgrade-btn hgcsf-upgrade-btn--lg" target="_blank" rel="noopener noreferrer">&#9733; ' . esc_html__('Upgrade Now', 'hg-coupon-slider') . '</a>'
            ); ?>

            <div class="hgcs-card-ui">
                <table class="widefat striped hgcsf-compare">
                    <thead>
                        <tr>
                            <th><?php esc_html_e('Feature', 'hg-coupon-slider'); ?></th>
                            <th><?php esc_html_e('Free', 'hg-coupon-slider'); ?></th>
                            <th><?php esc_html_e('Pro', 'hg-coupon-slider'); ?></th>
                        </tr>
                    </thead>
                    <tbody>
                    <?php foreach ($rows as $row) : ?>
                        <tr>
                            <td><?php echo esc_html($row[0]); ?></td>
                            <td><?php echo wp_kses_post($row[1]); ?></td>
                            <td><?php echo wp_kses_post($row[2]); ?></td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
                <p class="description"><?php esc_html_e('Pro is a separate plugin. It uses the same data, so you can switch without losing sliders or settings.', 'hg-coupon-slider'); ?></p>
            </div>
            <?php self::footer(); ?>
        </div>
        <?php
    }

    /* ---------------------------------------------------------------------
     * Page: edit slider
     * ------------------------------------------------------------------ */

    private static function slide_row($i, $slide, $coupons) {
        $d = array('id' => 0, 'coupon_id' => 0, 'status' => 1);

        if ($slide) {
            $d = array_merge($d, array(
                'id'        => (int) $slide->id,
                'coupon_id' => (int) $slide->coupon_id,
                'status'    => (int) $slide->status,
            ));
        }

        $n        = 'slides[' . $i . ']';
        $selected = (int) $d['coupon_id'];
        ?>
        <li class="hgcs-row">
            <div class="hgcs-row-head">
                <span class="hgcs-handle dashicons dashicons-menu" title="<?php esc_attr_e('Drag to reorder', 'hg-coupon-slider'); ?>"></span>
                <input type="hidden" name="<?php echo esc_attr($n); ?>[id]" value="<?php echo esc_attr($d['id']); ?>">
                <select name="<?php echo esc_attr($n); ?>[coupon_id]" class="hgcs-coupon-select">
                    <option value="0"><?php esc_html_e('Select a coupon&hellip;', 'hg-coupon-slider'); ?></option>
                    <?php if ($selected && !isset($coupons[$selected])) : ?>
                        <option value="<?php echo esc_attr($selected); ?>" selected><?php echo esc_html(self::coupon_label($selected)); ?></option>
                    <?php endif; ?>
                    <?php foreach ($coupons as $cid => $title) : ?>
                        <option value="<?php echo esc_attr($cid); ?>"<?php selected($selected, $cid); ?>><?php echo esc_html($title); ?></option>
                    <?php endforeach; ?>
                </select>
                <label class="hgcs-inline-check">
                    <input type="checkbox" name="<?php echo esc_attr($n); ?>[status]" value="1"<?php checked((int) $d['status'], 1); ?>>
                    <?php esc_html_e('Enabled', 'hg-coupon-slider'); ?>
                </label>
                <button type="button" class="button-link hgcs-remove"><?php esc_html_e('Remove', 'hg-coupon-slider'); ?></button>
            </div>
        </li>
        <?php
    }

    public static function page_edit() {
        $slider  = HGCSF_Data::free_slider();
        $s       = HGCSF_Helpers::effective($slider ? $slider->settings : HGCSF_Helpers::slider_defaults());
        $name    = $slider ? $slider->name : __('Default Slider', 'hg-coupon-slider');
        $status  = $slider ? $slider->status : 'active';
        $slides  = $slider ? HGCSF_Data::get_slides($slider->id) : array();
        $coupons = HGCSF_Data::get_coupon_options();
        $themes  = HGCSF_Helpers::themes();
        ?>
        <div class="wrap hgcs-wrap">
            <?php self::header(
                __('Coupon Slider', 'hg-coupon-slider'),
                __('Pick coupons, tweak the design and watch the live preview update.', 'hg-coupon-slider'),
                self::has_pro_url() ? '<a href="' . esc_url(self::url('hgcsf-upgrade')) . '" class="hgcsf-upgrade-btn">&#9733; ' . esc_html__('Upgrade to Pro', 'hg-coupon-slider') . '</a>' : ''
            ); ?>
            <?php self::notices(); ?>

            <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" id="hgcs-edit-form">
                <input type="hidden" name="action" value="hgcsf_save_slider">
                <?php wp_nonce_field('hgcsf_save_slider'); ?>

                <div class="hgcs-topbar">
                    <input type="text" name="slider_name" value="<?php echo esc_attr($name); ?>" class="hgcs-name" placeholder="<?php esc_attr_e('Slider name', 'hg-coupon-slider'); ?>" required>
                    <select name="slider_status">
                        <option value="active"<?php selected($status, 'active'); ?>><?php esc_html_e('Active', 'hg-coupon-slider'); ?></option>
                        <option value="draft"<?php selected($status, 'draft'); ?>><?php esc_html_e('Draft', 'hg-coupon-slider'); ?></option>
                    </select>
                    <?php if ($slider) : ?>
                        <span class="hgcs-shortcode">
                            <code>[hgcsf_coupon_slider]</code>
                            <button type="button" class="button button-small hgcs-copy-text" data-copy="[hgcsf_coupon_slider]"><?php esc_html_e('Copy', 'hg-coupon-slider'); ?></button>
                        </span>
                    <?php endif; ?>
                    <button type="submit" class="button button-primary button-large"><?php esc_html_e('Save slider', 'hg-coupon-slider'); ?></button>
                </div>

                <div class="hgcs-preview-box" id="hgcs-preview-box">
                    <div class="hgcs-preview-title"><?php esc_html_e('Live preview', 'hg-coupon-slider'); ?></div>
                    <div class="hgcs-preview-stage">
                        <div id="hgcs-preview" class="hgcs-slider"></div>
                    </div>
                </div>

                <nav class="hgcs-tabs" role="tablist">
                    <button type="button" class="is-active" data-tab="slides"><?php esc_html_e('Slides', 'hg-coupon-slider'); ?></button>
                    <button type="button" data-tab="design"><?php esc_html_e('Design', 'hg-coupon-slider'); ?></button>
                    <button type="button" data-tab="content"><?php esc_html_e('Content', 'hg-coupon-slider'); ?></button>
                    <button type="button" data-tab="behavior"><?php esc_html_e('Behavior', 'hg-coupon-slider'); ?></button>
                </nav>

                <!-- Slides -->
                <div class="hgcs-panel is-active" data-panel="slides">
                    <?php self::row(
                        __('Include all valid coupons', 'hg-coupon-slider'),
                        self::f_switch('include_all', $s),
                        __('Automatically show every active, unexpired coupon that is not listed below. Coupons restricted to specific e-mail addresses are never added automatically.', 'hg-coupon-slider')
                    ); ?>

                    <div class="hgcs-field hgcs-field-wide">
                        <div class="hgcs-field-label"><?php esc_html_e('Slides', 'hg-coupon-slider'); ?></div>
                        <div class="hgcs-field-control">
                            <p class="description"><?php esc_html_e('Pick coupons, drag to reorder and enable or disable each slide. Slide text and design come from the settings in the other tabs.', 'hg-coupon-slider'); ?></p>
                            <ul id="hgcs-slides" class="hgcs-rows">
                                <?php foreach ($slides as $i => $slide) {
                                    self::slide_row($i, $slide, $coupons);
                                } ?>
                            </ul>
                            <button type="button" class="button" id="hgcs-add-slide"><?php esc_html_e('Add slide', 'hg-coupon-slider'); ?></button>
                        </div>
                    </div>

                    <script type="text/html" id="hgcs-slide-template">
                        <?php self::slide_row('__INDEX__', null, $coupons); ?>
                    </script>
                </div>

                <!-- Design -->
                <div class="hgcs-panel" data-panel="design">
                    <?php
                    self::row(__('Layout', 'hg-coupon-slider'), self::f_radios('layout', $s, array(
                        'split'    => __('Split', 'hg-coupon-slider'),
                        'centered' => __('Centered', 'hg-coupon-slider'),
                    )));

                    ob_start();
                    echo '<div class="hgcs-swatches">';
                    foreach ($themes as $key => $theme) {
                        $c = $theme['colors'];
                        printf(
                            '<label class="hgcs-swatch"><input type="radio" name="hgcs[theme]" value="%1$s"%2$s><span class="hgcs-swatch-box" style="background:linear-gradient(135deg,%3$s,%4$s,%5$s)"></span><em>%6$s</em></label>',
                            esc_attr($key),
                            checked($s['theme'], $key, false),
                            esc_attr($c[0]),
                            esc_attr($c[1]),
                            esc_attr($c[2]),
                            esc_html($theme['label'])
                        );
                    }
                    echo '</div>';
                    self::row(__('Color theme', 'hg-coupon-slider'), ob_get_clean());

                    self::row(__('Animated gradient', 'hg-coupon-slider'), self::f_switch('animated', $s));
                    self::row(__('Corner radius', 'hg-coupon-slider'), self::f_number('radius', $s, 0, 48) . ' px');
                    self::row(__('Drop shadow', 'hg-coupon-slider'), self::f_switch('shadow', $s));
                    self::row(__('Decorative circles', 'hg-coupon-slider'), self::f_switch('decoration', $s));
                    ?>
                </div>

                <!-- Content -->
                <div class="hgcs-panel" data-panel="content">
                    <?php
                    self::row(__('Badge text', 'hg-coupon-slider'), self::f_text('badge_text', $s), __('Leave empty to hide the badge.', 'hg-coupon-slider'));
                    self::row(__('Badge icon', 'hg-coupon-slider'), self::f_select('badge_icon', $s, array(
                        'none'   => __('No icon', 'hg-coupon-slider'),
                        'fire'   => __('Flame', 'hg-coupon-slider'),
                        'tag'    => __('Tag', 'hg-coupon-slider'),
                        'star'   => __('Star', 'hg-coupon-slider'),
                        'bolt'   => __('Lightning', 'hg-coupon-slider'),
                        'gift'   => __('Gift', 'hg-coupon-slider'),
                        'ticket' => __('Ticket', 'hg-coupon-slider'),
                    )));
                    self::row(
                        __('Description', 'hg-coupon-slider'),
                        '<textarea name="hgcs[description]" rows="3" class="large-text">' . esc_textarea($s['description']) . '</textarea>'
                    );
                    self::row(
                        __('Default headline ending', 'hg-coupon-slider'),
                        self::f_text('default_suffix', $s),
                        __('Used after "Save 20% On" when a coupon has no description of its own.', 'hg-coupon-slider')
                    );
                    self::row(__('Copy button label', 'hg-coupon-slider'), self::f_text('copy_label', $s));
                    self::row(__('Copied button label', 'hg-coupon-slider'), self::f_text('copied_label', $s));
                    self::row(__('Hint text', 'hg-coupon-slider'), self::f_text('hint_text', $s));
                    self::row(__('Hint text after copying', 'hg-coupon-slider'), self::f_text('copied_hint', $s));
                    self::row(
                        __('Show "Apply" button', 'hg-coupon-slider'),
                        self::f_switch('show_apply', $s),
                        __('Adds the coupon to the cart in one click.', 'hg-coupon-slider')
                    );
                    self::row(__('Apply button label', 'hg-coupon-slider'), self::f_text('apply_label', $s));

                    self::row(__('Show expiry date', 'hg-coupon-slider'), self::f_switch('show_expiry', $s));
                    self::row(__('Show remaining uses', 'hg-coupon-slider'), self::f_switch('show_usage', $s), __('Only for coupons with a usage limit.', 'hg-coupon-slider'));
                    self::row(__('Show minimum spend', 'hg-coupon-slider'), self::f_switch('show_min_spend', $s));
                    ?>
                </div>

                <!-- Behavior -->
                <div class="hgcs-panel" data-panel="behavior">
                    <?php
                    self::row(__('Autoplay', 'hg-coupon-slider'), self::f_switch('autoplay', $s));
                    self::row(__('Delay between slides', 'hg-coupon-slider'), self::f_number('delay', $s, 1500, 60000, 500) . ' ms');
                    self::row(__('Transition', 'hg-coupon-slider'), self::f_select('transition', $s, array(
                        'slide' => __('Slide', 'hg-coupon-slider'),
                        'fade'  => __('Fade', 'hg-coupon-slider'),
                    )));
                    self::row(__('Transition speed', 'hg-coupon-slider'), self::f_number('speed', $s, 150, 3000, 50) . ' ms');
                    self::row(__('Loop', 'hg-coupon-slider'), self::f_switch('loop', $s));
                    self::row(__('Pause on hover', 'hg-coupon-slider'), self::f_switch('pause_hover', $s));
                    self::row(__('Navigation arrows', 'hg-coupon-slider'), self::f_switch('arrows', $s));
                    self::row(__('Pagination dots', 'hg-coupon-slider'), self::f_switch('dots', $s));
                    self::row(__('Progress bar', 'hg-coupon-slider'), self::f_switch('progress', $s));
                    self::row(__('Touch swipe', 'hg-coupon-slider'), self::f_switch('swipe', $s));
                    ?>
                </div>

                <p class="submit">
                    <button type="submit" class="button button-primary button-large"><?php esc_html_e('Save slider', 'hg-coupon-slider'); ?></button>
                </p>
            </form>
            <?php self::footer(); ?>
        </div>
        <?php
    }

    /* ---------------------------------------------------------------------
     * Page: settings
     * ------------------------------------------------------------------ */

    public static function page_settings() {
        $g     = HGCSF_Helpers::get_global();
        $flush = wp_nonce_url(add_query_arg('action', 'hgcsf_flush_cache', admin_url('admin-post.php')), 'hgcsf_flush_cache');

        $field = function ($key, $type = 'switch') use ($g) {
            if ('switch' === $type) {
                return sprintf(
                    '<label class="hgcs-switch"><input type="checkbox" name="hgcs_global[%s]" value="1"%s><span></span></label>',
                    esc_attr($key),
                    checked(!empty($g[$key]), true, false)
                );
            }
            return sprintf('<input type="number" class="small-text" min="0" name="hgcs_global[%s]" value="%s">', esc_attr($key), esc_attr($g[$key]));
        };
        ?>
        <div class="wrap hgcs-wrap">
            <?php self::header(
                __('Settings', 'hg-coupon-slider'),
                __('Global options for caching and coupon filtering.', 'hg-coupon-slider')
            ); ?>
            <?php self::notices(); ?>

            <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
                <input type="hidden" name="action" value="hgcsf_save_settings">
                <?php wp_nonce_field('hgcsf_save_settings'); ?>

                <div class="hgcs-card-ui">
                    <h2><?php esc_html_e('General', 'hg-coupon-slider'); ?></h2>
                    <?php
                    self::row(
                        __('Hide exhausted coupons', 'hg-coupon-slider'),
                        $field('exclude_exhausted'),
                        __('Do not show coupons that reached their usage limit.', 'hg-coupon-slider')
                    );
                    self::row(
                        __('Hide e-mail restricted coupons', 'hg-coupon-slider'),
                        $field('exclude_restricted'),
                        __('Keeps private coupons out of automatically included slides.', 'hg-coupon-slider')
                    );
                    self::row(
                        __('Cache coupon data', 'hg-coupon-slider'),
                        $field('cache_minutes', 'number') . ' ' . esc_html__('minutes', 'hg-coupon-slider') . ' <a href="' . esc_url($flush) . '" class="button button-small">' . esc_html__('Clear cache', 'hg-coupon-slider') . '</a>',
                        __('Speeds up pages with many coupons. Use 0 to disable. The cache is cleared automatically when a coupon is saved.', 'hg-coupon-slider')
                    );
                    ?>
                </div>

                <div class="hgcs-card-ui">
                    <h2><?php esc_html_e('Uninstall', 'hg-coupon-slider'); ?></h2>
                    <?php
                    $pro_installed = HGCSF_Conflict::pro_is_installed();

                    self::row(
                        __('Delete all data on uninstall', 'hg-coupon-slider'),
                        $field('remove_data'),
                        __('Permanently removes sliders, slides, the database tables and settings when this plugin is deleted. This cannot be undone.', 'hg-coupon-slider')
                    );

                    if ($pro_installed) {
                        echo '<div class="notice notice-info inline"><p>' . esc_html__('HG Coupon Slider Pro is installed on this site. Data is shared with Pro, so it will be kept even if this option is on.', 'hg-coupon-slider') . '</p></div>';
                    }
                    ?>
                </div>

                <p class="submit"><button type="submit" class="button button-primary button-large"><?php esc_html_e('Save settings', 'hg-coupon-slider'); ?></button></p>
            </form>
            <?php self::footer(); ?>
        </div>
        <?php
    }

    /* ---------------------------------------------------------------------
     * Handlers
     * ------------------------------------------------------------------ */

    public static function handle_save_slider() {
        self::require_cap();
        check_admin_referer('hgcsf_save_slider');

        // The plugin manages one slider: the existing one, or the first one.
        $free = HGCSF_Data::free_slider();
        $id   = $free ? (int) $free->id : 0;

        $name   = isset($_POST['slider_name']) ? sanitize_text_field(wp_unslash($_POST['slider_name'])) : '';
        $status = isset($_POST['slider_status']) && 'draft' === $_POST['slider_status'] ? 'draft' : 'active';
        $name   = '' !== $name ? $name : __('Untitled slider', 'hg-coupon-slider');

        // Only the fields shown in this plugin are read. Other stored values are kept untouched.
        $raw_settings = isset($_POST['hgcs']) && is_array($_POST['hgcs']) ? wp_unslash($_POST['hgcs']) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
        $stored       = $id ? $free->settings : HGCSF_Helpers::slider_defaults();
        $settings     = HGCSF_Helpers::merge_settings($raw_settings, $stored);

        $raw_slides = isset($_POST['slides']) && is_array($_POST['slides']) ? wp_unslash($_POST['slides']) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
        $slides     = array();

        foreach (array_slice(array_values($raw_slides), 0, 200) as $raw) {
            $clean = HGCSF_Helpers::sanitize_slide($raw);
            if ($clean) {
                $slides[] = $clean;
            }
        }

        $new_id = HGCSF_Data::save_slider($name, $status, $settings);
        HGCSF_Data::save_slides($new_id, $slides);
        HGCSF_Data::flush_cache();

        $global = HGCSF_Helpers::get_global();
        if ((int) $global['default_slider'] !== $new_id) {
            $global['default_slider'] = $new_id;
            update_option('hgcs_settings', $global);
        }

        self::redirect('hgcsf', array(), $id ? 'saved' : 'created');
    }

    public static function handle_save_settings() {
        self::require_cap();
        check_admin_referer('hgcsf_save_settings');

        $raw = isset($_POST['hgcs_global']) && is_array($_POST['hgcs_global']) ? wp_unslash($_POST['hgcs_global']) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput

        update_option('hgcs_settings', HGCSF_Helpers::merge_global($raw));
        HGCSF_Data::flush_cache();

        self::redirect('hgcsf-settings', array(), 'saved');
    }

    public static function handle_flush_cache() {
        self::require_cap();
        check_admin_referer('hgcsf_flush_cache');
        HGCSF_Data::flush_cache();
        self::redirect('hgcsf-settings', array(), 'flushed');
    }
}
