/**
 * Copyright © ICC. All rights reserved.
 * See COPYING.txt for license details.
 */

/**
 * Home page Best Sellers carousel.
 *
 * Server markup is a complete list of slides; this widget turns it into a looping carousel. Boundary clones
 * (the last N slides in front, the first N behind, N = visible count) let the track move one slide per press
 * in both directions and wrap without a blank state. Clones are hidden from assistive technology and from
 * the tab order.
 */
define([
    'jquery',
    'jquery-ui-modules/widget'
], function ($) {
    'use strict';

    var CLONE_CLASS = 'icc-bestsellers__slide--clone',
        ACTIVE_CLASS = 'icc-bestsellers--active',
        SNAP_CLASS = 'icc-bestsellers__track--snap',
        VISIBLE_PROPERTY = '--icc-bestsellers-visible',
        TABINDEX_KEY = 'iccTabindex';

    /**
     * Euclidean modulo that stays non-negative.
     *
     * @param {Number} value
     * @param {Number} base
     * @return {Number}
     */
    function mod(value, base) {
        return (value % base + base) % base;
    }

    $.widget('icc.bestsellersCarousel', {
        options: {
            interval: 5000,
            breakpoints: {
                1024: 3,
                640: 2,
                0: 1
            },
            settleDelay: 500,
            selectors: {
                track: '.icc-bestsellers__track',
                slide: '.icc-bestsellers__slide',
                prev: '.icc-bestsellers__prev',
                next: '.icc-bestsellers__next'
            }
        },

        /**
         * Build state and, when there is something to scroll, the carousel.
         *
         * @private
         */
        _create: function () {
            var selectors = this.options.selectors;

            this.$track = this.element.find(selectors.track);
            this.$prev = this.element.find(selectors.prev);
            this.$next = this.element.find(selectors.next);
            this.$slides = this.$track.children(selectors.slide);
            this.total = this.$slides.length;
            this.visible = 0;
            this.enabled = false;
            this.offset = 0;
            this.settleTimer = null;
            this.autoTimer = null;
            this.hovering = false;
            this.focusing = false;
            this.reducedMotion = false;
            this.motionQuery = null;
            this.viewportQueries = [];

            this._bindEvents();
            this._watchMotionPreference();
            this._watchViewport();
            this._layout(this._visibleCount(), 0);
        },

        /**
         * Resolve the visible count from the breakpoints option: the largest `min-width` that matches wins.
         * Without `matchMedia` the widest layout is used.
         *
         * @return {Number}
         * @private
         */
        _visibleCount: function () {
            var matched = null;

            if (!this.viewportQueries.length) {
                return this.options.breakpoints[this._breakpointWidths()[0]];
            }

            this.viewportQueries.forEach(function (entry) {
                if (matched === null && entry.query.matches) {
                    matched = entry.visible;
                }
            });

            return matched === null ? this.options.breakpoints[this._breakpointWidths().pop()] : matched;
        },

        /**
         * Breakpoint widths in px, widest first.
         *
         * @return {Number[]}
         * @private
         */
        _breakpointWidths: function () {
            return Object.keys(this.options.breakpoints).map(Number).sort(function (a, b) {
                return b - a;
            });
        },

        /**
         * Listen to one `min-width` media query per breakpoint (no resize polling).
         *
         * @private
         */
        _watchViewport: function () {
            var self = this;

            if (typeof window.matchMedia !== 'function') {
                return;
            }

            this._breakpointWidths().forEach(function (width) {
                var entry = {
                    visible: self.options.breakpoints[width],
                    query: window.matchMedia('(min-width: ' + width + 'px)'),
                    listener: function () {
                        self._onViewportChange();
                    }
                };

                entry.query.addEventListener('change', entry.listener);
                self.viewportQueries.push(entry);
            });
        },

        /**
         * Re-layout with the new visible count, keeping the current product in place.
         *
         * @private
         */
        _onViewportChange: function () {
            var visible = this._visibleCount();

            if (visible !== this.visible) {
                this._layout(visible, this.getIndex());
            }
        },

        /**
         * Wire the buttons, the end of the track movement, resize, and pause on hover and focus.
         *
         * @private
         */
        _bindEvents: function () {
            this._on(this.$prev, {
                click: function () {
                    this.prev();
                    this._restartAutoScroll();
                }
            });
            this._on(this.$next, {
                click: function () {
                    this.next();
                    this._restartAutoScroll();
                }
            });
            this._on(this.$track, {
                transitionend: function (event) {
                    if (event.target === this.$track[0]) {
                        this._settle();
                    }
                }
            });
            this._on(window, {
                resize: this._render.bind(this, false)
            });
            this._on(this.element, {
                mouseenter: function () {
                    this.hovering = true;
                    this._restartAutoScroll();
                },
                mouseleave: function () {
                    this.hovering = false;
                    this._restartAutoScroll();
                },
                focusin: function () {
                    this.focusing = true;
                    this._restartAutoScroll();
                },
                focusout: function (event) {
                    var next = event.relatedTarget;

                    if (!next || !$.contains(this.element[0], next)) {
                        this.focusing = false;
                        this._restartAutoScroll();
                    }
                }
            });
        },

        /**
         * Lay the carousel out for a visible count, starting at the given product.
         *
         * With no more slides than visible ones the carousel stays a plain list: no clones, no buttons,
         * no auto scroll. Otherwise boundary clones are added and the buttons are shown.
         *
         * @param {Number} visible
         * @param {Number} index first visible product (0 based)
         * @private
         */
        _layout: function (visible, index) {
            this._clearSettle();
            this.$track.children('.' + CLONE_CLASS).remove();
            this.visible = visible;
            this.element[0].style.setProperty(VISIBLE_PROPERTY, String(visible));

            if (this.total <= visible) {
                this.enabled = false;
                this.offset = 0;
                this.element.removeClass(ACTIVE_CLASS);
                this.$track.css('transform', '');
                this.$slides.removeAttr('aria-hidden');
                this._setFocusable(this.$slides, true);
                this.$prev.add(this.$next).prop('hidden', true);
                this._restartAutoScroll();

                return;
            }

            this._addClones();
            this.enabled = true;
            this.offset = visible + index;
            this.element.addClass(ACTIVE_CLASS);
            this.$prev.add(this.$next).prop('hidden', false);
            this._render(false);
            this._restartAutoScroll();
        },

        /**
         * Follow the reduced-motion preference.
         *
         * @private
         */
        _watchMotionPreference: function () {
            var self = this;

            if (typeof window.matchMedia !== 'function') {
                return;
            }

            this.motionQuery = window.matchMedia('(prefers-reduced-motion: reduce)');
            this.reducedMotion = this.motionQuery.matches;
            this.motionListener = function (event) {
                self.reducedMotion = event.matches;
                self._restartAutoScroll();
            };
            this.motionQuery.addEventListener('change', this.motionListener);
        },

        /**
         * Whether the carousel may advance on its own right now.
         *
         * @return {Boolean}
         * @private
         */
        _canAutoScroll: function () {
            return this.enabled && this.options.interval > 0 && !this.reducedMotion &&
                !this.hovering && !this.focusing;
        },

        /**
         * Re-arm the single timeout with a full interval, or leave it cleared when paused or disabled.
         *
         * @private
         */
        _restartAutoScroll: function () {
            this._clearAutoScroll();

            if (this._canAutoScroll()) {
                this.autoTimer = this._delay(this._autoAdvance, this.options.interval);
            }

            if (!this.enabled) {
                this.$track.removeAttr('aria-live');

                return;
            }

            this.$track.attr('aria-live', this._canAutoScroll() ? 'off' : 'polite');
        },

        /**
         * Advance one slide and schedule the next advance.
         *
         * @private
         */
        _autoAdvance: function () {
            this.autoTimer = null;
            this.next();
            this._restartAutoScroll();
        },

        /**
         * @private
         */
        _clearAutoScroll: function () {
            if (this.autoTimer) {
                clearTimeout(this.autoTimer);
                this.autoTimer = null;
            }
        },

        /**
         * Add `visible` clones before and after the real slides.
         *
         * @private
         */
        _addClones: function () {
            var count = this.visible,
                before = this.$slides.slice(this.total - count).clone(),
                after = this.$slides.slice(0, count).clone();

            before.add(after)
                .addClass(CLONE_CLASS)
                .attr('aria-hidden', 'true')
                .removeAttr('id');

            this.$track.prepend(before).append(after);
        },

        /**
         * Move one slide forward, wrapping from the last to the first.
         *
         * @return {void}
         */
        next: function () {
            this._step(1);
        },

        /**
         * Move one slide back, wrapping from the first to the last.
         *
         * @return {void}
         */
        prev: function () {
            this._step(-1);
        },

        /**
         * Index (0 based) of the first visible slide among the real slides.
         *
         * @return {Number}
         */
        getIndex: function () {
            return this.enabled ? mod(this.offset - this.visible, this.total) : 0;
        },

        /**
         * The slide elements currently in view, clones included.
         *
         * @return {jQuery}
         */
        getVisibleSlides: function () {
            return this.$track.children().slice(this.offset, this.offset + this.visible);
        },

        /**
         * Move by one slide.
         *
         * A position still on a clone (an animation that has not settled) is first snapped to the matching
         * real position without animation, so every press moves exactly one slide and the window never
         * runs past the clones.
         *
         * @param {Number} delta
         * @private
         */
        _step: function (delta) {
            if (!this.enabled) {
                return;
            }

            this._normalize();
            this.offset += delta;
            this._render(true);
            this._scheduleSettle();
        },

        /**
         * Bring the position back into the range of real slides.
         *
         * @private
         */
        _normalize: function () {
            var first = this.visible,
                after = this.visible + this.total;

            if (this.offset < first) {
                this.offset += this.total;
            } else if (this.offset >= after) {
                this.offset -= this.total;
            } else {
                return;
            }

            this._render(false);
        },

        /**
         * Arm the fallback that settles the position when no transition event fires
         * (reduced motion, hidden tab, or no transition at all).
         *
         * @private
         */
        _scheduleSettle: function () {
            this._clearSettle();
            this.settleTimer = this._delay(this._settle, this.options.settleDelay);
        },

        /**
         * @private
         */
        _clearSettle: function () {
            if (this.settleTimer) {
                clearTimeout(this.settleTimer);
                this.settleTimer = null;
            }
        },

        /**
         * Jump from a clone to its real twin once the movement ended.
         *
         * @private
         */
        _settle: function () {
            this._clearSettle();
            this._normalize();
            this._updateAccessibility();
        },

        /**
         * Distance between two neighbouring slides (slide width plus gap).
         *
         * @return {Number}
         * @private
         */
        _stepSize: function () {
            var slides = this.$track.children();

            if (slides.length < 2) {
                return 0;
            }

            return slides[1].offsetLeft - slides[0].offsetLeft;
        },

        /**
         * Apply the current position to the track.
         *
         * @param {Boolean} animate
         * @private
         */
        _render: function (animate) {
            if (!this.enabled) {
                return;
            }

            if (!animate) {
                this.$track.addClass(SNAP_CLASS);
            }

            this.$track.css('transform', 'translateX(' + -this.offset * this._stepSize() + 'px)');

            if (!animate) {
                // Force a reflow so the jump is applied before transitions are switched back on.
                this.$track[0].offsetWidth; // eslint-disable-line no-unused-expressions
                this.$track.removeClass(SNAP_CLASS);
            }

            this._updateAccessibility();
        },

        /**
         * Expose only the slides in view to assistive technology and the keyboard.
         *
         * @private
         */
        _updateAccessibility: function () {
            var self = this;

            this.$track.children().each(function (position) {
                var $slide = $(this),
                    isClone = $slide.hasClass(CLONE_CLASS),
                    inView = position >= self.offset && position < self.offset + self.visible,
                    exposed = inView && !isClone;

                if (exposed) {
                    $slide.removeAttr('aria-hidden');
                } else {
                    $slide.attr('aria-hidden', 'true');
                }

                self._setFocusable($slide, exposed);
            });
        },

        /**
         * Add or remove the slide's links from the tab order, remembering their original tabindex.
         *
         * @param {jQuery} $slide
         * @param {Boolean} focusable
         * @private
         */
        _setFocusable: function ($slide, focusable) {
            $slide.find('a, button').each(function () {
                var $element = $(this),
                    original;

                if ($element.data(TABINDEX_KEY) === undefined) {
                    original = $element.attr('tabindex');
                    $element.data(TABINDEX_KEY, original === undefined ? '' : original);
                }

                original = $element.data(TABINDEX_KEY);

                if (focusable && original === '') {
                    $element.removeAttr('tabindex');
                } else if (focusable) {
                    $element.attr('tabindex', original);
                } else {
                    $element.attr('tabindex', '-1');
                }
            });
        },

        /**
         * Restore the server-rendered markup.
         *
         * @private
         */
        _destroy: function () {
            this._clearSettle();
            this._clearAutoScroll();

            if (this.motionQuery) {
                this.motionQuery.removeEventListener('change', this.motionListener);
                this.motionQuery = null;
            }

            this.viewportQueries.forEach(function (entry) {
                entry.query.removeEventListener('change', entry.listener);
            });
            this.viewportQueries = [];
            this.element[0].style.removeProperty(VISIBLE_PROPERTY);

            this.$track.removeAttr('aria-live');
            this.$track.children('.' + CLONE_CLASS).remove();
            this.$track.css('transform', '');
            this.$slides.removeAttr('aria-hidden');
            this._setFocusable(this.$slides, true);
            this.element.removeClass(ACTIVE_CLASS);
            this.$prev.add(this.$next).prop('hidden', true);
        }
    });

    return $.icc.bestsellersCarousel;
});
