<?php

namespace ls\tests\unit\helpers;

use Answer;
use Exception;
use ls\tests\DummyController;
use ls\tests\TestBaseClass;
use LimeExpressionManager;
use Question;
use Survey;
use Yii;
use ZipArchive;

/**
 * Tests that the survey logic file encodes question, subquestion and answer codes.
 */
class SurveyLogicFileEncodedCodesTest extends TestBaseClass
{
    /** @var string Question and subquestion code with special characters */
    private static $specialCode = 'A<b>"x"</b>&';

    /** @var string Answer code with special characters (answer codes are limited to 5 characters) */
    private static $specialAnswerCode = '<b>';

    /**
     * Imports a survey archive with codes that contain special characters.
     *
     * @return void
     */
    public static function setUpBeforeClass(): void
    {
        parent::setUpBeforeClass();

        Yii::import('application.helpers.common_helper', true);
        Yii::import('application.helpers.expressions.em_manager_helper', true);
        Yii::import('application.helpers.admin.import_helper', true);
        Yii::app()->setController(new DummyController('dummyid'));
        Yii::app()->session['loginID'] = 1;

        $xml = file_get_contents(self::$surveysFolder . '/limesurvey_survey_208421_list_array_filter_logic_file.lss');
        $encodedCode = htmlspecialchars(self::$specialCode, ENT_QUOTES);
        $replacements = [
            // First subquestion of Q1
            '<qid>201</qid><parent_qid>101</parent_qid><sid>208421</sid><gid>1</gid><type>M</type><title>A1</title>'
                => '<qid>201</qid><parent_qid>101</parent_qid><sid>208421</sid><gid>1</gid><type>M</type><title>' . $encodedCode . '</title>',
            // Question Q3
            '<type>L</type><title>Q3</title>' => '<type>L</type><title>' . $encodedCode . '</title>',
        ];
        foreach ($replacements as $search => $replace) {
            self::assertSame(1, substr_count($xml, $search), "Fixture part not found: $search");
            $xml = str_replace($search, $replace, $xml);
        }
        // Use its own survey ID: Other tests import the same file, and subquestions are cached by survey ID
        $xml = str_replace('208421', '920986', $xml);

        // Import it as a survey archive (.lsa), which keeps invalid question codes
        $archivePath = tempnam(Yii::app()->getConfig('tempdir'), 'lsa') . '.lsa';
        $zip = new ZipArchive();
        $zip->open($archivePath, ZipArchive::CREATE | ZipArchive::OVERWRITE);
        $zip->addFromString('survey_archive_920986.lss', $xml);
        $zip->close();
        Survey::model()->resetCache();
        try {
            $result = importSurveyFile($archivePath, false);
        } finally {
            unlink($archivePath);
        }
        if (empty($result['newsid'])) {
            throw new Exception('Could not import survey archive: ' . ($result['error'] ?? ''));
        }
        Survey::model()->resetCache();
        self::$surveyId = $result['newsid'];
        self::$testSurvey = Survey::model()->findByPk(self::$surveyId);

        // The import drops answer options with such codes, so set one directly in the database like in legacy surveys
        $list = Question::model()->find([
            'condition' => 'parent_qid = 0 AND sid = :sid AND title = :title',
            'params'    => [':sid' => self::$surveyId, ':title' => self::$specialCode],
        ]);
        Answer::model()->updateAll(
            ['code' => self::$specialAnswerCode],
            'qid = :qid AND code = :code',
            [':qid' => $list->qid, ':code' => 'A1']
        );
    }

    /**
     * Question, subquestion and answer codes must be shown as text, not as HTML.
     *
     * @return void
     */
    public function testCodesAreEncoded()
    {
        SetSurveyLanguage(self::$surveyId, '');
        killSurveySession(self::$surveyId);

        $result = LimeExpressionManager::ShowSurveyLogicFile(
            self::$surveyId,
            null,
            null,
            LEM_DEBUG_VALIDATION_SUMMARY + LEM_DEBUG_VALIDATION_DETAIL + LEM_PRETTY_PRINT_ALL_SYNTAX
        );
        $html = $result['html'];

        $this->assertStringNotContainsString('<b>"x"</b>', $html);
        $this->assertStringNotContainsString('<b><b></b>', $html);
        // Subquestion row
        $this->assertStringContainsString('<td><b>Q1_A&lt;b&gt;&quot;x&quot;&lt;/b&gt;&amp;</b></td>', $html);
        // Question row
        $this->assertMatchesRegularExpression('/<td><b>A&lt;b&gt;&quot;x&quot;&lt;\/b&gt;&amp;<\/b><br\/>/', $html);
        // Answer row
        $this->assertStringContainsString('<td><b>&lt;b&gt;</b></td>', $html);
    }
}
