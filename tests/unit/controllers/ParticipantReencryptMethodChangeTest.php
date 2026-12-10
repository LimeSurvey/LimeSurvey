<?php

namespace ls\tests\controllers;

use ls\tests\DummyController;
use ls\tests\TestBaseClass;
use Participant;
use ParticipantAttributeName;
use Yii;

/**
 * Re-encryption and duplicate index update of the central participant database in several runs (CPDB_reencrypt_limit) :
 * if CPDB_encryption_method or CPDB_duplicatefinder_bits changed since the first run, it stops and must be restarted (#19645).
 */
class ParticipantReencryptMethodChangeTest extends TestBaseClass
{
    /** @var string[] */
    private $createdParticipantIds = [];

    /** @var mixed */
    private $encryptionMethod;

    /** @var mixed */
    private $backupDuplicateFinderBits;

    /** @var mixed */
    private $backupReencryptLimit;

    /** @var \CDbTransaction the maintenance operations change every participant : rolled back after each test */
    private $transaction;

    protected function setUp(): void
    {
        parent::setUp();
        Yii::import('application.controllers.admin.ParticipantsAction', true);
        Yii::app()->setController(new DummyController('dummyid'));
        Yii::app()->session['loginID'] = 1;
        Yii::app()->user->setId(1);
        Yii::app()->session['aFlashMessage'] = [];
        $_SERVER['REQUEST_METHOD'] = 'POST';
        $this->encryptionMethod = Yii::app()->getConfig('CPDB_encryption_method');
        $this->backupDuplicateFinderBits = Yii::app()->getConfig('CPDB_duplicatefinder_bits');
        $this->backupReencryptLimit = Yii::app()->getConfig('CPDB_reencrypt_limit');
        /* All participants in one run */
        Yii::app()->setConfig('CPDB_reencrypt_limit', 0);
        $this->transaction = Yii::app()->db->beginTransaction();

        $participant = new Participant();
        $participant->participant_id = Participant::genUuid();
        $participant->firstname = 'Sara';
        $participant->blacklisted = 'N';
        $participant->owner_uid = 1;
        $participant->created_by = 1;
        $this->assertTrue($participant->encryptSave());
        $this->createdParticipantIds[] = $participant->participant_id;
    }

    protected function tearDown(): void
    {
        $this->transaction->rollback();
        Yii::app()->setConfig('CPDB_encryption_method', $this->encryptionMethod);
        Yii::app()->user->setState('currentReencryptLastParticipantId', null);
        Yii::app()->user->setState('currentReencryptMethod', null);
        Yii::app()->user->setState('currentReencryptFailed', null);
        Yii::app()->user->setState('currentDuplicateFinderInvalidParticipantId', null);
        Yii::app()->user->setState('currentDuplicateFinderBits', null);
        Yii::app()->user->setState('currentDuplicateFinderFailed', null);
        Yii::app()->setConfig('CPDB_duplicatefinder_bits', $this->backupDuplicateFinderBits);
        Yii::app()->setConfig('CPDB_reencrypt_limit', $this->backupReencryptLimit);
        Yii::app()->session['aFlashMessage'] = [];
        $_SERVER['REQUEST_METHOD'] = 'GET';
        parent::tearDown();
    }

    /** @return string[] the flash messages */
    private function getFlashMessages(): array
    {
        return array_column((array) Yii::app()->session['aFlashMessage'], 'message');
    }

    /** A run resumed with another method stops : the cursor is cleared, nothing is processed. */
    public function testResumedRunWithAnotherMethodStops(): void
    {
        Yii::app()->user->setState('currentReencryptLastParticipantId', '0');
        Yii::app()->user->setState('currentReencryptMethod', 'B');
        Yii::app()->setConfig('CPDB_encryption_method', 'H');

        (new \ParticipantsAction('dummy'))->reencryptParticipantData();

        $this->assertNull(Yii::app()->user->getState('currentReencryptLastParticipantId'));
        $this->assertNull(Yii::app()->user->getState('currentReencryptMethod'));
        $this->assertContains(
            'The encryption method changed during the re-encryption. Please restart the re-encryption from the first participant.',
            $this->getFlashMessages()
        );
        $this->assertNotContains('All participant data have been re-encrypted.', $this->getFlashMessages());
    }

    /** A complete run with the same method ends normally and clears its state. */
    public function testCompleteRunClearsTheState(): void
    {
        Yii::app()->setConfig('CPDB_encryption_method', 'H');

        (new \ParticipantsAction('dummy'))->reencryptParticipantData();

        $this->assertNull(Yii::app()->user->getState('currentReencryptLastParticipantId'));
        $this->assertNull(Yii::app()->user->getState('currentReencryptMethod'));
        $this->assertContains('All participant data have been re-encrypted.', $this->getFlashMessages());
    }

    /** Failures of a previous batch are reported at the end of the run, not "all re-encrypted". */
    public function testCompleteRunReportsFailuresOfPreviousBatches(): void
    {
        Yii::app()->user->setState('currentReencryptLastParticipantId', '0');
        Yii::app()->user->setState('currentReencryptMethod', 'H');
        Yii::app()->user->setState('currentReencryptFailed', 2);
        Yii::app()->setConfig('CPDB_encryption_method', 'H');

        (new \ParticipantsAction('dummy'))->reencryptParticipantData();

        $this->assertNull(Yii::app()->user->getState('currentReencryptFailed'));
        $this->assertNotContains('All participant data have been re-encrypted.', $this->getFlashMessages());
        $this->assertContains('2 participants could not be saved, see the error log.', $this->getFlashMessages());
    }

    /** An encrypted extra attribute is not a participants column : the core save must not use it. */
    public function testCompleteRunWithEncryptedExtraAttribute(): void
    {
        /* Only the extra attribute is encrypted, whatever the configuration of the test environment (rolled back in tearDown) */
        Yii::app()->db->createCommand()->update('{{participant_attribute_names}}', ['encrypted' => 'N'], "core_attribute = 'Y'");
        $attributeName = new ParticipantAttributeName();
        $attributeName->attribute_type = 'TB';
        $attributeName->defaultname = 'reencryptextra';
        $attributeName->visible = 'TRUE';
        $attributeName->encrypted = 'Y';
        $attributeName->core_attribute = 'N';
        $this->assertTrue($attributeName->save());
        $basicValue = \LSActiveRecord::encryptSingle('extra value', 'B');
        Yii::app()->db->createCommand()->insert('{{participant_attribute}}', [
            'participant_id' => $this->createdParticipantIds[0],
            'attribute_id' => $attributeName->attribute_id,
            'value' => $basicValue,
        ]);
        Yii::app()->setConfig('CPDB_encryption_method', 'H');

        (new \ParticipantsAction('dummy'))->reencryptParticipantData();

        $this->assertContains('All participant data have been re-encrypted.', $this->getFlashMessages());
        $storedValue = Yii::app()->db->createCommand()
            ->select('value')
            ->from('{{participant_attribute}}')
            ->where(
                'participant_id = :participant_id AND attribute_id = :attribute_id',
                [':participant_id' => $this->createdParticipantIds[0], ':attribute_id' => $attributeName->attribute_id]
            )
            ->queryScalar();
        $this->assertNotSame($basicValue, $storedValue, 'Re-encrypted with the hardened method.');
        $this->assertSame('extra value', \LSActiveRecord::decryptSingle($storedValue, 'H'));
    }

    /**
     * A participant with an extra attribute value that can not be decrypted is reported as failed only:
     * the progress message of the batch does not count this participant as re-encrypted too.
     */
    public function testParticipantWithUndecryptableAttributeIsNotCountedAsReencrypted(): void
    {
        /* First participant of the run, the participant of setUp is left for the next batch */
        $participant = new Participant();
        $participant->participant_id = '00000000-0000-0000-0000-000000000000';
        $participant->firstname = 'Kyle';
        $participant->blacklisted = 'N';
        $participant->owner_uid = 1;
        $participant->created_by = 1;
        $this->assertTrue($participant->encryptSave());
        $attributeName = new ParticipantAttributeName();
        $attributeName->attribute_type = 'TB';
        $attributeName->defaultname = 'reencryptundecryptable';
        $attributeName->visible = 'TRUE';
        $attributeName->encrypted = 'Y';
        $attributeName->core_attribute = 'N';
        $this->assertTrue($attributeName->save());
        Yii::app()->db->createCommand()->insert('{{participant_attribute}}', [
            'participant_id' => $participant->participant_id,
            'attribute_id' => $attributeName->attribute_id,
            'value' => 'not encrypted',
        ]);
        Yii::app()->setConfig('CPDB_encryption_method', 'H');
        Yii::app()->setConfig('CPDB_reencrypt_limit', 1);

        (new \ParticipantsAction('dummy'))->reencryptParticipantData();

        $remaining = Participant::model()->count(
            'participant_id > :participantId',
            [':participantId' => $participant->participant_id]
        );
        $this->assertGreaterThan(0, $remaining, 'The run is not complete.');
        $this->assertContains(
            sprintf('%s participant data have been re-encrypted; %s still need to be re-encrypted.', 0, $remaining),
            $this->getFlashMessages()
        );
        $this->assertContains('1 participants could not be saved, see the error log.', $this->getFlashMessages());
    }

    /** A duplicate index update resumed with another size stops : the cursor is cleared, nothing is processed. */
    public function testResumedDuplicateFinderRunWithAnotherSizeStops(): void
    {
        Yii::app()->user->setState('currentDuplicateFinderInvalidParticipantId', '0');
        Yii::app()->user->setState('currentDuplicateFinderBits', 64);
        Yii::app()->setConfig('CPDB_duplicatefinder_bits', 128);

        (new \ParticipantsAction('dummy'))->recalculateDuplicateFinder();

        $this->assertNull(Yii::app()->user->getState('currentDuplicateFinderInvalidParticipantId'));
        $this->assertNull(Yii::app()->user->getState('currentDuplicateFinderBits'));
        $this->assertContains(
            'The duplicate index size changed during the update. Please restart the update from the first participant.',
            $this->getFlashMessages()
        );
        $this->assertNotContains('All participant duplicate indexes are up to date.', $this->getFlashMessages());
    }

    /** A complete duplicate index update with the same size ends normally and clears its state. */
    public function testCompleteDuplicateFinderRunClearsTheState(): void
    {
        /* Duplicate index enabled, whatever the configuration of the test environment */
        Yii::app()->setConfig('CPDB_duplicatefinder_bits', 128);
        Participant::model()->updateByPk($this->createdParticipantIds, ['duplicatefinder' => '']);

        (new \ParticipantsAction('dummy'))->recalculateDuplicateFinder();

        $this->assertNull(Yii::app()->user->getState('currentDuplicateFinderInvalidParticipantId'));
        $this->assertNull(Yii::app()->user->getState('currentDuplicateFinderBits'));
        $this->assertContains('All participant duplicate indexes are up to date.', $this->getFlashMessages());
    }
}
