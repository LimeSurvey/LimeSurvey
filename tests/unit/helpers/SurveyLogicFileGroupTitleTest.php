<?php

namespace ls\tests\unit\helpers;

use LimeExpressionManager;
use ls\tests\DummyController;
use ls\tests\TestBaseClass;
use QuestionGroup;
use QuestionGroupL10n;
use Survey;
use Yii;

/**
 * Tests that the survey logic file highlights and checks the expressions in group titles.
 */
class SurveyLogicFileGroupTitleTest extends TestBaseClass
{
    /** @var int The ID of the first question group */
    private static $gid;

    /** @var string The text shown for a group with an error */
    private static $errorText = 'This group has at least 1 error.';

    /**
     * Imports a survey without expression errors.
     *
     * @return void
     */
    public static function setUpBeforeClass(): void
    {
        parent::setUpBeforeClass();
        Yii::import('application.helpers.common_helper', true);
        Yii::import('application.helpers.expressions.em_manager_helper', true);
        Yii::app()->setController(new DummyController('dummyid'));
        Yii::app()->session['loginID'] = 1;
        // Use its own survey ID: Other tests import the same file, and subquestions are cached by survey ID
        self::importSurvey(self::$surveysFolder . '/limesurvey_survey_208421_list_array_filter_logic_file.lss', 1, 920329);
        self::$gid = QuestionGroup::model()->findByAttributes(
            ['sid' => self::$surveyId],
            ['order' => 'group_order']
        )->gid;
    }

    /**
     * Titles without errors, and a part of the HTML they are shown with.
     *
     * @return array<string, string[]> The title and the expected HTML
     */
    public function validTitleProvider(): array
    {
        return [
            'no expression' => ['My first group', '<b>My first group</b>'],
            'special characters' => ['Food & "drinks"', '<b>Food &amp; "drinks"</b>'],
            'tags' => ['About <strong>you</strong>', '<b>About you</b>'],
            'function' => ['Hi {if(1 == 1, "a", "b")}', 'class="em-function">if</span>'],
            'comparison without spaces' => ['Hi {if(1<2, "a", "b")}', 'class="em-function">if</span>'],
            'question code' => ['Hi {Q3}', '>Q3</a>'],
            'group ID' => ['Group {GID}', '>GID</span>'],
            'survey name' => ['{SURVEYNAME}', '>SURVEYNAME</span>'],
        ];
    }

    /**
     * Expressions in a title are highlighted, and a correct title isn't reported as an error.
     *
     * @dataProvider validTitleProvider
     * @param string $title The group title
     * @param string $expected The expected part of the HTML
     * @return void
     */
    public function testValidTitle($title, $expected)
    {
        $html = $this->getGroupTitleCell($title);

        $this->assertStringContainsString($expected, $html);
        $this->assertStringNotContainsString(self::$errorText, $html);
        $this->assertStringNotContainsString('em-haveerror', $html);
    }

    /**
     * An error in a title is highlighted and reported for the group.
     *
     * @return void
     */
    public function testTitleWithErrorIsReported()
    {
        $html = $this->getGroupTitleCell('Hi {nosuchcode}');

        $this->assertStringContainsString('class="em-var-error">nosuchcode</span>', $html);
        $this->assertStringContainsString(self::$errorText, $html);
    }

    /**
     * Changes the title of the first group and returns its cell in the survey logic file.
     *
     * @param string $title The group title
     * @return string The HTML of the cell
     */
    private function getGroupTitleCell($title)
    {
        QuestionGroupL10n::model()->updateAll(['group_name' => $title], 'gid = :gid', [':gid' => self::$gid]);
        // The survey model keeps its groups
        Survey::model()->resetCache();
        SetSurveyLanguage(self::$surveyId, '');
        killSurveySession(self::$surveyId);
        LimeExpressionManager::SetDirtyFlag();
        $result = LimeExpressionManager::ShowSurveyLogicFile(
            self::$surveyId,
            null,
            null,
            LEM_DEBUG_VALIDATION_SUMMARY + LEM_DEBUG_VALIDATION_DETAIL + LEM_PRETTY_PRINT_ALL_SYNTAX
        );
        $this->assertSame(
            1,
            preg_match("~<td class='[^']*'>G-0</td>(<td>.*?</td>)~s", $result['html'], $match),
            'Group row not found'
        );
        return $match[1];
    }
}
