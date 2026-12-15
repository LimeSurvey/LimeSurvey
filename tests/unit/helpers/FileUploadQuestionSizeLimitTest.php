<?php

namespace ls\tests;

/**
 * Largest file a file upload question accepts (getFileUploadQuestionSizeLimit()).
 * The PHP limits are passed in, so the tests do not depend on the PHP configuration.
 */
class FileUploadQuestionSizeLimitTest extends TestBaseClass
{
    /**
     * Testing that the limit leaves 16 KB below post_max_size for the rest of the upload request,
     * and does not go above upload_max_filesize.
     * @return void
     */
    public function testLimitStaysBelowPhpLimits()
    {
        // post_max_size and upload_max_filesize equal: the margin applies
        $this->assertSame(65520, getFileUploadQuestionSizeLimit(0, 64 * 1048576, 64 * 1048576));
        // upload_max_filesize smaller: it is used as is
        $this->assertSame(2048, getFileUploadQuestionSizeLimit(0, 8 * 1048576, 2 * 1048576));
        // post_max_size smaller
        $this->assertSame(8176, getFileUploadQuestionSizeLimit(0, 8 * 1048576, 100 * 1048576));
    }

    /**
     * Testing that a PHP limit of 0 means no limit, and that no limit at all gives 0.
     * @return void
     */
    public function testUnlimitedPhpLimits()
    {
        $this->assertSame(2048, getFileUploadQuestionSizeLimit(0, 0, 2 * 1048576));
        $this->assertSame(8176, getFileUploadQuestionSizeLimit(0, 8 * 1048576, 0));
        $this->assertSame(0, getFileUploadQuestionSizeLimit(0, 0, 0));
        $this->assertSame(500, getFileUploadQuestionSizeLimit(500, 0, 0));
    }

    /**
     * Testing that a question limit below the PHP limits is used as is,
     * and a question limit above them is capped.
     * @return void
     */
    public function testQuestionLimitIsCappedByPhpLimits()
    {
        $this->assertSame(1024, getFileUploadQuestionSizeLimit(1024, 8 * 1048576, 2 * 1048576));
        $this->assertSame(2048, getFileUploadQuestionSizeLimit(4096, 8 * 1048576, 2 * 1048576));
    }
}
