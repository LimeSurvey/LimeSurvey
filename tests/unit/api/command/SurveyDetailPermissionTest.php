<?php

namespace ls\tests\unit\api\command;

use LimeSurvey\Api\Command\Request\Request;
use LimeSurvey\Api\Command\V1\SurveyDetail;
use LimeSurvey\Api\Command\V1\SurveyList;
use LimeSurvey\Libraries\Api\Command\V1\UserDetail;
use LimeSurvey\DI;
use LimeSurvey\Models\Services\SurveyDetailService;
use ls\tests\TestBaseClass;

/**
 * Tests that the survey data of the editor holds only what the current user
 * may see, also when it comes from the cache.
 */
class SurveyDetailPermissionTest extends TestBaseClass
{
    /** @var int A user who may only read the survey and its content. */
    private static int $readUserId;

    /** @var int A user who may read the survey settings, but no themes. */
    private static int $settingsUserId;

    /** @var \CCache|null The cache component before the test. */
    private static $originalCache;

    /**
     * Imports the test survey, creates the test users and uses a real
     * cache: In debug mode, e.g. in the tests, nothing is cached otherwise.
     *
     * @return void
     */
    public static function setUpBeforeClass(): void
    {
        parent::setUpBeforeClass();
        self::importSurvey(self::$surveysFolder . '/limesurvey_survey_376789_quotas.lss');

        self::$readUserId = (int) self::createUserWithPermissions(
            ['users_name' => 'detailreader', 'full_name' => 'detailreader', 'email' => 'detailreader@example.org'],
            ['auth_db' => ['read' => 'on']]
        )->uid;
        self::$settingsUserId = (int) self::createUserWithPermissions(
            ['users_name' => 'detailsettings', 'full_name' => 'detailsettings', 'email' => 'detailsettings@example.org'],
            ['auth_db' => ['read' => 'on']]
        )->uid;
        $granted = [
            self::$readUserId => ['survey', 'surveycontent'],
            self::$settingsUserId => ['survey', 'surveycontent', 'surveysettings'],
        ];
        foreach ($granted as $userId => $permissions) {
            foreach ($permissions as $permission) {
                $row = new \Permission();
                $row->entity = 'survey';
                $row->entity_id = self::$surveyId;
                $row->uid = $userId;
                $row->permission = $permission;
                $row->read_p = 1;
                $row->save();
            }
        }

        // The survey menus build their links with the current controller
        \Yii::app()->setController(new \CController('test'));

        self::$originalCache = \Yii::app()->getComponent('cache');
        $cache = new \CFileCache();
        $cache->cachePath = \Yii::app()->getRuntimePath() . '/cache-survey-detail-test';
        $cache->init();
        \Yii::app()->setComponent('cache', $cache);
    }

    /**
     * Restores the cache and the controller, and deletes the test users.
     *
     * @return void
     */
    public static function tearDownAfterClass(): void
    {
        \Yii::app()->cache->flush();
        \Yii::app()->setComponent('cache', self::$originalCache);
        \Yii::app()->setController(null);
        \Yii::app()->session['loginID'] = 1;
        foreach ([self::$readUserId, self::$settingsUserId] as $userId) {
            \Permission::model()->deleteAllByAttributes(['uid' => $userId]);
            \User::model()->deleteByPk($userId);
        }
        parent::tearDownAfterClass();
    }

    /**
     * Starts each test without a cached survey, as the superadmin.
     *
     * @return void
     */
    protected function setUp(): void
    {
        parent::setUp();
        (new SurveyDetailService())->removeCache(self::$surveyId);
        \Yii::app()->session['loginID'] = 1;
    }

    /**
     * Restores the superadmin.
     *
     * @return void
     */
    protected function tearDown(): void
    {
        \Yii::app()->session['loginID'] = 1;
        parent::tearDown();
    }

    /**
     * Loads the survey's data as the given user.
     *
     * @param int $userId The user.
     * @return array The survey's data.
     */
    private function loadAs(int $userId): array
    {
        \Yii::app()->session['loginID'] = $userId;
        $response = DI::getContainer()->get(SurveyDetail::class)
            ->run(new Request(['_id' => self::$surveyId]));

        return $response->getData()['survey'];
    }

    /**
     * The survey check answers "not changed" with the fingerprint of the
     * user's permissions, so the editor notices a permission change without
     * loading the permissions every time.
     *
     * @return void
     */
    public function testTheSurveyCheckSendsThePermissionsFingerprint(): void
    {
        \Yii::app()->session['loginID'] = self::$readUserId;
        $full = DI::getContainer()->get(SurveyDetail::class)
            ->run(new Request(['_id' => self::$surveyId]))->getData();
        $this->assertNotEmpty($full['permissionsHash']);

        // Checked after the last change of the survey
        $_GET['ts'] = (string) (time() + 3600);
        try {
            $check = DI::getContainer()->get(SurveyDetail::class)
                ->run(new Request(['_id' => self::$surveyId]))->getData();
        } finally {
            unset($_GET['ts']);
        }
        $this->assertSame('not changed', $check['survey']);
        $this->assertSame($full['permissionsHash'], $check['permissionsHash']);
    }

    /**
     * A user who may only read the survey gets their own menus and
     * permission, not those of the user who loaded the survey into the cache.
     *
     * @return void
     */
    public function testAReadOnlyUserDoesNotGetTheCachedDataOfAnAdmin(): void
    {
        $this->loadAs(1);
        $survey = $this->loadAs(self::$readUserId);

        $this->assertFalse($survey['hasSurveyUpdatePermission']);
        $this->assertArrayNotHasKey('generalsettings', $survey['surveyMenus']['settings']['entries'] ?? []);
        $this->assertArrayHasKey('listQuestions', $survey['surveyMenus']['mainmenu']['entries']);
    }

    /**
     * An admin gets their own menus and permission, not those of a read-only
     * user who loaded the survey into the cache.
     *
     * @return void
     */
    public function testAnAdminDoesNotGetTheCachedDataOfAReadOnlyUser(): void
    {
        $this->loadAs(self::$readUserId);
        $survey = $this->loadAs(1);

        $this->assertTrue($survey['hasSurveyUpdatePermission']);
        $this->assertArrayHasKey('generalsettings', $survey['surveyMenus']['settings']['entries']);
        $this->assertArrayHasKey('ownersList', $survey);
        $this->assertArrayHasKey('adminEmail', $survey);
    }

    /**
     * A user who may only read the survey and its content doesn't get its
     * settings, but its texts, as in the classic survey overview.
     *
     * @return void
     */
    public function testAReadOnlyUserGetsTheTextsButNoSettings(): void
    {
        $survey = $this->loadAs(self::$readUserId);

        $this->assertArrayHasKey('adminEmail', $survey);
        $this->assertArrayHasKey('email', $survey['owner']);
        foreach (['bounceEmail', 'bounceAccountHost', 'bounceAccountPass', 'emailNotificationTo', 'ownersList', 'groupsList'] as $field) {
            $this->assertArrayNotHasKey($field, $survey);
        }
        foreach ($survey['languageSettings'] as $languageSettings) {
            $this->assertArrayHasKey('welcomeText', $languageSettings);
            $this->assertArrayHasKey('endText', $languageSettings);
        }
        $this->assertNotEmpty($survey['questionGroups']);
    }

    /**
     * The owner's sign-in times and preferences and server paths are sent to
     * no one, not even to a superadmin: The classic survey overview shows only
     * the owner's name and email.
     *
     * @return void
     */
    public function testNeverSendsTheOwnersDetailsOrServerPaths(): void
    {
        $survey = $this->loadAs(1);

        $this->assertSame(['uid', 'name', 'fullName', 'email'], array_keys($survey['owner']));
        $this->assertSame(['uid', 'name', 'fullName', 'email'], array_keys($survey['ownerInherited']));
        $this->assertStringNotContainsString('resolvedOptionImagePaths', json_encode($survey));
    }

    /**
     * A user without theme permissions finds the survey's inherited theme in
     * the theme list, also when the survey comes from the cache.
     *
     * @return void
     */
    public function testTheInheritedThemeIsListedOnACachedLoad(): void
    {
        \Survey::model()->updateByPk(self::$surveyId, ['template' => 'inherit']);
        try {
            $this->loadAs(1);
            $survey = $this->loadAs(self::$settingsUserId);

            $this->assertNotSame('inherit', $survey['templateInherited']);
            $this->assertContains(
                $survey['templateInherited'],
                array_column($survey['availableThemes'], 'value')
            );
        } finally {
            \Survey::model()->updateByPk(self::$surveyId, ['template' => 'fruity_twentythree']);
        }
    }

    /**
     * The users' own details keep their language and preferences: Only the
     * survey's owner is reduced to who they are.
     *
     * @return void
     */
    public function testTheUserDetailsKeepTheUsersOwnFields(): void
    {
        \Yii::app()->session['loginID'] = 1;
        $response = DI::getContainer()->get(UserDetail::class)
            ->run(new Request(['_id' => 1]));

        $user = $response->getData();
        $this->assertArrayHasKey('lang', $user);
        $this->assertArrayHasKey('email', $user);
    }

    /**
     * The survey list holds no settings the user may not see either.
     *
     * @return void
     */
    public function testTheSurveyListHoldsNoSettingsOfAReadOnlyUser(): void
    {
        \Yii::app()->session['loginID'] = self::$readUserId;
        $response = DI::getContainer()->get(SurveyList::class)
            ->run(new Request(['pageSize' => 100, 'page' => 1]));

        $surveys = array_values(array_filter(
            $response->getData()['surveys'],
            fn($survey) => (int) $survey['sid'] === (int) self::$surveyId
        ));
        $this->assertCount(1, $surveys);
        $this->assertArrayNotHasKey('bounceEmail', $surveys[0]);
        $this->assertArrayNotHasKey('emailNotificationTo', $surveys[0]);
    }
}
