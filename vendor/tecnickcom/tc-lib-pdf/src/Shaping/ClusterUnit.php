<?php

declare(strict_types=1);

/**
 * ClusterUnit.php
 *
 * @category  Library
 * @package   Pdf
 * @author    Nicola Asuni <info@tecnick.com>
 * @copyright 2002-2026 Nicola Asuni - Tecnick.com LTD
 * @license   https://www.gnu.org/copyleft/lesser.html GNU-LGPL v3 (see LICENSE)
 * @link      https://github.com/tecnickcom/tc-lib-pdf
 *
 * This file is part of tc-lib-pdf software library.
 */

namespace Com\Tecnick\Pdf\Shaping;

/**
 * Com\Tecnick\Pdf\Shaping\ClusterUnit
 *
 * Unit of the cluster values of a shaped run: the position, in the text given to the
 * shaping engine, of the first character of the cluster a glyph belongs to.
 *
 * See doc/SHAPED_TEXT.md.
 *
 * @category  Library
 * @package   Pdf
 * @author    Nicola Asuni <info@tecnick.com>
 * @copyright 2002-2026 Nicola Asuni - Tecnick.com LTD
 * @license   https://www.gnu.org/copyleft/lesser.html GNU-LGPL v3 (see LICENSE)
 * @link      https://github.com/tecnickcom/tc-lib-pdf
 */
enum ClusterUnit: string
{
    /**
     * Byte offset in the UTF-8 text.
     */
    case Utf8Byte = 'utf8';

    /**
     * Offset in UTF-16 code units.
     */
    case Utf16CodeUnit = 'utf16';

    /**
     * Index of the Unicode codepoint.
     */
    case Codepoint = 'codepoint';
}
