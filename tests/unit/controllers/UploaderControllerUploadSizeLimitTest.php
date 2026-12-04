<?php

namespace ls\tests\unit\controllers;

use ls\tests\TestBaseClass;

require_once __DIR__ . '/../../../application/controllers/UploaderController.php';

/**
 * Largest file the file upload question lets the browser send
 */
class UploaderControllerUploadSizeLimitTest extends TestBaseClass
{
    /**
     * Testing that the browser limit leaves room below post_max_size for the rest of the upload request,
     * and does not go above upload_max_filesize.
     * @return void
     */
    public function testLimitStaysBelowPhpLimits()
    {
        $postMaxSize = convertPHPSizeToBytes(ini_get('post_max_size'));
        $uploadMaxFilesize = convertPHPSizeToBytes(ini_get('upload_max_filesize'));
        $this->assertGreaterThan(0, $postMaxSize, 'The test needs a post_max_size limit.');

        $limit = \UploaderController::getBrowserUploadSizeLimit();

        $this->assertGreaterThan(0, $limit);
        $this->assertLessThanOrEqual($postMaxSize - \UploaderController::UPLOAD_REQUEST_OVERHEAD, $limit * 1024);
        if ($uploadMaxFilesize > 0) {
            $this->assertLessThanOrEqual($uploadMaxFilesize, $limit * 1024);
        }
    }

    /**
     * Testing that a question limit below the PHP limits is used as is,
     * and a question limit above them is capped.
     * @return void
     */
    public function testQuestionLimitIsCappedByPhpLimits()
    {
        $phpLimit = \UploaderController::getBrowserUploadSizeLimit();
        $this->assertGreaterThan(1, $phpLimit, 'The test needs PHP upload limits.');

        $this->assertSame($phpLimit - 1, \UploaderController::getBrowserUploadSizeLimit($phpLimit - 1));
        $this->assertSame($phpLimit, \UploaderController::getBrowserUploadSizeLimit($phpLimit + 1));
        $this->assertSame($phpLimit, \UploaderController::getBrowserUploadSizeLimit(0));
    }
}
