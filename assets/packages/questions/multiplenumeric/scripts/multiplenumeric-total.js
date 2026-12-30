/**
 * @license This file is part of LimeSurvey
 * See COPYRIGHT.php for copyright notices and details.
 *
 * Multiple numerical with Remaining or Total (multiplenumeric/rows/dynamic.twig) : the rows announced with their label (WCAG 4.1.3).
 * ExpressionScript only replaces the value (LEMtailor span), and screen readers read only this value even with aria-atomic on the row :
 * the text of the rows (label, prefix, value, suffix) is set in the status region of the list, only if it changes.
 * The sum tips in error are added after the rows (WCAG 3.3.1) : each new total tells if the sum is still wrong.
 * The sum tips get ls-em-tip-in-status : not in the alert of the question (triggerEmAlertErrors), not announced twice.
 */
(function () {
    "use strict";
    var rowsSelector = '.ls-group-remaining, .ls-group-total';
    var sumTipsSelector = '.em_sum_equals, .em_sum_range';
    var rowsText = function ($list) {
        return $list.find(rowsSelector).map(function () {
            return $(this).text().replace(/\s+/g, ' ').trim();
        }).get().join('. ');
    };
    /* Text at load : not announced */
    $(function () {
        $('.ls-group-dynamic-status').each(function () {
            var $list = $(this).closest('ul');
            $(this).closest('.question-container').find(sumTipsSelector).addClass('ls-em-tip-in-status');
            if ($list.data('lsStatusText') === undefined) {
                $list.data('lsStatusText', rowsText($list));
            }
        });
    });
    $(document).on('html:updated', ".ls-group-remaining [id^='LEMtailor_Q_'], .ls-group-total [id^='LEMtailor_Q_']", function () {
        var $list = $(this).closest('ul');
        if (!$list.find('.ls-group-dynamic-status').length) {
            return;
        }
        /* Once for all the rows updated during the same ExpressionScript run, after the classes of the tips are updated */
        clearTimeout($list.data('lsStatusTimeout'));
        $list.data('lsStatusTimeout', setTimeout(function () {
            var text = rowsText($list);
            var previousText = $list.data('lsStatusText');
            $list.data('lsStatusText', text);
            /* Update before the text at load is set (ExpressionScript run at load) or same text : not announced */
            if (previousText === undefined || previousText === text) {
                return;
            }
            var sumErrors = $list.closest('.question-container').find('.ls-em-tip.ls-em-error').filter(sumTipsSelector).map(function () {
                return $(this).text().replace(/\s+/g, ' ').trim();
            }).get().filter(Boolean);
            $list.find('.ls-group-dynamic-status').text([text].concat(sumErrors).join('. '));
        }, 0));
    });
})();
