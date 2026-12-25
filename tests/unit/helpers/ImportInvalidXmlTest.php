<?php

namespace ls\tests\unit\helpers;

use ls\tests\TestBaseClass;

/**
 * Imports of damaged or incomplete XML files report an import error or warning.
 */
class ImportInvalidXmlTest extends TestBaseClass
{
    /** @var string Non-well-formed XML body appended after the document type */
    private const BROKEN_XML_TAIL = "\n <DBVersion>1</DBVersion>\n <oops>\n</document>\n";

    /** @var string[] Temporary files created by a test */
    private $tempFiles = [];

    /** @var int[] Surveys imported by a test */
    private $importedSurveyIds = [];

    /**
     * Loads the import helper.
     *
     * @return void
     */
    public static function setUpBeforeClass(): void
    {
        parent::setUpBeforeClass();
        \Yii::app()->loadHelper('admin.import');
    }

    /**
     * Removes the temporary files and surveys created by the test.
     *
     * @return void
     */
    protected function tearDown(): void
    {
        \Yii::app()->session['loginID'] = 1;
        foreach ($this->importedSurveyIds as $surveyId) {
            $survey = \Survey::model()->findByPk($surveyId);
            if ($survey) {
                $this->assertTrue($survey->delete());
            }
        }
        $this->importedSurveyIds = [];
        // Both archives import survey 368399: Forget the deleted survey's tables
        \Yii::app()->db->schema->refresh();
        foreach ($this->tempFiles as $tempFile) {
            if (is_file($tempFile)) {
                unlink($tempFile);
            }
        }
        $this->tempFiles = [];
        parent::tearDown();
    }

    /**
     * A non-well-formed label set file returns an import error.
     *
     * @return void
     */
    public function testNonWellFormedLabelSetFileReturnsError(): void
    {
        $file = $this->createTempFile('lsl', "<?xml version=\"1.0\" encoding=\"UTF-8\"?>\n<document>\n <LimeSurveyDocType>Label set</LimeSurveyDocType>" . self::BROKEN_XML_TAIL);

        $result = XMLImportLabelsets($file, ['checkforduplicates' => 'off']);

        $this->assertSame('This is not a valid LimeSurvey label set structure XML file.', $result['fatalerror']);
    }

    /**
     * A survey archive with a non-well-formed participant file imports the survey and reports the participant file as a warning.
     *
     * @return void
     */
    public function testArchiveWithNonWellFormedParticipantFileImportsSurvey(): void
    {
        $archive = $this->createArchive(
            ['survey_368399_tokens.lst' => "<?xml version=\"1.0\" encoding=\"UTF-8\"?>\n<document>\n <LimeSurveyDocType>Tokens</LimeSurveyDocType>" . self::BROKEN_XML_TAIL],
            false
        );

        $result = importSurveyFile($archive, false);
        $this->assertNotEmpty($result['newsid']);
        $this->deleteSurveyAfterTest($result['newsid']);

        $this->assertArrayNotHasKey('error', $result);
        $this->assertContains('This is not a valid participant data XML file.', $result['importwarnings']);
    }

    /**
     * A survey archive with a non-well-formed timings file imports the survey and reports the timings file as a warning.
     *
     * @return void
     */
    public function testArchiveWithNonWellFormedTimingsFileImportsSurvey(): void
    {
        $archive = $this->createArchive(
            ['survey_368399_timings.lsi' => "<?xml version=\"1.0\" encoding=\"UTF-8\"?>\n<document>\n <LimeSurveyDocType>Timings</LimeSurveyDocType>" . self::BROKEN_XML_TAIL],
            true
        );

        $result = importSurveyFile($archive, false);
        $this->assertNotEmpty($result['newsid']);
        $this->deleteSurveyAfterTest($result['newsid']);

        $this->assertArrayNotHasKey('error', $result);
        $this->assertContains('This is not a valid timings data XML file.', $result['importwarnings']);
    }

    /**
     * A survey archive with a non-well-formed response file imports the survey and reports the response file as a warning.
     *
     * @return void
     */
    public function testArchiveWithNonWellFormedResponseFileImportsSurvey(): void
    {
        $archive = $this->createArchive(
            ['survey_368399_responses.lsr' => "<?xml version=\"1.0\" encoding=\"UTF-8\"?>\n<document>\n <LimeSurveyDocType>Responses</LimeSurveyDocType>" . self::BROKEN_XML_TAIL],
            false
        );

        $result = importSurveyFile($archive, false);
        $this->assertNotEmpty($result['newsid']);
        $this->deleteSurveyAfterTest($result['newsid']);

        $this->assertArrayNotHasKey('error', $result);
        $this->assertContains('This is not a valid response data XML file.', $result['importwarnings']);
    }

    /**
     * A survey archive whose response file has another document type imports the survey and reports the response file as a warning.
     *
     * @return void
     */
    public function testArchiveWithWrongResponseFileTypeImportsSurvey(): void
    {
        $archive = $this->createArchive(
            ['survey_368399_responses.lsr' => "<?xml version=\"1.0\" encoding=\"UTF-8\"?>\n<document>\n <LimeSurveyDocType>Tokens</LimeSurveyDocType>\n</document>\n"],
            false
        );

        $result = importSurveyFile($archive, false);
        $this->assertNotEmpty($result['newsid']);
        $this->deleteSurveyAfterTest($result['newsid']);

        $this->assertArrayNotHasKey('error', $result);
        $this->assertContains('This is not a valid response data XML file.', $result['importwarnings']);
    }

    /**
     * The response file warning is listed once when the participant file is imported after it.
     *
     * @return void
     */
    public function testArchiveListsResponseWarningOnce(): void
    {
        $archive = $this->createArchive(
            [
                'survey_368399_responses.lsr' => "<?xml version=\"1.0\" encoding=\"UTF-8\"?>\n<document>\n <LimeSurveyDocType>Responses</LimeSurveyDocType>" . self::BROKEN_XML_TAIL,
                'survey_368399_tokens.lst' => "<?xml version=\"1.0\" encoding=\"UTF-8\"?>\n<document>\n <LimeSurveyDocType>Tokens</LimeSurveyDocType>" . self::BROKEN_XML_TAIL,
            ],
            false
        );

        $result = importSurveyFile($archive, false);
        $this->assertNotEmpty($result['newsid']);
        $this->deleteSurveyAfterTest($result['newsid']);

        $warningCounts = array_count_values($result['importwarnings']);
        $this->assertSame(1, $warningCounts['This is not a valid response data XML file.'] ?? 0);
        $this->assertSame(1, $warningCounts['This is not a valid participant data XML file.'] ?? 0);
    }

    /**
     * Gives the cut-off parts of a response file that ends inside its second row.
     *
     * @return array[] Test cases with the content of the cut-off second row
     */
    public function cutOffResponseRowProvider(): array
    {
        return [
            'cut before the start language' => ['<row><id><![CDATA[2]]></id>'],
            'cut after the start language' => ['<row><id><![CDATA[2]]></id><startlanguage><![CDATA[en]]></startlanguage><lastpage><![CDATA[1]]>'],
        ];
    }

    /**
     * A response file that ends inside a row imports no response, so a survey is never imported with part of its responses.
     *
     * @dataProvider cutOffResponseRowProvider
     * @param string $cutOffRow Content of the cut-off second row
     * @return void
     */
    public function testArchiveWithCutOffResponseFileImportsNoResponse(string $cutOffRow): void
    {
        $archive = $this->createArchive(
            [
                'survey_368399_responses.lsr' => "<?xml version=\"1.0\" encoding=\"UTF-8\"?>\n<document><LimeSurveyDocType>Responses</LimeSurveyDocType><DBVersion>632</DBVersion>"
                    . "<languages><language>en</language></languages><responses><rows>"
                    . "<row><id><![CDATA[1]]></id><submitdate><![CDATA[1980-01-01 00:00:00]]></submitdate><lastpage><![CDATA[1]]></lastpage><startlanguage><![CDATA[en]]></startlanguage></row>"
                    . $cutOffRow,
            ],
            false
        );

        $result = importSurveyFile($archive, false);
        $this->assertNotEmpty($result['newsid']);
        $this->deleteSurveyAfterTest($result['newsid']);

        $this->assertArrayNotHasKey('error', $result);
        $this->assertContains('This is not a valid response data XML file.', $result['importwarnings']);
        $responseIds = \Yii::app()->db->createCommand()
            ->select('id')
            ->from(\Survey::model()->findByPk($result['newsid'])->responsesTableName)
            ->queryColumn();
        $this->assertSame([], $responseIds);
    }

    /**
     * A label set file without a label set section returns an import error.
     *
     * @return void
     */
    public function testLabelSetFileWithoutLabelSetsReturnsError(): void
    {
        $file = $this->createTempFile('lsl', '<?xml version="1.0" encoding="UTF-8"?><document><LimeSurveyDocType>Label set</LimeSurveyDocType></document>');

        $result = XMLImportLabelsets($file, ['checkforduplicates' => 'off']);

        $this->assertSame('This is not a valid LimeSurvey label set structure XML file.', $result['fatalerror']);
    }

    /**
     * Responses that cannot be saved are skipped and reported as one warning, the other responses are imported.
     *
     * @return void
     */
    public function testArchiveWithUnsavableResponseImportsOtherResponses(): void
    {
        $archive = $this->createArchive(
            ['survey_368399_responses.lsr' => $this->createResponsesXml([1, 1, 3])],
            false
        );

        $result = importSurveyFile($archive, false);
        $this->assertNotEmpty($result['newsid']);
        $this->deleteSurveyAfterTest($result['newsid']);

        $this->assertArrayNotHasKey('error', $result);
        $this->assertSame(2, $result['responses']);
        $this->assertContains('1 responses cannot be inserted or updated.', $result['importwarnings']);
        $responseIds = \Yii::app()->db->createCommand()
            ->select('id')
            ->from(\Survey::model()->findByPk($result['newsid'])->responsesTableName)
            ->order('id')
            ->queryColumn();
        $this->assertEquals([1, 3], $responseIds);
    }

    /**
     * Timings that cannot be saved are skipped and reported as one warning, the other timings are imported.
     *
     * @return void
     */
    public function testArchiveWithUnsavableTimingsImportsOtherTimings(): void
    {
        $archive = $this->createArchive(
            [
                'survey_368399_responses.lsr' => $this->createResponsesXml([1, 2]),
                'survey_368399_timings.lsi' => '<?xml version="1.0" encoding="UTF-8"?><document><LimeSurveyDocType>Timings</LimeSurveyDocType>'
                    . '<languages><language>en</language></languages><timings><fields><fieldname>id</fieldname></fields>'
                    . '<rows><row><id>1</id></row><row><id>1</id></row><row><id>2</id></row></rows></timings></document>',
            ],
            true
        );

        $result = importSurveyFile($archive, false);
        $this->assertNotEmpty($result['newsid']);
        $this->deleteSurveyAfterTest($result['newsid']);

        $this->assertArrayNotHasKey('error', $result);
        $this->assertContains('1 timing entries could not be imported.', $result['importwarnings']);
        $timingIds = \Yii::app()->db->createCommand()
            ->select('id')
            ->from('{{timings_' . $result['newsid'] . '}}')
            ->order('id')
            ->queryColumn();
        $this->assertEquals([1, 2], $timingIds);
    }

    /**
     * Participants of a file without a field list are imported into the existing columns.
     *
     * @return void
     */
    public function testArchiveWithParticipantsWithoutFieldListImportsParticipants(): void
    {
        $archive = $this->createArchive(
            ['survey_368399_tokens.lst' => '<?xml version="1.0" encoding="UTF-8"?><document><LimeSurveyDocType>Tokens</LimeSurveyDocType>'
                . '<tokens><rows><row><tid>1</tid><firstname>Ada</firstname></row></rows></tokens></document>'],
            false
        );

        $result = importSurveyFile($archive, false);
        $this->assertNotEmpty($result['newsid']);
        $this->deleteSurveyAfterTest($result['newsid']);

        $this->assertSame(1, $result['tokens']);
        $this->assertSame('Ada', \Token::model($result['newsid'])->findByPk(1)->firstname);
    }

    /**
     * Participant and timings files without entries import as empty files.
     *
     * @return void
     */
    public function testArchiveWithEmptyParticipantAndTimingsFilesImportsSurvey(): void
    {
        $archive = $this->createArchive(
            [
                'survey_368399_tokens.lst' => '<?xml version="1.0" encoding="UTF-8"?><document><LimeSurveyDocType>Tokens</LimeSurveyDocType>'
                    . '<tokens><fields><fieldname>tid</fieldname></fields></tokens></document>',
                'survey_368399_timings.lsi' => '<?xml version="1.0" encoding="UTF-8"?><document><LimeSurveyDocType>Timings</LimeSurveyDocType></document>',
            ],
            true
        );

        $result = importSurveyFile($archive, false);
        $this->assertNotEmpty($result['newsid']);
        $this->deleteSurveyAfterTest($result['newsid']);

        $this->assertArrayNotHasKey('error', $result);
        $this->assertSame(0, $result['tokens']);
    }

    /**
     * Builds the content of a well-formed response file.
     *
     * @param int[] $responseIds ID of each response row
     * @return string The XML
     */
    private function createResponsesXml(array $responseIds): string
    {
        $rows = '';
        foreach ($responseIds as $responseId) {
            $rows .= "<row><id>$responseId</id><submitdate>1980-01-01 00:00:00</submitdate><lastpage>1</lastpage><startlanguage>en</startlanguage></row>";
        }
        return '<?xml version="1.0" encoding="UTF-8"?><document><LimeSurveyDocType>Responses</LimeSurveyDocType><DBVersion>632</DBVersion>'
            . "<languages><language>en</language></languages><responses><rows>$rows</rows></responses></document>";
    }

    /**
     * Writes content to a temporary file that is removed after the test.
     *
     * @param string $extension File extension
     * @param string $content File content
     * @return string Full path of the temporary file
     */
    private function createTempFile(string $extension, string $content): string
    {
        $file = \Yii::app()->getConfig('tempdir') . DIRECTORY_SEPARATOR . 'import_invalid_xml_' . randomChars(10) . '.' . $extension;
        file_put_contents($file, $content);
        $this->tempFiles[] = $file;
        return $file;
    }

    /**
     * Builds a survey archive from the survey and responses of access_modes_368399.lsa plus extra or replaced files.
     *
     * @param string[] $extraFiles Content of the extra files by file name, survey_368399_responses.lsr replaces the responses
     * @param bool $saveTimings Whether the survey in the archive saves timings
     * @return string Full path of the archive
     */
    private function createArchive(array $extraFiles, bool $saveTimings): string
    {
        $source = new \ZipArchive();
        $source->open(self::$surveysFolder . '/access_modes_368399.lsa');
        $surveyStructure = $source->getFromName('survey_368399.lss');
        $responses = $source->getFromName('survey_368399_responses.lsr');
        $source->close();
        if ($saveTimings) {
            $surveyStructure = str_replace('<savetimings><![CDATA[N]]></savetimings>', '<savetimings><![CDATA[Y]]></savetimings>', $surveyStructure);
        }

        $archive = $this->createTempFile('lsa', '');
        $zip = new \ZipArchive();
        $zip->open($archive, \ZipArchive::OVERWRITE);
        $files = array_merge(
            ['survey_368399.lss' => $surveyStructure, 'survey_368399_responses.lsr' => $responses],
            $extraFiles
        );
        foreach ($files as $fileName => $fileContent) {
            $zip->addFromString($fileName, $fileContent);
        }
        $zip->close();
        return $archive;
    }

    /**
     * Registers an imported survey for deletion in tearDown().
     *
     * @param int $surveyId Survey ID
     * @return void
     */
    private function deleteSurveyAfterTest(int $surveyId): void
    {
        $this->importedSurveyIds[] = $surveyId;
    }
}
