<?php

namespace LimeSurvey\Models\Services;

use LimeSurvey\Models\Services\Exception\PermissionDeniedException;
use LSYii_Application;
use Permission;
use Survey;
use SurveyDeactivator;
use ArchivedTableSettings;
use SurveyLink;
use SavedControl;
use Response;

class SurveyDeactivate
{
    private Survey $survey;
    private Permission $permission;
    private SurveyDeactivator $surveyDeactivator;
    private LSYii_Application $app;
    #[\DI\Attribute\Inject('archivedTokenSettings')]
    private ArchivedTableSettings $archivedTokenSettings;
    #[\DI\Attribute\Inject('archivedTimingsSettings')]
    private ArchivedTableSettings $archivedTimingsSettings;
    #[\DI\Attribute\Inject('archivedResponseSettings')]
    private ArchivedTableSettings $archivedResponseSettings;
    private SurveyLink $surveyLink;
    private SavedControl $savedControl;

    public function setArchivedResponseSettings(ArchivedTableSettings $archivedResponseSettings)
    {
        $this->archivedResponseSettings = $archivedResponseSettings;
    }

    public function setArchivedTokenSettings(ArchivedTableSettings $archivedTokenSettings)
    {
        $this->archivedTokenSettings = $archivedTokenSettings;
    }

    public function setArchivedTimingsSettings(ArchivedTableSettings $archivedTimingsSettings)
    {
        $this->archivedTimingsSettings = $archivedTimingsSettings;
    }

    public function __construct(
        Survey $survey,
        Permission $permission,
        SurveyDeactivator $surveyDeactivator,
        LSYii_Application $app,
        SurveyLink $surveyLink,
        SavedControl $savedControl
    ) {
        $this->survey = $survey;
        $this->permission = $permission;
        $this->surveyDeactivator = $surveyDeactivator;
        $this->app = $app;
        $this->surveyLink = $surveyLink;
        $this->savedControl = $savedControl;
    }

    /**
     * Gets a string of the form of <sid>_<timestamp>
     * @param int $iSurveyID
     * @return string
     */
    protected function getSiddate(int $iSurveyID): string
    {
        $timestamp = time();
        do {
            $siddate = "{$iSurveyID}_" . date('YmdHis', $timestamp++);
            $tableName = $this->app->db->tablePrefix . "old_responses_{$siddate}";
        } while ($this->app->db->schema->getTable($tableName, true) !== null);

        return $siddate;
    }

    /**
     * Deactivates a survey: Its response, participant and timing tables are archived, together with a
     * snapshot of its questions (old_questions_<sid>_<date>).
     *
     * @param int $iSurveyID The survey ID
     * @param array $params The request data, "ok" confirms the deactivation: Without it only the data for
     *                      the confirmation page is returned
     * @param bool $force Whether to deactivate without checking the permission of the current user
     * @return array The result with the keys "beforeDeactivate" (success and message of the plugin event),
     *               "surveyTableExists" and "aData" (the data for the view)
     * @throws PermissionDeniedException If the user may not deactivate the survey
     * @SuppressWarnings(PHPMD.ExcessiveMethodLength)
     */
    public function deactivate(int $iSurveyID, $params = [], bool $force = false)
    {
        if ((!$force) && (!$this->permission->hasSurveyPermission($iSurveyID, 'surveyactivation', 'update'))) {
            throw new PermissionDeniedException(
                'Access denied'
            );
        }
        $survey = $this->survey->findByPk($iSurveyID);
        $datestamp = time();
        $date = date('YmdHis', $datestamp); //'His' adds 24hours+minutes to name to allow multiple deactiviations in a day
        $DBDate = date('Y-m-d H:i:s', $datestamp);
        $userID = $this->app->user->getId() ?? 0;
        $aData = array();
        $aData['aSurveysettings'] = getSurveyInfo($iSurveyID);
        $aData['surveyid'] = $iSurveyID;
        $aData['sid'] = $iSurveyID;
        $aData['title_bar']['title'] = $survey->currentLanguageSettings->surveyls_title . " (" . gT("ID") . ":" . $iSurveyID . ")";
        $aData['topBar']['hide'] = true;
        $beforeDeactivate = $this->surveyDeactivator->setSurvey($survey)->beforeDeactivate();
        $result = [
            "beforeDeactivate" => [
                "success" => $beforeDeactivate->get('success'),
                "message" => $beforeDeactivate->get('message')
            ]
        ];
        if (!empty($result["beforeDeactivate"]["message"])) {
            return $result;
        }
        $result["surveyTableExists"] = tableExists('responses_' . $iSurveyID);
        if (!is_array($params) || (($params['ok'] ?? '') == '')) {
            $aData['surveyid'] = $iSurveyID;
            $aData['date'] = $date;
            $aData['dbprefix'] = $this->app->db->tablePrefix;
            $aData['sNewSurveyTableName'] = $result["surveyTableExists"] ? $this->app->db->tablePrefix . "old_responses_{$iSurveyID}_{$date}" : null;
            $aData['step1'] = true;
        } else {
            require_once "application/helpers/admin/import_helper.php";
            // Compute the archive suffix (<sid>_<timestamp>) once so every archived table shares the same date
            $surveyDate = $this->getSiddate($iSurveyID);
            //See if there is a tokens table for this survey
            if (tableExists("{{tokens_{$iSurveyID}}}")) {
                $this->archiveToken($iSurveyID, $surveyDate, $userID, $DBDate, $aData);
            }
            $this->handleSurveyTable($iSurveyID, $surveyDate, $aData, $userID, $DBDate);
            $this->handleTimingTable($iSurveyID, $surveyDate, $aData, $userID, $DBDate);
            $this->surveyDeactivator->afterDeactivate();
            $aData['surveyid'] = $iSurveyID;
            $this->app->db->schema->refresh();
            //after deactivation redirect to survey overview and show message...
            $snapshotColumns = ['sid', 'gid', 'qid', 'parent_qid', 'type', 'title', 'scale_id'];
            if (\Question::model()->hasAttribute('random_salt')) {
                // Needed to give restored responses their order of subquestions back, see Question::restoreRandomSaltsFromArchive()
                $snapshotColumns[] = 'random_salt';
            }
            createTableFromPattern($this->app->db->tablePrefix . "old_questions_{$surveyDate}", $this->app->db->tablePrefix . "questions", $snapshotColumns, ['sid' => $iSurveyID]);
        }
        $result['aData'] = $aData;
        return $result;
    }

    /**
     * Marks a survey as expired
     * @param int $iSurveyID
     * @throws \LimeSurvey\Models\Services\Exception\PermissionDeniedException
     * @return void
     */
    public function expire(int $iSurveyID)
    {
        if (!$this->permission->hasSurveyPermission($iSurveyID, 'surveysettings', 'update')) {
            throw new PermissionDeniedException('Access denied');
        }
        $this->survey->expire($iSurveyID);
    }

    /**
     * Archives token table
     *
     * @param int $iSurveyID
     * @param string $surveyDate Archive suffix of the form <sid>_<timestamp>
     * @param int $userID
     * @param string $DBDate
     * @param array &$aData
     *
     * @return void
     */
    protected function archiveToken($iSurveyID, $surveyDate, $userID, $DBDate, &$aData)
    {
        $toldtable = $this->app->db->tablePrefix . "tokens_{$iSurveyID}";
        $tnewtable = $this->app->db->tablePrefix . "old_tokens_{$surveyDate}";
        if ($this->app->db->getDriverName() == 'pgsql') {
            // Find out the trigger name for tid column
            $tidDefault = $this->app->db->createCommand("SELECT pg_get_expr(adbin, adrelid) as adsrc FROM pg_attribute JOIN pg_class ON (pg_attribute.attrelid=pg_class.oid) JOIN pg_attrdef ON(pg_attribute.attrelid=pg_attrdef.adrelid AND pg_attribute.attnum=pg_attrdef.adnum) WHERE pg_class.relname='$toldtable' and pg_attribute.attname='tid'")->queryScalar();
            if (preg_match("/nextval\('(tokens_\d+_tid_seq\d*)'::regclass\)/", (string) $tidDefault, $matches)) {
                $oldSeq = $matches[1];
                $this->app->db->createCommand()->renameTable($oldSeq, $tnewtable . '_tid_seq');
                $setsequence = "ALTER TABLE " . $this->app->db->quoteTableName($toldtable) . " ALTER COLUMN tid SET DEFAULT nextval('{$tnewtable}_tid_seq'::regclass);";
                $this->app->db->createCommand($setsequence)->query();
            }
        }

        $this->app->db->createCommand()->renameTable($toldtable, $tnewtable);

        $this->archiveTable(
            $iSurveyID,
            $userID,
            "old_tokens_{$surveyDate}",
            'token',
            $DBDate,
            $aData['aSurveysettings']['tokenencryptionoptions'],
            json_encode($aData['aSurveysettings']['attributedescriptions'])
        );

        $aData['tnewtable'] = $tnewtable;
        $aData['toldtable'] = $toldtable;
    }

    /**
     * Archives a table
     *
     * @param int $iSurveyID
     * @param int $userID
     * @param string $tableName
     * @param string $tableType
     * @param string $DBDate
     * @param string $properties
     * @param string $attributes JSON encoded attributes
     * @return void
     * @throws \InvalidArgumentException
     */
    protected function archiveTable($iSurveyID, $userID, $tableName, $tableType, $DBDate, $properties, $attributes = null)
    {
        switch ($tableType) {
            case 'token':
                $modelClass = get_class($this->archivedTokenSettings);
                break;
            case 'timings':
                $modelClass = get_class($this->archivedTimingsSettings);
                break;
            case 'response':
                $modelClass = get_class($this->archivedResponseSettings);
                break;
            default:
                throw new \InvalidArgumentException('Unknown table type: ' . $tableType);
        }
        $model = new $modelClass();
        $model->survey_id = $iSurveyID;
        $model->user_id = $userID;
        $model->tbl_name = $tableName;
        $model->tbl_type = $tableType;
        $model->created = $DBDate;
        $model->properties = $properties;
        if ($attributes) {
            $model->attributes = $attributes;
        }
        $model->save();
    }

    /**
     * Handles survey table
     *
     * @param int $iSurveyID
     * @param string $surveyDate Archive suffix of the form <sid>_<timestamp>
     * @param array &$aData
     * @param int $userID
     * @param string $DBDate
     *
     * @return void
     */
    protected function handleSurveyTable($iSurveyID, $surveyDate, &$aData, $userID, $DBDate)
    {
        // Reset the session of the survey when deactivating it
        killSurveySession($iSurveyID);
        //Remove any survey_links to the CPDB
        $this->surveyLink->deleteLinksBySurvey($iSurveyID);
        // IF there are any records in the saved_control table related to this survey, they have to be deleted
        $this->savedControl->deleteSomeRecords(array('sid' => $iSurveyID)); //Yii::app()->db->createCommand($query)->query();

        $aData['sNewSurveyTableName'] = null;
        if (tableExists('responses_' . $iSurveyID)) {
            $sOldSurveyTableName = $this->app->db->tablePrefix . "responses_{$iSurveyID}";
            $sNewSurveyTableName = $this->app->db->tablePrefix . "old_responses_{$surveyDate}";
            $aData['sNewSurveyTableName'] = $sNewSurveyTableName;
            $query = "SELECT id FROM " . $this->app->db->quoteTableName($sOldSurveyTableName) . " ORDER BY id desc";
            $sLastID = $this->app->db->createCommand($query)->limit(1)->queryScalar();
            //Update the autonumber_start in the survey properties
            $new_autonumber_start = $sLastID + 1;
            $survey = $this->survey->findByAttributes(array('sid' => $iSurveyID));
            $survey->autonumber_start = $new_autonumber_start;
            // Skip validation: An invalid survey setting must not stop the deactivation half-way
            $survey->save(false);
        
            if ($this->app->db->getDriverName() == 'pgsql') {
                $idDefault = $this->app->db->createCommand("SELECT pg_get_expr(pg_attrdef.adbin, pg_attrdef.adrelid) FROM pg_attribute JOIN pg_class ON (pg_attribute.attrelid=pg_class.oid) JOIN pg_attrdef ON(pg_attribute.attrelid=pg_attrdef.adrelid AND pg_attribute.attnum=pg_attrdef.adnum) WHERE pg_class.relname='$sOldSurveyTableName' and pg_attribute.attname='id'")->queryScalar();
                if (preg_match("/nextval\('(responses_\d+_id_seq\d*)'::regclass\)/", (string) $idDefault, $matches)) {
                    $oldSeq = $matches[1];
                    $this->app->db->createCommand()->renameTable($oldSeq, $sNewSurveyTableName . '_id_seq');
                    $setsequence = "ALTER TABLE " . $this->app->db->quoteTableName($sOldSurveyTableName) . " ALTER COLUMN id SET DEFAULT nextval('{{{$sNewSurveyTableName}}}_id_seq'::regclass);";
                    $this->app->db->createCommand($setsequence)->query();
                }
            }

            $this->app->db->createCommand()->renameTable($sOldSurveyTableName, $sNewSurveyTableName);
            $this->archiveTable($iSurveyID, $userID, "old_responses_{$surveyDate}", 'response', $DBDate, json_encode(Response::getEncryptedAttributes($iSurveyID)));
        }
        // Load the active record again, as there have been sporadic errors with the dataset not being updated
        $survey = $this->survey->findByAttributes(array('sid' => $iSurveyID));
        $survey->active = 'N';
        // Skip validation: The tables are already archived, so an invalid setting must not keep the survey active
        $survey->save(false);
    }

    /**
     * Rename an existing timings table and save its archive settings, even when
     * Save timings is disabled. Does nothing when the table is missing.
     *
     * @param int $iSurveyID
     * @param string $surveyDate Archive suffix of the form <sid>_<timestamp>
     * @param array &$aData Receives sNewTimingsTableName with the prefixed archive table name.
     * @param int $userID User recorded as the archive owner.
     * @param string $DBDate Archive creation time in Y-m-d H:i:s format.
     *
     * @return void
     * @throws \CDbException If a database lookup, table rename, or archive settings write fails.
     */
    protected function handleTimingTable($iSurveyID, $surveyDate, &$aData, $userID, $DBDate)
    {
        $prow = $this->survey->find('sid = :sid', array(':sid' => $iSurveyID));
        if ($prow->hasTimingsTable) {
            $sOldTimingsTableName = $this->app->db->tablePrefix . "timings_{$iSurveyID}";
            $sNewTimingsTableName = $this->app->db->tablePrefix . "old_timings_{$surveyDate}";
            $this->app->db->createCommand()->renameTable($sOldTimingsTableName, $sNewTimingsTableName);
            $aData['sNewTimingsTableName'] = $sNewTimingsTableName;
            $this->archiveTable($iSurveyID, $userID, "old_timings_{$surveyDate}", "timings", $DBDate, '');
        }
    }
}
