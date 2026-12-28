<?php

/*
 * LimeSurvey
 * Copyright (C) 2007-2014 The LimeSurvey Project Team
 * All rights reserved.
 * License: GNU/GPL License v2 or later, see LICENSE.php
 * LimeSurvey is free software. This version may have been modified pursuant
 * to the GNU General Public License, and as distributed it includes or
 * is derivative of works licensed under the GNU General Public License or
 * other free or open source software licenses.
 * See COPYRIGHT.php for copyright notices and details.
 *
 * @TODO: Fix this stuff into proper views soon.
 * And by soon I mean yesterday
 */

use LimeSurvey\Models\Services\ExpressionManagerSessionState;
use LimeSurvey\Models\Services\SurveySessionState;

class UploaderController extends SurveyController
{
    /**
     * Handles file upload question requests: file download, delete and upload (mode=upload),
     * otherwise renders the upload modal content (a fragment for AJAX requests, a full page otherwise).
     *
     * @param string $actionID the action ID, not used: the request parameters select what to do
     * @return void the response (file content, JSON or HTML) is sent directly
     * @throws CHttpException if the session expired, the survey or question is invalid or a parameter is malformed
     */
    public function run($actionID)
    {
        $surveyid = ExpressionManagerSessionState::current()->getSurveyId();
        if (empty($surveyid)) {
            throw new CHttpException(401, gT("We are sorry but your session has expired."));
        }
        $oSurvey = Survey::model()->findByPk($surveyid);
        if (!$oSurvey) {
            throw new CHttpException(400);
        }

        $sessionState = SurveySessionState::forSurvey($surveyid);
        $sLanguage = $sessionState->getLanguage() ?? "";
        Yii::app()->setLanguage($sLanguage);
        $uploaddir = Yii::app()->getConfig("uploaddir");
        $tempdir = Yii::app()->getConfig("tempdir");
        Yii::app()->loadHelper("database");

        // Fill needed var
        $sFileGetContent = Yii::app()->request->getParam('filegetcontents', ''); // The file to view fu_ or fu_tmp
        $bDelete = Yii::app()->request->getParam('delete');
        $sFieldName = Yii::app()->request->getParam('fieldname');
        $sFileName = Yii::app()->request->getParam('filename', ''); // The file to delete fu_ or fu_tmp
        $sOriginalFileName = Yii::app()->request->getParam('name', ''); // Used for javascript return only
        $sMode = Yii::app()->request->getParam('mode');
        $sPreview = (int) Yii::app()->request->getParam('preview', 0);
        // Set by RenderFileUpload when the question is shown: 1 for question/group preview and for surveys that are not active
        $isPreview = (int) $sessionState->get('preview', 0);

        // No file may be stored or deleted while the maintenance mode keeps participants from taking surveys
        if (($bDelete || $sMode == "upload") && SettingGlobal::areParticipantsLocked()) {
            $this->endRequestWithMaintenanceMessage(gT("Our survey site is currently undergoing maintenance."), 'text');
        }

        // Validate and filter and throw error if problems
        // Using 'futmp_'.randomChars(15).'_'.$pathinfo['extension'] for filename, then remove all other characters
        $sFileGetContentFiltered = preg_replace('/[^a-zA-Z0-9_]/', '', (string) $sFileGetContent);
        $sFileNameFiltered = preg_replace('/[^a-zA-Z0-9_]/', '', (string) $sFileName);
        $sFieldNameFiltered = preg_replace('/[^Q0-9]/', '', (string) $sFieldName);
        if ($sFileGetContent != $sFileGetContentFiltered || $sFileName != $sFileNameFiltered || $sFieldName != $sFieldNameFiltered) {
            // If one seems to be a hack: Bad request
            throw new CHttpException(400); // See for debug > 1
        }
        // File content, delete and upload responses are not HTML: Don't append the HTML debug log (debugsql)
        if ($sFileGetContentFiltered || $bDelete || $sMode == "upload") {
            viewHelper::disableHtmlLogging();
        }
        if ($sFileGetContentFiltered) {
            // Only files this session owns may be read (see resolveOwnedUploadDir)
            $sFileDir = self::resolveOwnedUploadDir($sFileGetContentFiltered, $sessionState, $tempdir, $uploaddir, $oSurvey, self::getUploadFieldNames($oSurvey, $sLanguage));
            if (is_file($sFileDir . $sFileGetContentFiltered)) {
                // Validate file before else 500 error by getMimeType
                $mimeType = LSFileHelper::getMimeType($sFileDir . $sFileGetContentFiltered, null, false);
                if (is_null($mimeType)) {
                    $mimeType = "application/octet-stream"; // Can not really get content if not image
                }
                header('Content-Type: ' . $mimeType);
                readfile($sFileDir . $sFileGetContentFiltered);
                Yii::app()->end();
            } else {
                Yii::app()->end();
            }
        } elseif ($bDelete) {
            // A saved file may only be deleted from the session's own response (see resolveOwnedUploadDir)
            $uploadFieldNames = self::getUploadFieldNames($oSurvey, $sLanguage);
            $sFileDir = self::resolveOwnedUploadDir($sFileNameFiltered, $sessionState, $tempdir, $uploaddir, $oSurvey, $uploadFieldNames);
            // Return some json to do a beautiful text
            if (self::deleteUploadFile($sFileDir, $sFileNameFiltered, $sessionState, $uploadFieldNames)) {
                echo sprintf(gT('File %s deleted'), CHtml::encode($sOriginalFileName));
            } else {
                echo gT('There was an error deleting the file.');
            }
            Yii::app()->end();
        }

        // TODO: Split into two controller methods.
        if ($sMode == "upload") {
            // Check if $_FILES and $_POST are empty.
            // That probably indicates post_max_size has been exceeded.
            // https://www.php.net/manual/en/ini.core.php#ini.post-max-size
            if (empty($_POST) && empty($_FILES)) {
                if (YII_DEBUG || Permission::isForcedSuperAdmin(Permission::model()->getUserId())) {
                    throw new CHttpException(500, "Empty \$_POST and \$_FILES. Probably post_max_size was exceeded.");
                }
                $return = array(
                    "success" => false,
                    "msg" => gT("Sorry, there was an error uploading your file.")
                );
                echo ls_json_encode($return);
                Yii::app()->end();
            }

            $sTempUploadDir = $tempdir . '/upload/';
            // Check if exists and is writable
            if (!file_exists($sTempUploadDir)) {
                // Try to create
                mkdir($sTempUploadDir);
            }
            $filename = sanitize_filename($_FILES['uploadfile']['name'], false, false, true);
            $size = $_FILES['uploadfile']['size'] / 1024;
            /* Find the question by sFieldName : must be a upload question type, and id is end of sFieldName in $surveyid*/
            $qid = substr(explode("_", $sFieldName)[0], 1);
            if (empty($qid) || !ctype_digit($qid)) {
                throw new CHttpException(400);
            }
            $oQuestion = self::getQuestion($surveyid, $qid);
            $aAttributes = QuestionAttribute::model()->getQuestionAttributes($oQuestion);
            /* Same limit as the upload dialog and the browser check */
            $maxfilesize = getFileUploadQuestionSizeLimit(intval($aAttributes['max_filesize']));
            if ($maxfilesize <= 0) {
                $maxfilesize = getMaximumFileUploadSize() / 1024;
            }
            /* Start to check upload error */
            if ($_FILES['uploadfile']['error'] > 2) {
                $return = array(
                    "success" => false,
                    "msg" => gT("Sorry, there was an error uploading your file.")
                );
                /* Show error code for user forcedSuperAdmin right */
                if (Permission::isForcedSuperAdmin(Permission::model()->getUserId())) {
                    $return['msg'] = sprintf(gT("Sorry, there was an error uploading your file, error code : %s."), $_FILES['uploadfile']['error']);
                }
                //header('Content-Type: application/json');
                echo ls_json_encode($return);
                Yii::app()->end();
            }
            /* Upload error due file size */
            if ($_FILES['uploadfile']['error'] == 1 || $_FILES['uploadfile']['error'] == 2) {
                $return = array(
                    "success" => false,
                    "msg" => sprintf(gT("Sorry, this file is too large. Only files up to %s KB are allowed."), $maxfilesize)
                );
                //header('Content-Type: application/json');
                echo ls_json_encode($return);
                Yii::app()->end();
            }

            /* Some information for plugin */
            $valid_extensions_array = explode(",", (string) $aAttributes['allowed_filetypes']);
            $valid_extensions_array = array_map('trim', $valid_extensions_array);
            $pathinfo = pathinfo((string) $_FILES['uploadfile']['name']);
            $ext = strtolower($pathinfo['extension']);
            $randfilename = 'futmp_' . randomChars(15) . '_' . $ext;
            $randfileloc = $sTempUploadDir . $randfilename;
            // event to allow updating some part
            $event = new PluginEvent('beforeProcessFileUpload');
            /* Current state */
            $event->set('surveyId', $surveyid);
            $event->set('responseId', $sessionState->get('srid')); // NULL if not exist
            $event->set('qid', $oQuestion->qid);
            $event->set('preview', $isPreview);
            $event->set('fieldname', $sFieldName);
            $event->set('maxfilesize', $maxfilesize);
            $event->set('valid_extensions_array', $valid_extensions_array);
            $event->set('success', true);

            /* The file */
            $event->set('filename', $filename);
            $event->set('size', $size);
            $event->set('tmp_name', $_FILES['uploadfile']['tmp_name']);
            $event->set('ext', $ext);
            $event->set('randfilename', $randfilename);
            $event->set('randfileloc', $randfileloc);

            App()->getPluginManager()->dispatchEvent($event);
            /* New state */
            $success = $event->get('success', true);
            $message = $event->get('msg', '');
            $disableCheck = $event->get('disableCheck', false);
            $moveFile = $event->get('movefile', true);
            /* New file */
            $filename = $event->get('filename');
            $ext = $event->get('ext');
            $size = $event->get('size');
            $uploadfile_tmp_name = $event->get('tmp_name');
            $randfilename = $event->get('randfilename');
            $randfileloc = $event->get('randfileloc');

            /* @var string used to show error on extension */
            $cleanExt = CHtml::encode($ext);

            if ($uploadfile_tmp_name !== $_FILES['uploadfile']['tmp_name']) {
                @unlink($_FILES['uploadfile']['tmp_name']);
            }
            if (!$success) {
                $return = array(
                    "success" => false,
                    "msg" => !empty($message) ? $message : gT("An unknown error occurred")
                );
                echo ls_json_encode($return);
                Yii::app()->end();
            }
            if (!is_file($uploadfile_tmp_name)) {
                $return = array(
                    "success" => false,
                    "msg" => !empty($message) ? $message : gT("An unknown error occurred")
                );
                echo ls_json_encode($return);
                Yii::app()->end();
            }

            /* Check size against $aAttributes['max_filesize'] */
            if (!$disableCheck && $size > $maxfilesize) {
                $return = array(
                    "success" => false,
                    "msg" => sprintf(gT("Sorry, this file is too large. Only files up to %s KB are allowed."), $maxfilesize)
                );
                //header('Content-Type: application/json');
                echo ls_json_encode($return);
                Yii::app()->end();
            }

            // check to see that this file type is allowed
            // it is also  checked at the client side, but jst double checking
            if (!$disableCheck && !in_array($ext, $valid_extensions_array)) {
                $return = array(
                    "success" => false,
                    "msg" => sprintf(gT("Sorry, this file extension (%s) is not allowed!"), $cleanExt)
                );
                //header('Content-Type: application/json');
                echo ls_json_encode($return);
                Yii::app()->end();
            }
            /* extension checked : check mimeType */
            $extByMimeType = LSFileHelper::getExtensionByMimeType($_FILES['uploadfile']['tmp_name'], null);
            if (!$disableCheck && is_null($extByMimeType)) {
                /* Lack of finfo_open or mime_content_type ? But can be a not found extension too.*/
                /* Check if can find mime type of favicon.ico , without extension */
                /* Use CFileHelper because sure it work with included */
                if (empty(LSFileHelper::getMimeType(APPPATH . "favicon.ico", null, null))) {
                    $disableCheck = true;
                    Yii::log("Unable to check mime type of files, check for finfo_open or mime_content_type function.", \CLogger::LEVEL_ERROR, 'application.controller.uploader.upload');
                    if (YII_DEBUG || Permission::isForcedSuperAdmin(Permission::model()->getUserId())) {
                        /* This is a security issue and a server issue : always show at forced super admin */
                        throw new CHttpException(500, "Unable to check mime type of files, please activate FileInfo on server.");
                    }
                }
            }
            if (!$disableCheck && empty($extByMimeType)) {
                // FileInfo is OK, but can not find the mime type of file …
                $realMimeType = LSFileHelper::getMimeType($_FILES['uploadfile']['tmp_name'], null, false);
                Yii::log("Unable to extension for mime type " . $realMimeType, \CLogger::LEVEL_ERROR, 'application.controller.uploader.upload');
                $return = array(
                    "success" => false,
                    "msg" => sprintf(gT("Sorry, unable to check extension of this file type %s."), $realMimeType),
                );
                echo ls_json_encode($return);
                Yii::app()->end();
            }
            if (!$disableCheck && !in_array($extByMimeType, $valid_extensions_array)) {
                $realMimeType = LSFileHelper::getMimeType($_FILES['uploadfile']['tmp_name'], null, false);
                /* text/plain is a generic MIME type covering many plain-text formats (csv, tsv, etc.).
                 * PHP's finfo frequently returns text/plain for CSV files instead of text/csv.
                 * If the file extension was already validated as allowed, permit it through.
                 * Execution is not a risk: files are stored as futmp_<random>_<ext> (no dot before
                 * extension) so the web server will never treat them as executable scripts.
                 * @see https://bugs.limesurvey.org/view.php?id=15946 */
                $isPlainTextMime = ($extByMimeType === 'txt' && in_array($ext, $valid_extensions_array));
                if (!$isPlainTextMime) {
                    $return = array(
                        "success" => false,
                        "msg" => sprintf(gT("Sorry, file type %s (extension : %s) is not allowed!"), $realMimeType, $extByMimeType)
                    );
                    echo ls_json_encode($return);
                    Yii::app()->end();
                }
            }
            /* Plugin already move file : return status */
            if (!$moveFile) {
                // The plugin stored the file under a name of its own: trust it on view, delete and submit
                $sessionState->addSessionUpload((string) $randfilename);
                $return = array(
                    "success"  => true,
                    "size"     => $size,
                    "name"     => $filename,
                    "ext"      => $cleanExt,
                    "filename" => $randfilename,
                    "msg"      =>  !empty($message) ? $message : gT("The file has been successfully uploaded.")
                );
                echo ls_json_encode($return);
                Yii::app()->end();
            }
            // If everything went fine and the file was uploaded successfully, send the file related info back to the client.
            // Preview uploads are stored the same way: The preview page needs the file to show it
            $iFileUploadTotalSpaceMB = Yii::app()->getConfig("iFileUploadTotalSpaceMB");
            if ($iFileUploadTotalSpaceMB > 0 && ((calculateTotalFileUploadUsage() + ($size / 1024 / 1024)) > $iFileUploadTotalSpaceMB)) {
                $return = array(
                    "success" => false,
                        "msg" => gT("We are sorry but there was a system error and your file was not saved. An email has been dispatched to notify the survey administrator.", 'unescaped')
                );
                //header('Content-Type: application/json');
                echo ls_json_encode($return);
                Yii::app()->end();
            }
            if (move_uploaded_file($uploadfile_tmp_name, $randfileloc)) {
                // A plugin may have renamed the pending file: trust the returned name on submit
                $sessionState->addSessionUpload((string) $randfilename);
                $return = array(
                    "success"  => true,
                    "size"     => $size,
                    "name"     => $filename,
                    "ext"      => $cleanExt,
                    "filename" => $randfilename,
                    "msg"      =>  !empty($message) ? $message : gT("The file has been successfully uploaded.")
                );
                //header('Content-Type: application/json');
                echo ls_json_encode($return);
                Yii::app()->end();
            }
            /* We get there : an unknown error happened … maybe a move_uploaded_file error (with debug=0) */
            $return = array(
                "success" => false,
                "msg" => gT("An unknown error occurred")
            );
            /* Add information for for user forcedSuperAdmin right */
            if (Permission::isForcedSuperAdmin(Permission::model()->getUserId())) {
                $return['msg'] = sprintf(gT("An unknown error occurred when moving file %s to %s."), $uploadfile_tmp_name, $randfileloc);
            }
            //header('Content-Type: application/json');
            echo ls_json_encode($return);
            Yii::app()->end();
        }
        /* No action */
        $meta = '';
        App()->getClientScript()->registerPackage('question-file-upload');

        $oEvent = new PluginEvent('beforeSurveyPage');
        $oEvent->set('surveyId', $surveyid);
        App()->getPluginManager()->dispatchEvent($oEvent);
        /* Theme set by a plugin in beforeSurveyPage */
        $sPluginTemplateName = $oEvent->get('template');
        $oTemplate = Template::model()->getInstance(empty($sPluginTemplateName) ? '' : $sPluginTemplateName, $surveyid);
        $sNeededScriptVar = '
            var uploadurl = uploadurl || "' . $this->createUrl('/uploader/index/mode/upload/') . '";
            var imageurl = imageurl || "' . Yii::app()->getConfig('imageurl') . '/";
            var surveyid = surveyid || "' . $surveyid . '";
            showpopups="' . $oTemplate->showpopups . '";
        ';
        $sLangScript = "{
                     titleFld: '" . gT('Title', 'js') . "',
                     commentFld: '" . gT('Comment', 'js') . "',
                     filenameFld: '" . gT('File name', 'js') . "',
                     errorNoMoreFiles: '" . gT('Sorry, no more files can be uploaded!', 'js') . "',
                     errorOnlyAllowed: '" . gT('Sorry, only %s files can be uploaded for this question!', 'js') . "',
                     errorFileTooBig: '" . gT('Sorry, this file is too large. Only files up to %s KB are allowed.', 'js') . "',
                     uploading: '" . gT('Uploading', 'js') . "',
                     selectfile: '" . gT('Select file', 'js') . "',
                     errorNeedMore: '" . gT('Please upload %s more file(s).', 'js') . "',
                     errorMoreAllowed: '" . gT('If you wish, you may upload %s more file(s); else you may return back to survey.', 'js') . "',
                     errorMaxReached: '" . gT('The maximum number of files has been uploaded. You may return back to survey.', 'js') . "',
                     errorTooMuch: '" . gT('The maximum number of files has been uploaded. You may return back to survey.', 'js') . "',
                     errorNeedMoreConfirm: '" . gT("You need to upload %s more files for this question.\nAre you sure you want to exit?", 'js') . "',
                     deleteFile : '" . gT('Delete', 'js') . "',
                     editFile : '" . gT('Edit', 'js') . "',
                     errorUnknown : '" . gT('An unknown error occurred', 'js') . "'
                    }
        ";

        $sLangScriptVar = "
            uploadLang = " . $sLangScript . ";";

        $oTemplate = Template::model()->getInstance('', $surveyid);
        App()->getClientScript()->registerScript('sNeededScriptVar', $sNeededScriptVar, LSYii_ClientScript::POS_BEGIN);
        App()->getClientScript()->registerScript('sLangScriptVar', $sLangScriptVar, LSYii_ClientScript::POS_BEGIN);

        $fn = $sFieldName;
        $qid = (int) Yii::app()->request->getParam('qid');
        $oQuestion = self::getQuestion($surveyid, $qid);
        $qidattributes = QuestionAttribute::model()->getQuestionAttributes($oQuestion);
        /* A beforeProcessFileUpload plugin may shrink the file or skip the size check on the server,
         * so the browser then checks only the PHP limits and leaves the question's limit to the server.
         * This applies as soon as any plugin listens to the event, even one that only logs uploads:
         * a file above the question's limit is then sent in full and rejected by the server. */
        $browserUploadSizeLimit = getFileUploadQuestionSizeLimit(
            App()->getPluginManager()->hasSubscribers('beforeProcessFileUpload') ? 0 : intval($qidattributes['max_filesize'])
        );
        /* Shown to the participant: the question's limit, capped like the browser check so both show the same size */
        $qidattributes['max_filesize'] = getFileUploadQuestionSizeLimit(intval($qidattributes['max_filesize']));
        if ($qidattributes['max_filesize'] <= 0) {
            $qidattributes['max_filesize'] = getMaximumFileUploadSize() / 1024;
        }
        $minfiles = "";
        if (!empty($qidattributes['min_num_of_files'])) {
            $minfiles = intval($qidattributes['min_num_of_files']);
        }
        $maxfiles = "";
        if (!empty($qidattributes['max_num_of_files'])) {
            $maxfiles = intval($qidattributes['max_num_of_files']);
        }
        $aData = [
            'fn' => $fn,
            'qid' => $qid,
            'minfiles' => $minfiles,
            'maxfiles' => $maxfiles,
            'qidattributes' => $qidattributes,
            'preview' => $isPreview
        ];

        $body = '<body class="uploader">';
        $scripts = "<script>\n
            $(function(){
                " . $sNeededScriptVar . "\n\n
                " . $sLangScriptVar . "\n\n
                window.uploadModalObjects = window.uploadModalObjects || {};
                window.uploadModalObjects['" . $fn . "'] = window.getUploadHandler(  "
                    . $qid . ", {"
                    . "qid : '" . $qid . "', "
                    . "sFieldName : '" . $sFieldName . "', "
                    . "sPreview : '" . $sPreview . "', "
                    . "questgrppreview : '" . $sPreview . "', "
                    . "uploadurl : '" . $this->createUrl('/uploader/index/mode/upload/') . "', "
                    . "csrfToken: " . ls_json_encode(Yii::app()->request->csrfToken) . ", " // does not need quotes as json_encode already encodes
                    . "showpopups: '" . Yii::app()->getConfig("showpopups") . "', "
                    . "maxUploadSize: " . $browserUploadSizeLimit . ", " // in KB, 0 if neither the question nor PHP sets a limit
                    . "uploadLang: " . $sLangScript
                    . "});
            });
        </script>";
        /* Render with twig to allow survey themes and question themes to override the modal content */
        QuestionTemplate::getNewInstance($oQuestion);
        $container = App()->twigRenderer->renderQuestion('/survey/questions/answer/file_upload/modal-container', $aData);
        if (App()->request->getIsAjaxRequest()) {
            /* Loaded into the survey page modal, which already has all assets: no page header or external scripts */
            echo "<script>\n" . $sNeededScriptVar . $sLangScriptVar . "\n</script>\n" . $container . $scripts;
            return;
        }
        echo getHeader($meta);
        $body .= $container . $scripts;
        $body .= '</body>
        </html>';
        App()->getClientScript()->render($body);
        echo $body;
    }

    /**
     * Resolves the directory holding a requested upload file, after checking
     * that the current session is allowed to access it.
     *
     * Saved files (fu_…) must belong to the response loaded in this session, or
     * have been uploaded in this session (a beforeProcessFileUpload plugin may store
     * the file itself under a fu_… name), so one participant can no longer download
     * or delete the files of another even though the fu_… names are exposed in the
     * response export. Pending files
     * (futmp_…) carry no such check: their names are never persisted anywhere a
     * third party can read and are 15 CSPRNG characters, so they cannot be
     * guessed, brute-forced or obtained by anyone but the uploading session.
     *
     * @param string $filename sanitized file name (futmp_… or fu_…)
     * @param SurveySessionState $sessionState the current survey session
     * @param string $tempdir the configured temp directory
     * @param string $uploaddir the configured upload directory
     * @param Survey $survey the survey the file belongs to
     * @param string[] $uploadFieldNames the field names of the file upload questions (see getUploadFieldNames)
     * @return string the directory holding the file, with a trailing slash
     * @throws CHttpException 400 on an unknown prefix, 403 when the saved file is not owned
     */
    private static function resolveOwnedUploadDir($filename, SurveySessionState $sessionState, $tempdir, $uploaddir, $survey, array $uploadFieldNames)
    {
        if (substr((string) $filename, 0, 6) == 'futmp_') {
            return $tempdir . '/upload/';
        }
        if (substr((string) $filename, 0, 3) == 'fu_') {
            if (!$sessionState->ownsSavedUploadFile($filename, $uploadFieldNames) && !$sessionState->isSessionUpload($filename)) {
                throw new CHttpException(403);
            }
            return "{$uploaddir}/surveys/{$survey->sid}/files/";
        }
        throw new CHttpException(400); // See for debug > 1
    }

    /**
     * Deletes an uploaded file. A saved file (fu_…) is removed from the session answer
     * only once it is really gone: if the delete fails, the participant keeps the file
     * in their answer and can retry.
     *
     * @param string $fileDir the directory holding the file, with a trailing slash
     * @param string $filename sanitized file name (futmp_… or fu_…)
     * @param SurveySessionState $sessionState the current survey session
     * @param string[] $uploadFieldNames the field names of the file upload questions
     * @return bool whether the file was deleted
     */
    private static function deleteUploadFile($fileDir, $filename, SurveySessionState $sessionState, array $uploadFieldNames)
    {
        if (!@unlink($fileDir . $filename)) {
            return false;
        }
        if (substr($filename, 0, 3) == 'fu_') {
            $sessionState->removeSavedUploadFile($filename, $uploadFieldNames);
        }
        $sessionState->removeSessionUpload($filename);
        return true;
    }

    /**
     * Returns the response field names of a survey's file upload questions, so a
     * file's ownership is checked only against genuine upload answers and never
     * against a free-text answer a participant could craft to look like a file list.
     *
     * The companion "_Cfilecount" field shares the file upload question type but
     * only holds the number of files, and its value is stored unfiltered on save.
     * It is excluded here so a forged file list posted to it cannot establish
     * ownership of another respondent's file.
     *
     * @param Survey $survey the survey
     * @param string $language the survey language
     * @return string[] the field names of the file upload questions
     */
    private static function getUploadFieldNames($survey, $language)
    {
        $fieldMap = createFieldMap($survey, 'short', false, false, $language);
        $uploadFieldNames = [];
        foreach ($fieldMap as $fieldName => $fieldInfo) {
            if (
                isset($fieldInfo['type'])
                && $fieldInfo['type'] === Question::QT_VERTICAL_FILE_UPLOAD
                && ($fieldInfo['aid'] ?? '') !== 'filecount'
            ) {
                $uploadFieldNames[] = $fieldName;
            }
        }
        return $uploadFieldNames;
    }

    /**
     * Helper function to get question
     * @param integer $surveyid the survey id
     * @param integer $qid the question id
     * @throw CHttpException if question is invalid
     * @return \Question
     */
    private static function getQuestion($surveyid, $qid)
    {
        $oQuestion = Question::model()->find("sid = :sid and qid = :qid and type = :type", [":sid" => $surveyid, ":qid" => $qid, ":type" =>  Question::QT_VERTICAL_FILE_UPLOAD]);
        if ($oQuestion) {
            return $oQuestion;
        }
        /* Log as warning */
        \Yii::log(sprintf("Invalid upload question %s in survey %s", $qid, $surveyid), 'warning', 'application.UploaderController');
        /* Show information if user have surveycontent/update (can set question type) */
        if (Permission::model()->hasSurveyPermission($surveyid, 'surveycontent', 'update')) {
            throw new CHttpException(400, sprintf(gT("Invalid upload question %s in survey %s"), $qid, $surveyid));
        }
        throw new CHttpException(400);
    }
}
