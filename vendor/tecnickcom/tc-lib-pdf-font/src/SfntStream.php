<?php

declare(strict_types=1);

/**
 * SfntStream.php
 *
 * @category  Library
 * @package   PdfFont
 * @author    Nicola Asuni <info@tecnick.com>
 * @copyright 2011-2026 Nicola Asuni - Tecnick.com LTD
 * @license   https://www.gnu.org/copyleft/lesser.html GNU-LGPL v3 (see LICENSE)
 * @link      https://github.com/tecnickcom/tc-lib-pdf-font
 *
 * This file is part of tc-lib-pdf-font software library.
 */

namespace Com\Tecnick\Pdf\Font;

use Com\Tecnick\File\Byte;
use Com\Tecnick\File\Exception as FileException;
use Com\Tecnick\File\File as ObjFile;

/**
 * Com\Tecnick\Pdf\Font\SfntStream
 *
 * Decodes the prefix of an sfnt font program (TrueType or OpenType) on demand, reading
 * and inflating it in chunks, reads its table directory and returns table data as Byte
 * readers.
 *
 * @category  Library
 * @package   PdfFont
 * @author    Nicola Asuni <info@tecnick.com>
 * @copyright 2011-2026 Nicola Asuni - Tecnick.com LTD
 * @license   https://www.gnu.org/copyleft/lesser.html GNU-LGPL v3 (see LICENSE)
 * @link      https://github.com/tecnickcom/tc-lib-pdf-font
 */
final class SfntStream
{
    /**
     * Size in bytes of the sfnt header: version, numTables, searchRange, entrySelector, rangeShift.
     */
    private const HEADER_SIZE = 12;

    /**
     * Size in bytes of a table record: tag, checksum, offset, length.
     */
    private const RECORD_SIZE = 16;

    /**
     * Highest number of table records accepted.
     */
    private const MAX_TABLES = 512;

    /**
     * Size in bytes of the chunks read from the program.
     */
    private const CHUNK_SIZE = 4096;

    /**
     * Largest program prefix decoded when no program size is given (128 MiB).
     */
    private const MAX_LENGTH = 134_217_728;

    /**
     * Decoded program prefix.
     */
    private string $data = '';

    /**
     * Inflate context of a compressed program, or null for a raw program.
     */
    private ?\InflateContext $inflater = null;

    /**
     * True when the current chunk of the iterator was already decoded.
     */
    private bool $consumed = false;

    /**
     * @param \Iterator<int, string> $chunks     Consecutive chunks of the program.
     * @param bool                   $compressed True when the program is a zlib stream.
     * @param int                    $limit      Largest program prefix to decode.
     * @param resource|null          $handle     Open file the chunks are read from, closed by close().
     */
    private function __construct(
        private readonly \Iterator $chunks,
        private readonly bool $compressed,
        private readonly int $limit,
        private mixed $handle = null,
    ) {
        if ($compressed) {
            $context = \inflate_init(ZLIB_ENCODING_DEFLATE);
            $this->inflater = $context === false ? null : $context;
        }
    }

    /**
     * Returns a stream over a font program held in memory.
     *
     * @param string $program    Font program.
     * @param bool   $compressed True when the program is a zlib stream.
     * @param int    $length     Size of the uncompressed program, or 0 when unknown.
     */
    public static function fromString(string $program, bool $compressed, int $length = 0): self
    {
        $chunks = $compressed ? \str_split($program, self::CHUNK_SIZE) : [$program];
        return new self(new \ArrayIterator($chunks), $compressed, self::limit($length));
    }

    /**
     * Returns a stream over a font program file, or null when the file cannot be opened.
     *
     * The file is opened through the file helper, so it must be in one of its allowed paths.
     * The caller closes the stream with close().
     *
     * @param ObjFile $fileHelper File helper.
     * @param string  $file       Font program file.
     * @param bool    $compressed True when the program is a zlib stream.
     * @param int     $length     Size of the uncompressed program, or 0 when unknown.
     */
    public static function fromFile(ObjFile $fileHelper, string $file, bool $compressed, int $length = 0): ?self
    {
        try {
            $handle = $fileHelper->fopenLocal($file, 'rb');
        } catch (FileException) {
            return null;
        }

        return new self(self::fileChunks($fileHelper, $handle), $compressed, self::limit($length), $handle);
    }

    /**
     * Close the file of a stream opened with fromFile().
     */
    public function close(): void
    {
        if (\is_resource($this->handle)) {
            \fclose($this->handle);
        }

        $this->handle = null;
    }

    /**
     * Returns the table records of the program, keyed by tag, or an empty array when the
     * header or the table directory cannot be read. The last record of a tag is kept, as
     * the TrueType importer does.
     *
     * @return array<string, array{'offset': int, 'length': int}>
     */
    public function getTables(): array
    {
        if (!$this->fill(self::HEADER_SIZE)) {
            return [];
        }

        $version = \substr($this->data, 0, 4);
        if ($version !== "\x00\x01\x00\x00" && $version !== 'true' && $version !== 'OTTO') {
            return [];
        }

        $numTables = (new Byte(\substr($this->data, 4, 2)))->getUShort(0);
        if ($numTables < 1 || $numTables > self::MAX_TABLES) {
            return [];
        }

        if (!$this->fill(self::HEADER_SIZE + ($numTables * self::RECORD_SIZE))) {
            return [];
        }

        $dir = new Byte(\substr($this->data, self::HEADER_SIZE, $numTables * self::RECORD_SIZE));
        $tables = [];
        for ($idx = 0; $idx < $numTables; ++$idx) {
            $rec = $idx * self::RECORD_SIZE;
            $tables[\substr($this->data, self::HEADER_SIZE + $rec, 4)] = [
                'offset' => $dir->getULong($rec + 8),
                'length' => $dir->getULong($rec + 12),
            ];
        }

        return $tables;
    }

    /**
     * Decode the program until the prefix holds at least the given number of bytes.
     *
     * @param int $length Number of bytes required.
     *
     * @return bool False when the program is shorter, the length is over the limit, or the
     *              program is not a valid zlib stream.
     */
    public function fill(int $length): bool
    {
        if ($length > $this->limit) {
            return false;
        }

        while (\strlen($this->data) < $length) {
            // the iterator moves to the next chunk only when that chunk is needed
            if ($this->consumed) {
                $this->chunks->next();
            }

            if (!$this->chunks->valid()) {
                return false;
            }

            $chunk = (string) $this->chunks->current();
            $this->consumed = true;
            if ($this->compressed) {
                $chunk = $this->inflater === null ? false : self::inflate($this->inflater, $chunk);
                if ($chunk === false) {
                    return false;
                }
            }

            $this->data .= $chunk;
        }

        return true;
    }

    /**
     * Returns the first bytes of a table, decoding the program up to their end, or null when
     * the table declares fewer bytes or the program ends before them.
     *
     * @param array{'offset': int, 'length': int} $table  Table record from getTables().
     * @param int                                 $length Number of bytes required.
     */
    public function getTableBytes(array $table, int $length): ?Byte
    {
        if ($table['length'] < $length || !$this->fill($table['offset'] + $length)) {
            return null;
        }

        return new Byte(\substr($this->data, $table['offset'], $length));
    }

    /**
     * Returns the largest program prefix to decode for the given program size.
     *
     * @param int $length Size of the uncompressed program, or 0 when unknown.
     */
    private static function limit(int $length): int
    {
        return $length > 0 ? \min($length, self::MAX_LENGTH) : self::MAX_LENGTH;
    }

    /**
     * Yields the consecutive chunks of an open file, up to its end or the first read error.
     *
     * @param ObjFile  $fileHelper File helper.
     * @param resource $handle     File pointer resource.
     *
     * @return \Generator<int, string>
     */
    private static function fileChunks(ObjFile $fileHelper, mixed $handle): \Generator
    {
        while (true) {
            try {
                yield $fileHelper->rfRead($handle, self::CHUNK_SIZE);
            } catch (FileException) {
                return;
            }
        }
    }

    /**
     * Inflate a chunk of the compressed program.
     *
     * The E_WARNING inflate_add() emits for a corrupt stream is silenced.
     *
     * @param \InflateContext $inflater Inflate context.
     * @param string          $chunk    Compressed data.
     *
     * @return string|false The decoded data, or false when the stream is not valid.
     */
    private static function inflate(\InflateContext $inflater, string $chunk): string|false
    {
        \set_error_handler(static fn(): bool => true, E_WARNING);

        try {
            return \inflate_add($inflater, $chunk, ZLIB_SYNC_FLUSH);
        } finally {
            \restore_error_handler();
        }
    }
}
