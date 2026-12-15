<?php

namespace LimeSurvey\Libraries\Pdf;

use Com\Tecnick\Pdf\Font\Stack;

/**
 * The fonts of a PDF document.
 *
 * Every font the engine selects goes through insert(): the fonts of plain text,
 * of HTML content (<b>, <th>, headings, style attributes) and of the page header.
 * So this is the place where the bold and italic styles a font can not print
 * in the language of the document are dropped.
 *
 * @phpstan-import-type TFontMetric from Stack
 */
class PdfFontStack extends Stack
{
    /**
     * Language code the unsupported font styles are looked up for, an empty string for none
     *
     * @var string
     */
    protected $styleLanguage = '';

    /**
     * Sets the language the unsupported font styles are looked up for.
     *
     * @param string $language Language code of the document, an empty string keeps all styles
     * @return void
     */
    public function setStyleLanguage(string $language): void
    {
        $this->styleLanguage = $language;
    }

    /**
     * Selects a font, without the styles it can not print in the language of the document.
     *
     * @param int $objnum Current PDF object number
     * @param string $font Font family, or a comma separated list of font families
     * @param string $style Font style: empty for regular, or any combination of B, I, U, D and O
     * @param float|null $size Font size in points, null for the size of the last font
     * @param float|null $spacing Extra space between characters
     * @param float|null $stretching Horizontal stretching ratio of the characters
     * @param string $ifile Font definition file, an empty string to find it by family and style
     * @param bool|null $subset Whether only the used characters are embedded, null for the default
     * @return TFontMetric Font metrics of tc-lib-pdf
     * @throws \Com\Tecnick\Pdf\Font\Exception if the font can not be loaded
     */
    #[\Override]
    public function insert(
        int &$objnum,
        string $font,
        string $style = '',
        ?float $size = null,
        ?float $spacing = null,
        ?float $stretching = null,
        string $ifile = '',
        ?bool $subset = null,
    ): array {
        return parent::insert(
            $objnum,
            $font,
            $this->getPrintableStyle($font, $style),
            $size,
            $spacing,
            $stretching,
            $ifile,
            $subset
        );
    }

    /**
     * Removes the styles a font can not print in the language of the document.
     *
     * @param string $font Font family, or a comma separated list of font families: the first one counts
     * @param string $style Font style
     * @return string The font style without the unsupported styles
     */
    protected function getPrintableStyle(string $font, string $style): string
    {
        if ($style === '' || $this->styleLanguage === '') {
            return $style;
        }
        // Same form as the font keys of tc-lib-pdf: lower case, no spaces
        $family = (string) preg_replace('/[^a-z0-9_]/', '', strtolower(explode(',', $font)[0]));
        return \pdfHelper::removeUnsupportedFontStyles($this->styleLanguage, $family, $style);
    }
}
