<?php

namespace ls\tests\unit\helpers;

use LimeExpressionManager;
use ls\tests\TestBaseClass;
use ReflectionMethod;

/**
 * Tests which posted files a file upload answer may keep (issue #20954):
 * pending uploads of the session are moved into the response, saved files of
 * the response are kept, everything else is dropped.
 *
 * @group fileupload
 */
class FilterPostedUploadFilesTest extends TestBaseClass
{
    /** @var string Temp upload directory of the test, with a trailing separator */
    private $tmpDir;

    /** @var string Saved files directory of the test, with a trailing separator */
    private $targetDir;

    public function setUp(): void
    {
        parent::setUp();
        $baseDir = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'ls_upload_test_' . bin2hex(random_bytes(6));
        $this->tmpDir = $baseDir . DIRECTORY_SEPARATOR . 'upload' . DIRECTORY_SEPARATOR;
        $this->targetDir = $baseDir . DIRECTORY_SEPARATOR . 'files' . DIRECTORY_SEPARATOR;
        mkdir($this->tmpDir, 0777, true);
    }

    public function tearDown(): void
    {
        $baseDir = dirname($this->tmpDir);
        if (is_dir($baseDir)) {
            $iterator = new \RecursiveIteratorIterator(
                new \RecursiveDirectoryIterator($baseDir, \FilesystemIterator::SKIP_DOTS),
                \RecursiveIteratorIterator::CHILD_FIRST
            );
            foreach ($iterator as $item) {
                $item->isDir() ? rmdir($item->getPathname()) : unlink($item->getPathname());
            }
            rmdir($baseDir);
        }
        parent::tearDown();
    }

    /**
     * Calls the private LimeExpressionManager::filterPostedUploadFiles() with a posted JSON answer.
     *
     * @param string $postedJson the posted answer
     * @param string[] $previousSavedNames the saved file names already in the response
     * @param string[] $sessionUploads the file names returned by successful uploads in the session
     * @return \stdClass[] the kept files
     */
    private function filter(string $postedJson, array $previousSavedNames = [], array $sessionUploads = []): array
    {
        $method = new ReflectionMethod(LimeExpressionManager::class, 'filterPostedUploadFiles');
        return $method->invoke(null, json_decode($postedJson), $previousSavedNames, $sessionUploads, $this->tmpDir, $this->targetDir);
    }

    /**
     * @testdox A file a plugin stored itself during an upload of this session is kept as is
     */
    public function testPluginStoredUploadOfThisSessionIsKept()
    {
        $kept = $this->filter(
            '[{"name":"a.txt","filename":"fu_plugin","size":1},{"name":"b.txt","filename":"plugin_file","size":1},'
            . '{"name":"c.txt","filename":"fu_foreign","size":1}]',
            [],
            ['fu_plugin', 'plugin_file']
        );

        // Kept under the same name, without moving anything; the foreign name is still dropped
        $this->assertSame(['fu_plugin', 'plugin_file'], array_column($kept, 'filename'));
        $this->assertDirectoryDoesNotExist($this->targetDir);
    }

    /**
     * @testdox A pending upload is moved into the response under a new fu_ name
     */
    public function testPendingUploadIsMovedIntoResponse()
    {
        file_put_contents($this->tmpDir . 'futmp_abc123_txt', 'content');

        $kept = $this->filter('[{"name":"report.txt","filename":"futmp_abc123_txt","size":"7.5"}]');

        $this->assertCount(1, $kept);
        $this->assertStringStartsWith('fu_', $kept[0]->filename);
        $this->assertFileExists($this->targetDir . $kept[0]->filename);
        $this->assertFileDoesNotExist($this->tmpDir . 'futmp_abc123_txt');
        $this->assertSame(7.5, $kept[0]->size);
    }

    /**
     * @testdox A pending upload a plugin renamed during an upload of this session is moved into the response
     */
    public function testPluginRenamedPendingUploadIsMoved()
    {
        file_put_contents($this->tmpDir . 'fu_custom', 'content');

        $kept = $this->filter('[{"name":"a.txt","filename":"fu_custom","size":1}]', [], ['fu_custom']);

        $this->assertCount(1, $kept);
        $this->assertNotSame('fu_custom', $kept[0]->filename);
        $this->assertStringStartsWith('fu_', $kept[0]->filename);
        $this->assertFileExists($this->targetDir . $kept[0]->filename);
        $this->assertFileDoesNotExist($this->tmpDir . 'fu_custom');
    }

    /**
     * @testdox A temp file with another name is not moved when it was not uploaded in this session
     */
    public function testUnregisteredTempFileIsNotMoved()
    {
        file_put_contents($this->tmpDir . 'fu_custom', 'content');

        $kept = $this->filter('[{"name":"a.txt","filename":"fu_custom","size":1}]');

        $this->assertSame([], $kept);
        $this->assertFileExists($this->tmpDir . 'fu_custom');
    }

    /**
     * @testdox A saved file of the response is kept, a foreign saved file name is dropped
     */
    public function testOnlyOwnSavedFilesAreKept()
    {
        $kept = $this->filter(
            '[{"name":"a.txt","filename":"fu_own","size":1},{"name":"b.txt","filename":"fu_foreign","size":1}]',
            ['fu_own']
        );

        $this->assertSame(['fu_own'], array_column($kept, 'filename'));
    }

    /**
     * @testdox A file name pointing to the temp directory itself or to a subdirectory moves nothing
     */
    public function testTempDirectoryAndSubdirectoriesAreNotMoved()
    {
        // Another participant's pending upload, and a pending-looking file in a subdirectory
        file_put_contents($this->tmpDir . 'futmp_other_txt', 'content');
        mkdir($this->tmpDir . 'futmp_dir');
        file_put_contents($this->tmpDir . 'futmp_dir' . DIRECTORY_SEPARATOR . 'futmp_inner_txt', 'content');

        $kept = $this->filter(
            '[{"name":"a","filename":".","size":1},'
            . '{"name":"b","filename":"./","size":1},'
            . '{"name":"c","filename":"futmp_dir","size":1},'
            . '{"name":"d","filename":"futmp_dir/futmp_inner_txt","size":1}]'
        );

        $this->assertSame([], $kept);
        $this->assertFileExists($this->tmpDir . 'futmp_other_txt');
        $this->assertFileExists($this->tmpDir . 'futmp_dir' . DIRECTORY_SEPARATOR . 'futmp_inner_txt');
        $this->assertDirectoryDoesNotExist($this->targetDir);
    }

    /**
     * @testdox Entries that are not a file description are dropped without an error
     */
    public function testInvalidEntriesAreDropped()
    {
        $kept = $this->filter(
            '["x", 1, null, [], {}, {"name":"a"}, {"filename":"fu_own"},'
            . ' {"name":["a"],"filename":"fu_own"}, {"name":"a","filename":""},'
            . ' {"name":"a.txt","filename":"fu_own"}]',
            ['fu_own']
        );

        // Only the last, complete entry is kept; a missing size becomes 0
        $this->assertCount(1, $kept);
        $this->assertSame('fu_own', $kept[0]->filename);
        $this->assertSame(0.0, $kept[0]->size);
    }
}
