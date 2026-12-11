/*
 * This file is part of LimeSurvey
 * See COPYRIGHT.php for copyright notices and details.
 * @license magnet:?xt=urn:btih:cf05388f2679ee054f2beb29a391d25f4e673ac3&dn=gpl-2.0.txt  GNU/GPL License v2 or later
 */

/**
 * Makes the drag-and-drop lists of a ranking question usable without dragging:
 * with the keyboard, with a screen reader and with a single click or tap.
 * Used by the core ranking question and by the ranking_advanced question theme.
 *
 * Every item gets real buttons (add, move up, move down, remove), the lists are exposed to assistive
 * technology and the dropdowns are taken out of the tab order: they only carry the values from then on.
 *
 * @param {Object} options
 * @param {string|number} options.questionId The question ID
 * @param {string|number} options.maxAnswers Maximum number of items in the ranking, 0 or empty for no limit
 * @param {Function} options.onChange Called after a button moved an item, has to update the dropdowns
 */
var RankingAccessibility = function (options) {
    "use strict";
    var questionId = options.questionId,
        maxAnswers = parseInt(options.maxAnswers, 10),
        onChange = options.onChange || function () {},
        // Labels and announcements, see RenderRanking::render()
        lang = $.extend({
            add: 'Add',
            up: 'Move up',
            down: 'Move down',
            remove: 'Remove',
            addItem: 'Add %s to your ranking',
            upItem: 'Move %s up',
            downItem: 'Move %s down',
            removeItem: 'Remove %s from your ranking',
            position: '%1$s is now at position %2$s of %3$s.',
            removed: '%s was removed from your ranking.'
        }, (window.LSvar && LSvar.lang && LSvar.lang.rankactions) || {});

    var itemSelector = '.sortable-item',
        actions = ['add', 'up', 'down', 'remove'],
        icons = {
            add: 'M8 3v10M3 8h10',
            up: 'M8 13V3M3.5 7.5 8 3l4.5 4.5',
            down: 'M8 3v10M3.5 8.5 8 13l4.5-4.5',
            remove: 'M4 4l8 8M12 4l-8 8'
        },
        $choice = $('#sortable-choice-' + questionId),
        $rank = $('#sortable-rank-' + questionId),
        $status = $(),
        statusTimer = null;

    /**
     * All items of both lists
     * @return {jQuery}
     */
    var getItems = function () {
            return $choice.children(itemSelector).add($rank.children(itemSelector));
        },

        /**
         * No more items can be added to the ranking
         * @return {boolean}
         */
        isFull = function () {
            return maxAnswers > 0 && $rank.children(itemSelector).length >= maxAnswers;
        },

        /**
         * Replace the placeholders of a translated text: numbered (%1$s, %2$s) or one after the other (%s)
         * @param {string} pattern
         * @param {Array} values
         * @return {string}
         */
        format = function (pattern, values) {
            var index = 0;
            return pattern.replace(/%(?:(\d+)\$)?s/g, function (match, number) {
                return number ? values[number - 1] : values[index++];
            });
        },

        /**
         * The text of an item, images are replaced by their alternative text
         * @param {jQuery} $item
         * @return {string}
         */
        getItemText = function ($item) {
            var $clone = $item.find('.ls-rank-item-label').first().clone();
            $clone.find('[aria-hidden="true"], .selector__index_row, script, style').remove();
            $clone.find('img[alt]').each(function () {
                $(this).replaceWith(document.createTextNode(' ' + this.alt + ' '));
            });
            // Keep the words of consecutive blocks apart
            $clone.find('p, div, br, li, tr, td, th, h1, h2, h3, h4, h5, h6, blockquote').after(' ');
            return $.trim($clone.text().replace(/\s+/g, ' '));
        },

        /**
         * Tell screen reader users what happened
         * @param {string} message
         */
        announce = function (message) {
            window.clearTimeout(statusTimer);
            // Emptied first, so the same message is read again when it is repeated
            $status.text('');
            statusTimer = window.setTimeout(function () {
                $status.text(message);
            }, 100);
        },

        /**
         * Create one of the buttons of an item, its name (e.g. "Move Option A up") is set by refresh()
         * @param {string} action One of add, up, down, remove
         * @param {string} itemKey Unique key of the item
         * @return {jQuery}
         */
        createButton = function (action, itemKey) {
            var $button = $('<button type="button"></button>')
                .addClass('ls-rank-action ls-rank-action-' + action)
                .attr({
                    'id': 'ls-rank-' + action + '-' + itemKey,
                    'data-rank-action': action
                });
            // The title only gives sighted pointer users a tooltip, the button gets its own name
            $('<span class="ls-rank-action-icon" aria-hidden="true"></span>')
                .attr('title', lang[action])
                .html('<svg width="16" height="16" viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" focusable="false"><path d="' + icons[action] + '"/></svg>')
                .appendTo($button);
            return $button;
        },

        /**
         * Wrap the content of an item in a label and add the buttons
         * @param {jQuery} $item
         * @param {number} index Position of the item at load, used when the item has no ID
         */
        prepareItem = function ($item, index) {
            // In the blocks visualization the content is in an inner element that fills the block
            var $body = $item.find('.sortable-block-content').first(),
                itemKey = $item.attr('id') || ('q' + questionId + '-' + index);
            if (!$body.length) {
                $body = $item;
            }
            if ($body.children('.ls-rank-actions').length) {
                return;
            }
            // Drag handles are decoration for anything but a pointer
            $item.find('.selector__dragHandle, .icon-divider').attr('aria-hidden', 'true');

            var $label = $('<span class="ls-rank-item-label"></span>').attr('id', 'ls-rank-label-' + itemKey),
                $actions = $('<span class="ls-rank-actions"></span>');
            $label.append($body.contents());
            $.each(actions, function (key, action) {
                $actions.append(createButton(action, itemKey));
            });
            // Keep the buttons away from drag-and-drop and from the double-click that moves the item
            $actions.on('mousedown pointerdown touchstart dblclick', function (event) {
                event.stopPropagation();
            });
            $body.addClass('ls-rank-item-body').append($label).append($actions);
            $item.addClass('ls-rank-item');
            // Items without any text (e.g. an image without alternative text) are named by their code,
            // else all their buttons would have the same name
            if (getItemText($item) === '' && $item.data('value') !== undefined) {
                $('<span class="ls-rank-item-code"></span>').text($item.data('value')).appendTo($label);
            }
            if (!$item.is('li')) {
                $item.attr('role', 'listitem');
            }
        },

        /**
         * Name a list with the title shown above it
         * @param {jQuery} $list
         * @param {string} name Used for the ID of the title
         */
        labelList = function ($list, name) {
            var $title = $list.parent().find('.sortable-subtitle').first();
            // Lists without bullets lose their list semantics in some screen readers
            $list.attr('role', 'list');
            if ($title.length) {
                if (!$title.attr('id')) {
                    $title.attr('id', 'ls-rank-title-' + name + '-' + questionId);
                }
                $list.attr('aria-labelledby', $title.attr('id'));
            }
        },

        /**
         * Show the buttons that fit the list an item is in, disable those that can't be used
         */
        refresh = function () {
            var $ranked = $rank.children(itemSelector),
                lastPosition = $ranked.length - 1,
                full = isFull();
            getItems().each(function () {
                var $item = $(this),
                    position = $ranked.index(this),
                    isRanked = position !== -1,
                    isDisabled = $item.is('.ls-irrelevant, .ls-disabled, .disabled'),
                    itemText = getItemText($item);
                // The text of an item can change (expressions), so the names of its buttons are set again each time
                $.each(actions, function (key, action) {
                    $item.find('.ls-rank-action-' + action).attr('aria-label', format(lang[action + 'Item'], [itemText]));
                });
                $item.find('.ls-rank-action-add').prop('hidden', isRanked).prop('disabled', isDisabled || full);
                $item.find('.ls-rank-action-up').prop('hidden', !isRanked).prop('disabled', position <= 0);
                $item.find('.ls-rank-action-down').prop('hidden', !isRanked).prop('disabled', position === lastPosition);
                $item.find('.ls-rank-action-remove').prop('hidden', !isRanked);
            });
        },

        /**
         * The same button of the closest other item of the list: the following one if there is any, else the previous one
         * @param {jQuery} $item
         * @param {string} buttonSelector
         * @return {jQuery}
         */
        getNeighbourButton = function ($item, buttonSelector) {
            var $button = $item.nextAll(itemSelector).find(buttonSelector).filter(':visible:enabled').first();
            if (!$button.length) {
                $button = $item.prevAll(itemSelector).find(buttonSelector).filter(':visible:enabled').last();
            }
            return $button;
        },

        /**
         * Do the action of a button, then keep the focus on a sensible button and announce the result
         * @param {jQuery} $button
         */
        doAction = function ($button) {
            var $item = $button.closest(itemSelector),
                action = $button.data('rank-action'),
                $focus = $button;

            switch (action) {
                case 'add':
                    if (isFull()) {
                        return;
                    }
                    // Go on with the next available item, so several items can be added in a row
                    $focus = getNeighbourButton($item, '.ls-rank-action-add');
                    $item.appendTo($rank);
                    break;
                case 'remove':
                    $focus = getNeighbourButton($item, '.ls-rank-action-remove');
                    $item.appendTo($choice);
                    break;
                case 'up':
                    $item.insertBefore($item.prevAll(itemSelector).first());
                    break;
                case 'down':
                    $item.insertAfter($item.nextAll(itemSelector).first());
                    break;
                default:
                    return;
            }

            onChange();
            refresh();

            // Moving an element drops the focus, and the wanted button can be disabled or hidden by now
            $focus = $focus.filter(':visible:enabled');
            if (!$focus.length) {
                $focus = $item.find('.ls-rank-action').filter(':visible:enabled').first();
            }
            $focus.trigger('focus');

            if (action === 'remove') {
                announce(format(lang.removed, [getItemText($item)]));
            } else {
                announce(format(lang.position, [
                    getItemText($item),
                    $rank.children(itemSelector).index($item) + 1,
                    $rank.children(itemSelector).length
                ]));
            }
        },

        /**
         * Set up the lists, has to be called before the height of the items and lists is computed
         */
        init = function () {
            var $question = $('#question' + questionId),
                $selectList = $question.find('.select-list'),
                $lists = $choice.closest('.answers-list');
            if (!$choice.length || !$rank.length) {
                return;
            }

            // The lists replace the dropdowns for everybody: they take over their group name and description
            $lists.removeAttr('aria-hidden').attr('role', 'group');
            $.each(['aria-labelledby', 'aria-describedby'], function (key, attribute) {
                if ($selectList.attr(attribute)) {
                    $lists.attr(attribute, $selectList.attr(attribute));
                }
            });
            // The dropdowns stay in the form for their values only. Not displayed at all: nobody can reach them,
            // and the survey themes don't try to put the focus on them after a validation error
            $selectList.hide();

            labelList($choice, 'choice');
            labelList($rank, 'rank');
            getItems().each(function (index) {
                prepareItem($(this), index);
            });

            // After the lists and not inside: their container is a grid row, which sizes all its children
            $status = $('<div class="ls-rank-status" role="status" aria-live="polite" aria-atomic="true"></div>').insertAfter($lists);

            $lists.on('click', '.ls-rank-action', function (event) {
                event.preventDefault();
                // Second click of a double-click: another item moved under the pointer after the first click,
                // the click would move an item the user did not choose
                if (event.originalEvent && event.originalEvent.detail > 1) {
                    return;
                }
                doAction($(this));
            });
            // The names of the buttons include the text of the item, which expressions can change
            $question.on('html:updated', itemSelector, function () {
                window.setTimeout(refresh, 0);
            });
            // Items can be disabled or enabled by a filter, the class is set by another handler of the same event
            $question.on('relevance:on relevance:off', itemSelector, function () {
                window.setTimeout(refresh, 0);
            });
            refresh();
        };

    return {
        init: init,
        refresh: refresh
    };
};
