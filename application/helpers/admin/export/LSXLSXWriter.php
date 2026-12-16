<?php

/**
 * XLSXWriter that writes values starting with "=" as text instead of formulas:
 * exported responses and participant data are data, never formulas.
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
            $file->write(
                '<c r="' . self::xlsCell($row_number, $column_number) . '" s="' . $cell_style_idx . '" t="inlineStr">'
                . '<is><t>' . self::xmlspecialchars($value) . '</t></is></c>'
            );
            return;
        }
        parent::writeCell($file, $row_number, $column_number, $value, $num_format_type, $cell_style_idx);
    }
}
