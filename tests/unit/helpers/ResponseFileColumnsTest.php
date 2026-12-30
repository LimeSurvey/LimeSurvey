<?php

namespace ls\tests\unit\helpers;

use ls\tests\TestBaseClass;

/**
 * Importing a VV file must store every answer in the question it belongs to,
 * whether the file has question codes or column names.
 */
class ResponseFileColumnsTest extends TestBaseClass
{
    /** @var array<string,string> Codes of a survey where the code Q12 is also the column name of another question */
    private const COLUMN_CODES = ['Q11' => 'Q12', 'Q12' => 'color', 'Q13_S14' => 'fruits_A1', 'Q13_Cother' => 'fruits_other'];

    /** @var int Number of surveys created by the tests of this class */
    private static $surveyCount = 0;

    /** @var int[] IDs of the surveys created by the current test */
    private $surveyIds = [];

    /**
     * Loads the import functions and logs in the administrator.
     *
     * @return void
     */
    protected function setUp(): void
    {
        parent::setUp();
        \Yii::app()->loadHelper('admin.import');
        \Yii::app()->session['loginID'] = 1;
    }

    /**
     * Deletes the surveys of the test.
     *
     * @return void
     */
    protected function tearDown(): void
    {
        foreach ($this->surveyIds as $surveyId) {
            \Survey::model()->resetCache();
            $this->assertNotFalse(\Survey::model()->findByPk($surveyId)->delete());
        }
        $this->surveyIds = [];
        parent::tearDown();
    }

    /**
     * Headers and the position expected for each column of COLUMN_CODES.
     *
     * @return array<string,array{0: array<int,string>, 1: array<string,int>, 2: string[]}>
     */
    public function headerProvider(): array
    {
        return [
            'all codes' => [
                [5 => 'Q12', 6 => 'color', 7 => 'fruits_A1', 8 => 'fruits_other'],
                ['Q11' => 5, 'Q12' => 6, 'Q13_S14' => 7, 'Q13_Cother' => 8],
                [],
            ],
            'all column names' => [
                [5 => 'Q11', 6 => 'Q12', 7 => 'Q13_S14', 8 => 'Q13_Cother'],
                ['Q11' => 5, 'Q12' => 6, 'Q13_S14' => 7, 'Q13_Cother' => 8],
                [],
            ],
            'codes in another order' => [
                [5 => 'fruits_A1', 6 => 'color', 7 => 'Q12'],
                ['Q13_S14' => 5, 'Q12' => 6, 'Q11' => 7],
                [],
            ],
            'only the code that looks like a column name' => [
                [5 => 'Q12'],
                ['Q11' => 5],
                [],
            ],
            'some column names' => [
                [5 => 'Q12', 6 => 'Q13_S14'],
                ['Q12' => 5, 'Q13_S14' => 6],
                [],
            ],
            'unknown and repeated codes' => [
                [5 => 'Q12', 6 => 'color', 7 => 'color', 8 => 'shape'],
                ['Q11' => 5],
                ['color', 'color', 'shape'],
            ],
        ];
    }

    /**
     * The header is read either as codes or as column names, never as a mix.
     *
     * @dataProvider headerProvider
     * @param array<int,string> $header the header of the file
     * @param array<string,int> $positions the expected position of each column
     * @param string[] $unmatched the header cells that can't be matched
     * @return void
     */
    public function testHeaderIsReadInOneWay(array $header, array $positions, array $unmatched): void
    {
        $match = matchResponseColumns($header, self::COLUMN_CODES);

        $this->assertEquals($positions, $match['positions']);
        $this->assertSame($unmatched, array_values($match['unmatched']));
    }

    /**
     * The column names of another survey are recognized, even if some of them equal question codes of this survey.
     *
     * @return void
     */
    public function testColumnNamesOfAnotherSurveyThatEqualCodes(): void
    {
        $columnCodes = ['Q21_S24' => 'Q1_A1', 'Q21_Cother' => 'Q1_other', 'Q22' => 'Q2', 'Q23' => 'Q3'];

        $this->assertTrue(matchResponseColumns(['Q1_S4', 'Q1_Cother', 'Q2', 'Q3'], $columnCodes)['isOtherSurvey']);
        $this->assertFalse(matchResponseColumns(['Q1_A1', 'Q1_other', 'Q2', 'Q3'], $columnCodes)['isOtherSurvey']);
        $this->assertFalse(matchResponseColumns(['Q1_A1', 'Q1_A2', 'Q2', 'Q9'], $columnCodes)['isOtherSurvey']);
        $this->assertFalse(matchResponseColumns(['Q2', 'Q3'], $columnCodes)['isOtherSurvey']);

        // Subquestion codes can look like a part of a column name, too
        $columnCodes = ['Q21_S24' => 'Q1_S1', 'Q21_S25' => 'Q1_S2', 'Q22' => 'Q2'];
        $this->assertFalse(matchResponseColumns(['Q1_S1', 'Q1_S2', 'Q1_S3', 'Q2'], $columnCodes)['isOtherSurvey']);
    }

    /**
     * A file with only some columns is ambiguous if they could be codes or the column names of other questions.
     *
     * @return void
     */
    public function testAmbiguousHeader(): void
    {
        $columnCodes = ['Q1' => 'Q2', 'Q2' => 'Q3', 'Q3' => 'Q1', 'Q4' => 'Q4', 'Q5' => 'color'];

        $this->assertTrue(matchResponseColumns(['Q1', 'Q2', 'Q3'], $columnCodes)['isAmbiguous']);
        $this->assertFalse(matchResponseColumns(['Q4'], $columnCodes)['isAmbiguous']);
        $this->assertFalse(matchResponseColumns(['Q1', 'Q2', 'color'], $columnCodes)['isAmbiguous']);
        $this->assertFalse(matchResponseColumns(['Q1', 'Q2', 'Q5'], $columnCodes)['isAmbiguous']);
        $this->assertFalse(matchResponseColumns(array_keys($columnCodes), $columnCodes)['isAmbiguous']);
        $this->assertFalse(matchResponseColumns(array_values($columnCodes), $columnCodes)['isAmbiguous']);
        $this->assertFalse(matchResponseColumns(['shape'], $columnCodes)['isAmbiguous']);
    }

    /**
     * Duplicate codes are matched by their order, but only if the file has exactly the columns of the survey.
     *
     * @return void
     */
    public function testDuplicateCodes(): void
    {
        $columnCodes = ['Q1' => 'A', 'Q2_Cother' => 'B_other', 'Q3_Cother' => 'B_other'];

        $complete = matchResponseColumns([4 => 'A', 5 => 'B_other', 6 => 'B_other'], $columnCodes);
        $this->assertSame(['Q1' => 4, 'Q2_Cother' => 5, 'Q3_Cother' => 6], $complete['positions']);
        $this->assertSame(['B_other'], $complete['matchedByOrder']);

        $columnNames = matchResponseColumns([4 => 'Q1', 5 => 'Q2_Cother', 6 => 'Q3_Cother'], $columnCodes);
        $this->assertSame($complete['positions'], $columnNames['positions']);
        $this->assertSame([], $columnNames['matchedByOrder']);

        $incomplete = matchResponseColumns([4 => 'A', 5 => 'B_other'], $columnCodes);
        $this->assertSame(['Q1' => 4], $incomplete['positions']);
        $this->assertSame([5 => 'B_other'], $incomplete['unmatched']);
    }

    /**
     * An answer isn't stored in the question whose column name equals the code of the answered question.
     *
     * @return void
     */
    public function testCodeThatLooksLikeTheColumnOfAnotherQuestion(): void
    {
        [$survey, $first, $second] = $this->createSurvey();
        $this->setCode($first, "Q$second");
        $this->activate($survey);

        $columnCodes = getResponseColumnCodes($survey);
        $this->assertSame("Q$second", $columnCodes["Q$first"]);
        $answers = array_fill_keys(array_keys($columnCodes), '');
        $answers["Q$first"] = 'answer one';
        $answers["Q$second"] = 'answer two';
        $result = $this->import($survey, array_values($columnCodes), array_values($answers));

        $this->assertSame([], $result['errors'] ?? []);
        $this->assertSame([], $result['warnings'] ?? []);
        $response = $this->getResponses($survey)[0];
        $this->assertSame('answer one', $response["Q$first"]);
        $this->assertSame('answer two', $response["Q$second"]);
    }

    /**
     * No answer is lost with duplicate codes. This includes the "Other" option without text, which has its own column.
     * A warning names the duplicate codes, as the order of the questions could have changed since the export.
     *
     * @return void
     */
    public function testDuplicateCodesAndTickedOtherOption(): void
    {
        [$survey] = $this->createSurvey();
        $questions = \Question::model()->findAllByAttributes(['sid' => $survey->sid, 'parent_qid' => 0, 'type' => \Question::QT_M_MULTIPLE_CHOICE]);
        $this->assertCount(2, $questions);
        $this->setCode($questions[1]->qid, $questions[0]->title);
        $this->activate($survey);

        $columnCodes = getResponseColumnCodes($survey);
        $this->assertLessThan(count($columnCodes), count(array_unique($columnCodes)));
        $otherChecked = "Q{$questions[1]->qid}_Cotherchecked";
        $this->assertArrayHasKey($otherChecked, $columnCodes);
        $answers = array_fill_keys(array_keys($columnCodes), '');
        $answers[$otherChecked] = 'Y';
        $answers["Q{$questions[0]->qid}_Cother"] = 'pear';
        $result = $this->import($survey, array_values($columnCodes), array_values($answers));

        $this->assertSame([], $result['errors'] ?? []);
        $response = $this->getResponses($survey)[0];
        $this->assertSame('Y', $response[$otherChecked]);
        $this->assertCount(1, $result['warnings']);
        $this->assertStringContainsString($questions[0]->title . '_other, ', $result['warnings'][0]);
        $this->assertSame('pear', $response["Q{$questions[0]->qid}_Cother"]);
        $this->assertSame('', (string) $response["Q{$questions[1]->qid}_Cother"]);
    }

    /**
     * A file with the column names of another survey is refused instead of being imported without answers.
     * If only some columns are missing, the import can be forced.
     *
     * @return void
     */
    public function testColumnNamesOfAnotherSurvey(): void
    {
        [$survey, $first] = $this->createSurvey();
        $this->activate($survey);

        $noneKnown = $this->import($survey, ['Q999999901', 'Q999999902_S1'], ['a', 'b']);
        $this->assertCount(1, $noneKnown['errors']);

        $someKnown = $this->import($survey, ["Q$first", 'Q999999902_S1'], ['a', 'b']);
        $this->assertStringContainsString('Q999999902_S1', $someKnown['errors'][0]);

        $this->assertCount(0, $this->getResponses($survey));

        $forced = $this->import($survey, ["Q$first", 'Q999999902_S1'], ['a', 'b'], true);
        $this->assertSame([], $forced['errors'] ?? []);
        $this->assertCount(1, $forced['warnings']);
        $this->assertSame('a', $this->getResponses($survey)[0]["Q$first"]);
    }

    /**
     * Columns with an unknown code are named in a warning, the others are imported.
     *
     * @return void
     */
    public function testUnknownCodesAreReported(): void
    {
        [$survey, $first] = $this->createSurvey();
        $this->activate($survey);

        $result = $this->import($survey, ['textone', 'old <b>"code"</b>', ''], ['a', 'b', '']);

        $this->assertSame([], $result['errors'] ?? []);
        $this->assertCount(1, $result['warnings']);
        $this->assertStringContainsString('old &lt;b&gt;', $result['warnings'][0]);
        $this->assertStringNotContainsString('<b>', $result['warnings'][0]);
        $this->assertSame('a', $this->getResponses($survey)[0]["Q$first"]);
    }

    /**
     * Files of older versions have one column for each rank. A ranking question with its own column
     * must not be overwritten by a column of another question that looks like a rank.
     *
     * @return void
     */
    public function testRankingQuestions(): void
    {
        [$survey, $first] = $this->createSurvey();
        \Question::model()->updateByPk($first, ['type' => \Question::QT_R_RANKING]);
        $this->activate($survey);

        $this->import($survey, ['textone_1', 'textone_2'], ['A2', 'A1']);
        $this->import($survey, ['textone', 'textone_1'], ['["A1"]', 'text']);

        $responses = $this->getResponses($survey);
        $this->assertSame(['A2', 'A1'], json_decode($responses[0]["Q$first"], true));
        $this->assertSame(['A1'], json_decode($responses[1]["Q$first"], true));
    }

    /**
     * The ranks of an older file are not imported if two ranking questions have the same code.
     *
     * @return void
     */
    public function testRankingQuestionsWithTheSameCode(): void
    {
        [$survey, $first, $second] = $this->createSurvey();
        \Question::model()->updateByPk([$first, $second], ['type' => \Question::QT_R_RANKING, 'title' => 'rank']);
        $this->activate($survey);

        $result = $this->import($survey, ['q1_SQ001', 'rank_1', 'rank_1'], ['Y', 'A1', 'A2']);

        $this->assertStringContainsString('rank_1, rank_1', $result['warnings'][0]);
        $response = $this->getResponses($survey)[0];
        $this->assertNull($response["Q$first"]);
        $this->assertNull($response["Q$second"]);
    }

    /**
     * Imports a survey with two multiple choice questions and adds the short text questions textone and texttwo.
     *
     * @return array{0: \Survey, 1: int, 2: int} the survey and the IDs of the two text questions
     */
    private function createSurvey(): array
    {
        // The subquestions are cached for each survey ID, so every survey needs its own
        $surveyId = 213300 + self::$surveyCount++;
        $result = importSurveyFile(self::$surveysFolder . '/limesurvey_survey_213203_other_checked.lss', false, null, $surveyId);
        $this->surveyIds[] = $result['newsid'];
        $survey = \Survey::model()->findByPk($result['newsid']);
        $created = [$survey];
        foreach (['textone', 'texttwo'] as $index => $code) {
            $question = new \Question();
            $question->sid = $survey->sid;
            $question->gid = $survey->groups[0]->gid;
            $question->parent_qid = 0;
            $question->type = \Question::QT_S_SHORT_FREE_TEXT;
            $question->title = $code;
            $question->question_order = 10 + $index;
            $this->assertTrue($question->save(), json_encode($question->errors));
            $l10n = new \QuestionL10n();
            $l10n->qid = $question->qid;
            $l10n->language = $survey->language;
            $l10n->question = $code;
            $this->assertTrue($l10n->save(), json_encode($l10n->errors));
            $created[] = (int) $question->qid;
        }
        return $created;
    }

    /**
     * Sets a question code without validation, as imported survey archives can have duplicate codes.
     *
     * @param int $questionId the ID of the question
     * @param string $code the new code
     * @return void
     */
    private function setCode(int $questionId, string $code): void
    {
        $this->assertSame(1, \Question::model()->updateByPk($questionId, ['title' => $code]));
    }

    /**
     * Activates the survey.
     *
     * @param \Survey $survey the survey
     * @return void
     */
    private function activate(\Survey $survey): void
    {
        self::$testHelper->activateSurvey($survey->sid);
        $survey->refresh();
    }

    /**
     * Imports a VV file with one response.
     *
     * @param \Survey $survey the survey
     * @param string[] $header the header cells of the answers
     * @param string[] $answers the answers
     * @param bool $force if the import is forced
     * @return array the messages for the user
     */
    private function import(\Survey $survey, array $header, array $answers, bool $force = false): array
    {
        $path = tempnam(\Yii::app()->getConfig('tempdir'), 'vv');
        $file = fopen($path, 'w');
        foreach ([['Response ID'], array_merge(['id', 'submitdate', 'startlanguage'], $header), array_merge(['1', '2026-01-02 03:04:05', $survey->language], $answers)] as $line) {
            fputcsv($file, $line, "\t", '"', '\\');
        }
        fclose($file);
        try {
            return CSVImportResponses($path, $survey->sid, ['bForceImport' => $force]);
        } finally {
            if (file_exists($path)) {
                unlink($path);
            }
        }
    }

    /**
     * Returns all responses of the survey.
     *
     * @param \Survey $survey the survey
     * @return array<int,array<string,mixed>> the rows of the response table
     */
    private function getResponses(\Survey $survey): array
    {
        return \Yii::app()->db->createCommand()->select()->from($survey->responsesTableName)->order('id')->queryAll();
    }
}
