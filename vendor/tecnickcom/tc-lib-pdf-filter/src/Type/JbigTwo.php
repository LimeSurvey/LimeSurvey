<?php

declare(strict_types=1);

/**
 * JbigTwo.php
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
 * Com\Tecnick\Pdf\Filter\Type\JbigTwo
 *
 * JBIG2Decode filter (PDF 32000-1:2008 §7.4.7).
 * Decompresses JBIG2 bi-level image data with the jbig2dec CLI tool
 * (https://jbig2dec.sourceforge.net/), which must be installed and on PATH.
 *
 * @category  Library
 * @package   PdfFilter
 * @author    Nicola Asuni <info@tecnick.com>
 * @copyright 2011-2026 Nicola Asuni - Tecnick.com LTD
 * @license   https://www.gnu.org/copyleft/lesser.html GNU-LGPL v3 (see LICENSE)
 * @link      https://github.com/tecnickcom/tc-lib-pdf-filter
 */
class JbigTwo implements \Com\Tecnick\Pdf\Filter\Type\Template
{
    /**
     * Decode the data.
     *
     * @param string               $data   Data to decode.
     * @param array<string, mixed> $params Optional DecodeParms dictionary.
     *   - 'JBIG2Globals' (string): shared JBIG2 segments referenced by the page stream.
     *
     * @return string Decoded data.
     *
     * @throws PPException if jbig2dec is not found or exits with an error.
     */
    public function decode(string $data, array $params = []): string
    {
        if ($data === '') {
            return '';
        }

        // the filesystem and process functions below are called unqualified so the
        // namespace fallback resolves them, allowing substitution in tests
        $binary = (string) shell_exec('command -v jbig2dec 2>/dev/null');
        if (\trim($binary) === '') {
            throw new PPException('JBIG2Decode requires the jbig2dec CLI tool to be installed and on PATH');
        }

        $inFile = tempnam(sys_get_temp_dir(), 'jbig2in_');
        if ($inFile === false) {
            throw new PPException('JBIG2Decode: failed to create temporary files');
        }

        // tempnam() creates the file, so from here every exit removes it
        $outFile = null;
        $globalsFile = null;
        try {
            $outFile = tempnam(sys_get_temp_dir(), 'jbig2out_');
            if ($outFile === false) {
                throw new PPException('JBIG2Decode: failed to create temporary files');
            }

            if (file_put_contents($inFile, $data) === false) {
                throw new PPException('JBIG2Decode: failed to write temporary input file');
            }

            $globalsFile = $this->writeGlobals($params['JBIG2Globals'] ?? null);
            $result = $this->runJbig2dec($inFile, $outFile, $globalsFile);
        } finally {
            $this->cleanupTempFile($inFile);
            if (\is_string($outFile)) {
                $this->cleanupTempFile($outFile);
            }

            if ($globalsFile !== null) {
                $this->cleanupTempFile($globalsFile);
            }
        }

        return $result;
    }

    /**
     * Write the optional JBIG2Globals stream to a temporary file.
     *
     * @param mixed $globals Shared JBIG2 segments as a string; any other value means none.
     *
     * @return string|null Path to the globals file, or null when there are no globals.
     *
     * @throws PPException if the temporary globals file cannot be created or written.
     */
    private function writeGlobals(mixed $globals): ?string
    {
        if (!\is_string($globals) || $globals === '') {
            return null;
        }

        $globalsFile = tempnam(sys_get_temp_dir(), 'jbig2glob_');
        if ($globalsFile === false) {
            throw new PPException('JBIG2Decode: failed to create temporary files');
        }

        if (file_put_contents($globalsFile, $globals) === false) {
            $this->cleanupTempFile($globalsFile);
            throw new PPException('JBIG2Decode: failed to write temporary globals file');
        }

        return $globalsFile;
    }

    /**
     * Remove a temporary file, suppressing the runtime warnings.
     *
     * @param string $path Path to the temporary file.
     */
    private function cleanupTempFile(string $path): void
    {
        \set_error_handler(static fn(): bool => true);
        try {
            unlink($path);
        } finally {
            \restore_error_handler();
        }
    }

    /**
     * Run jbig2dec to decode the input file into the output file.
     *
     * @param string      $inFile      Path to the input JBIG2 data file.
     * @param string      $outFile     Path to the output file.
     * @param string|null $globalsFile Path to the optional shared-globals file.
     *
     * @return string Decoded data.
     *
     * @throws PPException if jbig2dec fails to launch, exits non-zero, or output cannot be read.
     */
    private function runJbig2dec(string $inFile, string $outFile, ?string $globalsFile = null): string
    {
        // the globals stream (if any) must precede the page stream on the command line
        $globalsArg = $globalsFile !== null ? \escapeshellarg($globalsFile) . ' ' : '';
        $cmd = \sprintf(
            'jbig2dec -e -o %s %s%s 2>/dev/null',
            \escapeshellarg($outFile),
            $globalsArg,
            \escapeshellarg($inFile),
        );

        $pipes = [];
        $proc = proc_open($cmd, [], $pipes);
        if ($proc === false) {
            throw new PPException('JBIG2Decode: failed to launch jbig2dec');
        }

        $exitCode = proc_close($proc);

        if ($exitCode !== 0) {
            throw new PPException('JBIG2Decode: jbig2dec failed to decode the stream');
        }

        $result = file_get_contents($outFile);

        if ($result === false) {
            throw new PPException('JBIG2Decode: failed to read jbig2dec output');
        }

        // tempnam() pre-created the output file, so an empty read means jbig2dec wrote nothing
        if ($result === '') {
            throw new PPException('JBIG2Decode: jbig2dec produced no output');
        }

        return $result;
    }
}
