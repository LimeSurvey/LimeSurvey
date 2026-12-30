<?php

namespace LimeSurvey\Api\Command\V1\SurveyDetail;

use Permission;

/**
 * Removes from a survey's data what the user may not see in the classic
 * editor: Each field needs the permission of a classic page that shows it.
 */
class SurveyDataPermissionFilter
{
    /**
     * Fields of the General settings page, which needs the survey settings read
     * permission. Not the administrator and their email: The classic survey
     * overview shows them to everyone who may read the survey.
     */
    public const SETTINGS_FIELDS = [
        'bounceEmail',
        'ownersList',
        'groupsList',
        'availableThemes',
    ];

    /**
     * Fields of the participants' bounce settings page, which needs the
     * participants update permission.
     */
    public const BOUNCE_FIELDS = [
        'bounceAccountType',
        'bounceAccountHost',
        'bounceAccountUser',
        'bounceAccountPass',
        'bounceAccountEncryption',
    ];

    /**
     * Fields of the Notifications & data page, which needs the survey texts read permission.
     */
    public const NOTIFICATION_FIELDS = [
        'emailNotificationTo',
        'emailResponseTo',
        'googleAnalyticsApiKey',
        'googleAnalyticsStyle',
        'googleAnalyticsApiKeySetting',
    ];

    private Permission $permission;

    /**
     * Creates the filter.
     *
     * @param Permission $permission The permission model used for the lookups.
     */
    public function __construct(Permission $permission)
    {
        $this->permission = $permission;
    }

    /**
     * Returns the survey's data without what the current user may not see.
     *
     * @param array $survey The survey's data, as transformed for the API.
     * @param int $surveyId The survey's ID, for the permission lookups.
     * @return array The survey's data the user may see.
     */
    public function filter(array $survey, int $surveyId): array
    {
        $can = function (string $permission, string $action = 'read') use ($surveyId): bool {
            return (bool) $this->permission->hasSurveyPermission($surveyId, $permission, $action);
        };

        if (!$can('surveysettings')) {
            $survey = $this->removeFields($survey, self::SETTINGS_FIELDS);
        }

        if (!$can('tokens', 'update')) {
            $survey = $this->removeFields($survey, self::BOUNCE_FIELDS);
        }

        // Not the survey texts: The classic survey overview shows them, e.g.
        // the welcome and end texts, to everyone who may read the survey
        if (!$can('surveylocale')) {
            $survey = $this->removeFields($survey, self::NOTIFICATION_FIELDS);
        }

        // Checked only when there are questions, e.g. not for the survey list
        // Not their number: The classic survey overview shows it to everyone who
        // may read the survey, and the editor needs it e.g. to activate it
        if (array_key_exists('questionGroups', $survey) && !$this->canSeeQuestions($surveyId)) {
            $survey['questionCount'] = $this->countQuestions($survey['questionGroups']);
            $survey['questionGroups'] = [];
        }

        return $survey;
    }

    /**
     * Counts the questions of the survey's question groups, without their
     * subquestions.
     *
     * @param array $questionGroups The question groups, each with its questions.
     * @return int The number of questions.
     */
    private function countQuestions(array $questionGroups): int
    {
        return array_sum(array_map(
            fn($group) => count($group['questions'] ?? []),
            $questionGroups
        ));
    }

    /**
     * Returns whether the current user may see the survey's questions: The
     * question list needs the survey content read permission, and the results
     * pages, which show the questions too, their own permissions.
     *
     * @param int $surveyId The survey's ID.
     * @return bool True if the user may see the questions.
     */
    public function canSeeQuestions(int $surveyId): bool
    {
        foreach ([['surveycontent', 'read'], ['responses', 'read'], ['responses', 'update'], ['statistics', 'read']] as [$permission, $action]) {
            if ($this->permission->hasSurveyPermission($surveyId, $permission, $action)) {
                return true;
            }
        }
        return false;
    }

    /**
     * Returns the data without the given fields.
     *
     * @param array $data The data.
     * @param string[] $fields The fields to remove.
     * @return array The data without them.
     */
    private function removeFields(array $data, array $fields): array
    {
        return array_diff_key($data, array_flip($fields));
    }
}
