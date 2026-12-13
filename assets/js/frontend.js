/* HG Coupon Slider - front end (vanilla JS, no dependencies) */
(function () {
    'use strict';

    var G = window.HGCS || {};
    var i18n = G.i18n || {};

    /* ------------------------------------------------------------------
     * Slider
     * ---------------------------------------------------------------- */

    function Slider(root) {
        var c = {};
        try { c = JSON.parse(root.getAttribute('data-hgcs')) || {}; } catch (e) {}

        var slides = [].slice.call(root.querySelectorAll('.hgcs-slide'));
        var track_ = root.querySelector('.hgcs-track');
        var dots = [].slice.call(root.querySelectorAll('.hgcs-dot'));
        var prevBtn = root.querySelector('.hgcs-prev');
        var nextBtn = root.querySelector('.hgcs-next');
        var bar = root.querySelector('.hgcs-progress span');
        var viewport = root.querySelector('.hgcs-viewport');
        var total = slides.length;
        var index = 0;
        var timer = null;
        var hovering = false;
        var focused = false;
        var visible = true;
        var shown = true;
        var reduced = window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;
        var autoplay = !!c.autoplay && total > 1 && !reduced;

        function paused() {
            return (c.pauseHover && hovering) || focused || !visible || !shown || document.hidden;
        }

        function restartBar(run) {
            if (!bar) { return; }
            bar.classList.remove('is-running');
            if (run) {
                void bar.offsetWidth; // force reflow so the animation restarts
                bar.classList.add('is-running');
            }
        }

        function schedule() {
            clearTimeout(timer);
            timer = null;

            if (!autoplay) { return; }

            if (paused()) {
                root.classList.add('is-paused');
                restartBar(false);
                return;
            }

            root.classList.remove('is-paused');
            restartBar(true);
            timer = setTimeout(function () { go(index + 1, false); }, c.delay || 6000);
        }

        function go(i, user) {
            if (i >= total) { i = c.loop ? 0 : total - 1; }
            if (i < 0) { i = c.loop ? total - 1 : 0; }

            index = i;

            slides.forEach(function (slide, n) {
                var active = n === index;
                slide.classList.toggle('is-active', active);
                if (active) {
                    slide.removeAttribute('inert');
                    slide.removeAttribute('aria-hidden');
                } else {
                    slide.setAttribute('inert', '');
                    slide.setAttribute('aria-hidden', 'true');
                }
            });

            dots.forEach(function (dot, n) {
                dot.classList.toggle('is-active', n === index);
                if (n === index) { dot.setAttribute('aria-current', 'true'); } else { dot.removeAttribute('aria-current'); }
            });

            if (c.effect !== 'fade' && track_) {
                track_.style.transform = 'translateX(' + (-index * 100) + '%)';
            }

            root.setAttribute('data-tone', slides[index].getAttribute('data-tone') || 'dark');

            if (prevBtn && nextBtn && !c.loop) {
                prevBtn.disabled = index === 0;
                nextBtn.disabled = index === total - 1;
            }

            schedule();
        }

        if (total > 1) {
            if (prevBtn) { prevBtn.addEventListener('click', function () { go(index - 1, true); }); }
            if (nextBtn) { nextBtn.addEventListener('click', function () { go(index + 1, true); }); }
            dots.forEach(function (dot) {
                dot.addEventListener('click', function () { go(parseInt(dot.getAttribute('data-go'), 10) || 0, true); });
            });

            root.addEventListener('mouseenter', function () { hovering = true; schedule(); });
            root.addEventListener('mouseleave', function () { hovering = false; schedule(); });
            root.addEventListener('focusin', function () { focused = true; schedule(); });
            root.addEventListener('focusout', function () { focused = false; schedule(); });

            root.addEventListener('keydown', function (e) {
                if (e.key === 'ArrowLeft') { go(index - 1, true); }
                if (e.key === 'ArrowRight') { go(index + 1, true); }
            });

            if (c.swipe && viewport) {
                var startX = 0, startY = 0, tracking = false;

                viewport.addEventListener('pointerdown', function (e) {
                    if (e.pointerType === 'mouse') { return; }
                    tracking = true;
                    startX = e.clientX;
                    startY = e.clientY;
                });

                viewport.addEventListener('pointerup', function (e) {
                    if (!tracking) { return; }
                    tracking = false;
                    var dx = e.clientX - startX;
                    var dy = e.clientY - startY;
                    if (Math.abs(dx) > 50 && Math.abs(dx) > Math.abs(dy)) {
                        go(dx < 0 ? index + 1 : index - 1, true);
                    }
                });

                viewport.addEventListener('pointercancel', function () { tracking = false; });
            }
        }

        document.addEventListener('visibilitychange', schedule);

        if ('IntersectionObserver' in window) {
            new IntersectionObserver(function (entries) {
                var now = entries[0].isIntersecting;
                if (now !== visible) {
                    visible = now;
                    schedule();
                }
            }, { threshold: 0.35 }).observe(root);
        }

        go(0, false);

        return {
            setShown: function (value) {
                shown = !!value;
                schedule();
            }
        };
    }

    /* ------------------------------------------------------------------
     * Copy to clipboard
     * ---------------------------------------------------------------- */

    function legacyCopy(text) {
        var ta = document.createElement('textarea');
        var ok = false;
        ta.value = text;
        ta.setAttribute('readonly', '');
        ta.style.cssText = 'position:fixed;top:0;left:0;opacity:0';
        document.body.appendChild(ta);
        ta.select();
        ta.setSelectionRange(0, text.length);
        try { ok = document.execCommand('copy'); } catch (e) {}
        document.body.removeChild(ta);
        return ok;
    }

    function copyText(text) {
        return new Promise(function (resolve, reject) {
            function fallback() {
                if (legacyCopy(text)) { resolve(); } else { reject(); }
            }

            if (navigator.clipboard && window.isSecureContext) {
                navigator.clipboard.writeText(text).then(resolve, fallback);
            } else {
                fallback();
            }
        });
    }

    document.addEventListener('click', function (e) {
        var box = e.target.closest ? e.target.closest('.hgcs-code') : null;
        if (!box) { return; }

        var btn = box.querySelector('.hgcs-copy');
        if (!btn) { return; }

        var side = box.closest('.hgcs-side');
        var hint = side ? side.querySelector('.hgcs-hint') : null;
        var label = btn.querySelector('.hgcs-copy-label');

        copyText(btn.getAttribute('data-code')).then(function () {
            btn.classList.add('is-copied');
            if (label) { label.textContent = btn.getAttribute('data-copied'); }
            if (hint) { hint.textContent = hint.getAttribute('data-copied'); }

            clearTimeout(btn._hgcsTimer);
            btn._hgcsTimer = setTimeout(function () {
                btn.classList.remove('is-copied');
                if (label) { label.textContent = btn.getAttribute('data-label'); }
                if (hint) { hint.textContent = hint.getAttribute('data-default'); }
            }, 2500);
        }).catch(function () {
            if (hint) { hint.textContent = i18n.copyFailed || ''; }
        });
    });

    /* ------------------------------------------------------------------
     * Boot
     * ---------------------------------------------------------------- */

    function init() {
        [].forEach.call(document.querySelectorAll('.hgcs-slider[data-hgcs]'), function (root) {
            if (!root._hgcs) {
                root._hgcs = true;
                root._hgcsApi = Slider(root);
            }
        });

    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', init);
    } else {
        init();
    }
})();
