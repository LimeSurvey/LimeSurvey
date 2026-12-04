<?php

/*
* LimeSurvey
* Copyright (C) 2007-2026 The LimeSurvey Project Team
* All rights reserved.
* License: GNU/GPL License v2 or later, see LICENSE.php
* LimeSurvey is free software. This version may have been modified pursuant
* to the GNU General Public License, and as distributed it includes or
* is derivative of works licensed under the GNU General Public License or
* other free or open source software licenses.
* See COPYRIGHT.php for copyright notices and details.
*/

use LimeSurvey\Models\Services\SurveySessionState;

class SurveyIndex extends CAction
{
    public $oTemplate;

    public function run()
    {
        $this->action();
    }

    /**
     *
     * todo: this function is toooo long, to many things happening here. Should be refactored asap!
     * @return void
     * @throws CException
     * @throws CHttpException
     */
    public function action()
    {
        global $surveyid;
        global $thissurvey, $thisstep;
        global $clienttoken, $tokensexist, $token;

        $this->loadRequiredHelpersAndLibraries();
        $param = $this->getParameters(func_get_args(), $_POST);
        $surveyid = (int)$param['sid'];
        $sessionState = SurveySessionState::forSurvey($surveyid);
        $thisstep = (int)$param['thisstep'];
        $move = getMove();

        /* Newtest must be done before all other action */
        if (isset($param['newtest']) && $param['newtest'] == "Y") {
            killSurveySession($surveyid);
            resetQuestionTimers($surveyid);
        }
        $oSurvey = Survey::model()->findByPk($surveyid);
        /* A session started while the survey was inactive (preview) must not be continued after activation: no response would be saved (see issue #19378) */
        if (
            !empty($oSurvey)
            && $sessionState->has('surveyactive')
            && $sessionState->get('surveyactive') !== $oSurvey->isActive
        ) {
            killSurveySession($surveyid);
            resetQuestionTimers($surveyid);
        }
        /* Get client token by POST or GET value */
        $clienttoken = trim((string)$param['token']);
        /* A token longer than the column limit can never match a real token: ignore it to avoid a DB truncation error on save (see issue #20479) */
        if (mb_strlen($clienttoken) > Token::MAX_LENGTH) {
            $clienttoken = '';
        }
        /* If not set : get by SESSION to avoid multiple submit of same token in different navigator */
        if (empty($clienttoken) && !empty($sessionState->getToken())) {
            $clienttoken = $sessionState->getToken();
        }

        if (empty($oSurvey)) {
            $event = new PluginEvent('onSurveyDenied');
            $event->set('surveyId', $surveyid);
            $event->set('reason', 'surveyDoesNotExist');
            App()->getPluginManager()->dispatchEvent($event);
            throw new CHttpException(404, gT("The survey in which you are trying to participate does not seem to exist.", 'unescaped'));
            /* Alt solution */
            //~ header("HTTP/1.0 404 Not Found",true,404);
            //~ Yii::app()->twigRenderer->renderTemplateFromFile("layout_errors.twig",
            //~ array('aSurveyInfo' =>array(
            //~ 'aError'=>array(
            //~ 'error'=>gT('404: Not Found'),
            //~ 'title'=>gT('This survey does not seem to exist'),
            //~ 'message'=>gT("The survey in which you are trying to participate does not seem to exist. It may have been deleted or the link you were given is outdated or incorrect.")
            //~ ),
            //~ )), false);
        }

        Yii::app()->setConfig('surveyID', $surveyid);
        Yii::app()->setConfig('move', $move);
        App()->getClientScript()->registerScriptFile(Yii::app()->getConfig('generalscripts') . "survey_runtime.js");

        if (is_null($thissurvey) && !is_null($surveyid)) {
            $thissurvey = getSurveyInfo($surveyid);
        }

        // unused vars in this method (used in methods using compacted method vars)
        $loadname = $param['loadname'];
        $loadpass = $param['loadpass'];
        $sitename = Yii::app()->getConfig('sitename');

        $surveyExists = ($oSurvey != null);
        $isSurveyActive = ($surveyExists && $oSurvey->isActive);

        // collect all data in this method to pass on later
        $redata = compact(array_keys(get_defined_vars()));

        // setting previewmode, later used in LEM SetPreviewMode sPreviewMode
        $canPreviewSurvey = $this->canUserPreviewSurvey($surveyid);
        $previewmode = false;
        $popuppreview = (bool)Yii::app()->request->getParam('popuppreview', false);
        if (
            $popuppreview
            || (
                isset($param['action'])
                && (in_array($param['action'], ['previewgroup', 'previewquestion']))
            )
        ) {
            if (!$canPreviewSurvey) {
                $aErrors = [gT('Error')];
                $message = gT("We are sorry but you don't have permissions to do this.", 'unescaped');
                if (Permission::model()->getUserId()) {
                    throw new CHttpException(403, $message);
                }
                throw new CHttpException(401, $message);
            } else {
                killSurveySession($surveyid);
                if ($popuppreview) {
                    $previewmode = true;
                }
                if (
                    $param['action'] === 'previewquestion'
                    || $param['action'] === 'previewgroup'
                ) {
                    // Check if group exists in this survey
                    $arGroup = QuestionGroup::model()->find("sid = :sid and gid = :gid", [":sid" => $surveyid, ":gid" => (int)$param['gid']]);
                    if (empty($arGroup)) {
                        throw new CHttpException(400, gT("Invalid group ID"));
                    }
                    if ($param['action'] === 'previewquestion') {
                        $previewmode = 'question';
                        // Check if question exists in this survey and group
                        $arQuestion = Question::model()->find(
                            "sid = :sid and qid = :qid and gid = :gid",
                            [":sid" => $surveyid, ":qid" => (int)$param['qid'], ":gid" => (int)$param['gid']]
                        );
                        if (empty($arQuestion)) {
                            throw new CHttpException(400, gT("Invalid question ID"));
                        }
                    }
                    if (((int)$param['gid'] && $param['action'] === 'previewgroup')) {
                        $previewmode = 'group';
                    }
                }
            }
        }
        Yii::app()->setConfig('previewmode', $previewmode);

        // Token Object
        // Get token
        if (!isset($token) && isset($clienttoken)) {
            $token = $clienttoken;
        }

        //SEE IF SURVEY USES TOKENS
        if ($oSurvey->hasTokensTable) {
            $tokensexist = 1;
        }

        // Set the application language to the survey's base language before any
        // early exit (e.g. maintenance mode) so those pages are translated too.
        $this->loadLimesurveyLang($surveyid);

        // maintenance mode
        if (SettingGlobal::areParticipantsLocked()) {
            if ($previewmode === false) {
                $this->renderMaintenancePage($oSurvey, $param['lang']);
            }
        } elseif (SettingGlobal::getMaintenanceMode() === SettingGlobal::MAINTENANCE_MODE_SOFT) {
            if ($move === null) {
                if ($previewmode === false) {
                    $this->renderMaintenancePage($oSurvey, $param['lang']);
                }
            }
        }

        if ($tokensexist == 1 && isset($token) && $token != "" && tableExists("{{tokens_" . $surveyid . "}}") && !$previewmode) {
            // check also if it is allowed to change survey after completion
            if ($thissurvey['alloweditaftercompletion'] == 'Y') {
                $oToken = $tokenInstance = Token::model($surveyid)->editable()->findByAttributes(['token' => $token]);
            } else {
                $oToken = $tokenInstance = Token::model($surveyid)->usable()->incomplete()->findByAttributes(['token' => $token]);
            }
            if (empty($tokenInstance)) {
                $oToken = Token::model($surveyid)->findByAttributes(['token' => $token]);
            }
            if (empty($oToken)) {
                // #16142 quick fix : unset invalid token
                $token = null;
            }
        }

        // If the session was already initiated before accessing the survey with a token,
        // add it to the session to be taken into account.
        if (empty($sessionState->getToken()) && $token) {
            $sessionState->setToken($token);
        }

        // Set the language of the survey, either from POST, GET parameter of session var
        // Keep the old value, because SetSurveyLanguage update $_SESSION
        $sOldLang = $sessionState->getLanguage() ?? ""; // Keep the old value, because SetSurveyLanguage update $_SESSION

        $sDisplayLanguage = Yii::app()->getConfig('defaultlang');
        if (!empty($param['lang'])) {
            $sDisplayLanguage = $param['lang']; // $param take lang from returnGlobal and returnGlobal sanitize langagecode
        } elseif ($sessionState->getLanguage() !== null) {
            $sDisplayLanguage = $sessionState->getLanguage();
        } elseif (!empty($oToken)) {
            $sDisplayLanguage = $oToken->language;
        } elseif ($oSurvey) {
            $sDisplayLanguage = $oSurvey->language;
        }

        if ($surveyid && $surveyExists) {
            SetSurveyLanguage($surveyid, $sDisplayLanguage);
            // Posted answers (e.g. dates) were entered on a page in the previous language
            if ($sOldLang !== "" && $sOldLang != $sessionState->getLanguage() && in_array($sOldLang, $oSurvey->getAllLanguages())) {
                LimeExpressionManager::setPostedLanguage($sOldLang);
            }
        }

        /* Launch beforeSurveyPage before all renderExitMessage */
        $beforeSurveyPageEvent = new PluginEvent('beforeSurveyPage');
        $beforeSurveyPageEvent->set('surveyId', $surveyid);
        App()->getPluginManager()->dispatchEvent($beforeSurveyPageEvent);

        if ($this->isClientTokenDifferentFromSessionToken($clienttoken, $surveyid)) {
            $sReloadUrl = $this->getController()->createUrl("/survey/index/sid/{$surveyid}", ['token' => $clienttoken, 'lang' => App()->language, 'newtest' => 'Y']);
            $aErrors = [gT('Access code mismatch')];
            $asMessage = [
                gT('The access code you provided doesn\'t match the one used in the session already open in this browser.'),
                gT('This can happen when you open survey links with different access codes in several browser tabs. Your current progress has been preserved.'),
                gT('To start a new session with the new access code, use the link below. Please note that this will discard the existing session currently open in this browser.'),
            ];
            $aUrl       = [
                            'url' => $sReloadUrl,
                            'type' => 'restart-survey',
                            'description' => gT("Click here to start the survey with the new access code.")
                          ];

            // Do NOT kill the existing session here: opening the survey with a different
            // access code (e.g. in another browser tab) must not silently overwrite or
            // discard the session that is already in progress (see issue #20598).
            // The session is only reset when the participant explicitly clicks the link
            // above, which carries "newtest=Y" and triggers killSurveySession() on entry.
            App()->getController()->renderExitMessage(
                $surveyid,
                'restart-survey',
                $asMessage,
                $aUrl,
                $aErrors
            );
        } elseif (!$clienttoken) {
            $clienttoken = $sessionState->getToken() ?? ""; // Fix for #12003
        }

        if ($tokensexist != 1) {
            $tokensexist = 0;
            unset($_POST['token']);
            unset($param['token']);
            unset($token);
            unset($clienttoken);
        }

        // No test for response update
        if ($this->isSurveyFinished($surveyid)) {
            killSurveySession($surveyid);
            $aReloadUrlParam = ['lang' => App()->language, 'newtest' => 'Y'];
            if (!empty($clienttoken)) {
                $aReloadUrlParam['token'] = $clienttoken;
            }
            //todo: this url is never shown to the participant in case of renderExitMessage (see below)
            $restartUrl = $this->getController()->createUrl("/survey/index/sid/{$surveyid}", $aReloadUrlParam);
            $aUrl = [
                'url'         => $restartUrl,
                'type'        => 'restart-survey',
                'description' => gT("Click here to start the survey.")
            ];

            //Use case: if participant has possibility to run survey again
            //instead of showing an error message, redirect participant to restart survey
            //check if inherit value is set to 'Y'
            $alloweditaftercompletion = ($thissurvey['alloweditaftercompletion'] == 'Y') ||
                $oSurvey->getIsAllowEditAfterCompletion() || $thissurvey['tokenanswerspersistence'] == 'Y';
            if ($alloweditaftercompletion) {
                $this->getController()->redirect($restartUrl);
            }

            $aErrors = [gT('Previous session is set to be finished.')];
            $aMessage = [gT('Your browser reports that it was used previously to answer this survey. We are resetting the session so that you can start from the beginning.'),];
            App()->getController()->renderExitMessage(
                $surveyid,
                'restart-survey',
                $aMessage,
                $aUrl,
                $aErrors
            );
        }

        if ($this->surveyCantBeViewedWithCurrentPreviewAccess($surveyid, $isSurveyActive, $surveyExists)) {
            $bPreviewRight = $this->userHasPreviewAccessSession($surveyid);

            if ($bPreviewRight === false) {
                $event = new PluginEvent('onSurveyDenied');
                $event->set('surveyId', $surveyid);
                $event->set('reason', 'noPreviewPermission');

                App()->getPluginManager()->dispatchEvent($event);
                if (Permission::model()->getUserId()) {
                    throw new CHttpException(403, gT("We are sorry but you don't have permissions to do this.", 'unescaped'));
                }
                throw new CHttpException(401, gT("We are sorry but you don't have permissions to do this.", 'unescaped'));
            }
        }

        // TODO can this be moved to the top?
        // (Used to be global, used in ExpressionManager, merged into amVars. If not filled in === '')
        // can this be added in the first computation of $redata?
        if ($sessionState->has('srid')) {
            $saved_id = $sessionState->get('srid');
        }

        // recompute $redata since $saved_id used to be a global
        $redata = compact(array_keys(get_defined_vars()));

        if ($this->didSessionTimeout($surveyid)) {
            $aErrors = [gT('We are sorry but your session has expired.')];
            $aMessage = [
                gT("Either you have been inactive for too long, you have cookies disabled for your browser, or there were problems with your connection."),
            ];

            $aReloadUrlParam = ['lang' => App()->language, 'newtest' => 'Y'];
            if (!empty($clienttoken)) {
                $aReloadUrlParam['token'] = $clienttoken;
            }
            $aUrl = [
                'url'         => $this->getController()->createUrl("/survey/index/sid/{$surveyid}", $aReloadUrlParam),
                'type'        => 'restart-survey',
                'description' => gT("Click here to start the survey.")
            ];

            $event = new PluginEvent('onSurveyDenied');
            $event->set('surveyId', $surveyid);
            $event->set('reason', 'sessionExpired');
            App()->getPluginManager()->dispatchEvent($event);

            App()->getController()->renderExitMessage(
                $surveyid,
                'session-timeout',
                $aMessage,
                $aUrl,
                $aErrors
            );
        };

        //CHECK FOR REQUIRED INFORMATION (sid)
        if ($surveyid && $surveyExists) {
            LimeExpressionManager::SetSurveyId($surveyid); // must be called early - it clears internal cache if a new survey is being used

            if ($previewmode) {
                LimeExpressionManager::SetPreviewMode($previewmode);
            }

            // Update the Session var only if needed
            if (App()->language != $sOldLang) {
                UpdateGroupList($surveyid, App()->language); // to refresh the language strings in the group list session variable
                updateFieldArray(); // to refresh question titles and question text
            }
        }

        //GET BASIC INFORMATION ABOUT THIS SURVEY
        $thissurvey = getSurveyInfo($surveyid, $sessionState->getLanguage());
        EmCacheHelper::init($thissurvey);

        //SET THE TEMPLATE DIRECTORY
        $sPluginTemplateName = $beforeSurveyPageEvent->get('template');
        if (!empty($sPluginTemplateName)) {
            /* Theme set by a plugin in beforeSurveyPage */
            $oTemplate = Template::model()->getInstance($sPluginTemplateName, $surveyid);
        } elseif ($thissurvey['template'] == 'inherit') {
            /* Load default theme (Global settings -> Default theme) */
            $oTemplate = Template::model()->getInstance();
        } else {
            $oTemplate = Template::model()->getInstance('', $surveyid);
        }

        //MAKE SURE SURVEY HASN'T EXPIRED
        if ($thissurvey['expiry'] != '' and gmdate("Y-m-d H:i:s") > $thissurvey['expiry'] && $thissurvey['active'] != 'N' && !$previewmode) {
            $aErrors = [gT('Error')];
            $aMessage = [
                gT("We are sorry but the survey is expired and no longer available.")
            ];

            $event = new PluginEvent('onSurveyDenied');
            $event->set('surveyId', $surveyid);
            $event->set('reason', 'surveyNoLongerAvailable');

            App()->getPluginManager()->dispatchEvent($event);
            App()->getController()->renderExitMessage(
                $surveyid,
                'survey-expiry',
                $aMessage,
                null,
                $aErrors
            );
        }

        //MAKE SURE SURVEY IS ALREADY VALID
        if ($thissurvey['startdate'] != '' and gmdate("Y-m-d H:i:s") < $thissurvey['startdate'] && $thissurvey['active'] != 'N' && !$previewmode) {
            $aErrors = [gT('Error')];
            $aMessage = [
                gT("This survey is not yet started.")
            ];

            $event = new PluginEvent('onSurveyDenied');
            $event->set('surveyId', $surveyid);
            $event->set('reason', 'surveyNotYetStarted');
            App()->getPluginManager()->dispatchEvent($event);
            App()->getController()->renderExitMessage(
                $surveyid,
                'survey-notstart',
                $aMessage,
                null,
                $aErrors
            );
        }

        //CHECK FOR PREVIOUSLY COMPLETED COOKIE
        //If cookies are being used, and this survey has been completed, a cookie called "PHPSID[sid]STATUS" will exist (ie: SID6STATUS) and will have a value of "COMPLETE"
        $sCookieName = "LS_" . $surveyid . "_STATUS";
        if (!$previewmode && isset($_COOKIE[$sCookieName]) && $_COOKIE[$sCookieName] == "COMPLETE" && $thissurvey['usecookie'] == "Y" && !($tokenInstance ?? false)) {
            $aErrors = [gT('Error')];
            $aMessage = [
                gT("You have already completed this survey.")
            ];

            $event = new PluginEvent('onSurveyDenied');
            $event->set('surveyId', $surveyid);
            $event->set('reason', 'alreadyCompleted');
            App()->getPluginManager()->dispatchEvent($event);

            App()->getController()->renderExitMessage(
                $surveyid,
                'survey-notstart',
                $aMessage,
                null,
                $aErrors
            );
        }

        //LOAD SAVED SURVEY
        if (Yii::app()->request->getParam('loadall') == "reload") {
            $aLoadErrorMsg = [];
            $sLoadName = Yii::app()->request->getParam('loadname');
            $sLoadPass = Yii::app()->request->getParam('loadpass');

            if (isset($sLoadName) && !$sLoadName) {
                $aLoadErrorMsg['name'] = gT("You did not provide a name.");
            }

            if (isset($sLoadPass) && !$sLoadPass) {
                $aLoadErrorMsg['password'] = gT("You did not provide a password.");
            }

            if (!$isSurveyActive) {
                $aLoadErrorMsg['password'] = gT("You cannot reload responses because the survey is not activated, yet.");
            }

            // if security question answer is incorrect
            // Not called if scid is set in GET params (when using email save/reload reminder URL)
            // && Yii::app()->request->isPostRequest ?
            if ($oSurvey->isCaptchaEnabled('saveandloadscreen') && is_null(Yii::app()->request->getQuery('scid'))) {
                $sLoadSecurity = Yii::app()->request->getPost('loadsecurity');

                if (empty($sLoadSecurity)) {
                    $aLoadErrorMsg['captchaempty'] = gT("You did not answer to the security question.");
                } elseif (
                    !Yii::app()->request->getPost('loadsecurity')
                    || $sessionState->getSecurityAnswer() === null
                    || Yii::app()->request->getPost('loadsecurity') != $sessionState->getSecurityAnswer()
                ) {
                    $aLoadErrorMsg['captcha'] = gT("The answer to the security question is incorrect.");
                }
            }

            if (FailedLoginAttempt::model()->isLockedOut(FailedLoginAttempt::TYPE_TOKEN)) {
                $aLoadErrorMsg['tooManyRetries'] = sprintf(
                    gT('You have exceeded the number of maximum access code validation attempts. Please wait %d minutes before trying again.'),
                    Yii::app()->getConfig('timeOutParticipants') / 60
                );
            }

            if (empty($aLoadErrorMsg)) {
                LimeExpressionManager::SetDirtyFlag();
                buildsurveysession($surveyid);

                // If no name and pass are set in the request, don't try to load an answer. Just show the loading form.
                if (empty(Yii::app()->request->getParam('loadname')) && empty(Yii::app()->request->getParam('loadpass'))) {
                    Yii::app()->setConfig('move', "loadall"); // Show loading form
                } else {
                    $previousResponseId = SurveySessionState::forSurvey((int) $surveyid)->getResponseId();
                    $previousSavedControlId = SurveySessionState::forSurvey((int) $surveyid)->getSavedControlId();
                    if (loadanswers()) {
                        $this->deleteUnusedEmptyResponse($surveyid, $previousResponseId, $previousSavedControlId);
                        Yii::app()->setConfig('move', 'reload');
                        $move = "reload"; // SurveyRunTimeHelper use $move in $arg
                    } else {
                        $aLoadErrorMsg['matching'] = gT("There is no matching saved response.");
                    }
                }

                randomizationGroupsAndQuestions($surveyid);
                initFieldArray($surveyid, $sessionState->getFieldMap());
            }
            usleep(rand(Yii::app()->getConfig("minforgottenpasswordemaildelay"), Yii::app()->getConfig("maxforgottenpasswordemaildelay")));
            if (count($aLoadErrorMsg)) {
                FailedLoginAttempt::model()->addAttempt(FailedLoginAttempt::TYPE_TOKEN);
                Yii::app()->setConfig('move', "loadall"); // Show loading form
            }
        }

        //Allow loading of saved survey
        if (Yii::app()->getConfig('move') == "loadall") {
            /* Construction of the form */
            $aLoadForm['aCaptcha']['show'] = false;

            // save current survey data when clicking on "Load unfinished survey"
            Yii::import('application.helpers.SurveyRuntimeHelper');
            $SurveyRuntimeHelper = new SurveyRuntimeHelper();
            $SurveyRuntimeHelper->saveAllIfNeeded();

            if ($oSurvey->isCaptchaEnabled('saveandloadscreen')) {
                $aLoadForm['aCaptcha']['show'] = true;
                $aLoadForm['aCaptcha']['sImageUrl'] = Yii::app()->getController()->createUrl('/verification/image', ['sid' => $surveyid]);
            }

            if (!empty($clienttoken)) {
                $aLoadForm['sHiddenField'] = CHtml::hiddenField('token', $clienttoken);
            }

            $aLoadForm['aErrors'] = empty($aLoadErrorMsg) ? null : $aLoadErrorMsg; // Set tit to null if empty
            $thissurvey['aLoadForm'] = $aLoadForm;
            //$oTemplate->registerAssets();
            $thissurvey['include_content'] = 'load';
            $thissurvey['trackUrlPageName'] = 'load';
            Yii::app()->twigRenderer->renderTemplateFromFile("layout_global.twig", ['oSurvey' => Survey::model()->findByPk($surveyid), 'aSurveyInfo' => $thissurvey], false);
        }

        //check if token is in a valid time frame
        //Check if TOKEN is used for EVERY PAGE
        //This function fixes a bug where users able to submit two surveys/votes
        //by checking that the token has not been used at each page displayed.
        // bypass only this check at first page (Step=0) because
        // this check is done in buildsurveysession and error message
        // could be more interesting there (takes into account captcha if used)
        if ($tokensexist == 1 && isset($token) && $token != "" && tableExists("{{tokens_" . $surveyid . "}}") && !$previewmode) {
            if (empty($tokenInstance) && $oToken) {
                $now = gmdate("Y-m-d H:i:s");

                // This can not happen (TokenInstance must fix this)
                if ($oToken->completed != 'N' && !empty($oToken->completed)) {
                    $sError = gT("This invitation has already been used.");
                } elseif ($oToken->usesleft < 1) {
                    $sError = gT("This invitation has no uses left.");
                } elseif (strtotime((string)$now) < strtotime((string)$oToken->validfrom)) {
                    $sError = gT("This invitation is not valid yet.");
                } elseif (strtotime((string)$now) > strtotime((string)$oToken->validuntil)) {
                    $sError = gT("This invitation is not valid anymore.");
                } else {
                    // This can not happen
                    $sError = gT("This is a controlled survey. You need a valid access code to participate.");
                }

                $aMessage = [
                    gT("We are sorry but you are not allowed to enter this survey.")
                ];

                $event = new PluginEvent('onSurveyDenied');
                $event->set('surveyId', $surveyid);
                $event->set('reason', 'invalidToken');
                App()->getPluginManager()->dispatchEvent($event);

                App()->getController()->renderExitMessage(
                    $surveyid,
                    'survey-notstart',
                    $aMessage,
                    null,
                    [$sError]
                );
            }
        }

        //Check to see if a referring URL has been captured.
        $this->captureReferringUrl($surveyid);

        // Let's do this only if
        //  - a saved answer record hasn't been loaded through the saved feature
        //  - the survey is not anonymous
        //  - the survey is active
        //  - a token information has been provided
        //  - the survey is setup to allow token-response-persistence, or a plugin listens to beforeLoadResponse
        //    (otherwise nobody uses the loaded rows, and a token with many responses would load them all into memory)

        if (
            $sessionState->getResponseId() === null && $thissurvey['anonymized'] == "N" && $thissurvey['active'] == "Y" && isset($token) && $token != ''
            && ($thissurvey['tokenanswerspersistence'] == 'Y' || App()->getPluginManager()->hasSubscribers('beforeLoadResponse'))
        ) {
            // load previous answers if any (dataentry with nosubmit)
            $oResponses = Response::model($surveyid)->findAllByAttributes([
                'token' => $token
            ], ['order' => 'id DESC']);

            if (!empty($oResponses)) {
                /**
                 * We fire the response selection event when at least 1 response was found.
                 * If there is just 1 response the plugin still has to option to choose
                 * NOT to use it.
                 */
                $event = new PluginEvent('beforeLoadResponse');
                $event->set('responses', $oResponses);
                $event->set('surveyId', $surveyid);
                App()->pluginManager->dispatchEvent($event);

                $oResponse = $event->get('response');

                // If $oResponse is false we act as if no response was found.
                // This allows a plugin to deny continuing a response.
                if ($oResponse !== false) {
                    // If plugin does not set a response we use the first one found, (this replicates pre-plugin behavior)
                    if (!isset($oResponse) && (!isset($oResponses[0]->submitdate) || $thissurvey['alloweditaftercompletion'] == 'Y') && $thissurvey['tokenanswerspersistence'] == 'Y') {
                        $oResponse = $oResponses[0];
                    }

                    if (isset($oResponse)) {
                        $sessionState->set('srid', $oResponse->id);

                        if (!empty($oResponse->lastpage)) {
                            $sessionState->setTokenResume();

                            // If the response was completed and user is allowed to edit after completion start at the beginning and not at the last page - just makes more sense
                            if (!($oResponse->submitdate && $thissurvey['alloweditaftercompletion'] == 'Y')) {
                                $sessionState->setStep((int) $oResponse->lastpage);
                            }
                        }

                        buildsurveysession($surveyid);

                        // alloweditaftercompletion
                        if (!empty($oResponse->submitdate) && $sessionState->getTotalSteps() !== null) {
                            $sessionState->setMaxStep($sessionState->getTotalSteps());
                        }

                        loadanswers();
                        randomizationGroupsAndQuestions($surveyid);
                        initFieldArray($surveyid, $sessionState->getFieldMap());
                    }
                }
            }
        }

        // Preview action : Preview right already tested before
        if ($previewmode == 'previewgroup' || $previewmode == 'previewquestion') {
            // Unset all SESSION: be sure to have the last version
            unset($_SESSION['fieldmap-' . $surveyid . App()->language]); // Needed by createFieldMap: else fieldmap can be outdated
            $sessionState->clear();

            if ($param['action'] == 'previewgroup') {
                $thissurvey['format'] = 'G';
            } elseif ($param['action'] == 'previewquestion') {
                $thissurvey['format'] = 'S';
            }

            buildsurveysession($surveyid, true);
            randomizationGroupsAndQuestions($surveyid, true);
            initFieldArray($surveyid, $sessionState->getFieldMap());
        }

        $popuppreview = (Yii::app()->request->getParam("popuppreview", false) == "true");
        // Reset the question timers in preview
        if (!$isSurveyActive || $previewmode) {
            resetQuestionTimers($surveyid);
        }

        sendSurveyHttpHeaders();

        //Send local variables to the appropriate survey type
        unset($redata);
        $redata = compact(array_keys(get_defined_vars()));
        Yii::import('application.helpers.SurveyRuntimeHelper');
        $tmp = new SurveyRuntimeHelper();
        // try {
        $tmp->run($surveyid, $redata);
        // } catch (WrongTemplateVersionException $ex) {
        //     echo $ex->getMessage();
        // }
    }

    private function getParameters($args = [], $post = [])
    {
        $param = [];
        if (isset($args[0]) && $args[0] == __CLASS__) {
            array_shift($args);
        }
        $iArgCount = count($args);
        if ($iArgCount % 2 == 0) {
            for ($i = 0; $i < $iArgCount; $i += 2) {
                //Sanitize input from URL with returnGlobal
                $param[$args[$i]] = returnGlobal($args[$i], true);
            }
        }

        // Need some $param (else PHP notice)
        foreach (['lang', 'action', 'newtest', 'qid', 'gid', 'sid', 'loadname', 'loadpass', 'scid', 'thisstep', 'move', 'token'] as $sNeededParam) {
            $param[$sNeededParam] = returnGlobal($sNeededParam, true);
        }

        return $param;
    }

    private function loadRequiredHelpersAndLibraries()
    {
        //Load helpers, libraries and config vars
        Yii::app()->loadHelper("database");
        Yii::app()->loadHelper("frontend");
        Yii::app()->loadHelper("surveytranslator");
    }

    /**
     * Renders the theme's maintenance page and ends the request. The page is shown in the requested
     * language, else in the language of the participant's running survey session, else in the survey's
     * base language: it comes before the survey language is set up for the page.
     *
     * @param Survey $survey The survey the participant wants to take
     * @param string|null $requestedLanguage The sanitized "lang" parameter of the request
     * @return void
     */
    private function renderMaintenancePage(Survey $survey, $requestedLanguage)
    {
        $surveyLanguages = $survey->getAllLanguages();
        $sessionLanguage = $_SESSION['responses_' . $survey->sid]['s_lang'] ?? null;
        $language = $survey->language;
        if (!empty($requestedLanguage) && in_array($requestedLanguage, $surveyLanguages, true)) {
            $language = $requestedLanguage;
        } elseif (!empty($sessionLanguage) && in_array($sessionLanguage, $surveyLanguages, true)) {
            $language = $sessionLanguage;
        }
        App()->setLanguage($language);
        // Renders the page and ends the request
        Yii::app()->twigRenderer->renderTemplateFromFile(
            "layout_maintenance.twig",
            ['oSurvey' => $survey, 'aSurveyInfo' => getSurveyInfo($survey->sid, $language)],
            false
        );
    }

    private function loadLimesurveyLang($mvSurveyIdOrBaseLang)
    {
        $oSurvey = Survey::model()->findByPk($mvSurveyIdOrBaseLang);
        if ($oSurvey) {
            $baselang = $oSurvey->language;
        } elseif (!empty($mvSurveyIdOrBaseLang)) {
            $baselang = $mvSurveyIdOrBaseLang;
        } else {
            $baselang = Yii::app()->getConfig('defaultlang');
        }

        App()->setLanguage($baselang);
    }

    /**
     * Delete the response of the current session after a saved response was loaded instead,
     * but only if it was never saved or submitted and has no answers (e.g. created by viewing the first page).
     * @param integer $surveyid
     * @param integer|null $previousResponseId Response id of the session before loading the saved response
     * @param integer|null $previousSavedControlId Saved control id of the session before loading the saved response
     * @return void
     */
    private function deleteUnusedEmptyResponse($surveyid, $previousResponseId, $previousSavedControlId)
    {
        if (
            empty($previousResponseId)
            || !empty($previousSavedControlId)
            || $previousResponseId == SurveySessionState::forSurvey((int) $surveyid)->getResponseId()
            || SavedControl::model()->exists("sid = :sid AND srid = :srid", [':sid' => $surveyid, ':srid' => $previousResponseId])
        ) {
            return;
        }
        $response = Response::model($surveyid)->findByPk($previousResponseId);
        if ($response && empty($response->submitdate) && !$response->hasAnswers()) {
            $response->delete(true);
        }
    }

    /**
     * Records the referring URL in the survey session, unless one is already
     * recorded or the request has none.
     *
     * @param int $surveyid
     * @return void
     */
    private function captureReferringUrl($surveyid)
    {
        $sessionState = SurveySessionState::forSurvey((int) $surveyid);
        if ($sessionState->getRefUrl() !== null) {
            return;
        }
        $refUrl = getReferringUrl();
        if ($refUrl !== null) {
            $sessionState->setRefUrl($refUrl);
        }
    }

    /**
     * Whether the access code given in the request differs from the one of the
     * survey session already open in this browser.
     *
     * @param string $clientToken
     * @param int $surveyid
     * @return bool
     */
    private function isClientTokenDifferentFromSessionToken($clientToken, $surveyid)
    {
        $sessionToken = SurveySessionState::forSurvey((int) $surveyid)->getToken();
        return $clientToken != '' && $sessionToken !== null && $clientToken != $sessionToken;
    }

    /**
     * Whether the participant has already submitted the survey in this session.
     *
     * @param int $surveyid
     * @return bool
     */
    private function isSurveyFinished($surveyid)
    {
        return SurveySessionState::forSurvey((int) $surveyid)->get('finished') === true;
    }

    private function surveyCantBeViewedWithCurrentPreviewAccess($surveyid, $bIsSurveyActive, $bSurveyExists)
    {
        $bSurveyPreviewRequireAuth = Yii::app()->getConfig('surveyPreview_require_Auth');
        return $surveyid && $bIsSurveyActive === false && $bSurveyExists && isset($bSurveyPreviewRequireAuth) && $bSurveyPreviewRequireAuth == true && !$this->canUserPreviewSurvey(
            $surveyid
        );
    }

    /**
     * Whether a page was posted but the survey session no longer exists.
     *
     * @param int $surveyid
     * @return bool
     */
    private function didSessionTimeout($surveyid)
    {
        return (SurveySessionState::forSurvey((int) $surveyid)->getStep() === null && null !== App()->request->getPost('thisstep'));
    }

    private function canUserPreviewSurvey($iSurveyID)
    {
        return Permission::model()->hasSurveyPermission($iSurveyID, 'surveycontent', 'read');
    }

    private function userHasPreviewAccessSession($iSurveyID)
    {
        return (isset($_SESSION['USER_RIGHT_PREVIEW']) && ($_SESSION['USER_RIGHT_PREVIEW'] == $iSurveyID));
    }
}

/* End of file survey.php */
/* Location: ./application/controllers/survey.php */
