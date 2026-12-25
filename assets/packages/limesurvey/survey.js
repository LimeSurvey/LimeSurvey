/**
 * @file Javascript core function for public survey
 * @description loaded before template javascript : allow template to use own function (if function is called after template.js)
 * @copyright LimeSurvey <http://www.limesurvey.org/>
 * @license magnet:?xt=urn:btih:1f739d935676111cfff4b4693e3816e664797050&dn=gpl-3.0.txt GPL-v3-or-Later
 */

/**
 * Always set an empty LSvar
 */
var LSvar = LSvar || { };

/**
 * Action to do when relevance is set to on or off
 */
function triggerEmRelevance(){
    triggerEmRelevanceQuestion();
    triggerEmRelevanceGroup();
    triggerEmRelevanceSubQuestion();
}
/* On question */
function triggerEmRelevanceQuestion(){
    /* Action on this question */
    $("[id^='question'].question-container").on('relevance:on',function(event,data) {
        /* @todo : attach only to this. Use http://stackoverflow.com/a/6411507/2239406 solution for now. 
        Don't want to stop propagation. */
        if(event.target != this) return; 
        $(this).removeClass("ls-irrelevant ls-hidden");
    });
    $("[id^='question'].question-container").on('relevance:off',function(event,data) {
        if(event.target != this) return;
        $(this).addClass("ls-irrelevant ls-hidden");
    });
    /* In all in one mode : need updating group too */
    $(".allinone [id^='group-']:not(.ls-irrelevant) [id^='question'].question-container").on('relevance:on',function(event,data) {
        if(event.target != this) return;
        $(this).closest("[id^='group-']").removeClass("ls-hidden");
    });
    $(".allinone [id^='group-']:not(.ls-irrelevant) [id^='question'].question-container").on('relevance:off',function(event,data) {
        if(event.target != this) return;
        if($(this).closest("[id^='group-']").find("[id^='question'].question-container").length==$(this).closest("[id^='group-']").find("[id^='question'].question-container.ls-hidden").length){
            $(this).closest("[id^='group-']").addClass("ls-hidden");
        }
    });
}
/* On Group */
function triggerEmRelevanceGroup(){
    $("[id^='group-']").on('relevance:on',function(event,data) {
        if(event.target != this) return;
        $(this).removeClass("ls-irrelevant ls-hidden");
    });
    $("[id^='group-']").on('relevance:off',function(event,data) {
        if(event.target != this) return;
        $(this).addClass("ls-irrelevant ls-hidden");
    });
}
/* On subquestion and answers-list */
function triggerEmRelevanceSubQuestion(){
    $("[id^='question'].question-container").on('relevance:on',"[id^='javatbd']",function(event,data) {
        if(event.target != this) return; // not needed now, but after (2016-11-07)
        data = $.extend({style:'hidden'}, data);
        $(this).removeClass("ls-irrelevant ls-"+data.style);
        /* In all in one mode : need updating group too */
        $(this).closest("[id^='group-']").removeClass("ls-hidden");
        if(data.style=='disabled'){
            if($(event.target).hasClass("answer-item")) {
                $(event.target).find('input').each(function(itrt, item ){
                    $(item).prop("disabled", false );
                });
            } else {
                $(event.target).find('.answer-item input').each(function(itrt, item ){
                    $(item).prop("disabled", false );
                });
            }
        }
        if(data.style=='hidden'){
            updateLineClass($(this));
            updateRepeatHeading($(this).closest(".ls-answers"));
        }
    });
    $("[id^='question'].question-container").on('relevance:off',"[id^='javatbd']",function(event,data) {
        if(event.target != this) return; // not needed now, but after (2016-11-07)
        data = $.extend({style:'hidden'}, data);
        $(this).addClass("ls-irrelevant ls-"+data.style);

        if(data.style=='disabled'){
            $(event.target).find('input')
            .each(function(itrt, item ){
                if($(item).attr('type') == 'checkbox' && $(item).prop('checked')) {
                    $(item).prop('checked', false).trigger('change');
                }
                $(item).prop("disabled", true );
            });
        }

        if(data.style=='hidden'){
            updateLineClass($(this));
            updateRepeatHeading($(this).closest(".ls-answers"));
        }
        /* In all in one mode : need updating group too */
        if ($(this).closest("[id^='group-']").find("[id^='question'].question-container").length == $(this).closest("[id^='group-']").find("[id^='question'].question-container.ls-hidden").length) {
            $(this).closest("[id^='group-']").addClass("ls-hidden");
        }
        console.ls.log($(this).find('input[disabled]'));
    });
}

/**
 * relevance:(on|off) event
 */
/* Update lines class when relevance:(on|off)  */
function updateLineClass(line){
    if($(line).hasClass("ls-odd") || $(line).hasClass("ls-even")){
        $(line).closest(".ls-answers").find(".ls-odd:visible,.ls-even:visible").each(function(index){ // not limited to table
            $(this).removeClass('ls-odd ls-even').addClass(((index+1)%2 == 0) ? "ls-odd" : "ls-even");
        });
    }
}
/* Update repeat heading */
function updateRepeatHeading(answers){
    /* Update only (at start) when all hidden line is done : @todo : do it only once */
    $(function() {
        if($(answers).data("repeatHeading") || $(answers).find("tbody").find(".ls-heading").length){
            /* set the data the first time */
            if(!$(answers).data("repeatHeading")){
                var repeatHeading=$(answers).find("tbody:first tr").length;/* first body don't have heading */
                $(answers).data("repeatHeading",repeatHeading)
                $(answers).data("repeatHeader",$(answers).find("tbody .ls-heading").filter(":first")[0].outerHTML);
            }else{
                var repeatHeading=$(answers).data("repeatHeading");
            }
            /* can remove the heading and clone this one of thead */
            var header = $(answers).data("repeatHeader");
            $(answers).find("tbody .ls-heading").remove();
            var lines=$(answers).find('tr:visible');
            var max=$(answers).find('tr:visible').length-1;
            $(lines).each(function(index){
                if(index != 0 && index % repeatHeading == 0 && index < max)
                {
                    $(header).insertAfter($(this));
                }
            });
        }
    });
}
/**
 * Manage the index
 */
function manageIndex(){
    /* only needed if it's not inside form (form#limesurvey) */
    $(".ls-index-buttons").on('click','[name="move"]',function(e){
        if(!$(this).closest('form').length && $('form#limesurvey').length==1){
            $(this).clone().addClass("d-none").appendTo('form#limesurvey').click();
        }
    });
}

/**
 * Reload page when participant selects a new language.
 * Sets input[name=lang] to new language and submits limesurvey form.
 */
function activateLanguageChanger(){
    var limesurveyForm = $('form#limesurvey');
    if(limesurveyForm.length == 0 && $('form[name="limesurvey"]').length == 1) { /* #form-token for example */
        limesurveyForm = $('form[name="limesurvey"]');
    }
    /**
     * @param {string} lang Language to change to.
     */
    var applyChangeAndSubmit = function(lang) {
        // Remove existing onsubmitbuttoninput, no need to remove lang : last one is the submitted
        $("#onsubmitbuttoninput").remove();
        // Append new input.
        $('<input type="hidden">')
            .attr('name', 'lang')
            .val(lang)
            .appendTo(limesurveyForm);
        // Append move type.
        /* onsubmitbuttoninput is related to template (and ajax) : MUST move to template with ajax … */
        $('<input type="hidden" id="onsubmitbuttoninput" name="move" value="changelang" />').appendTo(limesurveyForm);
        limesurveyForm.submit();
    };

    $('.form-change-lang a.ls-language-link').on('click', function() {
        var closestForm = $(this).closest('form');
        if (!closestForm.length) {
            /* we are not in a forum, can not submit directly */
            if (limesurveyForm.length == 1) {
                /* The limesurvey form exist in document, move select and button inside and click */
                var newLang = $(this).data('limesurvey-lang');
                applyChangeAndSubmit(newLang);
                // TODO: Check all code below. When does it happen?
            } else {
                // If there are no form : we can't use it */
                if($(this).data('targeturl')){
                    /* If we have a target url : just move location to this url with lang set */
                    /* possible usage : in clear all */
                    var target=$(this).data('targeturl');
                    /* adding lang in get param manually */
                    if(target.indexOf("?") >=0){
                        target+="&lang="+$(this).val();
                    }else{
                        target+="?lang="+$(this).val();
                    }
                    /* directly move to location */
                    location.href = target;
                    return false;
                }else{
                    var lang = $(this).data('limesurvey-lang');
                    /* No form, not targeturl : just see what happen */
                    $("<form>", {
                        "class":'ls-js-hidden',
                        "html": '<input type="hidden" name="lang" value="' + lang + '" />',
                        "action": target,
                        "method": 'get'
                    }).appendTo(document.body).submit();
                }

            }
        }else{
            /* we are inside a form : just submit : but remove other lang input if exist : be sure it's this one send */
            $(this).closest('form').find("[name='lang']").not($(this)).remove();
            $(this).closest('.ls-language-changer-item').find(":submit").click();
        }
    });
    /* Language changer dropdown */
    /* Don't activate change when using key up / key down */
    $('.form-change-lang [name="lang"]').on('keypress keydown keyup', function(event) {
        var code = event.keyCode || event.which;
        /* packaje name : limesurvey */
        $(this).data("limesurvey-lastkey",code);
    });
    $('.form-change-lang [name="lang"]').on('click', function(event) {
        /* didn't work with chrome , chrom bug : onclick are an intrinsic event see https://www.w3.org/TR/html401/interact/forms.html#h-17.6 */
        /* Happen rarely (keyboard + mouse + still have the button */
        $(this).data("limesurvey-lastkey",null);
    });
    $('.form-change-lang [name="lang"]').on('change', function(event) {
        if( $(this).data("limesurvey-lastkey") == 38 || $(this).data("lastkey") == 40) {
            /* Last key is up or down : disable auto submit mantis #16024 */
            return;
        }
        var closestForm = $(this).closest('form');
        var newLang = $(this).val();
        if (!closestForm.length) {
            /* we are not in a form, can not submit directly */
            // Remind user can put language changer everywhere, not only in home page, but for example in clear all page etc … in form or not etc ...
            if (limesurveyForm.length == 1) {
                /* The limesurvey form exist in document, move select and button inside and click */
                applyChangeAndSubmit(newLang);
            } else {
                // If there are no form : we can't use it */
                if($(this).parent().data('targeturl')){
                    /* If we have a target url : just move location to this url with lang set */
                    /* targeturl was used for preview gropup and question in 2.6lts : check if still used/usable */
                    var target=$(this).parent().data('targeturl');
                    /* adding lang in get param manually */
                    if(target.indexOf("?") >=0){
                        target+="&lang="+$(this).val();
                    }else{
                        target+="?lang="+$(this).val();
                    }
                    /* directly move to location */
                    location.href = target;
                    return false;
                }else{
                    /* No form, not targeturl : just see what happen */
                    /* This must not happen : issue in theme */
                    $("<form>", {
                        "class":'ls-js-hidden',
                        "html": '<input type="hidden" name="lang" value="' + newLang + '" />',
                        "action": target,
                        "method": 'get'
                    }).appendTo(document.body).submit();
                }

            }
        }else{
            /* we are inside a form : just submit : but remove other lang input if exist : be sure it's this one send */
            $(this).closest('form').find("[name='lang']").not(this).remove();
            $(this).closest('.form-change-lang').find(':submit').click();
        }
    });
}

/**
 * Action link with submit object (json) : add params to form and submit
 */
function activateActionLink(){
    /* If no limesurvey form : don't need it */
    if(!$('form#limesurvey').length){
        $('[data-limesurvey-submit]').remove();
    }
    /* Try to submit limesurvey form on click */
    else{
        $('[data-limesurvey-submit]').on('click',function(event) {
            event.preventDefault();
            var submit=$(this).data('limesurvey-submit');
            var confirmedby=$(this).data('confirmedby');
            /* Trigger click on a button, needed for policy for example */
            var submitbtn=false;
            if(!confirmedby){
                $.each(submit, function(name, value) {
                    if ($("form#limesurvey [name='"+name+"']").length == 0) {
                        $("<input/>",{
                            'type':"hidden",
                            'name':name,
                            'value':value,
                        }).appendTo('form#limesurvey');
                    } else {
                        $("form#limesurvey [name='"+name+"']").last().attr('value',value);
                        /* If it was a submit button : choose it for jquery action done on load */
                        if ($("form#limesurvey [name='"+name+"']").last().attr('type') == "submit") {
                            submitbtn = $("form#limesurvey [name='"+name+"']").last();
                        }
                    }
                });
                /* If no submit button : create one */
                if (!submitbtn) {
                    if ($("#js-limesurvey-submit").length == 0) {
                        $("<input/>",{
                            'type':"submit",
                            'id':"js-limesurvey-submit",
                            'name':"js-limesurvey-submit",
                            'class':"d-none ls-hidden",
                            'style':"display:none",
                            'value':"js-limesurvey-submit",
                        }).appendTo('form#limesurvey');
                    }
                    submitbtn=$("#js-limesurvey-submit");
                }
                $(submitbtn).trigger('click');
            }else{
                var submits=$.extend(submit,confirmedby);
                confirmSurveyDialog($(this).data('confirmlabel'),$(this).text(),submits)
            }
        });
    }
}
/**
 * function for replacing submit after confirm
 * @var string text : the text to be shown
 * @var string optional title
 * @var object[] submits : name.value to submit
 */
function confirmSurveyDialog(text,title,submits){
    if($.bsconfirm !== undefined) {
        $.bsconfirm(text, LSvar.lang.confirm, function(){
            $.each(submits, function(name, value) {
                $("<input/>",{
                    'type':"hidden",
                    'name':name,
                    'value':value,
                }).appendTo('form#limesurvey');
            });
            $('form#limesurvey').submit();
        });
    } else {
        if(confirm(text)){
            $.each(submits, function(name, value) {
                $("<input/>",{
                    'type':"hidden",
                    'name':name,
                    'value':value,
                }).appendTo('form#limesurvey');
            });
            $('form#limesurvey').submit();
        }
    }
}
/**
 *  Ask confirmation on click on .needconfirm
 */
function activateConfirmButton(){
    /* With ajax mode : using $(document).on attache X times the same event */
    $("button[data-confirmedby]").on('click',function(event){
        var btnConfirm=$(this);
        var cbConfirm=$(this).parent().find("[name='"+$(this).data('confirmedby')+"']");
        if(!$(cbConfirm).is(":checked")) {
            event.preventDefault();
            var submits = { };
            submits[$(btnConfirm).attr('name')]=$(btnConfirm).val();
            submits[$(cbConfirm).attr('name')]=$(cbConfirm).val();
            confirmSurveyDialog($(cbConfirm).parent("label").text(),$(btnConfirm).text(),submits)
        }
    });
}
/**
 * Trigger tip class when classChangeGood/classChangeError happen
 */
function triggerEmClassChange(){
    /* The tips */
    $(document).on('classChangeError','.ls-em-tip', function(event){
        $(this).removeClass("ls-em-success").addClass("ls-em-error text-danger");
    });
    $(document).on('classChangeGood','.ls-em-tip', function(event){
        $(this).removeClass("ls-em-error text-danger").addClass("ls-em-success");
    });
    /* The dynamic sum */
    $(document).on('classChangeError','.dynamic-total', function(event){
        $(this).removeClass("ls-em-success text-success").addClass("ls-em-error text-danger");
    });
    $(document).on('classChangeGood','.dynamic-total', function(event){
        $(this).removeClass("ls-em-error text-danger").addClass("ls-em-success text-success");
    });
    /* The input */
    $(document).on('classChangeError','input,select,textarea', function(event){
        $(this).closest(".form-control").addClass("has-warning"); // Use warning, not error : in multiple : if one input have error : it's apply to all input
    });
    $(document).on('classChangeGood','input,select,textarea', function(event){
        $(this).closest(".form-control").removeClass("has-warning");
    });
    triggerEmParticipantAction();
    triggerEmAlertErrors();
    triggerEmFieldErrors();
}

/**
 * The first action of the participant on the page happened (key, mouse, touch : capture, before any other handler).
 * ExpressionScript triggers classChangeError and classChangeGood at each run, the first run at load included : states not announced before (triggerEmAlertErrors, triggerEmFieldErrors).
 */
var emParticipantActed = false;
function triggerEmParticipantAction(){
    var actionEvents = ['keydown', 'mousedown', 'touchstart'];
    var endInitialRun = function() {
        emParticipantActed = true;
        actionEvents.forEach(function(eventName) {
            document.removeEventListener(eventName, endInitialRun, true);
        });
    };
    actionEvents.forEach(function(eventName) {
        document.addEventListener(eventName, endInitialRun, true);
    });
}

/**
 * Errors of the questions announced when they happen (WCAG 4.1.3) : all the tips in error of the question, as a list, in its alert (valid_message_and_help.twig)
 * Not the tips announced by a status region of the question (ls-em-tip-in-status : the sum of a multiple numerical with Remaining or Total, see multiplenumeric-total.js).
 * Only the items added are announced (aria-atomic false) : an error still there is not announced again at each key, a new one is announced even if another one is already there.
 * Alert added at load for the themes without it : before any update.
 * The tips get classChangeError or classChangeGood at each ExpressionScript run, the first run at load included : ignored until the first action of the participant on the page (emParticipantActed).
 */
function triggerEmAlertErrors(){
    $('.question-container').each(function(){
        if (!$(this).find('.ls-question-alert').length) {
            $(this).append($('<div>', {'class': 'ls-question-alert visually-hidden', 'role': 'alert', 'aria-atomic': 'false'}));
        }
    });
    $(document).on('classChangeError classChangeGood', '.ls-em-tip', function(){
        if (!emParticipantActed) {
            return;
        }
        var $question = $(this).closest('.question-container');
        var $alert = $question.find('.ls-question-alert');
        /* Question view changed by the theme (the alert of another question inside) : not handled */
        if ($alert.length !== 1) {
            return;
        }
        /* After the classes of the tips are updated, once for all the tips changed during the same ExpressionScript run */
        clearTimeout($alert.data('lsAlertTimeout'));
        $alert.data('lsAlertTimeout', setTimeout(function() {
            var texts = [];
            $question.find('.ls-em-tip.ls-em-error').not('.ls-em-tip-in-status').each(function() {
                var text = $(this).text().replace(/\s+/g, ' ').trim();
                if (text !== '' && texts.indexOf(text) === -1) {
                    texts.push(text);
                }
            });
            /* The items not in the texts are removed, the new texts are added at the end, the others are not changed (not announced again) */
            var $list = $alert.children('ul');
            var current = [];
            $list.children('li').each(function() {
                var text = $(this).text();
                if (texts.indexOf(text) === -1 || current.indexOf(text) !== -1) {
                    $(this).remove();
                } else {
                    current.push(text);
                }
            });
            /* No empty list : added with the first error, removed with the last one */
            if (!texts.length) {
                $list.remove();
                return;
            }
            if (!$list.length) {
                $list = $('<ul>').appendTo($alert);
            }
            texts.forEach(function(text) {
                if (current.indexOf(text) === -1) {
                    $list.append($('<li>').text(text));
                }
            });
        }, 0));
    });
}

/**
 * Fields in error identified with the error (WCAG 3.3.1) : aria-invalid on the field, the tips of its error in its aria-describedby (the tips shown, no other text).
 * State of the field set by ExpressionScript (classChangeError or classChangeGood on the field) : the rules on each entry, every rule for a question with only one field.
 * ExpressionScript does not tell which rule : the tips in error of the question, then by the value, as the format is checked before the value :
 * - not a number : the format tips (numbers only, integer) if one is in error,
 * - a number : the other tips, and integer if it is not an integer.
 * The rules on the whole question (sum, number of answers, question validation) for a question with more than one field, the tips announced by a status region : not with the field.
 * Not a tip already in an element of aria-describedby (validation container of the theme). Only aria-invalid and the ids set here are removed : the ones of the theme stay. Not before the first action of the participant (emParticipantActed).
 */
function triggerEmFieldErrors(){
    /* The default tip (em_default) : format in numerical and multiple numerical (Only numbers may be entered), rule on the whole question in ranking (all different), never in error in the other types */
    var formatTips = '.em_numbers_only, .em_input_boxes, .em_value_integer, .question-container.numeric .em_default, .question-container.numeric-multi .em_default';
    var integerTips = '.em_value_integer';
    var questionTips = '.em_sum_equals, .em_sum_range, .em_num_answers, .em_q_fn_validation, .em_commented_checkbox, .question-container.ranking .em_default';
    var fieldsSelector = 'input:not([type="hidden"]):not([type="button"]):not([type="submit"]), select, textarea';
    var updateField = function($field, $tips) {
        var ids = ($field.attr('aria-describedby') || '').split(/\s+/).filter(Boolean);
        var previousIds = $field.data('lsTipsIds') || [];
        ids = ids.filter(function(id) {
            return previousIds.indexOf(id) === -1;
        });
        var tipsIds = [];
        if ($tips) {
            /* Not a tip already in the description (inside an element of aria-describedby : the validation container of the theme), not read twice */
            var describedBy = ids.map(function(id) {
                return document.getElementById(id);
            }).filter(Boolean);
            tipsIds = $tips.filter(function() {
                var tip = this;
                return tip.id && !describedBy.some(function(element) {
                    return element.contains(tip);
                });
            }).map(function() {
                return this.id;
            }).get();
            $field.attr('aria-invalid', 'true').data('lsAriaInvalid', true);
        } else if ($field.data('lsAriaInvalid')) {
            $field.removeAttr('aria-invalid').data('lsAriaInvalid', false);
        }
        ids = ids.concat(tipsIds);
        $field.data('lsTipsIds', tipsIds);
        if (ids.length) {
            $field.attr('aria-describedby', ids.join(' '));
        } else {
            $field.removeAttr('aria-describedby');
        }
    };
    var fieldTips = function($field, $tips) {
        var value = String($field.val() || '').trim();
        if (value === '') {
            return $tips.not(formatTips).length ? $tips.not(formatTips) : $tips;
        }
        var isNumber = /^-?(\d+([.,]\d*)?|[.,]\d+)$/.test(value);
        if (!isNumber) {
            return $tips.filter(formatTips).length ? $tips.filter(formatTips) : $tips;
        }
        var $valueTips = $tips.not(formatTips);
        if (!/^-?\d+$/.test(value)) {
            $valueTips = $valueTips.add($tips.filter(integerTips));
        }
        return $valueTips.length ? $valueTips : $tips;
    };
    $(document).on('classChangeError classChangeGood', fieldsSelector, function(event) {
        $(this).data('lsFieldError', event.type === 'classChangeError');
        if (!emParticipantActed) {
            return;
        }
        var $question = $(this).closest('.question-container');
        /* After the classes of the tips are updated, once for all the fields changed during the same ExpressionScript run */
        clearTimeout($question.data('lsFieldTimeout'));
        $question.data('lsFieldTimeout', setTimeout(function() {
            var $fields = $question.find(fieldsSelector);
            var $tips = $question.find('.ls-em-tip.ls-em-error').not('.ls-question-mandatory, .ls-em-tip-in-status');
            if ($fields.length > 1) {
                $tips = $tips.not(questionTips);
            }
            $fields.each(function() {
                var fieldError = $(this).data('lsFieldError');
                if (fieldError === undefined) {
                    return;
                }
                updateField($(this), fieldError && $tips.length ? fieldTips($(this), $tips) : null);
            });
        }, 0));
    });
}

/**
 * has-error management for ls-error-mandatory
 * Only add ls-error-mandatory in PHP currently, not in js : different behaviour after try next and don't try next
 * /!\ We can more easily doing without js ( usage of :empty in css with :text & select) but then no bootstrap, for before submit : use only css in template
 */
function updateMandatoryErrorClass(){
    $(".ls-error-mandatory .has-error,.ls-error-mandatory.has-error").on("blur",":text,textarea",function(event){
        if($(this).val()!==""){
            $(this).closest(".has-error").removeClass("has-error");
            if(!$(this).closest(".ls-error-mandatory").find(".has-error").length){
                $(this).closest(".ls-error-mandatory").find(".text-danger").removeClass("text-danger");
            }
        }
    });
    $(".ls-error-mandatory .has-error,.ls-error-mandatory.has-error").on("change","select",function(event){
        if($(this).val()!==""){
            $(this).closest(".has-error").removeClass("has-error");
            if(!$(this).closest(".ls-error-mandatory").find(".has-error").length){
                $(this).closest(".ls-error-mandatory").find(".text-danger").removeClass("text-danger");
            }
        }
    });
    $(".ls-error-mandatory.has-error").on("change",":radio",function(event){
        if($(this).closest(".array-flexible-dual-scale").length){
            if($(this).closest(".has-error").find("input:radio:checked").length>1){
                $(this).closest(".has-error").removeClass("has-error");
            }
        }else{
            $(this).closest(".has-error").removeClass("has-error");
        }
    });
    $(".ls-error-mandatory.has-error").on("change",":checkbox",function(event){
        $(this).closest(".has-error").removeClass("has-error");
    });
}

/**
 * Soft mandatory
 */
function activateSoftMandatory(){
    $('#mandatory-soft-alert-box-modal').on('click', function (ev) {
        ev.preventDefault();
        var $form = $('#limesurvey');
        $form.find(".ls-mandSoft-checkbox").prop('checked', true);
        $form.find('#ls-button-submit').trigger('click');
        $("#bootstrap-alert-box-modal").modal('hide');
    });
}

function resetQuestionTimers(sid) {
    if(!window.localStorage) {
        return;
    }
    var surveyTimersItemName = 'limesurvey_timers_by_sid_' + sid;
    var timers = JSON.parse(window.localStorage.getItem(surveyTimersItemName) || "[]");
    timers.forEach(function(timersessionname, idx){
        window.localStorage.removeItem('limesurvey_timers_' + timersessionname);
    });
    window.localStorage.removeItem(surveyTimersItemName);
}

/**
 * Disable submit button to prevent multiple submits
 * This is done on 'document' instead of the '#limesurvey' form in order to allow
 * other scripts (custom themes?) to cancel the submit before we disable the button.
 */
$(document).on('submit', function (e) {
    // If the target is not the '#limesurvey' form, don't do anything.
    if (e.target.id != 'limesurvey') {
        return;
    }
    // Another script (e.g. ajax mode) canceled the submit or handles it itself.
    if (e.isDefaultPrevented()) {
        return;
    }
    // Any navigation can finish the survey (e.g. "Next" when only hidden questions follow),
    // and a second request after that ends with a "session expired" message.
    var submitter = e.originalEvent ? $(e.originalEvent.submitter) : null;
    if (!submitter || ['movenext', 'moveprev', 'movesubmit'].indexOf(submitter.attr('value')) === -1) {
        return;
    }
    // We disable all submit buttons to make sure no other button is pressed while submitting.
    $('#limesurvey button[type="submit"]:not(:disabled)').prop('disabled', true).addClass('ls-disabled-on-submit');

    // We also add a hidden input with the button's value, because it's not included
    // in the request when the button is disabled.
    $('#onsubmitbuttoninput').remove();
    $('#limesurvey').append('<input id="onsubmitbuttoninput" name=\'' + submitter.attr('name') + '\' value=\'' + submitter.attr('value') + '\' type=\'hidden\' />');
});

/**
 * Re-enable the submit buttons when the page is restored from the browser's back/forward cache
 */
$(window).on('pageshow', function (e) {
    if (!e.originalEvent.persisted) {
        return;
    }
    $('#limesurvey .ls-disabled-on-submit').prop('disabled', false).removeClass('ls-disabled-on-submit');
    $('#onsubmitbuttoninput').remove();
});
