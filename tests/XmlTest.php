<?php

declare(strict_types=1);

namespace TickerTape\Tests;

use DOMDocument;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;
use PHPUnit\Framework\TestCase;
use TickerTape\Feed;
use TickerTape\Internal\XmlLoader;
use TickerTape\ParseException;
use TickerTape\SourceElement;
use TickerTape\SourcePart;
use TickerTape\SourcePartKind;

final class XmlTest extends TestCase
{
    public function testReadOnlySourcePreservesMixedContentAndNamespaceDeclarations(): void
    {
        $xml = '<r xmlns:p="urn:first" p:a="" xmlns="urn:default">a<![CDATA[b]]>'
            . '<p:x xmlns:p="urn:second" p:a="c"/>d<!--e--><?example f?><p:x/><plain xmlns=""/></r>';
        $root = XmlLoader::load($xml);
        self::assertSame('urn:default', $root->namespaceUri);
        self::assertSame('', $root->attribute('a', 'urn:first')?->value);
        self::assertSame('urn:first', $root->attribute('p', 'http://www.w3.org/2000/xmlns/')?->value);
        self::assertSame('urn:default', $root->attribute('xmlns', 'http://www.w3.org/2000/xmlns/')?->value);
        self::assertSame('', $root->elements('plain')[0]->attribute('xmlns', 'http://www.w3.org/2000/xmlns/')?->value);
        self::assertSame('abd', $root->text());
        $children = $root->children();
        self::assertInstanceOf(SourceElement::class, $children[2]);
        self::assertSame('urn:second', $children[2]->namespaceUri);
        self::assertSame('c', $children[2]->attribute('a', 'urn:second')?->value);
        self::assertSame('/*[1]/*[2]', $root->elements('x', 'urn:first')[0]->location->path);
        self::assertInstanceOf(SourcePart::class, $children[1]);
        self::assertSame(SourcePartKind::Cdata, $children[1]->kind);
        self::assertInstanceOf(SourcePart::class, $children[4]);
        self::assertSame(SourcePartKind::Comment, $children[4]->kind);
        self::assertInstanceOf(SourcePart::class, $children[5]);
        self::assertSame('example', $children[5]->target);
        self::assertSame('f', $children[5]->value);
    }

    public function testParsesUtf16AndDecodesOrdinaryReferences(): void
    {
        $ascii = '<?xml version="1.0" encoding="UTF-16"?><r>&amp;&#65;</r>';
        $bytes = "\xFF\xFE" . implode("\0", str_split($ascii)) . "\0";

        self::assertSame('&A', XmlLoader::load($bytes)->text());
    }

    public function testRejectsUtf16Doctype(): void
    {
        $ascii = '<?xml version="1.0" encoding="UTF-16"?><!DOCTYPE r><r/>';
        $bytes = "\xFF\xFE" . implode("\0", str_split($ascii)) . "\0";

        self::assertSame('xml.dtd-disallowed', self::failure($bytes)->issues[0]->code);
    }

    /** @return iterable<string, array{string, string, string}> */
    public static function rejectedInput(): iterable
    {
        yield 'empty' => ['', 'xml.malformed', 'empty'];
        yield 'truncated' => ['<r>', 'xml.malformed', 'well formed'];
        yield 'extra root' => ['<r/><extra/>', 'xml.malformed', 'well formed'];
        yield 'unbound prefix' => ['<p:r/>', 'xml.malformed', 'well formed'];
        yield 'doctype' => ['<!DOCTYPE r><r/>', 'xml.dtd-disallowed', 'disallowed'];
        yield 'internal expansion' => [
            '<!DOCTYPE r [<!ENTITY a "12345"><!ENTITY b "&a;&a;&a;">]><r>&b;</r>',
            'xml.dtd-disallowed',
            'disallowed',
        ];
        yield 'depth limit' => [str_repeat('<r>', 65) . str_repeat('</r>', 65), 'xml.limit-exceeded', 'depth limit'];
        yield 'node limit including attributes' => [
            '<r>' . str_repeat('<x a=""/>', 50_000) . '</r>',
            'xml.limit-exceeded',
            'node limit',
        ];
    }

    #[DataProvider('rejectedInput')]
    public function testRejectsInvalidOrOversizedXml(string $xml, string $code, string $messagePart): void
    {
        $first = self::failure($xml)->issues[0];
        self::assertSame($code, $first->code);
        self::assertStringContainsString($messagePart, $first->message);
    }

    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function testRejectsInputThatExceedsByteLimit(): void
    {
        $xml = str_repeat(' ', 16 * 1024 * 1024 + 1);

        self::assertStringContainsString('byte limit', self::failure($xml)->issues[0]->message);
    }

    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function testRejectsDecodedInputThatExceedsLimit(): void
    {
        $data = str_repeat("\xA4", 2 * 1024 * 1024);
        $xml = '<?xml version="1.0" encoding="ISO-8859-15"?><r>'
            . str_repeat('<x>' . $data . '</x>', 6) . '</r>';

        self::assertStringContainsString('decoded data limit', self::failure($xml)->issues[0]->message);
    }

    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function testExternalResourcesAreInertAndCallerLoaderIsRestored(): void
    {
        $loader = libxml_get_external_entity_loader();
        $calls = 0;
        $callerLoader = static function () use (&$calls): null {
            ++$calls;

            return null;
        };
        libxml_set_external_entity_loader($callerLoader);

        $file = tempnam(sys_get_temp_dir(), 'ticker-tape-');
        self::assertNotFalse($file);
        file_put_contents($file, 'private-canary');
        $listener = stream_socket_server('tcp://127.0.0.1:0');
        self::assertIsResource($listener);
        try {
            $address = stream_socket_get_name($listener, false);
            self::assertIsString($address);
            $http = "http://$address/entity";
            $fileUri = "file://$file";
            foreach ([$fileUri, $http] as $uri) {
                foreach ([
                    '<!DOCTYPE r SYSTEM "' . $uri . '"><r/>',
                    '<!DOCTYPE r [<!ENTITY ext SYSTEM "' . $uri . '">]><r>&ext;</r>',
                    '<!DOCTYPE r [<!ENTITY % ext SYSTEM "' . $uri . '">%ext;]><r/>',
                ] as $xml) {
                    $failure = self::failure($xml);
                    self::assertSame('xml.dtd-disallowed', $failure->issues[0]->code);
                    self::assertStringNotContainsString($uri, $failure->getMessage());
                    self::assertStringNotContainsString('private-canary', $failure->getMessage());
                    self::assertSame($callerLoader, libxml_get_external_entity_loader());
                }
            }
            $root = XmlLoader::load('<r xmlns:i="http://www.w3.org/2001/XInclude">'
                . '<?xml-stylesheet href="' . $http . '"?>'
                . '<i:include href="' . $fileUri . '"/></r>');
            self::assertSame($fileUri, $root->elements('include', 'http://www.w3.org/2001/XInclude')[0]
                ->attribute('href')?->value);
            self::assertSame('', $root->text());
            self::assertSame($callerLoader, libxml_get_external_entity_loader());
            self::assertSame(0, $calls);
            // A nonblocking check avoids waiting for a connection that must never occur.
            $read = [$listener];
            $write = $except = null;
            self::assertSame(0, stream_select($read, $write, $except, 0));
        } finally {
            fclose($listener);
            unlink($file);
            libxml_set_external_entity_loader($loader);
        }
    }

    public function testRestoresErrorModeAndKeepsExistingErrorsSeparate(): void
    {
        $mode = libxml_use_internal_errors(true);
        try {
            libxml_clear_errors();
            $document = new DOMDocument();
            $document->loadXML('<before>');
            $original = libxml_get_errors()[0];

            self::assertSame('r', XmlLoader::load('<r/>')->localName);
            self::assertEquals($original, libxml_get_errors()[0]);
            $failure = self::failure("<r>\n</bad>");
            self::assertSame(2, $failure->issues[0]->location->line);
            self::assertEquals($original, libxml_get_errors()[0]);
            self::assertTrue(libxml_use_internal_errors());

            libxml_use_internal_errors(false);
            self::failure('<bad>');
            self::assertFalse(libxml_use_internal_errors());
            self::assertSame([], libxml_get_errors());
        } finally {
            libxml_clear_errors();
            libxml_use_internal_errors($mode);
        }
    }

    private static function failure(string $xml): ParseException
    {
        try {
            Feed::parse($xml);
        } catch (ParseException $failure) {
            return $failure;
        }

        self::fail('Expected the XML parser to fail.');
    }
}
