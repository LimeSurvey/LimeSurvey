<?php

namespace ls\tests;

use LimeSurvey\DI;
use LimeSurvey\Models\Services\Exception\PermissionDeniedException;
use LimeSurvey\Models\Services\SurveyActivate;

/**
 * Tests the permissions needed to restore a survey's archived responses.
 */
class SurveyActivateRestorePermissionTest extends TestBaseClass
{
    /** @var int A user who may activate the survey, but not create responses. */
    private static int $activationUserId;

    /** @var int A user who may create responses, but not participants. */
    private static int $responsesUserId;

    /** @var int A user who may create responses and participants. */
    private static int $participantsUserId;

    /**
     * Imports the test survey and creates the users.
     *
     * @return void
     */
    public static function setUpBeforeClass(): void
    {
        parent::setUpBeforeClass();
        self::importSurvey(self::$surveysFolder . '/limesurvey_survey_376789_quotas.lss');

        self::$activationUserId = self::createUser('restoreactivation');
        self::$responsesUserId = self::createUser('restoreresponses');
        self::$participantsUserId = self::createUser('restoreparticipants');

        self::addSurveyPermission(self::$activationUserId, 'surveyactivation', 'update_p');
        self::addSurveyPermission(self::$responsesUserId, 'responses', 'create_p');
        self::addSurveyPermission(self::$participantsUserId, 'responses', 'create_p');
        self::addSurveyPermission(self::$participantsUserId, 'tokens', 'create_p');
    }

    /**
     * Deletes the test users.
     *
     * @return void
     */
    public static function tearDownAfterClass(): void
    {
        \Yii::app()->session['loginID'] = 1;
        foreach ([self::$activationUserId, self::$responsesUserId, self::$participantsUserId] as $userId) {
            \Permission::model()->deleteAllByAttributes(['uid' => $userId]);
            \User::model()->deleteByPk($userId);
        }
        parent::tearDownAfterClass();
    }

    /**
     * Logs the superadmin back in after each test.
     *
     * @return void
     */
    protected function tearDown(): void
    {
        \Yii::app()->session['loginID'] = 1;
        parent::tearDown();
    }

    /**
     * Restoring the responses needs the response create permission.
     *
     * @return void
     */
    public function testRestoreNeedsTheResponseCreatePermission(): void
    {
        \Yii::app()->session['loginID'] = self::$activationUserId;

        $this->expectException(PermissionDeniedException::class);
        $this->getSurveyActivate()->checkRestorePermission(self::$surveyId);
    }

    /**
     * Without an archived participant table, the response create permission is enough.
     *
     * @return void
     */
    public function testRestoreWithoutArchivedParticipantsNeedsOnlyTheResponseCreatePermission(): void
    {
        \Yii::app()->session['loginID'] = self::$responsesUserId;

        $this->getSurveyActivate()->checkRestorePermission(self::$surveyId);

        $this->addToAssertionCount(1);
    }

    /**
     * Restoring an archived participant table also needs the participant create permission.
     *
     * @return void
     */
    public function testRestoreWithArchivedParticipantsNeedsTheParticipantCreatePermission(): void
    {
        $table = '{{old_tokens_' . self::$surveyId . '_20250101000000}}';
        \Yii::app()->db->createCommand()->createTable($table, ['tid' => 'pk']);
        \Yii::app()->db->schema->refresh();
        try {
            \Yii::app()->session['loginID'] = self::$participantsUserId;
            $this->getSurveyActivate()->checkRestorePermission(self::$surveyId);

            \Yii::app()->session['loginID'] = self::$responsesUserId;
            $this->expectException(PermissionDeniedException::class);
            $this->getSurveyActivate()->checkRestorePermission(self::$surveyId);
        } finally {
            \Yii::app()->db->createCommand()->dropTable($table);
            \Yii::app()->db->schema->refresh();
        }
    }

    /**
     * Activating with a restore needs the restore permissions as well, and a
     * refused restore leaves the survey inactive.
     *
     * @return void
     */
    public function testActivationWithRestoreNeedsTheRestorePermission(): void
    {
        \Yii::app()->session['loginID'] = self::$activationUserId;
        try {
            $this->getSurveyActivate()->activate(self::$surveyId, ['restore' => true]);
            $this->fail('The restore should be refused');
        } catch (PermissionDeniedException $e) {
            \Survey::model()->resetCache();
            $this->assertSame('N', \Survey::model()->findByPk(self::$surveyId)->active);
        }
    }

    /**
     * Returns the activation service.
     *
     * @return SurveyActivate The service.
     */
    private function getSurveyActivate(): SurveyActivate
    {
        return DI::getContainer()->get(SurveyActivate::class);
    }

    /**
     * Creates a user who may log in.
     *
     * @param string $name The user name.
     * @return int The id of the user.
     */
    private static function createUser(string $name): int
    {
        return (int) self::createUserWithPermissions(
            ['users_name' => $name, 'full_name' => $name, 'email' => $name . '@example.org'],
            ['auth_db' => ['read' => 'on']]
        )->uid;
    }

    /**
     * Gives a user one right of a survey permission on the test survey.
     *
     * @param int $userId The user.
     * @param string $permission The survey permission, e.g. responses.
     * @param string $right The right, e.g. create_p.
     * @return void
     */
    private static function addSurveyPermission(int $userId, string $permission, string $right): void
    {
        $row = new \Permission();
        $row->entity = 'survey';
        $row->entity_id = self::$surveyId;
        $row->uid = $userId;
        $row->permission = $permission;
        $row->{$right} = 1;
        $row->save();
    }
}
