<?php

namespace ls\tests;

/**
 * Survey option getters on a survey that was not loaded from the database (new Survey()),
 * where the inherited options are not set by afterFind.
 */
class SurveyUnsavedOptionsTest extends TestBaseClass
{
    /** @var \SurveysGroups */
    private static $group;

    /** @var \SurveysGroupsettings */
    private static $groupSettings;

    /** @var \SurveysGroupsettings */
    private static $globalSettings;

    /**
     * Create a survey group whose settings are the opposite of the global settings,
     * so a value taken from the group can't come from the global settings by chance.
     * @return void
     */
    public static function setUpBeforeClass(): void
    {
        parent::setUpBeforeClass();

        self::$globalSettings = \SurveysGroupsettings::model()->findByPk(0);

        $group = new \SurveysGroups();
        $group->name = 'unsaved_options_' . uniqid();
        $group->sortorder = 0;
        $group->created_by = 1;
        $group->title = 'Unsaved survey options group';
        $group->owner_id = 1;
        $group->alwaysavailable = 1;
        $group->save();
        self::$group = $group;

        $groupSettings = new \SurveysGroupsettings();
        $groupSettings->setToInherit();
        $groupSettings->gsid = $group->gsid;
        $groupSettings->allowsave = self::opposite(self::$globalSettings->allowsave);
        $groupSettings->datestamp = self::opposite(self::$globalSettings->datestamp);
        $groupSettings->save(false);
        self::$groupSettings = $groupSettings;
    }

    /**
     * Delete the survey group and its settings.
     * @return void
     */
    public static function tearDownAfterClass(): void
    {
        self::$groupSettings->delete();
        self::$group->delete();
        parent::tearDownAfterClass();
    }

    /**
     * The getters return the value inherited from the survey group or the global settings,
     * or the survey's own value, without a warning about the options not being set.
     * @return void
     */
    public function testGettersResolveInheritedValues()
    {
        $survey = new \Survey();
        $survey->gsid = (int) self::$group->gsid;
        $survey->allowsave = 'I';
        $survey->datestamp = 'I';
        $survey->anonymized = 'I';
        $survey->ipaddr = 'Y';
        $this->assertNull($survey->oOptions);

        $this->assertSame(self::$groupSettings->allowsave === 'Y', $survey->getIsAllowSave(), 'allowsave from the survey group');
        $this->assertSame(self::$groupSettings->datestamp === 'Y', $survey->getIsDateStamp(), 'datestamp from the survey group');
        $this->assertSame(self::$globalSettings->anonymized === 'Y', $survey->getIsAnonymized(), 'anonymized from the global settings');
        $this->assertTrue($survey->getIsIpAddr(), 'ipaddr set on the survey');
    }

    /**
     * Changes to the survey after a getter was called are taken into account:
     * the resolved options are kept, but resolved again when the group or an option changed.
     * @return void
     */
    public function testGettersFollowLaterChanges()
    {
        $survey = new \Survey();
        $survey->gsid = (int) self::$group->gsid;
        $survey->allowsave = 'I';
        $expectedFromGroup = self::$groupSettings->allowsave === 'Y';
        $this->assertSame($expectedFromGroup, $survey->getIsAllowSave(), 'allowsave from the survey group');

        $survey->allowsave = $expectedFromGroup ? 'N' : 'Y';
        $this->assertSame(!$expectedFromGroup, $survey->getIsAllowSave(), 'allowsave changed on the survey');

        $survey->allowsave = 'I';
        $survey->gsid = 0;
        $this->assertSame(self::$globalSettings->allowsave === 'Y', $survey->getIsAllowSave(), 'allowsave from the global settings after changing the group');
    }

    /**
     * Saving the survey group's settings is taken into account by a survey that already resolved them.
     * @return void
     */
    public function testGettersFollowGroupSettingsChanges()
    {
        $survey = new \Survey();
        $survey->gsid = (int) self::$group->gsid;
        $survey->allowsave = 'I';
        $groupAllowSave = self::$groupSettings->allowsave;
        $this->assertSame($groupAllowSave === 'Y', $survey->getIsAllowSave(), 'allowsave from the survey group');

        self::$groupSettings->allowsave = self::opposite($groupAllowSave);
        try {
            self::$groupSettings->save(false);
            $this->assertSame($groupAllowSave !== 'Y', $survey->getIsAllowSave(), 'allowsave after the survey group changed');
        } finally {
            self::$groupSettings->allowsave = $groupAllowSave;
            self::$groupSettings->save(false);
        }
    }

    /**
     * The getters don't set oOptions or aOptions, so code reading them directly doesn't get
     * values that are outdated after a later change.
     * @return void
     */
    public function testGettersDontSetTheOptions()
    {
        $survey = new \Survey();
        $survey->gsid = (int) self::$group->gsid;
        $survey->allowsave = 'I';
        $survey->getIsAllowSave();

        $this->assertNull($survey->oOptions);
        $this->assertSame([], $survey->aOptions);
    }

    /**
     * Options set explicitly on a new survey (as the new survey page does, showing the inherited values)
     * don't stop the getters from following later changes.
     * @return void
     */
    public function testGettersIgnoreOptionsSetOnNewSurvey()
    {
        $survey = new \Survey();
        $survey->gsid = (int) self::$group->gsid;
        $survey->allowsave = 'I';
        $survey->bShowRealOptionValues = false;
        $survey->setOptions();

        $survey->allowsave = self::opposite(self::$groupSettings->allowsave);
        $this->assertSame($survey->allowsave === 'Y', $survey->getIsAllowSave());
    }

    /**
     * After the survey was saved, the getters still follow changes made since the last call.
     * @return void
     */
    public function testGettersFollowChangesAfterSave()
    {
        $survey = new \Survey();
        $survey->gsid = (int) self::$group->gsid;
        $survey->allowsave = 'I';
        $survey->getIsAllowSave();

        $survey->allowsave = self::opposite(self::$groupSettings->allowsave);
        // What save() changes on the model, without needing a complete survey
        $survey->setIsNewRecord(false);
        $this->assertSame($survey->allowsave === 'Y', $survey->getIsAllowSave());
    }

    /**
     * Resolving the options of a survey doesn't change the options of the cached group settings.
     * @return void
     */
    public function testGroupOptionsNotChanged()
    {
        $groupInstance = \SurveysGroupsettings::getInstance((int) self::$group->gsid);
        $groupAllowSave = $groupInstance->oOptions->allowsave;

        $survey = new \Survey();
        $survey->gsid = (int) self::$group->gsid;
        $survey->allowsave = self::opposite($groupAllowSave);
        $survey->getIsAllowSave();

        $this->assertSame($groupAllowSave, $groupInstance->oOptions->allowsave);
        $this->assertSame($groupAllowSave, \SurveysGroupsettings::getInstance((int) self::$group->gsid)->oOptions->allowsave);
    }

    /**
     * The old allowjumps attribute sets the question index, also before the options are set.
     * @return void
     */
    public function testAllowjumpsSetsQuestionIndex()
    {
        $survey = new \Survey();
        $survey->allowjumps = 'Y';
        $this->assertSame(1, $survey->questionindex);

        $survey->setOptions($survey->gsid);
        $survey->allowjumps = 'N';
        $this->assertSame(0, $survey->questionindex);
        $this->assertSame(0, $survey->oOptions->questionindex);
        $this->assertSame(0, $survey->aOptions['questionindex']);
        $this->assertSame(gT("Disabled"), $survey->oOptionLabels->questionindex);
    }

    /**
     * An inherited theme resolves to the global theme instead of throwing.
     * @return void
     */
    public function testTemplateEffectiveNameResolvesInheritedTheme()
    {
        $survey = new \Survey();
        $survey->gsid = (int) self::$group->gsid;
        $survey->template = 'inherit';

        // Global settings replace a missing or inherited theme with the default theme
        $globalTemplate = \SurveysGroupsettings::getInstance(0)->oOptions->template;
        $this->assertSame($globalTemplate, $survey->getTemplateEffectiveName());
    }

    /**
     * Get the opposite of a Y/N setting.
     * @param string $value 'Y' or 'N'
     * @return string 'N' for 'Y', 'Y' otherwise
     */
    private static function opposite($value)
    {
        return $value === 'Y' ? 'N' : 'Y';
    }
}
