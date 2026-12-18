/**
 * Copyright © ICC. All rights reserved.
 * See COPYING.txt for license details.
 */

define([
    'jquery',
    'ICC_HomeBestSellers/js/bestsellers-carousel'
], function ($) {
    'use strict';

    var $section,
        viewport;

    /**
     * Build the server-rendered section markup with the given number of slides.
     *
     * @param {Number} count
     * @return {jQuery}
     */
    function build(count) {
        var html = '<section class="icc-bestsellers"><div class="icc-bestsellers__viewport">' +
            '<ul class="icc-bestsellers__track">',
            i;

        for (i = 1; i <= count; i++) {
            html += '<li class="icc-bestsellers__slide" data-id="' + i + '">' +
                '<a class="icc-bestsellers__name" href="/p' + i + '">Product ' + i + '</a></li>';
        }
        html += '</ul></div>' +
            '<button type="button" class="icc-bestsellers__prev" aria-label="Previous products" hidden></button>' +
            '<button type="button" class="icc-bestsellers__next" aria-label="Next products" hidden></button>' +
            '</section>';

        return $(html).appendTo('body');
    }

    /**
     * Replace window.matchMedia with a stub driven by a simulated viewport width.
     * `(min-width: Npx)` queries match from N px up; every other query (reduced motion) does not match.
     *
     * @param {Number} width
     * @return {Object}
     */
    function stubViewport(width) {
        var queries = [];

        /**
         * @param {Object} mql
         * @param {Number} current
         * @return {Boolean}
         */
        function evaluate(mql, current) {
            return mql.min !== null && current >= mql.min;
        }

        window.matchMedia = jasmine.createSpy('matchMedia').and.callFake(function (query) {
            var found = /min-width:\s*(\d+)px/.exec(query),
                mql = {
                    media: query,
                    min: found ? Number(found[1]) : null,
                    listeners: [],

                    /**
                     * @param {String} type
                     * @param {Function} listener
                     */
                    addEventListener: function (type, listener) {
                        this.listeners.push(listener);
                    },

                    /**
                     * @param {String} type
                     * @param {Function} listener
                     */
                    removeEventListener: function (type, listener) {
                        this.listeners = this.listeners.filter(function (existing) {
                            return existing !== listener;
                        });
                    }
                };

            mql.matches = evaluate(mql, width);
            queries.push(mql);

            return mql;
        });

        return {
            /**
             * Simulate a viewport resize: update every query, then notify those whose result changed.
             *
             * @param {Number} newWidth
             */
            setWidth: function (newWidth) {
                var changed = [];

                queries.forEach(function (mql) {
                    var matches = evaluate(mql, newWidth);

                    if (matches !== mql.matches) {
                        mql.matches = matches;
                        changed.push(mql);
                    }
                });
                changed.forEach(function (mql) {
                    mql.listeners.slice().forEach(function (listener) {
                        listener({
                            matches: mql.matches
                        });
                    });
                });
            },

            /**
             * @return {Number}
             */
            listenerCount: function () {
                return queries.reduce(function (sum, mql) {
                    return sum + mql.listeners.length;
                }, 0);
            }
        };
    }

    /**
     * @return {Number[]}
     */
    function visibleIds() {
        return $section.bestsellersCarousel('getVisibleSlides').map(function () {
            return Number($(this).attr('data-id'));
        }).get();
    }

    /**
     * @param {Number} count
     * @param {Number} width
     */
    function start(count, width) {
        viewport = stubViewport(width);
        $section = build(count);
        $section.bestsellersCarousel();
    }

    /**
     * @return {Boolean}
     */
    function buttonsHidden() {
        return $section.find('.icc-bestsellers__prev').prop('hidden') &&
            $section.find('.icc-bestsellers__next').prop('hidden');
    }

    describe('ICC_HomeBestSellers/js/bestsellers-carousel responsive layout', function () {
        afterEach(function () {
            if ($section.bestsellersCarousel('instance')) {
                $section.bestsellersCarousel('destroy');
            }
            $section.remove();
            delete window.matchMedia;
        });

        [
            [1920, 3],
            [1024, 3],
            [1023, 2],
            [768, 2],
            [640, 2],
            [639, 1],
            [320, 1]
        ].forEach(function (row) {
            it('shows ' + row[1] + ' slide(s) at ' + row[0] + ' px', function () {
                start(6, row[0]);

                expect(visibleIds().length).toBe(row[1]);
                expect(visibleIds()).toEqual([1, 2, 3].slice(0, row[1]));
                expect($section[0].style.getPropertyValue('--icc-bestsellers-visible')).toBe(String(row[1]));
            });
        });

        it('listens through media queries instead of polling', function () {
            start(6, 1200);

            expect(window.matchMedia).toHaveBeenCalledWith('(min-width: 1024px)');
            expect(window.matchMedia).toHaveBeenCalledWith('(min-width: 640px)');
            expect(viewport.listenerCount()).toBeGreaterThan(0);
        });

        it('recomputes the visible count on a viewport change and keeps the current position', function () {
            start(6, 1200);
            $section.find('.icc-bestsellers__next').trigger('click').trigger('click');
            expect($section.bestsellersCarousel('getIndex')).toBe(2);
            expect(visibleIds()).toEqual([3, 4, 5]);

            viewport.setWidth(800);
            expect($section.bestsellersCarousel('getIndex')).toBe(2);
            expect(visibleIds()).toEqual([3, 4]);

            viewport.setWidth(400);
            expect($section.bestsellersCarousel('getIndex')).toBe(2);
            expect(visibleIds()).toEqual([3]);

            viewport.setWidth(1400);
            expect($section.bestsellersCarousel('getIndex')).toBe(2);
            expect(visibleIds()).toEqual([3, 4, 5]);
        });

        it('keeps navigating with wrap-around after a viewport change', function () {
            start(6, 1200);
            viewport.setWidth(400);

            $section.find('.icc-bestsellers__prev').trigger('click');
            expect(visibleIds()).toEqual([6]);
            $section.find('.icc-bestsellers__next').trigger('click').trigger('click');
            expect(visibleIds()).toEqual([2]);
        });

        it('creates one set of clones for the visible count, not a growing set', function () {
            start(6, 1200);

            viewport.setWidth(800);
            viewport.setWidth(400);
            viewport.setWidth(1200);

            expect($section.find('.icc-bestsellers__slide--clone').length).toBe(6);
            viewport.setWidth(400);
            expect($section.find('.icc-bestsellers__slide--clone').length).toBe(2);
        });

        it('adds and removes the buttons as the slide count crosses the visible count', function () {
            start(3, 1200);
            expect(buttonsHidden()).toBe(true);
            expect($section.find('.icc-bestsellers__slide--clone').length).toBe(0);

            viewport.setWidth(800);
            expect(buttonsHidden()).toBe(false);
            expect(visibleIds()).toEqual([1, 2]);

            viewport.setWidth(1200);
            expect(buttonsHidden()).toBe(true);
            expect($section.find('.icc-bestsellers__slide--clone').length).toBe(0);
            expect($section.find('.icc-bestsellers__slide').first().attr('aria-hidden')).toBeUndefined();
        });

        it('starts and stops auto scroll as the slide count crosses the visible count', function () {
            jasmine.clock().install();
            start(3, 1200);

            jasmine.clock().tick(30000);
            expect($section.bestsellersCarousel('getIndex')).toBe(0);

            viewport.setWidth(800);
            jasmine.clock().tick(5000);
            expect($section.bestsellersCarousel('getIndex')).toBe(1);

            viewport.setWidth(1200);
            jasmine.clock().tick(30000);
            expect($section.bestsellersCarousel('getIndex')).toBe(0);

            jasmine.clock().uninstall();
        });

        it('shows the buttons with two products at phone width and hides them at tablet width', function () {
            start(2, 400);

            expect(buttonsHidden()).toBe(false);
            expect(visibleIds()).toEqual([1]);

            viewport.setWidth(800);
            expect(buttonsHidden()).toBe(true);
        });

        it('releases the media query listeners when destroyed', function () {
            start(6, 1200);
            expect(viewport.listenerCount()).toBeGreaterThan(0);

            $section.bestsellersCarousel('destroy');

            expect(viewport.listenerCount()).toBe(0);
        });
    });
});
