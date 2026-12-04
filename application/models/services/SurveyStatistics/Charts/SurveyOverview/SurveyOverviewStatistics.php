<?php

namespace LimeSurvey\Models\Services\SurveyStatistics\Charts\SurveyOverview;

use CDbExpression;
use CDbTableSchema;
use InvalidArgumentException;
use LimeSurvey\Models\Services\SurveyStatistics\Charts\StatisticsChartDTO;
use LimeSurvey\Models\Services\SurveyStatistics\Charts\StatisticsChartInterface;
use LimeSurvey\Models\Services\SurveyStatistics\StatisticsResponseFilters;
use Yii;

/**
 * Survey Overview Statistics Chart Generator
 *
 * Generates overview statistics for a survey including:
 * - Total responses
 * - Total not submitted responses
 * - Completion rate
 * - Average completion time
 * - Number of completed submissions without answers
 * - Number of not submitted submissions without answers
 */
class SurveyOverviewStatistics implements StatisticsChartInterface
{
    /** @var int */
    private $surveyId = 0;

    /**
     * @inheritDoc
     */
    #[\Override]
    public function run(int $surveyId, string $language = 'en'): StatisticsChartDTO
    {
        $this->surveyId = $surveyId;
        $rows = $this->fetchStatisticsOverview();
        $data = [
            'completionRate' => round($rows['completionrate'] ?? 0, 2),
            'totalResponses' => (int)$rows['totalresponses'],
            'incompleteResponses' => (int)$rows['incompleteresponses'],
            'avgCompletionTime' => $rows['avgcompletiontime'] ? round($rows['avgcompletiontime'], 2) : null,
        ];

        return new StatisticsChartDTO(
            'Survey Overview',
            [
                'Total Responses',
                'Incomplete Responses',
                'Completion Rate (%)',
                'Avg. Completion Time (s)',
            ],
            $data,
            $data['totalResponses']
        );
    }

    /**
     * Returns the select clause for the average completion time in seconds for the current database driver.
     *
     * @return string|CDbExpression Select clause aliased as avgcompletiontime
     */
    private function getDateDiffClause()
    {
        switch (\Yii::app()->db->getDriverName()) {
            case 'mysqli':
            case 'mysql':
                return "AVG(CASE WHEN submitdate IS NOT NULL THEN TIMESTAMPDIFF(SECOND, startdate, submitdate) END) AS avgcompletiontime";
            case 'mssql':
            case 'sqlsrv':
            case 'dblib':
                return "AVG(CASE WHEN COALESCE(submitdate, 0) <> 0 THEN CAST(DATEDIFF_BIG(s, startdate, submitdate) AS FLOAT) END) AS avgcompletiontime";
            case 'pgsql':
                return "AVG(CASE WHEN submitdate IS NOT NULL THEN EXTRACT(EPOCH FROM (submitdate - startdate)) END) AS avgcompletiontime";
            default:
                return new CDbExpression('NULL AS avgcompletiontime');
        }
    }

    /**
     * Fetch overview statistics for the survey
     *
     * @return array Array of statistics
     * @throws InvalidArgumentException If table doesn't exist or other DB error
     */
    private function fetchStatisticsOverview(): array
    {
        $tableName = '{{responses_' . $this->surveyId . '}}';

        // Validate table exists and get schema
        $tableSchema = Yii::app()->db->schema->getTable($tableName);
        if ($tableSchema === null) {
            throw new InvalidArgumentException("Survey table does not exist");
        }

        $selectParams = [
            'COUNT(id) AS totalresponses',
            'SUM(CASE WHEN submitdate IS NULL THEN 1 ELSE 0 END) AS incompleteresponses',
            'ROUND(SUM(CASE WHEN submitdate IS NOT NULL THEN 1 ELSE 0 END) * 100.0 / NULLIF(COUNT(id), 0), 2) AS completionrate',
        ];

        // datestamps is not enabled, therefore we cannot calculate avg completion time
        $selectParams[] = isset($tableSchema->columns['startdate'])
            ? $this->getDateDiffClause()
            : new CDbExpression('NULL AS avgcompletiontime');

        // Build and execute query with proper parameter binding
        $command = Yii::app()->db->createCommand()
            ->select($selectParams)
            ->from($tableName);

        return $command->queryRow();
    }

    /**
     * @param StatisticsResponseFilters $filters
     * @return void
     */
    #[\Override]
    public function setFilters(StatisticsResponseFilters $filters): void
    {
    }
}
