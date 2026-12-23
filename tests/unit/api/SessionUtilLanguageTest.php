<?php

namespace ls\tests\unit\api;

use LimeSurvey\Api\Authentication\SessionUtil;
use ls\tests\TestBaseClass;

/**
 * A REST request with a token gets the language of the token's user, not the language of the browser: The REST
 * controller picks the language before the token is checked.
 */
class SessionUtilLanguageTest extends TestBaseClass
{
    /** @var string the language of the user before the test */
    private $originalUserLanguage;

    /** @var string the application language before the test */
    private $originalAppLanguage;

    /** @var array the PHP session before the test */
    private $originalSession;

    /** @var int|string|null the id of the logged-in user before the test */
    private $originalUserId;

    /**
     * Remember the language of the admin user and of the application, the session and the logged-in user.
     *
     * @return void
     */
    public function setUp(): void
    {
        parent::setUp();
        $this->originalUserLanguage = (string) \User::model()->findByPk(1)->lang;
        $this->originalAppLanguage = \Yii::app()->getLanguage();
        $this->originalSession = $_SESSION ?? [];
        $this->originalUserId = \Yii::app()->user->getId();
    }

    /**
     * Restore the language of the admin user and of the application, the session and the logged-in user, so that
     * the session started by jumpStartSession doesn't leak into later tests.
     *
     * @return void
     */
    public function tearDown(): void
    {
        \User::model()->updateByPk(1, ['lang' => $this->originalUserLanguage]);
        \Yii::app()->setLanguage($this->originalAppLanguage, false);
        \Yii::app()->user->setId($this->originalUserId);
        // Last: setId writes into the session, and the session data of other components is restored, too
        $_SESSION = $this->originalSession;
        parent::tearDown();
    }

    /**
     * A German user with an English browser gets German after the token login, for example in the question type
     * titles of the editor.
     *
     * @return void
     */
    public function testTokenLoginSwitchesToTheLanguageOfTheUser(): void
    {
        $user = \User::model()->findByPk(1);
        \User::model()->updateByPk(1, ['lang' => 'de']);
        // As the REST controller does for a request without session: The language of the browser
        \Yii::app()->setLanguage('en', false);

        $this->assertTrue((new SessionUtil())->jumpStartSession($user->users_name));

        $this->assertSame('de', \Yii::app()->getLanguage());
        $this->assertSame('de', \Yii::app()->session['adminlang']);
        $this->assertNotSame('Single choice', gT('Single choice', 'unescaped'), 'The texts are translated into German');
    }
}
