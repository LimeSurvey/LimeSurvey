/*
    LimeSurvey
    Copyright (C) 2007-2026 The LimeSurvey Project Team
    All rights reserved.
    License: GNU/GPL License v3 or later, see LICENSE.php
    LimeSurvey is free software. This version may have been modified pursuant
    to the GNU General Public License, and as distributed it includes or
    is derivative of works licensed under the GNU General Public License or
    other free or open source software licenses.
    See COPYRIGHT.php for copyright notices and details.


    (¯`·._.·(¯`·._.·  Theme main JavaScript   ·._.·´¯)·._.·´¯)

     Javascript file for this template.

     You'd rather not touch it. This file can be overwritten by an update.


     ██████╗  ██████╗     ███╗   ██╗ ██████╗ ████████╗    ████████╗ ██████╗ ██╗   ██╗ ██████╗██╗  ██╗    ██╗
     ██╔══██╗██╔═══██╗    ████╗  ██║██╔═══██╗╚══██╔══╝    ╚══██╔══╝██╔═══██╗██║   ██║██╔════╝██║  ██║    ██║
     ██║  ██║██║   ██║    ██╔██╗ ██║██║   ██║   ██║          ██║   ██║   ██║██║   ██║██║     ███████║    ██║
     ██║  ██║██║   ██║    ██║╚██╗██║██║   ██║   ██║          ██║   ██║   ██║██║   ██║██║     ██╔══██║    ╚═╝
     ██████╔╝╚██████╔╝    ██║ ╚████║╚██████╔╝   ██║          ██║   ╚██████╔╝╚██████╔╝╚██████╗██║  ██║    ██╗
     ╚═════╝  ╚═════╝     ╚═╝  ╚═══╝ ╚═════╝    ╚═╝          ╚═╝    ╚═════╝  ╚═════╝  ╚═════╝╚═╝  ╚═╝    ╚═╝

     Please, use custom.js

*/


/**
 * The general Template closure.
 * This is to capsule eventual errors inside of the template function, so the general script all run as the should
 */
// Global constructor, used in multiple twig files
// eslint-disable-next-line no-unused-vars
var ThemeScripts = function () {
    // defining the console object once. Also filtered by the global setting
    // eslint-disable-next-line no-console
    var logObject = console.ls ? (window.debugState.frontend ? console.ls : console.ls.silent) : console;
    /**
     * The function focusFirst puts the Focus on the first non-hidden element in the Survey.
     * Normally this is the first input field (the first answer).
     */
    var focusFirst = function focusFirst() {
        $('#limesurvey :input:visible:enabled:first').focus();
    };

    /**
     * fix padding of body according to navbar-fixed-top
     * in endpage and in $(window).resize
     */
    var fixBodyPadding = function fixBodyPadding() {
        /* The 60 px is fixed in template.css */
        $('body').css('padding-top', Math.round($('#survey-nav').height()) + 'px');
    };

    /**
     * Hide some part if empty
     * Some can be needed if contain only js
     * Some are not really needed : little margin only is shown
     * Allowed content -> <script> and <img/>
     */
    var hideEmptyPart = function hideEmptyPart() {
        $('.question-help-container').each(function () {
            /* Only if have only script tag inside or empty tag */
            if ($(this).text().trim() == '' && !/<img/.test($(this).html())) {
                $(this).addClass('d-none');
            }
        });
        $('.group-description').each(function () {
            /* Only if have only script tag inside or empty tag */
            if ($(this).text().trim() == '' && !/<img/.test($(this).html())) {
                $(this).addClass('d-none');
            }
        });
        $('.question-help-container.hidden').on('html:updated', function () {
            if ($(this).text().trim() != '' && !/<img/.test($(this).html())) {
                $(this).removeClass('d-none');
            }
        });
        // .question-help-container:not(.hidden) don't work ?
        $('.question-help-container').on('html:updated', function () {
            if ($(this).text().trim() == '' && !/<img/.test($(this).html())) {
                $(this).addClass('d-none');
            }
        });
    };

    var initTopMenuLanguageChanger = function (selectorItem, selectorGlobalForm) {
        // $(selectorContainer).height($('#main-row').height());
        $(selectorItem).on('click', function () {
            var lang = $(this).data('limesurvey-lang');
            /* The limesurvey form exist in document, move select and button inside and click */
            $(selectorGlobalForm + ' [name=\'lang\']').remove();                        // Remove existing lang selector
            $('<input type=\'hidden\'>').attr('name', 'lang').val(lang).appendTo($(selectorGlobalForm));
        });
    };

    /**
     * Error of a question announced when it happens: the first tip in error of the question is set in its empty role alert (question.twig), empty if none.
     * The tips get classChangeError or classChangeGood at each ExpressionScript run (each key, each click), the first run at page load included:
     * ignored until the first action of the participant on the page (capture: before any other handler, whatever the order of the scripts).
     * Question in error after a failed submit (input-error set by the server): when the focus first enters it, its mandatory tips (no event) or its first tip in error are set.
     */
    var announceQuestionErrors = function announceQuestionErrors() {
        var initialRun = true;
        var actionEvents = ['keydown', 'mousedown', 'touchstart'];
        var endInitialRun = function () {
            initialRun = false;
            actionEvents.forEach(function (eventName) {
                document.removeEventListener(eventName, endInitialRun, true);
            });
        };
        actionEvents.forEach(function (eventName) {
            document.addEventListener(eventName, endInitialRun, true);
        });
        $(document).on('classChangeError classChangeGood', '.ls-em-tip', function () {
            if (initialRun) {
                return;
            }
            var $question = $(this).closest('.question-container');
            var $alert = $question.find('.ls-question-alert');
            /* Question view changed by the theme (no alert, or the alert of another question inside): not handled */
            if ($alert.length !== 1) {
                return;
            }
            /* After the classes of the tips are updated (survey.js), once for all the tips changed during the same ExpressionScript run */
            clearTimeout($alert.data('alertTimeout'));
            $alert.data('alertTimeout', setTimeout(function () {
                var text = $question.find('.ls-em-tip.ls-em-error').not('.ls-question-mandatory').first().text().trim();
                /* Mandatory tips in the alert while the question is not answered: set again when no other tip is in error */
                if (text === '' && $question.data('mandatoryAlert')) {
                    text = $question.data('mandatoryAlert');
                }
                /* Only if it changes: the same error is not announced again at each key */
                if ($alert.text() !== text) {
                    $alert.text(text);
                }
            }, 0));
        });
        $(document).on('focusin', '.question-container.input-error', function () {
            var $question = $(this);
            var $alert = $question.find('.ls-question-alert');
            /* Question view changed by the theme (no alert, or the alert of another question inside): not handled */
            if ($alert.length !== 1) {
                return;
            }
            /* Once: not at each focus of an answer */
            if ($question.data('errorAnnounced')) {
                return;
            }
            $question.data('errorAnnounced', true);
            /* All the mandatory tips, as shown (the generic one, then the specific one: check an item, Other text…) */
            var mandatoryText = $question.find('.ls-question-mandatory').map(function () {
                return $(this).text().trim();
            }).get().filter(Boolean).join(' ');
            var text = mandatoryText || $question.find('.ls-em-tip.ls-em-error').first().text().trim();
            $question.data('mandatoryAlert', mandatoryText);
            /* Already set by the ExpressionScript run if the error happened in this page */
            if ($alert.text() !== text) {
                $alert.text(text);
            }
        });
        /* Mandatory tip in the alert: no ExpressionScript event when the question is answered, emptied then (except a tip in error) */
        $(document).on('input change', '.question-container', function () {
            var $question = $(this);
            if (!$question.data('mandatoryAlert') || !isAnswered($question)) {
                return;
            }
            $question.data('mandatoryAlert', false);
            $question.find('.ls-question-alert').text($question.find('.ls-em-tip.ls-em-error').first().text().trim());
        });
    };

    /**
     * Is the answer not in an irrelevant subquestion (filter of jQuery)
     * @return {boolean}
     */
    var isRelevant = function isRelevant() {
        return !$(this).closest('.ls-irrelevant').length;
    };

    /**
     * Is the mandatory list with comment question answered, as ExpressionScript: An item checked or selected, the comment is not needed
     * @param {jQuery} $question .question-container.list-with-comment
     * @return {boolean}
     */
    var isListWithCommentAnswered = function isListWithCommentAnswered($question) {
        return $question.find('.radio-item input:radio').is(':checked') ||
            String($question.find('select.list-question-select').val() || '') !== '';
    };

    /**
     * Is the mandatory multiple choice with comments question answered, as ExpressionScript: An item checked or the Other text filled (Other has no checkbox), the comments are not needed
     * @param {jQuery} $question .question-container.multiple-opt-comments
     * @return {boolean}
     */
    var isMultipleChoiceWithCommentsAnswered = function isMultipleChoiceWithCommentsAnswered($question) {
        return $question.find('.checkbox-item input:checkbox').filter(isRelevant).is(':checked') ||
            $question.find('.other-text-item input:text').filter(isRelevant).filter(function () {
                return String($(this).val() || '').trim() !== '';
            }).length > 0;
    };

    /**
     * Is the mandatory ranking question answered, as ExpressionScript: Each rank filled, only one if min or max answers is set (data-ranking-limited of answer.twig, each rank if the view does not have it)
     * @param {jQuery} $question .question-container.ranking
     * @return {boolean}
     */
    var isRankingAnswered = function isRankingAnswered($question) {
        var $ranks = $question.find('.select-item select');
        var ranked = $ranks.filter(function () {
            return String($(this).val() || '') !== '';
        }).length;
        if ($question.find('[data-ranking-limited="1"]').length) {
            return ranked > 0;
        }
        // Irrelevant choices (array filter) can not be ranked: Not more ranks than relevant choices
        var $choices = $question.find('.ls-choice');
        var relevantChoices = $choices.length ? $choices.not('.ls-irrelevant').length : $ranks.length;
        return ranked >= Math.min($ranks.length, relevantChoices);
    };

    /**
     * Is the mandatory question answered
     * Ranking, list with comment, multiple choice with comments: see their own function
     * Each text, date and select filled, each group of radio checked, one checkbox checked (in each row of an array). Other text only when its box is checked. Not comment, not the input of the slider widget (…slid: the value is in the other input). Not in irrelevant subquestions.
     * @param {jQuery} $question .question-container
     * @return {boolean}
     */
    var isAnswered = function isAnswered($question) {
        if ($question.hasClass('ranking')) {
            return isRankingAnswered($question);
        }
        if ($question.hasClass('list-with-comment')) {
            return isListWithCommentAnswered($question);
        }
        if ($question.hasClass('multiple-opt-comments')) {
            return isMultipleChoiceWithCommentsAnswered($question);
        }
        var requiredSelector = '.text-item:not(.other-text-item):not(.comment-item) input:text:not([name$="slid"]),' +
            '.text-item:not(.other-text-item):not(.comment-item) textarea,.dropdown-item select,.radio-item input:radio,.checkbox-item input:checkbox,' +
            '.date-item input.date-control,select.list-question-select';
        var answered = true;
        $question.find(requiredSelector).filter(isRelevant).each(function () {
            var name = this.name;
            if ($(this).is(':radio')) {
                answered = answered && $question.find(':radio').filter(function () { return this.name === name; }).is(':checked');
            } else if ($(this).is(':checkbox')) {
                /* As ExpressionScript: one box checked in each row of an array, else in the question */
                var $group = $(this).closest('tr', $question[0]);
                answered = answered && ($group.length ? $group : $question).find('.checkbox-item input:checkbox').filter(isRelevant).is(':checked');
            } else {
                var value = String($(this).val() || '').trim();
                /* Date in dropdowns: "INVALID" while a part is missing (date.js) */
                answered = answered && value !== '' && !($(this).is('.date-control') && value === 'INVALID');
            }
        });
        /* Other box checked (multiple choice): its text is needed too, as on the server. In a list, the text of Other is only checked by its ExpressionScript validation (other_comment_mandatory) */
        $question.find('.other-text-item input:text').filter(isRelevant).each(function () {
            var otherChecked = $(this).closest('li').find('input:checkbox:checked').length > 0;
            answered = answered && (!otherChecked || String($(this).val() || '').trim() !== '');
        });
        return answered;
    };

    var init = function () {
        announceQuestionErrors();

        /**
         * Code included inside this will only run once the page Document Object Model (DOM) is ready for JavaScript code to execute
         * @see https://learn.jquery.com/using-jquery-core/document-ready/
         * Also it will run on a complete pageload via the internal pjax system
         */
        $(document).on('ready pjax:scriptcomplete', function () {
            /* Uncomment below if you want to use the focusFirst function */
            //focusFirst();
            /* Some function are launched in endpage.pstpl */
            hideEmptyPart();
            // If list of nav-bar action is empty: remove it (else .navbar-toggle is shown on small screen) //
            if (!$('#navbar li').length) {
                $('#navbar').remove();
                $('[data-target=\'#navbar\']').remove();
            }

            // Scroll to first error and move the keyboard focus to it - After user close modal -
            if ($('.input-error').length > 0 || $('.ls-em-error').length > 0) {
                $('#bootstrap-alert-box-modal').on('hidden.bs.modal', function () {

                    var $firstError = ($('.input-error').length > 0) ? $('.input-error').first() : $('.ls-em-error').first();
                    /* No error element: nothing to scroll to or focus */
                    if (!$firstError.length) {
                        return;
                    }

                    var $pixToScroll = ($firstError.offset().top - 100);
                    $('html, body').animate({
                        scrollTop: $pixToScroll + 'px'
                    }, 'fast');

                    /* Only one text field or select in the answers: focus it, else (radio, checkbox, array…) focus the question text (W3C: tabindex="-1" on a static element). Radio and checkbox can be hidden by CSS: they are shown when not inside .ls-irrelevant */
                    var $question = $firstError.closest('.question-container');
                    var $answers = $question.find('.ls-answers');
                    var $inputs = $answers.find(':input:visible').not('button, :radio, :checkbox, [type="button"], [type="submit"], [type="reset"]');
                    var $choices = $answers.find(':radio, :checkbox').filter(function () { return !$(this).closest('.ls-irrelevant').length; });
                    var $focusTarget = ($inputs.length === 1 && $choices.length === 0) ? $inputs : $question.find('[id^="ls-question-text-"]').first();
                    if (!$focusTarget.is(':input')) {
                        $focusTarget.attr('tabindex', '-1');
                    }
                    if ($focusTarget.length) {
                        $focusTarget.get(0).focus({preventScroll: true});
                    }
                });
            }

            $('.language-changer').each(function () {
                var $that = $(this);
                if (!$.trim($that.children('div').html())) {
                    $that.hide();
                }
            });

            // Hide the menu buttons at the end of the Survey
            if ($('.hidemenubutton').length > 0) {
                $('.navbar-right').hide();
            }

            //Survey list container
            if ($('#surveys-list-container').length > 0) {
                var footerHeight = $('#surveyListFooter').outerHeight();
                var headerHeight = 2 * $('#survey-nav').outerHeight();
                var bodyHeight = $(document).height() - (footerHeight + headerHeight);
                logObject.log({
                    footerHeight: footerHeight,
                    headerHeight: headerHeight,
                    bodyHeight: bodyHeight
                });
                $('#surveys-list-container').css('min-height', bodyHeight + 'px');
            }

            // Captcha action
            if ($('#reloadCaptcha').length > 0) {
                $('#reloadCaptcha').on('click', function (e) {
                    e.preventDefault();
                    window.location.reload();
                });
            }

            // Survey list footer
            if ($('#surveyListFooter').length > 0) {
                var $surveyListFooter = $('#surveyListFooter');
                $('#outerframeContainer').after($surveyListFooter);
            }

            $(function () {
                //show tooltips
                var tooltipTriggerList = [].slice.call(document.querySelectorAll('[data-bs-toggle="tooltip"]'))
                var tooltipList = tooltipTriggerList.map(function (tooltipTriggerEl) {
                    return new bootstrap.Tooltip(tooltipTriggerEl)
                });
            });

            // Bind language changer onclick event.
            // This function is defined in assets/packages/limesurvey/survey.js
            // eslint-disable-next-line no-undef
            activateLanguageChanger();

            //Fix the navigation overflow
            fixBodyPadding();
        });

        /**
         * Code included inside this will run each time windows is resized
         * @see https://api.jquery.com/resize/
         */
        $(window).resize(function () {
            fixBodyPadding();
        });
        var onkeyEventInput = function (e) {
            var code = (e.keyCode ? e.keyCode : e.which);
            if (code == 13 && e.ctrlKey != true) {
                e.preventDefault();
                if ($(this).closest('.question-container').hasClass('multiple-short-txt')) {
                    if ($(this).closest('.question-item').next('.question-item').length > 0) {
                        $(this).closest('.question-item').next('.question-item').find('input, textarea').first().focus();
                        return;
                    }
                }
                $(this).closest('.question-container').next('.question-container').find('input, textarea').first().focus();
            } else if (code == 13 && e.ctrlKey == true) {
                $('.action--ls-button-submit').trigger('click');
            }
        };

        var onkeyEventTextarea = function (e) {
            var code = (e.keyCode ? e.keyCode : e.which);
            if (code == 13 && e.altKey == true) {
                e.preventDefault();
                if ($(this).closest('.question-container').hasClass('multiple-short-txt')) {
                    if ($(this).closest('.question-item').next('.question-item').length > 0) {
                        $(this).closest('.question-item').next('.question-item').find('input, textarea').first().focus();
                        return;
                    }
                }
                $(this).closest('.question-container').next('.question-container').find('input, textarea').first().focus();
            } else if (code == 13 && e.ctrlKey == true) {
                $('.action--ls-button-submit').trigger('click');
            }
        };

        $(document).on('keydown', '.answer-container input', onkeyEventInput);
        $(document).on('keydown', '.answer-container textarea', onkeyEventTextarea);
    };

    var initUserForms = function () {
        fixBodyPadding();
        hideEmptyPart();
    };
    var initGlobal = function () {
        fixBodyPadding();
        if (jQuery.isFunction(window.templateCore.hideQuestionWithRelevanceSubQuestion)) {
            window.templateCore.hideQuestionWithRelevanceSubQuestion();
        }
        if (jQuery.isFunction(window.templateCore.hideMultipleColumn)) {
            window.templateCore.hideMultipleColumn();
        }
        hideEmptyPart();
    };

    var initWelcomePage = function () {
        /* Nothing to do : keep it for compatibility (pre 3.0.1) */
    };

    return {
        init: init,
        initUserForms: initUserForms,
        initGlobal: initGlobal,
        initWelcomePage: initWelcomePage,
        focusFirst: focusFirst,
        fixBodyPadding: fixBodyPadding,
        hideQuestionWithRelevanceSubQuestion: window.templateCore.hideQuestionWithRelevanceSubQuestion,
        hideEmptyPart: hideEmptyPart,
        initTopMenuLanguageChanger: initTopMenuLanguageChanger,
        log: logObject
    };

};

$(document).on('ready pjax:scriptcomplete', function () {
    if (/iPad/i.test(navigator.userAgent)) {
        let videoElements = document.getElementsByTagName('video');
        for (let video of videoElements) {
            video.classList.add('video-ipad'); // Replace "my-video-class" with your desired class name
        }
    }
});