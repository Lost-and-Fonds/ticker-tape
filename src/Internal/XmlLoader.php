<?php

declare(strict_types=1);

namespace TickerTape\Internal;

use DOMDocument;
use TickerTape\Issue;
use TickerTape\ParseException;
use TickerTape\Severity;
use TickerTape\SourceElement;
use TickerTape\SourceLocation;
use XMLReader;

/** @internal */
final class XmlLoader
{
    private const MAX_INPUT = 16 * 1024 * 1024;
    private const MAX_DECODED = 32 * 1024 * 1024;
    private const MAX_NODES = 100_000;
    private const MAX_DEPTH = 64;

    public static function load(string $xml): SourceElement
    {
        if (strlen($xml) > self::MAX_INPUT) {
            self::fail('xml.limit-exceeded', 'The XML input exceeds the byte limit.');
        }
        if ($xml === '') {
            self::fail('xml.malformed', 'The XML input is empty.');
        }

        $previousLoader = libxml_get_external_entity_loader();
        $previousMode = libxml_use_internal_errors(true);
        $previousErrorCount = count(libxml_get_errors());
        libxml_set_external_entity_loader(static fn (): null => null);

        // PHP can emit a wrapper warning in addition to recording the libxml error.
        set_error_handler(static fn (): bool => true, E_WARNING);
        try {
            $flags = LIBXML_NONET | (defined('LIBXML_NO_XXE') ? LIBXML_NO_XXE : 0);
            self::preflight($xml, $flags, $previousErrorCount);

            $document = new DOMDocument();
            $loaded = $document->loadXML($xml, $flags);
            self::checkErrors($previousErrorCount, !$loaded);
            if ($document->doctype !== null) {
                self::fail('xml.dtd-disallowed', 'XML document type declarations are disallowed.');
            }
            if ($document->documentElement === null) {
                self::fail('xml.malformed', 'The XML document has no root element.');
            }

            return new SourceElement($document->documentElement, '/*[1]');
        } finally {
            restore_error_handler();
            libxml_set_external_entity_loader($previousLoader);
            if ($previousErrorCount === 0) {
                libxml_clear_errors();
            }
            libxml_use_internal_errors($previousMode);
        }
    }

    private static function preflight(string $xml, int $flags, int $previousErrorCount): void
    {
        $reader = XMLReader::XML($xml, null, $flags);
        if (!$reader instanceof XMLReader) {
            self::checkErrors($previousErrorCount, true);
            return;
        }

        $nodes = 0;
        $bytes = 0;
        try {
            while ($reader->read()) {
                if ($reader->nodeType === XMLReader::DOC_TYPE) {
                    self::fail('xml.dtd-disallowed', 'XML document type declarations are disallowed.');
                }
                if ($reader->nodeType === XMLReader::ENTITY_REF) {
                    self::fail('xml.entity-disallowed', 'General XML entity references are disallowed.');
                }
                if ($reader->nodeType === XMLReader::END_ELEMENT) {
                    continue;
                }
                if ($reader->nodeType === XMLReader::ELEMENT && $reader->depth >= self::MAX_DEPTH) {
                    self::fail('xml.limit-exceeded', 'The XML input exceeds the element depth limit.');
                }

                self::countNode($reader, $nodes, $bytes);
                if ($reader->moveToFirstAttribute()) {
                    do {
                        self::countNode($reader, $nodes, $bytes);
                    } while ($reader->moveToNextAttribute());
                    $reader->moveToElement();
                }
            }
            self::checkErrors($previousErrorCount);
        } finally {
            $reader->close();
        }
    }

    private static function countNode(XMLReader $reader, int &$nodes, int &$bytes): void
    {
        if (++$nodes > self::MAX_NODES) {
            self::fail('xml.limit-exceeded', 'The XML input exceeds the source node limit.');
        }
        $bytes += strlen($reader->name) + strlen($reader->value);
        if ($bytes > self::MAX_DECODED) {
            self::fail('xml.limit-exceeded', 'The XML input exceeds the decoded data limit.');
        }
    }

    private static function checkErrors(int $offset, bool $failed = false): void
    {
        $issues = [];
        foreach (array_slice(libxml_get_errors(), $offset) as $error) {
            if ($error->level < LIBXML_ERR_ERROR) {
                continue;
            }

            $issues[] = new Issue(
                'xml.malformed',
                Severity::Error,
                'The XML document is not well formed.',
                new SourceLocation(line: $error->line ?: null, column: $error->column ?: null),
            );
            if (count($issues) === 16) {
                break;
            }
        }
        if ($issues !== []) {
            throw new ParseException($issues);
        }
        if ($failed) {
            self::fail('xml.malformed', 'The XML document could not be read.');
        }
    }

    private static function fail(string $code, string $message): never
    {
        throw new ParseException([new Issue($code, Severity::Error, $message, new SourceLocation())]);
    }
}
