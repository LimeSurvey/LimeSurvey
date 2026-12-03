<?php

namespace ls\tests\controllers;

use ls\tests\TestBaseClass;

/**
 * Deleting the survey permissions of a user is only allowed for users the current user can see
 * according to 'usercontrolSameGroupPolicy'.
 */
class SurveyPermissionsDeleteUserTest extends TestBaseClass
{
    /** @var \User[] */
    private static $users = [];

    /** @var mixed */
    private static $originalPolicy;

    public static function setUpBeforeClass(): void
    {
        parent::setUpBeforeClass();
        \Yii::import('application.controllers.SurveyPermissionsController', true);
        \Yii::app()->session['loginID'] = 1;
        \Yii::app()->user->setId(1);
        self::$originalPolicy = \Yii::app()->getConfig('usercontrolSameGroupPolicy');
        \Yii::app()->setConfig('usercontrolSameGroupPolicy', true);
        self::importSurvey(self::$surveysFolder . '/limesurvey_survey_268886_testSurveyPermissions.lss');

        foreach (['editor', 'visible', 'hidden'] as $name) {
            self::$users[$name] = self::createUserWithPermissions([
                'users_name' => 'tpermdelete' . $name,
                'full_name' => 'tpermdelete' . $name,
                'email' => 'tpermdelete' . $name . '@example.org',
                'parent_id' => 1,
            ]);
        }
        \User::model()->updateByPk(self::$users['visible']->uid, ['parent_id' => self::$users['editor']->uid]);

        $rows = [
            ['editor', 'survey', ['read_p' => 1]],
            ['editor', 'surveysecurity', ['read_p' => 1, 'delete_p' => 1]],
            ['visible', 'survey', ['read_p' => 1]],
            ['visible', 'responses', ['export_p' => 1]],
            ['hidden', 'survey', ['read_p' => 1]],
            ['hidden', 'responses', ['export_p' => 1]],
        ];
        foreach ($rows as [$name, $permission, $cruds]) {
            \Permission::model()->insertSomeRecords(array_merge([
                'entity_id' => self::$testSurvey->sid,
                'entity' => 'survey',
                'uid' => self::$users[$name]->uid,
                'permission' => $permission,
            ], $cruds));
        }
    }

    public static function tearDownAfterClass(): void
    {
        \Yii::app()->session['loginID'] = 1;
        \Yii::app()->user->setId(1);
        \Yii::app()->setConfig('usercontrolSameGroupPolicy', self::$originalPolicy);
        foreach (self::$users as $user) {
            \Permission::model()->deleteAllByAttributes(['uid' => $user->uid]);
            $user->delete();
        }
        parent::tearDownAfterClass();
    }

    /**
     * Runs the delete action as the editor and returns the HTTP status code of a thrown exception,
     * 302 if the action redirected.
     * @param \User $target
     * @return int|null
     */
    private function runDeleteUserPermissions(\User $target): ?int
    {
        $editorId = (int) self::$users['editor']->uid;
        \Yii::app()->session['loginID'] = $editorId;
        \Yii::app()->user->setId($editorId);
        $_POST['surveyid'] = self::$testSurvey->sid;
        $_POST['userid'] = $target->uid;
        $controller = new class ('surveyPermissions') extends \SurveyPermissionsController {
            public function redirect($url, $terminate = true, $statusCode = 302)
            {
                throw new \CHttpException($statusCode);
            }
        };
        $originalController = \Yii::app()->getController();
        \Yii::app()->setController($controller);
        ob_start();
        try {
            $controller->actionDeleteUserPermissions();
            return null;
        } catch (\CHttpException $exception) {
            return $exception->statusCode;
        } finally {
            ob_end_clean();
            // The action sets flash messages, other tests check that there are none
            \Yii::app()->user->getFlashes();
            \Yii::app()->setController($originalController);
            unset($_POST['surveyid'], $_POST['userid']);
            \Yii::app()->session['loginID'] = 1;
            \Yii::app()->user->setId(1);
        }
    }

    private function countPermissionRows(\User $user): int
    {
        return (int) \Permission::model()->countByAttributes([
            'entity' => 'survey',
            'entity_id' => self::$testSurvey->sid,
            'uid' => $user->uid,
        ]);
    }

    public function testDeletingPermissionsOfUserOutsideGroupsIsRejected()
    {
        $this->assertSame(403, $this->runDeleteUserPermissions(self::$users['hidden']));
        $this->assertSame(2, $this->countPermissionRows(self::$users['hidden']));
    }

    public function testDeletingPermissionsOfVisibleUserIsAllowed()
    {
        $this->assertSame(302, $this->runDeleteUserPermissions(self::$users['visible']));
        $this->assertSame(0, $this->countPermissionRows(self::$users['visible']));
    }
}
