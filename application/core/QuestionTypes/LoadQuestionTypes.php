<?php

use LimeSurvey\Models\Services\QuestionTypeRegistry;

class LoadQuestionTypes
{
    /**
     * @todo Configure autoloader in composer.json instead of this
     */
    public static function loadAll()
    {
        Yii::import('questiontypes.5PointChoice.*');
        Yii::import('questiontypes.Array10ChoiceQuestions.*');
        Yii::import('questiontypes.Array5ChoiceQuestions.*');
        Yii::import('questiontypes.ArrayFlexibleColumn.*');
        Yii::import('questiontypes.ArrayFlexibleRow.*');
        Yii::import('questiontypes.ArrayMultiFlexNumbers.*');
        Yii::import('questiontypes.ArrayMultiFlexText.*');
        Yii::import('questiontypes.ArrayMultiscale.*');
        Yii::import('questiontypes.ArrayOfIncSameDecQuestions.*');
        Yii::import('questiontypes.ArrayYesUncertainNo.*');
        Yii::import('questiontypes.BoilerplateQuestion.*');
        Yii::import('questiontypes.Date.*');
        Yii::import('questiontypes.DummyQuestion.*');
        Yii::import('questiontypes.Equation.*');
        Yii::import('questiontypes.FileUpload.*');
        Yii::import('questiontypes.GenderDropdown.*');
        Yii::import('questiontypes.HugeFreeText.*');
        Yii::import('questiontypes.Language.*');
        Yii::import('questiontypes.Map.*');
        Yii::import('questiontypes.ListDropdown.*');
        Yii::import('questiontypes.ListRadio.*');
        Yii::import('questiontypes.ListWithComment.*');
        Yii::import('questiontypes.LongFreeText.*');
        Yii::import('questiontypes.MultipleChoice.*');
        Yii::import('questiontypes.MultipleChoiceWithComments.*');
        Yii::import('questiontypes.MultipleNumericalQuestion.*');
        Yii::import('questiontypes.MultipleShortText.*');
        Yii::import('questiontypes.Numerical.*');
        Yii::import('questiontypes.RankingStyle.*');
        Yii::import('questiontypes.ShortFreeText.*');
        Yii::import('questiontypes.YesNoRadio.*');
    }

    /**
     * Imports the classes of the given question type, see QuestionTypeRegistry::getImplementation().
     * For an unknown type, the classes of the dummy question are imported.
     *
     * @param string|null $type Question type code
     * @return void
     * @throws InvalidArgumentException If the import alias of the type is invalid, e.g. a plugin type whose alias
     *      root isn't set: The callers handle it like a missing class, see QuestionTypeRegistry::getImplementationClass()
     */
    public static function load($type)
    {
        $implementation = (new QuestionTypeRegistry())->getImplementation((string) $type);
        if ($implementation === null) {
            Yii::import('questiontypes.DummyQuestion.*');
        } elseif (!empty($implementation['import'])) {
            try {
                Yii::import($implementation['import']);
            } catch (CException $exception) {
                throw new InvalidArgumentException(
                    sprintf(
                        'The classes of question type "%s" can not be imported: %s',
                        (string) $type,
                        $exception->getMessage()
                    ),
                    0,
                    $exception
                );
            }
        }
    }
}
