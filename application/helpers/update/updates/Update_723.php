<?php

namespace LimeSurvey\Helpers\Update;

use Yii;

class Update_723 extends DatabaseUpdateBase
{
    /** A secretbox ciphertext holds at least the 16 byte MAC, which is 24 base64 characters */
    private const MIN_CIPHERTEXT_LENGTH = 24;

    /** Capacity of a MySQL TEXT column in bytes */
    private const MYSQL_TEXT_MAX_BYTES = 65535;

    private const BATCH_SIZE = 1000;

    /** @var bool */
    private $isMysql = false;

    /** @var bool Whether the current key decrypted at least one stored value */
    private $currentKeyWorks = false;

    /** @var int Values that look like a ciphertext but cannot be decrypted */
    private $undecryptableCount = 0;

    /**
     * Encrypts values of encrypted participant attributes that were stored unencrypted
     *
     * A CSV import into the central participant database with the overwrite option saved these values without
     * encryption (issue #20884), and decrypting them failed. Values that look like a ciphertext but cannot be
     * decrypted are only encrypted if the current key decrypted another stored value: With a wrong key, they may be
     * valid ciphertexts, so they are left unchanged and logged.
     *
     * @return void
     */
    #[\Override]
    public function up()
    {
        $attributeIds = $this->db->createCommand()
            ->select('attribute_id')
            ->from('{{participant_attribute_names}}')
            ->where("encrypted = 'Y' AND core_attribute <> 'Y'")
            ->queryColumn();
        if (empty($attributeIds) || !Yii::app()->sodium->bLibraryExists) {
            return;
        }
        $this->isMysql = in_array($this->db->getDriverName(), ['mysql', 'mysqli'], true);
        $this->forEachRow($attributeIds, [$this, 'encryptPlainText']);
        if ($this->undecryptableCount === 0) {
            return;
        }
        if (!$this->currentKeyWorks) {
            Yii::log(
                sprintf(
                    '%d participant attribute values cannot be decrypted with the current key, left unchanged',
                    $this->undecryptableCount
                ),
                \CLogger::LEVEL_WARNING,
                'application.update'
            );
            return;
        }
        $this->forEachRow($attributeIds, [$this, 'encryptUndecryptable']);
    }

    /**
     * @param array $attributeIds
     * @param callable $callback Called with the attribute ID and the row
     * @return void
     */
    private function forEachRow(array $attributeIds, callable $callback): void
    {
        foreach ($attributeIds as $attributeId) {
            $lastParticipantId = null;
            do {
                $command = $this->db->createCommand()
                    ->select('participant_id, value')
                    ->from('{{participant_attribute}}')
                    ->where('attribute_id = :attribute_id', [':attribute_id' => $attributeId])
                    ->order('participant_id')
                    ->limit(self::BATCH_SIZE);
                if ($lastParticipantId !== null) {
                    $command->andWhere(
                        'participant_id > :last_participant_id',
                        [':last_participant_id' => $lastParticipantId]
                    );
                }
                $rows = $command->queryAll();
                foreach ($rows as $row) {
                    $callback($attributeId, $row);
                }
                if (!empty($rows)) {
                    $lastParticipantId = end($rows)['participant_id'];
                }
            } while (count($rows) === self::BATCH_SIZE);
        }
    }

    /**
     * Encrypts values that cannot be a ciphertext and counts the ones that look like one but cannot be decrypted
     *
     * @param int|string $attributeId
     * @param array $row participant_id and value
     * @return void
     */
    private function encryptPlainText($attributeId, array $row): void
    {
        $value = (string) $row['value'];
        if ($value === '' || $value === 'null') {
            return;
        }
        if (!$this->canBeCiphertext($value)) {
            $this->writeEncrypted($attributeId, $row);
            return;
        }
        if ($this->decryptsWith('sodium', $value)) {
            $this->currentKeyWorks = true;
        } elseif (!$this->decryptsWithOldKey($value)) {
            $this->undecryptableCount++;
        }
    }

    /**
     * Encrypts values that look like a ciphertext but cannot be decrypted, once the current key is known to work
     *
     * @param int|string $attributeId
     * @param array $row participant_id and value
     * @return void
     */
    private function encryptUndecryptable($attributeId, array $row): void
    {
        $value = (string) $row['value'];
        if (
            !$this->canBeCiphertext($value)
            || $this->decryptsWith('sodium', $value)
            || $this->decryptsWithOldKey($value)
        ) {
            return;
        }
        $this->writeEncrypted($attributeId, $row);
    }

    /**
     * @param int|string $attributeId
     * @param array $row participant_id and value
     * @return void
     */
    private function writeEncrypted($attributeId, array $row): void
    {
        $encrypted = Yii::app()->sodium->encrypt((string) $row['value']);
        if ($this->isMysql && strlen($encrypted) > self::MYSQL_TEXT_MAX_BYTES) {
            Yii::log(
                sprintf(
                    'Participant attribute %s of participant %s is too long to be encrypted, left unchanged',
                    $attributeId,
                    $row['participant_id']
                ),
                \CLogger::LEVEL_WARNING,
                'application.update'
            );
            return;
        }
        $this->db->createCommand()->update(
            '{{participant_attribute}}',
            ['value' => $encrypted],
            'participant_id = :participant_id AND attribute_id = :attribute_id AND value = :old_value',
            [
                ':participant_id' => $row['participant_id'],
                ':attribute_id' => $attributeId,
                ':old_value' => $row['value'],
            ]
        );
    }

    /**
     * @param string $value
     * @return bool
     */
    private function canBeCiphertext(string $value): bool
    {
        return strlen($value) >= self::MIN_CIPHERTEXT_LENGTH
            && strlen($value) % 4 === 0
            && preg_match('/^[A-Za-z0-9+\/]+={0,2}\z/', $value) === 1;
    }

    /**
     * The old key only exists if encryption was used before LimeSurvey 4.5; otherwise the component would create one
     *
     * @param string $value
     * @return bool
     */
    private function decryptsWithOldKey(string $value): bool
    {
        return !empty(Yii::app()->getConfig('encryptionkeypair')) && $this->decryptsWith('sodiumOld', $value);
    }

    /**
     * @param string $component sodium or sodiumOld
     * @param string $value
     * @return bool
     */
    private function decryptsWith(string $component, string $value): bool
    {
        try {
            Yii::app()->$component->decrypt($value);
            return true;
        } catch (\Throwable $e) {
            return false;
        }
    }
}
