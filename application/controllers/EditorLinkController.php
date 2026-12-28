<?php

/*
 * LimeSurvey
 * Copyright (C) 2007-2026 The LimeSurvey Project Team
 * All rights reserved.
 * License: GNU/GPL License v2 or later, see LICENSE.php
 * LimeSurvey is free software. This version may have been modified pursuant
 * to the GNU General Public License, and as distributed it includes or
 * is derivative of works licensed under the GNU General Public License or
 * other free or open source software licenses.
 * See COPYRIGHT.php for copyright notices and details.
 *
 */

use LimeSurvey\DI;
use LimeSurvey\Api\Authentication\AuthenticationTokenSimple;

class EditorLinkController extends LSYii_Controller
{
    public const REACT_APP_BASE_PATH = '/editor/#/';

    /**
     * Create react auth key cookie and redirect.
     *
     * Without a valid login to the administration, the user first has to log in: a token would give access again after
     * the login ended.
     *
     * @param string $action Not used, there is only one action
     * @return void
     */
    public function run($action)
    {
        // Reading the ID also ends the login of a disabled user, or from before a password change
        if (empty(App()->user->getId()) || !App()->user->hasLoginSession()) {
            App()->user->endInvalidSession();
            if (!App()->session->isStarted) {
                App()->session->open();
            }
            App()->user->setReturnUrl(App()->request->requestUri);
            $this->redirect(['/admin/authentication/sa/login']);
        }

        $this->setAuthenticationInitCookie();

        $editorUrl = rtrim(
            App()->request->baseUrl
            . static::REACT_APP_BASE_PATH,
            '/'
        );

        $editorRoute = App()->request->getQuery('route');
        $url = $editorUrl . '/' . $editorRoute;
        $this->redirect($url);
    }

    /**
     * Create and set react auth token to cookie.
     *
     * The cookie also carries the entry script name, see getScriptName(), the URL of the theme tokens
     * (the colours as CSS variables) of the user's admin theme and the appearance mode (light, dark or system),
     * so the editor uses the same colours.
     *
     * @return void
     */
    private function setAuthenticationInitCookie()
    {
        $diContainer = DI::getContainer();

        $cookieName = 'LS_AUTH_INIT';

        $authTokenSimple = $diContainer->get(
            AuthenticationTokenSimple::class
        );
        $session = $authTokenSimple->createEditorSession(
            App()->session['user']
        );

        /** @var \LSYii_Application */
        $app = \App();

        $cookieData = $authTokenSimple->getTokenData(
            $session,
            $app->user->getId()
        );
        $cookieData['scriptName'] = $this->getScriptName();
        $cookieData['adminThemeTokens'] = AdminTheme::getThemeTokensUrl();
        $cookieData['appearanceMode'] = AdminTheme::getUserThemeAppearanceMode();

        $cookieDataJson = json_encode($cookieData);

        $cookie = new CHttpCookie($cookieName, $cookieDataJson);
        $cookie->expire = time() + 10;

        App()->request->cookies[$cookieName] = $cookie;
    }

    /**
     * Returns the entry script name the editor has to put into its URLs.
     *
     * The editor is a static page, so it cannot know whether the URL manager
     * is configured to show the script name. Without the script name, the
     * URLs of the editor (REST API, links to the administration) only work
     * if the web server rewrites them to the entry script.
     *
     * @return string The script name (e.g. "index.php"), or an empty string if "showScriptName" is disabled
     */
    private function getScriptName()
    {
        if (!App()->getUrlManager()->showScriptName) {
            return '';
        }

        return basename(App()->request->getScriptUrl());
    }
}
