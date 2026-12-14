<?php

declare(strict_types=1);

/**
 * ImporterInterface.php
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

namespace Com\Tecnick\Pdf\Import;

/**
 * Com\Tecnick\Pdf\Import\ImporterInterface
 *
 * Contract for the PDF import orchestrator.
 * Defining this interface decouples the tc-lib-pdf main library from the concrete
 * import implementation, so the Import\ classes can be extracted into a separate
 * tc-lib-pdf-import package without breaking the public API.
 *
 * @category  Library
 * @package   Pdf
 * @author    Nicola Asuni <info@tecnick.com>
 * @copyright 2002-2026 Nicola Asuni - Tecnick.com LTD
 * @license   https://www.gnu.org/copyleft/lesser.html GNU-LGPL v3 (see LICENSE)
 * @link      https://github.com/tecnickcom/tc-lib-pdf
 *
 * @phpstan-type ImportOptions array{
 *     box?:               string,
 *     respectRotation?:   bool,
 *     groupXObject?:      bool,
 *     cache?:             bool,
 * }
 *
 * @phpstan-type ParserOptions array{
 *     ignore_filter_errors?: bool,
 *     decode_streams?:       bool,
 *     strict_limits?:        bool,
 *     max_stream_size?:      int,
 *     max_resolution_depth?: int,
 *     max_nesting_depth?:    int,
 * }
 */
interface ImporterInterface
{
    /**
     * Register a source PDF file and return a stable source identifier.
     *
     * @param string               $path File path to a readable PDF inside allowedPaths.
     * @param array<string, mixed> $cfg  Optional parser configuration.
     *
     * @phpstan-param ParserOptions|array<string, mixed> $cfg
     *
     * @return string Source document identifier.
     *
     * @throws ImportSourceNotFoundException     If the file cannot be read.
     * @throws ImportCorruptedSourceException    If the file cannot be parsed.
     * @throws ImportResourceLimitException      If the nesting depth limit is exceeded, or any
     *                                           limit is reached with 'strict_limits'.
     * @throws ImportUnsupportedFeatureException If the source is encrypted.
     */
    public function setImportSourceFile(string $path, array $cfg = []): string;

    /**
     * Register a source PDF from raw binary data and return a stable source identifier.
     *
     * @param string               $data Raw PDF binary data.
     * @param array<string, mixed> $cfg  Optional parser configuration.
     *
     * @phpstan-param ParserOptions|array<string, mixed> $cfg
     *
     * @return string Source document identifier (SHA-256 of the data).
     *
     * @throws ImportCorruptedSourceException    If the data cannot be parsed.
     * @throws ImportResourceLimitException      If the nesting depth limit is exceeded, or any
     *                                           limit is reached with 'strict_limits'.
     * @throws ImportUnsupportedFeatureException If the source is encrypted.
     */
    public function setImportSourceData(string $data, array $cfg = []): string;

    /**
     * Return the total number of pages in a registered source document.
     *
     * The count reflects the pages actually reachable through the /Kids page
     * tree; the declared /Count entry of the /Pages dictionary is ignored.
     *
     * @param string $sourceId Source document identifier returned by setImportSource*.
     *
     * @return int Total page count.
     *
     * @throws ImportSourceNotFoundException  If the source ID is not registered.
     * @throws ImportCorruptedSourceException If the page tree is malformed.
     */
    public function getSourcePageCount(string $sourceId): int;

    /**
     * Import one page from a registered source document and return a PageTemplateInterface.
     *
     * @param string               $sourceId Source document identifier.
     * @param int                  $pageNum  1-based page number.
     * @param array<string, mixed> $options  Import options (box, groupXObject, cache, respectRotation).
     *
     * @return PageTemplateInterface Imported page template.
     *
     * @throws ImportSourceNotFoundException     If the source ID is not registered.
     * @throws ImportPageOutOfRangeException     If the page number is out of range.
     * @throws ImportCorruptedSourceException    If the page tree is malformed.
     * @throws ImportUnsupportedFeatureException If an unsupported feature is encountered.
     */
    public function importPage(string $sourceId, int $pageNum, array $options = []): PageTemplateInterface;

    /**
     * Import multiple pages from a registered source document.
     *
     * @param string               $sourceId Source document identifier.
     * @param array<int>|null      $range    1-based page numbers to import, or null for all pages.
     * @param array<string, mixed> $options  Import options (same as importPage).
     *
     * @return array<int, PageTemplateInterface> Indexed array, one entry per requested page.
     *
     * @throws ImportSourceNotFoundException     If the source ID is not registered.
     * @throws ImportPageOutOfRangeException     If any page number is out of range.
     * @throws ImportCorruptedSourceException    If the page tree is malformed.
     * @throws ImportUnsupportedFeatureException If an unsupported feature is encountered.
     */
    public function importPages(string $sourceId, ?array $range = null, array $options = []): array;

    /**
     * Return the conformance warnings raised while pages were imported.
     *
     * @return array<int, string>
     */
    public function getWarnings(): array;

    /**
     * Flush all queued raw PDF object bytes to the output stream.
     * Must be called during the PDF body write phase (after XObjects have been emitted).
     *
     * @return string Serialized PDF object bytes ready for appending to the output stream.
     */
    public function getOutImportedObjects(): string;

    /**
     * Release parser memory and cached resources.
     * Should be called after getOutImportedObjects() completes.
     */
    public function cleanUp(): void;
}
