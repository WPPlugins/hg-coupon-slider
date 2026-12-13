/* HG Coupon Slider - admin */
(function ($) {
    'use strict';

    var D = window.HGCSFAdmin || {};
    var I = D.i18n || {};

    function esc(value) {
        return $('<div>').text(value == null ? '' : String(value)).html();
    }

    function icon(name, size) {
        var path = D.icons && D.icons[name];
        if (!path) { return ''; }
        return '<svg class="hgcs-i" viewBox="0 0 24 24" width="' + size + '" height="' + size + '" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">' + path + '</svg>';
    }

    /* ------------------------------------------------------------------
     * Live preview
     * ---------------------------------------------------------------- */

    var $form = $('#hgcs-edit-form');

    function val(name) {
        var $f = $form.find('[name="hgcs[' + name + ']"]');
        if (!$f.length) { return ''; }
        if ($f.is(':radio')) { return $f.filter(':checked').val() || ''; }
        if ($f.is(':checkbox')) { return $f.is(':checked') ? 1 : 0; }
        return $f.val();
    }

    function renderPreview() {
        var $p = $('#hgcs-preview');
        if (!$p.length) { return; }

        var theme = val('theme');
        var colors, tone;

        var t = (D.themes && (D.themes[theme] || D.themes.ocean)) || { colors: ['#0d6efd', '#0a58ca', '#198754', '#20c997'], tone: 'dark' };
        colors = t.colors;
        tone = t.tone;

        var classes = ['hgcs-slider', 'hgcs-layout-' + val('layout'), 'hgcs-fx-slide'];
        if (val('animated')) { classes.push('hgcs-animated'); }
        if (val('shadow')) { classes.push('hgcs-shadow'); }
        if (val('decoration')) { classes.push('hgcs-deco'); }
        if (val('arrows')) { classes.push('hgcs-has-arrows'); }
        if (val('dots')) { classes.push('hgcs-has-dots'); }

        $p.attr('class', classes.join(' ')).attr('data-tone', tone);
        $p[0].style.setProperty('--hgcs-radius', (parseInt(val('radius'), 10) || 0) + 'px');
        $p[0].style.setProperty('--hgcs-delay', (parseInt(val('delay'), 10) || 6000) + 'ms');

        var badge = val('badge_text');
        var badgeIcon = val('badge_icon');
        var desc = val('description');
        var suffix = val('default_suffix');
        var chips = '';

        if (val('show_expiry')) {
            chips += '<span class="hgcs-chip">' + icon('clock', 14) + '<span>' + esc(I.expires) + ' Dec 31, 2030</span></span>';
        }
        if (val('show_min_spend')) {
            chips += '<span class="hgcs-chip">' + icon('wallet', 14) + '<span>' + esc(I.minSpend) + ' $50.00</span></span>';
        }
        if (val('show_usage')) {
            chips += '<span class="hgcs-chip">' + icon('users', 14) + '<span>' + esc(I.usesLeft) + '</span></span>';
        }

        var bgHtml = '';
        var sideHtml = '';

        var html = '<div class="hgcs-viewport"><div class="hgcs-track"><div class="hgcs-slide is-active">' +
            '<div class="hgcs-card hgcs-tone-' + tone + '' + '" style="--hgcs-c1:' + esc(colors[0]) + ';--hgcs-c2:' + esc(colors[1]) + ';--hgcs-c3:' + esc(colors[2]) + ';--hgcs-c4:' + esc(colors[3]) + '">' +
            bgHtml +
            '<div class="hgcs-grid"><div class="hgcs-main">';

        if (badge) {
            html += '<span class="hgcs-badge">' + (badgeIcon && badgeIcon !== 'none' ? icon(badgeIcon, 16) : '') + ' ' + esc(badge) + '</span>';
        }

        html += '<h3 class="hgcs-headline">' + esc(I.save) + ' <span class="hgcs-hl">20%</span>' + (suffix ? ' ' + esc(I.on) + ' ' + esc(suffix) : '') + '</h3>';

        if (desc) { html += '<p class="hgcs-desc">' + esc(desc) + '</p>'; }
        if (chips) { html += '<div class="hgcs-meta">' + chips + '</div>'; }

        html += '</div><div class="hgcs-side">' + sideHtml + '<div class="hgcs-code"><span class="hgcs-code-main">' + icon('ticket', 26) +
            '<span class="hgcs-code-text">SUMMER20</span></span><button type="button" class="hgcs-copy">' + icon('copy', 16) +
            '<span class="hgcs-copy-label">' + esc(val('copy_label')) + '</span></button></div>';

        if (val('show_apply')) {
            html += '<a class="hgcs-apply" href="#" onclick="return false">' + icon('cart', 16) + '<span>' + esc(val('apply_label')) + '</span></a>';
        }

        html += '<div class="hgcs-hint">' + esc(val('hint_text')) + '</div></div></div></div></div></div>';

        if (val('dots')) {
            html += '<div class="hgcs-dots"><span class="hgcs-dot is-active"></span><span class="hgcs-dot"></span><span class="hgcs-dot"></span></div>';
        }
        if (val('autoplay') && val('progress')) {
            html += '<div class="hgcs-progress"><span class="is-running"></span></div>';
        }

        html += '</div>';

        if (val('arrows')) {
            html += '<button type="button" class="hgcs-arrow hgcs-prev" tabindex="-1">' + icon('prev', 20) + '</button>' +
                '<button type="button" class="hgcs-arrow hgcs-next" tabindex="-1">' + icon('next', 20) + '</button>';
        }

        $p.html(html);
    }

    $form.on('input change', '[name^="hgcs["]', function () {
        renderPreview();
    });
    renderPreview();

    /* ------------------------------------------------------------------
     * Tabs
     * ---------------------------------------------------------------- */

    function openTab(name) {
        $('.hgcs-tabs button').removeClass('is-active').filter('[data-tab="' + name + '"]').addClass('is-active');
        $('.hgcs-panel').removeClass('is-active').filter('[data-panel="' + name + '"]').addClass('is-active');
        try { sessionStorage.setItem('hgcsfTab', name); } catch (e) {}
    }

    $('.hgcs-tabs').on('click', 'button', function () {
        openTab($(this).data('tab'));
    });

    try {
        var saved = sessionStorage.getItem('hgcsfTab');
        if (saved && $('.hgcs-panel[data-panel="' + saved + '"]').length) { openTab(saved); }
    } catch (e) {}

    /* ------------------------------------------------------------------
     * Slides
     * ---------------------------------------------------------------- */

    var $rows = $('#hgcs-slides');
    var counter = $rows.children().length + 1000;

    if ($rows.length && $.fn.sortable) {
        $rows.sortable({
            handle: '.hgcs-handle',
            placeholder: 'hgcs-row-placeholder',
            forcePlaceholderSize: true,
            axis: 'y'
        });
    }

    $('#hgcs-add-slide').on('click', function () {
        var tpl = $('#hgcs-slide-template').html() || '';
        var $row = $(tpl.replace(/__INDEX__/g, String(counter++)));
        $rows.append($row);
        $row.find('select').first().trigger('focus');
    });

    $rows.on('click', '.hgcs-remove', function () {
        $(this).closest('.hgcs-row').remove();
    });

    /* ------------------------------------------------------------------
     * Misc
     * ---------------------------------------------------------------- */

    function copyText(text) {
        if (navigator.clipboard && window.isSecureContext) {
            return navigator.clipboard.writeText(text);
        }
        var d = $.Deferred();
        var $t = $('<textarea readonly>').val(text).css({ position: 'fixed', opacity: 0 }).appendTo('body');
        $t[0].select();
        var ok = false;
        try { ok = document.execCommand('copy'); } catch (e) {}
        $t.remove();
        return ok ? d.resolve().promise() : d.reject().promise();
    }

    $(document).on('click', '.hgcs-copy-text', function () {
        var $btn = $(this);
        var label = $btn.text();
        copyText($btn.data('copy')).then(function () {
            $btn.text(I.copied || 'Copied!');
            setTimeout(function () { $btn.text(label); }, 1800);
        });
    });

    $(document).on('click', '[data-confirm]', function (e) {
        if (!window.confirm(I.confirm || 'Are you sure?')) {
            e.preventDefault();
        }
    });
})(jQuery);
