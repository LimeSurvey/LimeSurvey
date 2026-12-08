<?php

namespace ls\tests\unit\api\command;

use LimeSurvey\Api\Command\Request\Request;
use LimeSurvey\Api\Command\Response\Status\StatusSuccess;
use LimeSurvey\Api\Command\V1\SurveyPatch;
use LimeSurvey\DI;
use ls\tests\TestBaseClass;

/**
 * Tests the survey patch for users who may only change some areas of a survey.
 */
class SurveyPatchPermissionTest extends TestBaseClass
{
    /** @var int A user who may update the survey settings, but not the survey content or texts. */
    private static int $settingsUserId;

    /** @var int A user who may update the survey content, but not add to it. */
    private static int $contentUserId;

    /** @var int A user who may add survey content, but not update it. */
    private static int $createUserId;

    /**
     * Imports the test survey and creates the users.
     *
     * @return void
     */
    public static function setUpBeforeClass(): void
    {
        parent::setUpBeforeClass();
        self::importSurvey(self::$surveysFolder . '/limesurvey_survey_376789_quotas.lss');

        $login = ['auth_db' => ['read' => 'on']];
        self::$settingsUserId = self::createUser('patchsettings', $login);
        self::$contentUserId = self::createUser('patchcontent', $login);
        self::$createUserId = self::createUser('patchcreate', $login);

        foreach (['survey', 'surveycontent', 'surveysettings', 'surveylocale'] as $permission) {
            self::addSurveyPermission(self::$settingsUserId, $permission, $permission === 'surveysettings');
            self::addSurveyPermission(self::$contentUserId, $permission, $permission === 'surveycontent');
            self::addSurveyPermission(
                self::$createUserId,
                $permission,
                false,
                $permission === 'surveycontent'
            );
        }
    }

    /**
     * Deletes the test users.
     *
     * @return void
     */
    public static function tearDownAfterClass(): void
    {
        \Yii::app()->session['loginID'] = 1;
        foreach ([self::$settingsUserId, self::$contentUserId, self::$createUserId] as $userId) {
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
     * A user who may only change the survey settings can save a setting: The
     * texts permission is only needed when the change has texts.
     *
     * @return void
     */
    public function testSettingsOnlyUserCanSaveASurveySetting(): void
    {
        \Yii::app()->session['loginID'] = self::$settingsUserId;

        $response = $this->runPatch([[
            'entity' => 'survey',
            'op' => 'update',
            'id' => self::$surveyId,
            'props' => ['ipAnonymize' => true],
        ]]);

        $this->assertInstanceOf(StatusSuccess::class, $response->getStatus());
        \Survey::model()->resetCache();
        $this->assertSame('Y', \Survey::model()->findByPk(self::$surveyId)->ipanonymize);
    }

    /**
     * Adding a question needs the create permission: The update permission
     * isn't enough.
     *
     * @return void
     */
    public function testAddingAQuestionWithoutCreatePermissionIsRefused(): void
    {
        $questionsBefore = $this->countQuestions();
        \Yii::app()->session['loginID'] = self::$contentUserId;

        $response = $this->runPatch([$this->questionCreateOp('NEWQ1')]);

        $this->assertNotEmpty($response->getData()['exceptionErrors'] ?? []);
        $this->assertSame($questionsBefore, $this->countQuestions());
    }

    /**
     * The create permission is enough to add a question: The update
     * permission isn't needed for it.
     *
     * @return void
     */
    public function testAddingAQuestionNeedsOnlyTheCreatePermission(): void
    {
        $questionsBefore = $this->countQuestions();
        \Yii::app()->session['loginID'] = self::$createUserId;
        try {
            $this->runPatch([$this->questionCreateOp('NEWQ2')]);

            // Checked in the database: The patch results also hold the errors
            // of earlier patches in the same request
            $this->assertSame($questionsBefore + 1, $this->countQuestions());
            $this->assertNotNull(
                \Question::model()->findByAttributes(['sid' => self::$surveyId, 'title' => 'NEWQ2'])
            );
        } finally {
            \Yii::app()->session['loginID'] = 1;
            \Question::model()->deleteAllByAttributes(['sid' => self::$surveyId, 'title' => 'NEWQ2']);
        }
    }

    /**
     * A create with the id of an existing question adds a new question: It
     * doesn't change the existing one, which needs the update permission.
     *
     * @return void
     */
    public function testCreatingWithAnExistingQuestionIdDoesNotChangeIt(): void
    {
        $existing = \Question::model()->find(
            'sid = :sid AND parent_qid = 0',
            [':sid' => self::$surveyId]
        );
        $questionsBefore = $this->countQuestions();
        $op = $this->questionCreateOp('NEWQ3');
        $op['props']['question']['qid'] = $existing->qid;
        \Yii::app()->session['loginID'] = self::$createUserId;
        try {
            $this->runPatch([$op]);

            \Question::model()->resetCache();
            $this->assertSame($existing->title, \Question::model()->findByPk($existing->qid)->title);
            $this->assertSame($questionsBefore + 1, $this->countQuestions());
        } finally {
            \Yii::app()->session['loginID'] = 1;
            \Question::model()->deleteAllByAttributes(['sid' => self::$surveyId, 'title' => 'NEWQ3']);
        }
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
     * Creates a user who may log in.
     *
     * @param string $name The user name.
     * @param array $login The global permissions of the user.
     * @return int The id of the user.
     */
    private static function createUser(string $name, array $login): int
    {
        return (int) self::createUserWithPermissions(
            ['users_name' => $name, 'full_name' => $name, 'email' => $name . '@example.org'],
            $login
        )->uid;
    }

    /**
     * Gives a user read, and optionally update or create, permission on the test survey.
     *
     * @param int $userId The user.
     * @param string $permission The survey permission, e.g. surveycontent.
     * @param bool $update Whether the user may also update.
     * @param bool $create Whether the user may also create.
     * @return void
     */
    private static function addSurveyPermission(
        int $userId,
        string $permission,
        bool $update,
        bool $create = false
    ): void {
        $row = new \Permission();
        $row->entity = 'survey';
        $row->entity_id = self::$surveyId;
        $row->uid = $userId;
        $row->permission = $permission;
        $row->read_p = 1;
        $row->update_p = $update ? 1 : 0;
        $row->create_p = $create ? 1 : 0;
        $row->save();
    }
}
