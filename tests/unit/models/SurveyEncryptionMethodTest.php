<?php

namespace ls\tests;

use LimeSurvey\DI;
use LimeSurvey\Models\Services\SurveyActivate;
use Question;
use Survey;
use SurveysGroups;
use SurveysGroupsettings;
use Yii;

/**
 * Encryption method of the survey (#19645) : Basic (fixed nonce) or Hardened (random nonce),
 * inherited from the survey group, not Hardened when a quota uses an encrypted question,
 * fixed when the survey is activated.
 */
class SurveyEncryptionMethodTest extends TestBaseClass
{
    /** @var SurveysGroups */
    private static $surveysGroup;

    /** @var SurveysGroupsettings */
    private static $surveysGroupSettings;

    /** @var Question Question used by the "Europe-quota" */
    private static $quotaQuestion;

    /**
     * Import a survey with quotas, in a survey group using the hardened method.
     */
    public static function setUpBeforeClass(): void
    {
        parent::setUpBeforeClass();

        $surveysGroup = new SurveysGroups();
        $surveysGroup->name = 'group_19645';
        $surveysGroup->sortorder = 0;
        $surveysGroup->created_by = 1;
        $surveysGroup->title = 'Survey group for issue 19645';
        $surveysGroup->owner_id = 1;
        $surveysGroup->alwaysavailable = 1;
        $surveysGroup->save();
        self::$surveysGroup = $surveysGroup;

        $surveysGroupSettings = new SurveysGroupsettings();
        $surveysGroupSettings->gsid = $surveysGroup->gsid;
        $surveysGroupSettings->owner_id = -1;
        $surveysGroupSettings->encryption_method = 'H';
        $surveysGroupSettings->save();
        self::$surveysGroupSettings = $surveysGroupSettings;

        self::importSurvey(self::$surveysFolder . '/limesurvey_survey_376789_quotas.lss');
        self::$quotaQuestion = Question::model()->findByAttributes(['sid' => self::$surveyId, 'title' => 'G02Q03']);
        self::setQuotaQuestionEncrypted(false);
        self::resetSurvey('I');
    }

    /**
     * Delete the test survey, then its survey group.
     */
    public static function tearDownAfterClass(): void
    {
        parent::tearDownAfterClass();

        self::$surveysGroupSettings->delete();
        self::$surveysGroup->delete();
    }

    /**
     * Set the survey in the test group with this encryption method, and reload it
     * @param string $encryptionMethod
     * @return Survey
     */
    private static function resetSurvey(string $encryptionMethod): Survey
    {
        Survey::model()->updateByPk(self::$surveyId, ['gsid' => self::$surveysGroup->gsid, 'encryption_method' => $encryptionMethod]);
        Survey::model()->resetCache();
        self::$testSurvey = Survey::model()->findByPk(self::$surveyId);
        return self::$testSurvey;
    }

    /**
     * @param bool $encrypted
     * @return void
     */
    private static function setQuotaQuestionEncrypted(bool $encrypted): void
    {
        Question::model()->updateByPk(self::$quotaQuestion->qid, ['encrypted' => $encrypted ? 'Y' : 'N']);
    }

    /** Basic uses a fixed nonce : the same value always gives the same ciphertext (filter and search). */
    public function testBasicEncryptionIsDeterministic(): void
    {
        $encrypted = \LSActiveRecord::encryptSingle('secret', 'B');

        $this->assertNotSame('secret', $encrypted);
        $this->assertSame($encrypted, \LSActiveRecord::encryptSingle('secret', 'B'));
        $this->assertSame('secret', \LSActiveRecord::decryptSingle($encrypted, 'B'));
    }

    /** Hardened uses a random nonce : the same value never gives the same ciphertext. */
    public function testHardenedEncryptionUsesARandomNonce(): void
    {
        $encrypted = \LSActiveRecord::encryptSingle('secret', 'H');

        $this->assertNotSame('secret', $encrypted);
        $this->assertNotSame($encrypted, \LSActiveRecord::encryptSingle('secret', 'H'));
        $this->assertNotSame(\LSActiveRecord::encryptSingle('secret', 'B'), $encrypted);
        $this->assertSame('secret', \LSActiveRecord::decryptSingle($encrypted, 'H'));
    }

    /** Decryption tries both methods : data encrypted before a method change stay readable. */
    public function testDecryptionTriesBothMethods(): void
    {
        $this->assertSame('secret', \LSActiveRecord::decryptSingle(\LSActiveRecord::encryptSingle('secret', 'B'), 'H'));
        $this->assertSame('secret', \LSActiveRecord::decryptSingle(\LSActiveRecord::encryptSingle('secret', 'H'), 'B'));
    }

    /**
     * Hardened : $H$ prefix (not in the base64 alphabet) then base64 of the nonce and the ciphertext, Basic : base64 only.
     * The former hexadecimal Hardened format (never released) is not read.
     */
    public function testHardenedFormatIsPrefixedBase64(): void
    {
        $hardened = \LSActiveRecord::encryptSingle('secret', 'H');

        $this->assertStringStartsWith(\LSSodium::HARDENED_PREFIX, $hardened);
        $this->assertNotFalse(base64_decode(substr($hardened, strlen(\LSSodium::HARDENED_PREFIX)), true));
        $this->assertStringStartsNotWith(\LSSodium::HARDENED_PREFIX, \LSActiveRecord::encryptSingle('secret', 'B'));
        $nonce = random_bytes(\ParagonIE_Sodium_Compat::CRYPTO_SECRETBOX_NONCEBYTES);
        $key = \ParagonIE_Sodium_Compat::hex2bin((string) Yii::app()->getConfig('encryptionsecretboxkey'));
        $formerHexadecimal = bin2hex($nonce) . bin2hex(\ParagonIE_Sodium_Compat::crypto_secretbox('secret', $nonce, $key));
        $this->assertFalse(Yii::app()->sodium->decrypt($formerHexadecimal, true));
    }

    /** A value that can not be decrypted with any method throws, or returns false when asked. */
    public function testWrongValueCanNotBeDecrypted(): void
    {
        $sodium = Yii::app()->sodium;
        $sodium->setEncryptionMethod('H');
        $this->assertFalse($sodium->decrypt('not an encrypted value', true));

        $this->expectException(\SodiumException::class);
        $sodium->decrypt('not an encrypted value');
    }

    /** Inherit (I) uses the method of the survey group. */
    public function testInheritUsesTheMethodOfTheSurveyGroup(): void
    {
        $survey = self::resetSurvey('I');

        $this->assertSame('H', $survey->getResolvedEncryptionMethod());
        $this->assertSame('B', $survey->getResolvedEncryptionMethod('B'), 'The method of the survey is used when set.');
    }

    /** A survey group inheriting too uses the global settings. */
    public function testInheritedGroupUsesTheGlobalSettings(): void
    {
        $survey = self::resetSurvey('I');
        SurveysGroupsettings::model()->updateByPk(self::$surveysGroup->gsid, ['encryption_method' => 'I']);
        $globalSettings = SurveysGroupsettings::model()->findByPk(0);
        $expected = $globalSettings->encryption_method === 'H' ? 'H' : 'B';

        try {
            $this->assertSame($expected, $survey->getResolvedEncryptionMethod());
        } finally {
            SurveysGroupsettings::model()->updateByPk(self::$surveysGroup->gsid, ['encryption_method' => 'H']);
        }
    }

    /** Hardened encrypted answers can not be counted : no Hardened when a quota uses an encrypted question. */
    public function testHardenedIsRefusedWhenAQuotaUsesAnEncryptedQuestion(): void
    {
        self::setQuotaQuestionEncrypted(true);
        $survey = self::resetSurvey('B');
        try {
            $this->assertTrue(\Quota::hasEncryptedQuestion(self::$surveyId));

            $survey->encryption_method = 'H';
            $this->assertFalse($survey->validate(['encryption_method']));
            $this->assertArrayHasKey('encryption_method', $survey->getErrors());

            /* Inherit is refused too : the survey group uses Hardened */
            $survey->clearErrors();
            $survey->encryption_method = 'I';
            $this->assertFalse($survey->validate(['encryption_method']), 'Inherited hardened method must be refused too.');
        } finally {
            self::setQuotaQuestionEncrypted(false);
        }
    }

    /** Without an encrypted question in a quota, Hardened can be used. */
    public function testHardenedIsAllowedWithoutEncryptedQuotaQuestion(): void
    {
        $survey = self::resetSurvey('B');

        $this->assertFalse(\Quota::hasEncryptedQuestion(self::$surveyId));
        $survey->encryption_method = 'H';
        $this->assertTrue($survey->validate(['encryption_method']), json_encode($survey->getErrors()));
    }

    /**
     * Inherit a Hardened group with an encrypted question in a quota (import, copy) : not set by setBasicIfInheritedEncryptedQuota(),
     * forceBasicIfHardenedQuota() sets Basic, the import adds its warning.
     */
    public function testInheritedHardenedIsLeftToForceBasicIfHardenedQuota(): void
    {
        self::setQuotaQuestionEncrypted(true);
        try {
            $survey = self::resetSurvey('I');
            $this->assertFalse($survey->setBasicIfInheritedEncryptedQuota());
            $this->assertSame('I', Survey::model()->findByPkNoCache(self::$surveyId)->encryption_method);

            $this->assertTrue($survey->forceBasicIfHardenedQuota());
            $this->assertSame('B', Survey::model()->findByPkNoCache(self::$surveyId)->encryption_method);
        } finally {
            self::setQuotaQuestionEncrypted(false);
            self::resetSurvey('I');
        }
    }

    /** With Hardened, a question used in a quota can not be encrypted. */
    public function testQuotaQuestionCanNotBeEncryptedWithHardened(): void
    {
        self::resetSurvey('H');
        $question = Question::model()->findByPk(self::$quotaQuestion->qid);

        $question->encrypted = 'Y';
        $this->assertFalse($question->validate(['encrypted']));
        $this->assertArrayHasKey('encrypted', $question->getErrors());
    }

    /**
     * Inherit a Basic group, a question used in a quota is encrypted : the survey is set to Basic,
     * a later change of the group to Hardened can not make the quota invalid.
     */
    public function testEncryptingAQuotaQuestionSetsBasicOnInheritingSurvey(): void
    {
        $groupSettings = SurveysGroupsettings::model()->findByPk(self::$surveysGroup->gsid);
        $groupSettings->encryption_method = 'B';
        $groupSettings->save();
        try {
            self::resetSurvey('I');
            $question = Question::model()->findByPk(self::$quotaQuestion->qid);
            $question->encrypted = 'Y';
            $this->assertTrue($question->save(), json_encode($question->getErrors()));

            $this->assertSame('B', Survey::model()->findByPkNoCache(self::$surveyId)->encryption_method);
        } finally {
            self::setQuotaQuestionEncrypted(false);
            $groupSettings->encryption_method = 'H';
            $groupSettings->save();
            self::resetSurvey('I');
        }
    }

    /** Inherit a Basic group, an encrypted question is added to a quota : the survey is set to Basic. */
    public function testAddingAnEncryptedQuotaMemberSetsBasicOnInheritingSurvey(): void
    {
        $groupSettings = SurveysGroupsettings::model()->findByPk(self::$surveysGroup->gsid);
        $groupSettings->encryption_method = 'B';
        $groupSettings->save();
        $quotaMember = null;
        try {
            self::resetSurvey('I');
            self::setQuotaQuestionEncrypted(true);
            $quota = \Quota::model()->findByAttributes(['sid' => self::$surveyId]);
            $quotaMember = new \QuotaMember('create');
            $quotaMember->sid = self::$surveyId;
            $quotaMember->qid = self::$quotaQuestion->qid;
            $quotaMember->quota_id = $quota->id;
            $quotaMember->code = 'testcode';
            $this->assertTrue($quotaMember->save(), json_encode($quotaMember->getErrors()));

            $this->assertSame('B', Survey::model()->findByPkNoCache(self::$surveyId)->encryption_method);
        } finally {
            if ($quotaMember && !$quotaMember->getIsNewRecord()) {
                $quotaMember->delete();
            }
            self::setQuotaQuestionEncrypted(false);
            $groupSettings->encryption_method = 'H';
            $groupSettings->save();
            self::resetSurvey('I');
        }
    }

    /** Email encrypted with Hardened : public registration (set or inherited) is turned off, kept with Basic. */
    public function testRegisterIsTurnedOffWithHardenedEncryptedEmail(): void
    {
        $backup = Survey::model()->findByPkNoCache(self::$surveyId)->getAttributes(['tokenencryptionoptions', 'allowregister']);
        $encryptedEmail = json_encode(['enabled' => 'Y', 'columns' => ['firstname' => 'N', 'lastname' => 'N', 'email' => 'Y']]);
        try {
            Survey::model()->updateByPk(self::$surveyId, ['tokenencryptionoptions' => $encryptedEmail, 'allowregister' => 'Y']);
            $this->assertFalse(self::resetSurvey('B')->disableRegisterIfHardenedEncryptedEmail(), 'Basic : kept.');

            $this->assertTrue(self::resetSurvey('H')->disableRegisterIfHardenedEncryptedEmail());
            $this->assertSame('N', Survey::model()->findByPkNoCache(self::$surveyId)->allowregister);

            Survey::model()->updateByPk(self::$surveyId, ['allowregister' => 'I']);
            $this->assertTrue(self::resetSurvey('H')->disableRegisterIfHardenedEncryptedEmail(), 'Inherited : turned off too.');
            $this->assertSame('N', Survey::model()->findByPkNoCache(self::$surveyId)->allowregister);
        } finally {
            Survey::model()->updateByPk(self::$surveyId, $backup);
            self::resetSurvey('I');
        }
    }

    /** With Basic, a question used in a quota can be encrypted. */
    public function testQuotaQuestionCanBeEncryptedWithBasic(): void
    {
        self::resetSurvey('B');
        $question = Question::model()->findByPk(self::$quotaQuestion->qid);

        $question->encrypted = 'Y';
        $this->assertTrue($question->validate(['encrypted']), json_encode($question->getErrors()));
    }

    /** An unchanged method is not validated : the other settings of an existing survey can still be saved. */
    public function testUnchangedMethodIsNotValidated(): void
    {
        self::setQuotaQuestionEncrypted(true);
        try {
            $survey = self::resetSurvey('H');
            $this->assertTrue($survey->validate(['encryption_method']));
        } finally {
            self::setQuotaQuestionEncrypted(false);
        }
    }

    /** A survey inheriting Hardened with an encrypted question in a quota is set to Basic (survey import). */
    public function testForceBasicIfHardenedQuota(): void
    {
        self::setQuotaQuestionEncrypted(true);
        try {
            $survey = self::resetSurvey('I');
            $this->assertTrue($survey->forceBasicIfHardenedQuota());
            $this->assertSame('B', Survey::model()->findByPkNoCache(self::$surveyId)->encryption_method);

            /* Basic is not changed */
            $this->assertFalse(self::resetSurvey('B')->forceBasicIfHardenedQuota());
        } finally {
            self::setQuotaQuestionEncrypted(false);
            self::resetSurvey('I');
        }
    }

    /** Surveys inheriting Hardened with an encrypted question in a quota are set to Basic (group or global change). */
    public function testForceBasicForInheritedHardenedQuota(): void
    {
        self::setQuotaQuestionEncrypted(true);
        try {
            self::resetSurvey('I');
            $this->assertSame([(int) self::$surveyId], Survey::forceBasicForInheritedHardenedQuota([self::$surveyId], false));
            $this->assertSame('B', Survey::model()->findByPkNoCache(self::$surveyId)->encryption_method);

            /* Survey not inheriting : not changed */
            self::resetSurvey('H');
            $this->assertSame([], Survey::forceBasicForInheritedHardenedQuota([self::$surveyId], false));
        } finally {
            self::setQuotaQuestionEncrypted(false);
            self::resetSurvey('I');
        }
    }

    /**
     * The activation fixes the inherited method : responses are encrypted with it,
     * a later change of the survey group does not change it.
     * Keep it as the last test : the survey is activated.
     */
    public function testActivationFixesTheInheritedMethod(): void
    {
        self::resetSurvey('I');
        Yii::app()->session['loginID'] = 1;

        $surveyActivate = DI::getContainer()->get(SurveyActivate::class);
        $result = $surveyActivate->activate(self::$surveyId, [], true);
        Yii::app()->db->schema->refresh();

        $this->assertArrayNotHasKey('error', $result, json_encode($result['error'] ?? null));
        $survey = Survey::model()->findByPkNoCache(self::$surveyId);
        self::$testSurvey = $survey;
        $this->assertSame('Y', $survey->active);
        $this->assertSame('H', $survey->encryption_method, 'The inherited method must be saved in the survey.');

        /* Responses are encrypted with this method : a change is refused (forged request, API) */
        $survey->encryption_method = 'B';
        $this->assertFalse($survey->validate(['encryption_method']));
        $survey->encryption_method = 'H';

        SurveysGroupsettings::model()->updateByPk(self::$surveysGroup->gsid, ['encryption_method' => 'B']);
        try {
            $this->assertSame('H', Survey::model()->findByPkNoCache(self::$surveyId)->getResolvedEncryptionMethod());
        } finally {
            SurveysGroupsettings::model()->updateByPk(self::$surveysGroup->gsid, ['encryption_method' => 'H']);
        }
    }
}
