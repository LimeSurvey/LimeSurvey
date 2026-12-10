<?php

namespace ls\tests\unit\helpers;

use ls\tests\TestBaseClass;

/**
 * Imports of non-well-formed XML files report an import error.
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

        $this->assertSame(
            'This is not a valid LimeSurvey label set structure XML file.<br>Line 6: Invalid XML (Opening and ending tag mismatch: oops line 5 and document).',
            $result['fatalerror']
        );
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
        $this->assertWarningCount(1, 'This is not a valid participant data XML file.', $result['importwarnings']);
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
        $this->assertWarningCount(1, 'This is not a valid timings data XML file.', $result['importwarnings']);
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
        $this->assertWarningCount(1, 'This is not a valid response data XML file.', $result['importwarnings']);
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
        $this->assertWarningCount(1, 'This is not a valid response data XML file.', $result['importwarnings']);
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

        $this->assertWarningCount(1, 'This is not a valid response data XML file.', $result['importwarnings']);
        $this->assertWarningCount(1, 'This is not a valid participant data XML file.', $result['importwarnings']);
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
     * A response file that ends inside a row imports the complete rows and reports the cut-off row as a warning.
     *
     * @dataProvider cutOffResponseRowProvider
     * @param string $cutOffRow Content of the cut-off second row
     * @return void
     */
    public function testArchiveWithCutOffResponseFileImportsCompleteRows(string $cutOffRow): void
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
        $this->assertWarningCount(0, 'This is not a valid response data XML file.', $result['importwarnings']);
        $this->assertWarningCount(1, 'survey_368399_responses.lsr, line 2: Invalid XML (Premature end of data in tag', $result['importwarnings']);
        $responseIds = \Yii::app()->db->createCommand()
            ->select('id')
            ->from(\Survey::model()->findByPk($result['newsid'])->responsesTableName)
            ->queryColumn();
        $this->assertEquals([1], $responseIds);
    }

    /**
     * A damaged label set file imports the intact entries and reports the damaged entry.
     *
     * @return void
     */
    public function testDamagedLabelSetFileImportsIntactEntries(): void
    {
        $file = $this->createTempFile('lsl', "<?xml version=\"1.0\" encoding=\"UTF-8\"?>\n<document>\n <LimeSurveyDocType>Label set</LimeSurveyDocType>\n <DBVersion>632</DBVersion>\n"
            . " <labelsets><fields><fieldname>lid</fieldname><fieldname>label_name</fieldname><fieldname>languages</fieldname></fields><rows>\n"
            . "  <row><lid><![CDATA[1]]></lid><label_name><![CDATA[Import invalid XML test]]></label_name><languages><![CDATA[en]]></languages></row>\n"
            . " </rows></labelsets>\n"
            . " <labels><fields><fieldname>id</fieldname><fieldname>lid</fieldname><fieldname>code</fieldname><fieldname>sortorder</fieldname><fieldname>assessment_value</fieldname></fields><rows>\n"
            . "  <row><id><![CDATA[1]]></id><lid><![CDATA[1]]></lid><code><![CDATA[Xiv1]]></code><sortorder><![CDATA[0]]></sortorder><assessment_value><![CDATA[0]]></assessment_value></row>\n"
            . "  <row><id><![CDATA[2]]></id><lid><![CDATA[1]]></lid><code><![CDATA[Xiv2]]></cod><sortorder><![CDATA[1]]></sortorder><assessment_value><![CDATA[0]]></assessment_value></row>\n"
            . "  <row><id><![CDATA[3]]></id><lid><![CDATA[1]]></lid><code><![CDATA[Xiv3]]></code><sortorder><![CDATA[2]]></sortorder><assessment_value><![CDATA[0]]></assessment_value></row>\n"
            . " </rows></labels>\n"
            . " <label_l10ns><fields><fieldname>id</fieldname><fieldname>label_id</fieldname><fieldname>title</fieldname><fieldname>language</fieldname></fields><rows>\n"
            . "  <row><id><![CDATA[1]]></id><label_id><![CDATA[1]]></label_id><title><![CDATA[One]]></title><language><![CDATA[en]]></language></row>\n"
            . "  <row><id><![CDATA[3]]></id><label_id><![CDATA[3]]></label_id><title><![CDATA[Three]]></title><language><![CDATA[en]]></language></row>\n"
            . " </rows></label_l10ns>\n"
            . "</document>\n");

        $result = XMLImportLabelsets($file, ['checkforduplicates' => 'off']);
        $labelSet = \LabelSet::model()->findByAttributes(['label_name' => 'Import invalid XML test']);
        $this->assertNotNull($labelSet);
        $labelSet->deleteLabelSet($labelSet->lid);

        $this->assertArrayNotHasKey('fatalerror', $result);
        $this->assertSame(1, $result['labelsets']);
        $this->assertSame(2, $result['labels'], print_r($result['warnings'], true));
        $this->assertSame(['Line 10: Invalid XML (Opening and ending tag mismatch: code line 10 and cod). This entry was skipped.'], $result['warnings']);
    }

    /**
     * Gives damaged tables with the IDs of the rows that are intact and the number of damaged rows.
     *
     * @return array[] Test cases with the content of the rows element, the intact row IDs and the number of damaged rows
     */
    public function damagedRowsProvider(): array
    {
        $row1 = '<row><id><![CDATA[1]]></id></row>';
        $row2 = '<row><id><![CDATA[2]]></id></row>';
        $row3 = '<row><id><![CDATA[3]]></id></row>';
        return [
            'intact' => [$row1 . $row2 . '</rows></tokens></document>', ['1', '2'], 0],
            'cut after a complete row' => [$row1 . $row2 . "\n", ['1', '2'], 0],
            'cut inside a row on the same line' => [$row1 . '<row><id><![CDATA[2]]></id>', ['1'], 1],
            'cut inside a CDATA section' => [$row1 . '<row><id><![CDATA[2', ['1'], 1],
            'bad end tag before the next row on the same line' => ['<row><id><![CDATA[1]]></id></roo>' . $row2 . $row3 . '</rows>', ['2', '3'], 1],
            'missing start tag' => [$row1 . '<rw><id><![CDATA[2]]></id></row>' . $row3 . '</rows>', ['1', '3'], 1],
            'row tags inside CDATA' => ['<row><id><![CDATA[1</row><row>]]></id></row>' . $row2 . '</rows>', ['1</row><row>', '2'], 0],
            'damaged end of rows' => [$row1 . $row2 . '</rowz></tokens>', ['1', '2'], 0],
        ];
    }

    /**
     * The rows of a damaged table are read one by one: the damaged rows are skipped and reported, also when all rows
     * are on one line as in response files.
     *
     * @dataProvider damagedRowsProvider
     * @param string $rows Content of the rows element, and what follows it
     * @param string[] $expectedIds IDs of the intact rows
     * @param int $expectedDamagedRows Number of damaged rows
     * @return void
     */
    public function testReadXMLImportRowsSkipsDamagedRows(string $rows, array $expectedIds, int $expectedDamagedRows): void
    {
        $file = $this->createTempFile('lst', "<?xml version=\"1.0\" encoding=\"UTF-8\"?>\n<document><LimeSurveyDocType>Tokens</LimeSurveyDocType><tokens><fields><fieldname>id</fieldname></fields><rows>" . $rows);
        $warnings = [];

        $readRows = readXMLImportRows($file, 'tokens', $warnings, 'test.lst');
        $ids = [];
        foreach ($readRows as $line => $row) {
            $this->assertSame(2, $line);
            $ids[] = (string) $row->id;
        }

        $this->assertSame($expectedIds, $ids);
        $this->assertSame($expectedDamagedRows, $readRows->getReturn());
        $this->assertCount($expectedDamagedRows, $warnings);
        foreach ($warnings as $warning) {
            $this->assertStringStartsWith('test.lst, line 2: Invalid XML (', $warning);
        }
    }

    /**
     * A big file is read in parts: Rows and tags that are cut at the end of a part are still read.
     *
     * @return void
     */
    public function testReadXMLImportRowsReadsBigFile(): void
    {
        $rows = '';
        for ($id = 1; $id <= 30000; $id++) {
            $rows .= '<row><id><![CDATA[' . $id . ']]></id><text><![CDATA[' . str_repeat('x', 100) . ']]></text></row>';
        }
        $file = $this->createTempFile('lsr', "<?xml version=\"1.0\" encoding=\"UTF-8\"?>\n<document><LimeSurveyDocType>Responses</LimeSurveyDocType><responses><rows>" . $rows . "</rows></responses></document>\n");
        $warnings = [];

        $readRows = readXMLImportRows($file, 'responses', $warnings);
        $count = 0;
        $idSum = 0;
        foreach ($readRows as $row) {
            $count++;
            $idSum += (int) $row->id;
        }

        $this->assertSame(30000, $count);
        $this->assertSame(30000 * 30001 / 2, $idSum);
        $this->assertSame(0, $readRows->getReturn());
        $this->assertSame([], $warnings);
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
     * Asserts how many warnings start with a text.
     *
     * @param int $expectedCount Expected number of warnings
     * @param string $start Start of the warnings
     * @param string[] $warnings Warnings
     * @return void
     */
    private function assertWarningCount(int $expectedCount, string $start, array $warnings): void
    {
        $matching = array_filter($warnings, function ($warning) use ($start) {
            return strpos($warning, $start) === 0;
        });
        $this->assertCount($expectedCount, $matching, 'Warnings: ' . implode("\n", $warnings));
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
