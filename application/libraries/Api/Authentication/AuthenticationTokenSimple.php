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

    /**
     * @var string PHP session key, set when the editor is used in a login to the administration: The login then ends
     * when the last editor token of the browser expires
     */
    public const SESSION_EDITOR_LOGIN_KEY = 'editorLogin';

    /**
     * @var string[] Start of the PHP session keys with the answers, the state and the captcha codes of the surveys open
     * in the browser
     */
    private const SESSION_SURVEY_KEY_PREFIXES = ['responses_', 'LEM', \CCaptchaAction::SESSION_VAR_PREFIX];

    /** @var int Seconds after which another use extends the editor tokens again */
    private const USE_INTERVAL = 60;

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
     * a logout has to find it (see releaseSessionTokens()). The use of one tab also extends the
     * tokens of the others. An API token is replaced by a new one.
     *
     * @param string $token The token to refresh
     * @param bool $isBackground Whether an editor only checks its token while nobody uses it: it is not extended
     * @return array<array-key, mixed> The data of the extended or new token
     * @throws ExceptionInvalidUser When the token does not exist
     */
    public function refresh($token, $isBackground = false)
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
            $browserId = $this->getBrowserId() ?? $this->getBrowserIdOfToken($session->id);
            if (!$isBackground) {
                $session->saveAttributes(['expire' => $this->getExpireTime($session->id)]);
                $this->extendEditorTokens($browserId, $session->data);
            }
            $this->rememberBrowser($browserId, $session->expire);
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
        $path = $this->getCookiePath();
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
     * Get the path of the browser cookie: other installations on the same host have their own cookie
     *
     * Browsers compare it with the address they request, so the same characters are encoded. They don't encode a comma
     * or semicolon, which a cookie path can't contain: The cookie then belongs to the folder above.
     *
     * @return string The folder of the installation, with a slash at the end
     */
    private function getCookiePath()
    {
        $path = rtrim(Yii::app()->request->baseUrl, '/') . '/';
        $length = strcspn($path, ',;');
        if ($length < strlen($path)) {
            $path = substr($path, 0, strrpos(substr($path, 0, $length), '/') + 1);
        }
        return (string) preg_replace_callback('/[^\x21-\x7e]|["#<>?^`{}]|%(?![0-9a-f]{2})/i', function ($match) {
            return rawurlencode($match[0]);
        }, $path);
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
        // Only a login sets the hash, not a request with a token
        if (!empty($phpSession['session_hash'])) {
            $phpSession[self::SESSION_EDITOR_LOGIN_KEY] = true;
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
     * Get the editor tokens of a user in the browser, which have not expired yet
     *
     * @param string $browserId The ID of the browser
     * @param string $username The user of the tokens
     * @return Session[] The tokens
     */
    private function getEditorTokens($browserId, $username)
    {
        // The user is compared here, as the databases store it as binary data. A browser only has a few tokens
        return array_filter(
            Session::model()->findAll('id LIKE :id AND expire >= :now', [
                ':id' => self::EDITOR_TOKEN_PREFIX . $browserId . '%',
                ':now' => time(),
            ]),
            function ($token) use ($username) {
                return $token->data === $username;
            }
        );
    }

    /**
     * Extend the editor tokens of a user in the browser, which have not expired yet
     *
     * @param string $browserId The ID of the browser
     * @param string $username The user of the tokens
     * @return void
     */
    private function extendEditorTokens($browserId, $username)
    {
        $tokens = $this->getEditorTokens($browserId, $username);
        if (!$tokens) {
            return;
        }
        $firstExpire = min(array_column($tokens, 'expire'));
        $expire = $this->getExpireTime(self::EDITOR_TOKEN_PREFIX);
        $interval = min(self::USE_INTERVAL, ($expire - time()) / 4);
        if ($firstExpire <= $expire - $interval || $firstExpire > $expire) {
            $criteria = new CDbCriteria();
            $criteria->addInCondition('id', array_column($tokens, 'id'));
            Session::model()->updateAll(['expire' => $expire], $criteria);
            $this->rememberBrowser($browserId, $expire);
        }
    }

    /**
     * Count a request to a page as use of the editor, or end the login if nobody used it for the session lifetime
     *
     * The background requests of an open editor keep the PHP session alive, and sessions stored in files may never
     * expire. Without this, the administration would stay logged in and open the editor again. A session without a login
     * that has the user of an open editor ends with the editor too, but not one that API clients use.
     *
     * @param bool $isUse Whether the page counts as use, false for a page that participants open
     * @param bool $isLoginEnded Whether the request ends a login that nobody used, otherwise the next one does
     * @return void
     */
    public function recordPageUse($isUse = true, $isLoginEnded = true)
    {
        $phpSession = Yii::app()->session;
        $editorKey = empty($phpSession['session_hash']) ? self::SESSION_TOKENS_KEY : self::SESSION_EDITOR_LOGIN_KEY;
        if (empty($phpSession['loginID']) || empty($phpSession[$editorKey])) {
            return;
        }
        $browserId = $this->getBrowserId();
        if ($browserId !== null && $this->getEditorTokens($browserId, $phpSession['user'])) {
            if ($isUse) {
                $this->extendEditorTokens($browserId, $phpSession['user']);
            }
        } elseif ($isLoginEnded) {
            // The page leads to the login page. Surveys need no login, so their answers are kept
            $surveyData = array_filter($phpSession->toArray(), function ($key) {
                foreach (self::SESSION_SURVEY_KEY_PREFIXES as $prefix) {
                    if (strpos((string) $key, $prefix) === 0) {
                        return true;
                    }
                }
                return false;
            }, ARRAY_FILTER_USE_KEY);
            Yii::app()->user->endInvalidSession();
            foreach ($surveyData as $key => $value) {
                $phpSession[$key] = $value;
            }
        }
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
     * @param string $token The token to delete
     * @return void
     */
    public function logout($token)
    {
        // The login to the administration no longer depends on the tokens
        unset(Yii::app()->session[self::SESSION_EDITOR_LOGIN_KEY]);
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
