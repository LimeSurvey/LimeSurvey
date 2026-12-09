<?php

namespace ls\tests;

use LimeSurvey\Datavalueobjects\CopyQuestionValues;
use LimeSurvey\Models\Services\CopyQuestion;
use Question;

/**
 * Tests for the random salt of a question, the fixed random number that gives
 * every question its own random order of subquestions (issue #18440).
 */
class QuestionRandomSaltTest extends TestBaseClass
{
    /**
     * Import a survey with a multiple choice question that has subquestions.
     * The file is older than the random salt, so it has none.
     *
     * @return void
     */
    public static function setUpBeforeClass(): void
    {
        parent::setUpBeforeClass();
        \Yii::app()->loadHelper('export');
        self::importSurvey(self::$surveysFolder . '/limesurvey_survey_425647_subquestion_relevance_edit.lss');
    }

    /**
     * Questions imported from a file without salts get a salt, their subquestions get none.
     *
     * @return void
     */
    public function testImportedQuestionsGetRandomSalt()
    {
        $questions = Question::model()->findAllByAttributes(['sid' => self::$surveyId, 'parent_qid' => 0]);
        $this->assertNotEmpty($questions);
        foreach ($questions as $question) {
            $this->assertValidRandomSalt($question->random_salt);
        }

        $subquestions = Question::model()->findAll('sid = :sid AND parent_qid <> 0', [':sid' => self::$surveyId]);
        $this->assertNotEmpty($subquestions);
        foreach ($subquestions as $subquestion) {
            $this->assertNull($subquestion->random_salt);
        }
    }

    /**
     * A new question gets its own salt, a new subquestion gets none.
     *
     * @return void
     */
    public function testNewQuestionGetsRandomSalt()
    {
        $sourceQuestion = $this->getAllSurveyQuestions()['Q01'];

        $firstQuestion = $this->createQuestion('QNEW1', (int) $sourceQuestion->gid);
        $secondQuestion = $this->createQuestion('QNEW2', (int) $sourceQuestion->gid);
        $this->assertValidRandomSalt($firstQuestion->random_salt);
        $this->assertValidRandomSalt($secondQuestion->random_salt);
        $this->assertNotEquals($firstQuestion->random_salt, $secondQuestion->random_salt);

        // A salt sent along with a new subquestion is not saved
        $subquestion = $this->createQuestion('SQNEW', (int) $sourceQuestion->gid, (int) $sourceQuestion->qid, 12345);
        $this->assertNull(Question::model()->findByPk($subquestion->qid)->random_salt);
    }

    /**
     * The salt of a saved question can't be changed, whatever is assigned to the model.
     *
     * @return void
     */
    public function testRandomSaltCanNotBeChanged()
    {
        $question = Question::model()->findByPk($this->getAllSurveyQuestions()['Q01']->qid);
        $randomSalt = (int) $question->random_salt;

        $question->random_salt = $randomSalt + 1;
        $this->assertTrue($question->save());
        $this->assertSame($randomSalt, (int) Question::model()->findByPk($question->qid)->random_salt);

        $question->setAttributes(['random_salt' => ''], false);
        $this->assertTrue($question->save());
        $this->assertSame($randomSalt, (int) Question::model()->findByPk($question->qid)->random_salt);

        // Saving only the salt does nothing, and is no error
        $question->random_salt = $randomSalt + 1;
        $this->assertTrue($question->save(true, ['random_salt']));
        $this->assertSame($randomSalt, (int) Question::model()->findByPk($question->qid)->random_salt);
    }

    /**
     * The copy of a question gets its own salt.
     *
     * @return void
     */
    public function testCopiedQuestionGetsItsOwnRandomSalt()
    {
        $sourceQuestion = Question::model()->findByPk($this->getAllSurveyQuestions()['Q01']->qid);

        $copyQuestionValues = new CopyQuestionValues();
        $copyQuestionValues->setOSurvey(self::$testSurvey);
        $copyQuestionValues->setQuestionCode('Q01copy');
        $copyQuestionValues->setQuestionGroupId($sourceQuestion->gid);
        $copyQuestionValues->setQuestiontoCopy($sourceQuestion);
        $copyQuestionValues->setQuestionL10nData([]);
        $copyQuestionValues->setQuestionPositionInGroup(Question::getHighestQuestionOrderNumberInGroup($sourceQuestion->gid) + 1);
        $copyQuestion = new CopyQuestion($copyQuestionValues, ['copySubquestions' => true]);
        $this->assertTrue($copyQuestion->copyQuestion());

        $copiedQuestion = Question::model()->findByPk($copyQuestion->getNewCopiedQuestion()->qid);
        $this->assertValidRandomSalt($copiedQuestion->random_salt);
        $this->assertNotEquals($sourceQuestion->random_salt, $copiedQuestion->random_salt);
    }

    /**
     * A question imported from a question file gets a new salt, not the one in the file.
     *
     * @return void
     */
    public function testImportedQuestionFileGetsNewRandomSalt()
    {
        $sourceQuestion = Question::model()->findByPk($this->getAllSurveyQuestions()['Q01']->qid);

        $xml = getXMLWriter();
        $xml->openMemory();
        $xml->startDocument('1.0', 'UTF-8');
        $xml->startElement('document');
        $xml->writeElement('LimeSurveyDocType', 'Question');
        $xml->writeElement('DBVersion', \Yii::app()->getConfig('DBVersion'));
        $xml->startElement('languages');
        $xml->writeElement('language', self::$testSurvey->language);
        $xml->endElement();
        questionGetXMLStructure($xml, $sourceQuestion->gid, $sourceQuestion->qid);
        $xml->endElement();
        $xml->endDocument();
        $fileContent = $xml->outputMemory();
        $this->assertStringContainsString(
            '<random_salt><![CDATA[' . $sourceQuestion->random_salt . ']]></random_salt>',
            $fileContent,
            'The question file must contain the salt.'
        );

        $file = self::$tempFolder . '/question_random_salt_test.lsq';
        file_put_contents($file, $fileContent);
        try {
            $result = XMLImportQuestion(
                $file,
                self::$surveyId,
                $sourceQuestion->gid,
                ['autorename' => true, 'translinkfields' => true]
            );
        } finally {
            unlink($file);
        }
        $this->assertArrayNotHasKey('fatalerror', $result);

        $importedQuestion = Question::model()->findByPk($result['newqid']);
        $this->assertValidRandomSalt($importedQuestion->random_salt);
        $this->assertNotEquals($sourceQuestion->random_salt, $importedQuestion->random_salt);
    }

    /**
     * A survey that is exported and imported again keeps the salts of its questions.
     *
     * @return void
     */
    public function testExportedAndImportedSurveyKeepsRandomSalts()
    {
        $expectedSalts = $this->getRandomSaltsByCode(self::$surveyId);
        $this->assertNotEmpty($expectedSalts);

        $file = self::$tempFolder . '/survey_random_salt_test.lss';
        file_put_contents($file, surveyGetXMLData(self::$surveyId));
        try {
            $result = \importSurveyFile($file, false);
        } finally {
            unlink($file);
        }
        $this->assertEmpty($result['error'] ?? null);
        $importedSalts = $this->getRandomSaltsByCode((int) $result['newsid']);
        $this->assertTrue($this->deleteSurvey((int) $result['newsid']));

        $this->assertSame($expectedSalts, $importedSalts);
    }

    /**
     * Questions without a salt that are imported from a survey archive with responses keep none:
     * Their responses keep the order of subquestions the participants have seen.
     *
     * @return void
     */
    public function testQuestionsOfArchiveWithResponsesKeepNoRandomSalt()
    {
        $result = \importSurveyFile(self::$surveysFolder . '/limesurvey_survey_969899_ImportResponses.lsa', false);
        $this->assertEmpty($result['error'] ?? null);
        $importedSurveyId = (int) $result['newsid'];
        \Yii::app()->db->schema->refresh();
        \Survey::model()->resetCache();

        $isActive = \Survey::model()->findByPk($importedSurveyId)->active === 'Y';
        $importedSalts = $this->getRandomSaltsByCode($importedSurveyId);
        $this->assertTrue($this->deleteSurvey($importedSurveyId));

        $this->assertTrue($isActive, 'The archive must come with responses.');
        $this->assertNotEmpty($importedSalts);
        $this->assertSame([], array_filter($importedSalts));
    }

    /**
     * Questions without a salt keep none when the survey is activated with its archived responses restored.
     *
     * @return void
     */
    public function testActivationWithRestoredResponsesAddsNoRandomSalts()
    {
        $result = \importSurveyFile(self::$surveysFolder . '/limesurvey_survey_425647_subquestion_relevance_edit.lss', false);
        $this->assertEmpty($result['error'] ?? null);
        $importedSurveyId = (int) $result['newsid'];
        \Survey::model()->resetCache();
        \Yii::app()->db->createCommand()->update('{{questions}}', ['random_salt' => null], 'sid = :sid', [':sid' => $importedSurveyId]);

        $surveyActivate = \LimeSurvey\DI::getContainer()->get(\LimeSurvey\Models\Services\SurveyActivate::class);
        $activation = $surveyActivate->activate($importedSurveyId, ['restore' => true], true);
        \Yii::app()->db->schema->refresh();
        \Survey::model()->resetCache();
        $salts = $this->getRandomSaltsByCode($importedSurveyId);
        $this->assertTrue($this->deleteSurvey($importedSurveyId));

        $this->assertSame('OK', $activation['status'] ?? null);
        $this->assertNotEmpty($salts);
        $this->assertSame([], array_filter($salts));
    }

    /**
     * Questions from before the salt existed get their salt when the survey is activated.
     *
     * @return void
     */
    public function testActivationAddsMissingRandomSalts()
    {
        $expectedSalts = $this->getRandomSaltsByCode(self::$surveyId);
        $questionCount = count($expectedSalts);
        $this->assertGreaterThan(1, $questionCount);

        // One question keeps its salt, the others are set back to the state before the salt existed
        \Yii::app()->db->createCommand()->update(
            '{{questions}}',
            ['random_salt' => null],
            'sid = :sid AND title <> :title',
            [':sid' => self::$surveyId, ':title' => 'Q01']
        );

        // A question without a salt keeps none when it is saved
        $codes = array_keys($expectedSalts);
        $questionWithoutSalt = Question::model()->findByAttributes(
            ['sid' => self::$surveyId, 'parent_qid' => 0, 'title' => $codes[0] === 'Q01' ? $codes[1] : $codes[0]]
        );
        $this->assertTrue($questionWithoutSalt->save());
        $this->assertNull(Question::model()->findByPk($questionWithoutSalt->qid)->random_salt);

        $survey = \Survey::model()->findByPk(self::$surveyId);
        $result = (new \SurveyActivator($survey))->activate();
        $this->assertSame('OK', $result['status'] ?? null);
        // Let the clean up see the response table
        \Yii::app()->db->schema->refresh();

        $newSalts = $this->getRandomSaltsByCode(self::$surveyId);
        $this->assertCount($questionCount, $newSalts);
        foreach ($newSalts as $randomSalt) {
            $this->assertValidRandomSalt($randomSalt);
        }
        $this->assertSame($expectedSalts['Q01'], $newSalts['Q01']);
        $this->assertCount($questionCount, array_unique($newSalts));

        $subquestionsWithSalt = Question::model()->count(
            'sid = :sid AND parent_qid <> 0 AND random_salt IS NOT NULL',
            [':sid' => self::$surveyId]
        );
        $this->assertEquals(0, $subquestionsWithSalt);

        // A model that was loaded before the question got its salt doesn't empty it when it is saved
        $this->assertNull($questionWithoutSalt->random_salt);
        $this->assertTrue($questionWithoutSalt->save());
        $this->assertSame($newSalts, $this->getRandomSaltsByCode(self::$surveyId));

        // Nothing is left to do
        $this->assertSame(0, Question::addMissingRandomSalts(self::$surveyId));
    }

    /**
     * Creates a text question, or a subquestion if a parent question is given.
     *
     * @param string $code The question code
     * @param int $groupId The ID of the question group
     * @param int $parentQuestionId The ID of the parent question, 0 for a question
     * @param int|null $randomSalt The salt assigned to the model before it is saved
     * @return Question The saved question
     */
    private function createQuestion(string $code, int $groupId, int $parentQuestionId = 0, $randomSalt = null): Question
    {
        $question = new Question();
        $question->sid = self::$surveyId;
        $question->gid = $groupId;
        $question->parent_qid = $parentQuestionId;
        $question->type = Question::QT_T_LONG_FREE_TEXT;
        $question->title = $code;
        $question->question_order = 100;
        $question->random_salt = $randomSalt;
        $this->assertTrue($question->save(), json_encode($question->getErrors()));
        return $question;
    }

    /**
     * Deletes a survey that a test imported.
     *
     * @param int $surveyId The survey ID
     * @return bool Whether the survey was deleted
     */
    private function deleteSurvey(int $surveyId): bool
    {
        \Yii::app()->session['loginID'] = 1;
        \Survey::model()->resetCache();
        $survey = \Survey::model()->findByPk($surveyId);
        return !empty($survey) && $survey->delete();
    }

    /**
     * Returns the salts of the questions of a survey, read from the database.
     *
     * @param int $surveyId The survey ID
     * @return array<string,int|null> The salts, keyed by question code
     */
    private function getRandomSaltsByCode(int $surveyId): array
    {
        $rows = \Yii::app()->db->createCommand()
            ->select('title, random_salt')
            ->from('{{questions}}')
            ->where('sid = :sid AND parent_qid = 0', [':sid' => $surveyId])
            ->order('title')
            ->queryAll();
        $randomSalts = [];
        foreach ($rows as $row) {
            $randomSalts[$row['title']] = $row['random_salt'] === null ? null : (int) $row['random_salt'];
        }
        return $randomSalts;
    }

    /**
     * Asserts that a value is a salt: A whole number from 1 to the highest integer of the column.
     *
     * @param mixed $randomSalt The value to check
     * @return void
     */
    private function assertValidRandomSalt($randomSalt): void
    {
        $this->assertNotNull($randomSalt);
        $this->assertGreaterThanOrEqual(1, (int) $randomSalt);
        $this->assertLessThanOrEqual(Question::MAX_RANDOM_SALT, (int) $randomSalt);
    }
}
