<?php

namespace ls\tests\unit\api\command;

use LimeSurvey\Api\Command\Request\Request;
use LimeSurvey\Api\Command\Response\Status\StatusErrorForbidden;
use LimeSurvey\Api\Command\Response\Status\StatusSuccess;
use LimeSurvey\Api\Command\V1\SurveyPatch;
use LimeSurvey\Api\Command\V1\SurveyPatch\OpHandlerImport;
use LimeSurvey\Api\Command\V1\SurveyPatch\OpHandlerPermissionInterface;
use LimeSurvey\Api\Command\V1\SurveyPatch\OpHandlerQuestionCondition;
use LimeSurvey\Api\Command\V1\SurveyPatch\OpHandlerQuestionGroup;
use LimeSurvey\Api\Command\V1\SurveyPatch\OpHandlerQuestionUpdate;
use LimeSurvey\Api\Command\V1\SurveyPatch\OpHandlerSurveyStatus;
use LimeSurvey\Api\Command\V1\SurveyPatch\OpHandlerSurveyUpdate;
use LimeSurvey\Api\Command\V1\Transformer\Input\TransformerInputSurvey;
use LimeSurvey\Api\Command\V1\SurveyPatch\PatcherSurvey;
use LimeSurvey\DI;
use LimeSurvey\Models\Services\Exception\NotFoundException;
use LimeSurvey\Models\Services\Exception\PermissionDeniedException;
use LimeSurvey\Models\Services\SurveyActivate;
use LimeSurvey\ObjectPatch\Op\OpStandard;
use ls\tests\TestBaseClass;
use ls\tests\unit\api\command\mixin\AssertResponse;

/**
 * Tests that a survey patch with an operation the user may not apply answers
 * 403 Forbidden before anything is written to the database.
 */
class SurveyPatchPermissionTest extends TestBaseClass
{
    use AssertResponse;

    /** @var int A user with read permissions on the survey only. */
    private static int $readOnlyUserId;

    /** @var int A user who may update the survey settings, but not the survey content or texts. */
    private static int $settingsUserId;

    /** @var int A user who may create responses, but not update the survey content. */
    private static int $responsesUserId;

    /** @var int A user who may update the survey content, but not create responses. */
    private static int $contentUserId;

    /** @var int A user who may create responses and participants. */
    private static int $responsesTokensUserId;

    /** @var int A question of the test survey. */
    private static int $questionId;

    /**
     * Imports the test survey and creates the users.
     *
     * @return void
     */
    public static function setUpBeforeClass(): void
    {
        parent::setUpBeforeClass();
        self::importSurvey(self::$surveysFolder . '/limesurvey_survey_376789_quotas.lss');
        self::$questionId = (int) \Question::model()->find(
            'sid = :sid AND parent_qid = 0',
            [':sid' => self::$surveyId]
        )->qid;

        $login = ['auth_db' => ['read' => 'on']];
        self::$readOnlyUserId = (int) self::createUserWithPermissions(
            ['users_name' => 'patchreadonly', 'full_name' => 'Patch read only', 'email' => 'patchreadonly@example.org'],
            $login
        )->uid;
        self::$settingsUserId = (int) self::createUserWithPermissions(
            ['users_name' => 'patchsettings', 'full_name' => 'Patch settings', 'email' => 'patchsettings@example.org'],
            $login
        )->uid;

        self::$responsesUserId = (int) self::createUserWithPermissions(
            [
                'users_name' => 'patchresponses',
                'full_name' => 'Patch responses',
                'email' => 'patchresponses@example.org',
            ],
            $login
        )->uid;

        self::$contentUserId = (int) self::createUserWithPermissions(
            ['users_name' => 'patchcontent', 'full_name' => 'Patch content', 'email' => 'patchcontent@example.org'],
            $login
        )->uid;

        self::$responsesTokensUserId = (int) self::createUserWithPermissions(
            ['users_name' => 'patchrestore', 'full_name' => 'Patch restore', 'email' => 'patchrestore@example.org'],
            $login
        )->uid;

        foreach (['survey', 'surveycontent', 'surveysettings', 'surveylocale'] as $permission) {
            self::addSurveyPermission(self::$readOnlyUserId, $permission, false);
            self::addSurveyPermission(self::$responsesTokensUserId, $permission, false);
            self::addSurveyPermission(self::$settingsUserId, $permission, $permission === 'surveysettings');
            self::addSurveyPermission(self::$responsesUserId, $permission, false);
            self::addSurveyPermission(self::$contentUserId, $permission, $permission === 'surveycontent');
        }
        self::addSurveyCreatePermission(self::$responsesUserId, 'responses');
        self::addSurveyCreatePermission(self::$responsesTokensUserId, 'responses');
        self::addSurveyCreatePermission(self::$responsesTokensUserId, 'tokens');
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
            self::$readOnlyUserId,
            self::$settingsUserId,
            self::$responsesUserId,
            self::$contentUserId,
            self::$responsesTokensUserId,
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
     * A read-only user gets 403, and neither the survey nor the question changes,
     * not even the survey's last modified date.
     *
     * @return void
     */
    public function testReadOnlyUserGetsForbiddenAndNothingIsWritten(): void
    {
        $before = $this->getStoredState();
        \Yii::app()->session['loginID'] = self::$readOnlyUserId;

        $response = $this->runPatch([
            $this->surveySettingsOp(),
            $this->questionCodeOp(),
        ]);

        $this->assertResponseStatus($response, new StatusErrorForbidden());
        $this->assertSame($before, $this->getStoredState());
    }

    /**
     * A patch with one allowed and one forbidden operation applies neither of them.
     *
     * @return void
     */
    public function testPatchWithAForbiddenOperationAppliesNothing(): void
    {
        $before = $this->getStoredState();
        \Yii::app()->session['loginID'] = self::$settingsUserId;

        $response = $this->runPatch([
            $this->surveySettingsOp(),
            $this->questionCodeOp(),
        ]);

        $this->assertResponseStatus($response, new StatusErrorForbidden());
        $this->assertSame($before, $this->getStoredState());
    }

    /**
     * A patch with only allowed operations is applied as before.
     *
     * @return void
     */
    public function testAllowedPatchIsApplied(): void
    {
        \Yii::app()->session['loginID'] = self::$settingsUserId;

        $response = $this->runPatch([$this->surveySettingsOp()]);

        $this->assertResponseStatus($response, new StatusSuccess());
        \Survey::model()->resetCache();
        $this->assertSame(
            'Y',
            \Survey::model()->findByPk(self::$surveyId)->ipanonymize
        );
    }

    /**
     * Every survey patch handler can check the permission before anything is applied.
     *
     * @return void
     */
    public function testEveryHandlerChecksThePermissionUpFront(): void
    {
        foreach (PatcherSurvey::OP_HANDLER_CLASSES as $class) {
            $this->assertTrue(
                is_subclass_of($class, OpHandlerPermissionInterface::class),
                $class . ' does not implement OpHandlerPermissionInterface'
            );
        }
    }

    /**
     * Saving a condition expression needs the survey content update permission.
     *
     * @return void
     */
    public function testConditionScriptNeedsContentUpdatePermission(): void
    {
        \Yii::app()->session['loginID'] = self::$settingsUserId;
        $handler = DI::getContainer()->get(OpHandlerQuestionCondition::class);

        $this->expectException(PermissionDeniedException::class);
        $handler->checkPermission(OpStandard::factory(
            'questionCondition',
            'update',
            self::$questionId,
            ['qid' => self::$questionId, 'action' => 'conditionScript', 'script' => '1'],
            ['id' => self::$surveyId]
        ));
    }

    /**
     * Restoring archived responses writes responses, so it needs the response
     * create permission, like importing responses in the classic editor. The
     * survey content update permission isn't enough.
     *
     * @return void
     */
    public function testRestoringResponsesNeedsResponsesCreatePermission(): void
    {
        $handler = DI::getContainer()->get(OpHandlerImport::class);

        // The response create permission is enough: The survey has no archived participants
        \Yii::app()->session['loginID'] = self::$responsesUserId;
        $handler->checkPermission($this->restoreResponsesOp());
        $this->assertSame([], $handler->validateOperation($this->restoreResponsesOp()));

        // The survey content update permission is not
        \Yii::app()->session['loginID'] = self::$contentUserId;
        $this->expectException(PermissionDeniedException::class);
        $handler->checkPermission($this->restoreResponsesOp());
    }

    /**
     * Restoring also restores the archived participant table, which needs the
     * participant create or survey settings update permission, like restoring
     * it in the classic participant list.
     *
     * @return void
     */
    public function testRestoringArchivedParticipantsNeedsParticipantCreatePermission(): void
    {
        $surveyActivate = \Mockery::mock(SurveyActivate::class);
        $surveyActivate->shouldReceive('hasArchivedParticipants')
            ->with(self::$surveyId)
            ->andReturn(true);
        $handler = new OpHandlerImport($surveyActivate);

        // Responses and participants may be created
        \Yii::app()->session['loginID'] = self::$responsesTokensUserId;
        $handler->checkPermission($this->restoreResponsesOp());

        // Only responses may be created
        \Yii::app()->session['loginID'] = self::$responsesUserId;
        $this->expectException(PermissionDeniedException::class);
        $handler->checkPermission($this->restoreResponsesOp());
    }

    /**
     * In an active survey with participants, a deactivation earlier in the same
     * patch archives the participant table, and the restore would bring it back.
     * So the restore needs the participant permission before anything is applied.
     *
     * @return void
     */
    public function testRestoringParticipantsArchivedInTheSamePatchNeedsParticipantCreatePermission(): void
    {
        $handler = $this->importHandlerWithoutArchivedParticipants();
        $patch = [$this->deactivateOp(), $this->restoreResponsesOp()];

        $this->setActiveWithParticipants(true);
        try {
            // Responses and participants may be created
            \Yii::app()->session['loginID'] = self::$responsesTokensUserId;
            $handler->checkPatchPermission($this->restoreResponsesOp(), $patch);

            // Only responses may be created
            \Yii::app()->session['loginID'] = self::$responsesUserId;
            $this->expectException(PermissionDeniedException::class);
            $handler->checkPatchPermission($this->restoreResponsesOp(), $patch);
        } finally {
            $this->setActiveWithParticipants(false);
        }
    }

    /**
     * A save that deactivates the survey and restores its archives is refused
     * as a whole for a user who may deactivate and restore responses, but not
     * participants: The deactivation would archive the participant table, and
     * the restore would bring it back. Nothing is applied, so the survey stays
     * active with its participant table.
     *
     * @return void
     */
    public function testDeactivationAndRestoreWithoutParticipantPermissionAppliesNothing(): void
    {
        $activation = new \Permission();
        $activation->entity = 'survey';
        $activation->entity_id = self::$surveyId;
        $activation->uid = self::$responsesUserId;
        $activation->permission = 'surveyactivation';
        $activation->update_p = 1;
        $activation->save();
        $this->setActiveWithParticipants(true);
        try {
            \Yii::app()->session['loginID'] = self::$responsesUserId;

            $response = $this->runPatch([
                [
                    'entity' => 'surveyStatus',
                    'op' => 'update',
                    'id' => self::$surveyId,
                    'props' => ['deactivate' => true],
                ],
                [
                    'entity' => 'importResponses',
                    'op' => 'update',
                    'id' => self::$surveyId,
                    'props' => ['timestamp' => 20250303173908, 'preserveIDs' => false],
                ],
            ]);

            $this->assertResponseStatus($response, new StatusErrorForbidden());
            \Survey::model()->resetCache();
            $this->assertSame('Y', \Survey::model()->findByPk(self::$surveyId)->active);
            $this->assertTrue(tableExists('{{tokens_' . self::$surveyId . '}}'));
        } finally {
            \Yii::app()->session['loginID'] = 1;
            $activation->delete();
            $this->setActiveWithParticipants(false);
        }
    }

    /**
     * Adding a question needs the content create permission, as in the classic
     * editor: The update permission alone is refused, and nothing is added.
     *
     * @return void
     */
    public function testAddingAQuestionWithoutCreatePermissionIsRefused(): void
    {
        $questionsBefore = $this->countQuestions();
        \Yii::app()->session['loginID'] = self::$contentUserId;

        $response = $this->runPatch([$this->questionCreateOp('NEWQ1')]);

        $this->assertResponseStatus($response, new StatusErrorForbidden());
        $this->assertSame($questionsBefore, $this->countQuestions());
    }

    /**
     * The content create permission is enough to add a question: The update
     * permission isn't needed for it.
     *
     * @return void
     */
    public function testAddingAQuestionNeedsOnlyTheCreatePermission(): void
    {
        $questionsBefore = $this->countQuestions();
        $content = \Permission::model()->findByAttributes([
            'entity' => 'survey',
            'entity_id' => self::$surveyId,
            'uid' => self::$readOnlyUserId,
            'permission' => 'surveycontent',
        ]);
        $content->create_p = 1;
        $content->save();
        try {
            \Yii::app()->session['loginID'] = self::$readOnlyUserId;

            $response = $this->runPatch([$this->questionCreateOp('NEWQ2')]);

            $this->assertResponseStatus($response, new StatusSuccess());
            $this->assertSame($questionsBefore + 1, $this->countQuestions());
        } finally {
            \Yii::app()->session['loginID'] = 1;
            $content->create_p = 0;
            $content->save();
            \Question::model()->deleteAllByAttributes(['sid' => self::$surveyId, 'title' => 'NEWQ2']);
        }
    }

    /**
     * An activation can restore the archives itself: It then needs the same
     * permissions as a restore, checked before anything is applied. So a user
     * who may only activate gets the patch refused, and the survey stays
     * inactive.
     *
     * @return void
     */
    public function testActivationWithRestoreNeedsTheRestorePermission(): void
    {
        $activation = new \Permission();
        $activation->entity = 'survey';
        $activation->entity_id = self::$surveyId;
        $activation->uid = self::$readOnlyUserId;
        $activation->permission = 'surveyactivation';
        $activation->update_p = 1;
        $activation->save();
        try {
            \Yii::app()->session['loginID'] = self::$readOnlyUserId;

            $response = $this->runPatch([
                [
                    'entity' => 'surveyStatus',
                    'op' => 'update',
                    'id' => self::$surveyId,
                    'props' => ['activate' => true, 'restore' => true],
                ],
            ]);

            $this->assertResponseStatus($response, new StatusErrorForbidden());
            \Survey::model()->resetCache();
            $this->assertSame('N', \Survey::model()->findByPk(self::$surveyId)->active);
        } finally {
            \Yii::app()->session['loginID'] = 1;
            $activation->delete();
            $this->setSurveyActive('N');
        }
    }

    /**
     * Without restoring, activating needs the activation permission only.
     *
     * @return void
     */
    public function testActivationWithoutRestoreNeedsOnlyTheActivationPermission(): void
    {
        $activation = new \Permission();
        $activation->entity = 'survey';
        $activation->entity_id = self::$surveyId;
        $activation->uid = self::$readOnlyUserId;
        $activation->permission = 'surveyactivation';
        $activation->update_p = 1;
        $activation->save();
        try {
            \Yii::app()->session['loginID'] = self::$readOnlyUserId;
            $handler = \LimeSurvey\DI::getContainer()->get(OpHandlerSurveyStatus::class);
            $activateOp = OpStandard::factory(
                'surveyStatus',
                'update',
                self::$surveyId,
                ['activate' => true, 'restore' => false],
                ['id' => self::$surveyId]
            );

            $handler->checkPermission($activateOp);
            $this->addToAssertionCount(1);
        } finally {
            \Yii::app()->session['loginID'] = 1;
            $activation->delete();
        }
    }

    /**
     * A deactivation archives the participant table whether the survey is
     * active when the patch starts or only after an activation earlier in the
     * patch: E.g. activate, deactivate, activate and restore on an inactive
     * survey with prepared participants. So with a deactivation in the patch,
     * the restore needs the participant permission up front.
     *
     * @return void
     */
    public function testRestoreAfterAnyDeactivationInThePatchNeedsParticipantCreatePermission(): void
    {
        $handler = $this->importHandlerWithoutArchivedParticipants();
        $activateOp = OpStandard::factory(
            'surveyStatus',
            'update',
            self::$surveyId,
            ['activate' => true],
            ['id' => self::$surveyId]
        );
        $patch = [
            $activateOp,
            $this->deactivateOp(),
            $activateOp,
            $this->restoreResponsesOp(),
        ];

        // Inactive, with prepared participants
        \Token::createTable(self::$surveyId);
        \Yii::app()->db->schema->refresh();
        try {
            \Yii::app()->session['loginID'] = self::$responsesUserId;
            $this->expectException(PermissionDeniedException::class);
            $handler->checkPatchPermission($this->restoreResponsesOp(), $patch);
        } finally {
            $this->setActiveWithParticipants(false);
        }
    }

    /**
     * Without a deactivation in the same patch, the participant table of an
     * active survey stays where it is: The restore doesn't touch it, so the
     * response create permission is enough.
     *
     * @return void
     */
    public function testRestoreWithoutDeactivationNeedsOnlyResponsesCreatePermission(): void
    {
        $handler = $this->importHandlerWithoutArchivedParticipants();

        $this->setActiveWithParticipants(true);
        try {
            \Yii::app()->session['loginID'] = self::$responsesUserId;
            $handler->checkPermission($this->restoreResponsesOp());
            $handler->checkPatchPermission(
                $this->restoreResponsesOp(),
                [$this->questionCodeOpStandard(), $this->restoreResponsesOp()]
            );
            $this->addToAssertionCount(1);
        } finally {
            $this->setActiveWithParticipants(false);
        }
    }

    /**
     * A restore with an invalid survey id fails on its own when it is applied:
     * The permission check up front doesn't reject the whole patch for it.
     *
     * @return void
     */
    public function testRestoreWithInvalidSurveyIdIsNotAPermissionError(): void
    {
        $handler = $this->importHandlerWithoutArchivedParticipants();
        $op = OpStandard::factory(
            'importResponses',
            'update',
            'abc',
            ['timestamp' => 20250303173908],
            ['id' => self::$surveyId]
        );

        \Yii::app()->session['loginID'] = self::$responsesUserId;
        $this->expectException(NotFoundException::class);
        $handler->checkPermission($op);
    }

    /**
     * Right before the restore, an active survey's participant table doesn't count:
     * An activation earlier in the same patch creates it for closed access, and
     * the restore doesn't touch it. Only an archived participant table does.
     *
     * @return void
     */
    public function testRestoreAfterActivationInTheSamePatchNeedsOnlyResponsesCreatePermission(): void
    {
        $surveyActivate = \Mockery::mock(SurveyActivate::class);
        $surveyActivate->shouldReceive('hasArchivedParticipants')
            ->with(self::$surveyId)
            ->andReturn(false);
        $handler = new OpHandlerImport($surveyActivate);

        // As after the activation of a survey with closed access
        $this->setActiveWithParticipants(true);
        try {
            \Yii::app()->session['loginID'] = self::$responsesUserId;
            $this->assertSame([], $handler->validateOperation($this->restoreResponsesOp()));
        } finally {
            $this->setActiveWithParticipants(false);
        }
    }

    /**
     * An operation no handler accepts fails on its own: The other operations are still applied.
     *
     * @return void
     */
    public function testOperationWithoutHandlerFailsOnlyItself(): void
    {
        $this->setIpAnonymize('N');
        \Yii::app()->session['loginID'] = self::$settingsUserId;

        // A survey status change without a status: No handler accepts it
        $response = $this->runPatch([
            $this->surveySettingsOp(),
            ['entity' => 'surveyStatus', 'op' => 'update', 'id' => self::$surveyId, 'props' => ['deactivate' => false]],
        ]);

        $this->assertResponseStatus($response, new StatusSuccess());
        $this->assertSame('surveyStatus', $this->getLastError($response)['entity']);
        $this->assertSame('Y', $this->getStoredState()['ipanonymize']);
    }

    /**
     * Each patch reports only its own results: The errors and the count of
     * applied operations of an earlier patch are not repeated.
     *
     * @return void
     */
    public function testConsecutivePatchesDoNotShareResults(): void
    {
        $this->setIpAnonymize('N');
        \Yii::app()->session['loginID'] = self::$settingsUserId;
        $this->runPatch([
            $this->surveySettingsOp(),
            ['entity' => 'surveyStatus', 'op' => 'update', 'id' => self::$surveyId, 'props' => ['deactivate' => false]],
        ]);

        $response = $this->runPatch([$this->surveySettingsOp()]);

        $this->assertResponseStatus($response, new StatusSuccess());
        $this->assertSame(1, $response->getData()['operationsApplied']);
        $this->assertEmpty($response->getData()['exceptionErrors'] ?? []);
    }

    /**
     * A patch whose operations are all rejected by their validation changes
     * nothing, even after a patch that was applied.
     *
     * @return void
     */
    public function testValidationOnlyPatchAfterAppliedPatchChangesNothing(): void
    {
        $this->setIpAnonymize('N');
        \Yii::app()->session['loginID'] = 1;
        $this->runPatch([$this->surveySettingsOp()]);
        $this->setLastModified('2020-01-01 00:00:00');
        // Read back as stored: MSSQL adds milliseconds to the date
        $lastModified = $this->getStoredState()['lastmodified'];

        // An empty question code is rejected by the validation
        $response = $this->runPatch([
            ['entity' => 'question', 'op' => 'update', 'id' => self::$questionId, 'props' => ['title' => '']],
        ]);

        $this->assertResponseStatus($response, new StatusSuccess());
        $this->assertSame(0, $response->getData()['operationsApplied']);
        $this->assertNotEmpty($response->getData()['validationErrors'] ?? []);
        $this->assertSame($lastModified, $this->getStoredState()['lastmodified']);
    }

    /**
     * An operation for a survey that doesn't exist fails on its own instead of
     * breaking the whole patch.
     *
     * @return void
     */
    public function testOperationForMissingSurveyFailsOnlyItself(): void
    {
        $this->setIpAnonymize('N');

        $response = $this->runPatch([
            $this->surveySettingsOp(),
            ['entity' => 'accessMode', 'op' => 'update', 'id' => 999999, 'props' => ['accessMode' => 'O']],
        ]);

        $this->assertResponseStatus($response, new StatusSuccess());
        $this->assertSame('Survey not found', $this->getLastError($response)['error']);
        $this->assertSame('Y', $this->getStoredState()['ipanonymize']);
    }

    /**
     * A condition operation for a deleted question fails on its own instead of
     * being treated as a missing permission.
     *
     * @return void
     */
    public function testConditionForMissingQuestionFailsOnlyItself(): void
    {
        $this->setIpAnonymize('N');

        $response = $this->runPatch([
            $this->surveySettingsOp(),
            [
                'entity' => 'questionCondition',
                'op' => 'update',
                'id' => 999999,
                'props' => ['qid' => 999999, 'action' => 'conditionScript', 'script' => '1'],
            ],
        ]);

        $this->assertResponseStatus($response, new StatusSuccess());
        $this->assertSame('Question not found', $this->getLastError($response)['error']);
        $this->assertSame('Y', $this->getStoredState()['ipanonymize']);
    }

    /**
     * The survey status handler doesn't keep the action of an earlier operation.
     *
     * @return void
     */
    public function testSurveyStatusDoesNotKeepAnEarlierAction(): void
    {
        $handler = DI::getContainer()->get(OpHandlerSurveyStatus::class);
        $statusOp = fn(array $props) => OpStandard::factory(
            'surveyStatus',
            'update',
            self::$surveyId,
            $props,
            ['id' => self::$surveyId]
        );

        $this->assertTrue($handler->canHandle($statusOp(['expire' => true])));
        $this->assertFalse($handler->canHandle($statusOp(['activate' => false])));
    }

    /**
     * On an active survey, adding a question group is refused by the survey's
     * state when it's applied, not by the up-front permission check.
     *
     * @return void
     */
    public function testGroupCreateOnActiveSurveyIsNotAPermissionError(): void
    {
        $this->setSurveyActive('Y');
        try {
            $handler = DI::getContainer()->get(OpHandlerQuestionGroup::class);
            $handler->checkPermission(OpStandard::factory(
                'questionGroup',
                'create',
                0,
                [],
                ['id' => self::$surveyId]
            ));
        } finally {
            $this->setSurveyActive('N');
        }
        $this->addToAssertionCount(1);
    }

    /**
     * A change of a survey that no longer exists is reported as not found, not
     * as a missing permission.
     *
     * @return void
     */
    public function testChangeOfMissingSurveyIsNotFound(): void
    {
        $handler = DI::getContainer()->get(OpHandlerQuestionUpdate::class);

        $this->expectException(NotFoundException::class);
        $handler->checkPermission(OpStandard::factory(
            'question',
            'update',
            self::$questionId,
            ['title' => 'Changed'],
            ['id' => 999999]
        ));
    }

    /**
     * A survey change that carries texts also needs the survey text elements
     * permission before anything is applied.
     *
     * @return void
     */
    public function testSurveyChangeWithTextsNeedsTextsPermission(): void
    {
        \Yii::app()->session['loginID'] = self::$settingsUserId;
        $language = \Survey::model()->findByPk(self::$surveyId)->language;
        $transformer = \Mockery::mock(TransformerInputSurvey::class);
        $transformer->shouldReceive('transform')
            ->andReturn([$language => ['surveyls_title' => 'Changed']]);
        $handler = new OpHandlerSurveyUpdate(\Survey::model(), $transformer);

        $this->expectException(PermissionDeniedException::class);
        $handler->checkPermission(OpStandard::factory(
            'survey',
            'update',
            self::$surveyId,
            ['title' => 'Changed'],
            ['id' => self::$surveyId]
        ));
    }

    /**
     * Runs the survey patch command for the test survey.
     *
     * @param array $patch The operations.
     * @return \LimeSurvey\Api\Command\Response\Response The command's response.
     */
    private function runPatch(array $patch)
    {
        $command = DI::getContainer()->get(SurveyPatch::class);

        return $command->run(new Request([
            '_id' => self::$surveyId,
            'patch' => $patch,
        ]));
    }

    /**
     * An operation that changes a survey setting (IP address anonymization).
     *
     * @return array The operation.
     */
    private function surveySettingsOp(): array
    {
        return [
            'entity' => 'survey',
            'op' => 'update',
            'id' => self::$surveyId,
            'props' => ['ipAnonymize' => true],
        ];
    }

    /**
     * An operation that adds a long free text question to the first group.
     *
     * @param string $title The code of the new question.
     * @return array The operation.
     */
    private function questionCreateOp(string $title): array
    {
        $groupId = (int) \QuestionGroup::model()->find(
            'sid = :sid',
            [':sid' => self::$surveyId]
        )->gid;

        return [
            'entity' => 'question',
            'op' => 'create',
            'id' => 0,
            'props' => [
                'question' => [
                    'tempId' => 'XXX' . $title,
                    'title' => $title,
                    'type' => 'T',
                    'question_theme_name' => 'longfreetext',
                    'gid' => $groupId,
                    'mandatory' => false,
                ],
                'questionL10n' => ['en' => ['question' => 'New question', 'help' => '']],
            ],
        ];
    }

    /**
     * Counts the questions of the test survey.
     *
     * @return int The number of questions, subquestions included.
     */
    private function countQuestions(): int
    {
        return (int) \Question::model()->countByAttributes(['sid' => self::$surveyId]);
    }

    /**
     * An operation that changes the survey content (a question code).
     *
     * @return array The operation.
     */
    private function questionCodeOp(): array
    {
        return [
            'entity' => 'question',
            'op' => 'update',
            'id' => self::$questionId,
            'props' => ['title' => 'Changed'],
        ];
    }

    /**
     * Reads the stored values the operations would change.
     *
     * @return array The survey's IP anonymization and last modified date, and the question code.
     */
    private function getStoredState(): array
    {
        $survey = \Yii::app()->db->createCommand()
            ->select('ipanonymize, lastmodified')
            ->from('{{surveys}}')
            ->where('sid = :sid', [':sid' => self::$surveyId])
            ->queryRow();
        $title = \Yii::app()->db->createCommand()
            ->select('title')
            ->from('{{questions}}')
            ->where('qid = :qid', [':qid' => self::$questionId])
            ->queryScalar();

        return [
            'ipanonymize' => $survey['ipanonymize'],
            'lastmodified' => $survey['lastmodified'],
            'title' => $title,
        ];
    }

    /**
     * Returns the error of the patch's last failed operation.
     *
     * @param \LimeSurvey\Api\Command\Response\Response $response The command's response.
     * @return array The error with its message, entity and operation.
     */
    private function getLastError($response): array
    {
        $errors = $response->getData()['exceptionErrors'] ?? [];
        $this->assertNotEmpty($errors);

        return json_decode(json_encode(end($errors)), true);
    }

    /**
     * Marks the survey as active or inactive directly, without creating response tables.
     *
     * @param string $value Y or N.
     * @return void
     */
    private function setSurveyActive(string $value): void
    {
        \Yii::app()->db->createCommand()->update(
            '{{surveys}}',
            ['active' => $value],
            'sid = :sid',
            [':sid' => self::$surveyId]
        );
        \Survey::model()->resetCache();
    }

    /**
     * Sets the survey's last modified date directly.
     *
     * @param string $value The date, as stored in the database.
     * @return void
     */
    private function setLastModified(string $value): void
    {
        \Yii::app()->db->createCommand()->update(
            '{{surveys}}',
            ['lastmodified' => $value],
            'sid = :sid',
            [':sid' => self::$surveyId]
        );
        \Survey::model()->resetCache();
    }

    /**
     * Stores the survey's IP address anonymization setting directly.
     *
     * @param string $value Y or N.
     * @return void
     */
    private function setIpAnonymize(string $value): void
    {
        \Yii::app()->db->createCommand()->update(
            '{{surveys}}',
            ['ipanonymize' => $value],
            'sid = :sid',
            [':sid' => self::$surveyId]
        );
        \Survey::model()->resetCache();
    }

    /**
     * Activates the test survey with a participant table, or deactivates it and
     * drops the table again. Only the state is changed: Nothing is archived.
     *
     * @param bool $active Whether the survey is active with a participant table.
     * @return void
     */
    private function setActiveWithParticipants(bool $active): void
    {
        $db = \Yii::app()->db;
        if ($active) {
            \Token::createTable(self::$surveyId);
        } elseif (tableExists('{{tokens_' . self::$surveyId . '}}')) {
            $db->createCommand()->dropTable('{{tokens_' . self::$surveyId . '}}');
        }
        $db->schema->refresh();
        $db->createCommand()->update(
            '{{surveys}}',
            ['active' => $active ? 'Y' : 'N'],
            'sid = :sid',
            [':sid' => self::$surveyId]
        );
        \Survey::model()->resetCache();
    }

    /**
     * The restore handler, for a survey without archived participants.
     *
     * @return OpHandlerImport The handler.
     */
    private function importHandlerWithoutArchivedParticipants(): OpHandlerImport
    {
        $surveyActivate = \Mockery::mock(SurveyActivate::class);
        $surveyActivate->shouldReceive('hasArchivedParticipants')
            ->with(self::$surveyId)
            ->andReturn(false);
        return new OpHandlerImport($surveyActivate);
    }

    /**
     * An operation that deactivates the test survey.
     *
     * @return OpStandard The operation.
     */
    private function deactivateOp(): OpStandard
    {
        return OpStandard::factory(
            'surveyStatus',
            'update',
            self::$surveyId,
            ['deactivate' => true],
            ['id' => self::$surveyId]
        );
    }

    /**
     * An operation that changes a question code of the test survey, as an object.
     *
     * @return OpStandard The operation.
     */
    private function questionCodeOpStandard(): OpStandard
    {
        $op = $this->questionCodeOp();
        return OpStandard::factory(
            $op['entity'],
            $op['op'],
            $op['id'],
            $op['props'],
            ['id' => self::$surveyId]
        );
    }

    /**
     * An operation that restores the test survey's archived responses.
     *
     * @return OpStandard The operation.
     */
    private function restoreResponsesOp(): OpStandard
    {
        return OpStandard::factory(
            'importResponses',
            'update',
            self::$surveyId,
            ['timestamp' => 20250303173908, 'preserveIDs' => false],
            ['id' => self::$surveyId]
        );
    }

    /**
     * Gives a user the create permission on the test survey.
     *
     * @param int $userId The user.
     * @param string $permission The survey permission, e.g. responses.
     * @return void
     */
    private static function addSurveyCreatePermission(int $userId, string $permission): void
    {
        $row = new \Permission();
        $row->entity = 'survey';
        $row->entity_id = self::$surveyId;
        $row->uid = $userId;
        $row->permission = $permission;
        $row->create_p = 1;
        $row->save();
    }

    /**
     * Gives a user read, and optionally update, permission on the test survey.
     *
     * @param int $userId The user.
     * @param string $permission The survey permission, e.g. surveycontent.
     * @param bool $update Whether the user may also update.
     * @return void
     */
    private static function addSurveyPermission(int $userId, string $permission, bool $update): void
    {
        $row = new \Permission();
        $row->entity = 'survey';
        $row->entity_id = self::$surveyId;
        $row->uid = $userId;
        $row->permission = $permission;
        $row->read_p = 1;
        $row->update_p = $update ? 1 : 0;
        $row->save();
    }
}
