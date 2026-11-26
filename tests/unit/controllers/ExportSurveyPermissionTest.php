<?php

namespace ls\tests;

/**
 * The survey export answers 403 to users without the survey content export permission.
 */
class ExportSurveyPermissionTest extends TestBaseClass
{
    /** @var int A user with read permissions on the survey only. */
    private static int $readOnlyUserId;

    /**
     * Imports the test survey and creates the read-only user.
     *
     * @return void
     */
    public static function setUpBeforeClass(): void
    {
        parent::setUpBeforeClass();
        \Yii::import('application.controllers.admin.Export', true);
        self::importSurvey(self::$surveysFolder . '/limesurvey_survey_186734.lss');

        self::$readOnlyUserId = (int) self::createUserWithPermissions(
            ['users_name' => 'exportreadonly', 'full_name' => 'Export read only', 'email' => 'exportreadonly@example.org'],
            ['auth_db' => ['read' => 'on']]
        )->uid;
        foreach (['survey', 'surveycontent'] as $permissionName) {
            $permission = new \Permission();
            $permission->entity = 'survey';
            $permission->entity_id = self::$surveyId;
            $permission->uid = self::$readOnlyUserId;
            $permission->permission = $permissionName;
            $permission->read_p = 1;
            $permission->save();
        }
    }

    /**
     * Deletes the read-only user.
     *
     * @return void
     */
    public static function tearDownAfterClass(): void
    {
        \Yii::app()->session['loginID'] = 1;
        \Permission::model()->deleteAllByAttributes(['uid' => self::$readOnlyUserId]);
        \User::model()->deleteByPk(self::$readOnlyUserId);
        parent::tearDownAfterClass();
    }

    /**
     * Logs the superadmin back in and clears the request parameters.
     *
     * @return void
     */
    protected function tearDown(): void
    {
        \Yii::app()->session['loginID'] = 1;
        unset($_GET['surveyid'], $_GET['action']);
        parent::tearDown();
    }

    /**
     * Without the survey content export permission, the export answers 403
     * instead of an empty page.
     *
     * @return void
     */
    public function testExportWithoutPermissionIsForbidden(): void
    {
        \Yii::app()->session['loginID'] = self::$readOnlyUserId;
        $_GET['surveyid'] = self::$surveyId;
        $_GET['action'] = 'exportstructurexml';

        $export = new \Export(new \AdminController('dummyid'), 'export');

        try {
            $export->survey();
            $this->fail('The export did not answer 403');
        } catch (\CHttpException $e) {
            $this->assertSame(403, $e->statusCode);
        }
    }
}
