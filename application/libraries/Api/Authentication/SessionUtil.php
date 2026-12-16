<?php

namespace LimeSurvey\Api\Authentication;

use User;
use Yii;

class SessionUtil
{
    /**
     * Initializes Yii PHP Session data for a given username, and switches the application to the language of the
     * user: The REST controller picks the language before the token is checked, so a request with a token but
     * without the PHP session of the user would otherwise get the language of the browser.
     *
     * @param string $username The username
     * @return bool True if the user exists and the session is initialized, false otherwise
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
            // When using the REST API, data is transferred using the format
            // YYYY-MM-DD since the browser handles formatting for display.
            // This format is defined as '6' in
            // insurveytranslator_helper.php / getDateFormatData()
            'dateformat' => 6,
            'adminlang' => $userLang
        );
        foreach ($session as $k => $v) {
            $app->session[$k] = $v;
        }
        $app->user->setId($aUserData['uid']);
        // Not persisted: REST calls can share the PHP session of the administration
        $app->setLanguage($userLang, false);

        return true;
    }
}
