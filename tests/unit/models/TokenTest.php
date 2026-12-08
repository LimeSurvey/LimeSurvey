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
     * A saved participant whose access code has characters not allowed by the current pattern can still be saved.
     *
     * @return void
     */
    public function testSavedAccessCodeIsNotChecked()
    {
        \Yii::app()->db->createCommand()->insert('{{tokens_' . self::$surveyId . '}}', ['firstname' => 'Old', 'token' => 'old.code']);
        $token = Token::model(self::$surveyId)->findByAttributes(['token' => 'old.code']);
        $token->decrypt();
        $token->firstname = 'Older';
        $this->assertTrue($token->encryptSave(true), 'Participant with an access code saved earlier can still be saved');
        $this->assertSame([], $token->getErrors());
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
        $token->setAttribute('token', 'a$bc');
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
}
