# Fonts of the PDF exports

The PDF exports of LimeSurvey (print answers, statistics, response export, queXML) are created
with [tc-lib-pdf](https://github.com/tecnickcom/tc-lib-pdf). This directory holds its fonts,
in the JSON format of [tc-lib-pdf-font](https://github.com/tecnickcom/tc-lib-pdf-font).
The directory is set in `application/config/pdf.php` (`fonts_directory`).

| Directory  | Fonts                                                                 |
|------------|-----------------------------------------------------------------------|
| `core`     | The 14 standard PDF fonts (Helvetica, Times, Courier, ...), not embedded |
| `pdfa`     | Embeddable replacements of the standard fonts, used in tagged PDF files |
| `dejavu`   | DejaVu Sans, Serif and Mono, the default fonts                         |
| `freefont` | GNU FreeFont (FreeSans, FreeSerif, FreeMono)                           |
| `cid0`     | Chinese, Japanese and Korean fonts (cid0cs, cid0ct, cid0jp, cid0kr), not embedded |

Each font is a `<name>.json` file with the metrics of the font, and for the fonts which are
embedded a compressed font file (`<name>.z`) and a character map (`<name>.ctg.z`).

## How the fonts were created

The files are the output of the font converter of tc-lib-pdf-font 4.13.0:

    php vendor/tecnickcom/tc-lib-pdf-font/util/build_fonts.php

The converter downloads the font sources and writes the font sets to
`vendor/tecnickcom/tc-lib-pdf-font/target/fonts`. The sets listed above were copied from there.
Composer packages do not ship the converted fonts.

## How to add a font

Convert a TrueType or OpenType font with

    php vendor/tecnickcom/tc-lib-pdf-font/util/convert.php --fonts=/path/to/font.ttf --outpath=/path/to/output/

and copy the created files to a new subdirectory of this directory. The name of the JSON file
is the name of the font for `$config['pdfdefaultfont']` and `$config['alternatepdffontfile']`.

## Licences

DejaVu fonts: Bitstream Vera licence. GNU FreeFont: GNU General Public License v3 or later
with font exception. See the websites of the fonts for the licence texts.
