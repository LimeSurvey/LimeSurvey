<?php

namespace ls\tests\controllers;

use ls\tests\DummyController;
use ls\tests\TestBaseClass;

/**
 * Attributes defined before the participant table exists are offered on the participant CSV import page,
 * and are known to the request that creates the participant table (#20924).
 */
class TokensImportAttributesTest extends TestBaseClass
{
    /** @var \Tokens */
    private $controller;

    /**
     * Imports a survey without participant table and defines two attributes for it.
     * @return void
     */
    protected function setUp(): void
    {
        parent::setUp();
        self::importSurvey(self::$surveysFolder . '/limesurvey_survey_854771.lss');
        \Yii::import('application.controllers.admin.Tokens', true);
        $this->controller = new \Tokens(new DummyController('dummyid'));

        $settings = ['mandatory' => 'N', 'show_register' => 'N', 'cpdbmap' => '', 'encrypted' => 'N'];
        $attributes = [
            'attribute_1' => ['description' => 'Department'] + $settings,
            'attribute_2' => ['description' => ''] + $settings,
        ];
        self::$testSurvey->attributedescriptions = json_encode($attributes);
        $this->assertTrue(self::$testSurvey->save());
    }

    /**
     * Deletes the survey and its participant table.
     * @return void
     */
    protected function tearDown(): void
    {
        \Yii::app()->session['loginID'] = 1;
        \Yii::app()->db->schema->refresh();
        if (self::$testSurvey) {
            $this->assertTrue(self::$testSurvey->delete());
            self::$testSurvey = null;
        }
        // Deleting the survey dropped its participant table.
        \Yii::app()->db->schema->refresh();
        parent::tearDown();
    }

    /**
     * Returns the fields the import page offers for duplicate checking.
     * @param \Survey $survey The survey participants are imported into
     * @return array<string, string> Field labels, keyed by field name
     */
    private function getDuplicateCheckFields(\Survey $survey): array
    {
        $method = new \ReflectionMethod(\Tokens::class, 'getImportDuplicateCheckFields');
        $method->setAccessible(true);
        return $method->invoke($this->controller, $survey);
    }

    /**
     * Without participant table, the import page offers the defined attributes for duplicate checking,
     * labelled with their description and field name, or with the field name when the description is empty.
     * @return void
     */
    public function testDuplicateCheckFieldsWithoutParticipantTable(): void
    {
        $this->assertFalse(self::$testSurvey->hasTokensTable);

        $fields = $this->getDuplicateCheckFields(self::$testSurvey);

        $this->assertSame('Department (attribute_1)', $fields['attribute_1']);
        $this->assertSame('attribute_2', $fields['attribute_2']);
        $this->assertArrayHasKey('firstname', $fields);
        $this->assertArrayHasKey('email', $fields);
        $this->assertArrayNotHasKey('sent', $fields);
        $this->assertArrayNotHasKey('usesleft', $fields);
    }

    /**
     * Creating the participant table makes the table and its attribute columns known to the rest of the request,
     * and the import page offers the same attribute labels as before.
     * @return void
     */
    public function testCreatedParticipantTableIsKnownInTheSameRequest(): void
    {
        $method = new \ReflectionMethod(\Tokens::class, 'verifyAndCreateTokenTable');
        $method->setAccessible(true);
        $method->invoke($this->controller, self::$testSurvey);

        $this->assertTrue(self::$testSurvey->hasTokensTable);
        $this->assertSame(['attribute_1', 'attribute_2'], array_values(getAttributeFieldNames(self::$testSurvey->sid)));

        $fields = $this->getDuplicateCheckFields(self::$testSurvey);
        $this->assertSame('Department (attribute_1)', $fields['attribute_1']);
        $this->assertSame('attribute_2', $fields['attribute_2']);
    }
}
