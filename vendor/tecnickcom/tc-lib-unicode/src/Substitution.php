<?php

declare(strict_types=1);

/**
 * Substitution.php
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

namespace Com\Tecnick\Unicode;

use Com\Tecnick\Unicode\Data\ScriptRanges;
use Com\Tecnick\Unicode\Substitution\Devanagari as DevanagariHandler;
use Com\Tecnick\Unicode\Substitution\Hangul as HangulHandler;
use Com\Tecnick\Unicode\Substitution\Thai as ThaiHandler;

/**
 * Com\Tecnick\Unicode\Substitution
 *
 * Context-sensitive Unicode character substitution.
 *
 * Detects which scripts are present in the codepoint array in a single pass, then
 * applies the matching per-script handlers in sequence: Thai, Devanagari, Hangul.
 * Codepoints of unsupported scripts are passed through unmodified.
 *
 * @category  Library
 * @package   Unicode
 * @author    Nicola Asuni <info@tecnick.com>
 * @copyright 2011-2026 Nicola Asuni - Tecnick.com LTD
 * @license   https://www.gnu.org/copyleft/lesser.html GNU-LGPL v3 (see LICENSE)
 * @link      https://github.com/tecnickcom/tc-lib-unicode
 */
final class Substitution
{
    /**
     * Lowest codepoint of the scripts handled by replaceChars(): the start of the
     * Devanagari block.
     */
    public const MIN_HANDLED = 0x0900;

    /**
     * Applies script-specific character substitutions to the codepoint array.
     * Input without a codepoint at or above MIN_HANDLED is returned unchanged.
     *
     * @param array<int, int> $ordarr Array of Unicode codepoints.
     *
     * @return array<int, int> Transformed codepoint array.
     */
    public function replaceChars(array $ordarr): array
    {
        if ($ordarr === [] || \max($ordarr) < self::MIN_HANDLED) {
            return $ordarr;
        }

        $scripts = $this->detectScripts($ordarr);

        if ($scripts['thai']) {
            $subobj = new ThaiHandler($ordarr);
            $ordarr = $subobj->getOrdarr();
        }

        if ($scripts['devanagari']) {
            $subobj = new DevanagariHandler($ordarr);
            $ordarr = $subobj->getOrdarr();
        }

        if ($scripts['hangul']) {
            $subobj = new HangulHandler($ordarr);
            $ordarr = $subobj->getOrdarr();
        }

        return $ordarr;
    }

    /**
     * Scans $ordarr once and returns a map of which scripts are present.
     *
     * @param array<int, int> $ordarr
     *
     * @return array{thai: bool, devanagari: bool, hangul: bool}
     */
    private function detectScripts(array $ordarr): array
    {
        [$thaimin, $thaimax] = ScriptRanges::THAI;
        [$devamin, $devamax] = ScriptRanges::DEVANAGARI;
        [$jamomin, $jamomax] = ScriptRanges::HANGUL_JAMO;
        [$extamin, $extamax] = ScriptRanges::HANGUL_JAMO_EXT_A;
        [$extbmin, $extbmax] = ScriptRanges::HANGUL_JAMO_EXT_B;
        $thai = false;
        $devanagari = false;
        $hangul = false;
        foreach ($ordarr as $codepoint) {
            if ($codepoint < self::MIN_HANDLED) {
                continue;
            }

            $thai = $thai || $codepoint >= $thaimin && $codepoint <= $thaimax;
            $devanagari = $devanagari || $codepoint >= $devamin && $codepoint <= $devamax;
            $hangul =
                $hangul
                || $codepoint >= $jamomin && $codepoint <= $jamomax
                || $codepoint >= $extamin && $codepoint <= $extamax
                || $codepoint >= $extbmin && $codepoint <= $extbmax;
        }

        return ['thai' => $thai, 'devanagari' => $devanagari, 'hangul' => $hangul];
    }
}
