<?php

namespace ls\tests\unit\helpers;

use ls\tests\TestBaseClass;
use LimeSurvey\Helpers\Update\Update_725;

/**
 * Conversion of questions of the legacy Slider type '^' to Multiple numerical input questions with slider layout
 */
class LegacySliderQuestionUpdateTest extends TestBaseClass
{
    /** @var int Group of the test survey that gets the legacy questions */
    private static $groupId;

    /**
     * Import a survey that holds the legacy questions.
     *
     * @return void
     */
    public static function setUpBeforeClass(): void
    {
        parent::setUpBeforeClass();
        \Yii::app()->loadHelper('update.updatedb');
        self::importSurvey(self::$surveysFolder . '/limesurvey_survey_718593_list_with_comment.lss');
        self::$groupId = (int) \Yii::app()->db->createCommand()
            ->select('MIN(gid)')
            ->from('{{groups}}')
            ->where('sid = :sid', [':sid' => self::$surveyId])
            ->queryScalar();
    }

    /**
     * The answers become subquestions with their texts in every language, the attributes become slider attributes.
     *
     * @return void
     */
    public function testConvertsSliderQuestion()
    {
        $qid = $this->createLegacySliderQuestion(
            [
                'A1' => ['sortorder' => 2, 'texts' => ['en' => 'First row', 'de' => 'Erste Zeile']],
                'A2' => ['sortorder' => 1, 'texts' => ['en' => 'Second row', 'de' => 'Zweite Zeile']],
            ],
            ['minimum_value' => '10', 'maximum_value' => '90', 'default_value' => '5', 'answer_width' => '30']
        );
        $otherAnswerCount = $this->countAnswersOfSurvey() - 2;

        $this->runUpdate();

        $question = \Yii::app()->db->createCommand()
            ->select('type, question_theme_name')
            ->from('{{questions}}')
            ->where('qid = :qid', [':qid' => $qid])
            ->queryRow();
        $this->assertSame(['type' => 'K', 'question_theme_name' => 'multiplenumeric'], $question);

        $subquestions = $this->getSubquestions($qid);
        $this->assertSame(['A2', 'A1'], array_column($subquestions, 'title'));
        $this->assertSame(['K', 'K'], array_column($subquestions, 'type'));
        $this->assertSame(
            ['de' => 'Erste Zeile', 'en' => 'First row'],
            $this->getSubquestionTexts((int) $subquestions[1]['qid'])
        );
        $this->assertSame(
            ['de' => 'Zweite Zeile', 'en' => 'Second row'],
            $this->getSubquestionTexts((int) $subquestions[0]['qid'])
        );

        $this->assertSame(0, $this->countAnswers($qid));
        $this->assertSame($otherAnswerCount, $this->countAnswersOfSurvey());
        $this->assertSame(
            [
                'label_input_columns' => '4',
                'slider_accuracy' => '1',
                'slider_default' => '10',
                'slider_default_set' => '1',
                'slider_layout' => '1',
                'slider_max' => '90',
                'slider_min' => '10',
            ],
            $this->getAttributes($qid)
        );
    }

    /**
     * Other questions, including Multiple numerical input questions on another question theme, stay as they are.
     *
     * @return void
     */
    public function testKeepsOtherQuestions()
    {
        $db = \Yii::app()->db;
        $db->createCommand()->insert('{{questions}}', [
            'sid' => self::$surveyId,
            'gid' => self::$groupId,
            'type' => 'K',
            'title' => 'numeric' . random_int(1000, 9999),
            'question_order' => 98,
            'relevance' => '1',
            'question_theme_name' => 'customslider',
        ]);
        $qid = (int) $db->getCommandBuilder()->getLastInsertID('{{questions}}');
        $db->createCommand()->insert(
            '{{question_attributes}}',
            ['qid' => $qid, 'attribute' => 'answer_width', 'value' => '30', 'language' => '']
        );
        $this->createLegacySliderQuestion(['A1' => ['sortorder' => 0, 'texts' => ['en' => 'Row']]], []);

        $this->runUpdate();

        $this->assertSame(
            'customslider',
            $db->createCommand()
                ->select('question_theme_name')
                ->from('{{questions}}')
                ->where('qid = :qid', [':qid' => $qid])
                ->queryScalar()
        );
        $this->assertSame(['answer_width' => '30'], $this->getAttributes($qid));
    }

    /**
     * Missing attributes get the defaults of the old slider.
     *
     * @return void
     */
    public function testUsesOldSliderDefaultsForMissingAttributes()
    {
        $qid = $this->createLegacySliderQuestion(['A1' => ['sortorder' => 0, 'texts' => ['en' => 'Row']]], []);

        $this->runUpdate();

        $this->assertSame(
            [
                'label_input_columns' => '2',
                'slider_accuracy' => '1',
                'slider_default' => '0',
                'slider_default_set' => '1',
                'slider_layout' => '1',
                'slider_max' => '50',
                'slider_min' => '0',
            ],
            $this->getAttributes($qid)
        );
    }

    /**
     * A subquestion left by an earlier run that stopped before the end is completed, not created a second time.
     *
     * @return void
     */
    public function testCompletesSubquestionOfStoppedRun()
    {
        $qid = $this->createLegacySliderQuestion(
            ['A1' => ['sortorder' => 0, 'texts' => ['en' => 'Row', 'de' => 'Zeile']]],
            ['minimum_value' => '1']
        );
        $db = \Yii::app()->db;
        $db->createCommand()->insert('{{questions}}', [
            'parent_qid' => $qid,
            'sid' => self::$surveyId,
            'gid' => self::$groupId,
            'type' => 'K',
            'title' => 'A1',
            'question_order' => 0,
            'relevance' => '1',
        ]);
        $subquestionId = (int) $db->getCommandBuilder()->getLastInsertID('{{questions}}');
        $db->createCommand()->insert(
            '{{question_l10ns}}',
            ['qid' => $subquestionId, 'question' => 'Row', 'help' => '', 'language' => 'en']
        );
        $db->createCommand()->insert(
            '{{question_attributes}}',
            ['qid' => $qid, 'attribute' => 'slider_min', 'value' => '1', 'language' => '']
        );

        $this->runUpdate();

        $this->assertSame([$subquestionId], array_map('intval', array_column($this->getSubquestions($qid), 'qid')));
        $this->assertSame(['de' => 'Zeile', 'en' => 'Row'], $this->getSubquestionTexts($subquestionId));
        $this->assertSame('1', $this->getAttributes($qid)['slider_min']);
    }

    /**
     * @dataProvider sliderAttributesProvider
     * @param array<string, string|null> $legacyValues
     * @param array<string, string> $expected Subset of the expected attributes
     * @return void
     */
    public function testGetSliderAttributes(array $legacyValues, array $expected)
    {
        $attributes = Update_725::getSliderAttributes($legacyValues);
        $this->assertSame($expected, array_intersect_key($attributes, $expected));
    }

    /**
     * @return array<string, array{0: array<string, string|null>, 1: array<string, string>}>
     */
    public static function sliderAttributesProvider(): array
    {
        return [
            'empty and invalid values use the defaults' => [
                ['minimum_value' => '', 'maximum_value' => 'abc', 'default_value' => null, 'answer_width' => ' '],
                ['slider_min' => '0', 'slider_max' => '50', 'slider_default' => '0', 'label_input_columns' => '2'],
            ],
            'values are trimmed and cut to integers' => [
                ['minimum_value' => ' -20 ', 'maximum_value' => '20.9', 'default_value' => '-5.5'],
                ['slider_min' => '-20', 'slider_max' => '20', 'slider_default' => '-5'],
            ],
            'default above the maximum' => [
                ['minimum_value' => '0', 'maximum_value' => '10', 'default_value' => '15'],
                ['slider_default' => '10'],
            ],
            'default is kept when the minimum is above the maximum' => [
                ['minimum_value' => '10', 'maximum_value' => '0', 'default_value' => '15'],
                ['slider_default' => '15'],
            ],
            'answer width keeps at least one column on both sides' => [
                ['answer_width' => '100'],
                ['label_input_columns' => '11'],
            ],
            'small answer width' => [
                ['answer_width' => '1'],
                ['label_input_columns' => '1'],
            ],
        ];
    }

    /**
     * Inserts a question of the legacy Slider type into the test survey, as the database updates left it.
     *
     * @param array<string, array{sortorder: int, texts: array<string, string>}> $answers Indexed by answer code
     * @param array<string, string> $attributes Legacy attributes, indexed by name
     * @return int Question ID
     */
    private function createLegacySliderQuestion(array $answers, array $attributes): int
    {
        $db = \Yii::app()->db;
        $db->createCommand()->insert('{{questions}}', [
            'sid' => self::$surveyId,
            'gid' => self::$groupId,
            'type' => Update_725::LEGACY_TYPE,
            'title' => 'slider' . random_int(1000, 9999),
            'question_order' => 99,
            'relevance' => '1',
        ]);
        $qid = (int) $db->getCommandBuilder()->getLastInsertID('{{questions}}');
        $db->createCommand()->insert(
            '{{question_l10ns}}',
            ['qid' => $qid, 'question' => 'Legacy slider', 'help' => '', 'language' => 'en']
        );
        foreach ($answers as $code => $answer) {
            $db->createCommand()->insert(
                '{{answers}}',
                ['qid' => $qid, 'code' => $code, 'sortorder' => $answer['sortorder'], 'scale_id' => 0]
            );
            $aid = (int) $db->getCommandBuilder()->getLastInsertID('{{answers}}');
            foreach ($answer['texts'] as $language => $text) {
                $db->createCommand()->insert(
                    '{{answer_l10ns}}',
                    ['aid' => $aid, 'answer' => $text, 'language' => $language]
                );
            }
        }
        foreach ($attributes as $attribute => $value) {
            $db->createCommand()->insert(
                '{{question_attributes}}',
                ['qid' => $qid, 'attribute' => $attribute, 'value' => $value, 'language' => '']
            );
        }
        return $qid;
    }

    /**
     * Runs the up() method of the update inside a transaction, as DatabaseUpdateBase::safeUp() does.
     *
     * @return void
     */
    private function runUpdate(): void
    {
        $db = \Yii::app()->db;
        $transaction = $db->beginTransaction();
        (new Update_725($db, ''))->up();
        $transaction->commit();
    }

    /**
     * @param int $qid
     * @return array<int, array<string, mixed>> Subquestions in question order
     */
    private function getSubquestions(int $qid): array
    {
        return \Yii::app()->db->createCommand()
            ->select('qid, title, type')
            ->from('{{questions}}')
            ->where('parent_qid = :qid', [':qid' => $qid])
            ->order('question_order')
            ->queryAll();
    }

    /**
     * @param int $qid
     * @return array<string, string> Question texts, indexed by language
     */
    private function getSubquestionTexts(int $qid): array
    {
        $rows = \Yii::app()->db->createCommand()
            ->select('language, question')
            ->from('{{question_l10ns}}')
            ->where('qid = :qid', [':qid' => $qid])
            ->order('language')
            ->queryAll();
        return array_column($rows, 'question', 'language');
    }

    /**
     * @param int $qid
     * @return array<string, string> Attribute values, indexed by attribute name
     */
    private function getAttributes(int $qid): array
    {
        $rows = \Yii::app()->db->createCommand()
            ->select('attribute, value')
            ->from('{{question_attributes}}')
            ->where('qid = :qid', [':qid' => $qid])
            ->order('attribute')
            ->queryAll();
        return array_column($rows, 'value', 'attribute');
    }

    /**
     * @param int $qid
     * @return int Number of answers and answer texts of the question
     */
    private function countAnswers(int $qid): int
    {
        $db = \Yii::app()->db;
        $answers = (int) $db->createCommand()
            ->select('COUNT(*)')
            ->from('{{answers}}')
            ->where('qid = :qid', [':qid' => $qid])
            ->queryScalar();
        $texts = (int) $db->createCommand()
            ->select('COUNT(*)')
            ->from('{{answer_l10ns}} al')
            ->join('{{answers}} a', 'a.aid = al.aid')
            ->where('a.qid = :qid', [':qid' => $qid])
            ->queryScalar();
        return $answers + $texts;
    }

    /**
     * @return int Number of answers of all questions of the test survey
     */
    private function countAnswersOfSurvey(): int
    {
        return (int) \Yii::app()->db->createCommand()
            ->select('COUNT(*)')
            ->from('{{answers}} a')
            ->join('{{questions}} q', 'q.qid = a.qid')
            ->where('q.sid = :sid', [':sid' => self::$surveyId])
            ->queryScalar();
    }
}
