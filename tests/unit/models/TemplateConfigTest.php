<?php

namespace ls\tests;

use TemplateConfig;
use Yii;

class TemplateConfigTest extends TestBaseClass
{
    public function testConvertEmptyArrayOptionsToJson()
    {
        $jsonOptions = TemplateConfig::convertOptionsToJson(array());
        $this->assertSame('""', $jsonOptions, 'An empty json string must have been returned.');
    }

    public function testConvertXmlOptionsStringToJson()
    {
        $xmlStr =   '<options>
                        <!-- simple options -->
                        <container>on</container>
                    </options>';

        $xmlData = new \SimpleXMLElement($xmlStr);
        $jsonOptions = TemplateConfig::convertOptionsToJson($xmlData);

        $this->assertSame('{"container":"on"}', $jsonOptions, 'Unexpected result. The options were not encoded correctly.');
    }

    public function testXmlStringWithMultipleNodes()
    {
        $xmlStr =   '<options>
                        <hideprivacyinfo type="buttons" category="Simple options" width="4" title="Hide privacy info" options="on|off" optionlabels="Yes|No">off</hideprivacyinfo>
                        <cssframework type="dropdown" category="Simple options" title="Variations" parent="cssframework">
                                    <dropdownoptions>
                                        <option data-mode="replace" value="css/variations/basic.min.css">Basic Bootstrap</option>
                                        <option data-mode="replace" value="css/variations/cerulean.min.css">Cerulean</option>
                                    </dropdownoptions>
                        </cssframework>
                    </options>';

        $xmlData = new \SimpleXMLElement($xmlStr);
        $jsonOptions = TemplateConfig::convertOptionsToJson($xmlData);

        $this->assertSame('{"hideprivacyinfo":"off","cssframework":""}', $jsonOptions, 'Unexpected result. The options were not encoded correctly.');
    }

    public function testXmlNodeWithMultipleLines()
    {
        $xmlStr =   '<options>
                        <inlinestyle>#ls-button-submit{background:red}
#ls-button-submit:hover{background:green}</inlinestyle>
                    </options>';

        $xmlData = new \SimpleXMLElement($xmlStr);
        $jsonOptions = TemplateConfig::convertOptionsToJson($xmlData);

        $this->assertSame(
            '{"inlinestyle":"#ls-button-submit{background:red}\n#ls-button-submit:hover{background:green}"}',
            $jsonOptions,
            'Unexpected result. The options were not encoded correctly.'
        );
    }

    /**
     * A file name in a theme configuration error stays inside the script string.
     */
    public function testThrowConsoleErrorEncodesMessage()
    {
        $configuration = new \TemplateConfiguration();
        $configuration->sTemplateName = 'consoleerrortest';
        $configuration->throwConsoleError("Can't find file 'Test <b>\"quoted\"</b> & more.js' \\n");

        $script = null;
        foreach (Yii::app()->clientScript->scripts as $scripts) {
            $script = $scripts['error_consoleerrortest'] ?? $script;
        }
        $this->assertNotNull($script, 'The error script was not registered');
        $this->assertStringNotContainsString('"quoted"', $script);
        $this->assertStringNotContainsString('<b>', $script);
        $this->assertMatchesRegularExpression('/^throw Error\((.*)\);$/s', $script);
        $message = json_decode(substr($script, strlen('throw Error('), -2));
        $this->assertStringContainsString("Can't find file 'Test <b>\"quoted\"</b> & more.js' \n", $message);
    }

    /**
     * The variation name added to the body class is HTML-encoded.
     */
    public function testVariationNameInBodyClassIsEncoded()
    {
        $configuration = new \TemplateConfiguration();
        $replacement = new \ReflectionProperty(TemplateConfig::class, 'aCssFrameworkReplacement');
        $replacement->setValue($configuration, ['css/variations/Test "quoted" <b>&more.css']);

        $bodyClass = $configuration->getClassAndAttributes()['class']['body'];

        $this->assertStringContainsString('Test &quot;quoted&quot; &lt;b&gt;&amp;more', $bodyClass);
        $this->assertStringNotContainsString('"quoted"', $bodyClass);
        $this->assertStringNotContainsString('<b>', $bodyClass);
    }

    /**
     * The CSS framework name in {SURVEYFORMAT} is HTML-encoded.
     */
    public function testCssFrameworkNameInSurveyFormatIsEncoded()
    {
        $template = new \stdClass();
        $template->cssFramework = new \stdClass();
        $template->cssFramework->name = 'Test "quoted" <b>&more';
        $redata = ['thissurvey' => ['format' => 'G']];

        $output = templatereplace('{SURVEYFORMAT}', [], $redata, null, null, null, [], false, $template);

        $this->assertStringContainsString('Test &quot;quoted&quot; &lt;b&gt;&amp;more-engine', $output);
        $this->assertStringNotContainsString('"quoted"', $output);
        $this->assertStringNotContainsString('<b>', $output);
    }

    /**
     * Theme file names may only point inside the theme directory.
     * @dataProvider assetPathProvider
     * @param mixed $fileName The file name from the theme configuration
     * @param bool $expected Whether the file name is accepted
     * @return void
     */
    public function testIsSafeAssetPath($fileName, bool $expected)
    {
        $this->assertSame($expected, TemplateConfig::isSafeAssetPath($fileName));
    }

    /**
     * File names and whether they are accepted.
     * @return array
     */
    public function assetPathProvider(): array
    {
        return [
            'file in theme' => ['scripts/theme.js', true],
            'variation' => ['css/variations/theme_apple.css', true],
            'dots in name' => ['css/theme.min..css', true],
            'parent directory' => ['../../../upload/surveys/1/files/x.js', false],
            'parent directory inside' => ['scripts/../../x.js', false],
            'backslashes' => ['scripts\\..\\..\\x.js', false],
            'absolute path' => ['/var/www/x.js', false],
            'url' => ['https://example.org/x.js', false],
            'protocol-relative url' => ['//example.org/x.js', false],
            'windows drive' => ['C:\\x.js', false],
            'empty' => ['', false],
            'not a string' => [['x.js'], false],
            'encoded parent directory' => ['%2e%2e/%2e%2e/%2e%2e/upload/surveys/1/files/x.js', false],
            'encoded parent directory inside' => ['scripts/%2E%2E/%2e./x.js', false],
            'double encoded parent directory' => ['%252e%252e/x.js', false],
            'encoded slash' => ['%2f%2fexample.org/x.js', false],
            'encoded url' => ['https%3A//example.org/x.js', false],
            'percent in name' => ['css/100%25.css', true],
            'space in name' => ['css/my theme.css', true],
            'line break in parent directory' => ["scripts/.\n./.\n./upload/x.js", false],
            'tab in parent directory' => ["scripts/.\t./x.js", false],
            'encoded carriage return in parent directory' => ['scripts/.%0D./x.js', false],
            'nul byte' => ["scripts/x.js\0.css", false],
            'encoded more than five times' => ['%25252525252e%25252525252e/x.js', false],
        ];
    }
}
