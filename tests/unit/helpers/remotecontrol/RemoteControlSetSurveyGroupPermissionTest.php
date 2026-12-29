<?php

namespace ls\tests\unit\helpers\remotecontrol;

use ls\tests\TestBaseClass;

/**
 * Permission checks for changing the survey group with the set_survey_properties
 * remote control function: a survey group gives permissions on its surveys, so only
 * users with full access to a survey may move it to another group.
 */
class RemoteControlSetSurveyGroupPermissionTest extends TestBaseClass
{
    /** @var string Login name and password of the survey owner */
    private const OWNER = 'rcgsidowner';

    /** @var string Login name and password of the user with only the survey settings permission */
    private const SETTINGS_USER = 'rcgsidsettings';

    /** @var \remotecontrol_handle */
    protected static $handler;

    /** @var array<string, int> Test users: login name => user ID */
    protected static $userIds = [];

    /** @var \SurveysGroups Group owned by the user with only the survey settings permission */
    protected static $settingsUserGroup;

    /** @var \SurveysGroups Group every user may put surveys in */
    protected static $publicGroup;

    /** @var \Survey Survey of the owner in the default group */
    protected static $survey;

    /**
     * Activates the Authdb plugin, creates the test users, groups and survey.
     *
     * @return void
     */
    public static function setupBeforeClass(): void
    {
        parent::setupBeforeClass();
        \Yii::import('application.helpers.remotecontrol.remotecontrol_handle', true);

        // Make sure the Authdb is in database (might not be the case if no browser login attempt has been made).
        $plugin = \Plugin::model()->findByAttributes(array('name' => 'Authdb'));
        if (!$plugin) {
            $plugin = new \Plugin();
            $plugin->name = 'Authdb';
        }
        $plugin->active = 1;
        $plugin->save();
        App()->getPluginManager()->loadPlugin('Authdb', $plugin->id);
        \Yii::app()->getDb()->createCommand('DELETE FROM {{failed_login_attempts}}')->execute();

        foreach ([self::OWNER, self::SETTINGS_USER] as $userName) {
            $user = self::createUserWithPermissions(
                [
                    'users_name' => $userName,
                    'full_name' => $userName,
                    'email' => $userName . '@example.com',
                    'lang' => 'auto',
                    'password' => $userName,
                ],
                ['auth_db' => ['read' => 'on']]
            );
            self::$userIds[$userName] = (int) $user->uid;
        }

        self::$settingsUserGroup = self::createGroup(self::$userIds[self::SETTINGS_USER], 0);
        self::$publicGroup = self::createGroup(1, 1);

        \Yii::app()->session['loginID'] = 1;
        self::$survey = \Survey::model()->insertNewSurvey([
            'gsid' => 1,
            'owner_id' => self::$userIds[self::OWNER],
        ]);
        foreach (['survey' => ['read_p' => 1], 'surveysettings' => ['read_p' => 1, 'update_p' => 1]] as $permissionName => $crud) {
            $permission = new \Permission();
            $permission->entity = 'survey';
            $permission->entity_id = self::$survey->sid;
            $permission->uid = self::$userIds[self::SETTINGS_USER];
            $permission->permission = $permissionName;
            foreach ($crud as $column => $value) {
                $permission->$column = $value;
            }
            $permission->save();
        }
        self::$handler = new \remotecontrol_handle(new \AdminController('dummyid'));
    }

    /**
     * Moves the test survey back to the default group.
     *
     * @return void
     */
    public function setUp(): void
    {
        parent::setUp();
        \Survey::model()->updateByPk(self::$survey->sid, ['gsid' => 1]);
        \Survey::model()->resetCache();
    }

    /**
     * Logs the superadmin back in.
     *
     * @return void
     */
    public function tearDown(): void
    {
        \Yii::app()->session['loginID'] = 1;
        \Yii::app()->user->setId(1);
        parent::tearDown();
    }

    /**
     * Deletes the test survey, groups, users and their permissions.
     *
     * @return void
     */
    public static function tearDownAfterClass(): void
    {
        \Yii::app()->session['loginID'] = 1;
        \Survey::model()->deleteByPk(self::$survey->sid);
        \Permission::model()->deleteAllByAttributes(['entity' => 'survey', 'entity_id' => self::$survey->sid]);
        \SurveysGroups::model()->deleteByPk(self::$settingsUserGroup->gsid);
        \SurveysGroups::model()->deleteByPk(self::$publicGroup->gsid);
        foreach (self::$userIds as $userId) {
            \Permission::model()->deleteAllByAttributes(['uid' => $userId]);
            \User::model()->deleteByPk($userId);
        }
        parent::tearDownAfterClass();
    }

    /**
     * A user with only the survey settings permission can't move the survey into a group
     * they own, the other properties are still saved.
     *
     * @return void
     */
    public function testSettingsPermissionCannotChangeGroup()
    {
        $result = $this->setPropertiesAs(self::SETTINGS_USER, [
            'gsid' => self::$settingsUserGroup->gsid,
            'admin' => 'Remote admin',
        ]);

        $this->assertArrayNotHasKey('gsid', $result);
        $this->assertTrue($result['admin']);
        $survey = $this->reloadSurvey();
        $this->assertEquals(1, $survey->gsid);
        $this->assertEquals('Remote admin', $survey->admin);
    }

    /**
     * A null survey group would take the survey out of its group, it is dropped like any other change.
     *
     * @return void
     */
    public function testSettingsPermissionCannotRemoveGroup()
    {
        $result = $this->setPropertiesAs(self::SETTINGS_USER, ['gsid' => null]);

        $this->assertArrayHasKey('error_code', $result);
        $this->assertEquals(1, $this->reloadSurvey()->gsid);
    }

    /**
     * The survey owner may move the survey to another group.
     *
     * @return void
     */
    public function testOwnerCanChangeGroup()
    {
        $result = $this->setPropertiesAs(self::OWNER, ['gsid' => self::$publicGroup->gsid]);

        $this->assertTrue($result['gsid']);
        $this->assertEquals(self::$publicGroup->gsid, $this->reloadSurvey()->gsid);
    }

    /**
     * Logs a test user in and sets survey properties of the test survey.
     *
     * @param string $userName Login name of the test user, also used as password
     * @param array $properties Survey properties to set
     * @return array Result of set_survey_properties
     */
    private function setPropertiesAs(string $userName, array $properties): array
    {
        $sessionKey = self::$handler->get_session_key($userName, $userName);
        $this->assertIsString($sessionKey, 'Remote control login failed for ' . $userName);
        return self::$handler->set_survey_properties($sessionKey, self::$survey->sid, $properties);
    }

    /**
     * Reloads the test survey from the database.
     *
     * @return \Survey
     */
    private function reloadSurvey(): \Survey
    {
        \Survey::model()->resetCache();
        return \Survey::model()->findByPk(self::$survey->sid);
    }

    /**
     * Creates a survey group.
     *
     * @param int $ownerId ID of the group owner
     * @param int $alwaysAvailable 1 if every user may put surveys in the group
     * @return \SurveysGroups
     */
    private static function createGroup(int $ownerId, int $alwaysAvailable): \SurveysGroups
    {
        $group = new \SurveysGroups();
        $group->name = 'rcgsid_' . \Yii::app()->securityManager->generateRandomString(8);
        $group->title = 'Remote control group test';
        $group->sortorder = 1;
        $group->created_by = $ownerId;
        $group->owner_id = $ownerId;
        $group->alwaysavailable = $alwaysAvailable;
        $group->save(false);
        return $group;
    }
}
