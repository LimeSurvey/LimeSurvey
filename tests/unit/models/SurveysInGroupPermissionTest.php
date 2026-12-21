<?php

namespace ls\tests;

/**
 * Permission tests for survey owners and the SurveysInGroup permission,
 * including the ownerManageAllSurveysInGroup setting.
 * Uses records loaded from the database, so owner ids have the type the
 * DB driver returns (e.g. string on MySQL, see #17052).
 */
class SurveysInGroupPermissionTest extends TestBaseClass
{
    /** @var \User Owner of the test survey */
    private $surveyOwner;

    /** @var \User Owner of the test survey group */
    private $groupOwner;

    /** @var \User User without any relation to the survey or group */
    private $otherUser;

    /** @var \SurveysGroups */
    private $surveysGroup;

    /** @var \Survey */
    private $survey;

    /** @var \User[] Additional users created by single tests */
    private $extraUsers = [];

    /** @var bool Original value of ownerManageAllSurveysInGroup */
    private $ownerManageAllSurveysInGroup;

    /**
     * Creates three users without permissions, a survey group owned by
     * one of them and a survey in that group owned by another one.
     * @return void
     */
    protected function setUp(): void
    {
        parent::setUp();
        $this->ownerManageAllSurveysInGroup = \Yii::app()->getConfig('ownerManageAllSurveysInGroup');
        \Yii::app()->session['loginID'] = 1;

        $this->surveyOwner = $this->createTestUser('survey_owner');
        $this->groupOwner = $this->createTestUser('group_owner');
        $this->otherUser = $this->createTestUser('other_user');

        $this->surveysGroup = new \SurveysGroups();
        $this->surveysGroup->name = 'perm_' . \Yii::app()->securityManager->generateRandomString(8);
        $this->surveysGroup->title = 'Permission test group';
        $this->surveysGroup->sortorder = 1;
        $this->surveysGroup->created_by = 1;
        $this->surveysGroup->owner_id = $this->groupOwner->uid;
        $this->assertTrue(
            $this->surveysGroup->save(false),
            'Could not save survey group: ' . json_encode($this->surveysGroup->getErrors())
        );

        $survey = \Survey::model()->insertNewSurvey([
            'gsid' => $this->surveysGroup->gsid,
            'owner_id' => $this->surveyOwner->uid,
        ]);
        $this->assertNotEmpty($survey->sid, 'Could not save survey: ' . json_encode($survey->getErrors()));
        // Reload from DB so owner_id/gsid have the type the DB driver returns
        \Survey::model()->resetCache();
        $this->survey = \Survey::model()->findByPk($survey->sid);
    }

    /**
     * Deletes the test survey, group, users and their permissions and
     * restores the ownerManageAllSurveysInGroup setting.
     * @return void
     */
    protected function tearDown(): void
    {
        \Yii::app()->setConfig('ownerManageAllSurveysInGroup', $this->ownerManageAllSurveysInGroup);
        \Yii::app()->session['loginID'] = 1;
        if ($this->survey) {
            $this->survey->delete();
        }
        if ($this->surveysGroup) {
            \SurveysGroups::model()->deleteByPk($this->surveysGroup->gsid);
        }
        foreach (array_merge([$this->surveyOwner, $this->groupOwner, $this->otherUser], $this->extraUsers) as $user) {
            if ($user) {
                \Permission::model()->deleteAllByAttributes(['uid' => $user->uid]);
                $user->delete();
            }
        }
        \Survey::model()->resetCache();
        parent::tearDown();
    }

    /**
     * The survey owner has all survey permissions without any row in
     * the permissions table (#17052).
     * @return void
     */
    public function testSurveyOwnerHasPermissionWithoutPermissionRow()
    {
        $sid = $this->survey->sid;
        $ownerId = (int) $this->surveyOwner->uid;
        $this->assertNull(
            \Permission::model()->findByAttributes(['uid' => $ownerId, 'entity' => 'survey', 'entity_id' => $sid]),
            'Survey owner must not have a survey permission row for this test'
        );

        $this->assertTrue($this->survey->hasPermission('survey', 'read', $ownerId));
        $this->assertTrue($this->survey->hasPermission('survey', 'update', $ownerId));
        $this->assertTrue($this->survey->hasPermission('survey', 'delete', $ownerId));
        $this->assertTrue($this->survey->hasPermission('surveycontent', 'update', $ownerId));
        $this->assertTrue($this->survey->hasPermission('responses', 'read', $ownerId));
        $this->assertTrue(\Permission::model()->hasSurveyPermission($sid, 'surveysettings', 'update', $ownerId));

        $otherId = (int) $this->otherUser->uid;
        $this->assertFalse($this->survey->hasPermission('survey', 'read', $otherId));
        $this->assertFalse($this->survey->hasPermission('surveycontent', 'update', $otherId));
        $this->assertFalse(\Permission::model()->hasSurveyPermission($sid, 'surveysettings', 'update', $otherId));
    }

    /**
     * The owner check also matches when the DB driver returns owner_id as
     * string (e.g. sqlsrv), while the user id is an integer (#17052).
     * @return void
     */
    public function testSurveyOwnerHasPermissionWithStringOwnerId()
    {
        // Same instance as returned by Survey::model()->findByPk() in Permission::getEntity()
        $this->survey->owner_id = (string) $this->surveyOwner->uid;
        $ownerId = (int) $this->surveyOwner->uid;

        $this->assertTrue($this->survey->hasPermission('survey', 'read', $ownerId));
        $this->assertTrue($this->survey->hasPermission('surveycontent', 'update', $ownerId));
        $this->assertFalse($this->survey->hasPermission('survey', 'read', (int) $this->otherUser->uid));
    }

    /**
     * The survey owner sees the survey in the survey list, other users don't.
     * @return void
     */
    public function testSurveyOwnerSeesSurveyInList()
    {
        $this->assertContains((int) $this->survey->sid, $this->getListedSurveyIds($this->surveyOwner->uid));
        $this->assertNotContains((int) $this->survey->sid, $this->getListedSurveyIds($this->otherUser->uid));
    }

    /**
     * With ownerManageAllSurveysInGroup enabled the group owner has all
     * permissions on surveys in the group and sees them in the list.
     * @return void
     */
    public function testGroupOwnerManagesSurveysInGroupWhenEnabled()
    {
        \Yii::app()->setConfig('ownerManageAllSurveysInGroup', true);
        $groupOwnerId = (int) $this->groupOwner->uid;

        $this->assertTrue($this->survey->hasPermission('survey', 'read', $groupOwnerId));
        $this->assertTrue($this->survey->hasPermission('survey', 'update', $groupOwnerId));
        $this->assertTrue($this->survey->hasPermission('surveycontent', 'update', $groupOwnerId));
        $this->assertTrue($this->survey->hasPermission('responses', 'read', $groupOwnerId));
        $this->assertContains((int) $this->survey->sid, $this->getListedSurveyIds($groupOwnerId));
    }

    /**
     * With ownerManageAllSurveysInGroup disabled the group owner gets no
     * permission on surveys in the group, the survey owner still does.
     * @return void
     */
    public function testGroupOwnerHasNoPermissionWhenDisabled()
    {
        \Yii::app()->setConfig('ownerManageAllSurveysInGroup', false);
        $groupOwnerId = (int) $this->groupOwner->uid;

        $this->assertFalse($this->survey->hasPermission('survey', 'read', $groupOwnerId));
        $this->assertFalse($this->survey->hasPermission('surveycontent', 'update', $groupOwnerId));
        $this->assertNotContains((int) $this->survey->sid, $this->getListedSurveyIds($groupOwnerId));

        $surveyOwnerId = (int) $this->surveyOwner->uid;
        $this->assertTrue($this->survey->hasPermission('survey', 'update', $surveyOwnerId));
        $this->assertContains((int) $this->survey->sid, $this->getListedSurveyIds($surveyOwnerId));
    }

    /**
     * An explicit "Surveys in this group" permission gives access to the
     * surveys of the group, independent of ownerManageAllSurveysInGroup.
     * @return void
     */
    public function testSurveysInGroupPermissionGrantsAccess()
    {
        \Yii::app()->setConfig('ownerManageAllSurveysInGroup', false);
        $otherId = (int) $this->otherUser->uid;
        $this->setSurveysInGroupPermission($otherId, ['read_p' => 1]);

        $this->assertTrue($this->survey->hasPermission('survey', 'read', $otherId));
        $this->assertTrue($this->survey->hasPermission('responses', 'read', $otherId));
        $this->assertFalse($this->survey->hasPermission('survey', 'update', $otherId));
        $this->assertFalse($this->survey->hasPermission('surveycontent', 'update', $otherId));
        $this->assertContains((int) $this->survey->sid, $this->getListedSurveyIds($otherId));
    }

    /**
     * A "Surveys in this group" permission without read gives the granted
     * right, but the survey is not shown in the survey list.
     * @return void
     */
    public function testSurveysInGroupPermissionWithoutReadIsNotListed()
    {
        $otherId = (int) $this->otherUser->uid;
        $this->setSurveysInGroupPermission($otherId, ['update_p' => 1]);

        $this->assertTrue($this->survey->hasPermission('surveycontent', 'update', $otherId));
        $this->assertFalse($this->survey->hasPermission('survey', 'read', $otherId));
        $this->assertNotContains((int) $this->survey->sid, $this->getListedSurveyIds($otherId));
    }

    /**
     * The survey settings permission alone does not allow moving the survey to another group,
     * since the group can give full access to the survey.
     * @return void
     */
    public function testSurveySettingsPermissionDoesNotAllowGroupChange()
    {
        $otherId = (int) $this->otherUser->uid;
        $this->setSurveyPermission($otherId, 'surveysettings', ['read_p' => 1, 'update_p' => 1]);

        $this->assertTrue(\Permission::model()->hasSurveyPermission($this->survey->sid, 'surveysettings', 'update', $otherId));
        $this->assertFalse($this->survey->canChangeSurveyGroup($otherId));
    }

    /**
     * The survey owner, superadmins and users with all rights of the global surveys permission or
     * of the surveys permission of the current group may move the survey to another group.
     * Every case uses its own user, since Permission::hasPermission() caches results per user.
     * @return void
     */
    public function testFullSurveyAccessAllowsGroupChange()
    {
        $fullAccess = ['read' => 'on', 'update' => 'on', 'delete' => 'on', 'export' => 'on'];
        $fullAccessColumns = ['read_p' => 1, 'update_p' => 1, 'delete_p' => 1, 'export_p' => 1];

        $this->assertTrue($this->survey->canChangeSurveyGroup((int) $this->surveyOwner->uid));
        $this->assertTrue($this->survey->canChangeSurveyGroup(1));
        $this->assertFalse($this->survey->canChangeSurveyGroup((int) $this->otherUser->uid));

        $globalUserId = (int) $this->createExtraTestUser('global_full')->uid;
        self::addUserPermissions($globalUserId, ['surveys' => $fullAccess]);
        $this->assertTrue($this->survey->canChangeSurveyGroup($globalUserId));

        $groupUserId = (int) $this->createExtraTestUser('group_full')->uid;
        $this->setSurveysInGroupPermission($groupUserId, $fullAccessColumns);
        $this->assertTrue($this->survey->canChangeSurveyGroup($groupUserId));
    }

    /**
     * A user who got every permission on the survey itself may move it, since a group can't give
     * them more. Missing a single one of them (here: deleting the survey) is enough to refuse it.
     * @return void
     */
    public function testAllSurveyPermissionsAllowGroupChange()
    {
        $fullUserId = (int) $this->createExtraTestUser('survey_full')->uid;
        $partialUserId = (int) $this->createExtraTestUser('survey_partial')->uid;
        foreach (\Survey::getPermissionData() as $permissionName => $permissionDetails) {
            $crud = [];
            foreach (['create', 'read', 'update', 'delete', 'import', 'export'] as $crudName) {
                if (!isset($permissionDetails[$crudName]) || $permissionDetails[$crudName]) {
                    $crud[$crudName . '_p'] = 1;
                }
            }
            $this->setSurveyPermission($fullUserId, $permissionName, $crud);
            if ($permissionName === 'survey') {
                unset($crud['delete_p']);
            }
            $this->setSurveyPermission($partialUserId, $permissionName, $crud);
        }

        $this->assertTrue($this->survey->canChangeSurveyGroup($fullUserId));
        $this->assertFalse($this->survey->canChangeSurveyGroup($partialUserId));
    }

    /**
     * Read and update rights on all surveys, globally or in the current group, are not enough to
     * move the survey: a group the user owns would give them delete and export rights too.
     * @return void
     */
    public function testUpdateWithoutDeleteAndExportDoesNotAllowGroupChange()
    {
        $globalUserId = (int) $this->createExtraTestUser('global_update')->uid;
        self::addUserPermissions($globalUserId, ['surveys' => ['read' => 'on', 'update' => 'on']]);
        $this->assertFalse($this->survey->canChangeSurveyGroup($globalUserId));

        $groupUserId = (int) $this->createExtraTestUser('group_update')->uid;
        $this->setSurveysInGroupPermission($groupUserId, ['read_p' => 1, 'update_p' => 1]);
        $this->assertFalse($this->survey->canChangeSurveyGroup($groupUserId));
    }

    /**
     * The owner of the current group may move the survey only while the group owner
     * manages the surveys in the group.
     * @return void
     */
    public function testGroupOwnerMayChangeGroupOnlyWhenManagingSurveys()
    {
        $groupOwnerId = (int) $this->groupOwner->uid;
        \Yii::app()->setConfig('ownerManageAllSurveysInGroup', true);
        $this->assertTrue($this->survey->canChangeSurveyGroup($groupOwnerId));
        \Yii::app()->setConfig('ownerManageAllSurveysInGroup', false);
        $this->assertFalse($this->survey->canChangeSurveyGroup($groupOwnerId));
    }

    /**
     * A user with only the survey settings permission can't move the survey into a group
     * they own through the general settings, so they get no access to its responses.
     * Saving the other settings with the unchanged group still works.
     * @return void
     */
    public function testGeneralSettingsIgnoreGroupChangeWithoutPermission()
    {
        \Yii::app()->setConfig('ownerManageAllSurveysInGroup', true);
        $otherId = (int) $this->otherUser->uid;
        // Users always get read on surveys they have permissions for, the survey group check of the save needs it
        $this->setSurveyPermission($otherId, 'survey', ['read_p' => 1]);
        $this->setSurveyPermission($otherId, 'surveysettings', ['read_p' => 1, 'update_p' => 1]);
        // A successful save keeps the title of the base language, the test survey has none yet
        $languageSetting = new \SurveyLanguageSetting();
        $languageSetting->surveyls_survey_id = $this->survey->sid;
        $languageSetting->surveyls_language = $this->survey->language;
        $languageSetting->surveyls_title = 'Survey group change test';
        $this->assertTrue($languageSetting->save(false));
        $ownGroup = new \SurveysGroups();
        $ownGroup->name = 'perm_' . \Yii::app()->securityManager->generateRandomString(8);
        $ownGroup->title = 'Group of the other user';
        $ownGroup->sortorder = 2;
        $ownGroup->created_by = $otherId;
        $ownGroup->owner_id = $otherId;
        $this->assertTrue($ownGroup->save(false));

        try {
            \Yii::app()->session['loginID'] = $otherId;
            $generalSettings = \LimeSurvey\DI::getContainer()->get(
                \LimeSurvey\Models\Services\SurveyAggregateService\GeneralSettings::class
            );
            try {
                $generalSettings->update($this->survey->sid, ['gsid' => $ownGroup->gsid, 'admin' => 'Changed admin']);
                $this->fail('Moving the survey to another group must be refused');
            } catch (\LimeSurvey\Models\Services\Exception\PermissionDeniedException $e) {
                // Expected
            }
            \Survey::model()->resetCache();
            $survey = \Survey::model()->findByPk($this->survey->sid);
            $this->assertEquals($this->surveysGroup->gsid, $survey->gsid);
            $this->assertNotEquals('Changed admin', $survey->admin);
            $this->assertFalse($survey->hasPermission('responses', 'read', $otherId));

            $generalSettings->update($this->survey->sid, ['gsid' => $this->surveysGroup->gsid, 'admin' => 'Changed admin']);
            \Survey::model()->resetCache();
            $survey = \Survey::model()->findByPk($this->survey->sid);
            $this->assertEquals($this->surveysGroup->gsid, $survey->gsid);
            $this->assertEquals('Changed admin', $survey->admin);

            // The disabled group select of the settings form is not posted, the controller passes null
            $generalSettings->update($this->survey->sid, ['gsid' => null, 'admin' => 'Changed again']);
            \Survey::model()->resetCache();
            $survey = \Survey::model()->findByPk($this->survey->sid);
            $this->assertEquals($this->surveysGroup->gsid, $survey->gsid);
            $this->assertEquals('Changed again', $survey->admin);
        } finally {
            \Yii::app()->session['loginID'] = 1;
            \SurveysGroups::model()->deleteByPk($ownGroup->gsid);
        }
    }

    /**
     * Creates a user without any permission.
     * @param string $prefix Prefix for the random user name
     * @return \User
     */
    private function createTestUser($prefix)
    {
        $userName = $prefix . '_' . \Yii::app()->securityManager->generateRandomString(8);
        return self::createUserWithPermissions([
            'users_name' => $userName,
            'full_name' => $userName,
            'email' => $userName . '@example.org',
            'lang' => 'auto',
            'password' => 'testpassword123',
        ]);
    }

    /**
     * Creates a user without any permission, deleted again in tearDown().
     * @param string $prefix Prefix for the random user name
     * @return \User
     */
    private function createExtraTestUser($prefix)
    {
        $user = $this->createTestUser($prefix);
        $this->extraUsers[] = $user;
        return $user;
    }

    /**
     * Adds a "Surveys in this group" permission on the test group.
     * @param int $userId
     * @param array $crud CRUD columns to set, e.g. ['read_p' => 1]
     * @return void
     */
    private function setSurveysInGroupPermission($userId, array $crud)
    {
        $permission = new \Permission();
        $permission->entity = 'surveysingroup';
        $permission->entity_id = $this->surveysGroup->gsid;
        $permission->uid = $userId;
        $permission->permission = 'surveys';
        foreach ($crud as $column => $value) {
            $permission->$column = $value;
        }
        $this->assertTrue($permission->save(), 'Could not save permission: ' . json_encode($permission->getErrors()));
    }

    /**
     * Adds a survey permission on the test survey.
     * @param int $userId ID of the user who gets the permission
     * @param string $permissionName Name of the survey permission, e.g. 'surveysettings'
     * @param array $crud CRUD columns to set, e.g. ['read_p' => 1]
     * @return void
     */
    private function setSurveyPermission($userId, $permissionName, array $crud)
    {
        $permission = new \Permission();
        $permission->entity = 'survey';
        $permission->entity_id = $this->survey->sid;
        $permission->uid = $userId;
        $permission->permission = $permissionName;
        foreach ($crud as $column => $value) {
            $permission->$column = $value;
        }
        $this->assertTrue($permission->save(), 'Could not save permission: ' . json_encode($permission->getErrors()));
    }

    /**
     * Returns the ids of the surveys a user sees in the survey list.
     * @param int $userId
     * @return int[]
     */
    private function getListedSurveyIds($userId)
    {
        $criteria = new \CDbCriteria();
        $criteria->compare('t.gsid', $this->surveysGroup->gsid);
        $surveys = \Survey::model()->permission($userId)->findAll($criteria);
        return array_map(function ($survey) {
            return (int) $survey->sid;
        }, $surveys);
    }
}
