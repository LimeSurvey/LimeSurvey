<?php

namespace ls\tests;

use Token;

class TokenTest extends TestBaseClass
{
    /**
     * Import a survey and create its participant table.
     *
     * @return void
     */
    public static function setUpBeforeClass(): void
    {
        parent::setUpBeforeClass();

        self::importSurvey(self::$surveysFolder . '/limesurvey_survey_143933.lss');
        Token::createTable(self::$surveyId);
    }

    /**
     * Attribute values are stored as plain text: Tags are removed, special characters are not encoded.
     *
     * @return void
     */
    public function testSanitizeAttributeKeepsSpecialCharacters()
    {
        $this->assertSame('Müller & Söhne GmbH', Token::sanitizeAttribute('Müller & Söhne <b>GmbH</b>'));
        $this->assertSame('a < b > c "d" \'e\'', Token::sanitizeAttribute('a < b > c "d" \'e\''));
        $this->assertSame('', Token::sanitizeAttribute(null));
    }

    /**
     * A new access code with characters that are not allowed is refused, not saved as another access code.
     *
     * @return void
     */
    public function testAccessCodeWithCharactersNotAllowedIsRefused()
    {
        $token = Token::create(self::$surveyId);
        $token->setAttributes(['firstname' => 'Refused', 'token' => 'not$allowed']);
        $this->assertFalse($token->encryptSave(true), 'Participant with characters not allowed in the access code is refused');
        $this->assertArrayHasKey('token', $token->getErrors());
        $this->assertSame('0', (string) Token::model(self::$surveyId)->countByAttributes(['token' => 'notallowed']));

        $token = Token::create(self::$surveyId);
        $token->setAttributes(['firstname' => 'Empty', 'token' => '$$$']);
        $this->assertFalse($token->encryptSave(true), 'Access code with only characters not allowed is refused');

        $token = Token::create(self::$surveyId);
        $token->setAttributes(['firstname' => 'Array', 'token' => ['arraycode']]);
        $this->assertFalse($token->encryptSave(true), 'Access code given as an array is refused');
        $this->assertArrayHasKey('token', $token->getErrors());
        $this->assertSame('0', (string) Token::model(self::$surveyId)->countByAttributes(['token' => 'Array']));
    }

    /**
     * Surrounding whitespace is removed from the access code before the unique check, so it can't create a duplicate.
     *
     * @return void
     */
    public function testAccessCodeIsUniqueOnceSanitized()
    {
        $token = Token::create(self::$surveyId);
        $token->setAttributes(['firstname' => 'First', 'token' => 'uniqueaftersanitize']);
        $this->assertTrue($token->encryptSave(true), 'Saved first participant');

        $duplicate = Token::create(self::$surveyId);
        $duplicate->setAttributes(['firstname' => 'Second', 'token' => ' uniqueaftersanitize ']);
        $this->assertFalse($duplicate->encryptSave(true), 'Participant with the same access code once sanitized is refused');
        $this->assertArrayHasKey('token', $duplicate->getErrors());
        $this->assertSame('1', (string) Token::model(self::$surveyId)->countByAttributes(['token' => 'uniqueaftersanitize']));

        $spaces = Token::create(self::$surveyId);
        $spaces->setAttributes(['firstname' => 'Third', 'token' => ' withspaces ']);
        $this->assertTrue($spaces->encryptSave(true), 'Surrounding whitespace is allowed');
        $this->assertSame('withspaces', $spaces->token);
    }

    /**
     * A saved participant whose access code has characters not allowed by the current pattern can still be saved,
     * its access code is kept as it is, even when the access code without these characters is used by another participant.
     *
     * @return void
     */
    public function testSavedAccessCodeIsKept()
    {
        $other = Token::create(self::$surveyId);
        $other->setAttributes(['firstname' => 'Other', 'token' => 'oldcode']);
        $this->assertTrue($other->encryptSave(true), 'Saved participant with the access code without the dot');
        \Yii::app()->db->createCommand()->insert('{{tokens_' . self::$surveyId . '}}', ['firstname' => 'Old', 'token' => 'old.code']);

        $token = Token::model(self::$surveyId)->findByAttributes(['token' => 'old.code']);
        $token->decrypt();
        $token->firstname = 'Older';
        $this->assertTrue($token->encryptSave(true), 'Participant with an access code saved earlier can still be saved');
        $this->assertSame([], $token->getErrors());

        $token = Token::model(self::$surveyId)->findByPk($token->tid);
        $this->assertSame('old.code', $token->token, 'The access code saved earlier is kept');
        $token->decrypt();
        $this->assertSame('Older', $token->firstname);

        $token->token = 'new.code';
        $this->assertFalse($token->encryptSave(true), 'Changing it to another access code with characters not allowed is refused');
        $this->assertArrayHasKey('token', $token->getErrors());
    }

    /**
     * An access code made only of characters not allowed by a plugin is empty once sanitized:
     * it is not saved or counted as a created access code.
     *
     * @return void
     */
    public function testEmptyGeneratedAccessCodeIsNotUsed()
    {
        $token = Token::create(self::$surveyId);
        $token->setAttributes(['firstname' => 'NoCode']);
        $this->assertTrue($token->encryptSave(true), 'Saved participant without access code');

        $pluginManager = \Yii::app()->getPluginManager();
        $listener = new class ($pluginManager, 'emptyTokenListener') extends \PluginBase {
            /**
             * Return an access code with only characters that are not allowed.
             *
             * @return void
             */
            public function afterGenerateToken()
            {
                $this->getEvent()->set('token', '!!!');
            }
        };
        $pluginManager->subscribe($listener, 'afterGenerateToken');
        try {
            list($created, ) = Token::model(self::$surveyId)->generateTokens();
            $this->assertSame(0, $created, 'No access code is counted as created');
            $this->assertSame('', (string) Token::model(self::$surveyId)->findByPk($token->tid)->token, 'The participant still has no access code');

            $single = Token::create(self::$surveyId);
            try {
                $single->generateToken();
                $this->fail('An empty access code is not accepted for a single participant');
            } catch (\CHttpException $exception) {
                $this->assertSame(500, $exception->statusCode);
            }
        } finally {
            $pluginManager->unsubscribe($listener, 'afterGenerateToken');
        }
    }

    /**
     * Validating only some attributes gives their values as they are saved, the participant import compares these with the saved participants.
     *
     * @return void
     */
    public function testValidateGivesValuesAsSaved()
    {
        $token = Token::create(self::$surveyId);
        $token->setAttribute('firstname', '<b>Ann</b>');
        $token->setAttribute('lastname', 'Smith<br>');
        $token->setAttribute('email', ' ann@example.org ');
        $token->setAttribute('token', ' abc ');
        $token->validate(['firstname', 'lastname', 'email', 'token']);
        $this->assertSame('Ann', $token->firstname);
        $this->assertSame('Smith', $token->lastname);
        $this->assertSame('ann@example.org', $token->email);
        $this->assertSame('abc', $token->token);
    }

    /**
     * Saving a participant again must not add a level of HTML encoding to its name.
     *
     * @return void
     */
    public function testNameIsNotEncodedWhenSavedAgain()
    {
        $token = Token::create(self::$surveyId);
        $token->firstname = 'Müller & Söhne';
        $token->lastname = 'Smith & <b>Sons</b>';
        $this->assertTrue($token->save(), 'Saved participant');

        for ($i = 0; $i < 2; $i++) {
            $token = Token::model(self::$surveyId)->findByPk($token->tid);
            $token->decrypt();
            $this->assertSame('Müller & Söhne', $token->firstname);
            $this->assertSame('Smith & Sons', $token->lastname);
            $this->assertTrue($token->save(), 'Saved participant again');
        }
    }

    /**
     * Add a participant to the survey
     *
     * @param array $attributes
     * @return Token
     */
    private function addParticipant(array $attributes)
    {
        $token = Token::create(self::$surveyId);
        $token->setAttributes($attributes, false);
        $this->assertTrue($token->save(), 'Saved participant');
        return $token;
    }

    /**
     * The participant list shows the participants after the participant summary was read.
     *
     * @return void
     */
    public function testParticipantListAfterSummary()
    {
        Token::model(self::$surveyId)->deleteAll();
        $first = $this->addParticipant(['firstname' => 'First', 'token' => 'summarytest1', 'sent' => '2026-01-02 10:00']);
        $second = $this->addParticipant(['firstname' => 'Second']);
        \Yii::app()->session['dateformat'] = 6;

        $model = Token::model(self::$surveyId);
        $summary = $model->summary();
        $participantIds = array_map(
            function ($participant) {
                return (int) $participant->tid;
            },
            $model->search()->getData()
        );

        $this->assertEquals(2, $summary['count']);
        $this->assertEquals(1, $summary['invalid'], 'One participant has no access code.');
        $this->assertEquals(1, $summary['sent']);
        $this->assertSame([(int) $first->tid, (int) $second->tid], $participantIds);
    }
}
