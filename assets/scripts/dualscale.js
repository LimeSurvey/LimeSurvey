/*
 * @license This file is part of LimeSurvey
 * Copyright (C) 2007-2026 The LimeSurvey Project Team
 * All rights reserved.
 * License: GNU/GPL License v2 or later, see LICENSE.php
 * LimeSurvey is free software. This version may have been modified pursuant
 * to the GNU General Public License, and as distributed it includes or
 * is derivative of works licensed under the GNU General Public License or
 * other free or open source software licenses.
 * See COPYRIGHT.php for copyright notices and details.
 *
 *
 */

/**
 * Update answers part for a dual scale radio question and launch EM
 *
 * @author Denis Chenu (Shnoulle)
 * @param {number} qId The qid of the question where apply.
 * @version 205-01
 */
function doDualScaleRadio(qID) {
  $("#question"+qID+" .ls-answers .answers-list").each(function(){
    var $choices = $(this).find(".answer-item:not(.noanswer-item) :radio");
    var $noAnswers = $(this).find(".noanswer-item :radio");
    var $noAnswer = $noAnswers.last(); // The visible one
    // Values for EM, one hidden input for each scale
    var $javaValues = $(this).find("input[id^='java']");
    if ($noAnswers.length > 1) {
      // "No answer" is for both scales: with its own radio group it does not take the tab stop of the
      // second scale, and it can always be reached. A scale without checked radio is saved as empty.
      $noAnswers.first().closest(".ls-js-hidden").remove();
      $noAnswer.attr("name", $noAnswer.attr("name").replace(/#\d$/, ""));
    }
    $noAnswers.on("click",function(){
      $choices.prop("checked", false);
      $noAnswers.prop("checked", true);
      $javaValues.val("").each(function(){
        ExprMgr_process_relevance_and_tailoring('change',this.id.replace(/^java/, ""),'hidden');
      });
    });
    $choices.on("click",function(){
      $noAnswers.prop("checked", false);
      var name = $(this).attr("name").replace('#','_');
      $("#java"+name).val($(this).val());
      ExprMgr_process_relevance_and_tailoring('change',name,'radio');
    });
  });
}

/**
 * Update answers part for a dual scale dropdown question and launch EM
 * Default system use name, we need to replace # by _ for dualscale
 * Do it for whole input : we can remove this. Unsure of the best solution
 *
 * @author Denis Chenu (Shnoulle)
 * @param {number} qId The qid of the question where apply.
 */
function doDualScaleDropDown(qID) {
  $("#question"+qID+" .ls-answers select").on("change",function(){
    name=$(this).attr("name");
    name=name.replace('#','_');
    value=""+$(this).val();
    $("#java"+name).val(value);
    ExprMgr_process_relevance_and_tailoring('change',name,'select');
  });
}
