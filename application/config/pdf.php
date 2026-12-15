<?php

if (!defined('BASEPATH')) {
    exit('No direct script access allowed');
}
/*
* LimeSurvey
* Copyright (C) 2007-2026 The LimeSurvey Project Team
* All rights reserved.
* License: GNU/GPL License v2 or later, see LICENSE.php
* LimeSurvey is free software. This version may have been modified pursuant
* to the GNU General Public License, and as distributed it includes or
* is derivative of works licensed under the GNU General Public License or
* other free or open source software licenses.
* See COPYRIGHT.php for copyright notices and details.
*
*/

/**
 * Settings of the PDF documents created with the library "pdf" (application/libraries/admin/pdf.php),
 * which is built on tc-lib-pdf.
 *
 * @package configuration
 */

$pdfConfig = array();

/**
 * Directory of the fonts, with a trailing slash.
 *
 * The fonts are in the JSON format of tc-lib-pdf-font, in one subdirectory per font set.
 * See the README.md in the directory on how to add a font.
 */
$pdfConfig['fonts_directory'] = APPPATH . 'fonts' . DIRECTORY_SEPARATOR . 'pdf' . DIRECTORY_SEPARATOR;

/**
 * Page format, for example A4, A3, LETTER or LEGAL, and page orientation: P = portrait, L = landscape
 */
$pdfConfig['page_format'] = 'A4';
$pdfConfig['page_orientation'] = 'P';

/**
 * Whether a new page is started when the content reaches the bottom of the page
 */
$pdfConfig['page_break_auto'] = true;

/**
 * Default creator and author of the document
 */
$pdfConfig['creator'] = 'LimeSurvey';
$pdfConfig['author'] = 'LimeSurvey';

/**
 * Page margins in mm
 */
$pdfConfig['margin_top']    = 27;
$pdfConfig['margin_bottom'] = 27;
$pdfConfig['margin_left']   = 15;
$pdfConfig['margin_right']  = 15;

/**
 * Fonts and font sizes in points
 */
$pdfConfig['page_font'] = 'dejavusans';
$pdfConfig['page_font_size'] = 9;
$pdfConfig['data_font'] = 'dejavusans';
$pdfConfig['data_font_size'] = 8;
$pdfConfig['mono_font'] = 'freemono';

/**
 * Page header: whether it is printed, font, font size and distance from the top of the page in mm
 */
$pdfConfig['header_on'] = true;
$pdfConfig['header_font'] = $pdfConfig['page_font'];
$pdfConfig['header_font_size'] = 10;
$pdfConfig['header_margin'] = 5;

/**
 * Page footer: whether it is printed, font, font size and distance from the bottom of the page in mm
 */
$pdfConfig['footer_on'] = true;
$pdfConfig['footer_font'] = $pdfConfig['page_font'];
$pdfConfig['footer_font_size'] = 8;
$pdfConfig['footer_margin'] = 10;

/**
 * Height of a line in relation to the font size
 */
$pdfConfig['cell_height_ratio'] = 1.25;

return $pdfConfig;
