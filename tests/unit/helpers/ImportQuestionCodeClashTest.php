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
}
