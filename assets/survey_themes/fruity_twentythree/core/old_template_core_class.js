import {
    triggerEmRelevance,
    triggerEmRelevanceQuestion,
    triggerEmRelevanceGroup,
    triggerEmRelevanceSubQuestion,
    updateLineClass,
    updateRepeatHeading,
    manageIndex,
    activateActionLink,
    confirmSurveyDialog,
    activateConfirmButton,
    triggerEmClassChange,
    updateMandatoryErrorClass,
    activateSoftMandatory,
    resetQuestionTimers
} from './old_template_core_pre.js';

/**
 * @file Default template functionality
 * @copyright LimeSurvey <http://www.limesurvey.org>
 * @license magnet:?xt=urn:btih:1f739d935676111cfff4b4693e3816e664797050&dn=gpl-3.0.txt GPL-v3-or-Later
 */

export var TemplateCoreClass = function () {
    return {
        /**
         * Dialog and confirm
         */
        /* showStartPopups : replace core function : allow HTML and use it. Unusable with ajax */
        showStartPopups: function () {
            if (LSvar.showpopup == 1  && $.isArray(LSvar.startPopups)) {
                let startPopups = LSvar.startPopups.map( function (text) {
                    return "<p>"+text+"</p>";
                });
                window.templateCore.alertSurveyDialog(startPopups.join(""));
            }
        },
        /* alertSurveyDialog @see application/core/package/limesurvey
         * @var string[] startPopups array of text to be shown
         * @var string title
         */
        alertSurveyDialog: function (startPopups, title) {
            var text = "";
            if (LSvar.showpopup == 1  && $.isArray(startPopups)) {
                startPopups = startPopups.map(function (text) {
                    return "<p>"+text+"</p>";
                });
                text = startPopups.join("");
            }
            if (text) {
                var $modal = $("#bootstrap-alert-box-modal");
                var $title = $modal.find(".modal-header .modal-title");
                var $body = $modal.find(".modal-body");
                $title.text(title || "");
                $body.html(text);
                /* Without a title, the message gives the dialog its name for screen readers */
                if ($body.attr('id')) {
                    if (title && $title.attr('id')) {
                        $modal.attr({'aria-labelledby': $title.attr('id'), 'aria-describedby': $body.attr('id')});
                    } else {
                        $modal.attr('aria-labelledby', $body.attr('id')).removeAttr('aria-describedby');
                    }
                }
                /* Move keyboard focus to the button that closes the dialog: The message names the dialog, screen readers would read it twice if it got the focus.
                 * Without such a button, focus the message (tabindex comes from aSurveyInfo.attr.modalbody, added here for themes not using it) */
                if (!$body.is('[tabindex]')) {
                    $body.attr('tabindex', '-1');
                }
                $modal.one('shown.bs.modal', function () {
                    var $closeButton = $modal.find('.modal-footer button[data-bs-dismiss="modal"]:visible').first();
                    /* preventScroll: The start of a long message stays visible */
                    ($closeButton.length ? $closeButton : $body).get(0).focus({preventScroll: true});
                });
                /* Bracket the dialog with two invisible, focusable nodes while it is open, as in the W3C modal dialog example
                 * (https://www.w3.org/WAI/ARIA/apg/patterns/dialog-modal/examples/dialog/): focus never leaves the document,
                 * the Bootstrap focus trap sends it back to the first or last element of the dialog */
                var $preNode = $('<div tabindex="0"></div>').insertBefore($modal);
                var $postNode = $('<div tabindex="0"></div>').insertAfter($modal);
                $modal.one('hidden.bs.modal', function () {
                    $preNode.remove();
                    $postNode.remove();
                });
                const modal = new bootstrap.Modal(document.getElementById('bootstrap-alert-box-modal'), {})
                modal.show();
            }
        },
        /* confirmSurveyDialog @see application/core/package/limesurvey */
        confirmSurveyDialog: function (text, title, submits) {
            $("#bootstrap-alert-box-modal .modal-header .modal-title").text(title);
            $("#bootstrap-alert-box-modal .modal-body").html("<p>" + text + "</p>" + "<div class='btn-group btn-group-justified' role='group'><button type='button' class='btn btn-warning btn-confirm' data-bs-dismiss='modal'>" + LSvar.lang.yes + "</button><button type='button' class='btn btn-cancel' data-bs-dismiss='modal'>" + LSvar.lang.no + "</button></div>");
            const modal = new bootstrap.Modal(document.getElementById('bootstrap-alert-box-modal'), {})
            modal.show();
            $("#bootstrap-alert-box-modal .btn-confirm").on('click', function () {
                $.each(submits, function (name, value) {
                    $("<input/>", {
                        'type': "hidden",
                        'name': name,
                        'value': value,
                    }).appendTo('form#limesurvey');
                });
                $('form#limesurvey').submit();
            });
        },

        /**
         * Add class hover to column in table-col-hover
         * We can't use CSS solution : need no background
         */
        addHoverColumn: function () {
            $(".table-col-hover").on({
                mouseenter: function () {
                    $(this).closest(".table-col-hover").find("col").eq($(this).parent(".answers-list").children().index($(this))).addClass("hover");
                },
                mouseleave: function () {
                    $(this).closest(".table-col-hover").find("col").removeClass("hover");
                }
            }, ".answer-item");
        },

        /**
         * Update some class when em-tips is success/error
         * @see assets/survey_themes/fruity_twentythree/core/old_template_core_pre.js:triggerEmClassChange
         */
        triggerEmClassChangeTemplate: function () {
            /* The first ExpressionScript run (checkconditions in survey_runtime.js, same ready event) happens before the participant answered anything */
            let initialRun = true;
            setTimeout(function () {
                initialRun = false;
            }, 0);
            $('.ls-em-tip').each(function () {
                $(this).on('classChangeError', function () {
                    /* If user choose hide-tip : leave it */
                    let parent = $(this).parent('div.hide-tip');
                    if (parent.hasClass('hide-tip')) {
                        parent.removeClass('hide-tip', 1);
                        parent.addClass('tip-was-hidden', 1);
                    }
                    /* Don't flag untouched questions on page load: After a failed submit the server already sets input-error */
                    if (!initialRun) {
                        let questionContainer = $(this).parents('div.question-container');
                        questionContainer.addClass('input-error');
                    }
                    $(this).find('span.fa-exclamation-circle').removeClass('d-none');
                });

                $(this).on('classChangeGood', function () {
                    /* If user choose hide-tip : hide it again once no other tip in the same block is still in error */
                    let parent = $(this).parent('div.ls-questionhelp');
                    parent.removeClass('text-danger');
                    parent.addClass('text-info');
                    if (parent.hasClass('tip-was-hidden') && parent.find('.ls-em-tip.ls-em-error').not(this).length === 0) {
                        parent.removeClass('tip-was-hidden').addClass('hide-tip');
                    }
                    /* Keep input-error set by the server after a failed submit until the participant changes something */
                    if (!initialRun) {
                        let questionContainer = $(this).parents('div.question-container');
                        /* Only once no other tip of the question is still in error: This tip's own ls-em-error is removed after this handler */
                        if (questionContainer.find('.ls-em-tip.ls-em-error').not(this).length === 0) {
                            questionContainer.removeClass('input-error'); /* Not working with mandatory question ... */
                        }
                    }
                    $(this).find('span.fa-exclamation-circle').addClass('d-none');
                });
            });


        },
        /**
         * Hide/show question if all subquestions is hidden
         * @see assets/survey_themes/fruity_twentythree/core/old_template_core_pre.js:triggerEmRelevanceSubQuestion
         * @see https://bugs.limesurvey.org/view.php?id=10055 (partial)
         * Must be before ready (event happen before ready)
         */
        hideQuestionWithRelevanceSubQuestion: function () {
            $(".question-container:not(.ls-irrelevant)").on('relevance:on', "[id^='javatbd']", function (event, data) {
                if (event.target != this) return; // not needed now, but after (2016-11-07)
                data = $.extend({
                    style: 'hidden'
                }, data);
                if (data.style == 'hidden') {
                    $(this).closest(".question-container").removeClass("ls-hidden");
                }
            });
            $(".question-container:not(.ls-hidden)").on('relevance:off', "[id^='javatbd']", function (event, data) {
                if (event.target != this) return; // not needed now, but after (2016-11-07)
                data = $.extend({
                    style: 'hidden'
                }, data);
                if (data.style == 'hidden') {
                    var questionContainer = $(this).closest(".question-container");
                    $(this).addClass("ls-hidden");
                    if ($(questionContainer).find("[id^='javatbd']").filter(':not(.ls-hidden)').length == 0) {
                        $(questionContainer).addClass("ls-hidden");
                    }
                }
            });
        },
        /**
         * Hide/show parent multiple list
         * @see assets/survey_themes/fruity_twentythree/core/old_template_core_pre.js:triggerEmRelevanceSubQuestion
         * @see https://bugs.limesurvey.org/view.php?id=11787
         * Must be before ready (event happen before ready)
         */
        hideMultipleColumn: function () {
            $("[id^='question'].question-container").on('relevance:on', ".multiple-list [id^='javatbd']", function (event, data) {
                if (event.target != this) return;
                data = $.extend({
                    style: 'hidden'
                }, data);
                if (data.style == 'hidden') {
                    $(this).closest(".list-unstyled").removeClass("ls-hidden")
                }
            });
            $("[id^='question'].question-container").on('relevance:off', ".multiple-list [id^='javatbd']", function (event, data) {
                if (event.target != this) return;
                data = $.extend({
                    style: 'hidden'
                }, data);
                if (data.style == 'hidden') {
                    if ($(this).closest(".list-unstyled").find("[id^='javatbd']:visible").length == 0) {
                        $(this).closest(".list-unstyled").addClass("ls-hidden");
                    }
                }
            });
        }
    }
};

// register to global scope
window.TemplateCoreClass = TemplateCoreClass;


if (!window.templateCore) {
    window.templateCore = new TemplateCoreClass();
}

/* document ready function */
$(document).on('ready pjax:scriptcomplete', function () {
    window.templateCore.addHoverColumn();
    window.templateCore.triggerEmClassChangeTemplate();
});
