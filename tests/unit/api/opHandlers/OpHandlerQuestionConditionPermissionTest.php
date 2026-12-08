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

    /**
     * Imports the test survey and creates the user.
     *
     * @return void
     */
    public static function setUpBeforeClass(): void
    {
        parent::setUpBeforeClass();
        self::importSurvey(self::$surveysFolder . '/limesurvey_survey_376789_quotas.lss');

        self::$userId = (int) self::createUserWithPermissions(
            [
                'users_name' => 'conditionnodelete',
                'full_name' => 'conditionnodelete',
                'email' => 'conditionnodelete@example.org',
            ],
            ['auth_db' => ['read' => 'on']]
        )->uid;
        $row = new \Permission();
        $row->entity = 'survey';
        $row->entity_id = self::$surveyId;
        $row->uid = self::$userId;
        $row->permission = 'surveycontent';
        $row->read_p = 1;
        $row->update_p = 1;
        $row->create_p = 1;
        $row->delete_p = 0;
        $row->save();
    }

    /**
     * Deletes the test user.
     *
     * @return void
     */
    public static function tearDownAfterClass(): void
    {
        \Yii::app()->session['loginID'] = 1;
        \Permission::model()->deleteAllByAttributes(['uid' => self::$userId]);
        \User::model()->deleteByPk(self::$userId);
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
        $qid = (int) \Question::model()->find(
            'sid = :sid AND parent_qid = 0',
            [':sid' => self::$surveyId]
        )->qid;
        $handler = DI::getContainer()->make(OpHandlerQuestionCondition::class);
        \Yii::app()->session['loginID'] = self::$userId;

        // Deleting needs the delete permission, which the user doesn't have
        try {
            $handler->validateOperation($this->conditionOp($qid, ['action' => 'deleteAllConditions']));
            $this->fail('Deleting the conditions should be refused');
        } catch (\Exception $e) {
            $this->assertStringContainsString('delete', $e->getMessage());
        }

        // Changing the condition script only needs the update permission
        $this->assertSame(
            [],
            $handler->validateOperation($this->conditionOp($qid, ['action' => 'conditionScript', 'script' => '1']))
        );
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
