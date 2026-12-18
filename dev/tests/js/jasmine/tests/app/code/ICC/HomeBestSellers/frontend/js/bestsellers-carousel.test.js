/**
 * Copyright © ICC. All rights reserved.
 * See COPYING.txt for license details.
 */

define([
    'jquery',
    'ICC_HomeBestSellers/js/bestsellers-carousel'
], function ($) {
    'use strict';

    var $section;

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
                '<a class="icc-bestsellers__image-link" href="/p' + i + '" tabindex="-1" aria-hidden="true">img</a>' +
                '<a class="icc-bestsellers__name" href="/p' + i + '">Product ' + i + '</a></li>';
        }
        html += '</ul></div>' +
            '<button type="button" class="icc-bestsellers__prev" aria-label="Previous products" hidden></button>' +
            '<button type="button" class="icc-bestsellers__next" aria-label="Next products" hidden></button>' +
            '</section>';

        return $(html).appendTo('body');
    }

    /**
     * IDs of the slides in view, as numbers.
     *
     * @return {Array}
     */
    function visibleIds() {
        return $section.bestsellersCarousel('getVisibleSlides').map(function () {
            return Number($(this).attr('data-id'));
        }).get();
    }

    /**
     * IDs expected in view when the first visible product is `first` of `total`.
     *
     * @param {Number} first 1-based
     * @param {Number} total
     * @return {Array}
     */
    function expectedIds(first, total) {
        return [0, 1, 2].map(function (shift) {
            return (first - 1 + shift) % total + 1;
        });
    }

    describe('ICC_HomeBestSellers/js/bestsellers-carousel manual navigation', function () {
        beforeEach(function () {
            $section = build(6);
            $section.bestsellersCarousel();
        });

        afterEach(function () {
            $section.remove();
        });

        it('shows the first three products and un-hides both buttons', function () {
            expect(visibleIds()).toEqual([1, 2, 3]);
            expect($section.find('.icc-bestsellers__prev').prop('hidden')).toBe(false);
            expect($section.find('.icc-bestsellers__next').prop('hidden')).toBe(false);
        });

        it('moves forward by one slide on right and back by one slide on left', function () {
            $section.find('.icc-bestsellers__next').trigger('click');
            expect($section.bestsellersCarousel('getIndex')).toBe(1);
            expect(visibleIds()).toEqual([2, 3, 4]);

            $section.find('.icc-bestsellers__next').trigger('click');
            expect(visibleIds()).toEqual([3, 4, 5]);

            $section.find('.icc-bestsellers__prev').trigger('click');
            expect($section.bestsellersCarousel('getIndex')).toBe(1);
            expect(visibleIds()).toEqual([2, 3, 4]);
        });

        it('reaches every product within five presses of right', function () {
            var seen = {},
                press;

            visibleIds().forEach(function (id) {
                seen[id] = true;
            });

            for (press = 0; press < 3; press++) {
                $section.find('.icc-bestsellers__next').trigger('click');
                visibleIds().forEach(function (id) {
                    seen[id] = true;
                });
            }

            expect(Object.keys(seen).length).toBe(6);
        });

        it('wraps from the last to the first product on right and keeps three in view', function () {
            var press;

            for (press = 1; press <= 7; press++) {
                $section.find('.icc-bestsellers__next').trigger('click');
                expect(visibleIds()).toEqual(expectedIds(press % 6 + 1, 6));
            }

            expect($section.bestsellersCarousel('getIndex')).toBe(1);
        });

        it('wraps from the first to the last product on left and keeps three in view', function () {
            $section.find('.icc-bestsellers__prev').trigger('click');
            expect($section.bestsellersCarousel('getIndex')).toBe(5);
            expect(visibleIds()).toEqual(expectedIds(6, 6));

            $section.find('.icc-bestsellers__prev').trigger('click');
            expect($section.bestsellersCarousel('getIndex')).toBe(4);
            expect(visibleIds()).toEqual(expectedIds(5, 6));
        });

        it('moves exactly one slide per press for rapid presses and never leaves a blank state', function () {
            var press;

            for (press = 1; press <= 25; press++) {
                $section.find('.icc-bestsellers__next').trigger('click');
                expect($section.bestsellersCarousel('getVisibleSlides').length).toBe(3);
                expect($section.bestsellersCarousel('getIndex')).toBe(press % 6);
            }

            for (press = 1; press <= 25; press++) {
                $section.find('.icc-bestsellers__prev').trigger('click');
                expect($section.bestsellersCarousel('getVisibleSlides').length).toBe(3);
                expect($section.bestsellersCarousel('getIndex')).toBe((25 - press) % 6);
            }
        });

        it('settles from a clone back to the real slides after the movement ends', function () {
            var $track = $section.find('.icc-bestsellers__track'),
                press;

            for (press = 0; press < 6; press++) {
                $section.find('.icc-bestsellers__next').trigger('click');
            }

            expect($section.bestsellersCarousel('getVisibleSlides').first().hasClass(
                'icc-bestsellers__slide--clone'
            )).toBe(true);

            $track.trigger('transitionend');

            expect($section.bestsellersCarousel('getVisibleSlides').first().hasClass(
                'icc-bestsellers__slide--clone'
            )).toBe(false);
            expect(visibleIds()).toEqual([1, 2, 3]);
        });

        it('settles through the fallback timer when no transition event fires', function () {
            var press;

            jasmine.clock().install();

            for (press = 0; press < 6; press++) {
                $section.find('.icc-bestsellers__next').trigger('click');
            }
            jasmine.clock().tick(600);

            expect($section.bestsellersCarousel('getVisibleSlides').first().hasClass(
                'icc-bestsellers__slide--clone'
            )).toBe(false);

            jasmine.clock().uninstall();
        });

        it('uses real button elements so Enter and Space activate them natively', function () {
            var prev = $section.find('.icc-bestsellers__prev')[0],
                next = $section.find('.icc-bestsellers__next')[0];

            expect(prev.tagName).toBe('BUTTON');
            expect(next.tagName).toBe('BUTTON');
            expect(prev.type).toBe('button');
            expect(next.type).toBe('button');
        });

        it('marks clones aria-hidden and takes their links out of the tab order', function () {
            var $clones = $section.find('.icc-bestsellers__slide--clone');

            expect($clones.length).toBe(6);
            $clones.each(function () {
                expect($(this).attr('aria-hidden')).toBe('true');
                $(this).find('a, button').each(function () {
                    expect($(this).attr('tabindex')).toBe('-1');
                });
            });
        });

        it('exposes only the visible real slides to assistive technology and the keyboard', function () {
            var $real = $section.find('.icc-bestsellers__slide').not('.icc-bestsellers__slide--clone');

            expect($real.eq(0).attr('aria-hidden')).toBeUndefined();
            expect($real.eq(0).find('.icc-bestsellers__name').attr('tabindex')).toBeUndefined();
            expect($real.eq(0).find('.icc-bestsellers__image-link').attr('tabindex')).toBe('-1');
            expect($real.eq(4).attr('aria-hidden')).toBe('true');
            expect($real.eq(4).find('.icc-bestsellers__name').attr('tabindex')).toBe('-1');

            $section.find('.icc-bestsellers__next').trigger('click').trigger('click').trigger('click');

            expect($real.eq(0).attr('aria-hidden')).toBe('true');
            expect($real.eq(4).attr('aria-hidden')).toBeUndefined();
            expect($real.eq(4).find('.icc-bestsellers__name').attr('tabindex')).toBeUndefined();
        });

        it('restores the server markup when destroyed', function () {
            $section.bestsellersCarousel('destroy');

            expect($section.find('.icc-bestsellers__slide--clone').length).toBe(0);
            expect($section.find('.icc-bestsellers__prev').prop('hidden')).toBe(true);
            expect($section.hasClass('icc-bestsellers--active')).toBe(false);
        });
    });

    describe('ICC_HomeBestSellers/js/bestsellers-carousel with few products', function () {
        afterEach(function () {
            $section.remove();
        });

        [1, 2, 3].forEach(function (count) {
            it('keeps the buttons hidden and adds no clones for ' + count + ' product(s)', function () {
                $section = build(count);
                $section.bestsellersCarousel();

                expect($section.find('.icc-bestsellers__prev').prop('hidden')).toBe(true);
                expect($section.find('.icc-bestsellers__next').prop('hidden')).toBe(true);
                expect($section.find('.icc-bestsellers__slide--clone').length).toBe(0);
                expect($section.hasClass('icc-bestsellers--active')).toBe(false);
            });
        });

        it('shows the buttons from four products on', function () {
            $section = build(4);
            $section.bestsellersCarousel();

            expect($section.find('.icc-bestsellers__next').prop('hidden')).toBe(false);
            expect(visibleIds()).toEqual([1, 2, 3]);
        });
    });
});
