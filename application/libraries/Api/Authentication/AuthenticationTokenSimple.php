<?php

namespace LimeSurvey\Api\Authentication;

use LimeSurvey\Api\Authentication\AuthenticationInterface;
use LimeSurvey\Api\Command\V1\Exception\ExceptionInvalidUser;
use LimeSurvey\Api\Transformer\Formatter\FormatterDateTimeToJson;
use CHttpCookie;
use LSUserIdentity;
use PluginEvent;
use CDbCriteria;
use Session;
use User;
use Yii;

class AuthenticationTokenSimple implements AuthenticationInterface
{
    public const ERROR_INVALID_SESSION_KEY = 'INVALID_SESSION_KEY';

    /** @var string PHP session key of the editor tokens created or used in the PHP session */
    private const SESSION_TOKENS_KEY = 'apiAuthTokens';

    /** @var string Start of the editor tokens, which tells them from API tokens when they are refreshed */
    private const EDITOR_TOKEN_PREFIX = 'editor-';

    /** @var string Cookie with the ID of the browser, which its editor tokens contain after the prefix */
    private const BROWSER_COOKIE = 'LS_EDITOR_BROWSER';

    /** @var int Length of the ID of a browser */
    private const BROWSER_ID_LENGTH = 10;

    /** @var int Length of a token, limited by the id column of the sessions table */
    private const TOKEN_LENGTH = 32;

    /** @var int Lifetime of the tokens of API clients in seconds: 7 days */
    private const API_TOKEN_LIFETIME = 604800;

    /** @var int Lifetime of editor tokens in seconds if the configured one is not positive */
    private const DEFAULT_EDITOR_TOKEN_LIFETIME = 7200;

    /**
     * @var int Longest session lifetime in seconds: 1 year. The database stores the expiry time as a 32-bit integer,
     * which ends in 2038
     */
    public const MAX_SESSION_LIFETIME = 31536000;

    protected SessionUtil $sessionUtil;
    protected FormatterDateTimeToJson $formatterDateTimeToJson;

    /**
     * Constructor
     *
     * @param SessionUtil $sessionUtil
     */
    public function __construct(
        SessionUtil $sessionUtil,
        FormatterDateTimeToJson $formatterDateTimeToJson
    ) {
        $this->sessionUtil = $sessionUtil;
        $this->formatterDateTimeToJson = $formatterDateTimeToJson;
    }

    /**
     * Login with username and password
     *
     * @param string $username The username or email address
     * @param string $password The password
     * @return array<array-key, mixed> The data of the new token
     * @throws ExceptionInvalidUser When the login is refused
     */
    public function login($username, $password)
    {
        /* @var $identity LSUserIdentity */
        $plugin = 'Authdb';
        $identity = new LSUserIdentity($username, $password);
        $identity->setPlugin($plugin);
        $event = new PluginEvent('remoteControlLogin');
        $event->set('identity', $identity);
        $event->set('plugin', $plugin);
        $event->set('username', $username);
        $event->set('password', $password);
        App()->getPluginManager()->dispatchEvent($event, array($plugin));
        if (!$identity->authenticate()) {
            if ($identity->errorMessage) {
                // don't return an empty string
                throw new ExceptionInvalidUser($identity->errorMessage);
            }
            throw new ExceptionInvalidUser('Invalid user name or password');
        } else {
            // The user may have logged in with the email address: the identity has the real username
            $session = $this->createSession($identity->username);
            return $this->getTokenData(
                $session,
                $identity->getId()
            );
        }
    }
    /**
     * Get Token Data
     *
     * @param Session $session
     * @param string|int $userId
     * @return array<array-key, mixed>
     */
    public function getTokenData($session, $userId)
    {
        return [
            'token' => $session->id,
            'created' => $this->formatterDateTimeToJson->format('now'),
            'expires' => $this->formatterDateTimeToJson->format(
                '@' . $session->expire
            ),
            'userId' => (int) $userId,
        ];
    }

    /**
     * Refresh token
     *
     * An editor token is extended instead of replaced: other browser tabs use the same token, and
     * a logout has to find it (see releaseSessionTokens()). An API token is replaced by a new one.
     *
     * @param string $token The token to refresh
     * @return array<array-key, mixed> The data of the extended or new token
     * @throws ExceptionInvalidUser When the token does not exist
     */
    public function refresh($token)
    {
        $existingSession = Session::model()->findByPk($token);

        if (!$existingSession || empty($existingSession->data)) {
            throw new ExceptionInvalidUser('Invalid token');
        }

        /** @var \LSYii_Application */
        $app = Yii::app();

        if ($this->isEditorToken($existingSession->id)) {
            $this->sessionUtil->jumpStartSession($existingSession->data);
            $session = $existingSession;
            $session->saveAttributes(['expire' => $this->getExpireTime($session->id)]);
            $this->rememberBrowser($this->getBrowserId() ?? $this->getBrowserIdOfToken($session->id), $session->expire);
        } else {
            $session = $this->createSession($existingSession->data);
            // Requests that are already on their way can still use the old token
            $existingSession->saveAttributes(['expire' => time() + 5]);
        }

        return $this->getTokenData(
            $session,
            $app->user->id
        );
    }

    /**
     * Create session key for an API client
     *
     * @param string $username The username
     * @return Session The sessions table row of the new key
     */
    public function createSession($username)
    {
        return $this->createSessionWithPrefix($username, '');
    }

    /**
     * Create session key for the new editor, valid as long as the configured session lifetime
     *
     * @param string $username The username
     * @return Session The sessions table row of the new key
     */
    public function createEditorSession($username)
    {
        $browserId = $this->getBrowserId() ?? $this->generateBrowserId();
        $session = $this->createSessionWithPrefix($username, self::EDITOR_TOKEN_PREFIX . $browserId);
        $this->rememberBrowser($browserId, $session->expire);
        return $session;
    }

    /**
     * Generate the ID of a browser that has none yet
     *
     * @return string Lowercase letters and digits only, so it has no wildcards of an SQL LIKE condition
     */
    private function generateBrowserId()
    {
        $random = Yii::app()->securityManager->generateRandomString(self::BROWSER_ID_LENGTH);
        return strtolower(strtr($random, '_~', '01'));
    }

    /**
     * Get the ID of the browser an editor token was created for
     *
     * @param string $token The editor token
     * @return string The ID
     */
    private function getBrowserIdOfToken($token)
    {
        return substr($token, strlen(self::EDITOR_TOKEN_PREFIX), self::BROWSER_ID_LENGTH);
    }

    /**
     * Get the ID of the browser that sent the request
     *
     * @return string|null The ID, null if the browser has none yet
     */
    private function getBrowserId()
    {
        $cookie = Yii::app()->request->cookies[self::BROWSER_COOKIE];
        $browserId = $cookie->value ?? null;
        $pattern = '/^[a-z0-9]{' . self::BROWSER_ID_LENGTH . '}$/D';
        if (is_string($browserId) && preg_match($pattern, $browserId)) {
            return $browserId;
        }
        // The editor was opened twice at once: the second request had no cookie yet
        $tokens = Yii::app()->session[self::SESSION_TOKENS_KEY] ?? [];
        return empty($tokens) ? null : $this->getBrowserIdOfToken(end($tokens));
    }

    /**
     * Remember the ID of the browser in a cookie
     *
     * Unlike the PHP session, the cookie is kept when the browser is closed, so a later logout
     * finds the editor tokens of the browser. It lasts as long as the last of them: an older token
     * can be valid for longer than a new one if the session lifetime was shortened meanwhile.
     *
     * @param string $browserId The ID of the browser
     * @param int $expire Unix timestamp at which the created or refreshed token expires
     * @return void
     */
    private function rememberBrowser($browserId, $expire)
    {
        $lastExpire = Yii::app()->db->createCommand()
            ->select('MAX(expire)')
            ->from('{{sessions}}')
            ->where('id LIKE :id', [':id' => self::EDITOR_TOKEN_PREFIX . $browserId . '%'])
            ->queryScalar();
        $request = Yii::app()->request;
        // Other installations on the same host have their own cookie
        $path = rtrim($request->baseUrl, '/') . '/';
        // Setting a cookie first deletes the previous one, which has to happen for the same path
        $request->cookies->remove(self::BROWSER_COOKIE, ['path' => $path]);
        $request->cookies[self::BROWSER_COOKIE] = new CHttpCookie(self::BROWSER_COOKIE, $browserId, [
            'expire' => max((int) $expire, (int) $lastExpire),
            'path' => $path,
            'httpOnly' => true,
            'secure' => $request->isSecureConnection,
        ]);
    }

    /**
     * Create session key that starts with the given prefix
     *
     * @param string $username The username
     * @param string $prefix The start of the key
     * @return Session The sessions table row of the new key
     */
    private function createSessionWithPrefix($username, $prefix)
    {
        $this->sessionUtil->jumpStartSession($username);
        $sessionKey = $prefix . Yii::app()->securityManager
            ->generateRandomString(self::TOKEN_LENGTH - strlen($prefix));
        $session = new Session();
        $session->id = $sessionKey;
        $session->expire = $this->getExpireTime($sessionKey);
        $session->data = $username;
        $session->save();
        $this->rememberSessionToken($sessionKey);
        return $session;
    }

    /**
     * Remember an editor token in the PHP session, so a logout from the administration revokes it
     *
     * API tokens are independent of the browser session, also when a request sends both.
     *
     * @param string $token The token created or used in the PHP session
     * @return void
     */
    private function rememberSessionToken($token)
    {
        if (!$this->isEditorToken($token)) {
            return;
        }
        $phpSession = Yii::app()->session;
        $tokens = $phpSession[self::SESSION_TOKENS_KEY] ?? [];
        if (!in_array($token, $tokens, true)) {
            $tokens[] = $token;
            $phpSession[self::SESSION_TOKENS_KEY] = $tokens;
        }
    }

    /**
     * Whether a token was created for the new editor, not for an API client
     *
     * @param string $token The token
     * @return bool True for an editor token
     */
    private function isEditorToken($token)
    {
        return strpos($token, self::EDITOR_TOKEN_PREFIX) === 0;
    }

    /**
     * Get the time at which a token created or refreshed now expires
     *
     * @param string $token The token
     * @return int Unix timestamp, for editor tokens based on the configured session lifetime
     */
    private function getExpireTime($token)
    {
        if (!$this->isEditorToken($token)) {
            return time() + self::API_TOKEN_LIFETIME;
        }
        $lifetime = (int) Yii::app()->getConfig('iSessionExpirationTime');
        return time() + ($lifetime > 0
            ? min($lifetime, self::MAX_SESSION_LIFETIME)
            : self::DEFAULT_EDITOR_TOKEN_LIFETIME);
    }

    /**
     * Revoke all editor tokens of the browser, and those created or used in the PHP session
     *
     * Other tokens of the same user, e.g. RemoteControl session keys or the editor in another
     * browser, stay valid.
     *
     * @return void
     */
    public function releaseSessionTokens()
    {
        $browserId = $this->getBrowserId();
        if ($browserId !== null) {
            Session::model()->deleteAll('id LIKE :id', [':id' => self::EDITOR_TOKEN_PREFIX . $browserId . '%']);
        }
        $phpSession = Yii::app()->session;
        $tokens = $phpSession[self::SESSION_TOKENS_KEY] ?? [];
        if (empty($tokens)) {
            return;
        }
        Session::model()->deleteAllByAttributes(['id' => $tokens]);
        unset($phpSession[self::SESSION_TOKENS_KEY]);
    }

    /**
     * Clear the PHP session, but remember its editor tokens
     *
     * The tokens stay valid, so the next logout in this browser has to find them.
     *
     * @return void
     */
    public function clearSessionExceptTokens()
    {
        $phpSession = Yii::app()->session;
        $tokens = $phpSession[self::SESSION_TOKENS_KEY] ?? [];
        $phpSession->clear();
        if (!empty($tokens)) {
            $phpSession[self::SESSION_TOKENS_KEY] = $tokens;
        }
    }

    /**
     * Whether another user is logged in to the administration in the PHP session
     *
     * An editor left open by the previous user must not replace the login of the current one: the
     * mixed session would count as stale and log the current user out.
     *
     * @param string $username The user of the token
     * @return bool False also when nobody is logged in
     */
    private function isOtherUserLoggedIn($username)
    {
        // Only set by a login, not by a request with a token
        $loginHash = Yii::app()->session['session_hash'];
        if (empty($loginHash)) {
            return false;
        }
        $user = User::model()->findByAttributes(['users_name' => $username]);
        return !$user
            || $loginHash !== hash('sha256', Yii::app()->getConfig('SessionName') . $user->users_name . $user->uid);
    }

    /**
     * Check Key
     *
     * Check if the session key is valid. If yes returns true,
     * otherwise false and sends an error message with error code 1
     *
     * @param string $token The token to check
     * @return bool Whether the token is valid
     */
    public function isAuthenticated($token)
    {
        $criteria = new CDbCriteria();
        $criteria->condition = 'expire < ' . time();
        Session::model()->deleteAll($criteria);
        $oResult = Session::model()->findByPk($token);

        if (!is_null($oResult) && $this->isEditorToken($token) && $this->isOtherUserLoggedIn($oResult->data)) {
            return false;
        }

        // The user may have been deleted or renamed meanwhile
        if (is_null($oResult) || !$this->sessionUtil->jumpStartSession($oResult->data)) {
            return false;
        } else {
            // The token can outlive the PHP session it was created in
            $this->rememberSessionToken($oResult->id);
            return true;
        }
    }

    /**
     * Logout
     *
     * @param string $token
     * @return void
     */
    public function logout($token)
    {
        Session::model()
            ->deleteAllByAttributes(array(
                'id' => $token
            ));
        $criteria = new CDbCriteria();
        $criteria->condition = 'expire < ' . time();
        Session::model()
            ->deleteAll($criteria);
    }
}
