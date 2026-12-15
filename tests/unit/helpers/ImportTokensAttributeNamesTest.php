<?php

namespace ls\tests\unit\helpers;

use ls\tests\TestBaseClass;
use Yii;

/**
 * Tests that importing participant data only creates participant attribute columns
 * with valid names (see #20978).
 */
class ImportTokensAttributeNamesTest extends TestBaseClass
{
    /** @var string Participant data file built by the test */
    private static $tokensFile;

    /**
     * Imports a survey archive with a participant list.
     *
     * @return void
     */
    public static function setUpBeforeClass(): void
    {
        parent::setUpBeforeClass();
        Yii::import('application.helpers.admin.import_helper', true);
        self::importSurvey(self::$surveysFolder . '/survey_archive_getParticipantPropertiesTest.lsa');
    }

    /**
     * Removes the generated participant data file and the imported survey.
     *
     * @return void
     */
    public static function tearDownAfterClass(): void
    {
        if (self::$tokensFile && file_exists(self::$tokensFile)) {
            unlink(self::$tokensFile);
        }
        parent::tearDownAfterClass();
    }

    /**
     * Only names like attribute_<number> are accepted as participant attribute columns.
     *
     * @param string $fieldName Column name to check
     * @param bool $expected Whether the name is a participant attribute column name
     * @return void
     * @dataProvider attributeNameProvider
     */
    public function testFilterForAttributes($fieldName, $expected)
    {
        $this->assertSame($expected, filterForAttributes($fieldName));
    }

    /**
     * Column names for testFilterForAttributes.
     *
     * @return array<string, array{0: string, 1: bool}> Column name and expected result
     */
    public static function attributeNameProvider()
    {
        return [
            'attribute' => ['attribute_1', true],
            'attribute with long number' => ['attribute_12345', true],
            'core field' => ['firstname', false],
            'missing number' => ['attribute_', false],
            'text after number' => ['attribute_1_old', false],
            'text before name' => ['custom_attribute_1', false],
            'space and brackets' => ['attribute_1 (x)', false],
            'trailing newline' => ["attribute_1\n", false],
        ];
    }

    /**
     * The participant attributes of a survey only include names like attribute_<number>.
     *
     * @return void
     */
    public function testSurveyTokenAttributesOnlyIncludeValidNames()
    {
        $survey = new \Survey();
        $survey->attributedescriptions = json_encode([
            'attribute_1' => ['description' => 'Valid'],
            "attribute_2\n" => ['description' => 'Trailing newline'],
            'custom_attribute' => ['description' => 'Other name'],
        ]);
        $this->assertSame(['attribute_1'], array_keys($survey->getTokenAttributes()));
    }

    /**
     * The participant data import creates columns for valid attribute names only,
     * and warns about the ignored names.
     *
     * @return void
     */
    public function testImportCreatesValidAttributeColumnsOnly()
    {
        $surveyId = self::$surveyId;
        $fieldNames = ['tid', 'firstname', 'token', 'attribute_1', 'attribute_7', 'attribute_7_old', 'custom_attribute'];
        $xml = '<?xml version="1.0" encoding="UTF-8"?>'
            . '<document><LimeSurveyDocType>Tokens</LimeSurveyDocType><DBVersion>495</DBVersion>'
            . '<tokens><fields>';
        foreach ($fieldNames as $fieldName) {
            $xml .= '<fieldname>' . htmlspecialchars($fieldName) . '</fieldname>';
        }
        // Exported participant data always contains the tid, and MSSQL needs it (identity insert)
        $xml .= '</fields><rows><row>'
            . '<tid><![CDATA[1000]]></tid>'
            . '<firstname><![CDATA[Imported participant]]></firstname>'
            . '<token><![CDATA[attrnametest1]]></token>'
            . '<attribute_7><![CDATA[Imported value]]></attribute_7>'
            . '</row></rows></tokens></document>';
        self::$tokensFile = Yii::app()->getConfig('tempdir') . DIRECTORY_SEPARATOR . 'tokens_20978_' . uniqid() . '.lst';
        file_put_contents(self::$tokensFile, $xml);

        $results = XMLImportTokens(self::$tokensFile, $surveyId);

        $columns = array_keys(Yii::app()->db->schema->getTable("{{tokens_$surveyId}}", true)->columns);
        $this->assertContains('attribute_7', $columns);
        $this->assertNotContains('attribute_7_old', $columns);
        $this->assertNotContains('custom_attribute', $columns);
        $this->assertSame(1, $results['tokens']);
        $participant = \TokenDynamic::model($surveyId)->findByAttributes(['token' => 'attrnametest1']);
        $this->assertNotNull($participant);
        $this->assertSame('Imported value', $participant->attribute_7);
        $this->assertCount(2, $results['warnings']);
        $this->assertStringContainsString('attribute_7_old', $results['warnings'][0]);
        $this->assertStringContainsString('custom_attribute', $results['warnings'][1]);
        $this->assertSame(['attribute_1', 'attribute_2', 'attribute_7'], array_values(getAttributeFieldNames($surveyId)));
    }
}
