<?php

namespace ls\tests;


class ParticipantAttributeNameTest extends BaseModelTestCase
{
    protected $modelClassName = \ParticipantAttributeName::class;

    /** @var int[] Ids of the attributes created by a test, deleted in tearDown */
    private $createdAttributeIds = [];

    /** @var int|null Id of a core attribute created by a test, deleted in tearDown */
    private $createdCoreAttributeId;

    /**
     * Deletes the attributes created by the test.
     *
     * @return void
     */
    protected function tearDown(): void
    {
        foreach ($this->createdAttributeIds as $attributeId) {
            \ParticipantAttributeName::model()->delAttribute($attributeId);
        }
        $this->createdAttributeIds = [];
        if ($this->createdCoreAttributeId !== null) {
            // delAttribute() never deletes core attributes
            \Yii::app()->db->createCommand()->delete(
                '{{participant_attribute_names}}',
                'attribute_id = :attribute_id',
                [':attribute_id' => $this->createdCoreAttributeId]
            );
            $this->createdCoreAttributeId = null;
        }
        parent::tearDown();
    }

    /**
     * Inserts a custom attribute without validation, like an attribute saved before names were checked.
     *
     * @param string $defaultName The default name of the attribute
     * @param string $encrypted 'Y' or 'N'
     * @return int The id of the new attribute
     */
    private function insertCustomAttribute($defaultName, $encrypted)
    {
        $attributeId = $this->insertAttributeWithoutValidation($defaultName, $encrypted, 'N');
        $this->createdAttributeIds[] = $attributeId;
        return $attributeId;
    }

    /**
     * Inserts an attribute without validation.
     *
     * @param string $defaultName The default name of the attribute
     * @param string $encrypted 'Y' or 'N'
     * @param string $coreAttribute 'Y' or 'N'
     * @return int The id of the new attribute
     */
    private function insertAttributeWithoutValidation($defaultName, $encrypted, $coreAttribute)
    {
        $attribute = new \ParticipantAttributeName();
        $attribute->setAttributes([
            'attribute_type' => 'TB',
            'defaultname' => $defaultName,
            'visible' => 'TRUE',
            'encrypted' => $encrypted,
            'core_attribute' => $coreAttribute,
        ], false);
        $this->assertTrue($attribute->save(false), 'Saved attribute');
        return (int) $attribute->attribute_id;
    }

    /**
     * Returns a new custom attribute that passes validation, except for the name being tested.
     *
     * @param string $defaultName The default name of the attribute
     * @return \ParticipantAttributeName
     */
    private function newCustomAttribute($defaultName)
    {
        $attribute = new \ParticipantAttributeName();
        $attribute->setAttributes([
            'attribute_type' => 'TB',
            'defaultname' => $defaultName,
            'visible' => 'TRUE',
            'encrypted' => 'N',
            'core_attribute' => 'N',
        ]);
        return $attribute;
    }

    /**
     * The names of the participants table columns are reserved.
     *
     * @return void
     */
    public function testReservedNamesAreParticipantColumns()
    {
        $reservedNames = \ParticipantAttributeName::getReservedNames();
        foreach (['participant_id', 'firstname', 'lastname', 'email'] as $columnName) {
            $this->assertContains($columnName, $reservedNames);
        }
    }

    /**
     * Reserved names are recognised like they are saved: without tags or surrounding spaces, in any case.
     *
     * @return void
     */
    public function testIsReservedName()
    {
        foreach (['email', ' Email ', '<b>FirstName</b>', 'language'] as $name) {
            $this->assertTrue(\ParticipantAttributeName::isReservedName($name), "Name '$name' must be reserved");
        }
        foreach (['', '   ', null, 'email2', 'my email'] as $name) {
            $this->assertFalse(\ParticipantAttributeName::isReservedName($name), "Name '$name' must not be reserved");
        }
    }

    /**
     * The column header of an encrypted custom attribute shows the encryption symbol, an unencrypted one doesn't.
     *
     * @return void
     */
    public function testEncryptedCustomAttributeHeaderShowsEncryptionSymbol()
    {
        $encryptedId = $this->insertCustomAttribute('test20955enc', 'Y');
        $plainId = $this->insertCustomAttribute('test20955plain', 'N');
        // getColumns() names the languages of existing participants, like in an admin request
        \Yii::app()->loadHelper('surveytranslator');

        $headers = [];
        foreach (\Participant::model()->getColumns() as $column) {
            if (isset($column['id'])) {
                $headers[$column['id']] = $column['header'];
            }
        }

        $this->assertStringContainsString('ri-key-2-fill', $headers['ea_' . $encryptedId]);
        $this->assertStringNotContainsString('ri-key-2-fill', $headers['ea_' . $plainId]);
    }

    /**
     * A new custom attribute can't use the name of a participants column, whatever the case or surrounding spaces.
     *
     * @return void
     */
    public function testNewCustomAttributeCantUseReservedName()
    {
        foreach (['firstname', 'lastname', 'email', ' Email ', 'LASTNAME'] as $name) {
            $attribute = $this->newCustomAttribute($name);
            $this->assertFalse($attribute->validate(), "Name '$name' must be refused");
            $this->assertTrue($attribute->hasErrors('defaultname'), "Name '$name' must be refused");
        }
    }

    /**
     * Other names, and a blank default name, are still accepted for a custom attribute.
     *
     * @return void
     */
    public function testNewCustomAttributeCanUseOtherName()
    {
        foreach (['mobile', 'email2', 'my email', ''] as $name) {
            $attribute = $this->newCustomAttribute($name);
            $this->assertTrue($attribute->validate(), "Name '$name' must be accepted");
        }
    }

    /**
     * A custom attribute can't be renamed to the name of a participants column.
     *
     * @return void
     */
    public function testCustomAttributeCantBeRenamedToReservedName()
    {
        $attributeId = $this->insertCustomAttribute('test20955', 'N');
        $model = \ParticipantAttributeName::model()->findByPk($attributeId);

        $this->assertFalse($model->saveAttribute(['attribute_id' => $attributeId, 'defaultname' => 'firstname']));
        $this->assertTrue($model->hasErrors('defaultname'));
        $this->assertSame('test20955', \ParticipantAttributeName::model()->findByPk($attributeId)->defaultname);
    }

    /**
     * An existing attribute that already has a reserved name can still be edited, as long as the name doesn't change.
     *
     * @return void
     */
    public function testExistingAttributeWithReservedNameCanBeEdited()
    {
        $attributeId = $this->insertCustomAttribute('lastname', 'N');
        $model = \ParticipantAttributeName::model()->findByPk($attributeId);

        $this->assertTrue($model->saveAttribute(['attribute_id' => $attributeId, 'defaultname' => 'lastname', 'encrypted' => 'Y']));
        $this->assertSame('Y', \ParticipantAttributeName::model()->findByPk($attributeId)->encrypted);
    }

    /**
     * The encryption settings of the participants columns only come from the core attributes: a custom attribute
     * with the same name as a column must not replace the column's setting.
     *
     * @return void
     */
    public function testParticipantsEncryptionOptionsIgnoreCustomAttributes()
    {
        $coreLastname = \ParticipantAttributeName::model()->findByAttributes(['core_attribute' => 'Y', 'defaultname' => 'lastname']);
        if ($coreLastname === null) {
            // Created by the installer, but may be missing in an old development database
            $this->createdCoreAttributeId = $this->insertAttributeWithoutValidation('lastname', 'N', 'Y');
            $coreLastname = \ParticipantAttributeName::model()->findByPk($this->createdCoreAttributeId);
        }
        $this->insertCustomAttribute('lastname', $coreLastname->encrypted === 'Y' ? 'N' : 'Y');
        $this->insertCustomAttribute('test20955', 'Y');

        $options = \Participant::getParticipantsEncryptionOptions();

        $this->assertSame($coreLastname->encrypted, $options['columns']['lastname']);
        $this->assertArrayNotHasKey('test20955', $options['columns']);
    }
}
