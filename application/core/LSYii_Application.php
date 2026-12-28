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
*/

/**
 * Load the globals helper as early as possible. Only earlier solution is to use
 * index.php
 */

require_once(dirname(dirname(__FILE__)) . '/helpers/globals.php');
require_once __DIR__ . '/Traits/LSApplicationTrait.php';

use LimeSurvey\Yii\Application\AppErrorHandler;

/**
* Implements global config
* @property CLogRouter $log Log router component.
* @property string $language Returns the language that the user is using and the application should be targeted to.
* @property CClientScript $clientScript CClientScript manages JavaScript and CSS stylesheets for views.
* @property CHttpRequest $request The request component.
* @property CDbConnection $db The database connection.
* @property string $baseUrl The relative URL for the application.
* @property CWebUser $user The user session information.
* @property LSETwigViewRenderer $twigRenderer Twig rendering plugin
* @property PluginManager $pluginManager The LimeSurvey Plugin manager
* @property CHttpSession $session The HTTP session
*
*/
class LSYii_Application extends CWebApplication
{
    use LSApplicationTrait;

    /**
     * @var string[] The controllers with pages for participants in lower case, empty for the list of surveys. Surveys
     * can also use plugins. Admin pages that do so record their use by themselves, see recordUse.js.
     */
    private const PARTICIPANT_CONTROLLERS = [
        '',
        'optin',
        'optout',
        'plugins',
        'printanswers',
        'register',
        'statisticsuser',
        'survey',
        'surveys',
        'uploader',
        'verification',
    ];

    protected $config = array();

    /**
     * @var \LimeSurvey\PluginManager\LimesurveyApi
     */
    protected $api;

    /**
     * If a plugin action is accessed through the PluginHelper,
     * store it here.
     * @var \LimeSurvey\PluginManager\iPlugin
     */
    protected $plugin;

    /**
     * The DB version, used to check if setup is all OK
     * @var integer|null
     */
    protected $dbVersion;

    /* @var integer| null the current userId for all action */
    private $currentUserId;

    /* @var integer|false the current survey ID */
    private static $surveyId = false;
    /* @var integer|false the current survey ID */
    private static $questionId = false;
    /* @var integer|false the current group ID */
    private static $groupId = false;

    /**
     *
     * Initiates the application
     *
     * @access public
     * @param array $aApplicationConfig
     */
    public function __construct($aApplicationConfig = null)
    {
        /* Using some config part for app config, then load it before*/
        $baseConfig = require(__DIR__ . '/../config/config-defaults.php');
        $configdir = $baseConfig['configdir'];

        if (file_exists($configdir .  '/config.php')) {
            $userConfigs = require($configdir . '/config.php');
            if (is_array($userConfigs['config'])) {
                $baseConfig = array_merge($baseConfig, $userConfigs['config']);
            }
        }

        /* Set the runtime path according to tempdir if needed */
        if (!isset($aApplicationConfig['runtimePath'])) {
            $aApplicationConfig['runtimePath'] = $baseConfig['tempdir'] . DIRECTORY_SEPARATOR . 'runtime';
        } /* No need to test runtimePath validity : Yii return an exception without issue */

        /* Make sure the runtime path exists, e.g. after the tempdir content was cleared */
        if (!is_dir($aApplicationConfig['runtimePath'])) {
            @mkdir($aApplicationConfig['runtimePath'], 0775, true);
        }

        /* If LimeSurvey is configured to load custom Twig exstensions, add them to Twig Component */
        if (array_key_exists('use_custom_twig_extensions', $baseConfig) && $baseConfig ['use_custom_twig_extensions']) {
            $aApplicationConfig = $this->getTwigCustomExtensionsConfig($baseConfig['usertwigextensionrootdir'], $aApplicationConfig);
        }

        /* Construct CWebApplication */
        parent::__construct($aApplicationConfig);

        /* Because we have app now : we have to call again the config (usage of Yii::app() for publicurl) */
        $this->setConfigs();
        /* Since session can be set by DB : need to be set again … */
        $this->setSessionByDB($aApplicationConfig);

        /* Update asset manager path and url only if not directly set in aApplicationConfig (from config.php),
         *  must do after reloading to have valid publicurl (the tempurl) */
        if (!isset($aApplicationConfig['components']['assetManager']['baseUrl'])) {
            App()->getAssetManager()->setBaseUrl($this->config['tempurl'] . '/assets');
        }
        if (!isset($aApplicationConfig['components']['assetManager']['basePath'])) {
            $assetPath = $this->config['tempdir'] . '/assets';
            /* Make sure the assets path exists, e.g. after the tempdir content was cleared */
            if (!is_dir($assetPath)) {
                @mkdir($assetPath, 0775, true);
            }
            App()->getAssetManager()->setBasePath($assetPath);
        }

        // Load common helper
        $this->loadHelper("common");
    }

    /* @inheritdoc */
    public function init()
    {
        parent::init();
        $this->initLanguage();
        // These take care of dynamically creating a class for each token / response table.
        Yii::import('application.helpers.ClassFactory');
        ClassFactory::registerClass('Token_', 'Token');
        ClassFactory::registerClass('Response_', 'Response');
    }

    /* @inheritdoc */
    public function initLanguage()
    {
        // Set language to use.
        if ($this->request->getParam('lang') !== null) {
            $this->setLanguage($this->request->getParam('lang'));
        } elseif (isset(App()->session['_lang'])) {
            // See: http://www.yiiframework.com/wiki/26/setting-and-maintaining-the-language-in-application-i18n/
            $this->setLanguage(App()->session['_lang']);
        }
    }

    /**
     * Set the LimeSUrvey config array according to files and DB
     * @return void
     */
    public function setConfigs()
    {

        // TODO: check the whole configuration process. It must be easier and clearer. Too many repetitions

        /* Default config */
        $coreConfig = require(__DIR__ . '/../config/config-defaults.php');
        $emailConfig = require(__DIR__ . '/../config/email.php');
        $versionConfig = require(__DIR__ . '/../config/version.php');
        $updaterVersionConfig = require(__DIR__ . '/../config/updater_version.php');
        $this->config = array_merge($this->config, $coreConfig, $emailConfig, $versionConfig, $updaterVersionConfig);

        /* Custom config file */
        $configdir = $coreConfig['configdir'];
        if (file_exists($configdir .  '/security.php')) {
            $securityConfig = require($configdir . '/security.php');
            if (is_array($securityConfig)) {
                $this->config = array_merge($this->config, $securityConfig);
            }
        }
        if (file_exists($configdir . '/allowed_hosts.php')) {
            $allowedHostsConfig = require($configdir . '/allowed_hosts.php');
            if (is_array($allowedHostsConfig)) {
                $this->config = array_merge($this->config, $allowedHostsConfig);
            }
        }
        if (file_exists($configdir .  '/config.php')) {
            $userConfigs = require($configdir . '/config.php');
            if (is_array($userConfigs['config'])) {
                $this->config = array_merge($this->config, $userConfigs['config']);
            }
        }

        if (!file_exists(__DIR__ . '/../config/config.php')) {
            /* Set up not done : then no other part to update */
            return;
        }
        /* User file config */
        $userConfigs = require(__DIR__ . '/../config/config.php');
        if (is_array($userConfigs['config'])) {
            $this->config = array_merge($this->config, $userConfigs['config']);
        }

        /* encrypt emailsmtppassword value, because emailsmtppassword in database is also encrypted
           it would be decrypted in LimeMailer when needed */
        $this->config['emailsmtppassword'] = LSActiveRecord::encryptSingle($this->config['emailsmtppassword']);

        /* Check DB : let throw error if DB is broken issue #14875 */
        $settingsTableExist = Yii::app()->db->schema->getTable('{{settings_global}}');
        /* No table settings_global : not installable or updatable */
        if (empty($settingsTableExist)) {
            /* settings_global was created before 1.80 : not updatable version or not installed (but table exist) */
            Yii::log("LimeSurvey table settings_global not found in database", 'error');
            throw new CDbException("LimeSurvey table settings_global not found in database");
        }
        $dbConfig = CHtml::listData(SettingGlobal::model()->findAll(), 'stg_name', 'stg_value');
        $this->config = array_merge($this->config, $dbConfig);
        /* According to updatedb_helper : no update can be done before settings_global->DBVersion > 183, then set it only if upper to 183 */
        if (!empty($dbConfig['DBVersion']) && $dbConfig['DBVersion'] > 183) {
            $this->dbVersion = $dbConfig['DBVersion'];
        }
        /* Add some specific config using exiting other configs */
        $this->setConfig(
            'globalAssetsVersion', /* Or create a new var ? */
            Yii::getVersion() .
            $this->getConfig('assetsversionnumber', 0) .
            $this->getConfig('versionnumber', 0) .
            $this->getConfig('dbversionnumber', 0) .
            $this->getConfig('customassetversionnumber', 1)
        );
    }
    /**
     * Loads a helper
     *
     * @access public
     * @param string $helper
     * @return void
     */
    public function loadHelper($helper)
    {
        Yii::import('application.helpers.' . $helper . '_helper', true);
    }

    /**
     * Loads a library
     *
     * @access public
     * @param string $library Library name
     * @return void
     */
    public function loadLibrary($library)
    {
        Yii::import('application.libraries.' . $library, true);
    }

    /**
     * Sets a configuration variable into the config
     *
     * @access public
     * @param string $name
     * @param mixed $value
     * @return void
     */
    public function setConfig($name, $value)
    {
        $this->config[$name] = $value;
    }

    /**
     * Set a 'flash message'.
     *
     * A flash message will be shown on the next request and can contain a message
     * to tell that the action was successful or not. The message is displayed and
     * cleared when it is shown in the view using the widget:
     * <code>
     * $this->widget('application.extensions.FlashMessage.FlashMessage');
     * </code>
     *
     * @param string $message The message you want to show on next page load
     * @param string $type Type can be 'success','info','warning','danger','error' which relate to the particular bootstrap alert classes - see http://getbootstrap.com/components/#alerts . Note: Option 'error' is synonymous to 'danger'
     * @return LSYii_Application Provides a fluent interface
     */
    public function setFlashMessage($message, $type = 'success')
    {
        $aFlashMessage = $this->session['aFlashMessage'];
        $aFlashMessage[] = array('message' => $message, 'type' => $type);
        $this->session['aFlashMessage'] = $aFlashMessage;
        return $this;
    }

    /**
     * Loads a config from a file
     *
     * @access public
     * @param string $file
     * @return void
     */
    public function loadConfig($file)
    {
        $config = require_once(APPPATH . '/config/' . $file . '.php');
        if (is_array($config)) {
            foreach ($config as $k => $v) {
                            $this->setConfig($k, $v);
            }
        }
    }

    /**
     * Returns a config variable from the config
     *
     * @access public
     * @param string $name
     * @param boolean|mixed $default Value to return when not found, default is false
     * @return string
     */
    public function getConfig($name, $default = false)
    {
        return $this->config[$name] ?? $default;
    }

    /**
     * Returns the array of available configurations
     *
     * @access public
     * @return array
     */
    public function getAvailableConfigs()
    {
        return $this->config;
    }

    /**
     * For future use, cache the language app wise as well.
     *
     * @access public
     * @param string $sLanguage
     * @param bool $persistInSession Whether to store the language in session['_lang']
     * @return void
     */
    public function setLanguage($sLanguage, $persistInSession = true)
    {
        // This method is also called from AdminController and LSUser
        // But if a param is defined, it should always have the priority
        // eg: index.php/admin/authentication/sa/login/&lang=de
        if ($this->request->getParam('lang') !== null && in_array('authentication', explode('/', (string) Yii::app()->request->url))) {
            $sLanguage = $this->request->getParam('lang');
        }

        $sLanguage = \LSYii_Validators::languageCodeFilter($sLanguage);
        if ($persistInSession) {
            App()->session['_lang'] = $sLanguage; // See: http://www.yiiframework.com/wiki/26/setting-and-maintaining-the-language-in-application-i18n/
        }
        parent::setLanguage($sLanguage);
    }

    /**
     * Get the Api object.
     */
    public function getApi()
    {
        if (!isset($this->api)) {
            $this->api = new \LimeSurvey\PluginManager\LimesurveyApi();
        }
        return $this->api;
    }
    /**
     * Get the pluginManager
     *
     * @return \LimeSurvey\PluginManager\PluginManager
     */
    public function getPluginManager(): \LimeSurvey\PluginManager\PluginManager
    {
        /** @var \LimeSurvey\PluginManager\PluginManager $pluginManager */
        $pluginManager = $this->getComponent('pluginManager');
        return $pluginManager;
    }

    /**
     * The pre-filter for controller actions.
     * This method is invoked before the currently requested controller action and all its filters
     * are executed. You may override this method with logic that needs to be done
     * before all controller actions.
     * @param CController $controller the controller
     * @param CAction $action the action
     * @return boolean whether the action should be executed.
     */
    public function beforeControllerAction($controller, $action)
    {
        /**
         * Plugin event done before all web controller action
         * Can set run to false to deactivate action
         */
        $event = new PluginEvent('beforeControllerAction');
        $event->set('controller', $controller->getId());
        $event->set('action', $action->getId());
        $event->set('subaction', Yii::app()->request->getParam('sa'));
        App()->getPluginManager()->dispatchEvent($event);
        return $event->get("run", parent::beforeControllerAction($controller, $action));
    }

    /**
     * Used by PluginHelper to make the controlling plugin
     * available from everywhere, e.g. from the plugin's models.
     * Corresponds to Yii::app()->getController()
     *
     * @param $plugin
     * @return void
     */
    public function setPlugin($plugin)
    {
        $this->plugin = $plugin;
    }

    /**
     * Return plugin, if any
     * @return object
     */
    public function getPlugin()
    {
        return $this->plugin;
    }

    /**
     * @see http://www.yiiframework.com/doc/api/1.1/CApplication#onException-detail
     * Set surveys/error for 404 error
     * @param CExceptionEvent $event
     * @return void
     */
    public function onException($event)
    {
        (new AppErrorHandler())->onException($this->dbVersion, $event);
    }

    /**
     * @see http://www.yiiframework.com/doc/api/1.1/CApplication#onError-detail

     * @param CErrorEvent $event
     * @return void
     */
    public function onError($event)
    {
        (new AppErrorHandler())->onError($this->dbVersion, $event);
    }

    /**
     * Check if a file (with a full path) is inside a specific directory
     * @var string $filePath complete file path
     * @var string $baseDir the directory where it must be, default to upload dir
     * @var boolean|null $throwException if security issue
     * Throw Exception
     * @return boolean
     */
    public function is_file($filePath, $baseDir = null, $throwException = null)
    {
        if (is_null($baseDir)) {
            $baseDir = $this->getConfig('uploaddir');
        }
        if (is_null($throwException)) {
            $throwException = boolval($this->getConfig('debug'));
        }
        $realFilePath = realpath($filePath);
        $baseDir = realpath($baseDir);
        if (!is_file($realFilePath)) {
            /* Not existing file */
            Yii::log("Try to read invalid file " . $filePath, 'warning', 'application.security.files.is_file');
            return false;
        }
        if (substr($realFilePath, 0, strlen($baseDir)) !== $baseDir) {
            /* Security issue */
            Yii::log("Disable access to " . $realFilePath . " directory", 'error', 'application.security.files.is_file');
            if ($throwException) {
                throw new CHttpException(403, "Disable for security reasons.", 'unescaped');
            }
            return false;
        }
        return $filePath;
    }

    /**
     * Look for user custom twig extension in upload directory, and add load their manifest in Twig Application and its sandbox
     * TODO: database uploader + admin interface grid view instead of XML parsing.
     *
     * @var string $sUsertwigextensionrootdir $baseConfig['usertwigextensionrootdir']
     * @var array $aApplicationConfig the application configuration
     */
    public function getTwigCustomExtensionsConfig($sUsertwigextensionrootdir, $aApplicationConfig)
    {

        // First we look for each custom extension manifest.
        $directory = new \RecursiveDirectoryIterator($sUsertwigextensionrootdir);
        $iterator = new \RecursiveIteratorIterator($directory);
        $files = array();

        foreach ($iterator as $info) {
            $ext = pathinfo((string) $info->getPathname(), PATHINFO_EXTENSION);
            if ($ext == 'xml') {
                $CustomTwigExtensionsManifestFiles[] = $info->getPathname();
            }
        }

        foreach ($CustomTwigExtensionsManifestFiles as $ctemFile) {
            $sXMLConfigFile = file_get_contents(realpath($ctemFile));  // @see: Now that entity loader is disabled, we can't use simplexml_load_file; so we must read the file with file_get_contents and convert it as a string
            $oXMLConfig = simplexml_load_string($sXMLConfigFile);

            // Get the functions.
            // TODO: get the tags, filters, etc
            $aFunctions = (array)$oXMLConfig->xpath("//function");
            $extensionClass = (string)$oXMLConfig->metadata->name;

            if (!empty($aFunctions) && !empty($extensionClass)) {
                // We add the extension to twig user extensions to load
                // See: https://github.com/LimeSurvey/LimeSurvey/blob/cec66adb1a74a518525e6a4fc4fe208c50595067/third_party/Twig/ETwigViewRenderer.php#L125-L133
                $aApplicationConfig['components']['twigRenderer']['user_extensions'][] = $extensionClass;

                // Then we add the functions to the Twig Component and its sandbox
                // See:  https://github.com/LimeSurvey/LimeSurvey/blob/cec66adb1a74a518525e6a4fc4fe208c50595067/application/config/internal.php#L233-#L398
                foreach ($aFunctions as $function) {
                    $functionNameInTwig = (string)$function['twig-name'];
                    $functionNameInExt = (string)$function['extension-name'];
                    $aApplicationConfig['components']['twigRenderer']['functions'][$functionNameInTwig] = $functionNameInExt;
                    $aApplicationConfig['components']['twigRenderer']['sandboxConfig']['functions'][] = $functionNameInTwig;
                }
            }
        }

        return $aApplicationConfig;
    }

    /**
     * @inheritdoc
     * Ends a login nobody used before the controller reads the user
     *
     * @param string $route The route of the request
     * @return void
     */
    public function runController($route)
    {
        $this->checkEditorUse($route);
        parent::runController($route);
    }

    /**
     * Count the request as use of the login, see AuthenticationTokenSimple::recordPageUse(). Not the requests to the
     * REST API: An open editor also sends them while nobody uses it. Not the pages for participants either: Others may
     * take surveys in the browser after the user left.
     * The logout ends the login by itself, and tells plugins the user. So the request a page sends in the background,
     * e.g. at the click on that link, must not end the login before.
     *
     * @param string $route The route of the request
     * @return void
     */
    private function checkEditorUse($route)
    {
        if (preg_match('#^/?rest(/|$)#', $route) || empty($this->session['loginID'])) {
            return;
        }
        $isLoginKept = preg_match('#^/?admin/authentication(/|$)#', $route)
            && in_array($this->getRouteParam($route, 'sa'), ['logout', 'recordUse'], true);
        \LimeSurvey\DI::getContainer()
            ->get(\LimeSurvey\Api\Authentication\AuthenticationTokenSimple::class)
            ->recordPageUse(!$this->isParticipantPage($route) || $this->isSurveyPreview($route), !$isLoginKept);
    }

    /**
     * Get a parameter of a request before the controller reads the route
     *
     * @param string $route The route of the request, which can contain parameters
     * @param string $name The name of the parameter
     * @return string|null The value, null if there is no such parameter
     */
    private function getRouteParam($route, $name)
    {
        return preg_match('#/' . $name . '/([^/]+)#', $route, $matches)
            ? $matches[1]
            : $this->request->getParam($name);
    }

    /**
     * Whether a page is meant for participants: they need no login to open it
     *
     * @param string $route The route of the page
     * @return bool True also for a survey address with a name instead of the ID
     */
    private function isParticipantPage($route)
    {
        $controllerId = explode('/', ltrim($route, '/'))[0];
        return in_array(strtolower($controllerId), self::PARTICIPANT_CONTROLLERS, true)
            || !is_file($this->getControllerPath() . DIRECTORY_SEPARATOR . ucfirst($controllerId) . 'Controller.php');
    }

    /**
     * Whether a page is the preview of a survey, group or question
     *
     * @param string $route The route of the page, which can contain parameters
     * @return bool False for a survey that participants take
     */
    private function isSurveyPreview($route)
    {
        if (!preg_match('#^/?survey/index(/|$)#', $route)) {
            return false;
        }
        if (
            $this->getRouteParam($route, 'popuppreview')
            || in_array($this->getRouteParam($route, 'action'), ['previewgroup', 'previewquestion'], true)
        ) {
            return true;
        }
        $survey = Survey::model()->findByPk((int) $this->getRouteParam($route, 'sid'));
        return $survey !== null && !$survey->isActive;
    }

    /**
     * @inheritdoc
     * Special handling for SEO friendly URLs
     */
    public function createController($route, $owner = null)
    {
        $controller = parent::createController($route, $owner);

        // If no controller is found by standard ways, check if the route matches
        // an existing survey's alias.
        if (is_null($controller)) {
            $controller = $this->createControllerFromShortUrl($route);
        }

        return $controller;
    }

    /**
     * Create controller from short url if the route matches a survey alias.
     * @param string $route the route of the request.
     * @return array<mixed>|null
     */
    private function createControllerFromShortUrl($route)
    {
        $route = ltrim($route, "/");
        $alias = explode("/", $route)[0];
        /* Remove all non printable see mantis #20090 */
        /* @see https://stackoverflow.com/a/66587087 for regexp source */
        $alias = preg_replace('/[^\PCc^\PCn^\PCs]/u', '', $alias);
        if (empty($alias)) {
            return null;
        }

        // When updating from versions that didn't support short urls, this code runs before the update process,
        // so we cannot assume the field exists. We try to retrieve the Survey Language Settings and, if it fails,
        // just don't do anything.
        try {
            $criteria = new CDbCriteria();
            $criteria->addCondition('surveyls_alias = :alias');
            $criteria->params[':alias'] = $alias;
            $criteria->index = 'surveyls_language';

            $languageSettings = SurveyLanguageSetting::model()->find($criteria);
        } catch (CDbException $ex) {
            // It's probably just because the field doesn't exist, so don't do anything.
        }

        if (empty($languageSettings)) {
            return null;
        }

        // If no language is specified in the request, add a GET param based on the survey's language for this alias
        $language = $this->request->getParam('lang');
        if (empty($language)) {
            $_GET['lang'] = $languageSettings->surveyls_language;
        }
        return parent::createController("survey/index/sid/" . $languageSettings->surveyls_survey_id);
    }

    /**
     * Set the session after start,
     * Limited to DbHttpSession
     * @param array Application config
     * @return void
     */
    private function setSessionByDB($aApplicationConfig)
    {
        if (empty($aApplicationConfig['components']['session']['class'])) {
            /* No specific session */
            return;
        }
        if ($aApplicationConfig['components']['session']['class'] != "application.core.web.DbHttpSession") {
            /* Not included DbHttpSession */
            return;
        }
        if (!empty($aApplicationConfig['components']['session']['cookieParams']['lifetime'])) {
            /* lifetime already updated */
            return;
        }
        $lifetime = intval(App()->getConfig('iSessionExpirationTime', ini_get('session.cookie_lifetime')));
        App()->getSession()->setCookieParams([
            'lifetime' => $lifetime
        ]);
    }

    /**
     * Get survey survey id by param
     * @param boolean $throwError Whether to throw an error
     * @return false|integer
     */
    public static function getSurveyId($throwError = true)
    {
        if (is_int(self::$surveyId)) {
            /* Survey is set and is valid */
            return self::$surveyId;
        }
        $surveyId = Yii::app()->request->getParam(
            'sid',
            Yii::app()->request->getParam(
                'surveyid',
                Yii::app()->request->getParam('surveyId')
            )
        );
        if (!$surveyId || !self::checkInteger($surveyId, $throwError)) {
            return false;
        }
        /* surveyId is set and is an integer */
        $survey = Survey::model()->findByPk($surveyId);
        if (!$survey) {
            if ($throwError) {
                throw new CHttpException(404, gT('Survey not found.', 'unescaped'));
            }
            return false;
        }
        self::$surveyId = $surveyId;
        return self::$surveyId;
    }

    /**
     * Get survey survey id by param
     * @param boolean $throwError Whether to throw an error
     * @return false|integer
     */
    public static function getGroupId($throwError = true)
    {
        if (is_int(self::$groupId)) {
            /* groupId is set and is valid */
            return self::$groupId;
        }
        $groupId = Yii::app()->request->getParam('gid');
        if (!$groupId || !self::checkInteger($groupId, $throwError)) {
            return false;
        }
        /* groupId is set and is an integer */
        $group = QuestionGroup::model()->findByPk($groupId);
        if (!$group) {
            if ($throwError) {
                throw new CHttpException(404, gT('Group not found.', 'unescaped'));
            }
            return false;
        }
        $surveyId = self::getSurveyId($throwError);
        if ($surveyId && $surveyId != $group->sid) {
            if ($throwError) {
                throw new CHttpException(400, gT('Your request is invalid.', 'unescaped'));
            }
            return false;
        }
        /* We can set self::$surveyId according to question */
        self::$surveyId = $group->sid;
        self::$groupId = $groupId;
        return self::$groupId;
    }

    /**
     * Get question id by param (sid)
     * @param boolean $throwError Whether to throw an error
     * @return false|integer
     */
    public static function getQuestionId($throwError = true)
    {
        if (is_int(self::$questionId)) {
            /* questionId is set and is valid */
            return self::$questionId;
        }
        $questionId = Yii::app()->request->getParam('qid');
        if (!$questionId || !self::checkInteger($questionId, $throwError)) {
            return false;
        }
        /* questionId is set and is an integer */
        $question = Question::model()->findByPk($questionId);
        if (!$question) {
            if ($throwError) {
                throw new CHttpException(404, gT('Question not found.', 'unescaped'));
            }
            return false;
        }
        $surveyId = self::getSurveyId($throwError);
        if ($surveyId && $surveyId != $question->sid) {
            if ($throwError) {
                throw new CHttpException(400, gT('Your request is invalid.', 'unescaped'));
            }
            return false;
        }
        /* We can set self::$surveyId according to question */
        self::$surveyId = $question->sid;
        self::$questionId = $questionId;
        return self::$questionId;
    }
    
    /**
     * Check validity of an integer
     * @param $id mixed
     * @param $throwError Whether to throw an error
     * @throws CHttpException
     * @return boolean
     */
    private static function checkInteger($id, $throwError = true)
    {
        $intId = intval($id);
        if (strval($intId) !== strval($id)) {
            if ($throwError) {
                throw new CHttpException(400, gT('Your request is invalid.', 'unescaped'));
            }
            return false;
        }
        return true;
    }
}
