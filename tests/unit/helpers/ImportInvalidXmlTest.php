<?php

namespace ls\tests\unit\helpers;

use ls\tests\TestBaseClass;

/**
 * Imports of non-well-formed XML files report an import error.
 */
class ImportInvalidXmlTest extends TestBaseClass
{
    /** @var string Non-well-formed XML body appended after the document type */
    const BROKEN_XML_TAIL = "\n <DBVersion>1</DBVersion>\n <oops>\n</document>\n";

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
        $this->assertSame(1, $warningCounts['This is not a valid response data XML file.']);
        $this->assertSame(1, $warningCounts['This is not a valid participant data XML file.']);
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
