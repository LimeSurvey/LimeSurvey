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
     * Changes to the survey after a getter was called are taken into account,
     * as the options of a survey that was not loaded are not stored.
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
        $this->assertNull($survey->oOptions);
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
