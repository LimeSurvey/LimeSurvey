<?php

namespace ls\tests\unit\api\command;

use ls\tests\TestBaseClass;
use LimeSurvey\Api\Command\V1\SurveyDetail\SurveyPermissionsFingerprint;

/**
 * The fingerprint of a user's permissions on a survey, which the survey check
 * of the editor sends along: It changes with every change to them.
 */
class SurveyPermissionsFingerprintTest extends TestBaseClass
{
    /** @var int The user whose fingerprint is checked. */
    private static int $userId;

    /** @var int Another user. */
    private static int $otherUserId;

    /**
     * Imports the test survey and creates the test users.
     *
     * @return void
     */
    public static function setUpBeforeClass(): void
    {
        parent::setUpBeforeClass();
        self::importSurvey(self::$surveysFolder . '/limesurvey_survey_376789_quotas.lss');
        self::$userId = (int) self::createUserWithPermissions(
            ['users_name' => 'fingerprintuser', 'full_name' => 'fingerprintuser', 'email' => 'fingerprintuser@example.org'],
            ['auth_db' => ['read' => 'on']]
        )->uid;
        self::$otherUserId = (int) self::createUserWithPermissions(
            ['users_name' => 'fingerprintother', 'full_name' => 'fingerprintother', 'email' => 'fingerprintother@example.org'],
            ['auth_db' => ['read' => 'on']]
        )->uid;
        foreach ([self::$userId, self::$otherUserId] as $userId) {
            self::setSurveyPermission($userId, 'survey', 'read_p', 1);
        }
    }

    /**
     * Deletes the test users and their permissions.
     *
     * @return void
     */
    public static function tearDownAfterClass(): void
    {
        foreach ([self::$userId, self::$otherUserId] as $userId) {
            \Permission::model()->deleteAllByAttributes(['uid' => $userId]);
            \User::model()->deleteByPk($userId);
        }
        parent::tearDownAfterClass();
    }

    /**
     * Sets an action of a survey permission of a user, creating the row if needed.
     *
     * @param int $userId The user.
     * @param string $permission The survey permission, e.g. surveycontent.
     * @param string $action The column of the action, e.g. update_p.
     * @param int $value 1 to grant the action, 0 to take it away.
     * @return void
     */
    private static function setSurveyPermission(int $userId, string $permission, string $action, int $value): void
    {
        $attributes = ['entity' => 'survey', 'entity_id' => self::$surveyId, 'uid' => $userId, 'permission' => $permission];
        $row = \Permission::model()->findByAttributes($attributes) ?? new \Permission();
        $row->setAttributes($attributes, false);
        $row->setAttribute($action, $value);
        $row->save(false);
    }

    /**
     * Returns the user's fingerprint on the test survey.
     *
     * @param int|null $userId The user, or null for the user of the test.
     * @return string The fingerprint.
     */
    private function fingerprint(?int $userId = null): string
    {
        // As in a new request: The survey isn't kept from an earlier lookup
        \Survey::model()->resetCache();
        $survey = \Survey::model()->findByPk(self::$surveyId);
        return (new SurveyPermissionsFingerprint())->get($survey, $userId ?? self::$userId);
    }

    /**
     * The fingerprint stays the same while nothing changes.
     *
     * @return void
     */
    public function testTheFingerprintStaysTheSameWithoutChanges(): void
    {
        $this->assertSame($this->fingerprint(), $this->fingerprint());
    }

    /**
     * A changed survey permission of the user changes the fingerprint.
     *
     * @return void
     */
    public function testASurveyPermissionChangeChangesTheFingerprint(): void
    {
        $before = $this->fingerprint();
        self::setSurveyPermission(self::$userId, 'surveycontent', 'update_p', 1);
        $this->assertNotSame($before, $this->fingerprint());
        self::setSurveyPermission(self::$userId, 'surveycontent', 'update_p', 0);
    }

    /**
     * A changed global permission of the user changes the fingerprint: It
     * applies to all surveys.
     *
     * @return void
     */
    public function testAGlobalPermissionChangeChangesTheFingerprint(): void
    {
        $before = $this->fingerprint();
        $row = new \Permission();
        $row->setAttributes(['entity' => 'global', 'entity_id' => 0, 'uid' => self::$userId, 'permission' => 'surveys', 'read_p' => 1], false);
        $row->save(false);
        $this->assertNotSame($before, $this->fingerprint());
        $row->delete();
    }

    /**
     * A new owner of the survey changes the fingerprint: The owner may do everything.
     *
     * @return void
     */
    public function testAnOwnerChangeChangesTheFingerprint(): void
    {
        $survey = \Survey::model()->findByPk(self::$surveyId);
        $owner = $survey->owner_id;
        $before = $this->fingerprint();
        \Survey::model()->updateByPk(self::$surveyId, ['owner_id' => self::$userId]);
        $this->assertNotSame($before, $this->fingerprint());
        \Survey::model()->updateByPk(self::$surveyId, ['owner_id' => $owner]);
    }

    /**
     * A changed permission on a theme changes the fingerprint: The themes the
     * user may choose depend on it.
     *
     * @return void
     */
    public function testAThemePermissionChangeChangesTheFingerprint(): void
    {
        $before = $this->fingerprint();
        $row = new \Permission();
        $row->setAttributes(['entity' => 'template', 'entity_id' => 0, 'uid' => self::$userId, 'permission' => 'vanilla', 'read_p' => 1], false);
        $row->save(false);
        $this->assertNotSame($before, $this->fingerprint());
        $row->delete();
        $this->assertSame($before, $this->fingerprint());
    }

    /**
     * Global and theme rows of another entity id leave the fingerprint alone:
     * The permission checks only read those of entity id 0, and the survey
     * check reads them by the permissions index.
     *
     * @return void
     */
    public function testGlobalAndThemeRowsOfAnotherEntityIdKeepTheFingerprint(): void
    {
        $before = $this->fingerprint();
        $rows = [];
        foreach (['global' => 'surveys', 'template' => 'vanilla'] as $entity => $permission) {
            $row = new \Permission();
            $row->setAttributes(['entity' => $entity, 'entity_id' => 5, 'uid' => self::$userId, 'permission' => $permission, 'read_p' => 1], false);
            $row->save(false);
            $rows[] = $row;
        }
        try {
            $this->assertSame($before, $this->fingerprint());
        } finally {
            foreach ($rows as $row) {
                $row->delete();
            }
        }
    }

    /**
     * A new participant table changes the fingerprint: Exporting the survey
     * archive then also needs the participants export permission.
     *
     * @return void
     */
    public function testANewParticipantTableChangesTheFingerprint(): void
    {
        $before = $this->fingerprint();
        \Token::createTable(self::$surveyId);
        \Yii::app()->db->schema->refresh();
        try {
            $this->assertNotSame($before, $this->fingerprint());
        } finally {
            \Yii::app()->db->createCommand()->dropTable('{{tokens_' . self::$surveyId . '}}');
            \Yii::app()->db->schema->refresh();
        }
        $this->assertSame($before, $this->fingerprint());
    }

    /**
     * A change of another user's permissions leaves the fingerprint alone.
     *
     * @return void
     */
    public function testAnotherUsersChangeKeepsTheFingerprint(): void
    {
        $before = $this->fingerprint();
        self::setSurveyPermission(self::$otherUserId, 'surveycontent', 'update_p', 1);
        $this->assertSame($before, $this->fingerprint());
        self::setSurveyPermission(self::$otherUserId, 'surveycontent', 'update_p', 0);
    }
}
