<?php

namespace ls\tests\unit\services;

use InvalidArgumentException;
use LimeSurvey\Api\Command\Request\Request;
use LimeSurvey\DI;
use LimeSurvey\Libraries\Api\Command\V1\SurveyResponsesExport;
use LimeSurvey\Models\Services\Exception\PermissionDeniedException;
use LimeSurvey\Models\Services\ExportSurveyResultsService;
use ls\tests\TestBaseClass;
use SurveyActivator;
use SurveyDynamic;
use Token;
use Yii;

/**
 * The response export of the new editor adds the selected participant fields after the questions.
 *
 * @group services
 */
class ExportParticipantFieldsTest extends TestBaseClass
{
    /**
     * Imports a survey, adds a participant table with a custom attribute, activates it
     * and adds a response of a participant and one without participant.
     *
     * @return void
     */
    public static function setUpBeforeClass(): void
    {
        parent::setUpBeforeClass();
        \Yii::app()->session['loginID'] = 1;

        // Own survey ID: models like SurveyDynamic are cached per survey ID for the whole PHP process
        self::importSurvey(self::$surveysFolder . '/limesurvey_survey_917744.lss', 1, 191041);
        self::$testSurvey->attributedescriptions = json_encode([
            'attribute_1' => ['description' => 'Department', 'mandatory' => 'N', 'encrypted' => 'Y', 'show_register' => 'N', 'cpdbmap' => ''],
        ]);
        self::$testSurvey->save();
        Token::createTable(self::$surveyId);
        (new SurveyActivator(self::$testSurvey))->activate();
        Yii::app()->db->schema->refresh();

        $participant = Token::create(self::$surveyId);
        $participant->firstname = 'Ana';
        $participant->lastname = 'Smith';
        $participant->email = 'ana@example.com';
        $participant->attribute_1 = 'Sales';
        $participant->token = 'tokexport';
        $participant->encryptSave(false);

        $textQuestion = \Question::model()->findByAttributes(['sid' => self::$surveyId, 'title' => 'dummy']);
        $textFieldName = 'Q' . $textQuestion->qid;
        $now = date('Y-m-d H:i:s');
        foreach (['tokexport' => 'With participant', 'unknown' => 'Without participant'] as $token => $text) {
            SurveyDynamic::model(self::$surveyId)->insertRecords([
                'startlanguage' => 'en',
                'startdate' => $now,
                'datestamp' => $now,
                'submitdate' => $now,
                'token' => $token,
                $textFieldName => $text,
            ]);
        }
    }

    /**
     * The selected participant fields are the last columns, decrypted, in the selected order.
     *
     * @return void
     */
    public function testCsvExportContainsSelectedParticipantFields()
    {
        $rows = $this->exportCsv(['lastname', 'attribute_1', 'email']);

        $this->assertSame(['Last name', 'Department', 'Email address'], array_slice($rows[0], -3));
        $this->assertNotContains('First name', $rows[0]);
        $this->assertSame(['Smith', 'Sales', 'ana@example.com'], array_slice($rows[1], -3));
        $this->assertSame(['', '', ''], array_slice($rows[2], -3));
    }

    /**
     * Without selected participant fields, the export has no participant columns.
     *
     * @return void
     */
    public function testCsvExportWithoutParticipantFields()
    {
        $rows = $this->exportCsv([]);

        $this->assertNotContains('Last name', $rows[0]);
        $this->assertNotContains('Department', $rows[0]);
        $this->assertNotContains('Smith', $rows[1]);
    }

    /**
     * The export request accepts the core name and email fields and custom attributes, without duplicates.
     *
     * @return void
     */
    public function testRequestAcceptsParticipantFields()
    {
        $this->assertSame(
            ['email', 'attribute_1'],
            $this->getRequestedParticipantFields(['tokens'], ['email', 'attribute_1', 'email'])
        );
    }

    /**
     * Without requested participant fields, the participant permission isn't needed.
     *
     * @return void
     */
    public function testRequestWithoutParticipantFieldsNeedsNoPermission()
    {
        $this->assertSame([], $this->getRequestedParticipantFields([], []));
    }

    /**
     * Participant fields can only be exported by users who may read the participants.
     *
     * @return void
     */
    public function testRequestRefusesParticipantFieldsWithoutPermission()
    {
        $this->expectException(PermissionDeniedException::class);
        $this->getRequestedParticipantFields([], ['firstname']);
    }

    /**
     * Other participant table columns, like the access code, can't be requested.
     *
     * @return void
     */
    public function testRequestRefusesOtherParticipantColumns()
    {
        $this->expectException(InvalidArgumentException::class);
        $this->getRequestedParticipantFields(['tokens'], ['token']);
    }

    /**
     * An anonymized survey has no participant data to export.
     *
     * @return void
     */
    public function testRequestRefusesParticipantFieldsOfAnonymizedSurvey()
    {
        $survey = clone self::$testSurvey;
        $survey->anonymized = 'Y';

        $this->expectException(InvalidArgumentException::class);
        $this->getRequestedParticipantFields(['tokens'], ['firstname'], $survey);
    }

    /**
     * Reads the participant fields of an export request like the export command does.
     *
     * @param string[] $granted The survey permissions the user has
     * @param mixed $participantFields The requested participant fields
     * @param \Survey|null $survey The exported survey, the test survey by default
     * @return string[] The validated participant fields
     */
    private function getRequestedParticipantFields(array $granted, $participantFields, ?\Survey $survey = null): array
    {
        $permission = $this->createMock(\Permission::class);
        $permission->method('hasSurveyPermission')->willReturnCallback(
            static fn(int $surveyId, string $name): bool => in_array($name, $granted, true)
        );

        $command = new class ($permission, $survey ?? self::$testSurvey) extends SurveyResponsesExport {
            /**
             * Sets only what reading the participant fields needs.
             *
             * @param \Permission $permission Permission helper
             * @param \Survey $survey The exported survey
             */
            public function __construct(\Permission $permission, \Survey $survey)
            {
                $this->permission = $permission;
                $this->surveyModel = $survey;
            }

            /**
             * Exposes the protected participant field validation.
             *
             * @param Request $request The export request
             * @return string[] The validated participant fields
             */
            public function readParticipantFields(Request $request): array
            {
                return $this->getParticipantFields($request);
            }
        };

        return $command->readParticipantFields(new Request(['participantFields' => $participantFields]));
    }

    /**
     * Exports the test survey's responses as CSV.
     *
     * @param string[] $participantFields The participant fields to add
     * @return array[] The CSV rows, the headings first
     */
    private function exportCsv(array $participantFields): array
    {
        /** @var ExportSurveyResultsService $service */
        $service = DI::getContainer()->get(ExportSurveyResultsService::class);
        $result = $service
            ->setLanguage('en')
            ->setParticipantFields($participantFields)
            ->exportResponses(self::$surveyId, 'csv');

        $csv = preg_replace('/^\xEF\xBB\xBF/', '', $result['content']);
        return array_map(function ($line) {
            return str_getcsv($line, ',', '"', '\\');
        }, array_values(array_filter(explode("\r\n", $csv))));
    }
}
