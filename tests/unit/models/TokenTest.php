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
     * An access code that becomes an existing access code once sanitized is refused.
     *
     * @return void
     */
    public function testAccessCodeIsUniqueOnceSanitized()
    {
        $token = Token::create(self::$surveyId);
        $token->setAttributes(['firstname' => 'First', 'token' => 'uniqueaftersanitize']);
        $this->assertTrue($token->encryptSave(true), 'Saved first participant');

        $duplicate = Token::create(self::$surveyId);
        $duplicate->setAttributes(['firstname' => 'Second', 'token' => 'unique$after$sanitize']);
        $this->assertFalse($duplicate->encryptSave(true), 'Participant with the same sanitized access code is refused');
        $this->assertArrayHasKey('token', $duplicate->getErrors());
        $this->assertSame('1', (string) Token::model(self::$surveyId)->countByAttributes(['token' => 'uniqueaftersanitize']));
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
