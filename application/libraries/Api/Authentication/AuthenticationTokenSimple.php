<?php

namespace LimeSurvey\Api\Authentication;

use LimeSurvey\Api\Authentication\AuthenticationInterface;
use LimeSurvey\Api\Command\V1\Exception\ExceptionInvalidUser;
use LimeSurvey\Api\Transformer\Formatter\FormatterDateTimeToJson;
use LSUserIdentity;
use PluginEvent;
use CDbCriteria;
use Session;
use Yii;

class AuthenticationTokenSimple implements AuthenticationInterface
{
    public const ERROR_INVALID_SESSION_KEY = 'INVALID_SESSION_KEY';

    /** @var string Start of the tokens of the new editor, followed by the user ID. Tokens of API clients don't have it */
    private const EDITOR_TOKEN_PREFIX = 'editor-';

    /** @var int Length of a token, limited by the id column of the sessions table */
    private const TOKEN_LENGTH = 32;

    /** @var int Lifetime of the tokens of API clients in seconds: 7 days */
    private const API_TOKEN_LIFETIME = 604800;

    /** @var int Lifetime of editor tokens in seconds if the configured one is not positive */
    private const DEFAULT_EDITOR_TOKEN_LIFETIME = 7200;

    /** @var int Longest lifetime of editor tokens in seconds: 1 year. The database stores the expiry time as 32 bits */
    private const MAX_EDITOR_TOKEN_LIFETIME = 31536000;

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
     * @param string $username
     * @param string $password
     * @return array<array-key, mixed>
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
            $session = $this->createSession($username);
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
     * An editor token is extended: other browser tabs use the same one. An API token is replaced by a new one.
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

        if (strpos($existingSession->id, self::EDITOR_TOKEN_PREFIX) === 0) {
            // Only updates the token: it stays deleted if the user logs out at the same time
            $existingSession->saveAttributes(['expire' => $this->getEditorTokenExpireTime()]);
            return $this->getTokenData($existingSession, $app->user->id);
        }

        $session = $this->createSession($existingSession->data);
        $result = $this->getTokenData(
            $session,
            $app->user->id
        );

        // Expire existing token
        $existingSession->expire = time() + 5;
        $existingSession->save();

        return $result;
    }

    /**
     * Create session key for an API client
     *
     * @param string $username The username
     * @return Session The sessions table row of the new key
     */
    public function createSession($username)
    {
        return $this->saveNewSession($username, '', time() + self::API_TOKEN_LIFETIME);
    }

    /**
     * Create session key for the new editor, valid as long as the configured session lifetime
     *
     * @param int|string $userId The ID of the user, which the key contains so that a logout finds it
     * @param string $username The username
     * @return Session The sessions table row of the new key
     */
    public function createEditorSession($userId, $username)
    {
        return $this->saveNewSession(
            $username,
            self::EDITOR_TOKEN_PREFIX . $userId . '-',
            $this->getEditorTokenExpireTime()
        );
    }

    /**
     * Delete all session keys of a user for the new editor, in all browsers
     *
     * @param int $userId The ID of the user
     * @return void
     */
    public function releaseEditorSessions($userId)
    {
        Session::model()->deleteAll('id LIKE :id', [':id' => self::EDITOR_TOKEN_PREFIX . (int) $userId . '-%']);
    }

    /**
     * Get the time at which an editor token created or refreshed now expires
     *
     * @return int Unix timestamp
     */
    private function getEditorTokenExpireTime()
    {
        $lifetime = (int) Yii::app()->getConfig('iSessionExpirationTime');
        return time() + ($lifetime > 0
            ? min($lifetime, self::MAX_EDITOR_TOKEN_LIFETIME)
            : self::DEFAULT_EDITOR_TOKEN_LIFETIME);
    }

    /**
     * Save a new session key
     *
     * @param string $username The username
     * @param string $prefix The start of the key, the rest is random
     * @param int $expire Unix timestamp at which the key expires
     * @return Session The sessions table row of the new key
     */
    private function saveNewSession($username, $prefix, $expire)
    {
        $this->sessionUtil->jumpStartSession($username);
        $session = new Session();
        $session->id = $prefix . Yii::app()->securityManager
            ->generateRandomString(self::TOKEN_LENGTH - strlen($prefix));
        $session->expire = $expire;
        $session->data = $username;
        $session->save();
        return $session;
    }

    /**
     * Check Key
     *
     * Check if the session key is valid. If yes returns true,
     * otherwise false and sends an error message with error code 1
     *
     * @param string $token
     * @return bool
     */
    public function isAuthenticated($token)
    {
        $criteria = new CDbCriteria();
        $criteria->condition = 'expire < ' . time();
        Session::model()->deleteAll($criteria);
        $oResult = Session::model()->findByPk($token);

        if (is_null($oResult)) {
            return false;
        } else {
            $this->sessionUtil->jumpStartSession($oResult->data);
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
