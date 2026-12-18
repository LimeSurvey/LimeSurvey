<?php

namespace ls\tests;

use LimeSurvey\Models\Services\QuestionTypeRegistry;

/**
 * Conditions on a question of a type added by a plugin are converted to relevance like conditions on the core
 * type that stores its answers the same way: The test plugin adds 'registry_test_text', which stores its answers
 * like short free text.
 */
class PluginQuestionTypeConditionsTest extends TestBaseClass
{
    /** @var string the question type code of the test plugin */
    private const TYPE = 'registry_test_text';

    /** @var int the survey ID of the imported fixture: Not the one of the other tests that import it */
    private const SURVEY_ID = 731908;

    /** @var \PluginBase the test plugin */
    private static $plugin;

    /** @var \Question the short free text question the condition depends on */
    private static $sourceQuestion;

    /** @var int the ID of the question with the condition */
    private static $qid;

    /**
     * Subscribe the test plugin, import the survey and add a condition on the short free text question: The
     * list question is shown if the answer to the short free text question is "yes".
     *
     * @return void
     */
    public static function setUpBeforeClass(): void
    {
        parent::setUpBeforeClass();

        $_POST = [];
        $_SESSION = [];

        self::$plugin = self::createTestPlugin();
        \Yii::app()->getPluginManager()->subscribe(self::$plugin, QuestionTypeRegistry::EVENT, 'listQuestionTypes');

        self::importSurvey(
            self::$surveysFolder . '/limesurvey_survey_731906_question_type_registry.lss',
            1,
            self::SURVEY_ID
        );
        self::$sourceQuestion = \Question::model()->findByAttributes(
            ['sid' => self::$surveyId, 'parent_qid' => 0, 'title' => 'ShortText']
        );
        $listQuestion = \Question::model()->findByAttributes(
            ['sid' => self::$surveyId, 'parent_qid' => 0, 'title' => 'ListRadio']
        );
        self::$qid = (int) $listQuestion->qid;
        \Yii::app()->db->createCommand()->insert(\Condition::model()->tableName(), [
            'qid'        => self::$qid,
            'cqid'       => self::$sourceQuestion->qid,
            'cfieldname' => self::$surveyId . 'X' . self::$sourceQuestion->gid . 'X' . self::$sourceQuestion->qid,
            'method'     => '==',
            'value'      => 'yes',
            'scenario'   => 1,
        ]);
    }

    /**
     * Delete the condition and the survey, then remove the test plugin.
     *
     * @return void
     */
    public static function tearDownAfterClass(): void
    {
        \Condition::model()->deleteAllByAttributes(['qid' => self::$qid]);
        parent::tearDownAfterClass();
        \Yii::app()->getPluginManager()->unsubscribe(self::$plugin, QuestionTypeRegistry::EVENT);
    }

    /**
     * Reset request and session data.
     *
     * @return void
     */
    public function tearDown(): void
    {
        $_POST = [];
        $_SESSION = [];
        parent::tearDown();
    }

    /**
     * The condition "answer is yes" becomes the same relevance as on a short free text question: a comparison of
     * the answer with the text.
     *
     * @return void
     */
    public function testConditionIsConvertedLikeOnTheStorageType(): void
    {
        $coreRelevance = \LimeExpressionManager::ConvertConditionsToRelevance(self::$surveyId, self::$qid);

        $this->setSourceQuestionType(self::TYPE);
        try {
            $pluginRelevance = \LimeExpressionManager::ConvertConditionsToRelevance(self::$surveyId, self::$qid);
        } finally {
            $this->setSourceQuestionType(\Question::QT_S_SHORT_FREE_TEXT);
        }

        $this->assertIsArray($coreRelevance);
        $sourceField = self::$surveyId . 'X' . self::$sourceQuestion->gid . 'X' . self::$sourceQuestion->qid;
        $this->assertStringContainsString($sourceField . '.NAOK == "yes"', $coreRelevance[self::$qid]);
        $this->assertSame($coreRelevance, $pluginRelevance);
    }

    /**
     * Change the type of the short free text question in the database, without the side effects of saving the
     * model (question theme, attributes).
     *
     * @param string $type the new question type
     * @return void
     */
    private function setSourceQuestionType(string $type): void
    {
        \Question::model()->updateByPk(self::$sourceQuestion->qid, ['type' => $type]);
        // The field map is cached in the session
        $_SESSION = [];
    }

    /**
     * Create the test plugin: It adds the test type, implemented by the short free text classes.
     *
     * @return \PluginBase the test plugin
     */
    private static function createTestPlugin(): \PluginBase
    {
        $plugin = new class (\Yii::app()->getPluginManager(), null) extends \PluginBase {
            /** @var string the code of the test type */
            public $questionType;

            /**
             * Nothing to initialize: The test subscribes the plugin itself.
             *
             * @return void
             */
            public function init()
            {
            }

            /**
             * Add the test question type.
             *
             * @return void
             */
            public function listQuestionTypes()
            {
                $this->getEvent()->append('questionTypes', [
                    $this->questionType => [
                        'description' => 'Demo short text',
                        'group'       => 'Text questions',
                        'import'      => 'questiontypes.ShortFreeText.*',
                        'renderer'    => 'RenderShortFreeText',
                        'dataSet'     => 'DataSetShortFreeText',
                        'storesLike'  => \Question::QT_S_SHORT_FREE_TEXT,
                    ],
                ]);
            }
        };
        $plugin->questionType = self::TYPE;
        return $plugin;
    }
}
