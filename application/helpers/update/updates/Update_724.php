<?php

namespace LimeSurvey\Helpers\Update;

/**
 * Adds the quota_exit column to the response tables that are missing it
 *
 * Update_715 skipped all response tables when upgrading from a version before 7.0 in one go:
 * tableExists() still used the table names from before Update_700 renamed survey_<sid> to responses_<sid>.
 * This update runs after Update_715 in every upgrade, so it repairs both new and earlier upgrades.
 */
class Update_724 extends DatabaseUpdateBase
{
    /**
     * @inheritDoc
     */
    #[\Override]
    public function up()
    {
        // Get all active survey IDs (includes expired surveys)
        $activeSurveyIds = $this->db->createCommand()
            ->select('sid')
            ->from('{{surveys}}')
            ->where("active='Y'")
            ->queryColumn();
        foreach ($activeSurveyIds as $surveyId) {
            $responseTableName = "{{responses_" . $surveyId . "}}";
            // Read the table itself, not the cached table names that tableExists() uses
            $table = $this->db->schema->getTable($responseTableName, true);
            if (!$table || isset($table->columns['quota_exit'])) {
                continue;
            }
            try {
                setTransactionBookmark();
                $this->db->createCommand()->addColumn($responseTableName, 'quota_exit', 'integer');
            } catch (\Exception $e) {
                rollBackToTransactionBookmark();
                \Yii::log(
                    sprintf("Could not add the quota_exit column to %s: %s", $responseTableName, $e->getMessage()),
                    \CLogger::LEVEL_ERROR,
                    'application.db.update'
                );
            }
        }
    }
}
