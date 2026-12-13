<?php
if (!defined('ABSPATH')) {
    exit;
}

/**
 * Front end: the [hgcsf_coupon_slider] shortcode and the "Apply & shop" link.
 */
class HGCSF_Frontend {

    public static function init() {
        HGCSF_Data::init();

        add_shortcode('hgcsf_coupon_slider', array(__CLASS__, 'shortcode'));
        add_action('wp_enqueue_scripts', array(__CLASS__, 'register_assets'));
        add_action('wp_loaded', array(__CLASS__, 'maybe_apply_coupon'), 30);
        add_filter('nonce_user_logged_out', array(__CLASS__, 'logged_out_nonce_uid'), 99, 2);
    }

    public static function register_assets() {
        wp_register_style('hgcsf-frontend', HGCSF_URL . 'assets/css/frontend.css', array(), HGCSF_VERSION);
        wp_register_script('hgcsf-frontend', HGCSF_URL . 'assets/js/frontend.js', array(), HGCSF_VERSION, true);
    }

    private static function enqueue_assets() {
        static $localized = false;

        wp_enqueue_style('hgcsf-frontend');
        wp_enqueue_script('hgcsf-frontend');

        if (!$localized) {
            wp_localize_script('hgcsf-frontend', 'HGCS', array(
                'i18n' => array(
                    'copyFailed' => __('Press Ctrl+C to copy the code', 'hg-coupon-slider'),
                ),
            ));
            $localized = true;
        }
    }

    /* Shortcode --------------------------------------------------------- */

    public static function shortcode($atts) {
        if (!class_exists('WC_Coupon')) {
            return '';
        }

        $atts   = shortcode_atts(array('class' => ''), $atts, 'hgcsf_coupon_slider');
        $global = HGCSF_Helpers::get_global();
        $slider = HGCSF_Data::free_slider();

        if (!$slider || 'active' !== $slider->status) {
            return '';
        }

        $slider->settings = HGCSF_Helpers::effective($slider->settings);
        $items            = self::build_items($slider, $global);

        if (empty($items)) {
            return '';
        }

        self::enqueue_assets();

        return self::render($slider, $items, $atts);
    }

    /* Selecting what to show ------------------------------------------- */

    private static function is_displayable($coupon, $now, $global, $auto) {
        if ($coupon['expires'] && $coupon['expires'] < $now) {
            return false;
        }

        if ($global['exclude_exhausted'] && $coupon['limit'] > 0 && $coupon['used'] >= $coupon['limit']) {
            return false;
        }

        // Coupons restricted to specific e-mail addresses are private.
        if ($auto && $global['exclude_restricted'] && $coupon['restricted']) {
            return false;
        }

        return (bool) apply_filters('hgcsf_coupon_is_displayable', true, $coupon, $auto);
    }

    private static function build_items($slider, $global) {
        $settings = $slider->settings;
        $pool     = HGCSF_Data::coupon_pool();

        if (empty($pool)) {
            return array();
        }

        $now   = time();
        $items = array();
        $used  = array();

        foreach (HGCSF_Data::get_slides($slider->id) as $slide) {
            $cid        = (int) $slide->coupon_id;
            $used[$cid] = true;

            if (!$slide->status || !isset($pool[$cid])) {
                continue;
            }

            if (!self::is_displayable($pool[$cid], $now, $global, false)) {
                continue;
            }

            $items[] = array('coupon' => $pool[$cid]);
        }

        if ($settings['include_all']) {
            foreach ($pool as $cid => $coupon) {
                if (isset($used[$cid]) || !self::is_displayable($coupon, $now, $global, true)) {
                    continue;
                }
                $items[] = array('coupon' => $coupon);
            }
        }

        return $items;
    }

    /* Rendering --------------------------------------------------------- */

    private static function discount_parts($coupon) {
        $amount = (float) $coupon['amount'];

        if ($amount > 0) {
            if ('percent' === $coupon['type']) {
                return array('kind' => 'amount', 'html' => esc_html(HGCSF_Helpers::num($amount)) . '%');
            }
            return array('kind' => 'amount', 'html' => wc_price($amount));
        }

        if ($coupon['free_shipping']) {
            return array('kind' => 'shipping', 'html' => '');
        }

        return array('kind' => 'none', 'html' => '');
    }

    private static function headline($coupon, $settings, $parts) {
        $suffix = '' !== $coupon['description'] ? $coupon['description'] : $settings['default_suffix'];
        $suffix = trim($suffix);
        $hl     = '<span class="hgcs-hl">' . $parts['html'] . '</span>';
        $on     = '' !== $suffix ? ' ' . esc_html__('On', 'hg-coupon-slider') . ' ' . esc_html($suffix) : '';

        if ('amount' === $parts['kind']) {
            return esc_html__('Save', 'hg-coupon-slider') . ' ' . $hl . $on;
        }

        if ('shipping' === $parts['kind']) {
            return '<span class="hgcs-hl">' . esc_html__('Free shipping', 'hg-coupon-slider') . '</span>' . $on;
        }

        return '' !== $suffix ? esc_html($suffix) : esc_html__('Exclusive coupon', 'hg-coupon-slider');
    }

    private static function chips($coupon, $settings, $parts) {
        $chips = array();

        if ($settings['show_expiry'] && $coupon['expires']) {
            $chips[] = array(
                'clock',
                esc_html__('Expires:', 'hg-coupon-slider') . ' ' . esc_html(wp_date(get_option('date_format'), $coupon['expires'])),
            );
        }

        if ($settings['show_min_spend'] && $coupon['min'] > 0) {
            $chips[] = array('wallet', esc_html__('Min. spend', 'hg-coupon-slider') . ' ' . wc_price($coupon['min']));
        }

        if ($settings['show_usage'] && $coupon['limit'] > 0) {
            $left    = max(0, $coupon['limit'] - $coupon['used']);
            $chips[] = array('users', esc_html(sprintf(
                /* translators: %s: number of remaining uses */
                _n('%s use left', '%s uses left', $left, 'hg-coupon-slider'),
                number_format_i18n($left)
            )));
        }

        if ($coupon['free_shipping'] && 'amount' === $parts['kind']) {
            $chips[] = array('truck', esc_html__('Free shipping', 'hg-coupon-slider'));
        }

        return $chips;
    }

    private static function render_slide($item, $slider, $index, $total) {
        $settings = $slider->settings;
        $coupon   = $item['coupon'];

        $theme  = HGCSF_Helpers::resolve_theme($settings['theme']);
        $tone   = $theme['tone'];
        $colors = $theme['colors'];

        $code  = function_exists('wc_strtoupper') ? wc_strtoupper($coupon['code']) : strtoupper($coupon['code']);
        $parts = self::discount_parts($coupon);
        $badge = $settings['badge_text'];
        $desc  = $settings['description'];
        $chips = self::chips($coupon, $settings, $parts);

        $apply_url = self::apply_url($coupon['code']);

        $style = sprintf(
            '--hgcs-c1:%s;--hgcs-c2:%s;--hgcs-c3:%s;--hgcs-c4:%s',
            $colors[0],
            $colors[1],
            $colors[2],
            $colors[3]
        );

        ob_start();
        ?>
        <div class="hgcs-slide<?php echo 0 === $index ? ' is-active' : ''; ?>" role="group" aria-roledescription="slide" aria-label="<?php echo esc_attr(($index + 1) . ' / ' . $total); ?>" data-coupon="<?php echo esc_attr($coupon['id']); ?>" data-tone="<?php echo esc_attr($tone); ?>"<?php echo 0 === $index ? '' : ' inert aria-hidden="true"'; ?>>
            <div class="hgcs-card hgcs-tone-<?php echo esc_attr($tone); ?>" style="<?php echo esc_attr($style); ?>">
                <div class="hgcs-grid">
                    <div class="hgcs-main">
                        <?php if ('' !== $badge) : ?>
                            <span class="hgcs-badge">
                                <?php echo 'none' !== $settings['badge_icon'] ? HGCSF_Helpers::icon($settings['badge_icon'], 16) : ''; // phpcs:ignore WordPress.Security.EscapeOutput -- static SVG ?>
                                <?php echo esc_html($badge); ?>
                            </span>
                        <?php endif; ?>

                        <h3 class="hgcs-headline"><?php echo wp_kses_post(self::headline($coupon, $settings, $parts)); ?></h3>

                        <?php if ('' !== $desc) : ?>
                            <p class="hgcs-desc"><?php echo esc_html($desc); ?></p>
                        <?php endif; ?>

                        <?php if ($chips) : ?>
                            <div class="hgcs-meta">
                                <?php foreach ($chips as $chip) : ?>
                                    <span class="hgcs-chip">
                                        <?php echo HGCSF_Helpers::icon($chip[0], 14); // phpcs:ignore WordPress.Security.EscapeOutput -- static SVG ?>
                                        <span><?php echo wp_kses_post($chip[1]); ?></span>
                                    </span>
                                <?php endforeach; ?>
                            </div>
                        <?php endif; ?>
                    </div>

                    <div class="hgcs-side">
                        <div class="hgcs-code">
                            <span class="hgcs-code-main">
                                <?php echo HGCSF_Helpers::icon('ticket', 26); // phpcs:ignore WordPress.Security.EscapeOutput -- static SVG ?>
                                <span class="hgcs-code-text"><?php echo esc_html($code); ?></span>
                            </span>
                            <button type="button" class="hgcs-copy" data-code="<?php echo esc_attr($code); ?>" data-label="<?php echo esc_attr($settings['copy_label']); ?>" data-copied="<?php echo esc_attr($settings['copied_label']); ?>">
                                <?php echo HGCSF_Helpers::icon('copy', 16); // phpcs:ignore WordPress.Security.EscapeOutput -- static SVG ?>
                                <span class="hgcs-copy-label"><?php echo esc_html($settings['copy_label']); ?></span>
                            </button>
                        </div>

                        <?php if ($settings['show_apply']) : ?>
                            <a class="hgcs-apply" href="<?php echo esc_url($apply_url); ?>" rel="nofollow">
                                <?php echo HGCSF_Helpers::icon('cart', 16); // phpcs:ignore WordPress.Security.EscapeOutput -- static SVG ?>
                                <span><?php echo esc_html($settings['apply_label']); ?></span>
                            </a>
                        <?php endif; ?>

                        <div class="hgcs-hint" aria-live="polite" data-default="<?php echo esc_attr($settings['hint_text']); ?>" data-copied="<?php echo esc_attr($settings['copied_hint']); ?>"><?php echo esc_html($settings['hint_text']); ?></div>
                    </div>
                </div>
            </div>
        </div>
        <?php

        return array('html' => ob_get_clean(), 'tone' => $tone);
    }

    private static function render($slider, $items, $atts) {
        static $instance = 0;

        $instance++;

        $settings = $slider->settings;
        $total    = count($items);
        $multi    = $total > 1;
        $dom_id   = 'hgcs-slider-' . $slider->id . '-' . $instance;

        $slides_html = '';
        $first_tone  = 'dark';

        foreach ($items as $index => $item) {
            $rendered = self::render_slide($item, $slider, $index, $total);

            if (0 === $index) {
                $first_tone = $rendered['tone'];
            }

            $slides_html .= $rendered['html'];
        }

        $config = array(
            'id'         => (int) $slider->id,
            'autoplay'   => (bool) $settings['autoplay'] && $multi,
            'delay'      => (int) $settings['delay'],
            'speed'      => (int) $settings['speed'],
            'effect'     => $settings['transition'],
            'loop'       => (bool) $settings['loop'],
            'pauseHover' => (bool) $settings['pause_hover'],
            'swipe'      => (bool) $settings['swipe'],
        );

        $classes = array(
            'hgcs-slider',
            'hgcs-slider-' . (int) $slider->id,
            'hgcs-layout-' . $settings['layout'],
            'hgcs-fx-' . $settings['transition'],
        );

        if ($settings['animated']) {
            $classes[] = 'hgcs-animated';
        }
        if ($settings['shadow']) {
            $classes[] = 'hgcs-shadow';
        }
        if ($settings['decoration']) {
            $classes[] = 'hgcs-deco';
        }
        if ($multi && $settings['arrows']) {
            $classes[] = 'hgcs-has-arrows';
        }
        if ($multi && $settings['dots']) {
            $classes[] = 'hgcs-has-dots';
        }

        if (!empty($atts['class'])) {
            foreach (preg_split('/\s+/', trim($atts['class'])) as $extra) {
                $classes[] = sanitize_html_class($extra);
            }
        }

        $style = sprintf(
            '--hgcs-radius:%dpx;--hgcs-speed:%dms;--hgcs-delay:%dms',
            (int) $settings['radius'],
            (int) $settings['speed'],
            (int) $settings['delay']
        );

        ob_start();
        ?>
        <div id="<?php echo esc_attr($dom_id); ?>" class="<?php echo esc_attr(implode(' ', array_filter($classes))); ?>" style="<?php echo esc_attr($style); ?>" data-tone="<?php echo esc_attr($first_tone); ?>" data-hgcs="<?php echo esc_attr(wp_json_encode($config)); ?>" role="region" aria-roledescription="carousel" aria-label="<?php esc_attr_e('Coupons', 'hg-coupon-slider'); ?>">
            <div class="hgcs-viewport">
                <div class="hgcs-track">
                    <?php echo $slides_html; // phpcs:ignore WordPress.Security.EscapeOutput -- escaped while rendering each slide ?>
                </div>

                <?php if ($multi && $settings['dots']) : ?>
                    <div class="hgcs-dots">
                        <?php for ($i = 0; $i < $total; $i++) : ?>
                            <button type="button" class="hgcs-dot<?php echo 0 === $i ? ' is-active' : ''; ?>" data-go="<?php echo (int) $i; ?>" aria-label="<?php echo esc_attr(sprintf(
                                /* translators: %d: slide number */
                                __('Go to slide %d', 'hg-coupon-slider'),
                                $i + 1
                            )); ?>"></button>
                        <?php endfor; ?>
                    </div>
                <?php endif; ?>

                <?php if ($multi && $settings['autoplay'] && $settings['progress']) : ?>
                    <div class="hgcs-progress" aria-hidden="true"><span></span></div>
                <?php endif; ?>
            </div>

            <?php if ($multi && $settings['arrows']) : ?>
                <button type="button" class="hgcs-arrow hgcs-prev" aria-label="<?php esc_attr_e('Previous slide', 'hg-coupon-slider'); ?>"><?php echo HGCSF_Helpers::icon('prev', 20); // phpcs:ignore WordPress.Security.EscapeOutput -- static SVG ?></button>
                <button type="button" class="hgcs-arrow hgcs-next" aria-label="<?php esc_attr_e('Next slide', 'hg-coupon-slider'); ?>"><?php echo HGCSF_Helpers::icon('next', 20); // phpcs:ignore WordPress.Security.EscapeOutput -- static SVG ?></button>
            <?php endif; ?>
        </div>
        <?php

        return ob_get_clean();
    }

    /* "Apply" links: ?hgcs_apply=CODE&_hgcsf_nonce=... ---------------------- */

    const APPLY_NONCE_ARG = '_hgcsf_nonce';

    /**
     * WooCommerce swaps the logged-out nonce user ID for its session customer
     * ID, so a nonce made while rendering (no session yet) would not verify
     * after the session cookie is created. Keep one stable ID for this
     * plugin's apply nonce only.
     */
    public static function logged_out_nonce_uid($uid, $action) {
        return (is_string($action) && 0 === strpos($action, 'hgcsf_apply_')) ? 0 : $uid;
    }

    /**
     * Link that applies a coupon. It carries a nonce tied to the coupon code.
     */
    public static function apply_url($code) {
        return add_query_arg(
            array(
                'hgcs_apply'          => $code,
                self::APPLY_NONCE_ARG => wp_create_nonce('hgcsf_apply_' . $code),
            ),
            home_url('/')
        );
    }

    /**
     * Applies a coupon only when the request carries a valid nonce for that
     * code. A link without a valid nonce (an old cached page, or a link made
     * by someone else) changes nothing: the visitor is sent to the cart and
     * asked to confirm with a fresh link that only this response contains.
     */
    public static function maybe_apply_coupon() {
        if (!isset($_GET['hgcs_apply']) || is_admin() || wp_doing_ajax() || (defined('REST_REQUEST') && REST_REQUEST)) { // phpcs:ignore WordPress.Security.NonceVerification -- presence check only; the nonce is verified below.
            return;
        }

        if (!function_exists('WC') || !function_exists('wc_get_coupon_id_by_code')) {
            return;
        }

        $code = wc_format_coupon_code(sanitize_text_field(wp_unslash($_GET['hgcs_apply']))); // phpcs:ignore WordPress.Security.NonceVerification -- verified below.
        $nonce = isset($_GET[self::APPLY_NONCE_ARG]) ? sanitize_text_field(wp_unslash($_GET[self::APPLY_NONCE_ARG])) : ''; // phpcs:ignore WordPress.Security.NonceVerification -- this is the nonce.

        if (null === WC()->cart && function_exists('wc_load_cart')) {
            wc_load_cart();
        }

        $coupon_id = $code ? wc_get_coupon_id_by_code($code) : 0;
        $pool      = $coupon_id ? HGCSF_Data::coupon_pool() : array();

        // Only published coupons are handled; WooCommerce still validates all its own rules.
        if ($coupon_id && isset($pool[$coupon_id]) && WC()->cart) {
            if (WC()->session && !WC()->session->has_session()) {
                WC()->session->set_customer_session_cookie(true);
            }

            if ('' !== $nonce && wp_verify_nonce($nonce, 'hgcsf_apply_' . $code)) {
                if (!WC()->cart->has_discount($code)) {
                    WC()->cart->apply_coupon($code);
                }
            } elseif (function_exists('wc_add_notice')) {
                wc_add_notice(
                    sprintf(
                        /* translators: 1: coupon code, 2: link text */
                        '%1$s <a href="%2$s" class="button wc-forward">%3$s</a>',
                        esc_html(sprintf(
                            /* translators: %s: coupon code */
                            __('Do you want to apply the coupon %s?', 'hg-coupon-slider'),
                            $code
                        )),
                        esc_url(self::apply_url($code)),
                        esc_html__('Apply coupon', 'hg-coupon-slider')
                    ),
                    'notice'
                );
            }
        }

        wp_safe_redirect(wc_get_cart_url());
        exit;
    }
}
