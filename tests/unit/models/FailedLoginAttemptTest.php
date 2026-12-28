<?php

namespace ls\tests;

use FailedLoginAttempt;

class FailedLoginAttemptTest extends TestBaseClass
{
    public function testAddDeleteAttemp()
    {
        // Save Ip
        $ip = substr(getRealIPAddress(), 0, 40);

        // Make sure there are no records for the ip
        FailedLoginAttempt::model()->deleteAttempts(FailedLoginAttempt::TYPE_LOGIN);
        $this->assertNull(FailedLoginAttempt::model()->findByAttributes((array('ip' => $ip))));

        // Verify that the try counter increases by one
        FailedLoginAttempt::model()->addAttempt();
        $data = FailedLoginAttempt::model()->findByAttributes((array('ip' => $ip)));
        $this->assertEquals(1, $data->number_attempts);

        // Verify that the try counter increases by one
        FailedLoginAttempt::model()->addAttempt();
        $data = FailedLoginAttempt::model()->findByAttributes((array('ip' => $ip)));
        $this->assertEquals(2, $data->number_attempts);

        // Verify that all records are deleted
        FailedLoginAttempt::model()->deleteAttempts(FailedLoginAttempt::TYPE_LOGIN);
        $this->assertNull(FailedLoginAttempt::model()->findByAttributes((array('ip' => $ip))));
    }

    public function testIsLockedOut()
    {
        $maxLoginAttempt = \Yii::app()->getConfig('maxLoginAttempt');

        // Verify that the user has attempts available
        FailedLoginAttempt::model()->deleteAttempts(FailedLoginAttempt::TYPE_LOGIN);
        for ($i = 0; $i < $maxLoginAttempt - 1; $i++) {
            FailedLoginAttempt::model()->addAttempt();
            $this->assertFalse(FailedLoginAttempt::model()->isLockedOut(FailedLoginAttempt::TYPE_LOGIN));
        }

        // Verify that the user has no attempts available
        FailedLoginAttempt::model()->addAttempt();  
        $this->assertTrue(FailedLoginAttempt::model()->isLockedOut(FailedLoginAttempt::TYPE_LOGIN));
    }

    /**
     * Resetting the participant attempts deletes them from every IP address and keeps the admin login attempts
     */
    public function testDeleteAllAttemptsDeletesOnlyTheTypeFromAllIps()
    {
        FailedLoginAttempt::model()->deleteAllByAttributes(['ip' => ['192.0.2.1', '192.0.2.2']]);
        foreach ([['192.0.2.1', true], ['192.0.2.2', true], ['192.0.2.1', false]] as [$ip, $isFrontend]) {
            $attempt = new FailedLoginAttempt();
            $attempt->ip = $ip;
            $attempt->last_attempt = date('Y-m-d H:i:s');
            $attempt->number_attempts = 3;
            $attempt->is_frontend = $isFrontend;
            $this->assertTrue($attempt->save());
        }

        FailedLoginAttempt::model()->deleteAllAttempts(FailedLoginAttempt::TYPE_TOKEN);

        $this->assertSame('0', (string) FailedLoginAttempt::model()->countByAttributes(['is_frontend' => true]));
        $this->assertNotNull(FailedLoginAttempt::model()->findByAttributes(['ip' => '192.0.2.1', 'is_frontend' => false]));

        FailedLoginAttempt::model()->deleteAllByAttributes(['ip' => ['192.0.2.1', '192.0.2.2']]);
    }

    /**
     * @return void
     */
    public static function tearDownAfterClass(): void
    {
        FailedLoginAttempt::model()->deleteAttempts(FailedLoginAttempt::TYPE_LOGIN);

        parent::tearDownAfterClass();
    }    
}
