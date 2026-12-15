<?php

declare(strict_types=1);

/**
 * Jpx.php
 *
 * @category  Library
 * @package   PdfFilter
 * @author    Nicola Asuni <info@tecnick.com>
 * @copyright 2011-2026 Nicola Asuni - Tecnick.com LTD
 * @license   https://www.gnu.org/copyleft/lesser.html GNU-LGPL v3 (see LICENSE)
 * @link      https://github.com/tecnickcom/tc-lib-pdf-filter
 *
 * This file is part of tc-lib-pdf-filter software library.
 */

namespace Com\Tecnick\Pdf\Filter\Type;

use Com\Tecnick\Pdf\Filter\Exception as PPException;

/**
 * Com\Tecnick\Pdf\Filter\Type\Jpx
 *
 * JPXDecode filter (PDF 32000-1:2008 §7.4.9).
 * Decompresses JPEG 2000 (JP2/JPX) image data with the Imagick extension
 * (ext-imagick) and returns it as a PNG image.
 *
 * @category  Library
 * @package   PdfFilter
 * @author    Nicola Asuni <info@tecnick.com>
 * @copyright 2011-2026 Nicola Asuni - Tecnick.com LTD
 * @license   https://www.gnu.org/copyleft/lesser.html GNU-LGPL v3 (see LICENSE)
 * @link      https://github.com/tecnickcom/tc-lib-pdf-filter
 */
class Jpx implements \Com\Tecnick\Pdf\Filter\Type\Template
{
    /**
     * Decode the data.
     *
     * @param string               $data   Data to decode.
     * @param array<string, mixed> $params Optional DecodeParms dictionary.
     *
     * @return string Decoded PNG image bytes.
     *
     * @throws PPException if the Imagick extension is not loaded or decoding fails.
     */
    public function decode(string $data, array $params = []): string
    {
        if ($data === '') {
            return '';
        }

        // unqualified so the namespace fallback resolves it, allowing substitution in tests
        if (!extension_loaded('imagick')) {
            throw new PPException('JPXDecode requires the Imagick PHP extension (ext-imagick)');
        }

        try {
            $imagick = $this->newImagick();
            $imagick->readImageBlob($data);
            $imagick->setImageFormat('png');

            return $imagick->getImageBlob();
        } catch (\ImagickException $e) {
            throw new PPException('JPXDecode: Imagick failed to decode the stream: ' . $e->getMessage(), 0, $e);
        }
    }

    /**
     * Instantiate Imagick (overridable in tests).
     */
    protected function newImagick(): \Imagick
    {
        return new \Imagick();
    }
}
