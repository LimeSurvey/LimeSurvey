<?php

namespace ls\tests;

/**
 * Participant attribute descriptions are plain text: Survey import stores them without HTML tags,
 * and the participant list and participant form show stored HTML as text.
 */
class ParticipantAttributeDescriptionHtmlTest extends TestBaseClass
{
    /** @var string Attribute description with HTML special characters */
    private const DESCRIPTION = 'Test <b>"quoted"</b> & more';

    /** @var string|null Path of the modified survey file */
    private $surveyFile;

    /**
     * Deletes the imported survey and the modified survey file.
     * @return void
     */
    protected function tearDown(): void
    {
        \Yii::app()->session['loginID'] = 1;
        if (self::$testSurvey) {
            $this->assertTrue(self::$testSurvey->delete());
            self::$testSurvey = null;
        }
        if ($this->surveyFile && file_exists($this->surveyFile)) {
            unlink($this->surveyFile);
        }
        parent::tearDown();
    }

    /**
     * Returns the participant attribute settings with the given description for attribute_1,
     * a description with a "<" that is not a tag for attribute_2, the same with a tag for attribute_3,
     * no description text for attribute_4 and a tag with a quoted ">" for attribute_5.
     * @param string $description The description of attribute_1
     * @return array<string, array> Attribute settings, keyed by attribute name
     */
    private function getAttributes(string $description): array
    {
        $settings = [
            'mandatory' => 'N',
            'encrypted' => 'N',
            'show_register' => 'N',
            'show_response' => 'N',
            'cpdbmap' => '',
        ];
        return [
            'attribute_1' => ['description' => $description] + $settings,
            'attribute_2' => ['description' => 'Age <18 years'] + $settings,
            'attribute_3' => ['description' => 'Age <18 years <b>old</b>'] + $settings,
            'attribute_4' => ['description' => null] + $settings,
            'attribute_5' => ['description' => '<b title="1 > 0">old</b>'] + $settings,
        ];
    }

    /**
     * Imports a survey without participant table and stores the attribute settings directly in the database,
     * as for surveys saved before descriptions were filtered.
     * @return void
     */
    private function importSurveyWithStoredHtml(): void
    {
        self::importSurvey(self::$surveysFolder . '/limesurvey_survey_854771.lss');
        \Survey::model()->updateByPk(
            self::$surveyId,
            ['attributedescriptions' => json_encode($this->getAttributes(self::DESCRIPTION))]
        );
        \Survey::model()->resetCache();
        self::$testSurvey = \Survey::model()->findByPk(self::$surveyId);
    }

    /**
     * A survey file with HTML in an attribute description is imported with the description as tag-free text,
     * as the participant attribute editor saves it. A description without a tag stays as it is,
     * and a missing description text is imported as empty text.
     * @return void
     */
    public function testImportRemovesTagsFromAttributeDescriptions(): void
    {
        $dom = new \DOMDocument();
        $dom->load(self::$surveysFolder . '/limesurvey_survey_854771.lss');
        $row = (new \DOMXPath($dom))->query('/document/surveys/rows/row')->item(0);
        $element = $dom->createElement('attributedescriptions');
        $element->appendChild($dom->createCDATASection(json_encode($this->getAttributes(self::DESCRIPTION))));
        $row->appendChild($element);
        $this->surveyFile = \Yii::app()->getConfig('tempdir') . '/attribute_description_html_' . uniqid() . '.lss';
        $dom->save($this->surveyFile);

        self::importSurvey($this->surveyFile);

        $attributes = self::$testSurvey->tokenAttributes;
        $this->assertSame('Test "quoted" & more', $attributes['attribute_1']['description']);
        $this->assertSame('N', $attributes['attribute_1']['mandatory']);
        $this->assertSame('Age <18 years', $attributes['attribute_2']['description']);
        $this->assertSame('Age ', $attributes['attribute_3']['description']);
        $this->assertSame('', $attributes['attribute_4']['description']);
        $this->assertSame('old', $attributes['attribute_5']['description']);
    }

    /**
     * The participant list column header shows a stored HTML description as text.
     * @return void
     */
    public function testParticipantListHeaderEncodesAttributeDescription(): void
    {
        $this->importSurveyWithStoredHtml();

        $columns = \TokenDynamic::buildAttributesForGrid(self::$surveyId, self::$testSurvey);
        $headers = array_column($columns, 'header', 'name');

        $this->assertStringContainsString('Test &lt;b&gt;&quot;quoted&quot;&lt;/b&gt; &amp; more', $headers['attribute_1']);
        $this->assertStringNotContainsString('<b>', $headers['attribute_1']);
    }

    /**
     * The participant form and the mass edit form label a stored HTML description as text.
     * @return void
     */
    public function testParticipantFormLabelEncodesAttributeDescription(): void
    {
        $this->importSurveyWithStoredHtml();
        $attribute = self::$testSurvey->tokenAttributes['attribute_1'];
        $controller = new DummyController('dummyid');

        foreach ([false, true] as $batchEdit) {
            $html = $controller->renderPartial(
                '/admin/token/attribute_subviews/tokenformAttributesWrapper',
                [
                    'attrDescription' => $attribute,
                    'attrName' => 'attribute_1',
                    'inputValue' => '',
                    'jsDate' => '',
                    'addClass' => '',
                    'batchEdit' => $batchEdit,
                ],
                true
            );

            $this->assertStringContainsString('Test &lt;b&gt;&quot;quoted&quot;&lt;/b&gt; &amp; more', $html);
            $this->assertStringNotContainsString('<b>', $html);
        }
    }
}
