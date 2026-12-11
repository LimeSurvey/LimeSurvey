<?php

namespace LimeSurvey\Api\Command\V1\SurveyDetail;

use Permission;
use Survey;

/**
 * A fingerprint of everything that decides a user's permissions on a survey.
 * The editor's survey check sends it along, so the editor notices a
 * permission change, e.g. by an admin, without loading the permissions every
 * time. Permissions a plugin decides aren't part of it.
 */
class SurveyPermissionsFingerprint
{
    /**
     * Returns the fingerprint of the user's permissions on the survey: Their
     * global permissions, those on the themes, the survey and its survey
     * group, the permissions of their roles, who owns the survey and its
     * group, and whether the survey has a participant table, which e.g. the
     * survey archive export depends on. A few small queries, as the survey
     * check runs every minute.
     *
     * @param Survey $survey The survey.
     * @param int $userId The user.
     * @return string The fingerprint, which changes with any of these.
     */
    public function get(Survey $survey, int $userId): string
    {
        $db = \Yii::app()->db;
        $columns = 'entity, entity_id, permission, create_p, read_p, update_p, delete_p, import_p, export_p';
        $groupId = (int) $survey->gsid;

        $rows = $db->createCommand()
            ->select($columns)
            ->from('{{permissions}}')
            ->where(
                [
                    'and',
                    'uid = :uid',
                    [
                        'or',
                        // The themes: The ones the user may choose. Global and
                        // theme permissions have entity id 0, as the permission
                        // checks read them, so every part uses the index
                        ['and', 'entity_id = 0', ['in', 'entity', ['global', 'template']]],
                        ['and', "entity = 'survey'", 'entity_id = :sid'],
                        ['and', ['in', 'entity', ['surveysingroup', 'surveysgroups']], 'entity_id = :gsid'],
                    ],
                ],
                [':uid' => $userId, ':sid' => (int) $survey->sid, ':gsid' => $groupId]
            )
            ->order('entity, entity_id, permission')
            ->queryAll();

        $roleIds = array_map(fn($role) => (int) $role->ptid, Permission::getUserRole($userId));
        $roleRows = empty($roleIds) ? [] : $db->createCommand()
            ->select($columns)
            ->from('{{permissions}}')
            ->where(['and', "entity = 'role'", ['in', 'entity_id', $roleIds]])
            ->order('entity_id, permission')
            ->queryAll();

        $groupOwnerId = $groupId ? $db->createCommand()
            ->select('owner_id')
            ->from('{{surveys_groups}}')
            ->where('gsid = :gsid', [':gsid' => $groupId])
            ->queryScalar() : null;

        // Strings: The databases return numbers as numbers or as strings
        $state = array_map(
            fn($row) => array_map('strval', array_values($row)),
            array_merge($rows, $roleRows)
        );
        $state[] = [
            (string) $survey->owner_id,
            (string) $groupId,
            (string) $groupOwnerId,
            $survey->hasTokensTable ? '1' : '0',
        ];

        return hash('sha256', json_encode($state));
    }
}
