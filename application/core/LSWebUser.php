<?php

use LimeSurvey\Api\Authentication\AuthenticationTokenSimple;
use LimeSurvey\Api\Authentication\SessionUtil;
use LimeSurvey\DI;

/**
 * @inheritdoc
 */
class LSWebUser extends CWebUser
{
    protected $sessionVariable = 'LSWebUser';

    public function __construct()
    {
        Yii::import('application.helpers.Hash', true);
        $this->loginUrl = Yii::app()->createUrl('admin/authentication', array('sa' => 'login'));
    }

    /**
     * @inheritDoc
     * Replace auto getter to check if current user is valid or not
     */
    public function getId()
    {
        if (empty(parent::getId())) {
            return parent::getId();
        }
        $id = App()->getCurrentUserId();
        if ($id === 0) {
            /* User is still connected but invalid : logout */
            $this->logout();
        }
        return $id;
    }

    /**
     * @inheritDoc
     * Set id in session too
     */
    public function setId($id)
    {
        parent::setId($id);
        \Yii::app()->session['loginID'] = $id;
    }

    /**
     * @inheritDoc
     * Add the specific plugin event, revoke the editor tokens and regenerate CSRF
     *
     * @param bool $destroySession Whether to destroy the whole session instead of only the user's states
     * @return void
     */
    public function logout($destroySession = true)
    {
        /* Before the event: a plugin may end the request, e.g. to log out of a single sign-on service */
        $this->releaseEditorTokens();
        /* Adding beforeLogout event */
        $beforeLogout = new PluginEvent('beforeLogout');
        App()->getPluginManager()->dispatchEvent($beforeLogout);
        regenerateCSRFToken();
        parent::logout($destroySession);
        /* Adding afterLogout event */
        $event = new PluginEvent('afterLogout');
        App()->getPluginManager()->dispatchEvent($event);
    }

    /**
     * Revoke the tokens the new editor uses in this session
     *
     * They stay valid without the PHP session, so this is needed whenever the user logs out.
     *
     * @return void
     */
    public function releaseEditorTokens()
    {
        DI::getContainer()->get(AuthenticationTokenSimple::class)->releaseSessionTokens();
    }

    /**
     * Whether the session comes from a login to the administration
     *
     * The requests of an open editor also write their user into the session, but not the hash of a login.
     *
     * @return bool True for the session of a login
     */
    public function hasLoginSession()
    {
        $hash = hash('sha256', \Yii::app()->getConfig('SessionName') . $this->getName() . $this->getId());
        return \Yii::app()->session['session_hash'] === $hash;
    }

    /**
     * End a session that is no valid login to the administration, without ending the new editor
     *
     * Without a login, only the user is removed: a request of an open editor may have written it into the session at
     * any time, e.g. between the steps of a login or while the browser is used for a survey. After a login has ended,
     * everything is removed, also the page to open after the login: it is from before that login.
     * The PHP session stays open, so such a request cannot do it again before this one has ended.
     *
     * @return void
     */
    public function endInvalidSession()
    {
        $container = DI::getContainer();
        if (empty(\Yii::app()->session['session_hash'])) {
            $container->get(SessionUtil::class)->removeUser();
            return;
        }
        $container->get(AuthenticationTokenSimple::class)->clearSessionExceptTokens();
    }

    /**
     * Remember the requested page, to open it after the login
     *
     * Not a background request: its answer is usually no complete page. Not a submitted form either: its address may
     * only accept a form, and the content of the form is lost. The new editor adds "editorEnded" when it ends by
     * itself. The user did not ask for that page, so it does not replace one they opened in another tab.
     *
     * @return void
     */
    public function rememberRequestedPage()
    {
        $request = \Yii::app()->request;
        if ($request->isPostRequest || $request->isAjaxRequest || $request->getQuery('ajax')) {
            return;
        }
        if (!$request->getQuery('editorEnded') || !$this->hasState('__returnUrl')) {
            $this->setReturnUrl($request->requestUri);
        }
    }

    /**
     * @inheritdoc
     */
    public function checkAccess($operation, $params = array(), $allowCaching = true)
    {
        if ($operation == 'administrator') {
            return Permission::model()->hasGlobalPermission('superadmin', 'read');
        } else {
            return parent::checkAccess($operation, $params, $allowCaching);
        }
    }

    /**
     * @inheritdoc
     * replace by a fixed string
     */
    public function getStateKeyPrefix()
    {
        return $this->sessionVariable;
    }

    /**
     * @inheritdoc
     */
    public function setFlash($key, $value, $defaultValue = null)
    {
        $this->setState("flash.$key", $value, $defaultValue);
    }

    /**
     * @inheritdoc
     */
    public function hasFlash($key)
    {
        $this->hasState("flash.$key");
    }

    /**
     * Replace default system to return only one flash …
     */
    public function getFlashes($delete = true)
    {
        $result = $this->getState('flash', array());
        $this->removeState('flash');
        return $result;
    }

    /**
     * @inheritdoc
     * replace session variable
     */
    public function getState($key, $defaultValue = null)
    {
        if (!isset($_SESSION[$this->sessionVariable]) || !Hash::check($_SESSION[$this->sessionVariable], $key)) {
            return $defaultValue;
        } else {
            return Hash::get($_SESSION[$this->sessionVariable], $key);
        }
    }

    /**
     * Removes a state variable.
     * @param string $key
     */
    public function removeState($key)
    {
        $this->setState($key, null);
    }

    public function setState($key, $value, $defaultValue = null)
    {
        $current = $_SESSION[$this->sessionVariable] ?? array();
        if ($value === $defaultValue) {
            $_SESSION[$this->sessionVariable] = Hash::remove($current, $key);
        } else {
            $_SESSION[$this->sessionVariable] = Hash::insert($current, $key, $value);
        }
    }

    public function hasState($key)
    {
        return isset($_SESSION[$this->sessionVariable]) && Hash::check($_SESSION[$this->sessionVariable], $key);
    }

    /**
     * Test if a user is in a group
     * @param int $gid
     * @return boolean
     */
    public function isInUserGroup($gid)
    {
        $oUsergroup = UserGroup::model()->findByPk($gid);

        // The group doesn't exist anymore
        if (!is_object($oUsergroup)) {
            return false;
        }

        $users = $oUsergroup->users;
        $aUids = array();
        foreach ($users as $user) {
            $aUids[] = $user->uid;
        }

        if (in_array($this->id, $aUids)) {
            return true;
        } else {
            return false;
        }
    }

    /**
     * Check if user have xss allowed
     * @return boolean
     */
    public function isXssFiltered()
    {
        if (App()->getConfig('filterxsshtml_forcedall')) {
            if (App()->getConfig('filterxsshtml_allowforcedsuperadmin') && Permission::isForcedSuperAdmin($this->getId())) {
                return false;
            }
            return true;
        }
        if (App()->getConfig('DBVersion') < 172) {
            // Permission::model exist only after 172 DB version
            return App()->getConfig('filterxsshtml');
        }
        if (App()->getConfig('filterxsshtml')) {
            return !\Permission::model()->hasGlobalPermission('superadmin', 'read');
        }
        return false;
    }

    /**
     * Check if user is allowed to edit script
     * @return boolean
     */
    public function isScriptUpdateAllowed()
    {
        if (App()->getConfig('filterxsshtml_forcedall')) {
            switch (App()->getConfig('filterxsshtml_enablescript')) {
                case 'gui':
                    // Break and continue
                    break;
                case 'forcedsuperadmin':
                    return Permission::isForcedSuperAdmin($this->getId());
                case 'superadmin':
                    if (App()->getConfig('DBVersion') < 172) {
                        return Permission::isForcedSuperAdmin($this->getId());
                    }
                    return \Permission::model()->hasGlobalPermission('superadmin', 'read');
                default:
                    // No action : use admin GUI (can allow forcedsuperadmin)
            }
        }
        /* filterxsshtml_forcedall is set but still use GUI */
        if (!App()->getConfig('disablescriptwithxss')) {
            return true;
        }
        return !$this->isXssFiltered();
    }
}
