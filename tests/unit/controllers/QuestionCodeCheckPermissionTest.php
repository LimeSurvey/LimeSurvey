<?php

namespace ls\tests\controllers;

use ls\tests\TestBaseClass;

/**
 * The question editor checks the question code before saving. The check of an existing question
 * needs the permission to update the survey content, the check of a new question the permission to create it.
 */
class QuestionCodeCheckPermissionTest extends TestBaseClass
{
    /** @var \User[] */
    private static $users = [];

    /** @var \Question */
    private static $question;

    /**
     * Imports a survey and creates one user with only the update and one with only the create permission.
     *
     * @return void
     */
    public static function setUpBeforeClass(): void
    {
        parent::setUpBeforeClass();
        \Yii::import('application.controllers.QuestionAdministrationController', true);
        \Yii::app()->session['loginID'] = 1;
        \Yii::app()->user->setId(1);
        self::importSurvey(self::$surveysFolder . '/limesurvey_survey_268886_testSurveyPermissions.lss');
        self::$question = \Question::model()->findByAttributes(['sid' => self::$surveyId, 'parent_qid' => 0]);

        foreach (['update', 'create'] as $crud) {
            $name = 'tcodecheck' . $crud;
            self::$users[$crud] = self::createUserWithPermissions([
                'users_name' => $name,
                'full_name' => $name,
                'email' => $name . '@example.org',
                'parent_id' => 1,
            ]);
            \Permission::model()->insertSomeRecords([
                'entity_id' => self::$surveyId,
                'entity' => 'survey',
                'uid' => self::$users[$crud]->uid,
                'permission' => 'surveycontent',
                'read_p' => 1,
                $crud . '_p' => 1,
            ]);
        }
    }

    /**
     * Deletes the created users and their permissions.
     *
     * @return void
     */
    public static function tearDownAfterClass(): void
    {
        \Yii::app()->session['loginID'] = 1;
        \Yii::app()->user->setId(1);
        foreach (self::$users as $user) {
            \Permission::model()->deleteAllByAttributes(['uid' => $user->uid]);
            $user->delete();
        }
        self::$users = [];
        parent::tearDownAfterClass();
    }

    /**
     * Runs the question code check as the given user.
     *
     * @param \User $user The user who runs the check
     * @param int $questionId The question ID, 0 for a new question
     * @param string $code The question code to check
     * @return int The HTTP status code: 200 if the check ran, otherwise the status of the thrown exception
     */
    private function runCodeCheck(\User $user, int $questionId, string $code): int
    {
        \Yii::app()->session['loginID'] = (int) $user->uid;
        \Yii::app()->user->setId((int) $user->uid);
        $originalController = \Yii::app()->getController();
        $controller = new \QuestionAdministrationController('questionAdministration');
        \Yii::app()->setController($controller);
        // The action ends the request, which would also end PHPUnit, so the end is replaced by an exception
        $endRequestHandler = function () {
            throw new \CHttpException(200);
        };
        $endRequestState = new \ReflectionProperty(\CApplication::class, '_ended');
        $wasRequestEnded = $endRequestState->getValue(\Yii::app());
        $endRequestState->setValue(\Yii::app(), false);
        \Yii::app()->attachEventHandler('onEndRequest', $endRequestHandler);
        // A new question takes its survey from the request
        $_GET['sid'] = self::$surveyId;
        ob_start();
        try {
            $controller->actionCheckQuestionValidateTitle(self::$surveyId, $questionId, $code);
            $this->fail('The action did not end the request');
        } catch (\CHttpException $exception) {
            return $exception->statusCode;
        } finally {
            ob_end_clean();
            unset($_GET['sid']);
            \Yii::app()->detachEventHandler('onEndRequest', $endRequestHandler);
            $endRequestState->setValue(\Yii::app(), $wasRequestEnded);
            \Yii::app()->setController($originalController);
            \Yii::app()->session['loginID'] = 1;
            \Yii::app()->user->setId(1);
        }
    }

    /**
     * An existing question can be checked with the update permission, but not with only the create permission.
     *
     * @return void
     */
    public function testExistingQuestionNeedsUpdatePermission(): void
    {
        $questionId = (int) self::$question->qid;
        $this->assertSame(200, $this->runCodeCheck(self::$users['update'], $questionId, self::$question->title));
        $this->assertSame(403, $this->runCodeCheck(self::$users['create'], $questionId, self::$question->title));
    }

    /**
     * A new question can be checked with the create permission, but not with only the update permission.
     *
     * @return void
     */
    public function testNewQuestionNeedsCreatePermission(): void
    {
        $this->assertSame(200, $this->runCodeCheck(self::$users['create'], 0, 'newcode1'));
        $this->assertSame(403, $this->runCodeCheck(self::$users['update'], 0, 'newcode1'));
    }
}
