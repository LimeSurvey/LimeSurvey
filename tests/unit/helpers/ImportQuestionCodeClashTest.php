<?php

namespace ls\tests\unit\helpers;

use ls\tests\TestBaseClass;
use Question;
use Yii;

/**
 * Importing gives every question a new ID, so the field names (Q<qid>) in expressions are rewritten.
 * A question code that looks like an old field name (a question coded Q1912 while another question had ID 1912)
 * is a code, as in ExpressionManager, and must not be rewritten, nor its subquestion codes (Q1912_SQ001, Q1912_S5).
 * Field names with a suffix (Q1912_Cother) still are.
 *
 * @group em
 */
class ImportQuestionCodeClashTest extends TestBaseClass
{
    /**
     * Imports the survey (q1 Yes/No, q2 long text) with q1 coded like the field name of q2 in the file (Q1912),
     * and a relevance on q2 that uses that code, subquestion codes of it and a field name with a suffix.
     *
     * @return void
     */
    public static function setUpBeforeClass(): void
    {
        parent::setUpBeforeClass();
        Yii::import('application.helpers.admin.import_helper', true);
        self::importSurvey(self::copyWithReplacements(
            self::$surveysFolder . '/limesurvey_survey_186734.lss',
            [
                '<title><![CDATA[q1]]></title>' => '<title><![CDATA[Q1912]]></title>',
                '<relevance><![CDATA[q1.NAOK == "Y"]]></relevance>'
                    => '<relevance><![CDATA[Q1912.NAOK == "Y" or Q1912_Cother.NAOK == "x" or Q1912_SQ001.NAOK == "Y" or Q1912_S5.NAOK == "Y"]]></relevance>',
            ]
        ));
    }

    /**
     * Writes a copy of a survey or group file with some text replaced, and returns its path.
     *
     * @param string $file The original file
     * @param array<string, string> $replacements Text to replace => replacement, each text must be in the file
     * @return string Path of the copy in the temporary folder
     */
    private static function copyWithReplacements(string $file, array $replacements): string
    {
        $content = file_get_contents($file);
        foreach ($replacements as $search => $replace) {
            self::assertStringContainsString($search, $content);
            $content = str_replace($search, $replace, $content);
        }
        $copy = self::$tempFolder . '/' . uniqid('import_code_clash_') . '.' . pathinfo($file, PATHINFO_EXTENSION);
        file_put_contents($copy, $content);
        return $copy;
    }

    /**
     * Returns a root question of the imported survey by its code.
     *
     * @param string $code The question code
     * @return Question
     */
    private function question(string $code): Question
    {
        $question = Question::model()->findByAttributes(['sid' => self::$surveyId, 'parent_qid' => 0, 'title' => $code]);
        $this->assertNotNull($question, "Question $code was imported");
        return $question;
    }

    /**
     * Survey import keeps the code Q1912 and its subquestion codes, and rewrites the field name with a suffix to the new ID of q2.
     *
     * @return void
     */
    public function testSurveyImportKeepsQuestionCodeThatLooksLikeAFieldName(): void
    {
        $q2 = $this->question('q2');

        $this->assertSame(
            'Q1912.NAOK == "Y" or Q' . $q2->qid . '_Cother.NAOK == "x" or Q1912_SQ001.NAOK == "Y" or Q1912_S5.NAOK == "Y"',
            $q2->relevance
        );
    }

    /**
     * Group import keeps the code Q4411 and its subquestion codes, and rewrites the field name with a suffix to the new ID of Q02.
     *
     * @return void
     */
    public function testGroupImportKeepsQuestionCodeThatLooksLikeAFieldName(): void
    {
        $content = file_get_contents(self::$dataFolder . '/file_upload/limesurvey_group_472.lsg');
        $content = preg_replace(
            '~(<title><!\[CDATA\[Q02\]\]></title>.*?<relevance>)<!\[CDATA\[1\]\]>~s',
            '$1<![CDATA[Q4411.NAOK == "Y" or Q4411_Cother.NAOK == "x" or Q4411_SQ001.NAOK == "Y" or Q4411_S5.NAOK == "Y"]]>',
            $content,
            1,
            $count
        );
        $this->assertSame(1, $count, 'The relevance of Q02 is in the group file');
        $groupFile = self::$tempFolder . '/' . uniqid('import_code_clash_') . '.lsg';
        file_put_contents($groupFile, $content);
        $groupFile = self::copyWithReplacements($groupFile, ['<title><![CDATA[Q01]]></title>' => '<title><![CDATA[Q4411]]></title>']);

        $results = XMLImportGroup($groupFile, self::$surveyId, false);

        $this->assertArrayNotHasKey('fatalerror', $results);
        $q02 = $this->question('Q02');
        $this->assertSame(
            'Q4411.NAOK == "Y" or Q' . $q02->qid . '_Cother.NAOK == "x" or Q4411_SQ001.NAOK == "Y" or Q4411_S5.NAOK == "Y"',
            $q02->relevance
        );
    }

    /**
     * Group import rewrites a field name of the imported group even when an existing question of the target survey
     * has that name as code: in the group file, the name meant the imported question.
     *
     * @return void
     */
    public function testGroupImportRewritesFieldNameThatIsTheCodeOfAnExistingQuestion(): void
    {
        $content = file_get_contents(self::$dataFolder . '/file_upload/limesurvey_group_472.lsg');
        // The first question of the group had ID 1912 in its survey: its field name is the code Q1912 of the target survey
        $content = str_replace('<qid><![CDATA[4410]]></qid>', '<qid><![CDATA[1912]]></qid>', $content);
        $content = str_replace(
            ['<title><![CDATA[Q01]]></title>', '<title><![CDATA[Q02]]></title>'],
            ['<title><![CDATA[imp1]]></title>', '<title><![CDATA[imp2]]></title>'],
            $content
        );
        $content = preg_replace(
            '~(<title><!\[CDATA\[imp2\]\]></title>.*?<relevance>)<!\[CDATA\[1\]\]>~s',
            '$1<![CDATA[Q1912.NAOK == "x"]]>',
            $content,
            1,
            $count
        );
        $this->assertSame(1, $count, 'The relevance of imp2 is in the group file');
        $groupFile = self::$tempFolder . '/' . uniqid('import_code_clash_') . '.lsg';
        file_put_contents($groupFile, $content);

        $results = XMLImportGroup($groupFile, self::$surveyId, false);

        $this->assertArrayNotHasKey('fatalerror', $results);
        $this->assertSame('Q' . $this->question('imp1')->qid . '.NAOK == "x"', $this->question('imp2')->relevance);
    }

    /**
     * Imports a survey file into a new survey, and returns its ID.
     *
     * @param string $file The survey file
     * @return int The new survey ID
     */
    private function importOtherSurvey(string $file): int
    {
        \Survey::model()->resetCache();
        $result = \importSurveyFile($file, false, null, null);
        $this->assertEmpty($result['error'] ?? null, 'Survey imported');
        \Survey::model()->resetCache();
        return (int) $result['newsid'];
    }

    /**
     * Deletes a survey imported by a test.
     *
     * @param int $surveyId The survey ID
     * @return void
     */
    private function deleteSurvey(int $surveyId): void
    {
        Yii::app()->session['loginID'] = 1;
        $this->assertTrue(\Survey::model()->findByPk($surveyId)->delete(), 'Survey deleted');
    }

    /**
     * Returns a root question of a survey by its code.
     *
     * @param int $surveyId The survey ID
     * @param string $code The question code
     * @return Question
     */
    private function questionOf(int $surveyId, string $code): Question
    {
        $question = Question::model()->findByAttributes(['sid' => $surveyId, 'parent_qid' => 0, 'title' => $code]);
        $this->assertNotNull($question, "Question $code exists");
        return $question;
    }

    /**
     * The code of a multiple choice question doesn't refer to a field by itself, so a field name that looks like it
     * still means the field and is rewritten on survey import. Its subquestion codes (Q1912_SQ001) are kept.
     *
     * @return void
     */
    public function testSurveyImportRewritesFieldNameThatIsTheCodeOfAMultipleChoiceQuestion(): void
    {
        $surveyId = $this->importOtherSurvey(self::copyWithReplacements(
            self::$surveysFolder . '/limesurvey_survey_186734.lss',
            [
                "<type><![CDATA[Y]]></type>\n    <title><![CDATA[q1]]></title>" => "<type><![CDATA[M]]></type>\n    <title><![CDATA[Q1912]]></title>",
                '<relevance><![CDATA[q1.NAOK == "Y"]]></relevance>' => '<relevance><![CDATA[Q1912.NAOK == "x" or Q1912_SQ001.NAOK == "Y"]]></relevance>',
            ]
        ));
        try {
            $q2 = $this->questionOf($surveyId, 'q2');
            $this->assertSame('Q' . $q2->qid . '.NAOK == "x" or Q1912_SQ001.NAOK == "Y"', $q2->relevance);
        } finally {
            $this->deleteSurvey($surveyId);
        }
    }

    /**
     * The code of a multiple choice question doesn't refer to a field by itself, so a field name that looks like it
     * still means the field and is rewritten on group import. Its subquestion codes (Q4411_SQ001) are kept.
     *
     * @return void
     */
    public function testGroupImportRewritesFieldNameThatIsTheCodeOfAMultipleChoiceQuestion(): void
    {
        $content = file_get_contents(self::$dataFolder . '/file_upload/limesurvey_group_472.lsg');
        $content = str_replace(
            "<type><![CDATA[T]]></type>\n    <title><![CDATA[Q01]]></title>",
            "<type><![CDATA[M]]></type>\n    <title><![CDATA[mc4411]]></title>",
            $content,
            $count
        );
        $this->assertSame(1, $count, 'Q01 is in the group file');
        $content = preg_replace(
            '~(<title><!\[CDATA\[Q02\]\]></title>.*?<relevance>)<!\[CDATA\[1\]\]>~s',
            '$1<![CDATA[Q4411.NAOK == "x" or Q4411_SQ001.NAOK == "Y"]]>',
            $content,
            1,
            $count
        );
        $this->assertSame(1, $count, 'The relevance of Q02 is in the group file');
        $content = str_replace('<title><![CDATA[mc4411]]></title>', '<title><![CDATA[Q4411]]></title>', $content);
        $groupFile = self::$tempFolder . '/' . uniqid('import_code_clash_') . '.lsg';
        file_put_contents($groupFile, $content);
        $surveyId = $this->importOtherSurvey(self::$surveysFolder . '/limesurvey_survey_186734.lss');
        try {
            $results = XMLImportGroup($groupFile, $surveyId, false);

            $this->assertArrayNotHasKey('fatalerror', $results);
            $q02 = $this->questionOf($surveyId, 'Q02');
            $this->assertSame('Q' . $q02->qid . '.NAOK == "x" or Q4411_SQ001.NAOK == "Y"', $q02->relevance);
        } finally {
            $this->deleteSurvey($surveyId);
        }
    }

    /**
     * Imports a survey where q1 is coded like the new field name of q2 and q2 refers to its old field name Q5000,
     * as when the import gives q2 an ID that is the number in the code of another question.
     *
     * @return array{0: int, 1: Question} The survey ID and q2
     */
    private function importSurveyWithNewFieldNameClash(): array
    {
        $surveyId = $this->importOtherSurvey(self::$surveysFolder . '/limesurvey_survey_186734.lss');
        $q1 = $this->questionOf($surveyId, 'q1');
        $q2 = $this->questionOf($surveyId, 'q2');
        Question::model()->updateByPk($q1->qid, ['title' => 'Q' . $q2->qid]);
        Question::model()->updateByPk($q2->qid, ['relevance' => 'Q5000.NAOK == "x" or Q5000_Cother.NAOK == "x"']);
        return [$surveyId, $q2];
    }

    /**
     * When the new field name of an imported question is the code of another question, survey import writes the
     * code of the imported question instead of the bare field name, which would refer to the other question.
     *
     * @return void
     */
    public function testSurveyImportWritesTheCodeWhenTheNewFieldNameIsAnotherQuestionCode(): void
    {
        [$surveyId, $q2] = $this->importSurveyWithNewFieldNameClash();
        try {
            replaceImportedSurveyFieldnames($surveyId, ['Q5000' => 'Q' . $q2->qid]);

            $this->assertSame(
                'q2.NAOK == "x" or Q' . $q2->qid . '_Cother.NAOK == "x"',
                Question::model()->findByPk($q2->qid)->relevance
            );
        } finally {
            $this->deleteSurvey($surveyId);
        }
    }

    /**
     * When the new field name of an imported question is the code of another question, group import writes the
     * code of the imported question instead of the bare field name, which would refer to the other question.
     *
     * @return void
     */
    public function testGroupImportWritesTheCodeWhenTheNewFieldNameIsAnotherQuestionCode(): void
    {
        [$surveyId, $q2] = $this->importSurveyWithNewFieldNameClash();
        try {
            replaceImportedGroupFieldnames($surveyId, (int) $q2->gid, [5000 => (int) $q2->qid]);

            $this->assertSame(
                'q2.NAOK == "x" or Q' . $q2->qid . '_Cother.NAOK == "x"',
                Question::model()->findByPk($q2->qid)->relevance
            );
        } finally {
            $this->deleteSurvey($surveyId);
        }
    }
}
