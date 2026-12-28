<?php

namespace LimeSurvey\Api\Authentication;

use User;
use Yii;

class SessionUtil
{
    /** @var string[] The session variables of the user, besides the login of Yii */
    private const USER_KEYS = [
        'loginID',
        'user',
        'full_name',
        'htmleditormode',
        'templateeditormode',
        'questionselectormode',
        'dateformat',
        'adminlang',
    ];

    /**
     * Initializes Yii PHP Session data for a given username.
     *
     * @param string $username The username
     * @return bool True when the user exists and the session was started
     */
    public function jumpStartSession($username)
    {
        $oUser = User::model()->findByAttributes(
            array('users_name' => $username)
        );

        if (!$oUser) {
            return false;
        }

        $aUserData = $oUser->attributes;

        /** @var \LSYii_Application */
        $app = Yii::app();

        $userLang = $aUserData['lang'];
        if ($userLang === 'auto' || $userLang === '' || $userLang === null) {
            $app->loadHelper('common');
            $userLang = getBrowserLanguage();
        }

        $session = array(
            'loginID' => intval($aUserData['uid']),
            'user' => $aUserData['users_name'],
            'full_name' => $aUserData['full_name'],
            'htmleditormode' => $aUserData['htmleditormode'],
            'templateeditormode' => $aUserData['templateeditormode'],
            'questionselectormode' => $aUserData['questionselectormode'],
            'dateformat' => $aUserData['dateformat'],
            'adminlang' => $userLang
        );
        foreach ($session as $k => $v) {
            $app->session[$k] = $v;
        }
        $app->user->setId($aUserData['uid']);

        return true;
    }

    /**
     * Remove the user that jumpStartSession() wrote into the session, and nothing else.
     *
     * @return void
     */
    public function removeUser()
    {
        $app = Yii::app();
        $app->user->setId(null);
        foreach (self::USER_KEYS as $key) {
            unset($app->session[$key]);
        }
    }
}
