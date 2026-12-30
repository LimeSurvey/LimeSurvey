<?php

namespace ls\tests;

/**
 * Question themes and plugins can use any name for the category of an advanced setting.
 */
class AdvancedSettingsCategoryTest extends TestBaseClass
{
    /**
     * Issue #20942: Bootstrap passes the target of every collapse toggle on the page to
     * document.querySelector(), so one invalid selector blocks all categories.
     *
     * @dataProvider categoryProvider
     */
    public function testCollapseTargetsAreValidSelectors(string $category): void
    {
        $xpath = $this->renderCategory($category);

        $toggles = $xpath->query('//*[@data-bs-toggle="collapse"]');
        $this->assertCount(2, $toggles, 'Expected the toggles of the category and of the help text.');
        foreach ($toggles as $toggle) {
            $selector = $toggle->getAttribute('data-bs-target') ?: $toggle->getAttribute('href');
            $this->assertMatchesRegularExpression(
                '/^(#-?[_a-z\x80-\xff][\w\x80-\xff-]*|\[id="([^"\\\\]|\\\\.)+"\])$/i',
                $selector,
                'The collapse target is not a valid id selector.'
            );
            $id = $selector[0] === '#' ? substr($selector, 1) : stripslashes(substr($selector, 5, -2));
            $targets = 0;
            foreach ($xpath->query('//*[contains(@class, "collapse")]/@id') as $attribute) {
                $targets += $attribute->value === $id ? 1 : 0;
            }
            $this->assertSame(1, $targets, "The selector $selector does not match exactly one element.");
        }
        $this->assertSame(
            'advancedSettings[' . strtolower($category) . '][test_attribute]',
            $xpath->query('//input')->item(0)->getAttribute('name')
        );
    }

    /**
     * Each label of the on/off switch belongs to its own radio button.
     *
     * @dataProvider categoryProvider
     */
    public function testSwitchLabelsMatchTheirRadioButton(string $category): void
    {
        $xpath = $this->renderCategory($category, 'switch');

        $ids = [];
        foreach ($xpath->query('//input[@type="radio"]/@id') as $id) {
            $ids[] = $id->value;
        }
        $labels = [];
        foreach ($xpath->query('//label[contains(@class, "btn")]/@for') as $for) {
            $labels[] = $for->value;
        }
        $baseName = 'advancedSettings[' . strtolower($category) . '][test_attribute]';
        $this->assertSame([$baseName . '_1', $baseName . '_0'], $ids);
        $this->assertSame($ids, $labels);
    }

    public function categoryProvider(): array
    {
        return [
            'core category' => ['Display'],
            'space' => ['Custom options'],
            'parentheses' => ['Test (category)'],
            'apostrophe' => ["Tester's options"],
            'double quotes' => ['Test "category"'],
            'backslash' => ['Test\\category'],
            'dot, colon and ampersand' => ['1. Size: width & height'],
            'non-latin letters' => ['Настройки'],
        ];
    }

    private function renderCategory(string $category, string $inputType = 'text'): \DOMXPath
    {
        $setting = [
            'name' => 'test_attribute',
            'category' => $category,
            'inputtype' => $inputType,
            'caption' => 'Test attribute',
            'help' => 'Help of the test attribute',
            'i18n' => false,
            'value' => '',
        ];
        $html = (new \CController('test'))->renderFile(
            APPPATH . 'views/questionAdministration/advancedSettings.php',
            ['advancedSettings' => [$category => [$setting]], 'oSurvey' => null],
            true
        );

        $document = new \DOMDocument();
        $previous = libxml_use_internal_errors(true);
        $document->loadHTML('<?xml encoding="UTF-8">' . $html);
        libxml_clear_errors();
        libxml_use_internal_errors($previous);

        return new \DOMXPath($document);
    }
}
