<?php

declare(strict_types=1);

/**
 * Constant.php
 *
 * @category    Library
 * @package     UnicodeData
 * @author      Nicola Asuni <info@tecnick.com>
 * @copyright   2011-2026 Nicola Asuni - Tecnick.com LTD
 * @license     https://www.gnu.org/copyleft/lesser.html GNU-LGPL v3 (see LICENSE)
 * @link        https://github.com/tecnickcom/tc-lib-unicode-data
 *
 * This file is part of tc-lib-unicode-data software library.
 */

namespace Com\Tecnick\Unicode\Data;

/**
 * Com\Tecnick\Unicode\Data\Constant
 *
 * Code points of the bidirectional formatting characters and of some common separators.
 *
 * @category    Library
 * @package     UnicodeData
 * @author      Nicola Asuni <info@tecnick.com>
 * @copyright   2011-2026 Nicola Asuni - Tecnick.com LTD
 * @license     https://www.gnu.org/copyleft/lesser.html GNU-LGPL v3 (see LICENSE)
 * @link        https://github.com/tecnickcom/tc-lib-unicode-data
 */
class Constant
{
    /*
     * Explicit directional embeddings.
     */

    /**
     * (U+202A) LEFT-TO-RIGHT EMBEDDING
     * Treat the following text as embedded left-to-right
     */
    public const LRE = 0x202A;

    /**
     * (U+202B) RIGHT-TO-LEFT EMBEDDING
     * Treat the following text as embedded right-to-left
     */
    public const RLE = 0x202B;

    /*
     * Explicit directional overrides.
     */

    /**
     * (U+202D) LEFT-TO-RIGHT OVERRIDE
     * Force following characters to be treated as strong left-to-right characters
     */
    public const LRO = 0x202D;

    /**
     * (U+202E) RIGHT-TO-LEFT OVERRIDE
     * Force following characters to be treated as strong right-to-left characters
     */
    public const RLO = 0x202E;

    /*
     * Terminator of the explicit directional embeddings and overrides.
     */

    /**
     * (U+202C) POP DIRECTIONAL FORMATTING
     * End the scope of the last LRE, RLE, RLO, or LRO whose scope has not yet been terminated
     */
    public const PDF = 0x202C;

    /*
     * Explicit directional isolates.
     */

    /**
     * (U+2066) LEFT-TO-RIGHT ISOLATE
     * Treat the following text as isolated and left-to-right
     */
    public const LRI = 0x2066;

    /**
     * (U+2067) RIGHT-TO-LEFT ISOLATE
     * Treat the following text as isolated and right-to-left
     */
    public const RLI = 0x2067;

    /**
     * (U+2068) FIRST STRONG ISOLATE
     * Treat the following text as isolated and in the direction of its first
     * strong directional character that is not inside a nested isolate
     */
    public const FSI = 0x2068;

    /*
     * Terminator of the explicit directional isolates.
     */

    /**
     * (U+2069) POP DIRECTIONAL ISOLATE
     * End the scope of the last LRI, RLI, or FSI
     */
    public const PDI = 0x2069;

    /*
     * Implicit directional marks.
     */

    /**
     * (U+200E) LEFT-TO-RIGHT MARK
     * Left-to-right zero-width character
     */
    public const LRM = 0x200E;

    /**
     * (U+200F) RIGHT-TO-LEFT MARK
     * Right-to-left zero-width non-Arabic character
     */
    public const RLM = 0x200F;

    /**
     * (U+061C) ARABIC LETTER MARK
     * Right-to-left zero-width Arabic character
     */
    public const ALM = 0x061C;

    /*
     * Other characters.
     */

    /**
     * (U+0020) SPACE
     */
    public const SPACE = 0x20;

    /**
     * (U+00A0) NO-BREAK SPACE
     * Type: CS (Common Separator)
     */
    public const NO_BREAK_SPACE = 0x00A0;

    /**
     * (U+200C) ZERO WIDTH NON-JOINER
     */
    public const ZERO_WIDTH_NON_JOINER = 0x200C;

    /**
     * (U+200B) ZERO WIDTH SPACE
     * Type: BN (Boundary Neutral)
     */
    public const ZERO_WIDTH_SPACE = 0x200B;

    /**
     * (U+002D) HYPHEN-MINUS
     * Type: ES (European Number Separator)
     */
    public const HYPHEN = 0x002D;

    /**
     * (U+00AD) SOFT HYPHEN
     * Type: BN (Boundary Neutral)
     */
    public const SOFT_HYPHEN = 0x00AD;
}
