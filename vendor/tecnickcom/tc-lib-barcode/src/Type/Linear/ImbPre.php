<?php

declare(strict_types=1);

/**
 * ImbPre.php
 *
 * @category    Library
 * @package     Barcode
 * @author      Nicola Asuni <info@tecnick.com>
 * @copyright   2010-2026 Nicola Asuni - Tecnick.com LTD
 * @license     https://www.gnu.org/copyleft/lesser.html GNU-LGPL v3 (see LICENSE)
 * @link        https://github.com/tecnickcom/tc-lib-barcode
 *
 * This file is part of tc-lib-barcode software library.
 */

namespace Com\Tecnick\Barcode\Type\Linear;

use Com\Tecnick\Barcode\Exception as BarcodeException;

/**
 * Com\Tecnick\Barcode\Type\Linear\ImbPre;
 *
 * ImbPre Barcode type class
 * IMB - Intelligent Mail Barcode pre-processed (USPS-B-3200)
 *
 * Intelligent Mail is a registered trademark of the United States
 * Postal Service.
 *
 * @category    Library
 * @package     Barcode
 * @author      Nicola Asuni <info@tecnick.com>
 * @copyright   2010-2026 Nicola Asuni - Tecnick.com LTD
 * @license     https://www.gnu.org/copyleft/lesser.html GNU-LGPL v3 (see LICENSE)
 * @link        https://github.com/tecnickcom/tc-lib-barcode
 */
class ImbPre extends \Com\Tecnick\Barcode\Type\Linear
{
    /**
     * Barcode format
     *
     * @var string
     */
    protected const FORMAT = 'IMBPRE';

    /**
     * Set the bars array.
     *
     * @throws BarcodeException in case of error
     */
    protected function setBars(): void
    {
        $code = \strtolower($this->code);
        if (\preg_match('/^[fadt]{65}\z/', $code) !== 1) {
            throw new BarcodeException('Invalid character sequence');
        }

        $this->ncols = 0;
        $this->nrows = 3;
        $this->bars = [];
        for ($pos = 0; $pos < 65; ++$pos) {
            switch ($code[$pos]) {
                case 'f':
                    // full bar
                    $this->bars[] = [$this->ncols, 0, 1, 3];
                    break;
                case 'a':
                    // ascender
                    $this->bars[] = [$this->ncols, 0, 1, 2];
                    break;
                case 'd':
                    // descender
                    $this->bars[] = [$this->ncols, 1, 1, 2];
                    break;
                case 't':
                    // tracker (short)
                    $this->bars[] = [$this->ncols, 1, 1, 1];
                    break;
            }

            $this->ncols += 2;
        }

        --$this->ncols;
    }
}
