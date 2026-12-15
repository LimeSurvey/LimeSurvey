<?php

declare(strict_types=1);

/**
 * TcpdfTag.php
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

namespace Com\Tecnick\Pdf\HTML;

/**
 * Com\Tecnick\Pdf\HTML\TcpdfTag
 *
 * HTML <tcpdf> tag method calls.
 *
 * @category  Library
 * @package   Pdf
 * @author    Nicola Asuni <info@tecnick.com>
 * @copyright 2002-2026 Nicola Asuni - Tecnick.com LTD
 * @license   https://www.gnu.org/copyleft/lesser.html GNU-LGPL v3 (see LICENSE)
 * @link      https://github.com/tecnickcom/tc-lib-pdf
 *
 * @phpstan-require-extends \Com\Tecnick\Pdf\HTML
 *
 * @phpstan-import-type THTMLAttrib from \Com\Tecnick\Pdf\HTML
 * @phpstan-import-type THTMLRenderContext from \Com\Tecnick\Pdf\HTML
 * @phpstan-import-type THTMLTcpdfObject from \Com\Tecnick\Pdf\HTML
 */
trait TcpdfTag
{
    /**
     * Serialize a method call for a TCPDF tag (<tcpdf data="..." />).
     *
     * The payload is signed with a random key of this instance: only payloads
     * created by the same instance are accepted when the HTML is rendered.
     *
     * Format: <hlen>+<hmac>+<urlencoded-json>, where the JSON is {'m': method, 'p': params}.
     *
     * @param string $method Method name.
     * @param array<array-key, mixed> $params Method parameters.
     *
     * @return string Serialized data, or an empty string if the parameters cannot be encoded.
     */
    public function serializeHTMLTcpdfTag(string $method, array $params = []): string
    {
        $json = \json_encode(['m' => $method, 'p' => $params]);
        if ($json === false) {
            return '';
        }

        $encoded = \urlencode($json);
        $hash = $this->getHTMLTcpdfTagHash($encoded);

        return \strlen($hash) . '+' . $hash . '+' . $encoded;
    }

    /**
     * Returns the HMAC of an encoded TCPDF tag payload.
     */
    protected function getHTMLTcpdfTagHash(string $encoded): string
    {
        return \hash_hmac('sha256', $encoded, $this->htmlTcpdfTagKey);
    }

    /**
     * Parse serialized TCPDF tag data payload.
     *
     * Supported format: <hlen>+<hmac>+<urlencoded-json>
     * where JSON decodes to: {'m': string, 'p': array}.
     * Returns null when the HMAC does not match (see serializeHTMLTcpdfTag()).
     *
     * @return ?array{m: string, p: array<int, mixed>}
     */
    protected function parseHTMLTcpdfSerializedData(string $data): ?array
    {
        $hpos = \strpos($data, '+');
        if ($hpos === false || $hpos <= 0) {
            return null;
        }

        $hlen = (int) \substr($data, 0, $hpos);
        if ($hlen <= 0 || ($data[$hpos + 1 + $hlen] ?? '') !== '+') {
            return null;
        }

        $hash = \substr($data, $hpos + 1, $hlen);
        $encoded = \substr($data, $hpos + 2 + $hlen);
        if ($encoded === '' || !\hash_equals($this->getHTMLTcpdfTagHash($encoded), $hash)) {
            return null;
        }

        /** @var array<string, mixed>|null $decoded */
        $decoded = \json_decode(\urldecode($encoded), true);
        if (!isset($decoded['m']) || !\is_string($decoded['m'])) {
            return null;
        }

        $method = $decoded['m'];

        $params = [];
        if (isset($decoded['p']) && \is_array($decoded['p'])) {
            $params = \array_values($decoded['p']);
        }

        return [
            'm' => $method,
            'p' => $params,
        ];
    }

    /**
     * Check if a TCPDF HTML callback method is allowed.
     */
    protected function isAllowedHTMLTcpdfMethod(string $method): bool
    {
        if (\defined('K_ALLOWED_TCPDF_TAGS') && \is_string(\constant('K_ALLOWED_TCPDF_TAGS'))) {
            return \str_contains((string) \constant('K_ALLOWED_TCPDF_TAGS'), '|' . $method . '|');
        }

        return \in_array(\strtolower($method), ['pagebreak', 'addpage'], true);
    }

    /**
     * Returns the object drawn by a TCPDF tag method, or null to run the method
     * as a call at the tag position (see runHTMLTcpdfTagCall()).
     *
     * An object is a form XObject template (see newXObjectTemplate()) laid out
     * as an image box of the given size. The display is 'block' or 'inline';
     * valign is 'top', 'middle' or 'bottom' (inline boxes); halign is '', 'L',
     * 'C' or 'R' (block boxes, '' follows the text alignment).
     * Called once per payload; the returned object is reused.
     *
     * @param string $method Method name.
     * @param array<int, mixed> $params Method parameters.
     *
     * @return ?THTMLTcpdfObject
     */
    protected function getHTMLTcpdfTagObject(string $method, array $params): ?array
    {
        unset($method, $params);
        return null;
    }

    /**
     * Runs the method of a TCPDF tag that draws no object and returns the PDF
     * code to add at the tag position.
     *
     * Not called by render passes whose output is discarded.
     *
     * @param string $method Method name.
     * @param array<int, mixed> $params Method parameters.
     * @param float $posx Abscissa of the tag position.
     * @param float $posy Ordinate of the tag position.
     *
     * @return string PDF code.
     */
    protected function runHTMLTcpdfTagCall(string $method, array $params, float $posx, float $posy): string
    {
        unset($posx, $posy);
        /** @var callable $callback */
        $callback = [$this, $method];
        \call_user_func_array($callback, $params);

        return '';
    }

    /**
     * Replace the TCPDF tags that draw an object with the image (and block
     * container) tokens that lay the object out.
     *
     * @param array<int, string> $elm HTML tokens.
     *
     * @return array<int, string>
     */
    protected function expandHTMLTcpdfObjectTags(array $elm): array
    {
        $out = [];
        foreach ($elm as $token) {
            $next = $token[6] ?? '';
            if (\strncasecmp($token, '<tcpdf', 6) !== 0 || !\in_array($next, [' ', "\t", "\n", "\r", '/', '>'], true)) {
                $out[] = $token;
                continue;
            }

            $attr = $this->parseHTMLTagAttributeValues(\substr($token, 1, -1), 'tcpdf');
            $src = $this->getHTMLTcpdfObjectSource($attr['data'] ?? '');
            $obj = $this->htmlTcpdfObjects[$src] ?? null;
            if ($obj === null) {
                $out[] = $token;
                continue;
            }

            $img = \sprintf(
                '<img src="%s" width="%Fpt" height="%Fpt" alt="%s"',
                $src,
                $this->toPoints($obj['width']),
                $this->toPoints($obj['height']),
                $this->escapeHTMLTcpdfAttribute($attr['alt'] ?? $obj['alt']),
            );
            if ($obj['display'] !== 'block') {
                $img .= ' align="' . $obj['valign'] . '"';
            }

            foreach (['class', 'id', 'style'] as $name) {
                if (!isset($attr[$name])) {
                    continue;
                }

                $img .= ' ' . $name . '="' . $this->escapeHTMLTcpdfAttribute($attr[$name]) . '"';
            }

            $img .= ' />';
            if ($obj['display'] !== 'block') {
                $out[] = $img;
                continue;
            }

            $align = match ($obj['halign']) {
                'L' => ' style="text-align:left"',
                'C' => ' style="text-align:center"',
                'R' => ' style="text-align:right"',
                default => '',
            };
            $out[] = '<div' . $align . '>';
            $out[] = $img;
            $out[] = '</div>';
        }

        return $out;
    }

    /**
     * Escape a value for a double-quoted HTML attribute.
     */
    protected function escapeHTMLTcpdfAttribute(string $value): string
    {
        return \htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, $this->encoding);
    }

    /**
     * Returns the image source of the object drawn by a TCPDF tag payload, or
     * an empty string when the payload draws no object.
     *
     * The source carries an HMAC of this instance, so markup cannot refer to an
     * object it did not create through a TCPDF tag.
     */
    protected function getHTMLTcpdfObjectSource(string $data): string
    {
        if ($data === '') {
            return '';
        }

        if (isset($this->htmlTcpdfObjectSources[$data])) {
            return $this->htmlTcpdfObjectSources[$data];
        }

        $this->htmlTcpdfObjectSources[$data] = '';
        $tagdata = $this->parseHTMLTcpdfSerializedData($data);
        if (
            $tagdata === null
            || \in_array(\strtolower($tagdata['m']), ['pagebreak', 'addpage'], true)
            || !$this->isAllowedHTMLTcpdfMethod($tagdata['m'])
        ) {
            return '';
        }

        try {
            $obj = $this->getHTMLTcpdfTagObject($tagdata['m'], $tagdata['p']);
        } catch (\Throwable) {
            return '';
        }

        if ($obj === null || $obj['tid'] === '' || $obj['width'] <= 0.0 || $obj['height'] <= 0.0) {
            return '';
        }

        $src = 'tcpdfobj:' . $this->getHTMLTcpdfTagHash('object:' . \count($this->htmlTcpdfObjects));
        $this->htmlTcpdfObjects[$src] = $obj;
        $this->htmlTcpdfObjectSources[$data] = $src;

        return $src;
    }

    /**
     * Returns the page break mode of a tcpdf tag that calls pageBreak or addPage:
     * 'true', 'left', 'right' (from its pagebreak attribute), or null for any other tag.
     *
     * @param THTMLAttrib $elm
     */
    protected function getHTMLTcpdfPageBreakMode(array $elm): ?string
    {
        $method = '';
        $rawData = isset($elm['attribute']['data']) && \is_string($elm['attribute']['data'])
            ? $elm['attribute']['data']
            : '';
        if ($rawData !== '') {
            $tagdata = $this->parseHTMLTcpdfSerializedData($rawData);
            if ($tagdata === null || !$this->isAllowedHTMLTcpdfMethod($tagdata['m'])) {
                return null;
            }

            $method = \strtolower($tagdata['m']);
        } elseif (isset($elm['attribute']['method']) && \is_string($elm['attribute']['method'])) {
            $method = \strtolower(\trim($elm['attribute']['method']));
        }

        if ($method !== 'pagebreak' && $method !== 'addpage') {
            return null;
        }

        if (
            isset($elm['attribute']['pagebreak'])
            && \is_string($elm['attribute']['pagebreak'])
            && $elm['attribute']['pagebreak'] !== ''
        ) {
            return \strtolower(\trim($elm['attribute']['pagebreak']));
        }

        return 'true';
    }

    /**
     * Process HTML opening tag <tcpdf>.
     *
     * @param THTMLRenderContext $hrc HTML render context.
     * @param int    $key DOM array key.
     * @param float  $tpx Abscissa of upper-left corner.
     * @param float  $tpy Ordinate of upper-left corner.
     * @param float  $tpw Width.
     * @param float  $tph Height.
     *
     * @return string PDF code.
     * @throws \Throwable
     */
    protected function parseHTMLTagOPENtcpdf(
        array &$hrc,
        int $key,
        float &$tpx,
        float &$tpy,
        float &$tpw,
        float &$tph,
    ): string {
        $elm = $this->getHTMLDOMNode($hrc['dom'], $key);
        if ($elm === null || $this->htmlDiscardDepth > 0) {
            return '';
        }
        unset($tph);

        // pageBreak and addPage are run before the tag is dispatched (see
        // getHTMLTcpdfPageBreakMode()).
        if ($this->getHTMLTcpdfPageBreakMode($elm) !== null) {
            return '';
        }

        $rawData = isset($elm['attribute']['data']) && \is_string($elm['attribute']['data'])
            ? $elm['attribute']['data']
            : '';
        if ($rawData === '') {
            return '';
        }

        $tagdata = $this->parseHTMLTcpdfSerializedData($rawData);
        if ($tagdata === null || !$this->isAllowedHTMLTcpdfMethod($tagdata['m'])) {
            return '';
        }

        try {
            $out = $this->runHTMLTcpdfTagCall($tagdata['m'], $tagdata['p'], $tpx, $tpy);
        } catch (\Throwable) {
            return '';
        }

        $this->resetHTMLLineCursor($hrc, $tpx, $tpw);

        return $out;
    }
}
