<?php

/**
 * Helper functionalities for 2fa plugin
 */
class TFAHelper
{
    /**
     * Get the status of the plugin from db
     *
     * @return boolean
     */
    public static function isPluginActive()
    {
        $plugin = Plugin::model()->findByAttributes(["name" => "TwoFactorAdminLogin"]);

        if ($plugin) {
            return (int)$plugin->active;
        } else {
            return 0;
        }
    }

    /**
     * Creates a random TOTP secret.
     *
     * The secret always consists of whole bytes. TwoFactorAuth::createSecret() picks random Base32 characters instead,
     * which leaves random values in the unused trailing bits, and some authenticator apps reject such secrets.
     *
     * @param int $bits The minimum length of the secret in bits, rounded up to whole bytes
     * @return string The Base32 encoded secret
     */
    public static function createSecret(int $bits): string
    {
        return self::base32Encode(random_bytes((int) ceil($bits / 8)));
    }

    /**
     * Encodes binary data as Base32 (RFC 4648) without "=" padding.
     *
     * @param string $bytes The binary data to encode
     * @return string The Base32 encoded data
     */
    public static function base32Encode(string $bytes): string
    {
        $alphabet = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';
        $encoded = '';
        $buffer = 0;
        $bufferedBits = 0;
        foreach (unpack('C*', $bytes) as $byte) {
            $buffer = ($buffer << 8) | $byte;
            $bufferedBits += 8;
            while ($bufferedBits >= 5) {
                $bufferedBits -= 5;
                $encoded .= $alphabet[$buffer >> $bufferedBits];
                $buffer &= (1 << $bufferedBits) - 1;
            }
        }
        if ($bufferedBits > 0) {
            // Fill the unused bits of the last character with zeros
            $encoded .= $alphabet[$buffer << (5 - $bufferedBits)];
        }
        return $encoded;
    }
}
