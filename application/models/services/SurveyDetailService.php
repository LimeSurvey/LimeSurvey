<?php

namespace LimeSurvey\Models\Services;

use Survey;

class SurveyDetailService
{
    // Changed when the cached data changes, so entries of older versions are not used
    private const CACHE_KEY_PREFIX = 'survey_detail_v2_';
    private const CACHE_DURATION = 3600; // Cache duration in seconds (1 hour)

    /** @var array<int, string> Last lastmodified value written per survey id in this request */
    private static $lastTouched = [];

    /**
     * Gets the survey cache if exists and false otherwise
     * @param int $surveyId
     * @param bool $clearCache
     * @return bool|string
     */
    public function getCache(int $surveyId, bool $clearCache = false)
    {
        if ($clearCache) {
            $this->removeCache($surveyId);
        }

        $cache = App()->cache->get(self::CACHE_KEY_PREFIX . $surveyId);
        // If cache is not found or contains invalid data
        if (empty($cache) || !is_string($cache)) {
            return false;
        }

        return json_decode($cache, true);
    }

    /**
     * Saves the cache
     * @param int $surveyId
     * @param array $content
     * @return void
     */
    public function saveCache(int $surveyId, array $content)
    {
        App()->cache->set(self::CACHE_KEY_PREFIX . $surveyId, json_encode($content), self::CACHE_DURATION);
    }

    /**
     * Removes the cache for the survey if it exists
     * @param int $surveyId
     * @return void
     */
    public function removeCache(int $surveyId)
    {
        App()->cache->delete(self::CACHE_KEY_PREFIX . $surveyId);
    }

    /**
     * Gets survey object from entity map if possible
     * @param array $entityMap
     * @return Survey|null
     */
    public function getSurveyFromEntityMap($entityMap)
    {
        $supportedKeys = [
            'sid' => ['survey', 'accessMode', 'surveyStatus', 'question', 'subquestion', 'questionGroup', 'questionGroupReorder'],
            'qid_sid' => ['questionAttribute', 'questionCondition', 'questionL10n'],
            'gid_sid' => ['questionGroupL10n']
        ];
        foreach ($supportedKeys['sid'] as $key) {
            if (isset($entityMap[$key])) {
                return Survey::model()->findByPk($entityMap[$key]);
            }
        }
        foreach ($supportedKeys['qid_sid'] as $key) {
            if (isset($entityMap[$key])) {
                return Survey::model()->findByPk(\Question::model()->findByAttributes(['qid' => $entityMap[$key]])->sid);
            }
        }
        foreach ($supportedKeys['gid_sid'] as $key) {
            if (isset($entityMap[$key])) {
                return Survey::model()->findByPk(\QuestionGroup::model()->findByAttributes(['gid' => $entityMap[$key]])->sid);
            }
        }
        return null;
    }

    /**
     * Updates survey's lastmodified timestamp & clears details cache
     * @param Survey $survey
     * @return void
     */
    public function updateSurveyLastModified($survey)
    {
        $survey->lastmodified = gmdate('Y-m-d H:i:s');
        $survey->save();
        $this->removeCache($survey->sid);
    }

    /**
     * Updates survey's lastmodified timestamp & clears details cache without loading or saving the survey model.
     * Repeated calls for the same survey within the same second (e.g. during an import) are skipped.
     * @param int $surveyId
     * @return void
     */
    public function touchSurveyLastModified(int $surveyId)
    {
        $now = gmdate('Y-m-d H:i:s');
        if ((self::$lastTouched[$surveyId] ?? null) === $now) {
            return;
        }
        Survey::model()->updateByPk($surveyId, ['lastmodified' => $now]);
        // updateByPk() bypasses the model, so evict the now stale findByPk() cache
        Survey::model()->resetCache();
        $this->removeCache($surveyId);
        self::$lastTouched[$surveyId] = $now;
    }
}
