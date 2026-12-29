<?php

/**
 * XLSXWriter that writes values starting with "=" as text instead of formulas:
 * exported responses and participant data are data, never formulas.
 * These cells also get the Text number format, so they stay text when edited.
 */
class LSXLSXWriter extends XLSXWriter
{
    /**
     * @inheritdoc
     */
    protected function writeCell(
        XLSXWriter_BuffererWriter &$file,
        $row_number,
        $column_number,
        $value,
        $num_format_type,
        $cell_style_idx
    ) {
        if (is_string($value) && str_starts_with($value, '=')) {
            $cell_style_idx = $this->textCellStyle($cell_style_idx);
            $file->write(
                '<c r="' . self::xlsCell($row_number, $column_number) . '" s="' . $cell_style_idx . '" t="inlineStr">'
                . '<is><t>' . self::xmlspecialchars($value) . '</t></is></c>'
            );
            return;
        }
        parent::writeCell($file, $row_number, $column_number, $value, $num_format_type, $cell_style_idx);
    }

    /**
     * Returns the index of the given cell style with the Text number format ("@").
     *
     * @param int $cell_style_idx
     * @return int
     */
    private function textCellStyle($cell_style_idx)
    {
        $style = explode(';', $this->cell_styles[$cell_style_idx], 2)[1] ?? '';
        $number_format_idx = self::add_to_list_get_index($this->number_formats, '@');
        return self::add_to_list_get_index($this->cell_styles, $number_format_idx . ';' . $style);
    }
}
