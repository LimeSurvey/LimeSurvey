<?php

namespace ls\tests;

use LimeSurvey\DI;
use LimeSurvey\Models\Services\Exception\PermissionDeniedException;
use LimeSurvey\Models\Services\SurveyActivate;
use LimeSurvey\Models\Services\SurveyDeactivate;

/**
 * Tests the permissions needed to restore a survey's archived responses.
 */
class SurveyActivateRestorePermissionTest extends TestBaseClass
{
    /** @var int A user who may activate the survey, but not create responses. */
    private static int $activationUserId;

    /** @var int A user who may create responses, but not activate the survey. */
    private static int $responsesOnlyUserId;

    /** @var int A user who may activate the survey and create responses, but not participants. */
    private static int $responsesUserId;

    /** @var int A user who may activate the survey and create responses and participants. */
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
        self::$responsesOnlyUserId = self::createUser('restoreresponsesonly');
        self::$responsesUserId = self::createUser('restoreresponses');
        self::$participantsUserId = self::createUser('restoreparticipants');

        self::addSurveyPermission(self::$activationUserId, 'surveyactivation', 'update_p');
        self::addSurveyPermission(self::$responsesOnlyUserId, 'responses', 'create_p');
        foreach ([self::$responsesUserId, self::$participantsUserId] as $userId) {
            self::addSurveyPermission($userId, 'surveyactivation', 'update_p');
            self::addSurveyPermission($userId, 'responses', 'create_p');
        }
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
        $userIds = [
            self::$activationUserId,
            self::$responsesOnlyUserId,
            self::$responsesUserId,
            self::$participantsUserId,
        ];
        foreach ($userIds as $userId) {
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
     * A restore is part of reactivating the survey: The response create
     * permission alone isn't enough, so the archives can't be restored into an
     * active survey on their own.
     *
     * @return void
     */
    public function testRestoreNeedsTheActivationPermission(): void
    {
        \Yii::app()->session['loginID'] = self::$responsesOnlyUserId;

        $this->expectException(PermissionDeniedException::class);
        $this->getSurveyActivate()->checkRestorePermission(self::$surveyId);
    }

    /**
     * Without an archived participant table, the activation and the response
     * create permission are enough.
     *
     * @return void
     */
    public function testRestoreWithoutArchivedParticipantsNeedsActivationAndResponseCreate(): void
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
     * Activating with a restore restores the archive the user chose, not
     * always the latest one.
     *
     * @return void
     */
    public function testActivationWithRestoreRestoresTheChosenArchive(): void
    {
        $container = DI::getContainer();
        $surveyActivate = $this->getMockBuilder(SurveyActivate::class)
            ->setConstructorArgs([
                $container->get(\Survey::class),
                $container->get(\Permission::class),
                $container->get(\SurveyActivator::class),
                \Yii::app(),
                $container->get(\LimeSurvey\Models\Services\SurveyAccessModeService::class),
            ])
            ->onlyMethods(['restoreData'])
            ->getMock();
        $surveyActivate->expects($this->once())
            ->method('restoreData')
            ->with(self::$surveyId, 20260201120000)
            ->willReturn(true);

        try {
            $surveyActivate->activate(self::$surveyId, ['restore' => true, 'timestamp' => 20260201120000]);
        } finally {
            DI::getContainer()->get(SurveyDeactivate::class)->deactivate(self::$surveyId, ['ok' => true]);
            \Survey::model()->resetCache();
        }
    }

    /**
     * The restore only gets the archives the permission check saw: A participant
     * archive created meanwhile, e.g. by another user's access mode switch right
     * after the activation, is not restored without the participant permission.
     *
     * @return void
     */
    public function testActivationRestoresOnlyTheCheckedArchives(): void
    {
        $archiveTable = '{{old_tokens_' . self::$surveyId . '_20260301000000}}';
        $participantTable = '{{tokens_' . self::$surveyId . '}}';
        $db = \Yii::app()->db;
        // Activating creates the participant archive, as a switch at that moment would
        $surveyActivator = $this->createMock(\SurveyActivator::class);
        $surveyActivator->method('setSurvey')->willReturnSelf();
        $surveyActivator->method('activate')->willReturnCallback(
            function () use ($db, $archiveTable): array {
                $db->createCommand()->createTable($archiveTable, ['tid' => 'pk']);
                $db->schema->refresh();
                return ['status' => 'OK'];
            }
        );
        $container = DI::getContainer();
        $surveyActivate = $this->getMockBuilder(SurveyActivate::class)
            ->setConstructorArgs([
                $container->get(\Survey::class),
                $container->get(\Permission::class),
                $surveyActivator,
                \Yii::app(),
                $container->get(\LimeSurvey\Models\Services\SurveyAccessModeService::class),
            ])
            ->onlyMethods(['restoreData'])
            ->getMock();
        $surveyActivate->expects($this->once())
            ->method('restoreData')
            ->with(
                self::$surveyId,
                null,
                false,
                // Archives of earlier deactivations may be restored, the one created by the activation is not
                // (each entry lists the archive tables of a kind, separated by commas)
                $this->callback(
                    fn($archives): bool => is_array($archives)
                        && !str_contains($archives['tokens'] ?? '', 'old_tokens_' . self::$surveyId . '_20260301000000')
                )
            )
            ->willReturn(true);

        try {
            $surveyActivate->activate(self::$surveyId, ['restore' => true]);
        } finally {
            foreach ([$archiveTable, $participantTable] as $table) {
                if ($db->schema->getTable($table) !== null) {
                    $db->createCommand()->dropTable($table);
                }
            }
            $db->schema->refresh();
            \Survey::model()->resetCache();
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
