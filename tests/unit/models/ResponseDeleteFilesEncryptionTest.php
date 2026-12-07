<?php

namespace ls\tests;

use Yii;

/**
 * Deleting the uploaded files of a response saves the file information again (#19645) :
 * with hardened encryption, it must stay encrypted with the hardened method.
 */
class ResponseDeleteFilesEncryptionTest extends TestBaseClass
{
    /** @var string response column of the file upload question */
    private static $fileColumn;

    public static function setUpBeforeClass(): void
    {
        parent::setUpBeforeClass();
        self::importSurvey(self::$surveysFolder . '/limesurvey_survey_561859.lss');
        $question = \Question::model()->findByAttributes([
            'sid' => self::$surveyId,
            'type' => \Question::QT_VERTICAL_FILE_UPLOAD,
            'parent_qid' => 0,
        ]);
        \Question::model()->updateByPk($question->qid, ['encrypted' => 'Y']);
        \Survey::model()->updateByPk(self::$surveyId, ['encryption_method' => 'H']);
        \Survey::model()->resetCache();
        self::$fileColumn = "Q{$question->qid}";

        $activator = new \SurveyActivator(\Survey::model()->findByPk(self::$surveyId));
        $activator->activate();
        Yii::app()->db->schema->refresh();
        /* Response_<sid> keeps the columns of a deleted survey activated before with the same id */
        \Response::model(self::$surveyId)->refreshMetaData();
    }

    /** The file information saved after the deletion is encrypted with the hardened method (hexadecimal, not base64). */
    public function testDeletedFileInformationStaysHardened(): void
    {
        $uploadDir = Yii::app()->getConfig('uploaddir') . '/surveys/' . self::$surveyId . '/files/';
        if (!is_dir($uploadDir)) {
            mkdir($uploadDir, 0777, true);
        }
        $filename = 'fu_' . uniqid();
        file_put_contents($uploadDir . $filename, 'test');
        $files = [['title' => '', 'comment' => '', 'size' => '1', 'name' => 'test.txt', 'filename' => $filename, 'ext' => 'txt']];

        $table = '{{responses_' . self::$surveyId . '}}';
        Yii::app()->db->createCommand()->insert($table, [
            'startlanguage' => 'en',
            self::$fileColumn => \LSActiveRecord::encryptSingle(json_encode($files), 'H'),
        ]);
        $responseId = (int) getLastInsertID($table);

        [$success, $errors] = \Response::model(self::$surveyId)->findByPk($responseId)->deleteFilesAndFilename();

        $this->assertSame(1, $success, json_encode($errors));
        $stored = Yii::app()->db->createCommand()
            ->select(self::$fileColumn)
            ->from($table)
            ->where('id = :id', [':id' => $responseId])
            ->queryScalar();
        $this->assertTrue(ctype_xdigit($stored), 'Hardened : hexadecimal, Basic would be base64.');
        $this->assertStringContainsString('(' . gT('deleted') . ')', \LSActiveRecord::decryptSingle($stored, 'H'));
    }
}
