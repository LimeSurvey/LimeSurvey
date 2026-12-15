<?php

namespace ls\tests;

use LimeSurvey\Models\Services\SurveyDetailService;

/**
 * Adding participants from the central participant database with a new attribute
 * marks the survey as changed, so the new editor lists the new attribute.
 *
 * @group participants
 */
class ParticipantCopyNewAttributeTest extends TestBaseClass
{
    /** @var int The central participant attribute copied to the survey */
    private static $attributeId;

    /**
     * Imports a survey with a participant table and creates a central participant attribute.
     *
     * @return void
     */
    public static function setUpBeforeClass(): void
    {
        parent::setUpBeforeClass();
        \Yii::app()->session['loginID'] = 1;
        \Yii::app()->session['adminlang'] = 'en';
        \Yii::app()->user->setId(1);

        self::importSurvey(self::$surveysFolder . '/limesurvey_survey_917744.lss', 1, 191042);
        \Token::createTable(self::$surveyId);
        \Yii::app()->db->schema->refresh();

        $attribute = new \ParticipantAttributeName();
        $attribute->setAttributes([
            'attribute_type' => 'TB',
            'defaultname' => 'cpdbcopynewattribute',
            'visible' => 'TRUE',
            'encrypted' => 'N',
            'core_attribute' => 'N',
        ], false);
        if (!$attribute->save(false)) {
            throw new \Exception('Could not save the participant attribute');
        }
        self::$attributeId = (int) $attribute->attribute_id;

        $attributeLang = new \ParticipantAttributeNameLang();
        $attributeLang->setAttributes([
            'attribute_id' => self::$attributeId,
            'attribute_name' => 'Region',
            'lang' => 'en',
        ], false);
        if (!$attributeLang->save(false)) {
            throw new \Exception('Could not save the participant attribute name');
        }
    }

    /**
     * Deletes the central participant attribute and resets the admin language.
     *
     * @return void
     */
    public static function tearDownAfterClass(): void
    {
        \ParticipantAttributeNameLang::model()->deleteAllByAttributes(['attribute_id' => self::$attributeId]);
        \ParticipantAttributeName::model()->deleteByPk(self::$attributeId);
        unset(\Yii::app()->session['adminlang']);
        parent::tearDownAfterClass();
    }

    /**
     * The new attribute updates the survey's last modified time and clears the cached survey details.
     *
     * @return void
     */
    public function testNewAttributeMarksSurveyAsChanged()
    {
        $surveyDetailService = new SurveyDetailService();
        \Survey::model()->updateByPk(self::$surveyId, ['lastmodified' => '2020-01-01 00:00:00']);
        $surveyDetailService->saveCache(self::$surveyId, ['participantAttributes' => []]);
        $lastTouched = new \ReflectionProperty(SurveyDetailService::class, 'lastTouched');
        $lastTouched->setAccessible(true);
        $lastTouched->setValue(null, []);

        \Participant::model()->copyCPDBAttributesToTokens(
            self::$surveyId,
            [],
            [],
            [self::$attributeId],
            ['overwriteauto' => false, 'overwriteman' => false, 'overwritest' => false, 'createautomap' => false]
        );

        $this->assertContains(
            'attribute_' . self::$attributeId,
            array_keys(getTokenFieldsAndNames(self::$surveyId, true)),
            'The attribute was added to the participant table'
        );
        $this->assertFalse($surveyDetailService->getCache(self::$surveyId), 'The cached survey details were cleared');
        \Survey::model()->resetCache();
        $lastModified = \Survey::model()->findByPk(self::$surveyId)->lastmodified;
        $this->assertGreaterThan('2020-01-01 00:00:00', $lastModified, 'The last modified time was updated');
    }
}
