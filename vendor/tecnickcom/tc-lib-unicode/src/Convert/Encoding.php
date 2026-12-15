<?php

declare(strict_types=1);

/**
 * Encoding.php
 *
 * @category  Library
 * @package   Unicode
 * @author    Nicola Asuni <info@tecnick.com>
 * @copyright 2011-2026 Nicola Asuni - Tecnick.com LTD
 * @license   https://www.gnu.org/copyleft/lesser.html GNU-LGPL v3 (see LICENSE)
 * @link      https://github.com/tecnickcom/tc-lib-unicode
 *
 * This file is part of tc-lib-unicode software library.
 */

namespace Com\Tecnick\Unicode\Convert;

use Com\Tecnick\Unicode\Data\Latin as Latin;

/**
 * Com\Tecnick\Unicode\Convert\Encoding
 *
 * Conversions between UTF-8, Latin1, UTF-16BE and hexadecimal byte strings.
 *
 * @category  Library
 * @package   Unicode
 * @author    Nicola Asuni <info@tecnick.com>
 * @copyright 2011-2026 Nicola Asuni - Tecnick.com LTD
 * @license   https://www.gnu.org/copyleft/lesser.html GNU-LGPL v3 (see LICENSE)
 * @link      https://github.com/tecnickcom/tc-lib-unicode
 */
class Encoding
{
    /**
     * Map of ASCII lower-cased encoding names and aliases to the mbstring canonical names.
     *
     * @var array<string, string>
     */
    protected static array $canonicalEncoding = [];

    /**
     * Encodings whose mb_encoding_aliases() call raises a deprecation notice.
     *
     * @var array<string, true>
     */
    protected const DEPRECATED_ALIAS_LOOKUP = [
        'BASE64' => true,
        'HTML-ENTITIES' => true,
        'Quoted-Printable' => true,
        'UUENCODE' => true,
    ];

    /**
     * Converts UTF-8 code array to Latin1 codes.
     * A code point that has no Latin1 counterpart is replaced with '?', except
     * U+FFFD REPLACEMENT CHARACTER, which is dropped: the returned array is then
     * shorter than the input one.
     *
     * @param array<int> $ordarr Array containing UTF-8 code points
     *
     * @return array<int> Array containing Latin1 code points
     */
    public function uniArrToLatinArr(array $ordarr): array
    {
        $latarr = [];
        foreach ($ordarr as $chr) {
            if ($chr < 0) {
                $latarr[] = 63; // '?' character
                continue;
            }

            if ($chr < 256) {
                $latarr[] = $chr;
                continue;
            }

            $substitute = Latin::SUBSTITUTE[$chr] ?? null;
            if (\is_int($substitute)) {
                $latarr[] = $substitute & 0xFF;
                continue;
            }

            if ($chr !== 0xFFFD) {
                $latarr[] = 63; // '?' character
            }
        }

        return $latarr;
    }

    /**
     * Converts an array of Latin1 code points to a string
     *
     * @param array<int<0, 255>> $latarr Array of Latin1 code points
     */
    public function latinArrToStr(array $latarr): string
    {
        return \implode('', \array_map('chr', $latarr));
    }

    /**
     * Convert a string to an hexadecimal string (byte string) representation (as in the PDF standard)
     *
     * @param string $str String to convert
     */
    public function strToHex(string $str): string
    {
        return \bin2hex($str);
    }

    /**
     * Convert an hexadecimal string (byte string - as in the PDF standard) to string.
     * Pairs of characters that are not hexadecimal digits are converted to a NUL byte.
     * An odd number of digits is completed with a trailing zero, as the last digit of
     * the final byte.
     *
     * @param string $hex Hex code to convert
     */
    public function hexToStr(string $hex): string
    {
        if (\strlen($hex) === 0) {
            return '';
        }

        if ((\strlen($hex) % 2) !== 0) {
            $hex .= '0';
        }

        $str = '';
        $bytes = \str_split($hex, 2);
        foreach ($bytes as $byte) {
            // hexdec() raises a deprecation notice on non-hexadecimal characters.
            $str .= \ctype_xdigit($byte) ? \chr((int) \hexdec($byte) & 0xFF) : "\x00";
        }

        return $str;
    }

    /**
     * Converts a string with an unknown encoding to UTF-8
     *
     * @param string $str String to convert
     * @param null|string|array<string>  $enc Array or comma separated list string of encodings
     *
     * @return string UTF-8 encoded string
     */
    public function toUTF8(string $str, string|array|null $enc = null): string
    {
        if ($enc === null) {
            $enc = \mb_detect_order();
        }

        if (\is_string($enc)) {
            $enc = \explode(',', $enc);
        }

        $enc = \array_map(fn(string $name): string => $this->getCanonicalEncoding(\trim($name)), $enc);

        $chrenc = \mb_detect_encoding($str, $enc);
        if ($chrenc === false) {
            $chrenc = null;
        }

        $result = \mb_convert_encoding($str, 'UTF-8', $chrenc);
        return $result === false ? '' : $result;
    }

    /**
     * Returns the mbstring canonical name of an encoding name or alias, matched without case.
     * The lookup does not depend on LC_CTYPE. Unknown names are returned unchanged.
     *
     * @param string $name Encoding name or alias.
     */
    public function getCanonicalEncoding(string $name): string
    {
        if (static::$canonicalEncoding === []) {
            foreach (\mb_list_encodings() as $canonical) {
                static::$canonicalEncoding[\strtolower($canonical)] = $canonical;
                if (isset(self::DEPRECATED_ALIAS_LOOKUP[$canonical])) {
                    continue;
                }

                foreach (\mb_encoding_aliases($canonical) as $alias) {
                    static::$canonicalEncoding[\strtolower($alias)] ??= $canonical;
                }
            }
        }

        return static::$canonicalEncoding[\strtolower($name)] ?? $name;
    }

    /**
     * Converts an UTF-8 string to UTF-16BE
     *
     * @param string $str UTF-8 String to convert
     *
     * @return string UTF-16BE encoded string
     */
    public function toUTF16BE(string $str): string
    {
        $result = \mb_convert_encoding($str, 'UTF-16BE', 'UTF-8');
        return $result === false ? '' : $result;
    }
}
