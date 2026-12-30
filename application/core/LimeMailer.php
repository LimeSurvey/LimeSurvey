<?php

use PHPMailer\PHPMailer\PHPMailer;

/**
 * A SubClass of phpMailer adapted for LimeSurvey
 */
class LimeMailer extends PHPMailer
{
    /**
     * Singleton
     * @var LimeMailer
     */
    private static $instance = null;

    /**
     * Reset part
     */
    /* No reset */
    public const ResetNone = 0;
    /* Basic reset */
    public const ResetBase = 1;
    /* Complete reset : all except survey part , remind : you always can get a new one */
    public const ResetComplete = 2;

    /**
     * Email methods
     */
    /* PHP mail() */
    public const MethodMail = 'mail';
    /* Sendmail */
    public const MethodSendmail = 'sendmail';
    /* Qmail */
    public const MethodQmail = 'qmail';
    /* SMTP */
    public const MethodSmtp = 'smtp';
    /* Plugin */
    public const MethodPlugin = 'plugin';

    /* @var null|integer $surveyId Current survey ID */
    public $surveyId;
    /* @var null|string $mailLanguage Current language for the mail (=language is used for language of mailer (error etc …) */
    public $mailLanguage;
    /* @var boolean $html Current email use html */
    public $html = true;

    /* @var null|\Token $oToken Current token object */
    public $oToken;

    /* @var string[] Array for barebone url and url */
    public $aUrlsPlaceholders = [];

    /* @var integer $index Index of current email related to batch sending - starts from 0*/
    public $index = 0;

    /*  @var string[] Array of replacements key was replaced by value */
    public $aReplacements = [];

    /**
     * @var string Current email type, used for updating email raw subject and body
     * for token (in survey) : invite, remind, confirm, register …
     * for survey (admin or not) : admin_notification, admin_responses, savesurveydetails, errorsavingresults
     * other : addadminuser, passwordreminderadminuser, mailsendusergroup …
     **/
    public $emailType = 'unknown';

    /**
     * Attachments by type : using different key for all this part …
     * @var string[]
     */
    private $_aAttachmentByType = array(
        'invite' => 'invitation',
        'remind' => 'reminder',
        'register' => 'registration',
        'confirm' => 'confirmation',
        'admin_notification' => 'admin_notification',
        'admin_responses' => 'admin_detailed_notification',
    );

    /**
     * @var boolean $replaceTokenAttributes replace token attributes (FIRSTNAME etc …) and replace to TOKEN:XXX by XXXX
     */
    public $replaceTokenAttributes = false;

    /**
     * @var array $aAttachments Current Attachments (as string or array)
     * @see parent::addAttachment
     **/
    public $aAttachments = array();

    /**
     * @var boolean $aAttachments Current Attachments (as string or array)
     **/
    private $_bAttachementTypeDone = false;

    /**
     * @var boolean $ignoremissingattachement allow to send if attachment have issue.
     **/
    public $ignoremissingattachement = false;

    /**
     * The Raw Subject of the message. before any Expression Replacements and other update
     * @var string $rawSubject $rawBody
     */
    public $rawSubject = '';

    /**
     * The Rw Body of the message, before any Expression Replacements and other update
     * @var string
     */
    public $rawBody = '';

    /**
     * @var string $BodySubjectCharset Charset of Body and Subject
     * @see parent @CharSet
     */
    public $BodySubjectCharset = 'utf-8';

    /**
     * @inheritdoc defaultto utf-8
     */
    public $CharSet = 'utf-8';

    /* @var string $eventName to send to events */
    private $eventName = 'beforeEmail';

    /* @var string $eventMessage optional event message to return (used in some event (beforeTokenRegister) */
    private $eventMessage = null;

    /* @var string[] $debug the debug lines one by one */
    public $debug = array();

    /**
     * @inheritdoc
     * Set default to idna (unsure is needed : need an idna email to check since seems PHPMailer do the job here ?)
     * @var string|callable
     */
    public static $validator = 'php-idna';

    /** @var string|null Transfer encoding of the last built message body, see createBody() */
    private $bodyEncoding;

    /**
     * @inheritdoc
     * Default exception to false (we use getError or getDebug)
     * WIP Set all needed fixed in params
     * @param bool|null $exceptions whether PHPMailer should throw exceptions instead of only setting the error
     */
    public function __construct($exceptions = false)
    {
        parent::__construct($exceptions);
        /* Global configuration for ALL email of this LimeSurvey instance */
        $emailmethod = Yii::app()->getConfig('emailmethod');
        $emailsmtphost = Yii::app()->getConfig("emailsmtphost");
        $emailsmtpuser = Yii::app()->getConfig("emailsmtpuser");
        $emailsmtpdebug = Yii::app()->getConfig("emailsmtpdebug");
        $emailsmtpssl = Yii::app()->getConfig("emailsmtpssl");
        $defaultlang = Yii::app()->getConfig("defaultlang");
        $emailcharset = Yii::app()->getConfig("emailcharset");

        /* Set language for errors */
        if (!self::setLanguage(Yii::app()->getConfig("defaultlang"), APPPATH . '/vendor/phpmailer/language/')) {
            self::setLanguage('en', APPPATH . '/vendor/phpmailer/language/');
        }
        /* Default language to current one */
        $this->mailLanguage = Yii::app()->getLanguage();

        if (Yii::app()->getConfig('demoMode')) {
            /* in demo mode no need to do something else */
            return;
        }

        $this->CharSet = Yii::app()->getConfig("emailcharset");

        /* Don't check tls by default : allow own sign certificate */
        $this->SMTPAutoTLS = false;

        /* Collect debug output (SMTP and mail()) instead of echoing it */
        $this->Debugoutput = function ($str, $level) {
            $this->addDebug($str);
        };

        switch ($emailmethod) {
            case self::MethodQmail:
                $this->IsQmail();
                break;
            case self::MethodSmtp:
                $this->IsSMTP();
                $this->SMTPKeepAlive = true;
                if ($emailsmtpdebug > 0) {
                    if ($emailsmtpdebug == 1) {
                        // Map "On errors" to PHPMailer debug level 2
                        $emailsmtpdebug = 2;
                    }
                    $this->SMTPDebug = $emailsmtpdebug;
                }
                if (strpos((string) $emailsmtphost, ':') > 0) {
                    $this->Host = substr((string) $emailsmtphost, 0, strpos((string) $emailsmtphost, ':'));
                    $this->Port = (int) substr((string) $emailsmtphost, strpos((string) $emailsmtphost, ':') + 1);
                } else {
                    $this->Host = $emailsmtphost;
                }
                if ($emailsmtpssl === 1) {
                    $this->SMTPSecure = "ssl";
                } elseif (!empty($emailsmtpssl)) {
                    $this->SMTPSecure = $emailsmtpssl;
                }
                $this->Username = $emailsmtpuser;
                $this->Password = $this->getSmtpPassword();
                if (trim((string) $emailsmtpuser) != "") {
                    $this->SMTPAuth = true;
                }
                break;
            case self::MethodSendmail:
                $this->IsSendmail();
                break;
            case self::MethodPlugin:
                $emailPlugin = Yii::app()->getConfig('emailplugin');
                $event = new PluginEvent('MailerConstruct', $this);
                $event->set('mailer', $this);
                Yii::app()->getPluginManager()->dispatchEvent($event, $emailPlugin);
                break;
            default:
                $this->IsMail();
        }
        $this->init();
        /* set default from return path and event , didn't reset when getInstance */
        $this->setFrom(Yii::app()->getConfig('siteadminemail'), Yii::app()->getConfig('siteadminname'));
        if (!empty(Yii::app()->getConfig('siteadminbounce'))) {
            $this->Sender = Yii::app()->getConfig('siteadminbounce');
        }
        $this->eventName = 'beforeEmail';
    }

    /**
     * Get the decrypted SMTP password from the global settings
     * A password that can't be decrypted (e.g. because the encryption keys changed since it was saved) is logged
     * and replaced by an empty password, so sending fails with a mailer error instead of an exception
     * @return string
     */
    private function getSmtpPassword()
    {
        try {
            return LSActiveRecord::decryptSingle(Yii::app()->getConfig("emailsmtppassword"));
        } catch (SodiumException $e) {
            Yii::log('Unable to decrypt the SMTP password: ' . $e->getMessage(), CLogger::LEVEL_ERROR, 'application.LimeMailer');
            return '';
        }
    }

    /**
     * Set the minimal default for LimeSurvey
     */
    public function init()
    {
        // Make sure that any existing SMTP connection is closed
        if ($this->Mailer != 'smtp') {
            $this->debug = [];
        }
        $this->ContentType = self::CONTENT_TYPE_PLAINTEXT;
        $this->clearCustomHeaders();
        $this->clearAddresses();
        $this->clearAttachments();
        $this->oToken = null;
        $this->Subject = "";
        $this->Body = "";
        $this->AltBody = "";
        $this->rawSubject = "";
        $this->rawBody = "";
        $this->AltBody = "";
        $this->MIMEBody = "";
        $this->MIMEHeader = "";
        $this->addCustomHeader("X-Surveymailer", Yii::app()->getConfig("sitename") . " Emailer (LimeSurvey.org)");
    }

    /**
     * To get a singleton : some part are not needed to do X times
     * @param integer $reset totally or partially the instance
     * @return LimeMailer
     */
    public static function getInstance($reset = self::ResetBase)
    {
        if ((null === self::$instance) || ($reset == self::ResetComplete)) {
            self::$instance = new self();
            /* no need to reset if new */
            return self::$instance;
        }
        /* Some part must be always reset */
        if ($reset) {
            self::$instance->init();
            if (self::$instance->surveyId) {
                self::$instance->setSurvey(self::$instance->surveyId);
            }
        }
        return self::$instance;
    }

    /**
     * Set email for this survey
     * If surveyId are not updated : no reset of from or sender
     * @param integer $surveyId
     * @return void
     */
    public function setSurvey($surveyId)
    {
        $this->addCustomHeader("X-surveyid", $surveyId);
        $this->eventName = "beforeSurveyEmail";
        $oSurvey = Survey::model()->findByPk($surveyId);
        $this->isHtml($oSurvey->getIsHtmlEmail());
        if (!in_array($this->mailLanguage, $oSurvey->getAllLanguages())) {
            $this->mailLanguage = $oSurvey->language;
        }
        if ($this->surveyId == $surveyId) {
            // Other part not needed
            return;
        }
        $this->surveyId = $surveyId;
        if (!empty($oSurvey->oOptions->adminemail) && self::validateAddress($oSurvey->oOptions->adminemail)) {
            $this->setFrom($oSurvey->oOptions->adminemail, $oSurvey->oOptions->admin);
        }
        if (!empty($oSurvey->oOptions->bounce_email) && self::validateAddress($oSurvey->oOptions->bounce_email)) {
            // Check what for N : did we leave default or not (if it's set and valid ?)
            $this->Sender = $oSurvey->oOptions->bounce_email;
        }
    }

    /**
     * Add url place holder
     * @param string|string[] $aUrlsPlaceholders an array of url placeholder to set automatically
     * @return void
     */
    public function addUrlsPlaceholders($aUrlsPlaceholders)
    {
        if (is_string($aUrlsPlaceholders)) {
            $aUrlsPlaceholders = [$aUrlsPlaceholders];
        }
        $this->aUrlsPlaceholders = array_unique(array_merge($this->aUrlsPlaceholders, $aUrlsPlaceholders));
    }

    /**
     * Set token for this survey
     * @param string $token
     * @return void
     * @throw CException
     */
    public function setToken($token)
    {
        if (is_null($this->surveyId)) {
            throw new \CException("Survey must be set before set token");
        }
        /* Did need to check all here ? */
        $oToken =  \Token::model($this->surveyId)->findByToken($token)->decrypt();
        if (empty($oToken)) {
            throw new \CException("Invalid token");
        }
        $this->oToken = $oToken;
        $this->mailLanguage = Survey::model()->findByPk($this->surveyId)->language;
        if (in_array($oToken->language, Survey::model()->findByPk($this->surveyId)->getAllLanguages())) {
            $this->mailLanguage = $oToken->language;
        }
        $this->eventName = 'beforeTokenEmail';
        $aEmailaddresses = preg_split("/(,|;)/", (string) $this->oToken->email);
        foreach ($aEmailaddresses as $sEmailaddress) {
            $this->addAddress($sEmailaddress, $oToken->firstname . " " . $oToken->lastname);
        }
        $this->addCustomHeader("X-tokenid", $oToken->token);
    }

    /**
     * Add the List-Unsubscribe headers if the message offers an opt-out link
     * Only token emails whose raw template uses OPTOUTURL or whose body contains the opt-out url get the headers,
     * so that one click unsubscribe is not offered on emails without an opt-out link (e.g. registration or confirmation)
     * List-Unsubscribe-Post (one click unsubscribe) is only added if the opt-out url uses HTTPS, as required by RFC 8058
     * @see https://datatracker.ietf.org/doc/html/rfc2369
     * @see https://datatracker.ietf.org/doc/html/rfc8058
     * @return void
     */
    private function addListUnsubscribeHeaders()
    {
        if (empty($this->oToken)) {
            return;
        }
        /* Do not add unsubscribe URL if not OPTOUTURL in body */
        $optoutBaseUrl = $this->createListUnsubscribeUrl("/optout/tokens");
        if (
            strpos((string) $this->Body, $optoutBaseUrl) === false
            && strpos((string) $this->rawBody, 'OPTOUTURL') === false
        ) {
            return;
        }
        // separate one click url, so that the OPTOUTURL replacement field always requires a confirmation
        $unsubscribeUrl = $this->createListUnsubscribeUrl(
            "/optout/oneclick",
            [
                "surveyid" => $this->surveyId,
                "token" => $this->oToken->token,
                "langcode" => $this->mailLanguage,
            ]
        );
        // avoid duplicate headers if the same instance sends the message more than once
        $this->clearCustomHeader("List-Unsubscribe");
        $this->clearCustomHeader("List-Unsubscribe-Post");
        $this->addCustomHeader("List-Unsubscribe", "<$unsubscribeUrl>");
        // one click unsubscribe requires an HTTPS URI, over plain HTTP the receiver only gets the manual opt-out link
        if (strtolower((string) parse_url($unsubscribeUrl, PHP_URL_SCHEME)) === 'https') {
            $this->addCustomHeader("List-Unsubscribe-Post", "List-Unsubscribe=One-Click");
        }
    }

    /**
     * Create an absolute url for the List-Unsubscribe headers the same way as the token replacement urls:
     * validated against the allowed hosts to prevent host header injection, with a fallback to the request host
     * @param string $route
     * @param array<string, mixed> $params
     * @return string
     */
    private function createListUnsubscribeUrl($route, $params = [])
    {
        $url = App()->createValidatedAbsoluteUrl($route, $params);
        if ($url === false) {
            $url = App()->getController()->createAbsoluteUrl($route, $params);
        }
        return $url;
    }

    /**
     * Sets the email type and raw content for a survey email.
     *
     * This function sets the email type, determines the appropriate language,
     * and retrieves the raw subject and body content for the specified email type
     * from the survey language settings.
     *
     * @param string $emailType The type of email (e.g., 'invite', 'remind', 'register', etc.)
     * @param string|null $language The language code for the email content. If null, it will use the token's language or the survey's default language.
     *
     * @throws \CException If the survey ID is not set
     *
     * @return void
     */
    public function setTypeWithRaw($emailType, $language = null)
    {
        if (is_null($this->surveyId)) {
            throw new \CException("Type need survey");
        }
        $this->emailType = $emailType;
        if (is_null($language) and !empty($this->oToken)) {
            /* To force to current language with token must send Yii::app()->getLanguage() as param */
            $language = $this->oToken->language;
        }
        if (!in_array($language, Survey::model()->findByPk($this->surveyId)->getAllLanguages())) {
            $language = Survey::model()->findByPk($this->surveyId)->language;
        }
        $this->mailLanguage = $language;
        if (!in_array($emailType, ['invite','remind','register','confirm','admin_notification','admin_responses'])) {
            /* Throw error : invalid type ? */
            return;
        }
        $emailColumns = array(
            'invite' => 'surveyls_email_invite',
            'remind' => 'surveyls_email_remind',
            'register' => 'surveyls_email_register',
            'confirm' => 'surveyls_email_confirm',
            'admin_notification' => 'email_admin_notification',
            'admin_responses' => 'email_admin_responses',
        );
        $oSurveyLanguageSetting = SurveyLanguageSetting::model()->findByPk(array('surveyls_survey_id' => $this->surveyId, 'surveyls_language' => $this->mailLanguage));
        $attributeSubject = "{$emailColumns[$emailType]}_subj";
        $this->rawSubject = $oSurveyLanguageSetting->{$attributeSubject};
        $this->rawBody = $oSurveyLanguageSetting->{$emailColumns[$emailType]};
    }

    /**
     * Split a «Name <email>» string into its name and email address parts.
     * The address is the last <…> part at the end, so a name containing '<' or '>' is kept intact.
     * @param string $string «email», «Name <email>» or «<email>» (forces an empty name)
     * @return array{name: string|null, address: string} name is null if there is no <…> part at the end,
     *               and an empty string for «<email>» (explicitly empty name)
     */
    public static function parseNameAndAddress($string)
    {
        $string = trim((string) $string);
        if (preg_match('/^(.*)<([^<>]*)>$/s', $string, $matches)) {
            return array('name' => trim($matches[1]), 'address' => trim($matches[2]));
        }
        return array('name' => null, 'address' => $string);
    }

    /**
     * @inheritdoc
     * Fix first parameters if he had email + name ( Name <email> format)
     * @param string $from email, «Name <email>» or «<email>» (forces an empty name)
     * @param string|null $fromname name, if null: taken from $from or the current FromName
     * @param bool $auto see parent
     * @return bool
     */
    public function setFrom($from, $fromname = null, $auto = true)
    {
        $parsed = self::parseNameAndAddress($from);
        if (is_null($fromname)) {
            /* An empty name part (e.g. «<email>») allows to force empty name in token email */
            $fromname = $parsed['name'];
        }
        if (is_null($fromname)) {
            $fromname = $this->FromName;
        }
        return parent::setFrom($parsed['address'], $fromname, $auto);
    }

    /**
     * Set the to
     * @see self::addAddress
     * @param string|string[] $to email (or «Name» <email>)
     * @param string $toName thye name
     * @return void
     */
    public function setTo($addressTo, $name = '')
    {
        $this->clearAddresses();
        $this->addAddress($addressTo, $name);
    }

    /**
     * @inheritdoc
     * Fix first parameters if he had email + name ( Name <email> format)
     * @param string $addressTo email or «Name <email>»
     * @param string $name the name, if empty string or null: taken from $addressTo
     * @return bool
     */
    public function addAddress($addressTo, $name = '')
    {
        $parsed = self::parseNameAndAddress($addressTo);
        /* Not empty(): a name like "0" must be kept */
        if ($name === '' || $name === null) {
            $name = (string) $parsed['name'];
        }
        return parent::addAddress($parsed['address'], $name);
    }

    /**
     * Find if current email is in HTML
     * @return boolean
     */
    public function getIsHtml()
    {
        return $this->ContentType == 'text/html';
    }
    /**
     * Get from
     * @return string from (name <email>)
     */
    public function getFrom()
    {
        if (empty($this->FromName)) {
            return $this->From;
        }
        return $this->FromName . " <" . $this->From . ">";
    }

    /**
     * Add a debug line (with a new line like SMTP echo)
     * @param string
     * @param integer
     * @return void
     */
    public function addDebug($str, $level = 0)
    {
        $this->debug[] = '[' . date('Y-m-d H:i:s') . "] " . rtrim((string) $str) . "\n";
    }

    /**
     * Add and replace current expression replacement to current one
     * @param string[]
     * @return void
     */
    public function addAndReplaceReplacement($replacements)
    {
        $this->aReplacements = array_merge($this->aReplacements, $replacements);
    }

    /**
     * Hate to use global var
     * maybe add format : raw (array of errors), html : clean html etc …
     * @param string $format (currently only html or null (return array))
     * @return null|string|array
     */
    public function getDebug($format = '')
    {
        if (empty($this->debug)) {
            return null;
        }
        switch ($format) {
            case 'html':
                $debug = array_map('CHtml::encode', $this->debug);
                return CHtml::tag("pre", array('class' => 'maildebug'), implode("", $debug));
                break;
            default:
                return $this->debug;
        }
    }

    /**
     * Get the the most recent mailer error message.
     * @see parent::ErrorInfo
     * @return null|string
     */
    public function getError()
    {
        return $this->ErrorInfo;
    }

    /**
     * Launch the needed event : beforeTokenEmail, beforeSurveyEmail, beforeEmail
     * and update this according to action
     * @var array $eventParams specific event parameters to add
     * return boolean|null : sent of not, if null : no action are done by event, can use default action.
     */
    private function manageEvent($eventParams = array())
    {
        switch ($this->emailType) {
            case 'invite':
                $model = 'invitation';
                break;
            case 'remind':
                $model = 'reminder';
                break;
            default:
                $model = $this->emailType;
        }
        $eventBaseParams = array(
            'survey' => $this->surveyId,
            'type' => $this->emailType,
            'model' => $model,
            'index' => $this->index,
            'to' => $this->to,
            'subject' => $this->Subject,
            'body' => $this->Body,
            'from' => $this->getFrom(),
            'bounce' => $this->Sender,
            /* A plugin can update some value, then allowing to disable update by default event */
            /* PS : plugin MUST use $this->get('mailer') for better compatibility for each plugin …*/
            'updateDisable' => array(),
        );
        if (!empty($this->oToken)) {
            $eventBaseParams['token'] = $this->oToken->getAttributes();
        }
        $eventParams = array_merge($eventBaseParams, $eventParams);
        $event = new PluginEvent($this->eventName);
        /**
         * plugin can get this mailer with $oEvent->get('mailer')
         * This allow update of anythings : $this->getEvent()->get('mailer')->addCC or $this->getEvent()->get('mailer')->addCustomHeader etc …
         * Usage of this solution can disable all other event get param …
         **/
        $event->set('mailer', $this);
        /* Previous plugin compatibility … */
        foreach ($eventParams as $param => $value) {
            $event->set($param, $value);
        }
        /* A plugin can update any part : here true, but i really think it's best if it false */
        /* Maybe part by part ? $event->get('updated') as array : update only what is updated */
        $event->set('updateDisable', array());
        App()->getPluginManager()->dispatchEvent($event);
        /* Manage what can be updated */
        /* For default (if is empty) use default from PHPMailer (avoiding set to null) */
        $updateDisable = $event->get('updateDisable');
        if (empty($updateDisable['subject'])) {
            $this->Subject = $event->get('subject', '');
        }
        if (empty($updateDisable['body'])) {
            $this->Body = $event->get('body', '');
        }
        if (empty($updateDisable['from'])) {
            $this->setFrom($event->get('from', ''));
        }
        if (empty($updateDisable['to'])) {
            /* Warning : pre 4 version send array of string, here we send array of array (email+name) */
            /* Set default as array to avoid the to to null and broke on PHP8 */
            $this->to = $event->get('to', array());
        }
        if (empty($updateDisable['bounce'])) {
            $this->Sender = $event->get('bounce', '');
        }
        $this->eventMessage = $event->get('message');
        /* Need loose compare : if null, return true (default) */
        /* Plugin can send anything for false : don't break API by move to strict compare */
        if (!$event->get('send', true)) {
            $this->ErrorInfo = $event->get('error');
            return $event->get('error') == null;
        }
    }

    /**
     * Return the event message
     * @return string
     */
    public function getEventMessage()
    {
        return $this->eventMessage;
    }

    /**
     * Construct and do what must be done before sending a message
     * @return boolean True if sending was successful, false otherwise.
     */
    public function sendMessage()
    {
        if (Yii::app()->getConfig('demoMode')) {
            $this->setError(gT('Email was not sent because demo-mode is activated.'));
            return false;
        }
        if (!empty($this->rawSubject)) {
            $this->Subject = $this->doReplacements($this->rawSubject);
        }
        if (!empty($this->rawBody)) {
            $this->Body = $this->doReplacements($this->rawBody);
        }
        if ($this->CharSet != $this->BodySubjectCharset) {
            /* Must test this … */
            $this->Subject = mb_convert_encoding($this->Subject, $this->CharSet, $this->BodySubjectCharset);
            $this->Body = mb_convert_encoding($this->Body, $this->CharSet, $this->BodySubjectCharset);
        }
        if (!$this->addAttachmentsByType() && !$this->ignoremissingattachement) {
            $this->setError(gT('Email was not sent. One or more attachments did not exist.'));
            return false;
        }
        $this->addListUnsubscribeHeaders();
        /* All core done, next are done for all survey */
        $eventResult = $this->manageEvent();
        if (!is_null($eventResult)) {
            return $eventResult;
        }

        /* Fix body according to HTML on/off */
        if ($this->getIsHtml()) {
            if (strpos($this->Body, "<html>") === false) {
                $this->Body = "<html>" . $this->Body . "</html>";
            }
            // Embeds the images of the upload and themes directories which are linked without server name
            $this->msgHTML($this->Body, [$this, 'resolveEmbeddedImage']);
            // TODO: Original AltBody is overwritten by msgHTML. Do we need to set it again if there was one?
        }
        return $this->Send();
    }

    /**
     * Resolve the URL of an image in an HTML email to an image file of the upload directory or the themes directory
     * Used as resolver of msgHTML(), which only passes in URLs without scheme and server name.
     * The URL can start with the upload URL or the public URL (also when LimeSurvey is installed in a subdirectory)
     * or be relative to the installation directory.
     * Only image files located inside the upload directory or the themes directory are embedded: all other URLs are left as they are.
     *
     * @param string $url The image URL found in the email body, as written in the HTML
     * @return array{data: string, name: string, type: string}|null The image to embed, null if the URL must be left untouched
     */
    public function resolveEmbeddedImage($url)
    {
        $path = parse_url(html_entity_decode((string) $url, ENT_QUOTES | ENT_HTML5, 'UTF-8'), PHP_URL_PATH);
        if (!is_string($path) || $path === '') {
            return null;
        }
        $path = rawurldecode($path);
        if (strpos($path, "\0") !== false) {
            return null;
        }
        $imageDirectories = array_filter([
            realpath((string) App()->getConfig('uploaddir')),
            realpath(App()->getConfig('publicdir') . DIRECTORY_SEPARATOR . 'themes'),
        ]);
        foreach ($this->getEmbeddedImageCandidates($path) as $candidate) {
            $file = realpath($candidate);
            if ($file === false || !is_file($file) || !is_readable($file)) {
                continue;
            }
            $isInImageDirectory = false;
            foreach ($imageDirectories as $imageDirectory) {
                if (strpos($file, $imageDirectory . DIRECTORY_SEPARATOR) === 0) {
                    $isInImageDirectory = true;
                    break;
                }
            }
            if (!$isInImageDirectory) {
                continue;
            }
            $type = $this->getEmbeddableImageType($file);
            if ($type === null) {
                continue;
            }
            $data = file_get_contents($file);
            if ($data === false) {
                continue;
            }
            return [
                'data' => $data,
                'name' => basename($file),
                'type' => $type,
            ];
        }
        return null;
    }

    /**
     * Get the MIME type of a file if it is an image that can be embedded in an email
     * The file extension must be allowed for uploads with the HTML editor and the content must be an image.
     * SVG images are not embedded.
     *
     * @param string $file The path of an existing file
     * @return string|null The MIME type detected from the file content, null if the file must not be embedded
     */
    private function getEmbeddableImageType($file)
    {
        $allowedExtensions = array_map('trim', explode(',', strtolower((string) App()->getConfig('allowedresourcesuploads'))));
        $extension = strtolower(pathinfo($file, PATHINFO_EXTENSION));
        if ($extension === '' || !in_array($extension, $allowedExtensions, true)) {
            return null;
        }
        // The file extension is not used as fallback: only the content decides
        $type = strtolower((string) CFileHelper::getMimeType($file, null, false));
        if (strpos($type, 'image/') !== 0 || strpos($type, 'image/svg') === 0) {
            return null;
        }
        return $type;
    }

    /**
     * @inheritdoc
     * An image that is already embedded is not added again: the same image can be used several times in the body,
     * and this mailer can send the same body to several recipients in a row.
     *
     * @param string $string The binary data of the image
     * @param string $cid Content ID of the image, used to reference it in the HTML
     * @param string $name A filename for the image
     * @param string $encoding File encoding, defaults to 'base64'
     * @param string $type MIME type of the image
     * @param string $disposition Disposition to use
     * @return bool True if the image is embedded
     */
    public function addStringEmbeddedImage(
        $string,
        $cid,
        $name = '',
        $encoding = self::ENCODING_BASE64,
        $type = '',
        $disposition = 'inline'
    ) {
        if ($disposition === 'inline' && $this->cidExists($cid)) {
            return true;
        }
        return parent::addStringEmbeddedImage($string, $cid, $name, $encoding, $type, $disposition);
    }

    /**
     * Get the files an image URL path can stand for, the most specific one first
     *
     * @param string $path The decoded path of the image URL
     * @return string[] File paths, not checked for existence or location
     */
    private function getEmbeddedImageCandidates($path)
    {
        $candidates = [];
        $directoriesByUrl = [
            'uploadurl' => 'uploaddir',
            'publicurl' => 'publicdir',
        ];
        foreach ($directoriesByUrl as $urlSetting => $directorySetting) {
            $urlPath = rtrim((string) parse_url((string) App()->getConfig($urlSetting), PHP_URL_PATH), '/') . '/';
            if ($urlPath !== '/' && strpos($path, $urlPath) === 0) {
                $candidates[] = App()->getConfig($directorySetting) . DIRECTORY_SEPARATOR . substr($path, strlen($urlPath));
            }
        }
        // URL relative to the installation directory, with or without leading slash
        $candidates[] = App()->getConfig('publicdir') . DIRECTORY_SEPARATOR . ltrim($path, '/');
        return $candidates;
    }

    /**
     * @inheritdoc
     * Disable all sending in demoMode
     */
    public function Send()
    {
        if (Yii::app()->getConfig('demoMode')) {
            $this->setError(gT('Email was not sent because demo-mode is activated.'));
            return false;
        }
        // Remove any previously set value first: this mailer instance can be reused across several
        // recipients in a loop, and addCustomHeader() alone would keep stacking duplicate headers.
        $this->clearCustomHeader("X-messagetype");
        $this->addCustomHeader("X-messagetype", $this->emailType);
        // If the email method is set to "Plugin", we need to dispatch an event to that specific plugin
        // so it can perform it's logic without depending on the more generic "beforeEmail" event.
        if (Yii::app()->getConfig('emailmethod') == self::MethodPlugin) {
            $emailPlugin = Yii::app()->getConfig('emailplugin');
            $event = new PluginEvent('beforeEmailDispatch', $this);
            $event->set('mailer', $this);
            Yii::app()->getPluginManager()->dispatchEvent($event, $emailPlugin);
            if (!$event->get('send', true)) {
                $this->ErrorInfo = $event->get('error');
                return $event->get('error') == null;
            }
        }
        // PHPMailer changes the content type to multipart/alternative when the email has a plain text alternative.
        // Restore it: This mailer instance can be reused for the next recipient and getIsHtml() must stay right,
        // else the next email gets no links and no HTML wrapper.
        $contentType = $this->ContentType;
        try {
            return parent::Send();
        } finally {
            $this->ContentType = $contentType;
        }
    }

    /**
     * resend functionality for phpmailer, can resend saved MIME body
     * @param array|null $resendVars variables needed for a resend, see getResendEmailVars().
     *                               Anything else (e.g. stored data that could not be decoded) fails with a mailer error.
     * @return bool true if the email was sent, false on error
     * @throws \PHPMailer\PHPMailer\Exception
     */
    public function resend($resendVars)
    {
        if (Yii::app()->getConfig('demoMode')) {
            $this->setError(gT('Email was not sent because demo-mode is activated.'));
            return false;
        }
        $requiredKeys = ['message_type', 'Subject', 'uniqueid', 'MIMEBody'];
        if (!is_array($resendVars) || array_diff($requiredKeys, array_keys($resendVars))) {
            $this->setError(gT('Email was not sent. The saved email data could not be read.'));
            return false;
        }
        // preResend() applies the settings of the saved email. Restore the own ones afterwards:
        // this mailer instance can be reused for the next recipient.
        $encoding = $this->Encoding;
        $contentType = $this->ContentType;
        $charSet = $this->CharSet;
        try {
            if (!$this->preResend($resendVars)) {
                return false;
            }

            return $this->postSend();
        } catch (Exception $exc) {
            $this->mailHeader = '';
            $this->setError($exc->getMessage());
            if ($this->exceptions) {
                throw $exc;
            }

            return false;
        } finally {
            $this->Encoding = $encoding;
            $this->ContentType = $contentType;
            $this->CharSet = $charSet;
        }
    }

    /**
     * preResend function that sets values for the resending process @see resend()
     * @param array $resendVars variables needed for a resend, see getResendEmailVars()
     * @return bool true if the saved email is ready to be sent, false on error
     * @throws \PHPMailer\PHPMailer\Exception
     */
    public function preResend(array $resendVars): bool
    {
        if ('smtp' === $this->Mailer || 'mail' === $this->Mailer) {
            //SMTP mandates RFC-compliant line endings
            //and mail() needs them too since PHP 8
            static::setLE(self::CRLF);
        } else {
            //Maintain backward compatibility with legacy Linux command line mailers
            static::setLE(PHP_EOL);
        }

        try {
            $this->error_count = 0; //Reset errors
            $this->mailHeader = '';

            //Dequeue recipient and Reply-To addresses with IDN separately so matching addresses do not collide
            foreach ([$this->RecipientsQueue, $this->ReplyToQueue] as $queue) {
                foreach ($queue as $params) {
                    $params[1] = $this->punyencodeAddress($params[1]);
                    call_user_func_array([$this, 'addAnAddress'], $params);
                }
            }
            if (count($this->to) + count($this->cc) + count($this->bcc) < 1) {
                throw new \PHPMailer\PHPMailer\Exception(self::lang('provide_address'), self::STOP_CRITICAL);
            }

            //Validate From, Sender, and ConfirmReadingTo addresses
            foreach (['From', 'Sender', 'ConfirmReadingTo'] as $address_kind) {
                $this->{$address_kind} = trim((string) $this->{$address_kind});
                if (empty($this->{$address_kind})) {
                    continue;
                }
                $this->{$address_kind} = $this->punyencodeAddress($this->{$address_kind});
                if (!static::validateAddress($this->{$address_kind})) {
                    $error_message = sprintf(
                        '%s (%s): %s',
                        self::lang('invalid_address'),
                        $address_kind,
                        $this->{$address_kind}
                    );
                    $this->setError($error_message);
                    $this->edebug($error_message);
                    if ($this->exceptions) {
                        throw new \PHPMailer\PHPMailer\Exception($error_message);
                    }

                    return false;
                }
            }

            //The headers must describe the saved body: Use the settings it was created with (not saved by older versions)
            foreach (['Encoding', 'ContentType', 'CharSet'] as $setting) {
                if (!empty($resendVars[$setting])) {
                    $this->{$setting} = $resendVars[$setting];
                }
            }

            //Set whether the message is multipart/alternative
            if ($this->alternativeExists()) {
                $this->ContentType = static::CONTENT_TYPE_MULTIPART_ALTERNATIVE;
            }

            $this->message_type = $resendVars['message_type'];
            //Trim subject consistently
            $this->Subject = $resendVars['Subject'];
            //Create body before headers in case body makes changes to headers (e.g. altering transfer encoding)
            $this->MIMEHeader = '';
            $this->uniqueid = $resendVars['uniqueid'];
            $this->boundary[1] = $resendVars['boundary'][1] ?? '';
            $this->boundary[2] = $resendVars['boundary'][2] ?? '';
            $this->boundary[3] = $resendVars['boundary'][3] ?? '';
            $this->MIMEBody = $resendVars['MIMEBody'];
            //createBody may have added some headers, so retain them
            $tempheaders = $this->MIMEHeader;
            $this->MIMEHeader = $this->createHeader();
            $this->MIMEHeader .= $tempheaders;

            //To capture the complete message when using mail(), create
            //an extra header list which createHeader() doesn't fold in
            if ('mail' === $this->Mailer) {
                if (count($this->to) > 0) {
                    $this->mailHeader .= $this->addrAppend('To', $this->to);
                } else {
                    $this->mailHeader .= $this->headerLine('To', 'undisclosed-recipients:;');
                }
                $this->mailHeader .= $this->headerLine(
                    'Subject',
                    $this->encodeHeader($this->secureHeader($this->Subject))
                );
            }

            //Sign with DKIM if enabled and params are valid
            if (!static::isValidHost($this->DKIM_domain)) {
                $this->DKIM_domain = '';
            }
            if (!$this->validateDKIMSelector($this->DKIM_selector)) {
                $this->DKIM_selector = '';
            }
            if (
                !empty($this->DKIM_domain)
                && !empty($this->DKIM_selector)
                && (!empty($this->DKIM_private_string)
                    || (!empty($this->DKIM_private)
                        && static::isPermittedPath($this->DKIM_private)
                        && file_exists($this->DKIM_private)
                    )
                )
            ) {
                $header_dkim = $this->DKIM_Add(
                    $this->MIMEHeader . $this->mailHeader,
                    $this->encodeHeader($this->secureHeader($this->Subject)),
                    $this->MIMEBody
                );
                $this->MIMEHeader = static::stripTrailingWSP($this->MIMEHeader) . static::$LE .
                    static::normalizeBreaks($header_dkim) . static::$LE;
            }

            return true;
        } catch (Exception $exc) {
            $this->setError($exc->getMessage());
            if ($this->exceptions) {
                throw $exc;
            }

            return false;
        }
    }

    /**
     * Build the message body and remember its transfer encoding: preSend() resets Encoding afterwards
     * @return string the MIME body
     * @throws \PHPMailer\PHPMailer\Exception
     */
    public function createBody()
    {
        $body = parent::createBody();
        $this->bodyEncoding = $this->Encoding;

        return $body;
    }

    /**
     * Variables needed to resend saved emails
     * @return array [message_type,Subject,uniqueid,boundary[1],boundary[2],boundary[3],MIMEBody,Encoding,ContentType,CharSet]
     */
    public function getResendEmailVars()
    {
        $resendHeader['message_type'] = $this->message_type;
        $resendHeader['Subject'] = $this->Subject;
        $resendHeader['uniqueid'] = $this->uniqueid;
        // The boundary array is only populated once the MIME message is built (preSend).
        // When sending fails before that (e.g. a missing attachment) it stays empty, so guard the keys.
        $resendHeader['boundary'][1] = $this->boundary[1] ?? '';
        $resendHeader['boundary'][2] = $this->boundary[2] ?? '';
        $resendHeader['boundary'][3] = $this->boundary[3] ?? '';
        $resendHeader['MIMEBody'] = $this->MIMEBody;
        // Building the MIME body can change the transfer encoding (e.g. to quoted-printable for long lines):
        // the headers of the resent email must use the same settings as the saved body.
        $resendHeader['Encoding'] = $this->bodyEncoding ?? $this->Encoding;
        $resendHeader['ContentType'] = $this->ContentType;
        $resendHeader['CharSet'] = $this->CharSet;

        return $resendHeader;
    }

    /**
     * Get the replacements for token.
     * @return string[]
     */
    public function getTokenReplacements()
    {
        $aTokenReplacements = array();
        if (empty($this->oToken)) { // Did need to check if sent to token ?
            return $aTokenReplacements;
        }
        $survey = Survey::model()->findByPk($this->surveyId);
        $language = Yii::app()->getLanguage();
        if (!in_array($language, $survey->getAllLanguages())) {
            $language = $survey->language;
        }
        $token = $this->oToken->token;
        if (!empty($this->oToken->language)) {
            $language = trim((string) $this->oToken->language);
        }
        LimeExpressionManager::singleton()->loadTokenInformation($this->surveyId, $this->oToken->token);
        if ($this->replaceTokenAttributes) {
            foreach ($this->oToken->attributes as $attribute => $value) {
                $aTokenReplacements[strtoupper((string) $attribute)] = $value;
            }
            // Validity dates are stored in UTC. Show them in the display timezone (the timezone of the sending admin).
            foreach (['VALIDFROM', 'VALIDUNTIL'] as $validityField) {
                if (!empty($aTokenReplacements[$validityField])) {
                    $aTokenReplacements[$validityField] = dateShift($aTokenReplacements[$validityField], 'Y-m-d H:i:s');
                }
            }
        }
        /* Set the minimal url and add it to Placeholders - use validated URLs to prevent host header injection */
        $aTokenReplacements["OPTOUTURL"] = App()
            ->createValidatedAbsoluteUrl("/optout/tokens", array("surveyid" => $this->surveyId, "token" => $token,"langcode" => $language));
        if ($aTokenReplacements["OPTOUTURL"] === false) {
            $aTokenReplacements["OPTOUTURL"] = App()->getController()
                ->createAbsoluteUrl("/optout/tokens", array("surveyid" => $this->surveyId, "token" => $token,"langcode" => $language));
        }
        $this->addUrlsPlaceholders("OPTOUT");
        $aTokenReplacements["GLOBALOPTOUTURL"] = App()
            ->createValidatedAbsoluteUrl("/optout/participants", array("surveyid" => $this->surveyId, "token" => $token,"langcode" => $language));
        if ($aTokenReplacements["GLOBALOPTOUTURL"] === false) {
            $aTokenReplacements["GLOBALOPTOUTURL"] = App()->getController()
                ->createAbsoluteUrl("/optout/participants", array("surveyid" => $this->surveyId, "token" => $token,"langcode" => $language));
        }
        $this->addUrlsPlaceholders("GLOBALOPTOUT");
        $aTokenReplacements["OPTINURL"] = App()
            ->createValidatedAbsoluteUrl("/optin/tokens", array("surveyid" => $this->surveyId, "token" => $token,"langcode" => $language));
        if ($aTokenReplacements["OPTINURL"] === false) {
            $aTokenReplacements["OPTINURL"] = App()->getController()
                ->createAbsoluteUrl("/optin/tokens", array("surveyid" => $this->surveyId, "token" => $token,"langcode" => $language));
        }
        $this->addUrlsPlaceholders("OPTIN");
        $aTokenReplacements["GLOBALOPTINURL"] = App()
            ->createValidatedAbsoluteUrl("/optin/participants", array("surveyid" => $this->surveyId, "token" => $token,"langcode" => $language));
        if ($aTokenReplacements["GLOBALOPTINURL"] === false) {
            $aTokenReplacements["GLOBALOPTINURL"] = App()->getController()
                ->createAbsoluteUrl("/optin/participants", array("surveyid" => $this->surveyId, "token" => $token,"langcode" => $language));
        }
        $this->addUrlsPlaceholders("GLOBALOPTIN");
        $aTokenReplacements["SURVEYURL"] = $survey->getSurveyUrl($language, ["token" => $token]);
        // Validate the survey URL host against allowed hosts to prevent host header injection
        $parsedSurveyUrl = parse_url($aTokenReplacements["SURVEYURL"]);
        if (isset($parsedSurveyUrl['host']) && !App()->isHostAllowed($parsedSurveyUrl['host'])) {
            $aTokenReplacements["SURVEYURL"] = '';
        }
        $this->addUrlsPlaceholders("SURVEY");
        $aTokenReplacements["SURVEYIDURL"] = $survey->getSurveyUrl($language, ["token" => $token], false);
        $parsedSurveyIdUrl = parse_url($aTokenReplacements["SURVEYIDURL"]);
        if (isset($parsedSurveyIdUrl['host']) && !App()->isHostAllowed($parsedSurveyIdUrl['host'])) {
            $aTokenReplacements["SURVEYIDURL"] = '';
        }
        $this->addUrlsPlaceholders("SURVEYID");
        return $aTokenReplacements;
    }

    /**
     * Do the replacements : by order
     * 1. Core replacement (SID, ADMINNAME ...)
     * 2. Token replacement (TOKEN:) and if needed FIRSTNAME, LASTNAME AND ATTRIBUTE_X
     * 3. The aReplacements set by external function
     * The aReplacements can replace core and token replacement (by key)
     * @param string $string original string
     * @return string updated by LimeExpressionManager
     */
    public function doReplacements($string)
    {
        $aReplacements = array();
        if ($this->surveyId) {
            $aReplacements["SID"] = $this->surveyId;
            $oSurvey = Survey::model()->findByPk($this->surveyId);
            $aReplacements["EXPIRY"] = $oSurvey->expires;
            $aReplacements["ADMINNAME"] = $oSurvey->oOptions->admin;
            $aReplacements["ADMINEMAIL"] = $oSurvey->oOptions->adminemail;
            if (!in_array($this->mailLanguage, $oSurvey->getAllLanguages())) {
                $this->mailLanguage = $oSurvey->language;
            }
            /* Get it separately since (not Survey::model()->with('languagesetting')) since need to be sure to get current language ? */
            $oSurveyLanguageSettings = SurveyLanguageSetting::model()->findByPk(array('surveyls_survey_id' => $this->surveyId, 'surveyls_language' => $this->mailLanguage));
            $aReplacements["SURVEYNAME"] = $oSurveyLanguageSettings->surveyls_title;
            $aReplacements["SURVEYDESCRIPTION"] = $oSurveyLanguageSettings->surveyls_description;
        }
        $aTokenReplacements = $this->getTokenReplacements();
        if ($this->replaceTokenAttributes && !empty($aTokenReplacements)) {
            $string = preg_replace("/{TOKEN:([A-Z0-9_]+)}/", "{" . "$1" . "}", $string);
        }
        $aReplacements = array_merge($aReplacements, $aTokenReplacements);
        $aReplacements = array_merge($aReplacements, $this->aReplacements);
        /* Replace URL placeholders for all replacements */
        foreach ($this->aUrlsPlaceholders as $urlPlaceholder) {
            if (!empty($aReplacements["{$urlPlaceholder}URL"])) {
                $url = $aReplacements["{$urlPlaceholder}URL"];
                $string = str_replace("@@{$urlPlaceholder}URL@@", $url, $string);
                if ($this->getIsHtml()) {
                    $aReplacements["{$urlPlaceholder}URL"] = CHtml::link($url, $url);
                }
            }
        }
        return LimeExpressionManager::ProcessString($string, null, $aReplacements, 3, 1, false, false, true);
    }

    /**
     * Set the attachments according to current survey,language and emailtype
     * @return boolean attachments added with success
     */
    public function addAttachmentsByType()
    {
        if ($this->_bAttachementTypeDone) {
            return true;
        }
        $this->_bAttachementTypeDone = true;
        // No survey : no attachments
        if (empty($this->surveyId)) {
            return true;
        }
        // No attachment template : no attachments
        if (!array_key_exists($this->emailType, $this->_aAttachmentByType)) {
            return true;
        }
        $oSurveyLanguageSetting = SurveyLanguageSetting::model()->findByPk(array('surveyls_survey_id' => $this->surveyId, 'surveyls_language' => $this->mailLanguage));
        $attachementType = $this->_aAttachmentByType[$this->emailType];
        if (!empty($oSurveyLanguageSetting->attachments)) {
            $aAttachments = $oSurveyLanguageSetting->getValidAttachments(true);
            if (!empty($aAttachments[$attachementType])) {
                if ($this->oToken) {
                    LimeExpressionManager::singleton()->loadTokenInformation($this->surveyId, $this->oToken->token);
                }
                foreach ($aAttachments[$attachementType] as $aAttachment) {
                    if (LimeExpressionManager::ProcessRelevance($aAttachment['relevance'])) {
                        $this->addAttachment($aAttachment['url']);
                    }
                }
            }
        }
        // If some attachments for this template did not exist : return false
        if (!$oSurveyLanguageSetting->hasAllAttachments($attachementType)) {
            return false;
        }
        return true;
    }

   /**
     * @inheritdoc
     * Reset the attachementType done to false
     */
    public function clearAttachments()
    {
        $this->_bAttachementTypeDone = false;
        parent::clearAttachments();
    }

    /**
     * @inheritdoc
     * Adding php with idna support
     * Must review , seems phpMailer have something with idn ? @see parent::idnSupported
     */
    public static function validateAddress($address, $patternselect = null)
    {
        if (null === $patternselect) {
            $patternselect = static::$validator;
        }
        if ($patternselect == 'php-idna') {
            /**
             * PHPMailer has support for IDN, but it relies on `intl` and `mbstring`.
             * If we use 'idna_convert' as we did, we are not ensuring that PHPMailer
             * can handle the address later. So instead of using 'idna_convert' we use
             * PHPMailer's punyencodeAddress() method.
             */
            $mailer = new \PHPMailer\PHPMailer\PHPMailer(); // Can't use an instance of LimeMailer because of a recursion problem
            $mailer->CharSet = static::CHARSET_UTF8;    // Use UTF-8 to keep it consistent with what 'idna_convert'. Maybe Yii::app()->getConfig("emailcharset") is better.
            $address = $mailer->punyencodeAddress($address);
            $patternselect = \PHPMailer\PHPMailer\PHPMailer::$validator;    // Set $patternselect to PHPMailer's default validator.
        }
        return parent::validateAddress($address, $patternselect);
    }

    /**
     * Validate a list of email addresses - either as array or as comma or semicolon-limited text
     * @param string|string[] $aEmailAddressList  Email address to check
     * @param string|callable $patternselect Which pattern to use (default to static::$validator)
     * @return string[] List with valid email addresses - invalid email addresses are filtered
     */
    public static function validateAddresses($aEmailAddressList, $patternselect = null)
    {
        $aOutList = [];
        if (is_string($aEmailAddressList)) {
            $aEmailAddressList = preg_split("/(,|;)/", (string) $aEmailAddressList);
        }
        if (is_array($aEmailAddressList)) {
            foreach ($aEmailAddressList as $sEmailAddress) {
                if (!is_string($sEmailAddress)) {
                     continue;
                }
                $sEmailAddress = trim($sEmailAddress);
                if (self::validateAddress($sEmailAddress, $patternselect)) {
                    $aOutList[] = $sEmailAddress;
                }
            }
            return $aOutList;
        }
        return [];
    }

    /**
     * @inheritdoc
     * Override to use a better html to text converter (ex. doesn't removes links)
     */
    public function html2text($html, $advanced = false)
    {
        if (is_callable($advanced)) {
            return call_user_func($advanced, $html);
        }

        return (new \Html2Text\Html2Text($html))->getText();
    }
}
