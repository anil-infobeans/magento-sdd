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
        $track,
        media;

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
     * Replace window.matchMedia with a controllable stub for `prefers-reduced-motion`.
     *
     * @param {Boolean} matches
     * @return {Object}
     */
    function stubMatchMedia(matches) {
        var listeners = [],
            mql = {
                matches: matches,

                /**
                 * @param {String} type
                 * @param {Function} listener
                 */
                addEventListener: function (type, listener) {
                    listeners.push(listener);
                },

                /**
                 * @param {String} type
                 * @param {Function} listener
                 */
                removeEventListener: function (type, listener) {
                    listeners = listeners.filter(function (existing) {
                        return existing !== listener;
                    });
                }
            };

        window.matchMedia = jasmine.createSpy('matchMedia').and.callFake(function (query) {
            if (query.indexOf('min-width') !== -1) {
                // Desktop viewport: every breakpoint matches, so three slides are visible.
                return {
                    matches: true,
                    addEventListener: function () {},
                    removeEventListener: function () {}
                };
            }

            return mql;
        });

        return {
            /**
             * @param {Boolean} value
             */
            change: function (value) {
                mql.matches = value;
                listeners.slice().forEach(function (listener) {
                    listener({
                        matches: value
                    });
                });
            },

            /**
             * @return {Number}
             */
            listenerCount: function () {
                return listeners.length;
            }
        };
    }

    /**
     * @return {Number}
     */
    function index() {
        return $section.bestsellersCarousel('getIndex');
    }

    /**
     * @param {Number} count
     * @param {Boolean} [reduced]
     */
    function start(count, reduced) {
        media = stubMatchMedia(Boolean(reduced));
        $section = build(count);
        $section.bestsellersCarousel();
        $track = $section.find('.icc-bestsellers__track');
    }

    describe('ICC_HomeBestSellers/js/bestsellers-carousel auto scroll', function () {
        beforeEach(function () {
            jasmine.clock().install();
        });

        afterEach(function () {
            if ($section.bestsellersCarousel('instance')) {
                $section.bestsellersCarousel('destroy');
            }
            $section.remove();
            delete window.matchMedia;
            jasmine.clock().uninstall();
        });

        it('advances one slide every 5000 ms and loops indefinitely', function () {
            var step;

            start(6);

            jasmine.clock().tick(4999);
            expect(index()).toBe(0);

            for (step = 1; step <= 13; step++) {
                jasmine.clock().tick(step === 1 ? 1 : 5000);
                expect(index()).toBe(step % 6);
            }
        });

        it('honours a custom interval', function () {
            media = stubMatchMedia(false);
            $section = build(6);
            $section.bestsellersCarousel({
                interval: 1000
            });

            jasmine.clock().tick(2000);

            expect(index()).toBe(2);
        });

        it('pauses while the pointer is over the section and resumes with a full interval on leave', function () {
            start(6);

            $section.trigger('mouseenter');
            jasmine.clock().tick(30000);
            expect(index()).toBe(0);

            $section.trigger('mouseleave');
            jasmine.clock().tick(4999);
            expect(index()).toBe(0);
            jasmine.clock().tick(1);
            expect(index()).toBe(1);
        });

        it('pauses while focus is inside the section and resumes when focus leaves', function () {
            start(6);

            $section.find('.icc-bestsellers__name').first().trigger('focusin');
            jasmine.clock().tick(30000);
            expect(index()).toBe(0);

            $section.trigger($.Event('focusout', {
                relatedTarget: document.body
            }));
            jasmine.clock().tick(5000);
            expect(index()).toBe(1);
        });

        it('stays paused when focus only moves between elements inside the section', function () {
            start(6);

            $section.find('.icc-bestsellers__name').first().trigger('focusin');
            $section.trigger($.Event('focusout', {
                relatedTarget: $section.find('.icc-bestsellers__next')[0]
            }));
            jasmine.clock().tick(30000);

            expect(index()).toBe(0);
        });

        it('stays paused while either the pointer or the focus remains inside', function () {
            start(6);

            $section.trigger('mouseenter');
            $section.find('.icc-bestsellers__name').first().trigger('focusin');
            $section.trigger('mouseleave');
            jasmine.clock().tick(30000);
            expect(index()).toBe(0);

            $section.trigger($.Event('focusout', {
                relatedTarget: document.body
            }));
            jasmine.clock().tick(5000);
            expect(index()).toBe(1);
        });

        it('restarts the full interval when a button is activated', function () {
            start(6);

            jasmine.clock().tick(4000);
            $section.find('.icc-bestsellers__next').trigger('click');
            expect(index()).toBe(1);

            jasmine.clock().tick(4000);
            expect(index()).toBe(1);

            jasmine.clock().tick(1000);
            expect(index()).toBe(2);
        });

        it('restarts the full interval when the previous button is activated', function () {
            start(6);

            jasmine.clock().tick(4500);
            $section.find('.icc-bestsellers__prev').trigger('click');
            expect(index()).toBe(5);

            jasmine.clock().tick(4999);
            expect(index()).toBe(5);
            jasmine.clock().tick(1);
            expect(index()).toBe(0);
        });

        it('does not auto scroll for users who prefer reduced motion but keeps the buttons working', function () {
            start(6, true);

            jasmine.clock().tick(60000);
            expect(index()).toBe(0);

            $section.find('.icc-bestsellers__next').trigger('click');
            expect(index()).toBe(1);
            jasmine.clock().tick(60000);
            expect(index()).toBe(1);
        });

        it('follows a change of the reduced motion preference', function () {
            start(6);

            media.change(true);
            jasmine.clock().tick(30000);
            expect(index()).toBe(0);

            media.change(false);
            jasmine.clock().tick(5000);
            expect(index()).toBe(1);
        });

        it('never starts the timer when there are no more slides than visible ones', function () {
            start(3);

            jasmine.clock().tick(60000);

            expect(index()).toBe(0);
            expect($section.find('.icc-bestsellers__slide--clone').length).toBe(0);
        });

        it('announces changes politely only while auto scroll is not running', function () {
            start(6);
            expect($track.attr('aria-live')).toBe('off');

            $section.trigger('mouseenter');
            expect($track.attr('aria-live')).toBe('polite');

            $section.trigger('mouseleave');
            expect($track.attr('aria-live')).toBe('off');

            media.change(true);
            expect($track.attr('aria-live')).toBe('polite');
        });

        it('stops the timer and the media listener when destroyed', function () {
            start(6);
            expect(media.listenerCount()).toBe(1);

            $section.bestsellersCarousel('destroy');
            jasmine.clock().tick(30000);

            expect(media.listenerCount()).toBe(0);
            expect($section.find('.icc-bestsellers__slide--clone').length).toBe(0);
        });
    });
});
