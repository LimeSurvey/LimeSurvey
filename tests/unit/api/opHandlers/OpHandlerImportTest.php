<?php

namespace ls\tests\unit\api\opHandlers;

use LimeSurvey\Api\Command\V1\SurveyPatch\OpHandlerImport;
use LimeSurvey\Models\Services\SurveyActivate;
use LimeSurvey\ObjectPatch\Op\OpStandard;
use ls\tests\TestBaseClass;

/**
 * @testdox OpHandlerImport
 */
class OpHandlerImportTest extends TestBaseClass
{
    /** @var string An archived participant table created during the test. */
    private const ARCHIVE_TABLE = '{{old_tokens_123456_20260301000000}}';

    /**
     * Drops the archive table the test created.
     *
     * @return void
     */
    protected function tearDown(): void
    {
        $db = \Yii::app()->db;
        $db->schema->refresh();
        if ($db->schema->getTable(self::ARCHIVE_TABLE) !== null) {
            $db->createCommand()->dropTable(self::ARCHIVE_TABLE);
            $db->schema->refresh();
        }
        parent::tearDown();
    }

    /**
     * @testdox restores only the archives the permission was checked for
     *
     * An archive created after the check, e.g. by another user's access mode
     * switch, is not restored without the participant permission.
     *
     * @return void
     */
    public function testRestoresOnlyTheCheckedArchives(): void
    {
        $db = \Yii::app()->db;
        $surveyActivate = $this->createMock(SurveyActivate::class);
        $surveyActivate->expects($this->once())
            ->method('checkRestorePermission')
            ->with(123456, $this->isType('array'))
            ->willReturnCallback(function () use ($db): void {
                // Created right after the check
                $db->createCommand()->createTable(self::ARCHIVE_TABLE, ['tid' => 'pk']);
                $db->schema->refresh();
            });
        $surveyActivate->expects($this->once())
            ->method('restoreData')
            ->with(
                123456,
                20260301000000,
                false,
                $this->callback(fn($archives): bool => is_array($archives) && !isset($archives['tokens']))
            )
            ->willReturn(true);

        $op = OpStandard::factory(
            'importResponses',
            'update',
            123456,
            ['timestamp' => 20260301000000, 'preserveIDs' => false],
            ['id' => 123456]
        );
        (new OpHandlerImport($surveyActivate))->handle($op);
    }
}
