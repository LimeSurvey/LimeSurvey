<?php

namespace ls\tests\unit\models;

use ls\tests\TestBaseClass;
use SurveyActivator;
use SurveyDao;
use SurveyDynamic;
use Token;
use Yii;

/**
 * Tests that participant columns with invalid names, created by crafted imports before #20978
 * was fixed, are left out of the queries of the response export and the single response view.
 */
class InvalidParticipantColumnNamesTest extends TestBaseClass
{
    /** @var string Participant column with a name that is not a plain identifier */
    private const INVALID_COLUMN = 'attribute_9 (x)';

    /** @var int Id of the test response */
    private static $responseId;

    /**
     * Imports a survey, adds a participant table with an invalid column, activates it and adds a response.
     *
     * @return void
     */
    public static function setUpBeforeClass(): void
    {
        parent::setUpBeforeClass();
        Yii::import('application.helpers.admin.export.*', true);
        Yii::app()->loadHelper('update.updatedb');

        // Own survey ID: models like SurveyDynamic are cached per survey ID for the whole PHP process
        self::importSurvey(self::$surveysFolder . '/limesurvey_survey_917744.lss', 1, 191041);
        Token::createTable(self::$surveyId);
        addColumn(self::$testSurvey->tokensTableName, self::INVALID_COLUMN, 'string');
        (new SurveyActivator(self::$testSurvey))->activate();
        Yii::app()->db->schema->refresh();

        $participant = Token::create(self::$surveyId);
        $participant->firstname = 'Ana';
        $participant->token = 'tok20978';
        $participant->save();
        self::$responseId = SurveyDynamic::model(self::$surveyId)->insertRecords([
            'startlanguage' => 'en',
            'startdate' => date('Y-m-d H:i:s'),
            'datestamp' => date('Y-m-d H:i:s'),
            'token' => 'tok20978',
        ]);
    }

    /**
     * Only column names made of letters, digits and underscores are kept.
     *
     * @return void
     */
    public function testFilterPlainColumnNames()
    {
        $this->assertSame(
            [0 => 'tid', 1 => 'attribute_1', 3 => '191041X1X2'],
            filterPlainColumnNames(['tid', 'attribute_1', self::INVALID_COLUMN, '191041X1X2', "attribute_2\n", 'attribute-3'])
        );
    }

    /**
     * The response export adds the participant values without the invalid column, with and without a field selection.
     *
     * @return void
     */
    public function testExportLeavesOutInvalidParticipantColumn()
    {
        $dao = new SurveyDao();
        $survey = $dao->loadSurveyById(self::$surveyId, 'en');
        $responses = [['id' => (int) self::$responseId, 'token' => 'tok20978']];

        $rows = $dao->addJoinedResults($survey, $responses, []);
        $this->assertSame('Ana', $rows[0]['firstname']);
        $this->assertArrayNotHasKey(self::INVALID_COLUMN, $rows[0]);

        $rows = $dao->addJoinedResults($survey, $responses, ['firstname', self::INVALID_COLUMN]);
        $this->assertSame(['id', 'token', 'firstname'], array_keys($rows[0]));
    }

    /**
     * The participant list can't be sorted by the invalid column, and sorting by its name still lists the participants.
     *
     * @return void
     */
    public function testParticipantListLeavesOutInvalidColumn()
    {
        // A new model without filter values: the shared static model may keep values of other tests
        \TokenDynamic::model(self::$surveyId);
        $model = new \TokenDynamic(self::$surveyId);
        $model->unsetAttributes();
        $this->assertArrayNotHasKey(self::INVALID_COLUMN, $model->getCustom_attributes());

        $_GET['sort'] = self::INVALID_COLUMN;
        $_GET['TokenDynamic_sort'] = self::INVALID_COLUMN;
        try {
            $dataProvider = $model->search();
            $this->assertArrayNotHasKey(self::INVALID_COLUMN, $dataProvider->getSort()->attributes);
            $this->assertCount(1, $dataProvider->getData());
        } finally {
            unset($_GET['sort'], $_GET['TokenDynamic_sort']);
        }
    }

    /**
     * The single response view loads the response with its participant, without the invalid column.
     *
     * @return void
     */
    public function testResponseViewLeavesOutInvalidParticipantColumn()
    {
        $model = SurveyDynamic::model(self::$surveyId);
        try {
            $criteria = $model->addTokenCriteria(new \CDbCriteria());
            $criteria->addCondition('id = ' . (int) self::$responseId);
            $this->assertNotContains(self::INVALID_COLUMN, $criteria->select);

            $response = SurveyDynamic::model(self::$surveyId)->find($criteria);
            $this->assertNotNull($response);
            $this->assertSame('Ana', $response->tokens->decrypt()->firstname);
        } finally {
            // The shared static model keeps the loaded survey relation, even for the survey of the next test
            unset($model->survey);
        }
    }
}
