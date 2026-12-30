<?php

namespace ls\tests;

use RobThree\Auth\TwoFactorAuth;
use TFAHelper;
use TFAQrCodeGenerator;

/**
 * Tests the generation of the TOTP secrets of the TwoFactorAdminLogin plugin
 */
class TwoFactorSecretTest extends TestBaseClass
{
    private const BASE32_ALPHABET = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';

    /**
     * Loads the plugin's library and helper classes.
     *
     * @return void
     */
    public static function setUpBeforeClass(): void
    {
        parent::setUpBeforeClass();
        $pluginDir = \Yii::app()->getBasePath() . '/core/plugins/TwoFactorAdminLogin';
        require_once $pluginDir . '/vendor/autoload.php';
        require_once $pluginDir . '/helper/TFAHelper.php';
        require_once $pluginDir . '/helper/TFAQrCodeGenerator.php';
    }

    /**
     * Secret lengths in bits with the expected number of Base32 characters.
     *
     * @return array<string, array{int, int}>
     */
    public function secretLengthProvider(): array
    {
        return [
            'default of 128 bits' => [128, 26],
            'not a whole number of bytes' => [135, 28],
            'no unused bits' => [160, 32],
            '256 bits' => [256, 52],
        ];
    }

    /**
     * Strict authenticator apps reject secrets whose unused trailing bits are not zero.
     *
     * @dataProvider secretLengthProvider
     * @param int $bits The requested secret length in bits
     * @param int $expectedLength The expected number of Base32 characters
     * @return void
     */
    public function testSecretIsValidBase32(int $bits, int $expectedLength): void
    {
        // The secrets are random: repeat to rule out unused bits that are zero by chance.
        for ($i = 0; $i < 50; $i++) {
            $secret = TFAHelper::createSecret($bits);
            $this->assertMatchesRegularExpression('/^[A-Z2-7]{' . $expectedLength . '}$/', $secret);

            $unusedBits = ($expectedLength * 5) % 8;
            $lastValue = strpos(self::BASE32_ALPHABET, substr($secret, -1));
            $this->assertSame(0, $lastValue % (2 ** $unusedBits), "Unused trailing bits are not zero in $secret");
        }
    }

    /**
     * The test vectors of RFC 4648, section 10, without padding.
     *
     * @return array<int, array{string, string}>
     */
    public function base32Provider(): array
    {
        return [
            ['', ''],
            ['f', 'MY'],
            ['fo', 'MZXQ'],
            ['foo', 'MZXW6'],
            ['foob', 'MZXW6YQ'],
            ['fooba', 'MZXW6YTB'],
            ['foobar', 'MZXW6YTBOI'],
        ];
    }

    /**
     * @dataProvider base32Provider
     * @param string $bytes The binary data to encode
     * @param string $expected The expected Base32 string
     * @return void
     */
    public function testBase32Encode(string $bytes, string $expected): void
    {
        $this->assertSame($expected, TFAHelper::base32Encode($bytes));
    }

    /**
     * Keys registered before the fix must keep producing the same codes.
     *
     * @return void
     */
    public function testExistingSecretsStayValid(): void
    {
        $twoFactorAuth = new TwoFactorAuth('LimeSurvey', 6, 30, \RobThree\Auth\Algorithm::Sha1, new TFAQrCodeGenerator());
        $time = 1700000000;
        // Calculated independently of the library (RFC 6238)
        $code = '934188';

        $this->assertSame($code, $twoFactorAuth->getCode('K4SUGQXJV5XSZR25EF6DXYFCUU', $time));
        $this->assertSame($code, $twoFactorAuth->getCode('K4SUGQXJV5XSZR25EF6DXYFCUX', $time));
        $this->assertTrue($twoFactorAuth->verifyCode('K4SUGQXJV5XSZR25EF6DXYFCUX', $code, 1, $time));
    }
}
