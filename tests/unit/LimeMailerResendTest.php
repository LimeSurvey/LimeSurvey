<?php

namespace ls\tests;

/**
 * Tests for resending saved emails with LimeMailer
 */
class LimeMailerResendTest extends TestBaseClass
{
    /** @var string|null The site admin email before the tests */
    private static $originalSiteAdminEmail;

    /**
     * Set a valid site admin email: the mailer uses it as sender, and with exceptions enabled an empty one
     * (the default, e.g. after a console install) throws already when the mailer is created
     * @return void
     */
    public static function setUpBeforeClass(): void
    {
        parent::setUpBeforeClass();
        self::$originalSiteAdminEmail = \Yii::app()->getConfig('siteadminemail');
        \Yii::app()->setConfig('siteadminemail', 'admin@example.org');
    }

    /**
     * Restore the site admin email
     * @return void
     */
    public static function tearDownAfterClass(): void
    {
        \Yii::app()->setConfig('siteadminemail', self::$originalSiteAdminEmail);
        parent::tearDownAfterClass();
    }

    /**
     * A plain text email with a very long line is saved quoted-printable encoded:
     * the resent email must announce that encoding, and the mailer keeps its own setting afterwards
     * @return void
     */
    public function testResendKeepsTransferEncoding()
    {
        $resendVars = $this->getSavedEmail('smtp', str_repeat('Long line with ä and = ', 60));
        $this->assertSame(\LimeMailer::ENCODING_QUOTED_PRINTABLE, $resendVars['Encoding']);

        $mailer = $this->getMailerWithoutTransport('smtp');
        $this->assertSame(\LimeMailer::ENCODING_8BIT, $mailer->Encoding);
        $this->assertTrue($mailer->resend($resendVars), $mailer->getError());

        $message = $mailer->getSentMIMEMessage();
        $this->assertStringContainsString('Content-Transfer-Encoding: quoted-printable', $message);
        $this->assertStringNotContainsString('Content-Transfer-Encoding: 8bit', $message);
        $this->assertStringContainsString('=C3=A4', $message);
        $this->assertSame(\LimeMailer::ENCODING_8BIT, $mailer->Encoding);
    }

    /**
     * Emails saved before the encoding was stored are resent with the settings of the mailer
     * @return void
     */
    public function testResendWithoutSavedEncoding()
    {
        $resendVars = $this->getSavedEmail('smtp', 'Short text with ä');
        unset($resendVars['Encoding'], $resendVars['ContentType'], $resendVars['CharSet']);

        $mailer = $this->getMailerWithoutTransport('smtp');
        $this->assertTrue($mailer->resend($resendVars), $mailer->getError());
        $this->assertStringContainsString('Content-Transfer-Encoding: 8bit', $mailer->getSentMIMEMessage());
    }

    /**
     * With the PHP mail() function the resent email uses CRLF line endings only, as the first sending does
     * @return void
     */
    public function testResendWithMailUsesCrlf()
    {
        $resendVars = $this->getSavedEmail('mail', "First line\nSecond line");

        $mailer = $this->getMailerWithoutTransport('mail');
        $this->assertTrue($mailer->resend($resendVars), $mailer->getError());

        $message = $mailer->getSentMIMEMessage();
        $this->assertStringContainsString("First line\r\nSecond line", $message);
        $this->assertSame(0, preg_match('/(?<!\r)\n/', $message), 'The resent email has bare LF line endings');
    }

    /**
     * Saved data that can't be used is an ordinary mailer error
     * @return void
     */
    public function testResendWithUnreadableData()
    {
        $mailer = $this->getMailerWithoutTransport('smtp');
        // The result of json_decode() on an empty or broken resend_vars column
        $this->assertFalse($mailer->resend(null));
        $this->assertStringContainsString('could not be read', $mailer->getError());

        $this->assertFalse($mailer->resend(['Subject' => 'Incomplete']));
        $this->assertStringContainsString('could not be read', $mailer->getError());
    }

    /**
     * With exceptions enabled, an email without recipient throws the exception of PHPMailer
     * @return void
     */
    public function testResendThrowsMailerException()
    {
        $resendVars = $this->getSavedEmail('smtp', 'Some text');
        $mailer = new \LimeMailer(true);
        $mailer->Mailer = 'smtp';

        $this->expectException(\PHPMailer\PHPMailer\Exception::class);
        $this->expectExceptionMessage('recipient');
        $mailer->resend($resendVars);
    }

    /**
     * The same internationalized address as recipient and Reply-To is kept in both fields
     * @return void
     */
    public function testResendWithSameInternationalizedRecipientAndReplyTo()
    {
        $resendVars = $this->getSavedEmail('smtp', 'Some text');

        $mailer = $this->getMailerWithoutTransport('smtp');
        $mailer->clearAddresses();
        $mailer->addAddress('jane@exämple.org');
        $mailer->addReplyTo('jane@exämple.org');
        $this->assertTrue($mailer->resend($resendVars), $mailer->getError());

        $message = $mailer->getSentMIMEMessage();
        $this->assertStringContainsString('To: jane@xn--exmple-cua.org', $message);
        $this->assertStringContainsString('Reply-To: jane@xn--exmple-cua.org', $message);
        $this->assertCount(1, $mailer->getToAddresses());
    }

    /**
     * Build a plain text email as for a first sending, and get the data saved for a failed email
     * @param string $method the mailer to use: 'smtp' or 'mail'
     * @param string $body the plain text of the email
     * @return array the saved data, as read back from the failed email table
     */
    private function getSavedEmail($method, $body)
    {
        $mailer = new \LimeMailer();
        $mailer->Mailer = $method;
        $mailer->isHTML(false);
        $mailer->setTo('Jane Doe <jane@example.org>');
        $mailer->Subject = 'Test subject';
        $mailer->Body = $body;
        $this->assertTrue($mailer->preSend(), $mailer->getError());

        return json_decode(json_encode($mailer->getResendEmailVars()), true);
    }

    /**
     * Get a mailer with a recipient that does everything except handing over the email to the transport
     * @param string $method the mailer to use: 'smtp' or 'mail'
     * @return \LimeMailer
     */
    private function getMailerWithoutTransport($method)
    {
        $mailer = new class extends \LimeMailer {
            /**
             * @inheritdoc
             * @return bool always true: nothing is sent
             */
            public function postSend()
            {
                return true;
            }
        };
        $mailer->Mailer = $method;
        $mailer->isHTML(false);
        $mailer->setTo('Jane Doe <jane@example.org>');

        return $mailer;
    }
}
