<?php

namespace ls\tests\unit\api\opHandlers;

use LimeSurvey\Api\Command\V1\SurveyPatch\OpHandlerQuestionCondition;
use LimeSurvey\DI;
use LimeSurvey\ObjectPatch\Op\OpStandard;
use ls\tests\TestBaseClass;

/**
 * Tests the permissions of condition changes that are saved together.
 */
class OpHandlerQuestionConditionPermissionTest extends TestBaseClass
{
    /** @var int A user who may update and add survey content, but not delete it. */
    private static int $userId;

    /** @var int A user who may add survey content, but not update it. */
    private static int $createOnlyUserId;

    /**
     * Imports the test survey and creates the user.
     *
     * @return void
     */
    public static function setUpBeforeClass(): void
    {
        parent::setUpBeforeClass();
        self::importSurvey(self::$surveysFolder . '/limesurvey_survey_376789_quotas.lss');

        self::$userId = self::createUserWithContentPermission('conditionnodelete', true);
        self::$createOnlyUserId = self::createUserWithContentPermission('conditioncreateonly', false);
    }

    /**
     * Creates a user who may read and add survey content, but not delete it.
     *
     * @param string $name The user name.
     * @param bool $mayUpdate Whether the user may also update survey content.
     * @return int The user's id.
     */
    private static function createUserWithContentPermission(string $name, bool $mayUpdate): int
    {
        $userId = (int) self::createUserWithPermissions(
            [
                'users_name' => $name,
                'full_name' => $name,
                'email' => $name . '@example.org',
            ],
            ['auth_db' => ['read' => 'on']]
        )->uid;
        $row = new \Permission();
        $row->entity = 'survey';
        $row->entity_id = self::$surveyId;
        $row->uid = $userId;
        $row->permission = 'surveycontent';
        $row->read_p = 1;
        $row->update_p = $mayUpdate ? 1 : 0;
        $row->create_p = 1;
        $row->delete_p = 0;
        $row->save();
        return $userId;
    }

    /**
     * Deletes the test user.
     *
     * @return void
     */
    public static function tearDownAfterClass(): void
    {
        \Yii::app()->session['loginID'] = 1;
        foreach ([self::$userId, self::$createOnlyUserId] as $userId) {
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
     * A refused condition change doesn't refuse the next change of the same
     * save: Each change only needs its own permission.
     *
     * @return void
     */
    public function testARefusedChangeDoesNotRefuseTheNextOne(): void
    {
        $qid = $this->getQuestionId();
        $handler = DI::getContainer()->make(OpHandlerQuestionCondition::class);
        \Yii::app()->session['loginID'] = self::$userId;

        // Deleting needs the delete permission, which the user doesn't have
        $refusal = null;
        try {
            $handler->validateOperation($this->conditionOp($qid, ['action' => 'deleteAllConditions']));
        } catch (\Exception $e) {
            $refusal = $e->getMessage();
        }
        $this->assertSame('Missing delete permission from ' . self::$surveyId, $refusal);

        // Changing the condition script only needs the update permission
        $this->assertSame(
            [],
            $handler->validateOperation($this->conditionOp($qid, ['action' => 'conditionScript', 'script' => '1']))
        );
    }

    /**
     * A change without a known action needs the update permission: Without
     * it, no permission would be checked at all.
     *
     * @return void
     */
    public function testAChangeWithoutAKnownActionNeedsTheUpdatePermission(): void
    {
        $qid = $this->getQuestionId();
        $handler = DI::getContainer()->make(OpHandlerQuestionCondition::class);
        $unknownAction = ['scenarios' => [['conditions' => []]]];

        \Yii::app()->session['loginID'] = self::$userId;
        $this->assertSame([], $handler->validateOperation($this->conditionOp($qid, $unknownAction)));

        \Yii::app()->session['loginID'] = self::$createOnlyUserId;
        $this->expectExceptionMessage('Missing update permission from ' . self::$surveyId);
        $handler->validateOperation($this->conditionOp($qid, $unknownAction));
    }

    /**
     * A change of a question that no longer exists, e.g. deleted while its
     * conditions were open, is refused with the permission error, not a PHP
     * warning about the missing question.
     *
     * @return void
     */
    public function testAChangeOfAMissingQuestionIsRefused(): void
    {
        $missingQid = (int)\Question::model()->getDbConnection()
            ->createCommand('SELECT MAX(qid) FROM {{questions}}')->queryScalar() + 1000;
        $handler = DI::getContainer()->make(OpHandlerQuestionCondition::class);
        \Yii::app()->session['loginID'] = self::$userId;

        $this->expectExceptionMessage('Missing update permission from 0');
        $handler->validateOperation(
            $this->conditionOp($missingQid, ['action' => 'conditionScript', 'script' => '1'])
        );
    }

    /**
     * Returns the id of a question of the test survey.
     *
     * @return int The question's id.
     */
    private function getQuestionId(): int
    {
        return (int) \Question::model()->find(
            'sid = :sid AND parent_qid = 0',
            [':sid' => self::$surveyId]
        )->qid;
    }

    /**
     * Creates a condition change of a question.
     *
     * @param int $qid The question.
     * @param array $props The change's props, without the question id.
     * @return OpStandard The operation.
     */
    private function conditionOp(int $qid, array $props): OpStandard
    {
        return OpStandard::factory(
            'questionCondition',
            'update',
            $qid,
            array_merge(['qid' => $qid], $props),
            ['id' => self::$surveyId]
        );
    }
}
