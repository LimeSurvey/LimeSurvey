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

use LimeSurvey\Models\Services\SurveyAccessModeService;

/**
 * This function imports a LimeSurvey .lsg question group XML file
 *
 * @param string  $sFullFilePath The full filepath of the uploaded file
 * @param integer $iNewSID       The new survey ID - the page will always be added after the last page in the survey
 * @param boolean $bTranslateLinksFields
 * @param bool $supportArchivedFields whether we are looking for old fieldnames
 *
 * @return mixed
 */
function XMLImportGroup($sFullFilePath, $iNewSID, $bTranslateLinksFields, $supportArchivedFields = true)
{
    $oSurvey               = Survey::model()->findByPk($iNewSID);
    $sBaseLanguage         = $oSurvey->language;

    $sXMLdata              = file_get_contents($sFullFilePath);
    $xml                   = @simplexml_load_string($sXMLdata, 'SimpleXMLElement', LIBXML_NONET);


    if ($xml === false || $xml->LimeSurveyDocType != 'Group') {
        throw new Exception(gT('This is not a valid LimeSurvey group structure XML file.'));
    }

    // This array will collect all records that need INSERTANS conversion
    $pendingInsertansUpdates = [];
    $oldNewFieldRoots = [];
    $questionTypeMap = [];

    $iDBVersion = (int) $xml->DBVersion;
    $aQIDReplacements = array();
    $aQuestionCodeReplacements = array();
    $results['defaultvalues'] = 0;
    $results['answers'] = 0;
    $results['question_attributes'] = 0;
    $results['subquestions'] = 0;
    $results['conditions'] = 0;
    $results['groups'] = 0;
    $results['importwarnings'] = [];

    $importlanguages = array();
    foreach ($xml->languages->language as $language) {
        $importlanguages[] = (string) $language;
    }

    if (!in_array($sBaseLanguage, $importlanguages)) {
        $results['fatalerror'] = gT("The languages of the imported group file must at least include the base language of this survey.");
        return $results;
    }

    // Translated question attributes are only imported in the languages that the file and the survey have in common
    $aLanguagesSupported = array_values(array_intersect($importlanguages, $oSurvey->allLanguages));

    // Import group table ===================================================================================
    $iGroupOrder = Yii::app()->db->createCommand()->select('MAX(group_order)')->from('{{groups}}')->where('sid=:sid', array(':sid' => $iNewSID))->queryScalar();
    if ($iGroupOrder === false) {
        $iNewGroupOrder = 0;
    } else {
        $iNewGroupOrder = $iGroupOrder + 1;
    }

    foreach ($xml->groups->rows->row as $row) {
        $insertdata = array();
        foreach ($row as $key => $value) {
            $insertdata[(string) $key] = (string) $value;
        }
        $iOldSID = $insertdata['sid'];
        $insertdata['sid'] = $iNewSID;
        $insertdata['group_order'] = $iNewGroupOrder;
        $oldgid = $insertdata['gid'];
        unset($insertdata['gid']); // save the old qid
        $aDataL10n = array();

        if (!isset($xml->group_l10ns->rows->row)) {
            $aDataL10n['group_name'] = $insertdata['group_name'];
            $aDataL10n['description'] = $insertdata['description'];
            $aDataL10n['language'] = $insertdata['language'];
            unset($insertdata['group_name']);
            unset($insertdata['description']);
            unset($insertdata['language']);
        }
        if (!isset($aGIDReplacements[$oldgid])) {
            $questionGroup = new QuestionGroup();
            $questionGroup->sid = $insertdata['sid'];
            $questionGroup->group_order = $insertdata['group_order'];
            $questionGroup->randomization_group = $insertdata['randomization_group'];
            $questionGroup->grelevance = $insertdata['grelevance'];
            if (!$questionGroup->save()) {
                throw new Exception(gT("Error") . ": Failed to insert data [3]<br />");
            }

            $newgid = $questionGroup->gid;

            $aGIDReplacements[$oldgid] = $newgid; // add old and new qid to the mapping array
            $results['groups']++;
        }
        if (!empty($aDataL10n)) {
            $aDataL10n['gid'] = $aGIDReplacements[$oldgid];
            $oQuestionGroupL10n = new QuestionGroupL10n();
            $oQuestionGroupL10n->setAttributes($aDataL10n, false);
            $oQuestionGroupL10n->save();

            // Queue for deferred INSERTANS tag conversion (after all QIDs are mapped)
            if ($signature = getInsertansSignature('QuestionGroupL10n', $oQuestionGroupL10n)) {
                $pendingInsertansUpdates[] = $signature;
            }
        }
    }

    if (isset($xml->group_l10ns->rows->row)) {
        foreach ($xml->group_l10ns->rows->row as $row) {
            $insertdata = array();
            foreach ($row as $key => $value) {
                $insertdata[(string) $key] = (string) $value;
            }
            unset($insertdata['id']);
            // now translate any links
            if ($bTranslateLinksFields) {
                $insertdata['group_name'] = translateLinks('survey', $iOldSID, $iNewSID, $insertdata['group_name']);
                if (isset($insertdata['description'])) {
                    $insertdata['description'] = translateLinks('survey', $iOldSID, $iNewSID, $insertdata['description']);
                }
            }
            if (isset($aGIDReplacements[$insertdata['gid']])) {
                $insertdata['gid'] = $aGIDReplacements[$insertdata['gid']];
            } else {
                continue; //Skip invalid group ID
            }
            $oQuestionGroupL10n = new QuestionGroupL10n();
            $oQuestionGroupL10n->setAttributes($insertdata, false);
            $oQuestionGroupL10n->save();

            // Queue for deferred INSERTANS tag conversion (after all QIDs are mapped)
            if ($signature = getInsertansSignature('QuestionGroupL10n', $oQuestionGroupL10n)) {
                $pendingInsertansUpdates[] = $signature;
            }
        }
    }

    // Import questions table ===================================================================================

    // We have to run the question table data two times - first to find all main questions
    // then for subquestions (because we need to determine the new qids for the main questions first)

    /** @var Question[] */
    $importedQuestions = [];
    $results['questions'] = 0;
    if (isset($xml->questions)) {
        foreach ($xml->questions->rows->row as $row) {
            $insertdata = array();
            foreach ($row as $key => $value) {
                $insertdata[(string) $key] = (string) $value;
            }
            if (!isset($aGIDReplacements[$insertdata['gid']])) {
                // Skip questions with invalid group id
                continue;
            }
            if (!isset($insertdata['mandatory']) || trim($insertdata['mandatory']) == '') {
                $insertdata['mandatory'] = 'N';
            }
            $iOldSID = $insertdata['sid'];
            $insertdata['sid'] = $iNewSID;
            $insertdata['gid'] = $aGIDReplacements[$insertdata['gid']];
            $iOldQID = $insertdata['qid']; // save the old qid
            unset($insertdata['qid']);
            if (!isset($xml->question_l10ns->rows->row)) {
                if ($bTranslateLinksFields) {
                    $insertdata['question'] = translateLinks('survey', $iOldSID, $iNewSID, $insertdata['question']);
                    $insertdata['help'] = translateLinks('survey', $iOldSID, $iNewSID, $insertdata['help']);
                }
                $oQuestionL10n = new QuestionL10n();
                $oQuestionL10n->question = $insertdata['question'];
                $oQuestionL10n->help = $insertdata['help'];
                $oQuestionL10n->language = $insertdata['language'];
                unset($insertdata['question']);
                unset($insertdata['help']);
                unset($insertdata['language']);
            }

            // The group is added to an existing survey, so question codes must always be checked for uniqueness
            $oQuestion = new Question('import');
            $oQuestion->setAttributes($insertdata, false);

            if (!isset($aQIDReplacements[$iOldQID])) {
                // Try to fix question title for valid question code enforcement
                if (!$oQuestion->validate(array('title'))) {
                    $sOldTitle = $oQuestion->title;
                    $sNewTitle = preg_replace("/[^A-Za-z0-9]/", '', (string) $sOldTitle);
                    if (is_numeric(substr($sNewTitle, 0, 1))) {
                        $sNewTitle = 'q' . $sNewTitle;
                    }

                    $oQuestion->title = $sNewTitle;
                }

                $attempts = 0;
                // Try to fix question title for unique question code enforcement
                $index = 0;
                $rand = mt_rand(0, 1024);
                while (!$oQuestion->validate(array('title'))) {
                    $sNewTitle = 'r' . $rand . 'q' . $index;
                    $index++;
                    $oQuestion->title = $sNewTitle;
                    $attempts++;
                    if ($attempts > 10) {
                        throw new Exception(gT("Error") . ": Failed to resolve question code problems after 10 attempts.<br />");
                    }
                }
                if (!$oQuestion->save()) {
                    throw new Exception(gT("Error while saving: ") . print_r($oQuestion->errors, true));
                }
                if ($supportArchivedFields) {
                    $oldNewFieldRoots["{$iOldSID}X{$oldgid}X{$iOldQID}"] = "{$oQuestion->sid}X{$oQuestion->gid}X{$oQuestion->qid}";
                }
                $aQIDReplacements[$iOldQID] = $oQuestion->qid;
                $results['questions']++;
                $importedQuestions[$oQuestion->qid] = $oQuestion;
                $questionTypeMap[$oQuestion->qid] = $oQuestion->type;

                // Queue for deferred INSERTANS tag conversion (after all QIDs are mapped)
                if ($signature = getInsertansSignature('Question', $oQuestion)) {
                    $pendingInsertansUpdates[] = $signature;
                }
            }

            // If translate links is disabled, check for old links.
            // We only do it here if the XML doesn't have a question_l10ns section.
            if (!$bTranslateLinksFields && !isset($xml->question_l10ns->rows->row)) {
                if (checkOldLinks('survey', $iOldSID, $oQuestionL10n->question)) {
                    $results['importwarnings'][] = sprintf(gT("Question %s has outdated links."), CHtml::encode($oQuestion->title));
                }
                if (checkOldLinks('survey', $iOldSID, $oQuestionL10n->help)) {
                    $results['importwarnings'][] = sprintf(gT("Help text for question %s has outdated links."), CHtml::encode($oQuestion->title));
                }
            }

            if (isset($oQuestionL10n)) {
                $oQuestionL10n->qid = $aQIDReplacements[$iOldQID];
                $oQuestionL10n->save();

                // Queue for deferred INSERTANS tag conversion (after all QIDs are mapped)
                if ($signature = getInsertansSignature('QuestionL10n', $oQuestionL10n)) {
                    $pendingInsertansUpdates[] = $signature;
                }

                unset($oQuestionL10n);
            }
            // Set a warning if question title was updated
            if (isset($sNewTitle) && isset($sOldTitle)) {
                $results['importwarnings'][] = sprintf(gT("Question code %s was updated to %s."), CHtml::encode($sOldTitle), CHtml::encode($sNewTitle));
                $aQuestionCodeReplacements[$sOldTitle] = $sNewTitle;
                unset($sNewTitle);
                unset($sOldTitle);
            }
        }
    }

    $oldNewFieldRoots = sortByKeyLengthDescending($oldNewFieldRoots);

    $raids = [];
    handleLegacyRankingAnswers(
        $xml,
        $raids,
        $questionTypeMap,
        $iNewSID,
        $oldgid,
        $aQIDReplacements
    );

    // Import subquestions -------------------------------------------------------
    /** @var Question[] */
    $importedSubQuestions = [];
    if (isset($xml->subquestions)) {
        foreach ($xml->subquestions->rows->row as $row) {
            $insertdata = array();
            foreach ($row as $key => $value) {
                $insertdata[(string) $key] = (string) $value;
            }

            if ($insertdata['gid'] == 0) {
                continue;
            }
            if (!isset($insertdata['mandatory']) || trim($insertdata['mandatory']) == '') {
                $insertdata['mandatory'] = 'N';
            }
            $iOldSID = $insertdata['sid'];
            $insertdata['sid'] = $iNewSID;
            $insertdata['gid'] = $aGIDReplacements[(int) $insertdata['gid']];
            $iOldQID = (int) $insertdata['qid'];
            unset($insertdata['qid']); // save the old qid
            $insertdata['parent_qid'] = $aQIDReplacements[(int) $insertdata['parent_qid']]; // remap the parent_qid
            if (!isset($insertdata['help'])) {
                $insertdata['help'] = '';
            }            // now translate any links
            if (!isset($xml->question_l10ns->rows->row)) {
                if ($bTranslateLinksFields) {
                    $insertdata['question'] = translateLinks('survey', $iOldSID, $iNewSID, $insertdata['question']);
                    $insertdata['help'] = translateLinks('survey', $iOldSID, $iNewSID, $insertdata['help']);
                }
                $oQuestionL10n = new QuestionL10n();
                $oQuestionL10n->question = $insertdata['question'];
                $oQuestionL10n->help = $insertdata['help'];
                $oQuestionL10n->language = $insertdata['language'];
                unset($insertdata['question']);
                unset($insertdata['help']);
                unset($insertdata['language']);
            }
            if (!$bTranslateLinksFields) {
                $sScenario = 'archiveimport';
            } else {
                $sScenario = 'import';
            }

            convertRankingSubquestionType($insertdata, $importedQuestions);

            $oQuestion = new Question($sScenario);
            $oQuestion->setAttributes($insertdata, false);

            if (!isset($aQIDReplacements[$iOldQID])) {
                switchMSSQLIdentityInsert('questions', false);
                // Try to fix question title for valid question code enforcement
                if (!$oQuestion->validate(array('title'))) {
                    $sOldTitle = $oQuestion->title;
                    $sNewTitle = preg_replace("/[^A-Za-z0-9]/", '', (string) $sOldTitle);
                    if (is_numeric(substr($sNewTitle, 0, 1))) {
                        $sNewTitle = 'sq' . $sNewTitle;
                    }

                    $oQuestion->title = $sNewTitle;
                }

                $attempts = 0;
                // Try to fix question title for unique question code enforcement
                while (!$oQuestion->validate(array('title'))) {
                    if (!isset($index)) {
                        $index = 0;
                        $rand = mt_rand(0, 1024);
                    } else {
                        $index++;
                    }

                    $sNewTitle = 'r' . $rand . 'sq' . $index;
                    $oQuestion->title = $sNewTitle;
                    $attempts++;

                    if ($attempts > 10) {
                        throw new Exception(gT("Error") . ": Failed to resolve question code problems after 10 attempts.<br />");
                    }
                }
                if (!$oQuestion->save()) {
                    throw new Exception(gT("Error while saving: ") . print_r($oQuestion->errors, true));
                }
                $aQIDReplacements[$iOldQID] = $oQuestion->qid;
                $importedSubQuestions[$oQuestion->qid] = $oQuestion;
                $results['questions']++;

                // Queue for deferred INSERTANS tag conversion (after all QIDs are mapped)
                if ($signature = getInsertansSignature('Question', $oQuestion)) {
                    $pendingInsertansUpdates[] = $signature;
                }
            }

            // If translate links is disabled, check for old links.
            // We only do it here if the XML doesn't have a question_l10ns section.
            if (!$bTranslateLinksFields && !isset($xml->question_l10ns->rows->row)) {
                if (checkOldLinks('survey', $iOldSID, $oQuestionL10n->question)) {
                    $parentQuestion = $importedQuestions[$insertdata['parent_qid']];
                    $results['importwarnings'][] = sprintf(gT("Subquestion %s of question %s has outdated links."), CHtml::encode($oQuestion->title), CHtml::encode($parentQuestion->title));
                }
            }

            if (isset($oQuestionL10n)) {
                $oQuestionL10n->qid = $aQIDReplacements[$iOldQID];
                $oQuestionL10n->save();

                // Queue for deferred INSERTANS tag conversion (after all QIDs are mapped)
                if ($signature = getInsertansSignature('QuestionL10n', $oQuestionL10n)) {
                    $pendingInsertansUpdates[] = $signature;
                }

                unset($oQuestionL10n);
            }

            // Set a warning if question title was updated
            if (isset($sNewTitle) && isset($sOldTitle)) {
                $results['importwarnings'][] = sprintf(gT("Title of subquestion %s was updated to %s."), CHtml::encode($sOldTitle), CHtml::encode($sNewTitle)); // Maybe add the question title ?
                $aQuestionCodeReplacements[$sOldTitle] = $sNewTitle;
                unset($sNewTitle);
                unset($sOldTitle);
            }
        }
    }

    $newOldQidMapping = array_flip($aQIDReplacements);
    $allImportedQuestions = $importedQuestions + $importedSubQuestions;

    //  Import question_l10ns
    if (isset($xml->question_l10ns->rows->row)) {
        foreach ($xml->question_l10ns->rows->row as $row) {
            $insertdata = array();
            foreach ($row as $key => $value) {
                $insertdata[(string) $key] = (string) $value;
            }
            unset($insertdata['id']);
            // now translate any links
            if ($bTranslateLinksFields) {
                $insertdata['question'] = translateLinks('survey', $iOldSID, $iNewSID, $insertdata['question']);
                if (isset($insertdata['help'])) {
                    $insertdata['help'] = translateLinks('survey', $iOldSID, $iNewSID, $insertdata['help']);
                }
            }

            if (isset($aQIDReplacements[$insertdata['qid']])) {
                $insertdata['qid'] = $aQIDReplacements[$insertdata['qid']];
            } else {
                continue; //Skip invalid group ID
            }
            $oQuestionL10n = new QuestionL10n();
            $oQuestionL10n->setAttributes($insertdata, false);
            $oQuestionL10n->save();
            if ($signature = getInsertansSignature('QuestionL10n', $oQuestionL10n)) {
                $pendingInsertansUpdates[] = $signature;
            }
        }
    }

    // Import answers ------------------------------------------------------------
    if (isset($xml->answers)) {
        foreach ($xml->answers->rows->row as $row) {
            $insertdata = array();

            foreach ($row as $key => $value) {
                $insertdata[(string) $key] = (string) $value;
            }
            if (isset($xml->answer_l10ns->rows->row)) {
                $iOldAID = $insertdata['aid'];
                unset($insertdata['aid']);
            }
            if (!isset($aQIDReplacements[(int) $insertdata['qid']])) {
                continue;
            }

            $insertdata['qid'] = $aQIDReplacements[(int) $insertdata['qid']]; // remap the parent_qid

            if (isset($questionTypeMap[$insertdata['qid']]) && $questionTypeMap[$insertdata['qid']] == Question::QT_R_RANKING) {
                continue;
            }

            if (!isset($xml->answer_l10ns->rows->row)) {
                $oAnswerL10n = new AnswerL10n();
                $oAnswerL10n->answer = fixText(convertLegacyInsertans($insertdata['answer'], $allImportedQuestions, $newOldQidMapping), $allImportedQuestions, $oldNewFieldRoots);
                $oAnswerL10n->language = $insertdata['language'];
                unset($insertdata['answer']);
                unset($insertdata['language']);
            }

            $oAnswer = new Answer();
            $oAnswer->setAttributes($insertdata, false);
            if ($oAnswer->save() && isset($xml->answer_l10ns->rows->row)) {
                $aAIDReplacements[$iOldAID] = $oAnswer->aid;
            }
            $results['answers']++;
            if (isset($oAnswerL10n)) {
                $oAnswer = Answer::model()->findByAttributes(['qid' => $insertdata['qid'], 'code' => $insertdata['code'], 'scale_id' => $insertdata['scale_id']]);
                $oAnswerL10n->aid = $oAnswer->aid;
                $oAnswerL10n->save();
                unset($oAnswerL10n);
            }
        }
    }

    //  Import answer_l10ns
    if (isset($xml->answer_l10ns->rows->row)) {
        foreach ($xml->answer_l10ns->rows->row as $row) {
            $insertdata = array();
            foreach ($row as $key => $value) {
                $insertdata[(string) $key] = (string) $value;
            }
            unset($insertdata['id']);
            // now translate any links
            if (isset($aAIDReplacements[$insertdata['aid']])) {
                $insertdata['aid'] = $aAIDReplacements[$insertdata['aid']];
            } else {
                continue; //Skip invalid answer ID
            }

            if (isset($raids[$insertdata['aid']])) {
                continue;
            }

            $insertdata['answer'] = fixText(convertLegacyInsertans($insertdata['answer'], $allImportedQuestions, $newOldQidMapping), $allImportedQuestions, $oldNewFieldRoots);

            $oAnswerL10n = new AnswerL10n();
            $oAnswerL10n->setAttributes($insertdata, false);
            $oAnswerL10n->save();
        }
    }


    // Import questionattributes --------------------------------------------------------------
    if (isset($xml->question_attributes)) {
        // Only needed to copy the translatable attributes of files older than DB version 156 to each language
        $aAllAttributes = $iDBVersion < 156 ? QuestionAttribute::getAllAttributesSettings() : [];

        /** @var array<integer,array<string,mixed>> List of "answer order" related attributes, grouped by qid */
        $answerOrderAttributes = [];
        importQuestionThemeAttributes($xml, $aQIDReplacements, $aLanguagesSupported);
        foreach ($xml->question_attributes->rows->row as $row) {
            $insertdata = array();
            foreach ($row as $key => $value) {
                $insertdata[(string) $key] = (string) $value;
            }
            unset($insertdata['qaid']);
            if (!isset($aQIDReplacements[(int) $insertdata['qid']])) {
                // Skip questions with invalid group id
                continue;
            }
            $insertdata['qid'] = $aQIDReplacements[(int) $insertdata['qid']]; // remap the parent_qid

            // Skip translated attributes in languages not used by the survey
            if (!empty($insertdata['language']) && !in_array($insertdata['language'], $aLanguagesSupported)) {
                continue;
            }

            // The question theme was already set by importQuestionThemeAttributes()
            if ($insertdata['attribute'] == 'question_template') {
                continue;
            }

            // Keep "answer order" related attributes in an array to process later (because we need to combine two attributes)
            if (
                $insertdata['attribute'] == 'alphasort'
                || (
                    $insertdata['attribute'] == 'random_order'
                    && in_array($importedQuestions[$insertdata['qid']]->type, ['!', 'L', 'O', 'R'])
                )
            ) {
                $answerOrderAttributes[$insertdata['qid']][$insertdata['attribute']] = $insertdata['value'];
                continue;
            }

            // Sanitize and XSS filter the value like a model save does, but keep the faster direct insert
            $questionAttribute = new QuestionAttribute();
            $questionAttribute->setAttributes($insertdata, false);
            $questionAttribute->validate(['value']);
            $insertdata['value'] = $questionAttribute->value;

            if (
                $iDBVersion < 156 && isset($aAllAttributes[$insertdata['attribute']]['i18n']) &&
                $aAllAttributes[$insertdata['attribute']]['i18n']
            ) {
                foreach ($aLanguagesSupported as $sLanguage) {
                    $insertdata['language'] = $sLanguage;
                    App()->db->createCommand()->insert('{{question_attributes}}', $insertdata);
                }
            } else {
                App()->db->createCommand()->insert('{{question_attributes}}', $insertdata);
            }
            $results['question_attributes']++;
        }

        // Process "answer order" attributes
        foreach ($answerOrderAttributes as $importedQid => $questionAttributes) {
            if (!empty($questionAttributes['random_order'])) {
                $insertdata = [
                    'qid' => $importedQid,
                    'attribute' => 'answer_order',
                    'value' => 'random',
                ];
                App()->db->createCommand()->insert('{{question_attributes}}', $insertdata);
                $results['question_attributes']++;
                continue;
            }
            if (!empty($questionAttributes['alphasort'])) {
                $insertdata = [
                    'qid' => $importedQid,
                    'attribute' => 'answer_order',
                    'value' => 'alphabetical',
                ];
                App()->db->createCommand()->insert('{{question_attributes}}', $insertdata);
                $results['question_attributes']++;
            }
        }
    }

    convertLegacyMapQuestions($importedQuestions);

    // Import defaultvalues ------------------------------------------------------
    importDefaultValues($xml, $importlanguages, $aQIDReplacements, $results, $allImportedQuestions, $newOldQidMapping, $oldNewFieldRoots);
    // Batch process INSERTANS conversions to minimize database writes
    processPendingInsertansUpdates($pendingInsertansUpdates, $allImportedQuestions, $newOldQidMapping, $oldNewFieldRoots);
    savePendingInsertansUpdates($pendingInsertansUpdates);

    // Import conditions --------------------------------------------------------------
    if (isset($xml->conditions)) {
        foreach ($xml->conditions->rows->row as $row) {
            $insertdata = array();
            foreach ($row as $key => $value) {
                $insertdata[(string) $key] = (string) $value;
            }
            // replace the qid for the new one (if there is no new qid in the $aQIDReplacements array it mean that this condition is orphan -> error, skip this record)
            if (isset($aQIDReplacements[$insertdata['qid']])) {
                $insertdata['qid'] = $aQIDReplacements[$insertdata['qid']]; // remap the qid
            } else {
                // a problem with this answer record -> don't consider
                continue;
            }
            if (isset($aQIDReplacements[$insertdata['cqid']])) {
                $insertdata['cqid'] = $aQIDReplacements[$insertdata['cqid']]; // remap the qid
            } else {
                // a problem with this answer record -> don't consider
                continue;
            }

            $oldqidanscode = $insertdata["cfieldname"];

            unset($insertdata["cid"]);

            $newcfieldname = $oldqidanscode;

            $insertdata["cfieldname"] = $newcfieldname;
            if (trim((string) $insertdata["method"]) == '') {
                $insertdata["method"] = '==';
            }

            $insertdata['value'] = fixText(convertLegacyInsertans($insertdata['value'] ?? "", $allImportedQuestions, $newOldQidMapping), $allImportedQuestions, $oldNewFieldRoots);
            $insertdata['cfieldname'] = fixText($insertdata['cfieldname'] ?? "", $allImportedQuestions, $oldNewFieldRoots);

            // now translate any links
            Yii::app()->db->createCommand()->insert('{{conditions}}', $insertdata);
            $results['conditions']++;
        }
    }

    // Update question code references in custom conditions and relevance expressions
    // Restrict to the imported group so expressions/conditions in other groups of the target survey are left untouched.
    replaceExpressionCodes($iNewSID, $aQuestionCodeReplacements, array($newgid));
    replaceExpressionFieldnames($newgid, $aQIDReplacements);

    LimeExpressionManager::RevertUpgradeConditionsToRelevance($iNewSID);
    LimeExpressionManager::UpgradeConditionsToRelevance($iNewSID);

    if (count($aQuestionCodeReplacements)) {
        array_unshift(
            $results['importwarnings'],
            "<span class='warningtitle'>"
                . gT('Attention: Several question codes were updated. Please check these carefully as the update  may not be perfect with customized expressions.')
                . '</span>'
        );
    }

    $results['newgid'] = $newgid;
    $results['labelsets'] = 0;
    $results['labels'] = 0;

    return $results;
}

/**
 * This function imports a LimeSurvey .lsq question XML file
 *
 * Only the languages that the file and the target survey have in common are imported;
 * texts in any other language of the file are skipped.
 *
 * @param string $sFullFilePath The full filepath of the uploaded file
 * @param integer $iNewSID The new survey ID
 * @param integer $iNewGID The id of the question group the question is added to
 * @param bool[] $options Import options: 'autorename' to rename conflicting question codes,
 *                        'translinkfields' to translate links to the old survey (defaults to true if missing)
 * @param bool $supportArchivedFields whether we are looking for old fieldnames
 * @return array The import results, or an array with only 'fatalerror' set if the file is not a valid question file
 * @throws Exception
 */
function XMLImportQuestion($sFullFilePath, $iNewSID, $iNewGID, $options = array('autorename' => false, 'translinkfields' => true), $supportArchivedFields = true)
{
    $options['translinkfields'] = $options['translinkfields'] ?? true;
    $oSurvey = Survey::model()->findByPk($iNewSID);
    $sBaseLanguage = $oSurvey->language;
    $sXMLdata = file_get_contents($sFullFilePath);
    $xml = @simplexml_load_string($sXMLdata, 'SimpleXMLElement', LIBXML_NONET);
    if ($xml === false || $xml->LimeSurveyDocType != 'Question') {
        return ['fatalerror' => gT('This is not a valid LimeSurvey question structure XML file.')];
    }
    $iDBVersion = (int) $xml->DBVersion;
    $aQIDReplacements = array();
    $questionTypeMap = [];

    // This array will collect all records that need INSERTANS conversion
    $pendingInsertansUpdates = [];
    $oldNewFieldRoots = [];

    $results['defaultvalues'] = 0;
    $results['answers'] = 0;
    $results['question_attributes'] = 0;
    $results['subquestions'] = 0;

    $importlanguages = array();
    foreach ($xml->languages->language as $language) {
        $importlanguages[] = (string) $language;
    }

    if (!in_array($sBaseLanguage, $importlanguages)) {
        $results['fatalerror'] = gT("The languages of the imported question file must at least include the base language of this survey.");
        return $results;
    }

    // Import questions table ===================================================================================

    // We have to run the question table data two times - first to find all main questions
    // then for subquestions (because we need to determine the new qids for the main questions first)

    $query = "SELECT MAX(question_order) AS maxqo FROM {{questions}} WHERE sid=$iNewSID AND gid=$iNewGID";
    $res = Yii::app()->db->createCommand($query)->query();
    $resrow = $res->read();
    $newquestionorder = $resrow['maxqo'] + 1;
    if (is_null($newquestionorder)) {
        $newquestionorder = 0;
    } else {
        $newquestionorder++;
    }


    // Only import the languages that the file and the survey have in common
    $aLanguagesSupported = array_values(array_intersect($importlanguages, $oSurvey->allLanguages));

    $importedQuestions = array();

    foreach ($xml->questions->rows->row as $row) {
        $insertdata = array();
        foreach ($row as $key => $value) {
            $insertdata[(string) $key] = (string) $value;
        }

        $iOldSID = $insertdata['sid'];
        $iOldGID = $insertdata['gid'];
        $insertdata['sid'] = $iNewSID;
        $insertdata['gid'] = $iNewGID;
        $insertdata['question_order'] = $newquestionorder;
        $iOldQID = (int)$insertdata['qid']; // save the old qid
        unset($insertdata['qid']);

        // now translate any links
        if (!isset($xml->question_l10ns->rows->row)) {
            if (in_array($insertdata['language'] ?? null, $aLanguagesSupported)) {
                if ($options['translinkfields']) {
                    $insertdata['question'] = translateLinks('survey', $iOldSID, $iNewSID, $insertdata['question']);
                    $insertdata['help'] = translateLinks('survey', $iOldSID, $iNewSID, $insertdata['help']);
                }
                // @todo Should only be executed based on dbversion of the file, otherwise this and possible in new format could be imported at the same time
                $oQuestionL10n = new QuestionL10n();
                $oQuestionL10n->question = $insertdata['question'];
                $oQuestionL10n->help = $insertdata['help'];
                $oQuestionL10n->language = $insertdata['language'];
            }
            unset($insertdata['question']);
            unset($insertdata['help']);
            unset($insertdata['language']);
        }

        $oQuestion = new Question('import');
        $oQuestion->setAttributes($insertdata, false);

        if (!isset($aQIDReplacements[$iOldQID])) {
            if (!$oQuestion->validate(array('title')) && $options['autorename']) {
                if (isset($sNewTitle)) {
                    $oQuestion->title = $sNewTitle;
                } else {
                    $sOldTitle = $oQuestion->title;
                    $oQuestion->title = $sNewTitle = $oQuestion->getNewTitle();
                    if (!$sNewTitle) {
                        $results['fatalerror'] = CHtml::errorSummary(
                            $oQuestion,
                            gT("The question could not be imported for the following reasons:")
                        );
                        return $results;
                    }
                    $results['importwarnings'][] = sprintf(
                        gT("Question code %s was updated to %s."),
                        CHtml::encode($sOldTitle),
                        CHtml::encode($sNewTitle)
                    );
                    unset($sNewTitle);
                    unset($sOldTitle);
                }
            }
            if (isset($insertdata['qid'])) {
                switchMSSQLIdentityInsert('questions', true);
            }

            if (!$oQuestion->save()) {
                $results['fatalerror'] = CHtml::errorSummary(
                    $oQuestion,
                    gT("The question could not be imported for the following reasons:")
                );
                return $results;
            }
            if ($supportArchivedFields) {
                $oldNewFieldRoots["{$iOldSID}X{$iOldGID}X{$iOldQID}"] = "{$oQuestion->sid}X{$oQuestion->gid}X{$oQuestion->qid}";
            }
            switchMSSQLIdentityInsert('questions', false);
            $aQIDReplacements[$iOldQID] = $oQuestion->qid;
            $importedQuestions[$oQuestion->qid] = $oQuestion;
            $newqid = $oQuestion->qid;

            // Queue for deferred INSERTANS tag conversion (after all QIDs are mapped)
            if ($signature = getInsertansSignature('Question', $oQuestion)) {
                $pendingInsertansUpdates[] = $signature;
            }

            $questionTypeMap[$oQuestion->qid] = $oQuestion->type;
        }

        $results['questions'] = isset($results['questions']) ? $results['questions'] + 1 : 1;

        if (isset($oQuestionL10n)) {
            $oQuestionL10n->qid = $aQIDReplacements[$iOldQID];
            $oQuestionL10n->save();

            // Queue for deferred INSERTANS tag conversion (after all QIDs are mapped)
            if ($signature = getInsertansSignature('QuestionL10n', $oQuestionL10n)) {
                $pendingInsertansUpdates[] = $signature;
            }

            unset($oQuestionL10n);
        }
    }

    $raids = [];
    handleLegacyRankingAnswers(
        $xml,
        $raids,
        $questionTypeMap,
        $iNewSID,
        $iNewGID,
        $aQIDReplacements
    );

    // Import subquestions -------------------------------------------------------
    $importedSubQuestions = array();

    if (isset($xml->subquestions)) {
        foreach ($xml->subquestions->rows->row as $row) {
            $insertdata = array();
            foreach ($row as $key => $value) {
                $insertdata[(string) $key] = (string) $value;
            }

            if (!isset($xml->question_l10ns->rows->row)) {
                if (!in_array($insertdata['language'] ?? null, $aLanguagesSupported)) {
                    continue;
                }
            }
            if ($insertdata['gid'] == 0) {
                continue;
            }
            if (!isset($insertdata['mandatory']) || trim($insertdata['mandatory']) == '') {
                $insertdata['mandatory'] = 'N';
            }
            $iOldSID = $insertdata['sid'];
            $insertdata['sid'] = $iNewSID;
            $insertdata['gid'] = $iNewGID;
            $iOldQID = (int)$insertdata['qid'];
            unset($insertdata['qid']); // save the old qid
            $insertdata['parent_qid'] = $aQIDReplacements[(int) $insertdata['parent_qid']]; // remap the parent_qid
            if (!isset($insertdata['help'])) {
                $insertdata['help'] = '';
            }            // now translate any links
            if (!isset($xml->question_l10ns->rows->row)) { //when does subquestions are stored in xml file in tag "question_l10ns"?
                if ($options['translinkfields']) {
                    $insertdata['question'] = translateLinks('survey', $iOldSID, $iNewSID, $insertdata['question']);
                    $insertdata['help'] = translateLinks('survey', $iOldSID, $iNewSID, $insertdata['help']);
                }
                $oQuestionL10n = new QuestionL10n();
                $oQuestionL10n->question = $insertdata['question'];
                $oQuestionL10n->help = $insertdata['help'];
                $oQuestionL10n->language = $insertdata['language'];
                unset($insertdata['question']);
                unset($insertdata['help']);
                unset($insertdata['language']);
            } elseif (isset($insertdata['question']) && in_array($insertdata['language'] ?? null, $aLanguagesSupported)) {
                $oQuestionL10n = new QuestionL10n();
                $oQuestionL10n->question = $insertdata['question'];
                $oQuestionL10n->help = $insertdata['help'];
                $oQuestionL10n->language = $insertdata['language'];
            }
            if (!$options['autorename']) {
                $sScenario = 'archiveimport';
            } else {
                $sScenario = 'import';
            }

            convertRankingSubquestionType($insertdata, $importedQuestions);

            $oQuestion = new Question($sScenario);
            $oQuestion->setAttributes($insertdata, false);

            if (!isset($aQIDReplacements[$iOldQID])) {
                // Try to fix question title for valid question code enforcement
                if (!$oQuestion->validate(array('title'))) {
                    $sOldTitle = $oQuestion->title;
                    $sNewTitle = preg_replace("/[^A-Za-z0-9]/", '', (string) $sOldTitle);
                    if (is_numeric(substr($sNewTitle, 0, 1))) {
                        $sNewTitle = 'sq' . $sNewTitle;
                    }

                    $oQuestion->title = $sNewTitle;
                }

                $attempts = 0;
                // Try to fix question title for unique question code enforcement
                while (!$oQuestion->validate(array('title'))) {
                    if (!isset($index)) {
                        $index = 0;
                        $rand = mt_rand(0, 1024);
                    } else {
                        $index++;
                    }

                    $sNewTitle = 'r' . $rand . 'sq' . $index;
                    $oQuestion->title = $sNewTitle;
                    $attempts++;

                    if ($attempts > 10) {
                        throw new Exception(gT("Error") . ": Failed to resolve question code problems after 10 attempts.<br />");
                    }
                }
                if (!$oQuestion->save()) {
                    throw new Exception(gT("Error while saving: ") . print_r($oQuestion->errors, true));
                }

                $aQIDReplacements[$iOldQID] = $oQuestion->qid;
                $importedSubQuestions[$oQuestion->qid] = $oQuestion;
                $results['questions']++;

                // Queue for deferred INSERTANS tag conversion (after all QIDs are mapped)
                if ($signature = getInsertansSignature('Question', $oQuestion)) {
                    $pendingInsertansUpdates[] = $signature;
                }
            }

            // If translate links is disabled, check for old links.
            // We only do it here if the XML doesn't have a question_l10ns section.
            if (!$options['translinkfields'] && !isset($xml->question_l10ns->rows->row)) {
                if (checkOldLinks('survey', $iOldSID, $oQuestionL10n->question)) {
                    $results['importwarnings'][] = sprintf(gT("Subquestion %s has outdated links."), CHtml::encode($oQuestion->title));
                }
            }

            if (isset($oQuestionL10n)) {
                $oQuestionL10n->qid = $aQIDReplacements[$iOldQID];
                $oQuestionL10n->save();

                // Queue for deferred INSERTANS tag conversion (after all QIDs are mapped)
                if ($signature = getInsertansSignature('QuestionL10n', $oQuestionL10n)) {
                    $pendingInsertansUpdates[] = $signature;
                }

                unset($oQuestionL10n);
            }

            // Set a warning if question title was updated
            if (isset($sNewTitle) && isset($sOldTitle)) {
                $results['importwarnings'][] = sprintf(gT("Title of subquestion %s was updated to %s."), CHtml::encode($sOldTitle), CHtml::encode($sNewTitle)); // Maybe add the question title ?
                $aQuestionCodeReplacements[$sOldTitle] = $sNewTitle;
                unset($sNewTitle);
                unset($sOldTitle);
            }
        }
    }

    $newOldQidMapping = array_flip($aQIDReplacements);
    $allImportedQuestions = $importedQuestions + $importedSubQuestions;

    //  Import question_l10ns
    if (isset($xml->question_l10ns->rows->row)) {
        foreach ($xml->question_l10ns->rows->row as $row) {
            $insertdata = array();
            foreach ($row as $key => $value) {
                $insertdata[(string) $key] = (string) $value;
            }
            unset($insertdata['id']);
            // now translate any links
            if ($options['translinkfields']) {
                $insertdata['question'] = translateLinks('survey', $iOldSID, $iNewSID, $insertdata['question']);
                if (isset($insertdata['help'])) {
                    $insertdata['help'] = translateLinks('survey', $iOldSID, $iNewSID, $insertdata['help']);
                }
            }
            if (isset($aQIDReplacements[$insertdata['qid']])) {
                $insertdata['qid'] = $aQIDReplacements[$insertdata['qid']];
            } else {
                continue; //Skip invalid question ID
            }
            if (!in_array($insertdata['language'] ?? null, $aLanguagesSupported)) {
                continue; // Skip languages not used by the survey
            }
            $oQuestionL10n = new QuestionL10n();
            $oQuestionL10n->setAttributes($insertdata, false);
            $oQuestionL10n->save();

            // Queue for deferred INSERTANS tag conversion (after all QIDs are mapped)
            if ($signature = getInsertansSignature('QuestionL10n', $oQuestionL10n)) {
                $pendingInsertansUpdates[] = $signature;
            }
        }
    }

    // Import answers ------------------------------------------------------------
    if (isset($xml->answers)) {
        foreach ($xml->answers->rows->row as $row) {
            $insertdata = array();

            foreach ($row as $key => $value) {
                $insertdata[(string) $key] = (string) $value;
            }
            if (isset($xml->answer_l10ns->rows->row)) {
                $iOldAID = $insertdata['aid'];
                unset($insertdata['aid']);
            }
            if (!isset($aQIDReplacements[(int) $insertdata['qid']])) {
                continue;
            }

            $insertdata['qid'] = $aQIDReplacements[(int) $insertdata['qid']]; // remap the parent_qid

            if (isset($questionTypeMap[$insertdata['qid']]) && $questionTypeMap[$insertdata['qid']] == Question::QT_R_RANKING) {
                continue;
            }

            if (!isset($xml->answer_l10ns->rows->row)) {
                // now translate any links
                if (!in_array($insertdata['language'] ?? null, $aLanguagesSupported)) {
                    continue;
                }
                if ($options['translinkfields']) {
                    $insertdata['answer'] = translateLinks('survey', $iOldSID, $iNewSID, $insertdata['answer']);
                }
                $oAnswerL10n = new AnswerL10n();
                $oAnswerL10n->answer = fixText(convertLegacyInsertans($insertdata['answer'] ?? "", $allImportedQuestions, $newOldQidMapping), $allImportedQuestions, $oldNewFieldRoots);
                $oAnswerL10n->language = $insertdata['language'];
                unset($insertdata['answer']);
                unset($insertdata['language']);
            }

            $oAnswer = new Answer();
            $oAnswer->setAttributes($insertdata, false);
            if ($oAnswer->save() && isset($xml->answer_l10ns->rows->row)) {
                $aAIDReplacements[$iOldAID] = $oAnswer->aid;
            }

            // If translate links is disabled, check for old links.
            // We only do it here if the XML doesn't have a answer_l10ns section.
            if (!$options['translinkfields'] && !isset($xml->answer_l10ns->rows->row)) {
                if (checkOldLinks('survey', $iOldSID, $oAnswerL10n->answer)) {
                    $results['importwarnings'][] = sprintf(gT("Answer option %s has outdated links."), CHtml::encode($insertdata['code']));
                }
            }

            $results['answers']++;
            if (isset($oAnswerL10n)) {
                $oAnswer = Answer::model()->findByAttributes(
                    [
                        'qid' => $insertdata['qid'],
                        'code' => $insertdata['code'],
                        'scale_id' => $insertdata['scale_id']
                    ]
                );
                $oAnswerL10n->aid = $oAnswer->aid;
                $oAnswerL10n->save();
                unset($oAnswerL10n);
            }
        }
    }

    //  Import answer_l10ns
    if (isset($xml->answer_l10ns->rows->row)) {
        foreach ($xml->answer_l10ns->rows->row as $row) {
            $insertdata = array();
            foreach ($row as $key => $value) {
                $insertdata[(string) $key] = (string) $value;
            }
            unset($insertdata['id']);
            // now translate any links
            if ($options['translinkfields']) {
                $insertdata['answer'] = translateLinks('survey', $iOldSID, $iNewSID, $insertdata['answer']);
            }
            if (isset($aAIDReplacements[$insertdata['aid']])) {
                $insertdata['aid'] = $aAIDReplacements[$insertdata['aid']];
            } else {
                continue; //Skip invalid answer ID
            }

            if (isset($raids[$insertdata['aid']])) {
                continue;
            }

            if (!in_array($insertdata['language'] ?? null, $aLanguagesSupported)) {
                continue; // Skip languages not used by the survey
            }

            $insertdata['answer'] = fixText(convertLegacyInsertans($insertdata['answer'] ?? "", $allImportedQuestions, $newOldQidMapping), $allImportedQuestions, $oldNewFieldRoots);

            $oAnswerL10n = new AnswerL10n();
            $oAnswerL10n->setAttributes($insertdata, false);
            $oAnswerL10n->save();

            // If translate links is disabled, check for old links.
            if (!$options['translinkfields']) {
                if (checkOldLinks('survey', $iOldSID, $oAnswerL10n->answer)) {
                    $results['importwarnings'][] = sprintf(gT("Answer option %s has outdated links."), CHtml::encode($insertdata['code']));
                }
            }
        }
    }

    // Batch process INSERTANS conversions to minimize database writes
    processPendingInsertansUpdates($pendingInsertansUpdates, $allImportedQuestions, $newOldQidMapping, $oldNewFieldRoots);
    savePendingInsertansUpdates($pendingInsertansUpdates);

    // Import questionattributes --------------------------------------------------------------
    if (isset($xml->question_attributes)) {
        // Only needed to copy the translatable attributes of files older than DB version 156 to each language
        $aAllAttributes = $iDBVersion < 156 ? QuestionAttribute::getAllAttributesSettings() : [];
        /** @var array<string,mixed> List of "answer order" related attributes */
        $answerOrderAttributes = [];
        importQuestionThemeAttributes($xml, $aQIDReplacements, $aLanguagesSupported);
        foreach ($xml->question_attributes->rows->row as $row) {
            $insertdata = array();
            foreach ($row as $key => $value) {
                $insertdata[(string) $key] = (string) $value;
            }
            unset($insertdata['qaid']);
            if (isset($aQIDReplacements[$insertdata['qid']])) {
                $insertdata['qid'] = $aQIDReplacements[(int) $insertdata['qid']]; // remap the parent_qid
            } else {
                // Attribute of a question that is not part of this import: skip it, it must not be set on an existing question
                continue;
            }

            // Skip translated attributes in languages not used by the survey
            if (!empty($insertdata['language']) && !in_array($insertdata['language'], $aLanguagesSupported)) {
                continue;
            }

            // The question theme was already set by importQuestionThemeAttributes()
            if ($insertdata['attribute'] == 'question_template') {
                continue;
            }

            // Keep "answer order" related attributes in an array to process later (because we need to combine two attributes)
            if (
                $insertdata['attribute'] == 'alphasort'
                || (
                    $insertdata['attribute'] == 'random_order'
                    && in_array($oQuestion->type, ['!', 'L', 'O', 'R'])
                )
            ) {
                $answerOrderAttributes[$insertdata['attribute']] = $insertdata['value'];
                continue;
            }

            if (
                $iDBVersion < 156 &&
                isset($aAllAttributes[$insertdata['attribute']]['i18n']) &&
                $aAllAttributes[$insertdata['attribute']]['i18n']
            ) {
                foreach ($aLanguagesSupported as $sLanguage) {
                    $insertdata['language'] = $sLanguage;
                    $attributes = new QuestionAttribute();
                    foreach ($insertdata as $k => $v) {
                        $attributes->$k = $v;
                    }

                    $attributes->save();
                }
            } else {
                $attributes = new QuestionAttribute();
                foreach ($insertdata as $k => $v) {
                    $attributes->$k = $v;
                }

                $attributes->save();
            }
            checkWrongQuestionAttributes($insertdata['qid']);
            $results['question_attributes']++;
        }
    }

    // Process "answer order" attributes
    if (!empty($answerOrderAttributes['random_order'])) {
        $insertdata = [
            'qid' => $newqid,
            'attribute' => 'answer_order',
            'value' => 'random',
        ];
        App()->db->createCommand()->insert('{{question_attributes}}', $insertdata);
        $results['question_attributes']++;
    } elseif (!empty($answerOrderAttributes['alphasort'])) {
        $insertdata = [
            'qid' => $newqid,
            'attribute' => 'answer_order',
            'value' => 'alphabetical',
        ];
        App()->db->createCommand()->insert('{{question_attributes}}', $insertdata);
        $results['question_attributes']++;
    }

    convertLegacyMapQuestions($importedQuestions);

    // Import defaultvalues ------------------------------------------------------
    importDefaultValues($xml, $aLanguagesSupported, $aQIDReplacements, $results, $allImportedQuestions, $newOldQidMapping, $oldNewFieldRoots);

    LimeExpressionManager::SetDirtyFlag(); // so refreshes syntax highlighting

    $results['newqid'] = $newqid;
    $results['questions'] = 1;
    $results['labelsets'] = 0;
    $results['labels'] = 0;
    return $results;
}

/**
 * Imports one or more label sets from a LimeSurvey label set XML file (.lsl).
 * Damaged entries and entries that cannot be saved are skipped and reported as warnings, the other entries are imported.
 *
 * @param string $sFullFilePath Full path of the uploaded .lsl file
 * @param array $options Import options, 'checkforduplicates' => 'on'|'off'
 * @return array Counts of imported label sets and labels plus warnings, or 'fatalerror' if the file is not a valid label set file
 */
function XMLImportLabelsets($sFullFilePath, $options)
{
    $xml = loadXMLImportFile($sFullFilePath, $aXMLErrors);
    $sInvalidFileError = gT("This is not a valid LimeSurvey label set structure XML file.");
    if ($xml === null || $xml->LimeSurveyDocType != 'Label set') {
        return ['fatalerror' => getInvalidXMLImportFileError($sInvalidFileError, $aXMLErrors)];
    }
    $aLSIDReplacements = $aLIDReplacements = $results = [];
    $results['labelsets'] = 0;
    $results['labels'] = 0;
    $results['warnings'] = array();
    $aImportedLabelSetIDs = array();
    $aLabelSetRows = getXMLImportRowList($sFullFilePath, 'labelsets', $results['warnings'], '', $iDamagedRows);
    if ($aXMLErrors && empty($aLabelSetRows)) {
        // Nothing can be imported from the damaged file
        return ['fatalerror' => getInvalidXMLImportFileError($sInvalidFileError, $aXMLErrors)];
    }
    $aLabelRows = getXMLImportRowList($sFullFilePath, 'labels', $results['warnings'], '', $iDamagedLabels);
    // Files of LimeSurvey versions before 4 have the label texts in the labels table
    $bHasLabelL10ns = isset($xml->label_l10ns->rows->row);
    $aLabelL10nRows = getXMLImportRowList($sFullFilePath, 'label_l10ns', $results['warnings'], '', $iDamagedLabelL10ns);
    $iDamagedRows += $iDamagedLabels + $iDamagedLabelL10ns;
    $sNotSaved = gT("This entry could not be saved and was skipped.");

    // Import label sets table ===================================================================================
    foreach ($aLabelSetRows as [$iLine, $row]) {
        $insertdata = array();
        foreach ($row as $key => $value) {
            $insertdata[(string) $key] = (string) $value;
        }
        $iOldLabelSetID = $insertdata['lid'] ?? null;
        unset($insertdata['lid']); // save the old qid

        // Insert the new question
        $arLabelset = new LabelSet();
        $arLabelset->setAttributes($insertdata);
        $arLabelset->setAttribute('owner_id', App()->user->getId());
        if (!$arLabelset->save()) {
            $results['warnings'][] = formatXMLImportWarning('', $iLine, $sNotSaved);
            continue;
        }
        $aLSIDReplacements[$iOldLabelSetID] = $arLabelset->lid; // add old and new lsid to the mapping array
        $results['labelsets']++;
        $aImportedLabelSetIDs[] = $arLabelset->lid;
    }

    // Import labels table ===================================================================================
    foreach ($aLabelRows as [$iLine, $row]) {
        $insertdata = [];
        $insertdataLS = [];
        foreach ($row as $key => $value) {
            $insertdata[(string) $key] = (string) $value;
        }
        if (!isset($aLSIDReplacements[$insertdata['lid'] ?? ''])) {
            // The label set of the label is missing or was not saved
            $results['warnings'][] = formatXMLImportWarning('', $iLine, $sNotSaved);
            continue;
        }
        $insertdata['lid'] = $aLSIDReplacements[$insertdata['lid']];
        if (!$bHasLabelL10ns) {
            $insertdataLS['title'] = $insertdata['title'] ?? '';
            $insertdataLS['language'] = $insertdata['language'] ?? '';
            unset($insertdata['title']);
            unset($insertdata['language']);
        } else {
            $iOldLabelID = $insertdata['id'] ?? null;
        }
        unset($insertdata['id']);

        if (!$bHasLabelL10ns) {
            $findLabel = Label::model()->findByAttributes($insertdata);
            if (empty($findLabel)) {
                $arLabel = new Label();
                $arLabel->setAttributes($insertdata);
                $bSaved = $arLabel->save();
                $insertdataLS['label_id'] = $arLabel->id;
            } else {
                $bSaved = true;
                $insertdataLS['label_id'] = $findLabel->id;
            }
            if ($bSaved) {
                $arLabelL10n = new LabelL10n();
                $arLabelL10n->setAttributes($insertdataLS);
                $bSaved = $arLabelL10n->save();
            }
        } else {
            $arLabel = new Label();
            $arLabel->setAttributes($insertdata);
            $bSaved = $arLabel->save();
            $aLIDReplacements[$iOldLabelID] = $arLabel->id;
        }
        if (!$bSaved) {
            $results['warnings'][] = formatXMLImportWarning('', $iLine, $sNotSaved);
            continue;
        }

        $results['labels']++;
    }

    // Import label_l10ns table ===================================================================================
    foreach ($aLabelL10nRows as [$iLine, $row]) {
        $insertdata = [];
        foreach ($row as $key => $value) {
            $insertdata[(string) $key] = (string) $value;
        }
        $insertdata['label_id'] = $aLIDReplacements[$insertdata['label_id'] ?? ''] ?? null;
        $arLabelL10n = new LabelL10n();
        $arLabelL10n->setAttributes($insertdata);
        if ($insertdata['label_id'] === null || !$arLabelL10n->save()) {
            // The label of the text is missing or was not saved, or the text is invalid
            $results['warnings'][] = formatXMLImportWarning('', $iLine, $sNotSaved);
        }
    }
    if ($iDamagedRows === 0) {
        // The damage is outside the entries
        $results['warnings'] = array_merge($results['warnings'], getXMLImportDamageWarnings($aXMLErrors));
    }

    //CHECK FOR DUPLICATE LABELSETS

    if ($options['checkforduplicates'] == 'on') {
        $aLabelSetCheckSums = buildLabelSetCheckSumArray();
        $aCounts = array_count_values($aLabelSetCheckSums);
        foreach ($aImportedLabelSetIDs as $iLabelSetID) {
            if ($aCounts[$aLabelSetCheckSums[$iLabelSetID]] > 1) {
                LabelSet::model()->deleteLabelSet($iLabelSetID);
            }
        }

        //END CHECK FOR DUPLICATES
    }
    return $results;
}

/**
 * Loads a LimeSurvey XML data file (label sets, participants, timings) in libxml recover mode.
 * libxml then reads past damaged parts instead of stopping at the first error, so the document type and the
 * other data outside the rows can still be read. Use readXMLImportRows() for the rows.
 *
 * @param string $sFullFilePath Full path of the file
 * @param array<int, string>|null $aXMLErrors Gets the first XML error message of each line with errors, by line
 * @return SimpleXMLElement|null The document, or null if nothing could be read
 */
function loadXMLImportFile($sFullFilePath, &$aXMLErrors)
{
    $aXMLErrors = [];
    $sXMLdata = (string) file_get_contents($sFullFilePath);
    if ($sXMLdata === '') {
        return null;
    }
    $bPreviousUseInternalErrors = libxml_use_internal_errors(true);
    libxml_clear_errors();
    try {
        $oDocument = new DOMDocument();
        $oDocument->recover = true;
        $bParsed = $oDocument->loadXML($sXMLdata, LIBXML_NONET | LIBXML_BIGLINES);
        $aXMLErrors = getXMLImportErrors();
    } finally {
        libxml_clear_errors();
        libxml_use_internal_errors($bPreviousUseInternalErrors);
    }
    if (!$bParsed || $oDocument->documentElement === null) {
        return null;
    }
    return simplexml_import_dom($oDocument);
}

/**
 * Reads a LimeSurvey XML data file once as a stream, without keeping it in memory, and returns its XML errors.
 * Use it for files that can be too big to load at once, like response files.
 *
 * @param string $sFullFilePath Full path of the file
 * @param string|null $sDocType Gets the document type (LimeSurveyDocType), or null if it could not be read
 * @return array<int, string> The first XML error message of each line with errors, by line. Reading stops at the first fatal error.
 */
function checkXMLImportFile($sFullFilePath, &$sDocType)
{
    $sDocType = null;
    $bPreviousUseInternalErrors = libxml_use_internal_errors(true);
    libxml_clear_errors();
    try {
        $oReader = new XMLReader();
        if ($oReader->open($sFullFilePath, null, LIBXML_NONET | LIBXML_BIGLINES)) {
            while ($oReader->read()) {
                if ($sDocType === null && $oReader->nodeType === XMLReader::ELEMENT && $oReader->name === 'LimeSurveyDocType') {
                    $sDocType = $oReader->readString();
                }
            }
            $oReader->close();
        }
        $aXMLErrors = getXMLImportErrors();
    } finally {
        libxml_clear_errors();
        libxml_use_internal_errors($bPreviousUseInternalErrors);
    }
    if (empty($aXMLErrors) && $sDocType === null && filesize($sFullFilePath) === 0) {
        $aXMLErrors[1] = 'Document is empty';
    }
    return $aXMLErrors;
}

/**
 * Returns the errors that libxml collected while internal errors are used, without clearing them.
 *
 * @return array<int, string> The first error message of each line with errors, by line
 */
function getXMLImportErrors()
{
    $aXMLErrors = [];
    foreach (libxml_get_errors() as $oError) {
        if ($oError->level >= LIBXML_ERR_ERROR && !isset($aXMLErrors[$oError->line])) {
            $aXMLErrors[$oError->line] = trim($oError->message);
        }
    }
    ksort($aXMLErrors);
    return $aXMLErrors;
}

/**
 * Reads the rows of a table of a LimeSurvey XML data file one by one, as a stream.
 *
 * Each row is cut out of the file text and parsed on its own, so a damaged row is skipped while the rows before
 * and after it are still read, also when all rows are on one line as in response files. A row is damaged if it
 * is not well-formed XML, if it has no end tag before the next row or the end of the table, or if only its end
 * tag was found. CDATA sections are skipped while looking for the row tags.
 *
 * @param string $sFullFilePath Full path of the file
 * @param string $sTable Table element name, e.g. 'responses'
 * @param string[] $aWarnings Gets a warning for each damaged row
 * @param string $sFileName File name shown in the warnings, empty to show only the line
 * @return Generator<int, SimpleXMLElement, mixed, int> The intact rows in file order, keyed by their line in the file (several rows can have the same line). Returns the number of damaged rows.
 */
function readXMLImportRows($sFullFilePath, $sTable, array &$aWarnings, $sFileName = '')
{
    $rFile = fopen($sFullFilePath, 'rb');
    if ($rFile === false) {
        return 0;
    }
    $sPattern = '/<!\[CDATA\[|<(\/?)(rows?|' . preg_quote($sTable, '/') . ')>/';
    $sBuffer = '';
    $iPos = 0; // Where the search for the next tag continues
    $iSegment = 0; // Start of the current row, or end of the previous row
    $aLine = [1, 0]; // Line in the file of a position in the buffer
    $iDamagedRows = 0;
    $bInTable = $bInRows = $bInRow = false;
    try {
        while (true) {
            if ($iSegment > 1048576) {
                // Forget the text before the current row
                getXMLImportBufferLine($sBuffer, $iSegment, $aLine);
                $sBuffer = substr($sBuffer, $iSegment);
                $iPos -= $iSegment;
                $aLine[1] = 0;
                $iSegment = 0;
            }
            if (!preg_match($sPattern, $sBuffer, $aMatch, PREG_OFFSET_CAPTURE, $iPos)) {
                // A tag can be cut at the end of the buffer
                $iPos = max($iPos, strlen($sBuffer) - strlen($sTable) - 3);
                if (!readXMLImportFilePart($rFile, $sBuffer)) {
                    $iTableEnd = strlen($sBuffer);
                    break;
                }
                continue;
            }
            $iTag = $aMatch[0][1];
            $iPos = $iTag + strlen($aMatch[0][0]);
            if (!isset($aMatch[2])) {
                // CDATA: skip its content, it can contain anything
                $iSearch = $iPos;
                while (($iCDataEnd = strpos($sBuffer, ']]>', $iSearch)) === false) {
                    $iSearch = max($iSearch, strlen($sBuffer) - 2);
                    if (!readXMLImportFilePart($rFile, $sBuffer)) {
                        $iTableEnd = strlen($sBuffer);
                        break 2;
                    }
                }
                $iPos = $iCDataEnd + 3;
                continue;
            }
            $bEndTag = $aMatch[1][0] === '/';
            $sTag = $aMatch[2][0];
            if (!$bInTable) {
                $bInTable = ($sTag === $sTable && !$bEndTag);
                $iSegment = $iPos;
                continue;
            }
            if ($sTag === 'rows' && !$bEndTag && !$bInRows) {
                $bInRows = true;
                $iSegment = $iPos;
                continue;
            }
            if ($sTag !== 'row') {
                // End of the rows or of the table, or the next table if they are damaged
                $iTableEnd = $iTag;
                break;
            }
            if (!$bEndTag) {
                if ($bInRow) {
                    // The previous row has no end tag
                    getXMLImportBufferRow($sBuffer, $iSegment, $iTag, $aLine, $aWarnings, $sFileName, $iDamagedRows);
                }
                $bInRow = true;
                $iSegment = $iTag;
                continue;
            }
            // An end tag: the row, or without a start tag the damaged text since the previous row
            [$iRowLine, $oRow] = getXMLImportBufferRow($sBuffer, $iSegment, $iPos, $aLine, $aWarnings, $sFileName, $iDamagedRows);
            $bInRow = false;
            $iSegment = $iPos;
            if ($oRow !== null) {
                yield $iRowLine => $oRow;
            }
        }
        if ($bInRow) {
            // The last row has no end tag
            getXMLImportBufferRow($sBuffer, $iSegment, $iTableEnd, $aLine, $aWarnings, $sFileName, $iDamagedRows);
        }
    } finally {
        fclose($rFile);
    }
    return $iDamagedRows;
}

/**
 * Adds the next part of a file to a buffer, for readXMLImportRows().
 *
 * @param resource $rFile The open file
 * @param string $sBuffer The buffer
 * @return bool False at the end of the file
 */
function readXMLImportFilePart($rFile, &$sBuffer)
{
    $sPart = feof($rFile) ? false : fread($rFile, 1048576);
    if ($sPart === false || $sPart === '') {
        return false;
    }
    $sBuffer .= $sPart;
    return true;
}

/**
 * Returns the line in the file of a position in the buffer of readXMLImportRows().
 * Counts only the new line breaks since the last call, so the positions must not decrease.
 *
 * @param string $sBuffer The buffer
 * @param int $iBufferPos Position in the buffer
 * @param int[] $aLine The line and the buffer position of the last call, updated
 * @return int The line
 */
function getXMLImportBufferLine($sBuffer, $iBufferPos, array &$aLine)
{
    $aLine[0] += substr_count($sBuffer, "\n", $aLine[1], $iBufferPos - $aLine[1]);
    $aLine[1] = $iBufferPos;
    return $aLine[0];
}

/**
 * Parses a row in the buffer of readXMLImportRows() and adds a warning if it is damaged.
 *
 * @param string $sBuffer The buffer
 * @param int $iStart Start of the row in the buffer, white space is skipped
 * @param int $iEnd End of the row in the buffer
 * @param int[] $aLine Line counter of the buffer, see getXMLImportBufferLine()
 * @param string[] $aWarnings Gets a warning if the row is damaged
 * @param string $sFileName File name shown in the warning, empty to show only the line
 * @param int $iDamagedRows Number of damaged rows, increased if the row is damaged
 * @return array{0: int, 1: SimpleXMLElement|null} The line of the row in the file, and the row or null if it is damaged
 */
function getXMLImportBufferRow($sBuffer, $iStart, $iEnd, array &$aLine, array &$aWarnings, $sFileName, &$iDamagedRows)
{
    $iStart += strspn($sBuffer, " \t\r\n", $iStart, $iEnd - $iStart);
    $iRowLine = getXMLImportBufferLine($sBuffer, $iStart, $aLine);
    $oRow = parseXMLImportRow(substr($sBuffer, $iStart, $iEnd - $iStart), $iRowLine, $sError);
    if ($oRow === null) {
        $iDamagedRows++;
        $aWarnings[] = formatXMLImportWarning($sFileName, $iRowLine, sprintf(gT("Invalid XML (%s). This entry was skipped."), CHtml::encode($sError)));
    }
    return [$iRowLine, $oRow];
}

/**
 * Returns all rows of a table of a LimeSurvey XML data file, for small files like label set files.
 *
 * @param string $sFullFilePath Full path of the file
 * @param string $sTable Table element name, e.g. 'labelsets'
 * @param string[] $aWarnings Gets a warning for each damaged row
 * @param string $sFileName File name shown in the warnings, empty to show only the line
 * @param int|null $iDamagedRows Gets the number of damaged rows
 * @return array<int, array{0: int, 1: SimpleXMLElement}> The line and the row of each intact row, in file order
 */
function getXMLImportRowList($sFullFilePath, $sTable, array &$aWarnings, $sFileName, &$iDamagedRows)
{
    $aRows = [];
    $oRows = readXMLImportRows($sFullFilePath, $sTable, $aWarnings, $sFileName);
    foreach ($oRows as $iLine => $oRow) {
        $aRows[] = [$iLine, $oRow];
    }
    $iDamagedRows = $oRows->getReturn();
    return $aRows;
}

/**
 * Parses the text of one row of a LimeSurvey XML data file.
 *
 * @param string $sRow The row, from its start tag to its end tag
 * @param int $iLine Line of the row in the file, used for the line numbers in the error message
 * @param string|null $sError Gets the first XML error message if the row is damaged
 * @return SimpleXMLElement|null The row, or null if it is damaged
 */
function parseXMLImportRow($sRow, $iLine, &$sError)
{
    $sError = null;
    $bPreviousUseInternalErrors = libxml_use_internal_errors(true);
    libxml_clear_errors();
    try {
        $oRow = simplexml_load_string($sRow, 'SimpleXMLElement', LIBXML_NONET);
        if ($oRow !== false && $oRow->getName() === 'row') {
            return $oRow;
        }
        if ($oRow === false) {
            // Parse again with the row on its line in the file, so the lines in the message are right
            libxml_clear_errors();
            simplexml_load_string(str_repeat("\n", $iLine - 1) . $sRow, 'SimpleXMLElement', LIBXML_NONET | LIBXML_BIGLINES);
        }
        $aXMLErrors = getXMLImportErrors();
        $sError = $aXMLErrors ? reset($aXMLErrors) : 'Start tag expected, \'<row>\' not found';
        return null;
    } finally {
        libxml_clear_errors();
        libxml_use_internal_errors($bPreviousUseInternalErrors);
    }
}

/**
 * Returns the warnings for XML errors outside the rows of a LimeSurvey XML data file, at most 10.
 * Use it only if no row was damaged: the errors can then not be inside a row.
 *
 * @param array<int, string> $aXMLErrors XML error messages by line
 * @param string $sFileName File name shown in the warnings, empty to show only the line
 * @return string[] Warnings
 */
function getXMLImportDamageWarnings(array $aXMLErrors, $sFileName = '')
{
    $aWarnings = [];
    foreach (array_slice($aXMLErrors, 0, 10, true) as $iLine => $sError) {
        $aWarnings[] = formatXMLImportWarning($sFileName, $iLine, sprintf(gT("Invalid XML (%s). All entries that could be read were imported."), CHtml::encode($sError)));
    }
    return $aWarnings;
}

/**
 * Returns the error for a LimeSurvey XML data file that cannot be imported, with the first XML error as the reason.
 *
 * @param string $sError Translated error, e.g. "This is not a valid participant data XML file."
 * @param array<int, string> $aXMLErrors XML error messages by line
 * @param string $sFileName File name shown with the reason, empty to show only the line
 * @return string The error, HTML
 */
function getInvalidXMLImportFileError($sError, array $aXMLErrors, $sFileName = '')
{
    if (empty($aXMLErrors)) {
        return $sError;
    }
    $sReason = formatXMLImportWarning($sFileName, key($aXMLErrors), sprintf(gT("Invalid XML (%s)."), CHtml::encode(reset($aXMLErrors))));
    return $sError . '<br>' . $sReason;
}

/**
 * Formats an import warning about a line of a LimeSurvey XML data file.
 *
 * @param string $sFileName File name shown in the warning, empty to show only the line
 * @param int $iLine Line in the file
 * @param string $sMessage Translated message, HTML
 * @return string The warning, with the file name HTML encoded
 */
function formatXMLImportWarning($sFileName, $iLine, $sMessage)
{
    if ($sFileName === '') {
        return sprintf(gT("Line %s: %s"), $iLine, $sMessage);
    }
    return sprintf(gT("%s, line %s: %s"), CHtml::encode($sFileName), $iLine, $sMessage);
}

/**
 * @param int|string  $newsid
 * @param string|null $baselang
 */
function finalizeSurveyImportFile($newsid, $baselang)
{
    if ($baselang) {
        $survey = Survey::model()->findByPk($newsid);
        $supportedLanguages = explode(" ", $survey->language . " " . $survey->additional_languages);
        $found = in_array($baselang, $supportedLanguages);
        if (!$found) {
            $baselang = explode("-", $baselang)[0];
            $found = in_array($baselang, $supportedLanguages);
        }
        if ($found) {
            $survey->language = $baselang;
            $survey->additional_languages = '';
            $survey->save();
            fixLanguageConsistency($newsid);
        }
    }
}

/**
 * Returns the tables which
 * @param int $sid
 * @return array
 */
function getTableArchivesAndTimestamps(int $sid)
{
    $tables = dbGetTablesLike("%old%\_{$sid}\_%");
    $result = [];

    foreach ($tables as $table) {
        $parts = explode("_", $table);
        $timestamp = $parts[count($parts) - 1];
        if (!isset($result[$timestamp])) {
            $result[$timestamp] = [
                'tables' => $table,
                'timestamp' => $timestamp,
                'cnt' => 0
            ];
        } else {
            $result[$timestamp]['tables'] .= ",{$table}";
        }
        if (strpos($table, 'responses') !== false) {
            $result[$timestamp]['cnt'] = (int) Yii::app()->db->createCommand("select count(*) as cnt from " . Yii::app()->db->quoteTableName($table))->queryScalar();
        }
    }

    $keys = array_keys($result);
    asort($keys);
    $finalResult = [];
    foreach ($keys as $key) {
        $finalResult[] = $result[$key];
    }
    return $finalResult;
}

/**
 * Imports a survey file into the application by dispatching to the appropriate importer according to file extension.
 *
 * Handles .lss (survey XML), .txt/.tsv (TSV template) and .lsa (LimeSurvey archive) files, performing post-import integrity fixes and optional base-language finalization. For .lsa archives, imports contained survey, responses, tokens and timings files when present.
 *
 * @param string      $sFullFilePath       Path to the input file.
 * @param bool        $bTranslateLinksFields If true, translate link/insertans fields during import.
 * @param string|null $sNewSurveyName      Optional survey title to assign to the imported survey.
 * @param int|null    $DestSurveyID        Optional desired destination survey ID.
 * @param string|null $baselang            Optional base language to set or ensure on the imported survey.
 * @param string|null $targetSurveyGroup   Optional target survey group strategy (e.g., 'from_survey' to attempt using the source survey's group); when null defaults to standard group assignment.
 * @return array|null Result array containing counters, warnings and mappings (including 'newsid' on success), or null for unsupported file extensions.
 */
function importSurveyFile($sFullFilePath, $bTranslateLinksFields, $sNewSurveyName = null, $DestSurveyID = null, $baselang = null, $targetSurveyGroup = null)
{
    $aPathInfo = pathinfo($sFullFilePath);
    if (isset($aPathInfo['extension'])) {
        $sExtension = strtolower($aPathInfo['extension']);
    } else {
        $sExtension = "";
    }
    switch ($sExtension) {
        case 'lss':
            $aImportResults = XMLImportSurvey($sFullFilePath, null, $sNewSurveyName, $DestSurveyID, $bTranslateLinksFields, true, $targetSurveyGroup);
            if (!empty($aImportResults['newsid'])) {
                $SurveyIntegrity = new LimeSurvey\Models\Services\SurveyIntegrity(Survey::model()->findByPk($aImportResults['newsid']));
                $SurveyIntegrity->fixSurveyIntegrity();
                finalizeSurveyImportFile($aImportResults['newsid'], $baselang);
            }
            return $aImportResults;
        case 'txt':
        case 'tsv':
            $aImportResults = TSVImportSurvey($sFullFilePath);
            if ($aImportResults && $aImportResults['newsid']) {
                $SurveyIntegrity = new LimeSurvey\Models\Services\SurveyIntegrity(Survey::model()->findByPk($aImportResults['newsid']));
                $SurveyIntegrity->fixSurveyIntegrity();
                finalizeSurveyImportFile($aImportResults['newsid'], $baselang);
            }
            return $aImportResults;
        case 'lsa':
            // Import a survey archive
            $zipExtractor = new \LimeSurvey\Models\Services\ZipExtractor($sFullFilePath);
            // If file extension is not lss, lsr, lsi or lst, skip it
            $zipExtractor->setFilterCallback(fn($file) => preg_match('/(lss|lsr|lsi|lst)$/', $file['name']));
            $zipExtractor->extractTo(Yii::app()->getConfig('tempdir'));

            $extractResults = $zipExtractor->getExtractResult();
            $files = array_map(fn($file) => $file['name'], $extractResults);

            $aImportResults = [];

            if (empty($files)) {
                $aImportResults['error'] = gT("This is not a valid LimeSurvey LSA file.");
                return $aImportResults;
            }
            // Archives of inactive surveys contain no responses file, so the survey is only activated if there is one
            $bHasResponsesFile = !empty(array_filter($files, fn($filename) => pathinfo((string) $filename, PATHINFO_EXTENSION) == 'lsr'));
            // Step 1 - import the LSS file and activate the survey if needed
            foreach ($files as $filename) {
                if (pathinfo((string) $filename, PATHINFO_EXTENSION) == 'lss') {
                    //Import the LSS file
                    $aImportResults = XMLImportSurvey(Yii::app()->getConfig('tempdir') . DIRECTORY_SEPARATOR . $filename, null, $sNewSurveyName, $DestSurveyID, true, false, $targetSurveyGroup);
                    if (empty($aImportResults['newsid'])) {
                        break;
                    }
                    $SurveyIntegrity = new LimeSurvey\Models\Services\SurveyIntegrity(Survey::model()->findByPk($aImportResults['newsid']));
                    $SurveyIntegrity->fixSurveyIntegrity();
                    if ($bHasResponsesFile) {
                        // Activate the survey
                        Yii::app()->loadHelper("admin.activate");
                        $survey = Survey::model()->findByPk($aImportResults['newsid']);
                        $surveyActivator = new SurveyActivator($survey);
                        $surveyActivator->activate();
                    }
                    unlink(Yii::app()->getConfig('tempdir') . DIRECTORY_SEPARATOR . $filename);
                    break;
                }
            }
            if (empty($aImportResults['newsid'])) {
                // No survey structure could be imported (missing or invalid LSS file): remove the extracted files and stop here
                foreach ($files as $filename) {
                    $extractedFilePath = Yii::app()->getConfig('tempdir') . DIRECTORY_SEPARATOR . $filename;
                    if (is_file($extractedFilePath)) {
                        unlink($extractedFilePath);
                    }
                }
                if (empty($aImportResults['error'])) {
                    $aImportResults['error'] = gT("This is not a valid LimeSurvey LSA file.");
                }
                return $aImportResults;
            }

            // Step 2 - import the responses file
            foreach ($files as $filename) {
                if (pathinfo((string) $filename, PATHINFO_EXTENSION) == 'lsr') {
                    //Import the LSS file
                    $aResponseImportResults = XMLImportResponses(Yii::app()->getConfig('tempdir') . DIRECTORY_SEPARATOR . $filename, $aImportResults['newsid'], $aImportResults['FieldReMap']);
                    if (!empty($aResponseImportResults['error'])) {
                        // The survey is already imported: Report the invalid response file as a warning
                        $aResponseImportResults['warnings'][] = $aResponseImportResults['error'];
                        unset($aResponseImportResults['error']);
                    }
                    $aImportResults = array_merge($aResponseImportResults, $aImportResults);
                    $aImportResults['importwarnings'] = array_merge($aImportResults['importwarnings'], $aResponseImportResults['warnings']);
                    unlink(Yii::app()->getConfig('tempdir') . DIRECTORY_SEPARATOR . $filename);
                    break;
                }
            }

            // Step 3 - import the tokens file - if exists
            foreach ($files as $filename) {
                if (pathinfo((string) $filename, PATHINFO_EXTENSION) == 'lst') {
                    Yii::app()->loadHelper("admin.token");
                    $aTokenImportResults = [];
                    if (Token::createTable($aImportResults['newsid'])) {
                        $aTokenCreateResults = array('tokentablecreated' => true);
                        $aImportResults = array_merge($aTokenCreateResults, $aImportResults);
                        $aTokenImportResults = XMLImportTokens(Yii::app()->getConfig('tempdir') . DIRECTORY_SEPARATOR . $filename, $aImportResults['newsid']);
                        if (!empty($aTokenImportResults['error'])) {
                            // The survey is already imported: Report the invalid participant file as a warning
                            $aTokenImportResults['warnings'][] = $aTokenImportResults['error'];
                            unset($aTokenImportResults['error']);
                        }
                    } else {
                        $aTokenImportResults['warnings'][] = gT("Unable to create survey participant list");
                    }

                    $aImportResults = array_merge_recursive($aTokenImportResults, $aImportResults);
                    $aImportResults['importwarnings'] = array_merge($aImportResults['importwarnings'], $aTokenImportResults['warnings']);
                    unlink(Yii::app()->getConfig('tempdir') . DIRECTORY_SEPARATOR . $filename);
                    break;
                }
            }
            // Step 4 - import the timings file - if exists
            Yii::app()->db->schema->refresh();
            foreach ($files as $filename) {
                if (pathinfo((string) $filename, PATHINFO_EXTENSION) == 'lsi' && tableExists("timings_{$aImportResults['newsid']}")) {
                    $aTimingsImportResults = XMLImportTimings(Yii::app()->getConfig('tempdir') . DIRECTORY_SEPARATOR . $filename, $aImportResults['newsid'], $aImportResults['FieldReMap']);
                    if (!empty($aTimingsImportResults['error'])) {
                        // The survey is already imported: Report the invalid timings file as a warning
                        $aImportResults['importwarnings'][] = $aTimingsImportResults['error'];
                        unset($aTimingsImportResults['error']);
                    }
                    $aImportResults['importwarnings'] = array_merge($aImportResults['importwarnings'], $aTimingsImportResults['warnings'] ?? []);
                    unset($aTimingsImportResults['warnings']);
                    $aImportResults = array_merge($aTimingsImportResults, $aImportResults);
                    unlink(Yii::app()->getConfig('tempdir') . DIRECTORY_SEPARATOR . $filename);
                    break;
                }
            }
            if ($aImportResults && isset($aImportResults['newsid'])) {
                finalizeSurveyImportFile($aImportResults['newsid'], $baselang);
            }
            return $aImportResults;
        default:
            // Unknown file , return null why not throw error ?
            return null;
    }
}

/**

 * Creates a table based on another
 *
 * @param string $table
 * @param string $pattern
 * @param array $columns
 * @param array $where
 * @return integer number of rows affected by the execution.
 * @throws CDbException execution failed
 */
function createTableFromPattern($table, $pattern, $columns = [], $where = [])
{
    if (!is_array($columns)) {
        $columns = [];
    }
    if (!is_array($where)) {
        $where = [];
    }
    $whereClause = "";
    $criteria = [];
    if (count($where)) {
        foreach ($where as $field => $value) {
            $criteria[] = Yii::app()->db->quoteColumnName($field) . " = " . Yii::app()->db->quoteValue($value);
        }
        $whereClause = " WHERE " . implode(" AND ", $criteria);
    }
    if (count($columns)) {
        foreach ($columns as $index => $column) {
            if (!ctype_alnum($column)) {
                $columns[$index] = Yii::app()->db->quoteColumnName($column);
            }
        }
        $command = $command2 = "";
        switch (Yii::app()->db->getDriverName()) {
            case 'mysqli':
            case 'mysql':
            case 'pgsql':
                $command = "CREATE TABLE " . Yii::app()->db->quoteTableName($table) . " AS SELECT " . implode(",", $columns) . " FROM " . Yii::app()->db->quoteTableName($pattern) . $whereClause;
                break;
            case 'mssql':
            case 'sqlsrv':
            case 'dblib':
                $command = "SELECT " . implode(",", $columns) . " into " . Yii::app()->db->quoteTableName($table) . " FROM " . Yii::app()->db->quoteTableName($pattern) . $whereClause;
                $command2 = "ALTER TABLE " . Yii::app()->db->quoteTableName($table) . " ADD CONSTRAINT " . Yii::app()->db->quoteTableName("pk_" . $table) . " PRIMARY KEY (qid)";
                break;
        }
    } else {
        $command = $command2 = "";
        switch (Yii::app()->db->getDriverName()) {
            case 'mysqli':
            case 'mysql':
                $command = "CREATE TABLE " . Yii::app()->db->quoteTableName($table) . " LIKE " . Yii::app()->db->quoteTableName($pattern) . ";";
                break;
            case 'pgsql':
                $command = "CREATE TABLE " . Yii::app()->db->quoteTableName($table) . " (LIKE " . Yii::app()->db->quoteTableName($pattern) . " INCLUDING ALL);";
                break;
            case 'mssql':
            case 'sqlsrv':
                $command = "SELECT * into " . Yii::app()->db->quoteTableName($table) . " FROM " . Yii::app()->db->quoteTableName($pattern) . " where 1=0";
                break;
        }
    }
    $result = Yii::app()->db->createCommand($command)->execute();
    if ($command2) {
        Yii::app()->db->createCommand($command2)->execute();
    }
    return $result;
}

function polyfillSUBSTRING_INDEX($driver)
{
    switch ($driver) {
        case 'pgsql':
            Yii::app()->db->createCommand('CREATE OR REPLACE FUNCTION public.SUBSTRING_INDEX (
                    str text,
                    delim text,
                    count integer = 1,
                    out SUBSTRING_INDEX text
                )
                RETURNS text AS
                $body$
                BEGIN
                    IF count > 0 THEN
                        SUBSTRING_INDEX = array_to_string((string_to_array(str, delim))[:count], delim);
                    ELSE
                        DECLARE
                        _array TEXT[];
                         BEGIN
                             _array = string_to_array(str, delim);
                             SUBSTRING_INDEX = array_to_string(_array[array_length(_array, 1) + count + 1:], delim);    
                         END;  
                    END IF;
                END;
                $body$
                LANGUAGE \'plpgsql\'
                IMMUTABLE
                CALLED ON NULL INPUT
                SECURITY INVOKER
                COST 5;')->execute();
            break;
        case 'mssql':
        case 'sqlsrv':
            Yii::app()->db->createCommand("
                IF OBJECT_ID('dbo.SUBSTRING_INDEX') IS NOT NULL
                DROP FUNCTION SUBSTRING_INDEX
        ")->execute();
            Yii::app()->db->createCommand("
                  CREATE FUNCTION dbo.SUBSTRING_INDEX (
                        @str NVARCHAR(4000),
                        @delim NVARCHAR(1),
                        @count INT
                  )
                  RETURNS NVARCHAR(4000)
                  WITH SCHEMABINDING
                  BEGIN
                  DECLARE @XmlSourceString XML;
                  SET @XmlSourceString = (SELECT N'<root><row>' + REPLACE( (SELECT @str AS '*' FOR XML PATH('')) , @delim, N'</row><row>' ) + N'</row></root>');
                  RETURN STUFF
                  (
                    ((
                    SELECT  @delim + x.XmlCol.value(N'(text())[1]', N'NVARCHAR(4000)') AS '*'
                    FROM    @XmlSourceString.nodes(N'(root/row)[position() <= sql:variable(\"@count\")]') x(XmlCol)
                    FOR XML PATH(N''), TYPE
                    ).value(N'.', N'NVARCHAR(4000)')),
                  1, 1, N''
                  );
                  END
            ")->execute();
            break;
    }
}

/**
 * Generates a temporary table creation script that lists the columns of a response table
 * together with the question ID of each question column (NULL for other columns)
 *
 * @param string $source Response table name, including the table prefix
 * @param string $destination Temporary table name
 * @param int $sid Survey ID
 * @return string
 */
function generateTemporaryTableCreate(string $source, string $destination, int $sid)
{
    // Question columns start with Q and the question ID. The digit check keeps other columns like quota_exit out,
    // as they also start with Q in case-insensitive collations.
    switch (Yii::app()->db->getDriverName()) {
        case 'mysqli':
        case 'mysql':
            return  "
            CREATE TEMPORARY TABLE {$destination}
            SELECT *
            FROM (
                SELECT CASE
                           WHEN SUBSTRING(temp.COLUMN_NAME, 1, 1) = 'Q' AND SUBSTRING(temp.COLUMN_NAME, 2, 1) BETWEEN '0' AND '9' THEN SUBSTRING(SUBSTRING_INDEX(temp.COLUMN_NAME, '_', 1), 2)
                       END AS qid,
                       temp.COLUMN_NAME
                FROM information_schema.columns temp
                WHERE temp.TABLE_SCHEMA = DATABASE() AND 
                      temp.TABLE_NAME = '{$source}'
            ) t;
        ";
        case 'pgsql':
            polyfillSUBSTRING_INDEX(Yii::app()->db->getDriverName());
            return "
            CREATE TEMPORARY TABLE {$destination}
            AS
            SELECT *
            FROM (
                SELECT CASE
                           WHEN SUBSTRING(temp.COLUMN_NAME, 1, 1) = 'Q' AND SUBSTRING(temp.COLUMN_NAME, 2, 1) BETWEEN '0' AND '9' THEN SUBSTRING(SUBSTRING_INDEX(temp.COLUMN_NAME, '_', 1), 2)
                       END AS qid,
                       temp.COLUMN_NAME
                FROM information_schema.columns temp
                WHERE temp.TABLE_CATALOG = current_database() AND 
                      temp.TABLE_NAME = '{$source}'
            ) t;
        ";
        case 'mssql':
        case 'sqlsrv':
            polyfillSUBSTRING_INDEX(Yii::app()->db->getDriverName());
            $destination .= "_" . $sid;
            return "
            SELECT *
            INTO {$destination}
            FROM (
                SELECT CASE
                           WHEN SUBSTRING(temp.COLUMN_NAME, 1, 1) = 'Q' AND SUBSTRING(temp.COLUMN_NAME, 2, 1) BETWEEN '0' AND '9' THEN SUBSTRING(dbo.SUBSTRING_INDEX(temp.COLUMN_NAME, '_', 1), 2, 3000)
                       END AS qid,
                       temp.COLUMN_NAME
                FROM information_schema.columns temp
                WHERE temp.TABLE_CATALOG = db_name() AND
                      temp.TABLE_NAME = '{$source}'
            ) t;
        ";
    }
    //unsupported
    return '';
}

/**
 * Generates a drop statement for a temporary table
 *
 * @param string $name
 * @param int $sid
 * @return string
 */
function generateTemporaryTableDrop(string $name, int $sid)
{
    switch (Yii::app()->db->getDriverName()) {
        case 'mysqli':
        case 'mysql':
            return "DROP TEMPORARY TABLE {$name};";
        case 'pgsql':
            return "DROP TABLE {$name};";
        case 'mssql':
        case 'sqlsrv':
            return "DROP TABLE {$name}_{$sid};";
    }
    //unsupported
    return '';
}

/**
 * Gets the unchanged columns
 *
 * @param int $sid
 * @param int $qTimestamp
 * @param int $sTimestamp
 * @return array all rows of the query result. Each array element is an array representing a row.
 * An empty array is returned if the query results in nothing.
 * @throws CException execution failed
 */
function getUnchangedColumns($sid, $sTimestamp, $qTimestamp)
{
    $sourceTables = [
        Yii::app()->db->tablePrefix . "responses_" . $sid,
        Yii::app()->db->tablePrefix . "old_responses_{$sid}_{$sTimestamp}",
    ];
    $destinationTables = [
        'new_s_c',
        'old_s_c',
    ];
    Yii::app()->db->createCommand(implode("\n\n", generateTemporaryTableCreates($sourceTables, $destinationTables, $sid)))->execute();
    $command = "";
    switch (Yii::app()->db->getDriverName()) {
        case 'mysqli':
        case 'mysql':
            $command = "
        SELECT old_s_c.COLUMN_NAME AS old_c, new_s_c.COLUMN_NAME AS new_c
        FROM " . Yii::app()->db->tablePrefix . "old_questions_" . $sid . "_" . $qTimestamp . " old_q
        JOIN " . Yii::app()->db->tablePrefix . "questions new_q
        ON old_q.qid = new_q.qid AND old_q.type = new_q.type
        JOIN new_s_c
        ON new_s_c.qid = new_q.qid
        JOIN old_s_c
        ON old_s_c.COLUMN_NAME = new_s_c.COLUMN_NAME
        ;
        ";
            break;
        case 'pgsql':
            $command = "
        SELECT old_s_c.COLUMN_NAME AS old_c, new_s_c.COLUMN_NAME AS new_c
        FROM " . Yii::app()->db->tablePrefix . "old_questions_" . $sid . "_" . $qTimestamp . " old_q
        JOIN " . Yii::app()->db->tablePrefix . "questions new_q
        ON old_q.qid = new_q.qid AND old_q.type = new_q.type
        JOIN new_s_c
        ON new_s_c.qid::text = new_q.qid::text
        JOIN old_s_c
        ON old_s_c.COLUMN_NAME = new_s_c.COLUMN_NAME
        ;
        ";
            break;
        case 'mssql':
        case 'sqlsrv':
            $command = "
        SELECT old_s_c.COLUMN_NAME AS old_c, new_s_c.COLUMN_NAME AS new_c
        FROM " . Yii::app()->db->tablePrefix . "old_questions_" . $sid . "_" . $qTimestamp . " old_q
        JOIN " . Yii::app()->db->tablePrefix . "questions new_q
        ON old_q.qid = new_q.qid AND old_q.type = new_q.type
        JOIN new_s_c_{$sid} new_s_c
        ON new_s_c.qid = new_q.qid
        JOIN old_s_c_{$sid} old_s_c
        ON old_s_c.COLUMN_NAME = new_s_c.COLUMN_NAME
        ;
        ";
            break;
    }

    $rawResults = Yii::app()->db->createCommand($command)->queryAll();
    $results = ['old_c' => [], 'new_c' => []];
    foreach ($rawResults as $rawResult) {
        $results['old_c'][] = $rawResult['old_c'];
        $results['new_c'][] = $rawResult['new_c'];
    }
    Yii::app()->db->createCommand(implode("\n\n", generateTemporaryTableDrops($destinationTables, $sid)))->execute();
    $recreatedSubquestionColumns = getRecreatedSubquestionColumns(
        (int) $sid,
        $sourceTables[1],
        Yii::app()->db->tablePrefix . "old_questions_" . $sid . "_" . $qTimestamp
    );
    foreach ($recreatedSubquestionColumns as $oldColumn => $newColumn) {
        $results['old_c'][] = $oldColumn;
        $results['new_c'][] = $newColumn;
    }
    return $results;
}

/**
 * Maps the archived response columns of subquestions that were deleted and re-created with the same code
 * to the response columns of the re-created subquestions. Response column names contain the subquestion ID,
 * so a re-created subquestion gets a different column name although its code did not change.
 * A subquestion is only mapped if its main question still exists with the same type and the same scale
 * has a new subquestion with the same code. Question archives made before the subquestion codes were
 * archived can't be mapped.
 *
 * @param int $sid Survey ID
 * @param string $archivedResponseTable Archived response table name, including the table prefix
 * @param string $archivedQuestionTable Archived questions table name, including the table prefix
 * @return array<string,string> Response column names of the survey indexed by archived response column name
 * @throws CException If a database query fails
 */
function getRecreatedSubquestionColumns(int $sid, string $archivedResponseTable, string $archivedQuestionTable): array
{
    $db = Yii::app()->db;
    $archivedQuestionSchema = $db->schema->getTable($archivedQuestionTable, true);
    $archivedResponseSchema = $db->schema->getTable($archivedResponseTable, true);
    $responseSchema = $db->schema->getTable("{{responses_{$sid}}}", true);
    if (
        !$archivedQuestionSchema
        || !$archivedResponseSchema
        || !$responseSchema
        || !$archivedQuestionSchema->getColumn('title')
        || !$archivedQuestionSchema->getColumn('scale_id')
    ) {
        return [];
    }
    $oldQuestions = $db->createCommand()
        ->select('qid, parent_qid, type, title, scale_id')
        ->from($archivedQuestionTable)
        ->queryAll();
    $newQuestions = $db->createCommand()
        ->select('qid, parent_qid, type, title, scale_id')
        ->from('{{questions}}')
        ->where('sid = :sid', [':sid' => $sid])
        ->queryAll();
    $oldQids = [];
    $oldTypes = [];
    $oldSubquestionKeys = [];
    foreach ($oldQuestions as $question) {
        $oldQids[(int) $question['qid']] = true;
        if (empty($question['parent_qid'])) {
            $oldTypes[(int) $question['qid']] = $question['type'];
        } else {
            $oldSubquestionKeys[(int) $question['qid']] = $question['parent_qid'] . '_' . $question['scale_id'] . '_' . $question['title'];
        }
    }
    $newQids = [];
    $newTypes = [];
    $newSubquestionQids = [];
    foreach ($newQuestions as $question) {
        $newQids[(int) $question['qid']] = true;
        if (empty($question['parent_qid'])) {
            $newTypes[(int) $question['qid']] = $question['type'];
        } else {
            $newSubquestionQids[$question['parent_qid'] . '_' . $question['scale_id'] . '_' . $question['title']] = (int) $question['qid'];
        }
    }
    // Pair deleted subquestions with subquestions created after the archive was made
    $subquestionQids = [];
    foreach ($oldSubquestionKeys as $oldQid => $key) {
        if (!isset($newQids[$oldQid]) && isset($newSubquestionQids[$key]) && !isset($oldQids[$newSubquestionQids[$key]])) {
            $subquestionQids[$oldQid] = $newSubquestionQids[$key];
        }
    }
    if (empty($subquestionQids)) {
        return [];
    }
    $archivedColumns = array_flip($archivedResponseSchema->getColumnNames());
    $targetColumns = array_flip($responseSchema->getColumnNames());
    $columns = [];
    foreach (array_keys($archivedColumns) as $column) {
        if (isset($targetColumns[$column]) || !preg_match('/^Q(\d+)_S\d/', (string) $column, $matches)) {
            continue;
        }
        $parentQid = (int) $matches[1];
        if (!isset($oldTypes[$parentQid], $newTypes[$parentQid]) || $oldTypes[$parentQid] !== $newTypes[$parentQid]) {
            continue;
        }
        $newColumn = preg_replace_callback(
            '/_S(\d+)/',
            function ($subquestionMatches) use ($subquestionQids) {
                return '_S' . ($subquestionQids[(int) $subquestionMatches[1]] ?? $subquestionMatches[1]);
            },
            (string) $column
        );
        if ($newColumn !== $column && isset($targetColumns[$newColumn]) && !isset($archivedColumns[$newColumn])) {
            $columns[$column] = $newColumn;
        }
    }
    return $columns;
}

/**
 * Generates temporary table creation scripts from the arrays received and returns the scripts that were generated,
 * we expect count($sourceTables) and count($destinationTables) to be the same
 *
 * @param array $sourceTables
 * @param array $destinationTables
 * @param int $sid
 * @return array
 */
function generateTemporaryTableCreates(array $sourceTables, array $destinationTables, int $sid)
{
    $output = [];
    for ($index = 0; $index < count($sourceTables); $index++) {
        $output[] = generateTemporaryTableCreate($sourceTables[$index], $destinationTables[$index], $sid);
    }
    return $output;
}

/**
 * Generates temporary table drops for the tables received and returns the scripts
 *
 * @param array $tables
 * @param int $sid
 * @return array
 */
function generateTemporaryTableDrops(array $tables, int $sid)
{
    $output = [];
    foreach ($tables as $table) {
        $output[] = generateTemporaryTableDrop($table, $sid);
    }
    return $output;
}

/**
 * Finds the archive tables of a survey for each kind of archived table
 *
 * @param int $sid
 * @return array<string,string> Comma separated archive table names (including the table prefix), sorted by name
 * and indexed by kind (responses, tokens, timings, questions). Kinds without an archive table are left out.
 * @throws CException execution failed
 */
function getDeactivatedArchives($sid)
{
    $sid = intval($sid);
    Yii::app()->loadHelper('database');
    // The LIKE pattern only narrows the list down, the survey ID must match exactly
    $tableNames = Yii::app()->db->createCommand(dbSelectTablesLike("{{old_%_{$sid}_%}}"))->queryColumn();
    $pattern = '/^' . preg_quote((string) Yii::app()->db->tablePrefix, '/') . "old_(responses|tokens|timings|questions)_{$sid}_\\d+$/";
    $archives = [];
    foreach ($tableNames as $tableName) {
        if (preg_match($pattern, (string) $tableName, $matches)) {
            $archives[$matches[1]][] = $tableName;
        }
    }
    $results = [];
    foreach ($archives as $kind => $kindTableNames) {
        sort($kindTableNames);
        $results[$kind] = implode(',', $kindTableNames);
    }
    return $results;
}

/**
 * Copying all data from source table to a target table having the same structure
 *
 * @param string $source
 * @param string $destination
 * @param bool $preserveIDs
 * @return integer number of rows affected by the execution.
 * @throws CDbException execution failed
 */
function copyFromOneTableToTheOther($source, $destination, $preserveIDs = false)
{
    $prefixLength = strlen(App()->db->tablePrefix ?? '');
    $customFilter = [
        'mysql' => 'a.TABLE_SCHEMA = b.TABLE_SCHEMA and a.TABLE_SCHEMA = DATABASE()',
        'mysqli' => 'a.TABLE_SCHEMA = b.TABLE_SCHEMA and a.TABLE_SCHEMA = DATABASE()',
        'pgsql' => 'a.TABLE_CATALOG = b.TABLE_CATALOG and a.TABLE_CATALOG = current_database()',
        'mssql' => 'a.TABLE_CATALOG = b.TABLE_CATALOG and a.TABLE_CATALOG = db_name()',
        'sqlsrv' => 'a.TABLE_CATALOG = b.TABLE_CATALOG and a.TABLE_CATALOG = db_name()',
    ];
    $filter = ($customFilter[Yii::app()->db->getDriverName()] ?? '');
    $command = "
        select a.COLUMN_NAME as cname
        from information_schema.columns a
        join information_schema.columns b
        on {$filter} and
          a.TABLE_NAME = :destination and
          b.TABLE_NAME = :source and
          a.COLUMN_NAME = b.COLUMN_NAME
    ";
    if (!$preserveIDs) {
        $command .= " where a.COLUMN_NAME not in ('id', 'tid')";
    }
    $rawResults = Yii::app()->db->createCommand($command)->queryAll(true, [':destination' => $destination, ':source' => $source]);
    $columns = [];
    foreach ($rawResults as $rawResult) {
        $columns[] = Yii::app()->db->quoteColumnName($rawResult['cname']);
    }
    switchMSSQLIdentityInsert(substr($destination, $prefixLength), true);
    $timings = count($columns) ? Yii::app()->db->createCommand("INSERT INTO " . Yii::app()->db->quoteTableName($destination) . "(" . implode(",", $columns) . ") SELECT " . implode(",", $columns) . " FROM " . Yii::app()->db->quoteTableName($source))->execute() : 0;
    switchMSSQLIdentityInsert(substr($destination, $prefixLength), false);
    if ((!$preserveIDs) && (strpos($destination, 'timings') !== false)) {
        $oldResponsesTable = str_replace('_timings', '_responses', $source);
        $command = "
            SELECT t1.id as rid, t2.id as tid
            FROM " . Yii::app()->db->quoteTableName($oldResponsesTable) . " t1
            LEFT JOIN " . Yii::app()->db->quoteTableName($source) . " t2
            ON t1.id = t2.id
            order by t1.id
        ";
        $newResponsesTable = str_replace('timings', 'responses', $destination);
        $rawResults = Yii::app()->db->createCommand($command)->queryAll();
        $offset = 0;
        foreach ($rawResults as $rawResult) {
            if (intval($rawResult['tid']) > 0) {
                $responseidresult = Yii::app()->db->createCommand()
                    ->select('id ')
                    ->from($newResponsesTable)
                    ->limit(1, $offset)
                    ->query()
                    ->readAll();
                $newID = $responseidresult[0]['id'];
                $oldID = $offset + 1;
                $command = "
                    UPDATE {$destination}
                    SET id = {$newID}
                    WHERE id = {$oldID}
                ";
                Yii::app()->db->createCommand($command)->execute();
            }
            $offset++;
        }
    }
    return $timings;
}

/**
 * Recovers archived survey responses
 *
 * @param int $surveyId survey ID
 * @param string $archivedResponseTableName archived response table name to be imported
 * @param bool $preserveIDs if archived response IDs should be preserved
 * @param array $validatedColumns the columns that are validated and can be inserted again
 * @return integer number of rows affected by the execution.
 * @throws Exception execution failed
 */
function recoverSurveyResponses(int $surveyId, string $archivedResponseTableName, $preserveIDs, array $validatedColumns = []): int
{
    if (!is_array($validatedColumns)) {
        $validatedColumns = [];
    }
    $pluginDynamicArchivedResponseModel = PluginDynamic::model($archivedResponseTableName);
    $targetSchema = SurveyDynamic::model($surveyId)->getTableSchema();
    $encryptedAttributes = Response::getEncryptedAttributes($surveyId);
    if ((App()->db->tablePrefix) && (strpos($archivedResponseTableName, App()->db->tablePrefix) === 0)) {
        $tbl_name = substr($archivedResponseTableName, strlen(App()->db->tablePrefix));
    } else {
        $tbl_name = $archivedResponseTableName;
    }
    $archivedTableSettings = ArchivedTableSettings::model()->findByAttributes(['tbl_name' => $tbl_name, 'tbl_type' => 'response']);
    $archivedEncryptedAttributes = [];
    if ($archivedTableSettings) {
        $archivedEncryptedAttributes = json_decode($archivedTableSettings->properties, true);
    }
    $archivedResponses = new CDataProviderIterator(new CActiveDataProvider($pluginDynamicArchivedResponseModel), 500);

    $tableName = "{{responses_$surveyId}}";
    $importedResponses = 0;
    $batchData = [];
    $batchModels = [];
    $survey = Survey::model()->findByPk($surveyId);
    $rankingMap = [];
    foreach ($survey->questions as $q) {
        if ((!$q->parent_qid) && ($q->type === Question::QT_R_RANKING)) {
            foreach ($q->subquestions as $s) {
                $rankingMap["Q{$s->parent_qid}_S{$s->qid}"] = "Q{$s->parent_qid}";
            }
        }
    }
    foreach ($archivedResponses as $archivedResponse) {
        $dataRow = [];
        // Using plugindynamic model because I dont trust surveydynamic.
        $targetResponse = new PluginDynamic($tableName);
        if ($preserveIDs) {
            $targetResponse->id = $archivedResponse->id;
            $dataRow['id'] = $archivedResponse->id;
        }

        $to = 'new_c';
        $from = 'old_c';
        for ($index = 0; $index < count($validatedColumns[$to]); $index++) {
            $source = $validatedColumns[$from][$index];
            $target = $validatedColumns[$to][$index];
            $targetResponse->{$target} = $archivedResponse[$source];
            if (in_array($source, $archivedEncryptedAttributes, false) && !in_array($target, $encryptedAttributes, false)) {
                $targetResponse->{$target} = $archivedResponse->decryptSingle($archivedResponse[$source]);
            } elseif (!in_array($source, $archivedEncryptedAttributes, false) && in_array($target, $encryptedAttributes, false)) {
                $targetResponse->{$target} = $archivedResponse->encryptSingle($archivedResponse[$source]);
            } else {
                $targetResponse->{$target} = $archivedResponse[$source];
            }
            $dataRow[$target] = $targetResponse->{$target};
        }

        $rankingJSONs = [];

        foreach ($rankingMap as $oldFieldName => $newFieldName) {
            if (!empty($archivedResponse[$oldFieldName])) {
                if (!isset($rankingJSONs[$newFieldName])) {
                    $rankingJSONs[$newFieldName] = [];
                }

                $rankingJSONs[$newFieldName][] = $archivedResponse[$oldFieldName];
            }
        }

        foreach ($rankingJSONs as $newFieldName => $value) {
            $dataRow[$newFieldName] = json_encode($value);
        }
        $additionalFields = [
            'token',
            'submitdate',
            'lastpage',
            'startlanguage',
            'seed',
            'startdate',
            'datestamp',
            'quota_exit',
            'version_number'
        ];

        if (isset($targetSchema->columns['startdate']) && empty($targetResponse['startdate'])) {
            $targetResponse->{'startdate'} = date("Y-m-d H:i", (int)mktime(0, 0, 0, 1, 1, 1980));
            $dataRow['startdate'] = $targetResponse->{'startdate'};
        }

        if (isset($targetSchema->columns['datestamp']) && empty($targetResponse['datestamp'])) {
            $targetResponse->{'datestamp'} = date("Y-m-d H:i", (int)mktime(0, 0, 0, 1, 1, 1980));
            $dataRow['datestamp'] = $targetResponse->{'datestamp'};
        }

        if (isset($targetSchema->columns['quota_exit']) && empty($targetResponse['quota_exit'])) {
            $targetResponse->{'quota_exit'} = null;
            $dataRow['quota_exit'] = $targetResponse->{'quota_exit'};
        }

        foreach ($additionalFields as $additionalField) {
            if (!isset($archivedResponse->{$additionalField}) || !isset($targetSchema->columns[$additionalField])) {
                continue;
            }
            if ($additionalField === 'quota_exit' && empty($archivedResponse->{$additionalField})) {
                continue;
            }
            $dataRow[$additionalField] = $archivedResponse->{$additionalField};
        }

        if ($targetResponse->validate()) {
            $batchData[] = $dataRow;
            // The inserted values are the data row: Hand them to plugins with the model
            $targetResponse->setAttributes($dataRow, false);
            $batchModels[] = $targetResponse;
        }
        if (count($batchData) === 500) {
            if ($preserveIDs) {
                switchMSSQLIdentityInsert("responses_$surveyId", true);
            }
            $builder = App()->db->getCommandBuilder();
            $command = $builder->createMultipleInsertCommand($tableName, $batchData);
            $importedResponses += $command->execute();
            if ($preserveIDs) {
                switchMSSQLIdentityInsert("responses_$surveyId", false);
            }
            dispatchDataEntryImportEvents($surveyId, $batchModels);
            $batchData = [];
            $batchModels = [];
        }

        unset($targetResponse);
    }

    if (count($batchData)) {
        if ($preserveIDs) {
            switchMSSQLIdentityInsert("responses_$surveyId", true);
        }
        $builder = App()->db->getCommandBuilder();
        $command = $builder->createMultipleInsertCommand($tableName, $batchData);
        $importedResponses += $command->execute();
        if ($preserveIDs) {
            switchMSSQLIdentityInsert("responses_$surveyId", false);
        }
        dispatchDataEntryImportEvents($surveyId, $batchModels);
    }
    return $importedResponses;
}

/**
 * Dispatches the beforeDataEntryImport event for each imported response
 *
 * Like the other response imports, the event is dispatched after the response was written.
 *
 * @param int $surveyId survey ID
 * @param PluginDynamic[] $models the imported responses
 * @return void
 */
function dispatchDataEntryImportEvents(int $surveyId, array $models)
{
    foreach ($models as $model) {
        $beforeDataEntryImport = new PluginEvent('beforeDataEntryImport');
        $beforeDataEntryImport->set('iSurveyID', $surveyId);
        $beforeDataEntryImport->set('oModel', $model);
        App()->getPluginManager()->dispatchEvent($beforeDataEntryImport);
    }
}


/**
 * Import a LimeSurvey survey from an XML file or XML string into the database.
 *
 * Processes the provided LimeSurvey Survey XML and inserts survey metadata, languages,
 * groups, questions (main and subquestions), answers, attributes, quotas, conditions,
 * themes, plugin settings, and other related records while remapping IDs and translating
 * legacy field values as needed.
 *
 * @param string $sFullFilePath Path to the XML file; optional when $sXMLdata is provided.
 * @param string|null $sXMLdata XML data string to import; optional when $sFullFilePath is provided.
 * @param string|null $sNewSurveyName If provided, the survey is treated as a copy and this name is applied.
 * @param int|null $iDesiredSurveyId Desired numeric survey ID to assign to the new survey (may be ignored if in use).
 * @param bool $bTranslateInsertansTags When true, embedded insertans/link fields in text are translated to the new survey.
 * @param bool $bConvertInvalidQuestionCodes When true, invalid or colliding question codes are adjusted to valid unique codes.
 * @param string|null $targetSurveyGroup Controls assignment of the imported survey to a survey group when not copying;
 *                 supported value 'from_survey' attempts to reuse the original survey group when accessible.
 * @param bool $supportArchivedFields whether we are looking for old fieldnames
 * @return array An associative result array containing import counters and metadata, including:
 *               - 'error' (string) on failure,
 *               - 'newsid' (int) the new survey id,
 *               - 'oldsid' (int) the original survey id from the XML,
 *               - counters for imported entities (questions, groups, answers, etc.),
 *               - 'importwarnings' (array) warnings produced during import,
 *               - additional maps such as 'FieldReMap' when applicable.
 * @todo Use transactions to prevent orphaned data and clean rollback on errors
 */
function XMLImportSurvey($sFullFilePath, $sXMLdata = null, $sNewSurveyName = null, $iDesiredSurveyId = null, $bTranslateInsertansTags = true, $bConvertInvalidQuestionCodes = true, $targetSurveyGroup = null, $supportArchivedFields = true)
{
    $isCopying = ($sNewSurveyName != null);
    Yii::app()->loadHelper('database');
    $results = [];
    $aGIDReplacements = array();
    if ($sXMLdata === null) {
        $sXMLdata = (string) file_get_contents($sFullFilePath);
    }

    $xml = @simplexml_load_string($sXMLdata, 'SimpleXMLElement', LIBXML_NONET | LIBXML_PARSEHUGE);

    if (!$xml || $xml->LimeSurveyDocType != 'Survey') {
        $results['error'] = gT("This is not a valid LimeSurvey survey structure XML file.");
        return $results;
    }

    // This array will collect all records that need INSERTANS conversion
    $pendingInsertansUpdates = [];
    $oldNewFieldRoots = [];
    $questionTypeMap = [];

    $iDBVersion = (int) $xml->DBVersion;
    $aQIDReplacements = array();
    $aAIDReplacements = array();
    $aQuestionCodeReplacements = array();
    $aQuotaReplacements = array();
    $results['defaultvalues'] = 0;
    $results['answers'] = 0;
    $results['surveys'] = 0;
    $results['questions'] = 0;
    $results['subquestions'] = 0;
    $results['question_attributes'] = 0;
    $results['groups'] = 0;
    $results['assessments'] = 0;
    $results['quota'] = 0;
    $results['quotals'] = 0;
    $results['quotamembers'] = 0;
    $results['plugin_settings'] = 0;
    $results['themes'] = 0;
    $results['survey_url_parameters'] = 0;
    $results['importwarnings'] = array();
    $results['theme_options_original_data'] = '';
    $results['theme_options_differences'] = array();
    $results['access_mode'] = SurveyAccessModeService::$ACCESS_TYPE_OPEN;
    $sTemplateName = '';
    // Collect notices about expressions the XSS filter disables during this import (see below)
    LSYii_Validators::clearDisabledExpressionNotices();

    /** @var bool Indicates if the email templates have attachments with untranslated URLs or not */
    $hasOldAttachments = false;

    $aLanguagesSupported = array();
    foreach ($xml->languages->language as $language) {
        $aLanguagesSupported[] = (string) $language;
    }

    $results['languages'] = count($aLanguagesSupported);

    // Import survey entry  ====================================================
    if (!isset($xml->surveys->rows->row)) {
        $results['error'] = gT("XML Parsing Error: Missing or malformed element of type 'survey'");
        return $results;
    }
    foreach ($xml->surveys->rows->row as $row) {
        $insertdata = array();

        foreach ($row as $key => $value) {
            if ($key == 'template') {
                $sTemplateName = (string)$value;
            }
            if ($key == 'access_mode') {
                $results['access_mode'] = (string)$value;
            }
            $insertdata[(string) $key] = (string) $value;
        }
        $iOldSID = $results['oldsid'] = $insertdata['sid'];
        if (!is_null($iDesiredSurveyId)) {
            $insertdata['sid'] = $iDesiredSurveyId;
        }
        if ($iDBVersion < 145) {
            // Convert to new field names
            if (isset($insertdata['private'])) {
                $insertdata['anonymized'] = $insertdata['private'];
            }
            unset($insertdata['private']);
            unset($insertdata['notification']);
        }

        //Make sure it is not set active
        $insertdata['active'] = 'N';
        //Set current user to be the owner
        $insertdata['owner_id'] = Yii::app()->session['loginID'];

        if (isset($insertdata['bouncetime']) && $insertdata['bouncetime'] == '') {
            $insertdata['bouncetime'] = null;
        }

        if (isset($insertdata['showXquestions'])) {
            $insertdata['showxquestions'] = $insertdata['showXquestions'];
            unset($insertdata['showXquestions']);
        }

        if (isset($insertdata['googleAnalyticsStyle'])) {
            $insertdata['googleanalyticsstyle'] = $insertdata['googleAnalyticsStyle'];
            unset($insertdata['googleAnalyticsStyle']);
        }

        if (isset($insertdata['googleAnalyticsAPIKey'])) {
            $insertdata['googleanalyticsapikey'] = $insertdata['googleAnalyticsAPIKey'];
            unset($insertdata['googleAnalyticsAPIKey']);
        }

        if (isset($insertdata['allowjumps'])) {
            $insertdata['questionindex'] = ($insertdata['allowjumps'] == "Y") ? 1 : 0;
            unset($insertdata['allowjumps']);
        }

        if (isset($insertdata['tokenlength']) && $insertdata['tokenlength'] > Token::MAX_LENGTH) {
            $insertdata['tokenlength'] = Token::MAX_LENGTH;
        }
        if (isset($insertdata['tokenlength']) && !in_array((int) $insertdata['tokenlength'], Survey::getValidTokenLengths())) {
            $insertdata['tokenlength'] = Token::DEFAULT_LENGTH;
        }

        // Fix survey group when not copying
        if (!$isCopying) {
            // Set to 1 by default
            $insertdata['gsid'] = 1;
            // If $targetSurveyGroup is set to 'from_survey' and the xml includes survey group details, try to find the group by name.
            if ($targetSurveyGroup == 'from_survey' && !empty($xml->surveys_groups->rows->row[0]->name)) {
                $surveyGroupName = (string) $xml->surveys_groups->rows->row[0]->name;
                $surveyGroup = SurveysGroups::model()->findByAttributes(["name" => $surveyGroupName]);
                if (!empty($surveyGroup)) {
                    $accessibleGroups = SurveysGroups::getSurveyGroupsList();
                    if (array_key_exists($surveyGroup->gsid, $accessibleGroups)) {
                        // If a survey group is found with the specified name, and the user has access to it, assign it to the survey.
                        $insertdata['gsid'] = $surveyGroup->gsid;
                        $results['importwarnings'][] = sprintf(gT("The survey was assigned to the '%s' group."), CHtml::encode($surveyGroup->title));
                    } else {
                        $results['importwarnings'][] = gT("You don't have permission to import surveys into the original survey group. The survey was assigned to the default group.");
                    }
                } else {
                    $results['importwarnings'][] = gT("The original survey group couldn't be found. The survey was assigned to the default group.");
                }
            }
        }

        /* Remove unknown column */
        $aSurveyModelsColumns = Survey::model()->attributes;
        $aSurveyModelsColumns['wishSID'] = null; // Can not be imported
        $aBadData = array_diff_key($insertdata, $aSurveyModelsColumns);
        $insertdata = array_intersect_key($insertdata, $aSurveyModelsColumns);
        // Fill a optional array of error
        foreach ($aBadData as $key => $value) {
            $results['importwarnings'][] = sprintf(gT("This survey setting has not been imported: %s => %s"), CHtml::encode($key), CHtml::encode($value));
        }
        $newSurvey = Survey::model()->insertNewSurvey($insertdata);
        if ($newSurvey->sid) {
            $iNewSID = $results['newsid'] = $newSurvey->sid;
            $results['surveys']++;
            if (!empty($iDesiredSurveyId) && $iNewSID != $iDesiredSurveyId) {
                $results['importwarnings'][] = gT("The desired survey ID was already in use, therefore a random one was assigned.");
            }
        } else {
            $results['error'] = CHtml::errorSummary($newSurvey, gT("Unable to import survey."));
            return $results;
        }
    }

    // Single flag to indicate if the attachments format is wrong, to avoid showing the warning multiple times
    $wrongAttachmentsFormat = false;

    // Import survey languagesettings table ===================================================================================
    foreach ($xml->surveys_languagesettings->rows->row as $row) {
        $insertdata = array();
        foreach ($row as $key => $value) {
            $insertdata[(string) $key] = (string) $value;
        }

        if (!in_array($insertdata['surveyls_language'], $aLanguagesSupported)) {
            continue;
        }

        // Assign new survey ID
        $insertdata['surveyls_survey_id'] = $iNewSID;

        // Assign new survey name (if a copy)
        if ($isCopying) {
            $insertdata['surveyls_title'] = $sNewSurveyName;
        }

        if ($bTranslateInsertansTags) {
            $insertdata['surveyls_title'] = translateLinks('survey', $iOldSID, $iNewSID, $insertdata['surveyls_title']);
            if (isset($insertdata['surveyls_description'])) {
                $insertdata['surveyls_description'] = translateLinks('survey', $iOldSID, $iNewSID, $insertdata['surveyls_description']);
            }
            if (isset($insertdata['surveyls_welcometext'])) {
                $insertdata['surveyls_welcometext'] = translateLinks('survey', $iOldSID, $iNewSID, $insertdata['surveyls_welcometext']);
            }
            if (isset($insertdata['surveyls_urldescription'])) {
                $insertdata['surveyls_urldescription'] = translateLinks('survey', $iOldSID, $iNewSID, $insertdata['surveyls_urldescription']);
            }
            if (isset($insertdata['surveyls_email_invite'])) {
                $insertdata['surveyls_email_invite'] = translateLinks('survey', $iOldSID, $iNewSID, $insertdata['surveyls_email_invite']);
            }
            if (isset($insertdata['surveyls_email_remind'])) {
                $insertdata['surveyls_email_remind'] = translateLinks('survey', $iOldSID, $iNewSID, $insertdata['surveyls_email_remind']);
            }
            if (isset($insertdata['surveyls_email_register'])) {
                $insertdata['surveyls_email_register'] = translateLinks('survey', $iOldSID, $iNewSID, $insertdata['surveyls_email_register']);
            }
            if (isset($insertdata['surveyls_email_confirm'])) {
                $insertdata['surveyls_email_confirm'] = translateLinks('survey', $iOldSID, $iNewSID, $insertdata['surveyls_email_confirm']);
            }
        } else {
            if (checkOldLinks('survey', $iOldSID, $insertdata['surveyls_title'])) {
                $results['importwarnings'][] = gT("Survey title has outdated links.");
            }
            if (isset($insertdata['surveyls_description']) && checkOldLinks('survey', $iOldSID, $insertdata['surveyls_description'])) {
                $results['importwarnings'][] = gT("Survey description has outdated links.");
            }
            if (isset($insertdata['surveyls_welcometext']) && checkOldLinks('survey', $iOldSID, $insertdata['surveyls_welcometext'])) {
                $results['importwarnings'][] = gT("Welcome text has outdated links.");
            }
            if (isset($insertdata['surveyls_urldescription']) && checkOldLinks('survey', $iOldSID, $insertdata['surveyls_urldescription'])) {
                $results['importwarnings'][] = gT("URL description has outdated links.");
            }
            if (isset($insertdata['surveyls_email_invite']) && checkOldLinks('survey', $iOldSID, $insertdata['surveyls_email_invite'])) {
                $results['importwarnings'][] = gT("Invitation email template has outdated links.");
            }
            if (isset($insertdata['surveyls_email_remind']) && checkOldLinks('survey', $iOldSID, $insertdata['surveyls_email_remind'])) {
                $results['importwarnings'][] = gT("Reminder email template has outdated links.");
            }
            if (isset($insertdata['surveyls_email_register']) && checkOldLinks('survey', $iOldSID, $insertdata['surveyls_email_register'])) {
                $results['importwarnings'][] = gT("Registration email template has outdated links.");
            }
            if (isset($insertdata['surveyls_email_confirm']) && checkOldLinks('survey', $iOldSID, $insertdata['surveyls_email_confirm'])) {
                $results['importwarnings'][] = gT("Confirmation email template has outdated links.");
            }
        }

        // Email attachments are with relative paths on the file, but are currently expected to be saved as absolute.
        // Transforming them from relative paths to absolute paths.
        if (!empty($insertdata['attachments'])) {
            $attachments = @json_decode($insertdata['attachments'], true);
            // NOTE: Older LSS files have attachments as a serialized array, while newer ones have it as a JSON string.
            // Serialized attachments are not supported anymore.
            if (is_null($attachments)) {
                if (App()->getConfig('allow_unserialize_attachments')) {
                    $attachments = unserialize($insertdata['attachments'], ['allowed_classes' => false]);
                    /* If it's a broken unserialize : it's NOT a wrongAttachmentsFormat, it's just invalid */
                } else {
                    $wrongAttachmentsFormat = true;
                }
            }
            if (!empty($attachments) && is_array($attachments)) {
                $uploadDir = realpath(Yii::app()->getConfig('uploaddir'));
                foreach ($attachments as &$template) {
                    foreach ($template as &$attachment) {
                        if (!isAbsolutePath($attachment['url'])) {
                            $attachment['url'] = $uploadDir . DIRECTORY_SEPARATOR . $attachment['url'];
                        }
                        if ($bTranslateInsertansTags) {
                            $attachment['url'] = translateLinks('survey', $iOldSID, $iNewSID, $attachment['url'], true);
                        }
                    }
                    // If links are not translated and the email templates have attachments, we need to show a warning
                    if (!$bTranslateInsertansTags && !empty($template)) {
                        $hasOldAttachments = true;
                    }
                }
            }
            /* Set as json only if not empty */
            $insertdata['attachments'] = !empty($attachments) ? json_encode($attachments) : "";
        }

        if (isset($insertdata['surveyls_attributecaptions']) && substr((string) $insertdata['surveyls_attributecaptions'], 0, 1) != '{') {
            unset($insertdata['surveyls_attributecaptions']);
        }
        $aColumns = SurveyLanguageSetting::model()->attributes;
        $insertdata = array_intersect_key($insertdata, $aColumns);

        $surveyLanguageSetting = new SurveyLanguageSetting('import');
        $surveyLanguageSetting->setAttributes($insertdata, false);
        try {
            // Clear alias if it was already in use
            $surveyLanguageSetting->checkAliasUniqueness();
            if ($surveyLanguageSetting->hasErrors('surveyls_alias')) {
                $languageData = getLanguageData();
                $results['importwarnings'][] = sprintf(
                    gT("The survey alias for '%s' has been cleared because it was already in use by another survey."),
                    $languageData[$insertdata['surveyls_language']]['description']
                );
                unset($surveyLanguageSetting->surveyls_alias);
                $surveyLanguageSetting->clearErrors('surveyls_alias');
            }
            if (!$surveyLanguageSetting->save()) {
                $errors = $surveyLanguageSetting->errors;
                // Clean up
                Survey::model()->deleteSurvey($iNewSID);
                $errorsStr = '';
                foreach ($errors as $attribute => $error) {
                    $errorsStr .= $error[0] . "\n";
                }
                throw new Exception(gT("Error: Failed to import survey language settings.") . " " . $errorsStr);
            }

            // Queue for deferred INSERTANS tag conversion (after all QIDs are mapped)
            if ($signature = getInsertansSignature('SurveyLanguageSetting', $surveyLanguageSetting)) {
                $pendingInsertansUpdates[] = $signature;
            }
        } catch (CDbException $e) {
            throw new Exception(gT("Error") . ": Failed to import survey language settings - data is invalid.");
        }
    }

    if ($wrongAttachmentsFormat) {
        $results['importwarnings'][] = gT("The email attachments have not been imported because they were in an old format.");
    }

    if ($hasOldAttachments) {
        $results['importwarnings'][] = gT("Email templates have attachments but the resources have not been copied. Please update the attachments manually.");
    }

    // Import groups table ===================================================================================
    if (isset($xml->groups->rows->row)) {
        foreach ($xml->groups->rows->row as $row) {
            $insertdata = array();
            foreach ($row as $key => $value) {
                $insertdata[(string) $key] = (string) $value;
            }
            $iOldSID = $insertdata['sid'];
            $insertdata['sid'] = $iNewSID;
            $oldgid = $insertdata['gid'];
            unset($insertdata['gid']); // save the old qid
            $aDataL10n = array();
            if (!isset($xml->group_l10ns->rows->row)) {
                if (!in_array($insertdata['language'] ?? null, $aLanguagesSupported)) {
                    continue;
                }
                if (!isset($insertdata['description'])) {
                    $insertdata['description'] = '';
                }
                // now translate any links
                if ($bTranslateInsertansTags) {
                    $insertdata['group_name'] = translateLinks('survey', $iOldSID, $iNewSID, $insertdata['group_name']);
                    $insertdata['description'] = translateLinks('survey', $iOldSID, $iNewSID, $insertdata['description']);
                } else {
                    if (checkOldLinks('survey', $iOldSID, $insertdata['group_name'])) {
                        $results['importwarnings'][] = gT("Group name has outdated links.");
                    }
                    if (checkOldLinks('survey', $iOldSID, $insertdata['description'])) {
                        $results['importwarnings'][] = gT("Group description has outdated links.");
                    }
                }
                $aDataL10n['group_name'] = $insertdata['group_name'];
                $aDataL10n['description'] = $insertdata['description'];
                $aDataL10n['language'] = $insertdata['language'];
                unset($insertdata['group_name']);
                unset($insertdata['description']);
                unset($insertdata['language']);
            }
            if (!isset($aGIDReplacements[$oldgid])) {
                $questionGroup = new QuestionGroup();
                $questionGroup->sid = $iNewSID;
                unset($insertdata['sid']);
                $questionGroup->attributes = $insertdata;
                if (!$questionGroup->save()) {
                    throw new Exception(gT("Error") . ": Failed to insert data [3]<br /> " . json_encode($questionGroup->getErrors()));
                }
                $newgid = $questionGroup->gid;
                $aGIDReplacements[$oldgid] = $newgid; // add old and new qid to the mapping array
                $results['groups']++;
            }
            if (!empty($aDataL10n)) {
                $aDataL10n['gid'] = $aGIDReplacements[$oldgid];
                $oQuestionGroupL10n = new QuestionGroupL10n();
                $oQuestionGroupL10n->setAttributes($aDataL10n, false);
                $oQuestionGroupL10n->save();

                // Queue for deferred INSERTANS tag conversion (after all QIDs are mapped)
                if ($signature = getInsertansSignature('QuestionGroupL10n', $oQuestionGroupL10n)) {
                    $pendingInsertansUpdates[] = $signature;
                }
            }
        }
    }
    if (isset($xml->group_l10ns->rows->row)) {
        foreach ($xml->group_l10ns->rows->row as $row) {
            $insertdata = array();
            foreach ($row as $key => $value) {
                $insertdata[(string) $key] = (string) $value;
            }
            unset($insertdata['id']);
            if (!in_array($insertdata['language'], $aLanguagesSupported)) {
                continue;
            }
            if (isset($aGIDReplacements[$insertdata['gid']])) {
                $insertdata['gid'] = $aGIDReplacements[$insertdata['gid']];
            } else {
                continue; //Skip invalid group ID
            }
            // now translate any links
            if ($bTranslateInsertansTags) {
                $insertdata['group_name'] = translateLinks('survey', $iOldSID, $iNewSID, $insertdata['group_name']);
                if (isset($insertdata['description'])) {
                    $insertdata['description'] = translateLinks('survey', $iOldSID, $iNewSID, $insertdata['description']);
                }
            }
            // #14646: fix utf8 encoding issue
            if (!mb_detect_encoding($insertdata['group_name'], 'UTF-8', true)) {
                $insertdata['group_name'] = mb_convert_encoding($insertdata['group_name'], 'UTF-8', 'ISO-8859-1');
            }
            // Insert the new group
            $oQuestionGroupL10n = new QuestionGroupL10n();
            $oQuestionGroupL10n->setAttributes($insertdata, false);
            if (!$oQuestionGroupL10n->save()) {
                throw new Exception(gT("Error while saving group: ") . print_r($oQuestionGroupL10n->errors, true));
            }

            // Queue for deferred INSERTANS tag conversion (after all QIDs are mapped)
            if ($signature = getInsertansSignature('QuestionGroupL10n', $oQuestionGroupL10n)) {
                $pendingInsertansUpdates[] = $signature;
            }
        }
    }

    // Import questions table ===================================================================================

    // We have to run the question table data two times - first to find all main questions
    // then for subquestions (because we need to determine the new qids for the main questions first)
    $aQuestionsMapping = array(); // collect all old and new question codes for replacement
    $oldQIDGIDMap = [];
    /** @var Question[] */
    $importedQuestions = [];
    if (isset($xml->questions)) {
        // There could be surveys without a any questions.
        foreach ($xml->questions->rows->row as $row) {
            $insertdata = array();
            foreach ($row as $key => $value) {
                $insertdata[(string) $key] = (string) $value;
            }

            if (!isset($xml->question_l10ns->rows->row)) {
                if (!in_array($insertdata['language'] ?? null, $aLanguagesSupported)) {
                    continue;
                }
            }
            if ($insertdata['gid'] == 0) {
                continue;
            }
            if (!isset($insertdata['mandatory']) || trim($insertdata['mandatory']) == '') {
                $insertdata['mandatory'] = 'N';
            }

            $iOldSID = (int)$insertdata['sid'];
            $iOldGID = (int)$insertdata['gid'];
            $insertdata['sid'] = $iNewSID;
            $insertdata['gid'] = $aGIDReplacements[$insertdata['gid']];
            $iOldQID = (int)$insertdata['qid']; // save the old qid
            $oldQIDGIDMap[$iOldQID] = $iOldGID;
            unset($insertdata['qid']);

            // now translate any links
            if (!isset($xml->question_l10ns->rows->row)) {
                if ($bTranslateInsertansTags) {
                    $insertdata['question'] = translateLinks('survey', $iOldSID, $iNewSID, $insertdata['question']);
                    $insertdata['help'] = translateLinks('survey', $iOldSID, $iNewSID, $insertdata['help']);
                }
                $oQuestionL10n = new QuestionL10n();
                $oQuestionL10n->question = $insertdata['question'];
                $oQuestionL10n->help = $insertdata['help'];
                $oQuestionL10n->language = $insertdata['language'];
                unset($insertdata['question']);
                unset($insertdata['help']);
                unset($insertdata['language']);
            }
            if (!$bConvertInvalidQuestionCodes) {
                $sScenario = 'archiveimport';
            } else {
                $sScenario = 'import';
            }

            $oQuestion = new Question($sScenario);
            $oQuestion->setAttributes($insertdata, false);

            if (!isset($aQIDReplacements[$iOldQID])) {
                // Try to fix question title for valid question code enforcement
                if (!$oQuestion->validate(array('title'))) {
                    $sOldTitle = $oQuestion->title;
                    $sNewTitle = preg_replace("/[^A-Za-z0-9]/", '', (string) $sOldTitle);
                    if (is_numeric(substr($sNewTitle, 0, 1))) {
                        $sNewTitle = 'q' . $sNewTitle;
                    }

                    $oQuestion->title = $sNewTitle;
                }

                $attempts = 0;
                // Try to fix question title for unique question code enforcement
                $index = 0;
                $rand = mt_rand(0, 1024);
                while (!$oQuestion->validate(array('title'))) {
                    $sNewTitle = 'r' . $rand . 'q' . $index;
                    $index++;
                    $oQuestion->title = $sNewTitle;
                    $attempts++;
                    if ($attempts > 10) {
                        throw new Exception(gT("Error") . ": Failed to resolve question code problems after 10 attempts.<br />");
                    }
                }
                if (!$oQuestion->save()) {
                    throw new Exception(gT("Error while saving: ") . print_r($oQuestion->errors, true));
                }
                if ($supportArchivedFields) {
                    $oldNewFieldRoots["{$iOldSID}X{$iOldGID}X{$iOldQID}"] = "{$oQuestion->sid}X{$oQuestion->gid}X{$oQuestion->qid}";
                }
                $aQIDReplacements[$iOldQID] = $oQuestion->qid;
                $results['questions']++;
                $importedQuestions[$oQuestion->qid] = $oQuestion;
                $questionTypeMap[$oQuestion->qid] = $oQuestion->type;

                // Queue for deferred INSERTANS tag conversion (after all QIDs are mapped)
                if ($signature = getInsertansSignature('Question', $oQuestion)) {
                    $pendingInsertansUpdates[] = $signature;
                }
            }

            // If translate links is disabled, check for old links.
            // We only do it here if the XML doesn't have a question_l10ns section.
            if (!$bTranslateInsertansTags && !isset($xml->question_l10ns->rows->row)) {
                if (checkOldLinks('survey', $iOldSID, $oQuestionL10n->question)) {
                    $results['importwarnings'][] = sprintf(gT("Question %s has outdated links."), CHtml::encode($oQuestion->title));
                }
                if (checkOldLinks('survey', $iOldSID, $oQuestionL10n->help)) {
                    $results['importwarnings'][] = sprintf(gT("Help text for question %s has outdated links."), CHtml::encode($oQuestion->title));
                }
            }

            if (isset($oQuestionL10n)) {
                $oQuestionL10n->qid = $aQIDReplacements[$iOldQID];
                $oQuestionL10n->save();

                // Queue for deferred INSERTANS tag conversion (after all QIDs are mapped)
                if ($signature = getInsertansSignature('QuestionL10n', $oQuestionL10n)) {
                    $pendingInsertansUpdates[] = $signature;
                }

                unset($oQuestionL10n);
            }
            // Set a warning if question title was updated
            if (isset($sNewTitle) && isset($sOldTitle)) {
                $results['importwarnings'][] = sprintf(gT("Question code %s was updated to %s."), CHtml::encode($sOldTitle), CHtml::encode($sNewTitle));
                $aQuestionCodeReplacements[$sOldTitle] = $sNewTitle;
                unset($sNewTitle);
                unset($sOldTitle);
            }

            // question codes in format "38612X105X3011" are collected for replacing
            // Use $aQIDReplacements instead of $oQuestion->qid: for legacy files without
            // a question_l10ns section (< DBVersion 339), each language repeats this row 
            // and $oQuestion is a fresh, unsaved instance on every repeat, so ->qid would
            // be empty and clobber the mapping recorded on the row that actually got saved.
            $aQuestionsMapping['Q' . $iOldQID] = 'Q' . $aQIDReplacements[$iOldQID];
        }
    }

    $oldNewFieldRoots = sortByKeyLengthDescending($oldNewFieldRoots);

    $raids = [];
    // Call once for the entire survey, passing $oldQIDGIDMap so the function
    // uses each ranking question's own old gid (remapped later in the
    // subquestions loop via $aGIDReplacements).  Calling in a per-GID loop
    // was wrong: it injected duplicate subquestion rows (one set per group)
    // and, for legacy XML without 'aid' fields, all duplicates shared the
    // same placeholder qid=0 so only the first was ever saved.
    handleLegacyRankingAnswers(
        $xml,
        $raids,
        $questionTypeMap,
        $iNewSID,
        0, // $iGID unused when $oldQIDGIDMap is provided
        $aQIDReplacements,
        $oldQIDGIDMap
    );

    // Import subquestions -------------------------------------------------------
    /** @var Question[] */
    $importedSubQuestions = [];
    if (isset($xml->subquestions)) {
        foreach ($xml->subquestions->rows->row as $row) {
            $insertdata = array();
            foreach ($row as $key => $value) {
                $insertdata[(string) $key] = (string) $value;
            }

            if (!isset($xml->question_l10ns->rows->row)) {
                if (!in_array($insertdata['language'] ?? null, $aLanguagesSupported)) {
                    continue;
                }
            }
            if ($insertdata['gid'] == 0) {
                continue;
            }
            if (!isset($insertdata['mandatory']) || trim($insertdata['mandatory']) == '') {
                $insertdata['mandatory'] = 'N';
            }
            $iOldSID = $insertdata['sid'];
            $insertdata['sid'] = $iNewSID;
            $insertdata['gid'] = $aGIDReplacements[(int) $insertdata['gid']];
            $iOldQID = (int) $insertdata['qid'];
            $iOldParentQID = $insertdata['parent_qid'];
            $oldQIDGIDMap[$iOldGID] = $iOldQID;
            unset($insertdata['qid']); // save the old qid
            $insertdata['parent_qid'] = $aQIDReplacements[(int) $insertdata['parent_qid']]; // remap the parent_qid
            if (!isset($insertdata['help'])) {
                $insertdata['help'] = '';
            }            // now translate any links
            if (!isset($xml->question_l10ns->rows->row)) {
                if ($bTranslateInsertansTags) {
                    $insertdata['question'] = translateLinks('survey', $iOldSID, $iNewSID, $insertdata['question']);
                    $insertdata['help'] = translateLinks('survey', $iOldSID, $iNewSID, $insertdata['help']);
                }
                $oQuestionL10n = new QuestionL10n();
                $oQuestionL10n->question = $insertdata['question'];
                $oQuestionL10n->help = $insertdata['help'];
                $oQuestionL10n->language = $insertdata['language'];
                unset($insertdata['question']);
                unset($insertdata['help']);
                unset($insertdata['language']);
            }
            if (!$bConvertInvalidQuestionCodes) {
                $sScenario = 'archiveimport';
            } else {
                $sScenario = 'import';
            }

            convertRankingSubquestionType($insertdata, $importedQuestions);

            $oQuestion = new Question($sScenario);
            $oQuestion->setAttributes($insertdata, false);

            if (!isset($aQIDReplacements[$iOldQID])) {
                // Try to fix question title for valid question code enforcement
                if (!$oQuestion->validate(array('title'))) {
                    $sOldTitle = $oQuestion->title;
                    $sNewTitle = preg_replace("/[^A-Za-z0-9]/", '', (string) $sOldTitle);
                    if (is_numeric(substr($sNewTitle, 0, 1))) {
                        $sNewTitle = 'sq' . $sNewTitle;
                    }

                    $oQuestion->title = $sNewTitle;
                }

                $attempts = 0;
                // Try to fix question title for unique question code enforcement
                while (!$oQuestion->validate(array('title'))) {
                    if (!isset($index)) {
                        $index = 0;
                        $rand = mt_rand(0, 1024);
                    } else {
                        $index++;
                    }

                    $sNewTitle = 'r' . $rand . 'sq' . $index;
                    $oQuestion->title = $sNewTitle;
                    $attempts++;

                    if ($attempts > 10) {
                        throw new Exception(gT("Error") . ": Failed to resolve question code problems after 10 attempts.<br />");
                    }
                }
                if (!$oQuestion->save()) {
                    throw new Exception(gT("Error while saving: ") . print_r($oQuestion->errors, true));
                }
                $aQIDReplacements[$iOldQID] = $oQuestion->qid;
                $results['subquestions']++;
                $importedSubQuestions[$oQuestion->qid] = $oQuestion;

                // Queue for deferred INSERTANS tag conversion (after all QIDs are mapped)
                if ($signature = getInsertansSignature('Question', $oQuestion)) {
                    $pendingInsertansUpdates[] = $signature;
                }
            }

            if (($scaleID = intval($insertdata['scale_id'])) > 0) {
                $keys = array_keys($aQuestionsMapping);
                foreach ($keys as $key) {
                    if (strpos($aQuestionsMapping[$key], "Q" . $insertdata['parent_qid'] . "_") === 0) {
                        $parts = explode("_", $aQuestionsMapping[$key]);
                        if (count($parts) === $scaleID + 1) {
                            // Use $aQIDReplacements instead of $oQuestion->qid: for legacy files
                            // without a question_l10ns section, each language repeats this row and
                            // $oQuestion is a fresh, unsaved instance on every repeat, so ->qid would
                            // be empty and clobber the mapping recorded on the saved row.
                            $aQuestionsMapping[$key . "_S" . $iOldQID] = $aQuestionsMapping[$key] . "_S" . $aQIDReplacements[$iOldQID];
                        }
                    }
                }
            } else {
                $aQuestionsMapping['Q' . array_search($insertdata['parent_qid'], $aQIDReplacements) . '_S' . $iOldQID] = 'Q' . $insertdata['parent_qid'] . '_S' . $aQIDReplacements[$iOldQID];
            }

            // If translate links is disabled, check for old links.
            // We only do it here if the XML doesn't have a question_l10ns section.
            if (!$bTranslateInsertansTags && !isset($xml->question_l10ns->rows->row)) {
                if (checkOldLinks('survey', $iOldSID, $oQuestionL10n->question)) {
                    $parentQuestion = $importedQuestions[$insertdata['parent_qid']];
                    $results['importwarnings'][] = sprintf(gT("Subquestion %s of question %s has outdated links."), CHtml::encode($oQuestion->title), CHtml::encode($parentQuestion->title));
                }
            }

            if (isset($oQuestionL10n)) {
                $oQuestionL10n->qid = $aQIDReplacements[$iOldQID];
                $oQuestionL10n->save();

                // Queue for deferred INSERTANS tag conversion (after all QIDs are mapped)
                if ($signature = getInsertansSignature('QuestionL10n', $oQuestionL10n)) {
                    $pendingInsertansUpdates[] = $signature;
                }

                unset($oQuestionL10n);
            }

            // Set a warning if question title was updated
            if (isset($sNewTitle) && isset($sOldTitle)) {
                $results['importwarnings'][] = sprintf(gT("Title of subquestion %s was updated to %s."), CHtml::encode($sOldTitle), CHtml::encode($sNewTitle)); // Maybe add the question title ?
                $aQuestionCodeReplacements[$sOldTitle] = $sNewTitle;
                unset($sNewTitle);
                unset($sOldTitle);
            }
        }
    }

    $newOldQidMapping = array_flip($aQIDReplacements);
    $allImportedQuestions = $importedQuestions + $importedSubQuestions;

    //  Import question_l10ns
    if (isset($xml->question_l10ns->rows->row)) {
        foreach ($xml->question_l10ns->rows->row as $row) {
            $insertdata = array();
            foreach ($row as $key => $value) {
                $insertdata[(string) $key] = (string) $value;
            }
            unset($insertdata['id']);
            // now translate any links
            if ($bTranslateInsertansTags) {
                $insertdata['question'] = isset($insertdata['question']) ? translateLinks('survey', $iOldSID, $iNewSID, $insertdata['question']) : '';
                $insertdata['help'] = isset($insertdata['help']) ? translateLinks('survey', $iOldSID, $iNewSID, $insertdata['help']) : '';
            }
            if (isset($aQIDReplacements[$insertdata['qid']])) {
                $insertdata['qid'] = $aQIDReplacements[$insertdata['qid']];
            } else {
                continue; //Skip invalid question ID
            }

            // question codes in format "38612X105X3011" are collected for replacing
            if (!empty($oQuestion->parentqid)) {
                $aQuestionsMapping['Q' . array_search($oQuestion->parent_qid, $aQIDReplacements) . '_S' . $iOldQID] = 'Q' . $oQuestion->parent_qid . '_S' . $oQuestion->qid;
            }

            $insertdata['question'] = $insertdata['question'] ?? "";
            $insertdata['help'] = $insertdata['help'] ?? "";
            $insertdata['script'] = $insertdata['script'] ?? "";

            $oQuestionL10n = new QuestionL10n();
            $oQuestionL10n->setAttributes($insertdata, false);
            $oQuestionL10n->save();
            // Queue for deferred INSERTANS tag conversion (after all QIDs are mapped)
            if ($signature = getInsertansSignature('QuestionL10n', $oQuestionL10n)) {
                $pendingInsertansUpdates[] = $signature;
            }

            // If translate links is disabled, check for old links.
            if (!$bTranslateInsertansTags) {
                if (checkOldLinks('survey', $iOldSID, $oQuestionL10n->question)) {
                    // The question_l10ns includes L10n data for both questions and subquestions.
                    // If it's a normal question, it should be in $importedQuestions.
                    if (isset($importedQuestions[$insertdata['qid']])) {
                        $question = $importedQuestions[$insertdata['qid']];
                        $results['importwarnings'][] = sprintf(gT("Question %s has outdated links."), CHtml::encode($question->title));
                    } elseif (isset($importedSubQuestions[$insertdata['qid']])) {
                        $subquestion = $importedSubQuestions[$insertdata['qid']];
                        $parentQuestion = $importedQuestions[$subquestion->parent_qid];
                        $results['importwarnings'][] = sprintf(gT("Subquestion %s of question %s has outdated links."), CHtml::encode($subquestion->title), CHtml::encode($parentQuestion->title));
                    }
                }
                if (checkOldLinks('survey', $iOldSID, $oQuestionL10n->help)) {
                    // If it's a normal question, it should be in $importedQuestions. Subquestions are not
                    // supposed to have a help text.
                    if (isset($importedQuestions[$insertdata['qid']])) {
                        $question = $importedQuestions[$insertdata['qid']];
                        $results['importwarnings'][] = sprintf(gT("Help text for question %s has outdated links."), CHtml::encode($question->title));
                    }
                }
            }
        }
    }

    // Import answers ------------------------------------------------------------
    if (isset($xml->answers)) {
        foreach ($xml->answers->rows->row as $row) {
            $insertdata = array();

            foreach ($row as $key => $value) {
                $insertdata[(string) $key] = (string) $value;
            }
            if (isset($xml->answer_l10ns->rows->row) && !empty($insertdata['aid'])) {
                $iOldAID = $insertdata['aid'];
                unset($insertdata['aid']);
            }
            if (!isset($aQIDReplacements[(int) $insertdata['qid']])) {
                continue;
            }

            $insertdata['qid'] = $aQIDReplacements[(int) $insertdata['qid']]; // remap the parent_qid

            if (isset($questionTypeMap[$insertdata['qid']]) && $questionTypeMap[$insertdata['qid']] == Question::QT_R_RANKING) {
                continue;
            }

            if (!isset($xml->answer_l10ns->rows->row)) {
                // now translate any links
                if (!in_array($insertdata['language'] ?? null, $aLanguagesSupported)) {
                    continue;
                }
                if ($bTranslateInsertansTags) {
                    $insertdata['answer'] = translateLinks('survey', $iOldSID, $iNewSID, $insertdata['answer']);
                }
                $oAnswerL10n = new AnswerL10n();
                $oAnswerL10n->answer = fixText(convertLegacyInsertans($insertdata['answer'], $allImportedQuestions, $newOldQidMapping), $allImportedQuestions, $oldNewFieldRoots);
                $oAnswerL10n->language = $insertdata['language'];
                unset($insertdata['answer']);
                unset($insertdata['language']);
            }

            $oAnswer = new Answer();
            $oAnswer->setAttributes($insertdata, false);
            if ($oAnswer->save() && isset($xml->answer_l10ns->rows->row) && isset($iOldAID)) {
                $aAIDReplacements[$iOldAID] = $oAnswer->aid;
            }

            // If translate links is disabled, check for old links.
            // We only do it here if the XML doesn't have a answer_l10ns section.
            if (!$bTranslateInsertansTags && !isset($xml->answer_l10ns->rows->row)) {
                if (checkOldLinks('survey', $iOldSID, $oAnswerL10n->answer)) {
                    $question = $importedQuestions[$insertdata['qid']];
                    $results['importwarnings'][] = sprintf(gT("Answer option %s of question %s has outdated links."), CHtml::encode($insertdata['code']), CHtml::encode($question->title));
                }
            }

            $results['answers']++;
            if (isset($oAnswerL10n)) {
                $oAnswer = Answer::model()->findByAttributes(['qid' => $insertdata['qid'], 'code' => $insertdata['code'], 'scale_id' => $insertdata['scale_id']]);
                if ($oAnswer && isset($oAnswer->aid)) {
                    $oAnswerL10n->aid = $oAnswer->aid;
                }
                $oAnswerL10n->save();
                unset($oAnswerL10n);
            }
        }
    }

    //  Import answer_l10ns
    if (isset($xml->answer_l10ns->rows->row)) {
        foreach ($xml->answer_l10ns->rows->row as $row) {
            $insertdata = array();
            foreach ($row as $key => $value) {
                $insertdata[(string) $key] = (string) $value;
            }
            unset($insertdata['id']);
            // now translate any links
            if ($bTranslateInsertansTags) {
                $insertdata['answer'] = translateLinks('survey', $iOldSID, $iNewSID, $insertdata['answer']);
            }
            if (isset($aAIDReplacements[$insertdata['aid']])) {
                $insertdata['aid'] = $aAIDReplacements[$insertdata['aid']];
            } else {
                continue; //Skip invalid answer ID
            }

            if (isset($raids[$insertdata['aid']])) {
                continue;
            }

            $insertdata['answer'] = fixText(convertLegacyInsertans($insertdata['answer'] ?? "", $allImportedQuestions, $newOldQidMapping), $allImportedQuestions, $oldNewFieldRoots);

            $oAnswerL10n = new AnswerL10n();
            $oAnswerL10n->setAttributes($insertdata, false);
            $oAnswerL10n->save();

            // If translate links is disabled, check for old links.
            if (!$bTranslateInsertansTags) {
                if (checkOldLinks('survey', $iOldSID, $oAnswerL10n->answer)) {
                    $question = $importedQuestions[$insertdata['qid']];
                    $results['importwarnings'][] = sprintf(gT("Answer option %s of question %s has outdated links."), CHtml::encode($insertdata['code']), CHtml::encode($question->title));
                }
            }
        }
    }

    // Import questionattributes -------------------------------------------------
    if (isset($xml->question_attributes)) {
        // Only needed to copy the translatable attributes of files older than DB version 156 to each language
        $aAllAttributes = $iDBVersion < 156 ? QuestionAttribute::getAllAttributesSettings() : [];
        /** @var array<integer,array<string,mixed>> List of "answer order" related attributes, grouped by qid */
        $answerOrderAttributes = [];
        importQuestionThemeAttributes($xml, $aQIDReplacements);
        foreach ($xml->question_attributes->rows->row as $row) {
            $insertdata = array();
            foreach ($row as $key => $value) {
                $insertdata[(string) $key] = (string) $value;
            }

            // take care of renaming of date min/max adv. attributes fields
            if ($iDBVersion < 170) {
                if (isset($insertdata['attribute'])) {
                    if ($insertdata['attribute'] == 'dropdown_dates_year_max') {
                        $insertdata['attribute'] = 'date_max';
                    }

                    if ($insertdata['attribute'] == 'dropdown_dates_year_min') {
                        $insertdata['attribute'] = 'date_min';
                    }
                }
            }

            unset($insertdata['qaid']);
            if (!isset($aQIDReplacements[(int) $insertdata['qid']])) {
                continue;
            }

            $insertdata['qid'] = $aQIDReplacements[(int) $insertdata['qid']]; // remap the qid

            // Skip translated attributes in languages not used by the survey
            if (!empty($insertdata['language']) && !in_array($insertdata['language'], $aLanguagesSupported)) {
                continue;
            }

            // The question theme was already set by importQuestionThemeAttributes()
            if ($insertdata['attribute'] == 'question_template') {
                continue;
            }

            // Keep "answer order" related attributes in an array to process later (because we need to combine two attributes)
            if (
                $insertdata['attribute'] == 'alphasort'
                || (
                    $insertdata['attribute'] == 'random_order'
                    && in_array($importedQuestions[$insertdata['qid']]->type, ['!', 'L', 'O', 'R'])
                )
            ) {
                $answerOrderAttributes[$insertdata['qid']][$insertdata['attribute']] = $insertdata['value'];
                continue;
            }

            if ($iDBVersion < 156 && isset($aAllAttributes[$insertdata['attribute']]['i18n']) && $aAllAttributes[$insertdata['attribute']]['i18n']) {
                foreach ($aLanguagesSupported as $sLanguage) {
                    $insertdata['language'] = $sLanguage;

                    $questionAttribute = new QuestionAttribute();
                    $questionAttribute->attributes = $insertdata;
                    if (!$questionAttribute->save()) {
                        throw new Exception(gT("Error") . ": Failed to insert data[7]<br />");
                    }
                }
            } else {
                $questionAttribute = new QuestionAttribute();
                $questionAttribute->attributes = $insertdata;
                if (!$questionAttribute->save()) {
                    throw new Exception(gT("Error") . ": Failed to insert data[8]<br />");
                }
            }
            checkWrongQuestionAttributes($insertdata['qid']);
            $results['question_attributes']++;
        }

        // Process "answer order" attributes
        foreach ($answerOrderAttributes as $importedQid => $questionAttributes) {
            if (!empty($questionAttributes['random_order'])) {
                $insertdata = [
                    'qid' => $importedQid,
                    'attribute' => 'answer_order',
                    'value' => 'random',
                ];
                App()->db->createCommand()->insert('{{question_attributes}}', $insertdata);
                $results['question_attributes']++;
                continue;
            }
            if (!empty($questionAttributes['alphasort'])) {
                $insertdata = [
                    'qid' => $importedQid,
                    'attribute' => 'answer_order',
                    'value' => 'alphabetical',
                ];
                App()->db->createCommand()->insert('{{question_attributes}}', $insertdata);
                $results['question_attributes']++;
            }
        }
    }

    convertLegacyMapQuestions($importedQuestions);

    // Import defaultvalues ------------------------------------------------------
    importDefaultValues($xml, $aLanguagesSupported, $aQIDReplacements, $results, $allImportedQuestions, $newOldQidMapping, $oldNewFieldRoots);

    $aOldNewFieldmap = reverseTranslateFieldNames($iOldSID, $iNewSID, $aGIDReplacements, $aQIDReplacements);

    // Import conditions ---------------------------------------------------------
    if (isset($xml->conditions)) {
        $results['conditions'] = 0;
        $oldcqid = 0;
        $oldqidanscode = 0;
        $oldcgid = 0;
        $oldcsid = 0;
        foreach ($xml->conditions->rows->row as $row) {
            $insertdata = array();
            foreach ($row as $key => $value) {
                $insertdata[(string) $key] = (string) $value;
            }
            // replace the qid for the new one (if there is no new qid in the $aQIDReplacements array it mean that this condition is orphan -> error, skip this record)
            if (isset($aQIDReplacements[$insertdata['qid']])) {
                $insertdata['qid'] = $aQIDReplacements[$insertdata['qid']]; // remap the qid
            } else {
                // a problem with this answer record -> don't consider
                continue;
            }
            if (($insertdata['cqid'] != 0) && (!(is_array($insertdata['cqid']) && empty($insertdata['cqid'])))) {
                if (isset($aQIDReplacements[$insertdata['cqid']])) {
                    $oldcqid = $insertdata['cqid']; //Save for cfield transformation
                    $oldcgid = $oldQIDGIDMap[$oldcqid];
                    $insertdata['cqid'] = $aQIDReplacements[$insertdata['cqid']]; // remap the qid
                } else {
                    // a problem with this answer record -> don't consider
                    continue;
                }

                // replace the gid for the new one in the cfieldname(if there is no new gid in the $aGIDReplacements array it means that this condition is orphan -> error, skip this record)
                if (!isset($aGIDReplacements[$oldcgid])) {
                    continue;
                }
            }

            unset($insertdata["cid"]);

            // recreate the cfieldname with the new IDs
            if (trim((string) $insertdata["method"]) == '') {
                $insertdata["method"] = '==';
            }

            if (!empty($insertdata['cfieldname'])) {
                // Detect and preserve the "+" prefix used for M/P subquestion conditions
                $plusPrefix = '';
                $cfieldnameToProcess = $insertdata['cfieldname'];
                if (substr($cfieldnameToProcess, 0, 1) === '+') {
                    $plusPrefix = '+';
                    $cfieldnameToProcess = substr($cfieldnameToProcess, 1);
                }

                if (isset($aQuestionsMapping[$cfieldnameToProcess])) {
                    $insertdata['cfieldname'] = $plusPrefix . $aQuestionsMapping[$cfieldnameToProcess];
                } elseif (strpos($cfieldnameToProcess, 'X') !== false) {
                    $parts = explode('X', $cfieldnameToProcess);
                    $qid = null;
                    $idCandidate = $parts[2];
                    $search = true;
                    $knownFieldName = null;
                    $theQ = null;
                    while ($search && strlen($idCandidate)) {
                        foreach ($aQuestionsMapping as $key => $value) {
                            if (($key === "Q{$idCandidate}") || (strpos($key, "Q{$idCandidate}_") !== false)) {
                                $candidateQid = substr(explode("_", $value)[0], 1);
                                $candidateQ = Question::model()->findByPk($candidateQid);
                                // A stale or malformed mapping entry can point to a qid that
                                // was never imported; skip it and keep shrinking the candidate
                                // instead of crashing on a null question.
                                if ($candidateQ === null) {
                                    continue;
                                }
                                $qid = $candidateQid;
                                $theQ = $candidateQ;
                                $theQuestions = Question::model()->findAll(['condition' => "sid = {$theQ->sid} and gid = {$theQ->gid} and {$theQ->qid} in (qid, parent_qid)"]);
                                $knownFieldName = "{$theQ->sid}X{$theQ->gid}X{$theQ->qid}" . substr($parts[2], strlen($idCandidate));
                                $search = false;
                            }
                        }
                        if ($search) {
                            $idCandidate = substr($idCandidate, 0, strlen($idCandidate) - 1);
                        }
                    }
                    if ($qid) {
                        $insertdata['cfieldname'] = $plusPrefix . getFieldName(Yii::app()->db->tablePrefix . "responses_" . $theQ->sid, $knownFieldName, $theQuestions, $theQ->sid, $theQ->gid);
                    }
                }
            }
            $insertdata['value'] = fixText(
                convertLegacyInsertans(
                    $insertdata['value'],
                    $allImportedQuestions,
                    $newOldQidMapping
                ),
                $allImportedQuestions,
                $oldNewFieldRoots
            );
            // Now process the value and replace @sgqa@ codes
            if (preg_match("/^@(.*)@$/", (string) $insertdata["value"], $cfieldnameInCondValue)) {
                if (isset($aOldNewFieldmap[$cfieldnameInCondValue[1]])) {
                    $newvalue = '@' . $aOldNewFieldmap[$cfieldnameInCondValue[1]] . '@';
                    $insertdata["value"] = $newvalue;
                }
            }

            // now translate any links
            $result = Condition::model()->insertRecords($insertdata);
            if (!$result) {
                throw new Exception(gT("Error") . ": Failed to insert data[10]<br />");
            }
            $results['conditions']++;
        }
    }

    // Import assessments --------------------------------------------------------
    if (isset($xml->assessments)) {
        $aASIDReplacements = [];
        foreach ($xml->assessments->rows->row as $row) {
            $insertdata = array();
            foreach ($row as $key => $value) {
                $insertdata[(string) $key] = (string) $value;
            }
            if (!isset($insertdata['id']) || (int)$insertdata['id'] < 1) {
                continue;
            }
            $oldasid = $insertdata['id'];
            unset($insertdata['id']);

            if (isset($aASIDReplacements[$oldasid])) {
                $insertdata['id'] = $aASIDReplacements[$oldasid];
            }

            if ($insertdata['gid'] > 0) {
                $insertdata['gid'] = $aGIDReplacements[(int) $insertdata['gid']]; // remap the qid
            }

            $insertdata['sid'] = $iNewSID; // remap the survey ID
            // now translate any links
            $insertdata['message'] = $insertdata['message'] ?? "";
            if ($bTranslateInsertansTags) {
                $insertdata['message'] = translateLinks('survey', $iOldSID, $iNewSID, $insertdata['message']);
            }
            $insertdata['message'] = fixText(
                convertLegacyInsertans(
                    $insertdata['message'],
                    $allImportedQuestions,
                    $newOldQidMapping
                ),
                $allImportedQuestions,
                $oldNewFieldRoots
            );

            $result = Assessment::model()->insertRecords($insertdata);
            if (!$result) {
                throw new Exception(gT("Error") . ": Failed to insert data[11]<br />");
            }

            if (!isset($aASIDReplacements[$oldasid])) {
                $aASIDReplacements[$oldasid] = $result->id; // add old and new id to the mapping array
                $results['assessments']++;
            }
        }
    }

    // Import quota --------------------------------------------------------------
    if (isset($xml->quota)) {
        foreach ($xml->quota->rows->row as $row) {
            $insertdata = array();
            foreach ($row as $key => $value) {
                $insertdata[(string) $key] = (string) $value;
            }
            if (!isset($insertdata['id']) || (int)$insertdata['id'] < 1) {
                continue;
            }
            $insertdata['sid'] = $iNewSID; // remap the survey ID
            $oldid = $insertdata['id'];
            unset($insertdata['id']);
            // now translate any links
            $newQuota = new Quota();
            $newQuota->setAttributes($insertdata, false);
            $result = $newQuota->save();
            if (!$result) {
                throw new Exception(gT("Error") . ": Failed to insert data[12]<br />");
            }
            $aQuotaReplacements[$oldid] = getLastInsertID('{{quota}}');
            $results['quota']++;
        }
    }

    // Import quota_members ------------------------------------------------------
    if (isset($xml->quota_members)) {
        $skippedQuotaMembers = 0;
        foreach ($xml->quota_members->rows->row as $row) {
            $quotaMember = new QuotaMember();
            $insertdata = array();
            foreach ($row as $key => $value) {
                $insertdata[(string) $key] = (string) $value;
            }
            if (!isset($insertdata['quota_id']) || (int)$insertdata['quota_id'] < 1) {
                continue;
            }
            // Skip quota rules left over from deleted quotas or questions in the source survey
            if (!isset($aQuotaReplacements[(int) $insertdata['quota_id']]) || !isset($aQIDReplacements[(int) ($insertdata['qid'] ?? 0)])) {
                $skippedQuotaMembers++;
                continue;
            }
            $insertdata['sid'] = $iNewSID; // remap the survey ID
            $insertdata['qid'] = $aQIDReplacements[(int) $insertdata['qid']]; // remap the qid
            $insertdata['quota_id'] = $aQuotaReplacements[(int) $insertdata['quota_id']]; // remap the quota id
            unset($insertdata['id']);
            // now translate any links
            $quotaMember->setAttributes($insertdata, false);

            if (!$quotaMember->validate()) {
                // Display validation errors
                foreach ($quotaMember->errors as $attribute => $errors) {
                    $errorText = '';
                    foreach ($errors as $error) {
                        $errorText .= 'Field "' . $attribute . '": ' . $error . " Value: '{$quotaMember->$attribute}'\n";
                    }
                    throw new Exception(gT("Error:") . " Failed to insert quota rule" . "\n" . $errorText);
                }
            }
            if (!$quotaMember->save()) {
                throw new Exception(gT("Error:") . " Failed to insert quota rule database entry\n");
            }
            $results['quotamembers']++;
        }
        if ($skippedQuotaMembers > 0) {
            $results['importwarnings'][] = sprintf(
                gT("Quota rules not imported because their quota or question is missing in the survey file: %s"),
                $skippedQuotaMembers
            );
        }
    }

    // Batch process INSERTANS conversions to minimize database writes
    processPendingInsertansUpdates($pendingInsertansUpdates, $allImportedQuestions, $newOldQidMapping, $oldNewFieldRoots);
    savePendingInsertansUpdates($pendingInsertansUpdates);

    // Import quota_languagesettings----------------------------------------------
    if (isset($xml->quota_languagesettings)) {
        foreach ($xml->quota_languagesettings->rows->row as $row) {
            $insertdata = array();
            foreach ($row as $key => $value) {
                $insertdata[(string) $key] = (string) $value;
            }
            // Skip language settings of quotas that are missing in the survey file
            if (!isset($insertdata['quotals_quota_id']) || !isset($aQuotaReplacements[(int) $insertdata['quotals_quota_id']])) {
                continue;
            }
            $insertdata['quotals_quota_id'] = $aQuotaReplacements[(int) $insertdata['quotals_quota_id']]; // remap the quota id
            unset($insertdata['quotals_id']);
            $quotaLanguagesSetting = new QuotaLanguageSetting('import');
            $quotaLanguagesSetting->setAttributes($insertdata, false);

            foreach (['quotals_urldescrip', 'quotals_url'] as $field) {
                $fieldValue = $insertdata[$field] ?? "";
                if ($bTranslateInsertansTags) {
                    $fieldValue = translateLinks('survey', $iOldSID, $iNewSID, $fieldValue);
                }
                $quotaLanguagesSetting[$field] = fixText(
                    convertLegacyInsertans(
                        $fieldValue,
                        $allImportedQuestions,
                        $newOldQidMapping
                    ),
                    $allImportedQuestions,
                    $oldNewFieldRoots
                );
            }

            if (!$quotaLanguagesSetting->save()) {
                $header = sprintf(gT("Unable to insert quota language settings for quota %s"), $insertdata['quotals_quota_id']);
                if (isset($insertdata['quotals_language'])) {
                    $header = sprintf(gT("Unable to insert quota language settings for quota %s and language %s"), $insertdata['quotals_quota_id'], $insertdata['quotals_language']);
                }
                $results['importwarnings'][] = CHtml::errorSummary($quotaLanguagesSetting, $header);
            }
            $results['quotals']++;
        }
    }

    // Import survey_url_parameters ----------------------------------------------
    if (isset($xml->survey_url_parameters)) {
        foreach ($xml->survey_url_parameters->rows->row as $row) {
            $insertdata = array();
            foreach ($row as $key => $value) {
                $insertdata[(string) $key] = (string) $value;
            }
            $insertdata['sid'] = $iNewSID; // remap the survey ID
            if (isset($insertdata['targetsqid']) && $insertdata['targetsqid'] != '') {
                $insertdata['targetsqid'] = $aQIDReplacements[(int) $insertdata['targetsqid']]; // remap the qid
            }
            if (isset($insertdata['targetqid']) && $insertdata['targetqid'] != '') {
                $insertdata['targetqid'] = $aQIDReplacements[(int) $insertdata['targetqid']]; // remap the qid
            }
            unset($insertdata['id']);
            $result = SurveyURLParameter::model()->insertRecord($insertdata);
            if (!$result) {
                throw new Exception(gT("Error") . ": Failed to insert data[14]<br />");
            }
            $results['survey_url_parameters']++;
        }
    }

    // Import Survey plugins settings
    if (isset($xml->plugin_settings)) {
        $pluginNamesWarning = array(); // To shown not exist warning only one time.
        foreach ($xml->plugin_settings->rows->row as $row) {
            // Find plugin id
            if (isset($row->name)) {
                $oPlugin = Plugin::model()->find("name = :name", array(":name" => $row->name));
                if ($oPlugin) {
                    $setting = new PluginSetting();
                    $setting->plugin_id = $oPlugin->id;
                    $setting->model = "Survey";
                    $setting->model_id = $iNewSID;
                    $setting->key = (string) $row->key;
                    $setting->value = (string) $row->value;
                    if ($setting->save()) {
                        $results['plugin_settings']++;
                    } else {
                        $results['importwarnings'][] = sprintf(gT("Error when saving %s for plugin %s"), CHtml::encode($row->key), CHtml::encode($row->name));
                    }
                } elseif (!isset($pluginNamesWarning[(string) $row->name])) {
                    $results['importwarnings'][] = sprintf(gT("Plugin %s didn't exist, settings not imported"), CHtml::encode($row->name));
                    $pluginNamesWarning[(string) $row->name] = 1;
                }
            }
        }
    }

    //// Import Survey theme settings
    $aTemplateConfiguration = array();

    // original theme
    if (isset($xml->themes_inherited)) {
        foreach ($xml->themes_inherited->theme as $theme_key => $theme_row) {
            if ((string)$theme_row->template_name === $sTemplateName) {
                $aTemplateConfiguration['theme_original']['options'] = (array)$theme_row->config->options;
                $results['theme_original'] = json_encode($theme_row->config->options);
            }
        }
    }


    if (isset($xml->themes)) {
        // current theme options
        if (!empty($sTemplateName)) {
            $oTemplateConfigurationCurrent = TemplateConfiguration::getInstance($sTemplateName);
            //$oTemplateConfigurationCurrent->bUseMagicInherit = true;
            $aTemplateConfiguration['theme_current']['options'] = json_decode((string) $oTemplateConfigurationCurrent->attributes['options'], true);
        }

        // survey theme options
        foreach ($xml->themes->theme as $theme_key => $theme_row) {
            // skip if theme doesn't exist
            if (!Template::checkIfTemplateExists((string)$theme_row->template_name)) {
                // show warning if survey theme doesn't exist
                if ((string)$theme_row->template_name === $sTemplateName) {
                    $results['template_deleted'] = '1';
                }
                continue;
            }
            // insert into Template configuration table
            $result = TemplateManifest::importManifestLss($iNewSID, $theme_row);
            if ($result) {
                $results['themes']++;
                if ((string)$theme_row->template_name === $sTemplateName) {
                    if (isset($theme_row->config->options)) {
                        $options = $theme_row->config->options;

                        // set each key value to 'inherit' if options are set to 'inherit'
                        if ((string)$options === 'inherit' && isset($aTemplateConfiguration['theme_current']['options'])) {
                            $options = $aTemplateConfiguration['theme_current']['options'];
                            $options = array_fill_keys(array_keys($options), 'inherit');
                        }

                        $aThemeOptionsData = array();
                        foreach ((array)$options as $key => $value) {
                            if ($value == 'inherit') {
                                $sOldValue = $aTemplateConfiguration['theme_original']['options'][$key] ?? '';
                                $sNewValue = $aTemplateConfiguration['theme_current']['options'][$key] ?? '';
                                if (!empty($sOldValue) && !empty($sNewValue) && $sOldValue !== $sNewValue) {
                                    // used to send original theme options data to controller action if client wants to restore original theme options
                                    $aThemeOptionsData[$key] = $aTemplateConfiguration['theme_original']['options'][$key];
                                    // used to display difference between options
                                    $aThemeOptionsDifference = array();
                                    $aThemeOptionsDifference['option'] = $key;
                                    $aThemeOptionsDifference['current_value'] = $aTemplateConfiguration['theme_current']['options'][$key];
                                    $aThemeOptionsDifference['original_value'] = $aTemplateConfiguration['theme_original']['options'][$key];
                                    $results['theme_options_differences'][] = $aThemeOptionsDifference;
                                }
                            }
                        }

                        $results['theme_options_original_data'] = json_encode($aThemeOptionsData);
                    }

                    $aTemplateConfiguration['theme_survey']['options'] = (array)$theme_row->config->options;
                }
            } else {
                $results['importwarnings'][] = gT("Error") . ": Failed to insert data[18]<br />";
            }
        }
    }

    $aOldNewFieldmap = reverseTranslateFieldNames($iOldSID, $iNewSID, $aGIDReplacements, $aQIDReplacements);
    $results['FieldReMap'] = $aOldNewFieldmap;
    LimeExpressionManager::SetSurveyId($iNewSID);
    translateInsertansTags($iNewSID, $iOldSID, $aOldNewFieldmap);
    replaceExpressionCodes($iNewSID, $aQuestionCodeReplacements);
    replaceExpressionCodes($iNewSID, $aQuestionsMapping); // replace question codes in format "38612X105X3011"
    if (count($aQuestionCodeReplacements)) {
        array_unshift($results['importwarnings'], "<span class='warningtitle'>" . gT('Attention: Several question codes were updated. Please check these carefully as the update  may not be perfect with customized expressions.') . '</span>');
    }
    LimeExpressionManager::RevertUpgradeConditionsToRelevance($iNewSID);
    LimeExpressionManager::UpgradeConditionsToRelevance($iNewSID);
    // Warn if the XSS filter disabled expressions in imported texts (unsafe for a filtered user, e.g. entity decoding)
    if (!empty(LSYii_Validators::getDisabledExpressionNotices())) {
        array_unshift($results['importwarnings'], "<span class='warningtitle'>" . gT('Attention: Some expressions in the imported texts were disabled because they could produce unsafe output.') . '</span>');
    }
    return $results;
}

/**
 * Question theme was previously stored as a question attribute ('question_template'), but now it is a normal
 * attribute of the Question model. Sets the theme of the imported questions from these rows before the other
 * attribute rows are imported, as they are sanitized according to the attribute definitions of the theme.
 *
 * @param SimpleXMLElement $xml the imported survey, group or question
 * @param array<integer,integer> $aQIDReplacements new question ids, by old question id
 * @param string[]|null $aLanguagesSupported if set, rows in other languages are skipped like the other attribute rows
 * @return void
 */
function importQuestionThemeAttributes(SimpleXMLElement $xml, array $aQIDReplacements, ?array $aLanguagesSupported = null)
{
    foreach ($xml->question_attributes->rows->row as $row) {
        if ((string) $row->attribute !== 'question_template' || !isset($aQIDReplacements[(int) $row->qid])) {
            continue;
        }
        $sLanguage = (string) $row->language;
        if ($aLanguagesSupported !== null && $sLanguage !== '' && !in_array($sLanguage, $aLanguagesSupported)) {
            continue;
        }
        $oQuestion = Question::model()->findByPk($aQIDReplacements[(int) $row->qid]);
        if (!empty($oQuestion)) {
            $oQuestion->question_theme_name = (string) $row->value;
            $oQuestion->save();
        }
    }
}

/**
 * This function checks if there are set wrong values ('Y' or 'N') into table
 * question_attributes. These are set to 1 and 0 if needed.
 *
 * @param $questionId
 */
function checkWrongQuestionAttributes($questionId)
{
    //these attributes could be wrongly set to 'Y' or 'N' instead of 1 and 0
    $attributesTobeChecked = [
        'statistics_showgraph',
        'public_statistics',
        'page_break',
        'other_numbers_only',
        'other_comment_mandatory',
        'hide_tip',
        'hidden',
        'exclude_all_others_auto',
        'commented_checkbox_auto',
        'num_value_int_only',
        'alphasort',
        'use_dropdown',
        'slider_default_set',
        'slider_layout',
        'slider_middlestart',
        'slider_reset',
        'slider_reversed',
        'slider_showminmax',
        'value_range_allows_missing'
    ];
    $questionAttributes = QuestionAttribute::model()->findAllByAttributes(['qid' => $questionId]);
    foreach ($questionAttributes as $questionAttribute) {
        if (in_array($questionAttribute->attribute, $attributesTobeChecked)) {
            //now check if value is 0 or 1 (if not then reset the wrong values ('Y' or 'N')
            if ($questionAttribute->value === 'Y') {
                $questionAttribute->value = 1;
                $questionAttribute->save();
            } elseif ($questionAttribute->value === 'N') {
                $questionAttribute->value = 0;
                $questionAttribute->save();
            }
        }
    }
}

/**
 * Imports survey participants from a LimeSurvey participant data XML file (.lst).
 *
 * Damaged entries and entries that cannot be saved are skipped and reported as warnings, the other entries are imported.
 *
 * @param string $sFullFilePath Full path of the .lst file
 * @param integer $iSurveyID Survey ID whose participant table receives the data
 * @param boolean $sCreateMissingAttributeFields Whether to create attribute columns that are missing in the participant table
 * @return array Number of imported participants and warnings, or 'error' if the file is not a valid participant data file
 */
function XMLImportTokens($sFullFilePath, $iSurveyID, $sCreateMissingAttributeFields = true)
{
    Yii::app()->loadHelper('database');
    $survey = Survey::model()->findByPk($iSurveyID);
    $xml = loadXMLImportFile($sFullFilePath, $aXMLErrors);
    $sFileName = basename($sFullFilePath);
    $sInvalidFileError = gT("This is not a valid participant data XML file.");
    $results = [];
    $results['warnings'] = array();
    if ($xml === null || $xml->LimeSurveyDocType != 'Tokens') {
        $results['error'] = getInvalidXMLImportFileError($sInvalidFileError, $aXMLErrors, $sFileName);
        return $results;
    }
    $oRows = readXMLImportRows($sFullFilePath, 'tokens', $results['warnings'], $sFileName);
    if ($aXMLErrors && !$oRows->valid()) {
        // Nothing can be imported from the damaged file
        return ['warnings' => [], 'error' => getInvalidXMLImportFileError($sInvalidFileError, $aXMLErrors, $sFileName)];
    }

    if (!isset($xml->tokens->fields)) {
        $results['tokens'] = 0;
        $results['warnings'] = array_merge($results['warnings'], getXMLImportDamageWarnings($aXMLErrors, $sFileName));
        return $results;
    }

    $results['tokens'] = 0;
    $results['tokenfieldscreated'] = 0;

    if ($sCreateMissingAttributeFields) {
        // Get a list with all fieldnames in the XML
        $aXLMFieldNames = array();
        foreach ($xml->tokens->fields->fieldname as $sFieldName) {
            $aXLMFieldNames[] = (string) $sFieldName;
        }
        // Get a list of all fieldnames in the survey participant list
        $aTokenFieldNames = Yii::app()->db->getSchema()->getTable($survey->tokensTableName, true);
        $aTokenFieldNames = array_keys($aTokenFieldNames->columns);
        $aFieldsToCreate = array_diff($aXLMFieldNames, $aTokenFieldNames);
        if (!function_exists('db_upgrade_all')) {
            Yii::app()->loadHelper('update.updatedb');
        }

        foreach ($aFieldsToCreate as $sField) {
            if (strpos($sField, 'attribute') !== false) {
                addColumn($survey->tokensTableName, $sField, 'string');
            }
        }
    }

    switchMSSQLIdentityInsert('tokens_' . $iSurveyID, true);
    foreach ($oRows as $iLine => $row) {
        $insertdata = array();

        foreach ($row as $key => $value) {
            $insertdata[(string) $key] = (string) $value;
        }

        $token = Token::create($iSurveyID, 'allowinvalidemail');
        $token->setAttributes($insertdata, false);
        try {
            $bSaved = $token->encryptSave(true);
        } catch (Exception $oException) {
            // A database error, e.g. a duplicate ID: Skip the entry, the message may contain SQL
            Yii::log($oException->getMessage(), CLogger::LEVEL_ERROR, 'application.helpers.import');
            $results['warnings'][] = formatXMLImportWarning($sFileName, $iLine, gT("This entry could not be saved and was skipped."));
            continue;
        }
        if (!$bSaved) {
            $results['warnings'][] = CHtml::errorSummary($token, gT("Skipped participant entry:"));
        } else {
            $results['tokens']++;
        }
    }
    if ($oRows->getReturn() === 0) {
        // The damage is outside the entries
        $results['warnings'] = array_merge($results['warnings'], getXMLImportDamageWarnings($aXMLErrors, $sFileName));
    }
    switchMSSQLIdentityInsert('tokens_' . $iSurveyID, false);
    if (Yii::app()->db->getDriverName() == 'pgsql') {
        try {
            Yii::app()->db->createCommand("SELECT pg_catalog.setval(pg_get_serial_sequence('{{tokens_" . $iSurveyID . "}}', 'tid'), (SELECT MAX(tid) FROM {{tokens_" . $iSurveyID . "}}))")->execute();
        } catch (Exception $oException) {
        };
    }
    return $results;
}


/**
 * Imports responses from a LimeSurvey response data XML file (.lsr).
 * Damaged entries and entries that cannot be saved are skipped and reported as warnings, the other entries are imported.
 *
 * @param string $sFullFilePath Full path of the .lsr file
 * @param integer $iSurveyID Survey ID whose response table receives the data
 * @param array $aFieldReMap Map of old field names to new field names after the survey import
 * @return array Number of imported responses and warnings, or 'error' if the file is not a valid response data file
 */
function XMLImportResponses($sFullFilePath, $iSurveyID, $aFieldReMap = array())
{
    $qidMetadata = null;
    Yii::app()->loadHelper('database');
    $survey = Survey::model()->findByPk($iSurveyID);

    $results = [];
    $results['responses'] = 0;
    $results['warnings'] = [];

    // Response files can be big: Read them as a stream, not at once
    $aXMLErrors = checkXMLImportFile($sFullFilePath, $sDocType);
    $sFileName = basename($sFullFilePath);
    $sInvalidFileError = gT("This is not a valid response data XML file.");
    if ($sDocType !== 'Responses') {
        $results['error'] = getInvalidXMLImportFileError($sInvalidFileError, $aXMLErrors, $sFileName);
        return $results;
    }

    $rankings = [];
    foreach ($survey->questions as $q) {
        if ((!$q->parent_qid) && ($q->type === Question::QT_R_RANKING)) {
            $rankings[] = "Q{$q->qid}";
        }
    }
    if (Yii::app()->db->schema->getTable($survey->responsesTableName) !== null) {
        // Refresh metadata to make sure it reflects the current survey
        SurveyDynamic::model($iSurveyID)->refreshMetadata();
        $DestinationFields = Yii::app()->db->schema->getTable($survey->responsesTableName)->getColumnNames();
        $oRows = readXMLImportRows($sFullFilePath, 'responses', $results['warnings'], $sFileName);
        if ($aXMLErrors && !$oRows->valid()) {
            // Nothing can be imported from the damaged file
            return ['responses' => 0, 'warnings' => [], 'error' => getInvalidXMLImportFileError($sInvalidFileError, $aXMLErrors, $sFileName)];
        }
        switchMSSQLIdentityInsert('responses_' . $iSurveyID, true);
        foreach ($oRows as $iLine => $row) {
            $aInsertData = array();
            foreach ($row->children() as $sFieldname => $oValue) {
                if ($sFieldname[0] == '_') {
                    $sFieldname = substr($sFieldname, 1);
                }
                $sFieldname = str_replace('-', '#', $sFieldname);
                if (isset($aFieldReMap[$sFieldname])) {
                    $sFieldname = $aFieldReMap[$sFieldname];
                }
                $resolvedFieldname = $sFieldname;
                // An empty element is an empty string, a NULL value has no element at all
                $bEmptyElement = !dom_import_simplexml($oValue)->hasChildNodes();
                $sValue = (string) $oValue;
                if (in_array($sFieldname, $DestinationFields)) {
                    // some old response tables contain invalid column names due to old bugs
                    $aInsertData[$sFieldname] = $sValue;
                } else {
                    // Old SGQA field names (SIDXGIDXQID...) from archives created before LimeSurvey 7
                    if (preg_match('/^\d+X\d+X/', $sFieldname)) {
                        if (!$qidMetadata) {
                            $rawQuestions = Question::model()->findAll("sid = :sid", [":sid" => $iSurveyID]);
                            foreach ($rawQuestions as $rawQuestion) {
                                if (!isset($qidMetadata[$rawQuestion->gid])) {
                                    $qidMetadata[$rawQuestion->gid] = [];
                                }
                                $qid = ($rawQuestion->parent_qid ? $rawQuestion->parent_qid : $rawQuestion->qid);
                                if (!isset($qidMetadata[$rawQuestion->gid][$qid])) {
                                    $qidMetadata[$rawQuestion->gid][$qid] = [];
                                }
                                $qidMetadata[$rawQuestion->gid][$qid][] = $rawQuestion;
                            }
                        }
                        $fieldnameParts = explode("X", $sFieldname);
                        $oldGid = $fieldnameParts[1];
                        $newSid = $iSurveyID;
                        $newGid = substr($aFieldReMap["G" . $oldGid], 1);
                        array_shift($fieldnameParts);
                        array_shift($fieldnameParts);
                        $fieldnameEnd = implode("X", $fieldnameParts);
                        $endIndex = 0;
                        while (($endIndex < strlen($fieldnameEnd)) && (is_numeric($fieldnameEnd[$endIndex]))) {
                            if (!isset($aFieldReMap["Q" . substr($fieldnameEnd, 0, $endIndex + 1)])) {
                                $endIndex++;
                                continue;
                            }
                            $qidCandidate = substr($aFieldReMap["Q" . substr($fieldnameEnd, 0, $endIndex + 1)], 1);
                            $oldFieldName =
                                $newSid .
                                "X" .
                                $newGid .
                                "X" .
                                $qidCandidate;
                            if (strlen($fieldnameEnd) > $endIndex + 1) {
                                $oldFieldName .= substr($fieldnameEnd, $endIndex + 1);
                            }
                            if (!isset($qidMetadata[$newGid][$qidCandidate])) {
                                $endIndex++;
                                continue;
                            }
                            $resolvedFieldname = getFieldName("{{responses_" . $newSid . "}}", $oldFieldName, $qidMetadata[$newGid][$qidCandidate], $newSid, $newGid);
                            $aInsertData[$resolvedFieldname] = $sValue;
                            $endIndex++;
                        }
                    }
                }
                if (!$bEmptyElement) {
                    $root = explode("_", $resolvedFieldname)[0];
                    if (in_array($root, $rankings)) {
                        if (!isset($aInsertData[$root])) {
                            $aInsertData[$root] = [];
                        }
                        if (!is_string($aInsertData[$root])) {
                            $aInsertData[$root][] = $sValue;
                        }
                    }
                }
            }
            foreach ($rankings as $ranking) {
                if (isset($aInsertData[$ranking]) && (!is_string($aInsertData[$ranking]))) {
                    $aInsertData[$ranking] = json_encode($aInsertData[$ranking]);
                }
            }
            try {
                // Very old survey archives may not have a startdate field or no values in the startdate field.
                if (in_array('startdate', $DestinationFields) && (!isset($aInsertData['startdate']) || empty($aInsertData['startdate']))) {
                    $aInsertData['startdate'] = date('1980-01-01 00:00:00');
                }
                SurveyDynamic::sid($iSurveyID);
                $response = new SurveyDynamic();
                $response->setAttributes($aInsertData, false);
                if (!$response->encryptSave()) {
                    throw new Exception("Failed to save response data.");
                }
            } catch (Exception $e) {
                // Skip the response, the message may contain SQL
                Yii::log($e->getMessage(), CLogger::LEVEL_ERROR, 'application.helpers.import');
                $results['warnings'][] = formatXMLImportWarning($sFileName, $iLine, gT("This entry could not be saved and was skipped."));
                continue;
            }
            $results['responses']++;
        }
        if ($oRows->getReturn() === 0) {
            // The damage is outside the entries
            $results['warnings'] = array_merge($results['warnings'], getXMLImportDamageWarnings($aXMLErrors, $sFileName));
        }

        switchMSSQLIdentityInsert('responses_' . $iSurveyID, false);
        if (Yii::app()->db->getDriverName() == 'pgsql') {
            try {
                Yii::app()->db->createCommand("SELECT pg_catalog.setval(pg_get_serial_sequence('" . $survey->responsesTableName . "', 'id'), (SELECT MAX(id) FROM " . $survey->responsesTableName . "))")->execute();
            } catch (Exception $oException) {
            };
        }
        return $results;
    } else {
        $results['warnings'][] = gT("The survey response table could not be created.") . '<br>' . gT("Usually this is caused by having too many (sub-)questions in your survey. Please try removing questions from your survey.");
        return $results;
    }
}

/**
 * This function imports a CSV file into the response table
 * CSV file is deleted during process
 *
 * @param string $sFullFilePath
 * @param integer $iSurveyId
 * @param array $aOptions
 * Return array $result ("errors","warnings","success")
 */
function CSVImportResponses($sFullFilePath, $iSurveyId, $aOptions = array())
{

    // Default optional
    if (!isset($aOptions['bDeleteFistLine'])) {
        $aOptions['bDeleteFistLine'] = true;
    } // By default delete first line (vvimport)
    if (!isset($aOptions['sExistingId'])) {
        $aOptions['sExistingId'] = "ignore";
    } // By default exclude existing id
    if (!isset($aOptions['bNotFinalized'])) {
        $aOptions['bNotFinalized'] = false;
    } // By default don't change finalized part
    if (!isset($aOptions['sCharset']) || !$aOptions['sCharset']) {
        $aOptions['sCharset'] = "utf8";
    }
    if (!isset($aOptions['sSeparator'])) {
        $aOptions['sSeparator'] = "\t";
    }
    if (!isset($aOptions['sQuoted'])) {
        $aOptions['sQuoted'] = "\"";
    }
    // Fix some part
    if (!array_key_exists($aOptions['sCharset'], aEncodingsArray())) {
        $aOptions['sCharset'] = "utf8";
    }

    // Prepare an array of sentence for result
    $CSVImportResult = array();
    $tmpVVFile = fileCsvToUtf8($sFullFilePath, $aOptions['sCharset']);
    $aFileResponses = array();
    while (($aLineResponse = fgetcsv($tmpVVFile, 0, $aOptions['sSeparator'], $aOptions['sQuoted'], "\\")) !== false) {
        $aFileResponses[] = $aLineResponse;
    }
    if (empty($aFileResponses)) {
        $CSVImportResult['errors'][] = sprintf(gT("File is empty or you selected an invalid character set (%s)."), $aOptions['sCharset']);
        return $CSVImportResult;
    }
    if ($aOptions['bDeleteFistLine']) {
        array_shift($aFileResponses);
    }

    $aRealFieldNames = Yii::app()->db->getSchema()->getTable(SurveyDynamic::model($iSurveyId)->tableName())->getColumnNames();
    $aCsvHeader = array_shift($aFileResponses);
    LimeExpressionManager::SetDirtyFlag(); // Be sure survey EM code are up to date
    $aLemFieldNames = LimeExpressionManager::getLEMqcode2sgqa($iSurveyId);
    $aKeyForFieldNames = array(); // An array associated each fieldname with corresponding responses key
    if (empty($aCsvHeader)) {
        $CSVImportResult['errors'][] = gT("File seems empty or has only one line");
        return $CSVImportResult;
    }
    $survey = Survey::model()->findByPk($iSurveyId);
    $rankings = [];
    foreach ($survey->questions as $q) {
        if ((!$q->parent_qid) && ($q->type === Question::QT_R_RANKING)) {
            $index = 1;
            $rankings["Q{$q->qid}"] = [];
            do {
                if (in_array("{$q->title}_{$index}", $aCsvHeader)) {
                    $rankings["Q{$q->qid}"][] = array_search("{$q->title}_{$index}", $aCsvHeader);
                    $index++;
                }
            } while (in_array("{$q->title}_{$index}", $aCsvHeader));
        }
    }
    // Assign fieldname with $aFileResponses[] key
    foreach ($aRealFieldNames as $sFieldName) {
        if (in_array($sFieldName, $aCsvHeader)) {
            // First pass : simple associated
            $aKeyForFieldNames[$sFieldName] = array_search($sFieldName, $aCsvHeader);
        } elseif (in_array($sFieldName, $aLemFieldNames)) {
            // Second pass : LEM associated
            $sLemFieldName = array_search($sFieldName, $aLemFieldNames);
            if (in_array($sLemFieldName, $aCsvHeader)) {
                $aKeyForFieldNames[$sFieldName] = array_search($sLemFieldName, $aCsvHeader);
            } elseif ($aOptions['bForceImport']) {
                // as fallback just map questions in order of appearance

                // find out where the answer data columns start in CSV
                if (!isset($csv_ans_start_index)) {
                    foreach ($aCsvHeader as $i => $name) {
                        if (preg_match('/^\d+X\d+X\d+/', (string) $name)) {
                            $csv_ans_start_index = $i;
                            break;
                        }
                    }
                }
                // find out where the answer data columns start in destination table
                if (!isset($table_ans_start_index)) {
                    foreach ($aRealFieldNames as $i => $name) {
                        if (preg_match('/^\d+X\d+X\d+/', (string) $name)) {
                            $table_ans_start_index = $i;
                            break;
                        }
                    }
                }

                // map answers in order
                if (isset($table_ans_start_index, $csv_ans_start_index)) {
                    $csv_index = (array_search($sFieldName, $aRealFieldNames) - $table_ans_start_index) + $csv_ans_start_index;
                    if ($csv_index < count($aCsvHeader)) {
                        $aKeyForFieldNames[$sFieldName] = $csv_index;
                    } else {
                        $force_import_failed = true;
                        break;
                    }
                }
            }
        }
    }
    // check if forced error failed
    if (isset($force_import_failed)) {
        $CSVImportResult['errors'][] = gT("Import failed: Forced import was requested but the input file doesn't contain enough columns to fill the survey.");
        return $CSVImportResult;
    }

    // make sure at least one answer was imported before committing
    $isAnswerMapped = array_key_exists('id', $aKeyForFieldNames) ? (count($aKeyForFieldNames) > 1) : (count($aKeyForFieldNames) > 0);
    if (!$isAnswerMapped) {
        $CSVImportResult['errors'][] = gT("Import failed: No answers could be mapped.");
        return $CSVImportResult;
    }

    // Now it's time to import
    // Some var to return
    $iNbResponseLine = 0;
    $aResponsesInserted = array();
    $aResponsesUpdated = array();
    $aResponsesError = array();
    $aExistingsId = array();

    $iMaxId = 0; // If we set the id, keep the max
    // Some specific header (with options)
    $iIdKey = array_search('id', $aCsvHeader); // the id is always needed and used a lot
    if (is_int($iIdKey)) {
        unset($aKeyForFieldNames['id']);
        /* Unset it if option is ignore */
        if ($aOptions['sExistingId'] == 'ignore') {
            $iIdKey = false;
        }
    }
    $iSubmitdateKey = array_search('submitdate', $aCsvHeader); // submitdate can be forced to null
    if (is_int($iSubmitdateKey)) {
        unset($aKeyForFieldNames['submitdate']);
    }
    $iIdResponsesKey = (is_int($iIdKey)) ? $iIdKey : 0; // The key for responses id: id column or first column if not exist

    // Import each responses line here
    while ($aResponses = array_shift($aFileResponses)) {
        $iNbResponseLine++;
        $bExistingsId = false;
        if ($iIdKey !== false) {
            $oSurvey = SurveyDynamic::model($iSurveyId)->findByPk($aResponses[$iIdKey]);
            if ($oSurvey) {
                $bExistingsId = true;
                $aExistingsId[] = $aResponses[$iIdKey];
                // Do according to option
                switch ($aOptions['sExistingId']) {
                    case 'replace':
                        SurveyDynamic::model($iSurveyId)->deleteByPk($aResponses[$iIdKey]);
                        SurveyDynamic::sid($iSurveyId);
                        $oSurvey = new SurveyDynamic();
                        break;
                    case 'replaceanswers':
                        break;
                    case 'skip':
                        $oSurvey = false; // Remove existing survey : don't import again
                        break;
                    case 'renumber':
                    default: // Must not happen, keep it in case
                        SurveyDynamic::sid($iSurveyId);
                        $oSurvey = new SurveyDynamic();
                        break;
                }
            } else {
                SurveyDynamic::sid($iSurveyId);
                $oSurvey = new SurveyDynamic();
            }
        } else {
            SurveyDynamic::sid($iSurveyId);
            $oSurvey = new SurveyDynamic();
        }
        if ($oSurvey) {
            // First rule for id and submitdate
            if (is_int($iIdKey)) {
                // Rule for id: only if id exists in vvimport file
                if (!$bExistingsId) {
                    // If not exist : always import it
                    $oSurvey->id = $aResponses[$iIdKey];
                    $iMaxId = ($aResponses[$iIdKey] > $iMaxId) ? $aResponses[$iIdKey] : $iMaxId;
                } elseif ($aOptions['sExistingId'] == 'replace' || $aOptions['sExistingId'] == 'replaceanswers') {
                    // Set it depending with some options
                    $oSurvey->id = $aResponses[$iIdKey];
                }
            }
            if ($aOptions['bNotFinalized']) {
                $oSurvey->submitdate = new CDbExpression('NULL');
            } elseif (is_int($iSubmitdateKey)) {
                if ($aResponses[$iSubmitdateKey] == '{question_not_shown}' || trim((string) $aResponses[$iSubmitdateKey]) == '') {
                    $oSurvey->submitdate = new CDbExpression('NULL');
                } else {
                    // Maybe control valid date : see http://php.net/manual/en/function.checkdate.php#78362 for example
                    $oSurvey->submitdate = $aResponses[$iSubmitdateKey];
                }
            }

            foreach ($aKeyForFieldNames as $sFieldName => $iFieldKey) {
                if ($aResponses[$iFieldKey] == '{question_not_shown}') {
                    $oSurvey->$sFieldName = new CDbExpression('NULL');
                } else {
                    $sResponse = str_replace(array("{quote}", "{tab}", "{cr}", "{newline}", "{lbrace}"), array("\"", "\t", "\r", "\n", "{"), (string) $aResponses[$iFieldKey]);
                    $oSurvey->$sFieldName = $sResponse;
                }
            }

            foreach ($rankings as $key => $json) {
                if (count($json)) {
                    $result = [];
                    foreach ($json as $value) {
                        $result[] = $aResponses[$value];
                    }
                    $oSurvey->$key = json_encode($result);
                }
            }

            //Check if datestamp is set => throws no default error on importing
            if ($oSurvey->hasAttribute('datestamp') && !isset($oSurvey->datestamp)) {
                $oSurvey->datestamp = '1980-01-01 00:00:01';
            }
            //Check if startdate is set => throws no default error on importing
            if ($oSurvey->hasAttribute('startdate') && !isset($oSurvey->startdate)) {
                $oSurvey->startdate = '1980-01-01 00:00:01';
            }

            // We use transaction to prevent DB error
            $oTransaction = Yii::app()->db->beginTransaction();
            try {
                if (isset($oSurvey->id) && !is_null($oSurvey->id)) {
                    switchMSSQLIdentityInsert('responses_' . $iSurveyId, true);
                    $bSwitched = true;
                }
                if ($oSurvey->encryptSave()) {
                    $beforeDataEntryImport = new PluginEvent('beforeDataEntryImport');
                    $beforeDataEntryImport->set('iSurveyID', $iSurveyId);
                    $beforeDataEntryImport->set('oModel', $oSurvey);
                    App()->getPluginManager()->dispatchEvent($beforeDataEntryImport);

                    $oTransaction->commit();
                    if ($bExistingsId && $aOptions['sExistingId'] != 'renumber') {
                        $aResponsesUpdated[] = $aResponses[$iIdResponsesKey];
                    } else {
                        $aResponsesInserted[] = $aResponses[$iIdResponsesKey];
                    }
                } else {
                    // Actually can not be, leave it if we have a $oSurvey->validate() in future release
                    $oTransaction->rollBack();
                    $aResponsesError[] = $aResponses[$iIdResponsesKey];
                }
                if (isset($bSwitched) && $bSwitched == true) {
                    switchMSSQLIdentityInsert('responses_' . $iSurveyId, false);
                    $bSwitched = false;
                }
            } catch (Exception $oException) {
                $oTransaction->rollBack();
                $aResponsesError[] = $aResponses[$iIdResponsesKey];
                // Show some error to user ?
                $CSVImportResult['errors'][] = $oException->getMessage(); // Show it in view
                tracevar($oException->getMessage()); // Show it in console (if debug is set)
            }
        }
    }
    // Fix max next id (for pgsql)
    // mysql dot need fix, but what for mssql ?
    // Do a model function for this can be a good idea (see activate_helper/activateSurvey)
    if (Yii::app()->db->driverName == 'pgsql') {
        $sSequenceName = Yii::app()->db->getSchema()->getTable("{{responses_{$iSurveyId}}}")->sequenceName;
        $iActualSerial = Yii::app()->db->createCommand("SELECT last_value FROM  {$sSequenceName}")->queryScalar();
        if ($iActualSerial < $iMaxId) {
            $sQuery = "SELECT setval(pg_get_serial_sequence('{{responses_{$iSurveyId}}}', 'id'),{$iMaxId},false);";
            try {
                Yii::app()->db->createCommand($sQuery)->execute();
            } catch (Exception $oException) {
            };
        }
    }

    // End of import
    // Construction of returned information
    if ($iNbResponseLine) {
        $CSVImportResult['success'][] = sprintf(gT("%s response lines in your file."), $iNbResponseLine);
    } else {
        $CSVImportResult['errors'][] = gT("No response lines in your file.");
    }
    if (count($aResponsesInserted)) {
        $CSVImportResult['success'][] = sprintf(gT("%s responses were inserted."), count($aResponsesInserted));
        // Maybe add implode aResponsesInserted array
    }
    if (count($aResponsesUpdated)) {
        $CSVImportResult['success'][] = sprintf(gT("%s responses were updated."), count($aResponsesUpdated));
    }
    if (count($aResponsesError)) {
        $CSVImportResult['errors'][] = sprintf(gT("%s responses cannot be inserted or updated."), count($aResponsesError));
    }
    if (count($aExistingsId) && ($aOptions['sExistingId'] == 'skip' || $aOptions['sExistingId'] == 'ignore')) {
        $CSVImportResult['warnings'][] = sprintf(gT("%s responses already exist."), count($aExistingsId));
    }
    return $CSVImportResult;
}


/**
 * Imports response timings from a LimeSurvey timings data XML file (.lsi).
 * Damaged entries and entries that cannot be saved are skipped and reported as warnings, the other entries are imported.
 *
 * @param string $sFullFilePath Full path of the .lsi file
 * @param integer $iSurveyID Survey ID whose timings table receives the data
 * @param array $aFieldReMap Map of old field names to new field names after the survey import
 * @return array Number of imported timing rows and warnings, or 'error' if the file is not a valid timings data file
 */
function XMLImportTimings($sFullFilePath, $iSurveyID, $aFieldReMap = array())
{
    Yii::app()->loadHelper('database');

    $xml = loadXMLImportFile($sFullFilePath, $aXMLErrors);
    $sFileName = basename($sFullFilePath);
    $sInvalidFileError = gT("This is not a valid timings data XML file.");
    $results = [];
    $results['warnings'] = [];
    if ($xml === null || $xml->LimeSurveyDocType != 'Timings') {
        $results['error'] = getInvalidXMLImportFileError($sInvalidFileError, $aXMLErrors, $sFileName);
        return $results;
    }

    $results['responses'] = 0;

    $aLanguagesSupported = array();

    // A damaged file may have lost its language list
    foreach ($xml->languages->language ?? [] as $language) {
        $aLanguagesSupported[] = (string) $language;
    }

    $results['languages'] = count($aLanguagesSupported);
    $oRows = readXMLImportRows($sFullFilePath, 'timings', $results['warnings'], $sFileName);
    if ($aXMLErrors && !$oRows->valid()) {
        // Nothing can be imported from the damaged file
        return ['warnings' => [], 'error' => getInvalidXMLImportFileError($sInvalidFileError, $aXMLErrors, $sFileName)];
    }
    // Return if there are no timing records to import
    if (!$oRows->valid()) {
        return $results;
    }
    switchMSSQLIdentityInsert('timings_' . $iSurveyID, true);
    foreach ($oRows as $iLine => $row) {
        $insertdata = array();

        foreach ($row as $key => $value) {
            if ($key[0] == '_') {
                $key = substr($key, 1);
            }
            if (strpos($key, "X") !== false) {
                $parts = explode("X", $key);
                $prefix = (count($parts) >= 3) ? 'Q' : 'G';
                $key = $prefix . $parts[count($parts) - 1];
            }
            if (isset($aFieldReMap[substr($key, 0, -4)])) {
                $key = $aFieldReMap[substr($key, 0, -4)] . 'time';
            }
            $insertdata[$key] = (string) $value;
        }

        try {
            $bSaved = SurveyTimingDynamic::model($iSurveyID)->insertRecords($insertdata);
        } catch (Exception $oException) {
            // E.g. a field that is not in the timings table, the message may contain SQL
            Yii::log($oException->getMessage(), CLogger::LEVEL_ERROR, 'application.helpers.import');
            $bSaved = false;
        }
        if (!$bSaved) {
            $results['warnings'][] = formatXMLImportWarning($sFileName, $iLine, gT("This entry could not be saved and was skipped."));
            continue;
        }

        $results['responses']++;
    }
    switchMSSQLIdentityInsert('timings_' . $iSurveyID, false);
    if ($oRows->getReturn() === 0) {
        // The damage is outside the entries
        $results['warnings'] = array_merge($results['warnings'], getXMLImportDamageWarnings($aXMLErrors, $sFileName));
    }
    return $results;
}

/**
 * Import survey from an TSV file template that does not require assigning of GID or QID values.
 * If ID's are presented, they would be respected and used
 * Multilanguage imports are supported
 * Original function is changed to allow generating of XML instead of creating database objects directly
 * Generated XML code is send to existing lss import function
 * @param string $sFullFilePath
 * @return string XML data
 *
 * @author TMSWhite
 */
function TSVImportSurvey($sFullFilePath)
{
    $aAttributeList = array(); //QuestionAttribute::getQuestionAttributesSettings();
    $tmp = fileCsvToUtf8($sFullFilePath);

    $rowheaders = fgetcsv($tmp, 0, "\t", '"', "\\");
    $rowheaders = array_map('trim', $rowheaders);
    // remove BOM from the first header cell, if needed
    $rowheaders[0] = preg_replace("/^\W+/", "", $rowheaders[0]);
    if (preg_match('/class$/', $rowheaders[0])) {
        $rowheaders[0] = 'class'; // second attempt to remove BOM
    }

    $adata = array();
    $iHeaderCount = count($rowheaders);
    while (($row = fgetcsv($tmp, 0, "\t", '"', "\\")) !== false) {
        $rowarray = array();
        for ($i = 0; $i < $iHeaderCount; ++$i) {
            $val = ($row[$i] ?? '');
            // if Excel was used, it surrounds strings with quotes and doubles internal double quotes.  Fix that.
            if (preg_match('/^".*"$/', (string) $val)) {
                $val = str_replace('""', '"', substr((string) $val, 1, -1));
            }
            if (mb_strlen((string) $val) > 0) {
                $rowarray[$rowheaders[$i]] = $val;
            }
        }
        $adata[] = $rowarray;
    }
    fclose($tmp);
    /* Check minimal headers */
    $necessaryHeader = ['class', 'name', 'text'];
    if (count(array_diff($necessaryHeader, $rowheaders)) > 0) {
        $results['error'] = gT("The file does not seem to be a valid survey file. The necessary headers are not present.");
        return $results;
    }
    unset($rowheaders);
    unset($rowarray);

    // collect information about survey and its language settings
    $surveyinfo = array();
    $surveyls = array();
    $groups = array();
    $questions = array();
    $attributes = array();
    $seenAttributes = array();
    $aAllAttributes = QuestionAttribute::getAllAttributesSettings();
    $subquestions = array();
    $defaultvalues = array();
    $answers = array();
    $assessments = array();
    $quotas = array();
    $quota_members = array();
    $quota_languagesettings = array();
    $output = array();
    foreach ($adata as $row) {
        if (!isset($row['class'])) {
            continue; // skip blank rows (e.g. a trailing newline in the file)
        }
        switch ($row['class']) {
            case 'S':
                if (isset($row['text']) && $row['name'] != 'datecreated') {
                    $surveyinfo[$row['name']] = $row['text'];
                }
                break;
            case 'SL':
                /*if (!isset($surveyls[$row['language']])) {
                    $surveyls[$row['language']] = array($baselang);
                }*/
                if (isset($row['text'])) {
                    $surveyls[$row['language']][$row['name']] = $row['text'];
                }
                break;
        }
    }
    if (!isset($surveyinfo['language'])) {
        $results['error'] = gT("The file do not seem to be a valid tab-separated-values survey file. No language set.");
        return $results;
    }
    $baselang = $surveyinfo['language']; // the base language

    // Create the survey entry
    $surveyinfo['startdate'] = null;
    $surveyinfo['active'] = 'N';
    // unset($surveyinfo['datecreated']);

    // Set survey group id to 1. Makes no sense to import it without the actual survey group.
    $surveyinfo['gsid'] = 1;

    if (array_key_exists('sid', $surveyinfo)) {
        $iNewSID = $surveyinfo['sid'];
    } else {
        $iNewSID = randomChars(6, '123456789');
    }


    $gidNew = 0;
    $gid = 0;
    $gseq = 1; // group_order
    $qid = 1;
    $qidNew = 0;
    $qseq = 0; // question_order
    $qtype = 'T';
    $aseq = 0; // answer sortorder

    $ginfo = array();
    $qinfo = array();
    $sqinfo = array();
    $asinfo = array();

    /* Keep track of id for group */
    $groupIds = [];
    /* Group id in the file => group id used for the import */
    $fileGroupIds = [];
    /* Keep track of id for question (can come from tsv and can be broken : issue #17980 */
    $questionsIds = [];
    $rownumber = 1;
    $lastglang = '';
    $lastother = 'N';
    $qseq = 1;
    $iGroupcounter = 1;
    foreach ($adata as $row) {
        $rownumber += 1;
        if (!isset($row['class'])) {
            continue; // skip blank rows (e.g. a trailing newline in the file)
        }
        switch ($row['class']) {
            case 'G':
                // insert group
                $group = array();
                $group['sid'] = $iNewSID;
                $gname = ((!empty($row['name']) ? $row['name'] : 'G' . $gseq));
                $glang = (!empty($row['language']) ? $row['language'] : $baselang);
                // when a multi-lang tsv-file without information on the group id/number (old style) is imported,
                // we make up this information by giving a number 0..[numberofgroups-1] per language.
                // the number and order of groups per language should be the same, so we can also import these files
                if ($lastglang != $glang) {
                    //reset counter on language change
                    $iGroupcounter = 0;
                }
                $lastglang = $glang;
                //use group id/number from file. if missing, use an increasing number (s.a.)
                $sGroupseq = (!empty($row['type/scale']) ? $row['type/scale'] : 'G' . $iGroupcounter++);
                $group['group_name'] = $gname;
                $group['grelevance'] = ($row['relevance'] ?? '');
                $group['description'] = ($row['text'] ?? '');
                $group['language'] = $glang;
                $group['randomization_group'] = ($row['random_group'] ?? '');

                // For multi language survey: same gid/sort order across all languages
                if (isset($ginfo[$sGroupseq])) {
                    $gid = $ginfo[$sGroupseq]['gid'];
                    $group['gid'] = $gid;
                    $group['group_order'] = $ginfo[$sGroupseq]['group_order'];
                } else {
                    /* Get the new gid from file if it's number and not already set*/
                    if (!empty($row['id']) && ctype_digit((string) $row['id']) && !in_array($row['id'], $groupIds)) {
                        $gid = $row['id'];
                    } else {
                        $gidNew += 1;
                        $gid = $gidNew;
                    }
                    // Group assessments reference the group id from the file in their related_id column
                    if (!empty($row['id']) && !isset($fileGroupIds[$row['id']])) {
                        $fileGroupIds[$row['id']] = $gid;
                    }
                    $group['gid'] = $gid;
                    $groupIds[] = $gid;
                    $group['group_order'] = $gseq;
                }

                if (!isset($ginfo[$sGroupseq])) {
                    $ginfo[$sGroupseq]['gid'] = $gid;
                    $ginfo[$sGroupseq]['group_order'] = $gseq++;
                }
                $qseq = 0; // reset the question_order

                $groups[] = $group;

                break;

            case 'Q':
                $question = array();
                $question['sid'] = $iNewSID;
                $qtype = ($row['type/scale'] ?? 'T');
                $qname = ($row['name'] ?? 'Q' . $qseq);
                $question['gid'] = $gid;
                $question['type'] = $qtype;
                $question['title'] = $qname;
                $question['question'] = ($row['text'] ?? '');
                $question['relevance'] = ($row['relevance'] ?? '');
                $question['preg'] = ($row['validation'] ?? '');
                $question['help'] = ($row['help'] ?? '');
                $question['language'] = ($row['language'] ?? $baselang);
                $question['mandatory'] = ($row['mandatory'] ?? '');
                $question['encrypted'] = ($row['encrypted'] ?? 'N');
                $lastother = $question['other'] = ($row['other'] ?? 'N'); // Keep trace of other settings for sub question
                $question['same_default'] = ($row['same_default'] ?? 0);
                $question['question_theme_name'] = ($row['question_theme_name'] ?? '');
                $question['same_script'] = ($row['same_script'] ?? 0);
                $question['parent_qid'] = 0;

                // For multi language survey : same name, add the gid to have same name on different gid. Bad for EM.
                $fullqname = 'G' . $gid . '_' . $qname;
                if (isset($qinfo[$fullqname])) {
                    $qseq = $qinfo[$fullqname]['question_order'];
                    $qid = $qinfo[$fullqname]['qid'];
                    $question['qid'] = $qid;
                    $question['question_order'] = $qseq;
                } else {
                    /* Get the new qid from file if it's number and not already set*/
                    if (!empty($row['id']) && ctype_digit((string) $row['id']) && !in_array($row['id'], $questionsIds)) {
                        $qid = $row['id'];
                    } else {
                        $qidNew += 1;
                        $qid = $qidNew;
                    }
                    $question['question_order'] = $qseq;
                    $question['qid'] = $qid;
                    $questionsIds[] = $qid;
                }

                $questions[] = $question;

                if (!isset($qinfo[$fullqname])) {
                    $qinfo[$fullqname]['qid'] = $qid;
                    $qinfo[$fullqname]['question_order'] = $qseq++;
                }
                $aseq = 0; //reset the answer sortorder
                $sqseq = 0; //reset the sub question sortorder
                // insert question attributes
                foreach ($row as $key => $val) {
                    switch ($key) {
                        case 'class':
                        case 'type/scale':
                        case 'name':
                        case 'text':
                        case 'validation':
                        case 'relevance':
                        case 'help':
                        case 'language':
                        case 'mandatory':
                        case 'encrypted':
                        case 'other':
                        case 'same_default':
                        case 'question_theme_name':
                        case 'same_script':
                        case 'default':
                            break;
                        default:
                            if ($key != '' && $val != '') {
                                $attribute = array();
                                $attribute['qid'] = $qid;
                                // check if attribute is a i18n attribute. If yes, set language, else set language to null in attribute table
                                $aAttributeList[$qtype] = QuestionAttribute::getQuestionAttributesSettings($qtype);
                                // The authoritative i18n flag is in the attribute definitions; the type-specific list omits attributes stored on a mismatched question type.
                                $isI18n = !empty($aAttributeList[$qtype][$key]['i18n']) || !empty($aAllAttributes[$key]['i18n']);
                                if ($isI18n) {
                                    $attribute['language'] = ($row['language'] ?? $baselang);
                                } else {
                                    $attribute['language'] = null;
                                }
                                $attribute['attribute'] = $key;
                                $attribute['value'] = $val;

                                // Non-i18n attributes are exported on every language row; keep one per qid/attribute/language.
                                $dedupeKey = $attribute['qid'] . '|' . $key . '|' . ($attribute['language'] ?? '');
                                if (!isset($seenAttributes[$dedupeKey])) {
                                    $seenAttributes[$dedupeKey] = true;
                                    $attributes[] = $attribute;
                                }
                            }
                            break;
                    }
                }

                // insert default value
                if (isset($row['default']) && $row['default'] !== "") {
                    $defaultvalue = array();
                    $defaultvalue['qid'] = $qid;
                    $defaultvalue['sqid'] = '';
                    $defaultvalue['language'] = ($row['language'] ?? $baselang);
                    $defaultvalue['defaultvalue'] = $row['default'];
                    $defaultvalues[] = $defaultvalue;
                }
                break;

            case 'SQ':
                $sqname = ($row['name'] ?? 'SQ' . $sqseq);
                $sqid = '';
                if ($qtype == Question::QT_O_LIST_WITH_COMMENT || $qtype == Question::QT_VERTICAL_FILE_UPLOAD) {
                    ;   // these are fake rows to show naming of comment and filecount fields
                } elseif ($sqname == 'other' && $lastother == "Y") {
                    // If last question have other to Y : it's not a real SQ row
                    if ($qtype == Question::QT_EXCLAMATION_LIST_DROPDOWN || $qtype == Question::QT_L_LIST) {
                        // only used to set default value for 'other' in these cases
                        if (isset($row['default']) && $row['default'] != "") {
                            $defaultvalue = array();
                            $defaultvalue['qid'] = $qid;
                            $defaultvalue['sqid'] = $sqid;
                            $defaultvalue['specialtype'] = 'other';
                            $defaultvalue['language'] = ($row['language'] ?? $baselang);
                            $defaultvalue['defaultvalue'] = $row['default'];
                            $defaultvalues[] = $defaultvalue;
                        }
                    }
                } else {
                    $scale_id = ($row['type/scale'] ?? 0);
                    $subquestion = array();
                    $subquestion['sid'] = $iNewSID;
                    $subquestion['gid'] = $gid;
                    $subquestion['parent_qid'] = $qid;
                    $subquestion['type'] = $qtype;
                    $subquestion['title'] = $sqname;
                    $subquestion['question'] = ($row['text'] ?? '');
                    $subquestion['relevance'] = ($row['relevance'] ?? '');
                    $subquestion['preg'] = ($row['validation'] ?? '');
                    $subquestion['help'] = ($row['help'] ?? '');
                    $subquestion['language'] = ($row['language'] ?? $baselang);
                    $subquestion['mandatory'] = ($row['mandatory'] ?? '');
                    $subquestion['scale_id'] = $scale_id;
                    // For multi language, qid is needed, why not gid. name is not unique.
                    $fullsqname = 'G' . $gid . 'Q' . $qid . '_' . $scale_id . '_' . $sqname;
                    if (isset($sqinfo[$fullsqname])) {
                        $qseq = $sqinfo[$fullsqname]['question_order'];
                        $sqid = $sqinfo[$fullsqname]['sqid'];
                        $subquestion['question_order'] = $qseq;
                        $subquestion['qid'] = $sqid;
                    } else {
                        $subquestion['question_order'] = $qseq;
                        /* Get the new qid from file if it's number and not already set : subquestion are question*/
                        if (!empty($row['id']) && ctype_digit((string) $row['id']) && !in_array($row['id'], $questionsIds)) {
                            $sqid = $row['id'];
                        } else {
                            $qidNew += 1;
                            $sqid = $qidNew;
                        }
                        $subquestion['qid'] = $sqid;
                        $questionsIds[] = $sqid;
                    }
                    $subquestions[] = $subquestion;

                    if (!isset($sqinfo[$fullsqname])) {
                        $sqinfo[$fullsqname]['question_order'] = $qseq++;
                        $sqinfo[$fullsqname]['sqid'] = $sqid;
                    }

                    // insert default value
                    if (isset($row['default']) && $row['default'] != "") {
                        $defaultvalue = array();
                        $defaultvalue['qid'] = $qid;
                        $defaultvalue['sqid'] = $sqid;
                        $defaultvalue['scale_id'] = $scale_id;
                        $defaultvalue['language'] = ($row['language'] ?? $baselang);
                        $defaultvalue['defaultvalue'] = $row['default'];
                        $defaultvalues[] = $defaultvalue;
                    }
                }
                break;
            case 'A':
                $answer = array();
                $answer['qid'] = $qid;
                $answer['code'] = ($row['name'] ?? 'A' . $aseq);
                $answer['answer'] = ($row['text'] ?? '');
                $answer['scale_id'] = ($row['type/scale'] ?? 0);
                $answer['language'] = ($row['language'] ?? $baselang);
                $answer['assessment_value'] = (int) ($row['assessment_value'] ?? '');
                $answer['sortorder'] = ++$aseq;
                $answers[] = $answer;
                break;
            case 'AS':
                $assessment = array();
                $assessment['sid'] = $iNewSID;
                $assessment['scope'] = $row['type/scale'] ?? '';
                if ($assessment['scope'] !== 'G') {
                    $assessment['gid'] = 0;
                } elseif (isset($row['related_id']) && isset($fileGroupIds[$row['related_id']])) {
                    $assessment['gid'] = $fileGroupIds[$row['related_id']];
                } else {
                    // No group id in the file: Use the group of the previous group row
                    $assessment['gid'] = $gid;
                }
                $assessment['name'] = $row['name'] ?? '';
                $assessment['minimum'] = $row['min_num_value'] ?? '';
                $assessment['maximum'] = $row['max_num_value'] ?? '';
                $assessment['message'] = $row['text'] ?? '';
                $assessment['language'] = $row['language'] ?? '';
                $assessment['id'] = $row['id'] ?? '';
                $assessments[] = $assessment;
                break;
            case 'QTA':
                $quota = array();
                $quota['id'] = $row['id'] ?? '';
                $quota['sid'] = $iNewSID;
                $quota['name'] = $row['name'] ?? '';
                $quota['qlimit'] = $row['mandatory'] ?? '';
                $quota['action'] = $row['other'] ?? '';
                $quota['active'] = $row['default'] ?? '';
                $quota['autoload_url'] = $row['same_default'] ?? '';
                $quotas[] = $quota;
                break;
            case 'QTAM':
                $quota_member = array();
                $quota_member['quota_id'] = $row['related_id'] ?? '';
                $quota_member['sid'] = $iNewSID;
                $quota_member['qid'] = $qid;
                $quota_member['code'] = $row['name'] ?? '';
                $quota_members[] = $quota_member;
                break;
            case 'QTALS':
                $quota_languagesetting = array();
                $quota_languagesetting['quotals_quota_id'] = $row['related_id'] ?? '';
                $quota_languagesetting['quotals_language'] = $row['language'] ?? '';
                //$quota_languagesetting['quotals_name'] = isset($row['name'])?$row['name']:'';
                $quota_languagesetting['quotals_message'] = $row['relevance'] ?? '';
                $quota_languagesetting['quotals_url'] = $row['text'] ?? '';
                $quota_languagesetting['quotals_urldescrip'] = $row['help'] ?? '';
                $quota_languagesettings[] = $quota_languagesetting;
                break;
            case 'C':
                $condition = array();
                $condition['qid'] = $qid;
                $condition['scenario'] = $row['type/scale'];
                $condition['cqid'] = $row['related_id'] ?? '';
                $condition['cfieldname'] = $row['name'];
                $condition['method'] = $row['relevance'];
                $condition['value'] = $row['text'] ?? '';
                $conditions[] = $condition;
                break;
        }
    }
    unset($adata);
    // combine all xml data into $output variable
    if (!empty($surveyinfo)) {
        $output['surveys']['fields']['fieldname'] = array_keys($surveyinfo);
        $output['surveys']['rows']['row'] = $surveyinfo;
    }

    if (!empty($surveyls)) {
        $output['surveys_languagesettings']['fields']['fieldname'] = array_keys($surveyls[$baselang]);
        $output['surveys_languagesettings']['rows']['row'] = $surveyls;
    }

    if (!empty($groups)) {
        $output['groups']['fields']['fieldname'] = array_keys($groups[0]);
        $output['groups']['rows']['row'] = $groups;
    }

    if (!empty($questions)) {
        $output['questions']['fields']['fieldname'] = array_keys($questions[0]);
        $output['questions']['rows']['row'] = $questions;
    }

    if (!empty($attributes)) {
        $output['question_attributes']['fields']['fieldname'] = array_keys($attributes[0]);
        $output['question_attributes']['rows']['row'] = $attributes;
    }

    if (!empty($defaultvalues)) {
        $output['defaultvalues']['fields']['fieldname'] = array_keys($defaultvalues[0]);
        $output['defaultvalues']['rows']['row'] = $defaultvalues;
    }

    if (!empty($subquestions)) {
        $output['subquestions']['fields']['fieldname'] = array_keys($subquestions[0]);
        $output['subquestions']['rows']['row'] = $subquestions;
    }

    if (!empty($answers)) {
        $output['answers']['fields']['fieldname'] = array_keys($answers[0]);
        $output['answers']['rows']['row'] = $answers;
    }

    if (!empty($assessments)) {
        $output['assessments']['fields']['fieldname'] = array_keys($assessments[0]);
        $output['assessments']['rows']['row'] = $assessments;
    }


    if (!empty($quotas)) {
        $output['quota']['fields']['fieldname'] = array_keys($quotas[0]);
        $output['quota']['rows']['row'] = $quotas;
    }

    if (!empty($quota_members)) {
        $output['quota_members']['fields']['fieldname'] = array_keys($quota_members[0]);
        $output['quota_members']['rows']['row'] = $quota_members;
    }

    if (!empty($quota_languagesettings)) {
        $output['quota_languagesettings']['fields']['fieldname'] = array_keys($quota_languagesettings[0]);
        $output['quota_languagesettings']['rows']['row'] = $quota_languagesettings;
    }

    if (!empty($conditions)) {
        $output['conditions']['fields']['fieldname'] = array_keys($conditions[0]);
        $output['conditions']['rows']['row'] = $conditions;
    }

    // generate xml document
    $xml = createXMLfromData($output);
    // send xml document into XMLImportSurvey function and display results
    return XMLImportSurvey('null', $xml);
}

function createXMLfromData($aData = array())
{
    // get survey languages
    $surveylanguage = array_key_exists('language', $aData['surveys']['rows']['row']) ? (array)$aData['surveys']['rows']['row']['language'] : array('en');
    $surveyAdditionalLanguages = array_key_exists('additional_languages', $aData['surveys']['rows']['row']) && !empty($aData['surveys']['rows']['row']['additional_languages']) ? explode(' ', (string) $aData['surveys']['rows']['row']['additional_languages']) : array();
    if (count($surveyAdditionalLanguages) == 0) {
        $surveylanguages = $surveylanguage;
    } else {
        $surveylanguages = array_merge($surveylanguage, $surveyAdditionalLanguages);
    }
    $i = 0;
    if (array_key_exists('surveys_languagesettings', $aData)) {
        foreach ($aData['surveys_languagesettings']['rows']['row'] as $language => $value) {
            if (!array_key_exists('surveyls_title', $value)) {
                $aData['surveys_languagesettings']['rows']['row'][$language]['surveyls_title'] = 'Missing Title';
            }
            if (!array_key_exists('surveyls_language', $value)) {
                $aData['surveys_languagesettings']['rows']['row'][$language]['surveyls_language'] = $language;
            }
            $i += 1;
        }
    }
    $xml = new XMLWriter();
    $xml->openMemory();
    $xml->setIndent(true);

    //header
    $xml->startDocument('1.0', 'UTF-8');
    $xml->startElement('document');
    $xml->writeElement('LimeSurveyDocType', 'Survey');
    $xml->writeElement('DBVersion', App()->getConfig("DBVersion"));

    $xml->startElement('languages');
    foreach ($surveylanguages as $surveylanguage) {
        $xml->writeElement('language', $surveylanguage);
    }
    $xml->endElement();

    $index3 = 0;
    foreach ($aData as $key1 => $value1) {
        $xml->startElement($key1);
        foreach ($value1 as $key2 => $value2) {
            $xml->startElement($key2);
            foreach ($value2 as $key3 => $value3) {
                $index3 = 0;
                if (is_array($value3)) {
                    foreach ($value3 as $key4 => $value4) {
                        if (is_array($value4)) {
                            //$xml->startElement('row');
                            $xml->startElement($key3);
                            foreach ($value4 as $key5 => $value5) {
                                if (!is_array($value5)) {
                                    $xml->startElement($key5);
                                    $xml->writeCdata((string) $value5);
                                    $xml->endElement();
                                }
                            }
                            $xml->endElement();
                        } else {
                            if (is_integer($key4)) {
                                $xml->writeElement($key3, $value4);
                            } else {
                                if ($key3 == 'row') {
                                    if ($index3 === 0) {
                                        $xml->startElement($key3);
                                    }
                                    $xml->startElement($key4);
                                    $xml->writeCdata((string) $value4);
                                    $xml->endElement();
                                    $index3 += 1;
                                    if ($index3 === count($value3)) {
                                        $xml->endElement();
                                    }
                                } else {
                                    $xml->writeElement($key3, $key4);
                                }
                            }
                        }
                    }
                } else {
                }
            }
            $xml->endElement();
        }
        $xml->endElement();
    }

    $xml->endElement();
    $xml->endDocument();
    return $xml->outputMemory(true);
}

/**
 * Import default values inside $xml, record process in $results
 * Also imports defaultvalue_l10ns.
 *
 * @param SimpleXMLElement $xml
 * @param string[] $aLanguagesSupported Languages to import, translations in any other language are skipped
 * @param array<int,int> $aQIDReplacements Map of old question IDs to new question IDs
 * @param array &$results
 * @param Question[] $allImportedQuestions Imported questions and subquestions, indexed by new question ID
 * @param array<int,int> $newOldQidMapping Map of new question IDs to old question IDs
 * @param array<string,string> $oldNewFieldRoots Map of old field name roots to new field name roots
 * @return void
 */
function importDefaultValues(SimpleXMLElement $xml, $aLanguagesSupported, $aQIDReplacements, array &$results, $allImportedQuestions = [], $newOldQidMapping = [], $oldNewFieldRoots = [])
{
    // Default value id replacements
    $aDvidReplacements = [];

    if (isset($xml->defaultvalues)) {
        $results['defaultvalues'] = 0;
        $aInsertData = array();
        foreach ($xml->defaultvalues->rows->row as $row) {
            $insertdata = array();
            foreach ($row as $key => $value) {
                $insertdata[(string) $key] = (string) $value;
            }
            if (isset($xml->defaultvalue_l10ns->rows->row) && !empty($insertdata['dvid'])) {
                $iDvidOld = $insertdata['dvid'];
                unset($insertdata['dvid']);
            }
            if (!isset($aQIDReplacements[(int) $insertdata['qid']])) {
                continue;
            }

            $insertdata['qid'] = $aQIDReplacements[(int) $insertdata['qid']]; // remap the qid
            if (isset($aQIDReplacements[(int) $insertdata['sqid']])) {
                // remap the subquestion id
                $insertdata['sqid'] = $aQIDReplacements[(int) $insertdata['sqid']];
            }

            if (!isset($xml->defaultvalue_l10ns->rows->row)) {
                if (!in_array($insertdata['language'] ?? '', $aLanguagesSupported)) {
                    continue;
                }

                $aInsertData[$insertdata['qid']][$insertdata['scale_id']][$insertdata['sqid']][$insertdata['specialtype']][$insertdata['language']] = [$insertdata['defaultvalue']];
            } else {
                $defaultValue = new DefaultValue();
                $defaultValue->setAttributes($insertdata, false);
                if ($defaultValue->save()) {
                    if ($iDvidOld > 0) {
                        $aDvidReplacements[$iDvidOld] = $defaultValue->dvid;
                    }
                } else {
                    throw new Exception(gT("Error") . ": Failed to insert data[9]<br />");
                }
                $results['defaultvalues']++;
            }
        }

        // insert default values from LS v3 which doesn't have defaultvalue_l10ns
        if (!empty($aInsertData)) {
            foreach ($aInsertData as $qid => $aQid) {
                foreach ($aQid as $scaleId => $aScaleId) {
                    foreach ($aScaleId as $sqid => $aSqid) {
                        foreach ($aSqid as $specialtype => $aSpecialtype) {
                            $oDefaultValue = new DefaultValue();
                            $oDefaultValue->setAttributes(array('qid' => $qid, 'scale_id' => $scaleId, 'sqid' => $sqid, 'specialtype' => $specialtype), false);
                            if ($oDefaultValue->save()) {
                                $results['defaultvalues']++;
                                foreach ($aSpecialtype as $language => $defaultvalue) {
                                    $oDefaultValueL10n = new DefaultValueL10n();
                                    $oDefaultValueL10n->dvid = $oDefaultValue->dvid;
                                    $oDefaultValueL10n->language = $language;
                                    $oDefaultValueL10n->defaultvalue = $defaultvalue[0];
                                    $oDefaultValueL10n->save();
                                    unset($oDefaultValueL10n);
                                }
                            }
                        }
                    }
                }
            }
        }
    }

    // Import defaultvalue_l10ns ------------------------------------------------------
    if (isset($xml->defaultvalue_l10ns)) {
        foreach ($xml->defaultvalue_l10ns->rows->row as $row) {
            $insertdata = array();
            foreach ($row as $key => $value) {
                $insertdata[(string) $key] = (string) $value;
            }
            if (!in_array($insertdata['language'] ?? null, $aLanguagesSupported)) {
                continue; // Skip languages not used by the survey
            }
            $insertdata['dvid'] = $aDvidReplacements[$insertdata['dvid']];
            unset($insertdata['id']);

            $insertdata['defaultvalue'] = fixText(convertLegacyInsertans($insertdata['defaultvalue'] ?? "", $allImportedQuestions, $newOldQidMapping), $allImportedQuestions, $oldNewFieldRoots);

            $oDefaultValueL10n = new DefaultValueL10n();
            $oDefaultValueL10n->setAttributes($insertdata, false);
            if (!$oDefaultValueL10n->save()) {
                throw new Exception(gT("Error") . ": Failed to insert data[19]<br />");
            }
        }
    }
}

/**
 * Read a csv file and return a tmp resources to same file in utf8
 * CSV file is deleted during process
 *
 * @param string $fullfilepath
 * @param string $encoding from
 * @return resource
 */
function fileCsvToUtf8($fullfilepath, $encoding = 'auto')
{
    $handle = fopen($fullfilepath, 'r');
    if ($handle === false) {
        throw new Exception("Can't open file");
    }
    $aEncodings = aEncodingsArray();
    if (!array_key_exists($encoding, $aEncodings)) {
        $encoding = 'auto';
    }
    if ($encoding == 'auto') {
        $bom = fread($handle, 2);
        rewind($handle);
        // Excel tends to save CSV as UTF-16, which PHP does not properly detect
        if ($bom === chr(0xff) . chr(0xfe) || $bom === chr(0xfe) . chr(0xff)) {
            // UTF16 Byte Order Mark present
            $encoding = 'UTF-16';
        } else {
            $file_sample = (string) fread($handle, 10000) . 'e'; //read first 1000 bytes
            // + e is a workaround for mb_string bug
            rewind($handle);
            $encoding = mb_detect_encoding(
                $file_sample,
                'UTF-8, UTF-7, ASCII, EUC-JP,SJIS, eucJP-win, SJIS-win, JIS, ISO-2022-JP'
            );
        }
        if ($encoding === false) {
            $encoding = 'utf8';
        }
    }
    if ($encoding != 'utf8' && $encoding != 'UTF-8') {
        stream_filter_append($handle, 'convert.iconv.' . $encoding . '/UTF-8');
    }

    $file = stream_get_contents($handle);
    fclose($handle);
    // fix Excel non-breaking space
    $file = str_replace("0xC20xA0", ' ', $file);
    // Replace all different newlines styles with \n
    $file = preg_replace('~\R~u', "\n", $file);
    $tmp = fopen('php://temp', 'r+');
    fwrite($tmp, $file);
    // Release the file, otherwise it will stay in memory
    unset($file);
    // Delete not needed file
    unlink($fullfilepath);
    /* Return the temporary resource */
    rewind($tmp);
    return $tmp;
}

/**
 * Generates the INSERTANS conversion queue signature for a model
 *
 * Different models have different primary key structures:
 * - QuestionL10n: ['id' => id, 'language' => language]
 * - SurveyLanguageSetting: ['surveyls_survey_id' => sid, 'surveyls_language' => language]
 *
 * @param string $modelClass The model class name
 * @param mixed $model The model instance or data
 * @param array $fields Array of field names to convert
 * @return array|null The queue signature or null if model type not supported
 */
function getInsertansSignature($modelClass, $model)
{
    switch ($modelClass) {
        case 'Question':
            $idCriteria = ['qid' => $model->qid];
            $fields = ['relevance' => $model->relevance];
            break;
        case 'QuestionL10n':
            $idCriteria = [
                'id'       => $model->id,
                'language' => $model->language,
            ];
            $fields = [
                'question' => $model->question,
                'help'     => $model->help,
                'script'   => $model->script,
            ];
            break;
        case 'QuestionGroupL10n':
            $idCriteria = [
                'id' => $model->id,
                'language' => $model->language
            ];
            $fields = [
                'group_name' => $model->group_name,
                'description' => $model->description
            ];
            break;
        case 'SurveyLanguageSetting':
            $idCriteria = [
                'surveyls_survey_id' => $model->surveyls_survey_id,
                'surveyls_language'  => $model->surveyls_language,
            ];
            $fields = [
                'surveyls_urldescription' => $model->surveyls_urldescription,
                'surveyls_url'            => $model->surveyls_url,
            ];
            break;
        default:
            return null;
    }

    return [
        'model'    => $modelClass,
        'criteria' => $idCriteria,
        'fields'   => $fields,
    ];
}

/**
 * Processes pending INSERTANS conversions for queued records
 *
 * This function handles the batch processing of INSERTANS tag conversions
 * that need to be deferred until all question IDs are mapped.
 *
 * @param array $pendingInsertansUpdates Array of records with INSERTANS tags to convert
 * @param array $allImportedQuestions The cached imported questions
 * @param array $surveyQidMap Map of old question IDs to new question IDs
 * @param array $oldNewFieldRoot Mapping between old and new representations of deprecated fieldname roots
 * @return void
 */
function processPendingInsertansUpdates(&$pendingInsertansUpdates, $allImportedQuestions, $surveyQidMap, $oldNewFieldRoot = [])
{
    $onlyChangedModels = [];
    foreach ($pendingInsertansUpdates as $record) {
        $modelClass = $record['model'];
        $idCriteria = $record['criteria'];

        $models = $modelClass::model()->findAllByAttributes($idCriteria);

        if (!empty($models)) {
            foreach ($models as $model) {
                $changed = false;
                foreach ($record['fields'] as $fieldName => $fieldValue) {
                    if ($fieldValue) {
                        $convertedValue = convertLegacyInsertans($fieldValue, $allImportedQuestions, $surveyQidMap);
                        if (count($oldNewFieldRoot)) {
                            $convertedValue = fixText($convertedValue, $allImportedQuestions, $oldNewFieldRoot);
                        }
                        if ($fieldValue != $convertedValue) {
                            $model->$fieldName = $convertedValue;
                            $changed = true;
                        }
                    }
                }
                if ($changed) {
                    $onlyChangedModels[] = $model;
                }
            }
        }
    }
    $pendingInsertansUpdates = $onlyChangedModels;
}

/**
 * Fixes old fieldname references
 *
 * Field roots that don't occur in the text are skipped, because collecting the
 * matching questions for every root would make large survey imports very slow.
 *
 * @param mixed $convertedValue the input
 * @param mixed $allImportedQuestions the cached questions
 * @param mixed $oldNewFieldRoot the old and new fieldname mappings in the old format
 * @return string the result
 */
function fixText($convertedValue, $allImportedQuestions, $oldNewFieldRoot)
{
    if (!$convertedValue) {
        return $convertedValue;
    }
    foreach ($oldNewFieldRoot as $old => $new) {
        // Nothing to replace for this root: Skip the expensive question lookup below
        if (strpos($convertedValue, (string) $old) === false && strpos($convertedValue, (string) $new) === false) {
            continue;
        }
        $parts = explode("X", $new);
        $sid = $parts[0];
        $gid = $parts[1];
        $qid = $parts[2];
        $questions = [];
        foreach ($allImportedQuestions as $q) {
            if (in_array($qid, [$q->qid, $q->parent_qid])) {
                $questions[] = $q;
            }
        }
        $convertedValue = str_replace($old, $new, $convertedValue);
        while (($position = strpos($convertedValue, $new)) !== false) {
            $limit = strlen($new);
            while (($position + $limit < strlen($convertedValue)) && (($convertedValue[$position + $limit] === '_') || ($convertedValue[$position + $limit] !== ' ') && ($convertedValue[$position + $limit] !== '_') && (ctype_alnum($convertedValue[$position + $limit])))) {
                $limit++;
            }
            $found = false;
            while (!$found) {
                $candidate = trim(substr($convertedValue, $position, $limit));
                $fieldName = getFieldName("{responses_" . $sid . "}", $candidate, $questions, $sid, $gid);
                if ($fieldName !== $candidate) {
                    $found = true;
                    $convertedValue = str_replace($candidate, $fieldName, $convertedValue);
                } else {
                    $limit--;
                }
            }
        }
    }
    return $convertedValue;
}

function savePendingInsertansUpdates($pendingInsertansUpdates)
{
    foreach ($pendingInsertansUpdates as $model) {
        $model->save(false);
    }
    unset($pendingInsertansUpdates);
}

/**
 * Handles the import of legacy ranking question answers as subquestions.
 *
 * Processes the 'answers' and 'answer_l10ns' sections of the XML for ranking questions,
 * injecting new rows into the 'subquestions' and 'question_l10ns' XML sections so they
 * are handled naturally by the existing import loops downstream.
 *
 * For each ranking answer found:
 * - A new subquestions XML row is injected using the old answer ID (aid) as a qid placeholder,
 *   which allows the subquestions import loop to assign a real qid and register it in $aQIDReplacements.
 * - Corresponding question_l10ns XML rows are injected using the same aid placeholder as qid,
 *   which allows the question_l10ns import loop to remap them correctly via $aQIDReplacements.
 *
 * In legacy XML formats that do not include an 'aid' field in the answers section (e.g. older
 * .lss exports), a unique negative surrogate key is generated for each answer row so that every
 * injected subquestion row gets a distinct placeholder qid. This prevents the subquestions import
 * loop from treating all injected rows as the same question and saving only the first one.
 *
 * @param SimpleXMLElement &$xml             The XML data containing answers and localizations (passed by reference so injected rows are visible to callers)
 * @param array            &$raids           Reference to store mapping of old answer IDs to ['old_parent_qid' => int, 'code' => string], used by the caller to skip ranking answers in the regular answer_l10ns import loop
 * @param array            $questionTypeMap  Mapping of new question IDs to their types
 * @param int              $iNewSID          The new survey ID
 * @param int              $iGID             The group ID to inject into subquestion rows. Pass the old gid when
 *                                           the caller's subquestions loop remaps via $aGIDReplacements (XMLImportGroup),
 *                                           or the new gid when the caller sets it directly (XMLImportQuestion).
 *                                           Ignored when $oldQIDGIDMap is provided (survey import uses per-question gid).
 * @param array            $aQIDReplacements Mapping of old question IDs to new question IDs
 * @param array            $oldQIDGIDMap     Optional mapping of old question IDs to their old group IDs.
 *                                           When provided each injected subquestion row uses the question's own old gid
 *                                           instead of the single $iGID value, which is required for survey-level import
 *                                           where questions across multiple groups are processed in one pass.
 */
function handleLegacyRankingAnswers(
    &$xml,
    &$raids,
    $questionTypeMap,
    $iNewSID,
    $iGID,
    $aQIDReplacements,
    $oldQIDGIDMap = []
) {
    if (!isset($xml->answers)) {
        return;
    }

    // Collect ranking answer l10n data keyed by old answer ID for later use.
    // In legacy formats without answer_l10ns the answer text lives in the answers
    // table itself (the 'answer' field), so we fall back to that below.
    $rankingAnswerL10ns = [];
    if (isset($xml->answer_l10ns->rows->row)) {
        foreach ($xml->answer_l10ns->rows->row as $row) {
            $l10ndata = [];
            foreach ($row as $key => $value) {
                $l10ndata[(string) $key] = (string) $value;
            }
            $aid = $l10ndata['aid'] ?? null;
            if ($aid !== null) {
                $rankingAnswerL10ns[$aid][] = $l10ndata;
            }
        }
    }

    // Surrogate counter used when the legacy XML has no 'aid' field.
    // Negative values are used to avoid collisions with real question IDs.
    static $surrogateCounter = -1;

    // Determine whether any ranking answers with l10n text will be injected.
    // If so, we will need to create/use $xml->question_l10ns. That would cause
    // the subquestions import loop to skip its inline l10n creation block for
    // ALL subquestion rows (including existing ones like M-type subquestions).
    // To prevent those rows from losing their text, pre-migrate any existing
    // subquestion rows that still carry inline question/language fields into
    // question_l10ns before the downstream loop runs.
    $needsL10nSection = false;
    foreach ($xml->answers->rows->row as $row) {
        $d = [];
        foreach ($row as $k => $v) {
            $d[(string) $k] = (string) $v;
        }
        $oldPQID = (int) $d['qid'];
        if (!isset($aQIDReplacements[$oldPQID])) {
            continue;
        }
        $newPQID = $aQIDReplacements[$oldPQID];
        if (isset($questionTypeMap[$newPQID]) && $questionTypeMap[$newPQID] === Question::QT_R_RANKING) {
            $needsL10nSection = true;
            break;
        }
    }

    if ($needsL10nSection && !isset($xml->question_l10ns)) {
        $xml->addChild('question_l10ns')->addChild('rows');
        if (isset($xml->subquestions->rows->row)) {
            foreach ($xml->subquestions->rows->row as $sqRow) {
                $sqData = [];
                foreach ($sqRow as $k => $v) {
                    $sqData[(string) $k] = (string) $v;
                }

                if (!isset($sqData['question']) || !isset($sqData['language'])) {
                    continue;
                }
                $migratedRow = $xml->question_l10ns->rows->addChild('row');
                $migratedRow->addChild('qid', htmlspecialchars($sqData['qid'], ENT_XML1));
                $migratedRow->addChild('question', htmlspecialchars($sqData['question'], ENT_XML1));
                $migratedRow->addChild('language', htmlspecialchars($sqData['language'], ENT_XML1));
                $migratedRow->addChild('help', htmlspecialchars($sqData['help'] ?? '', ENT_XML1));
                $migratedRow->addChild('script', '');
            }
        }
    }

    foreach ($xml->answers->rows->row as $row) {
        $insertdata = [];
        foreach ($row as $key => $value) {
            $insertdata[(string) $key] = (string) $value;
        }

        $iOldParentQID = (int) $insertdata['qid'];

        if (!isset($aQIDReplacements[$iOldParentQID])) {
            continue;
        }

        $iNewParentQID = $aQIDReplacements[$iOldParentQID];

        if (
            !isset($questionTypeMap[$iNewParentQID]) ||
            $questionTypeMap[$iNewParentQID] !== Question::QT_R_RANKING
        ) {
            continue;
        }

        // Determine the group ID for the injected subquestion row.
        // When a per-question gid map is provided (survey import), use the
        // question's own old gid so that the subquestions loop can remap it
        // correctly via $aGIDReplacements.  Otherwise fall back to $iGID.
        $iRowGID = !empty($oldQIDGIDMap) && isset($oldQIDGIDMap[$iOldParentQID])
            ? $oldQIDGIDMap[$iOldParentQID]
            : $iGID;

        // Real answer id (if any), used only as the key for l10n/raids lookups below.
        $sRealAID = (isset($insertdata['aid']) && $insertdata['aid'] !== '') ? $insertdata['aid'] : null;

        // Placeholder qid for this injected subquestion row. This must always be a
        // fresh negative surrogate rather than the real 'aid' value: 'aid' and 'qid'
        // are independent id spaces in the source file and can collide (e.g. an
        // answer with aid=1 while the parent ranking question itself has qid=1).
        // Reusing the real aid as the placeholder would make it look, to the
        // subquestions import loop below, as if that qid had already been imported
        // (via $aQIDReplacements), causing the row to be silently skipped.
        $iOldAID = $surrogateCounter--;

        // Use the surrogate as the placeholder qid so the subquestions import loop
        // can track it in $aQIDReplacements and assign a real qid.
        $subQuestionData = [
            'sid'            => $iNewSID,
            'gid'            => $iRowGID,
            'parent_qid'     => $iOldParentQID, // old qid — subquestions loop remaps this
            'type'           => Question::QT_R_RANKING,
            'title'          => $insertdata['code'],
            'qid'            => $iOldAID,        // used as old qid placeholder
            'relevance'      => '1',
            'scale_id'       => $insertdata['scale_id'] ?? 0,
            'question_order' => $insertdata['sortorder'] ?? 0,
            'mandatory'      => 'N',
        ];

        if (!isset($xml->subquestions)) {
            $xml->addChild('subquestions')->addChild('rows');
        }
        if (!isset($xml->subquestions->rows)) {
            $xml->subquestions->addChild('rows');
        }
        $newRow = $xml->subquestions->rows->addChild('row');
        foreach ($subQuestionData as $key => $value) {
            $newRow->addChild($key, htmlspecialchars((string) $value, ENT_XML1));
        }

        // Store the real answer id (old qid placeholder is not meaningful to the caller)
        // -> ['old_parent_qid' => int, 'code' => string] for l10n resolution by the caller.
        $raids[$sRealAID ?? $iOldAID] = [
            'old_parent_qid' => $iOldParentQID,
            'code'           => $insertdata['code'],
        ];

        // Inject l10n rows into question_l10ns XML.
        // The subquestion qid is not yet known here (it gets assigned by the
        // subquestions import loop), so we use the placeholder qid ($iOldAID)
        // as the qid value. The question_l10ns import loop remaps it via
        // $aQIDReplacements just like any other subquestion l10n row.
        //
        // For legacy formats without answer_l10ns, fall back to the 'answer'
        // and 'language' fields that are stored directly in the answers table.
        $l10nRows = ($sRealAID !== null ? ($rankingAnswerL10ns[$sRealAID] ?? null) : null);
        if (empty($l10nRows) && isset($insertdata['answer'])) {
            $l10nRows = [[
                'answer'   => $insertdata['answer'],
                'language' => $insertdata['language'] ?? 'en'
            ]];
        }

        if (!empty($l10nRows)) {
            if (!isset($xml->question_l10ns)) {
                $xml->addChild('question_l10ns')->addChild('rows');
            }
            if (!isset($xml->question_l10ns->rows)) {
                $xml->question_l10ns->addChild('rows');
            }
            foreach ($l10nRows as $l10n) {
                $newL10nRow = $xml->question_l10ns->rows->addChild('row');
                $newL10nRow->addChild('qid', htmlspecialchars((string) $iOldAID, ENT_XML1));
                $newL10nRow->addChild('question', htmlspecialchars($l10n['answer'] ?? '', ENT_XML1));
                $newL10nRow->addChild('language', htmlspecialchars($l10n['language'] ?? '', ENT_XML1));
                $newL10nRow->addChild('help', '');
                $newL10nRow->addChild('script', '');
            }
        }
    }
}

/**
 * Convert subquestion type to 'R' when its parent is a ranking question.
 *
 * @param array      $insertdata        Subquestion data row (by reference)
 * @param Question[] $importedQuestions Already-imported parent questions keyed by new qid
 */
function convertRankingSubquestionType(array &$insertdata, array $importedQuestions): void
{
    if (
        isset($importedQuestions[$insertdata['parent_qid']])
        && $importedQuestions[$insertdata['parent_qid']]->type === Question::QT_R_RANKING
    ) {
        $insertdata['type'] = Question::QT_R_RANKING;
    }
}

/**
 * Convert imported legacy map questions (Short text with a map service enabled) to the Map question type.
 * Mirrors the Update_719 database migration.
 *
 * @param Question[] $importedQuestions Imported parent questions keyed by new qid (updated in place)
 * @return int[] The converted question ids
 */
function convertLegacyMapQuestions(array $importedQuestions): array
{
    if (empty($importedQuestions)) {
        return [];
    }
    $mapQuestionIds = App()->db->createCommand()
        ->select('q.qid')
        ->from('{{questions}} q')
        ->join('{{question_attributes}} qa', 'qa.qid = q.qid')
        ->where(['in', 'q.qid', array_map('intval', array_keys($importedQuestions))])
        ->andWhere('q.parent_qid = 0')
        ->andWhere('q.type = :type', [':type' => Question::QT_S_SHORT_FREE_TEXT])
        // Questions on a custom Short Text theme stay untouched to keep their theme views and settings.
        ->andWhere("q.question_theme_name IS NULL OR q.question_theme_name IN ('', 'core', 'shortfreetext', 'browserdetect')")
        ->andWhere('qa.attribute = :attribute', [':attribute' => 'location_mapservice'])
        ->andWhere("qa.value IN ('1', '100')")
        // Short Text rendered a textarea, not a map, when display_rows was set.
        ->andWhere("NOT EXISTS (SELECT 1 FROM {{question_attributes}} dr WHERE dr.qid = q.qid AND dr.attribute = 'display_rows' AND dr.value <> '')")
        ->group('q.qid')
        ->queryColumn();

    if (empty($mapQuestionIds)) {
        return [];
    }

    $criteria = new CDbCriteria();
    $criteria->addInCondition('qid', $mapQuestionIds);
    Question::model()->updateAll(
        ['type' => Question::QT_J_MAP, 'question_theme_name' => 'map'],
        $criteria
    );
    foreach ($mapQuestionIds as $qid) {
        if (isset($importedQuestions[$qid])) {
            $importedQuestions[$qid]->type = Question::QT_J_MAP;
            $importedQuestions[$qid]->question_theme_name = 'map';
        }
    }
    return array_map('intval', $mapQuestionIds);
}
