<?php

declare(strict_types=1);

namespace TickerTape;

use DOMElement;
use DOMProcessingInstruction;

final readonly class SourceElement
{
    public ?string $namespaceUri;
    public ?string $prefix;
    public string $localName;
    public SourceLocation $location;

    /** @internal */
    public function __construct(private DOMElement $node, private string $path)
    {
        $this->localName = $node->localName ?? $node->tagName;
        $this->namespaceUri = $node->namespaceURI;
        $this->prefix = $node->prefix === '' ? null : $node->prefix;
        $this->location = new SourceLocation($path);
    }

    /** @return list<SourceElement> */
    public function elements(string $localName, ?string $namespaceUri = null): array
    {
        return iterator_to_array($this->childElements($localName, $namespaceUri), preserve_keys: false);
    }

    /**
     * @internal
     * @return iterable<int, SourceElement>
     */
    public function childElements(?string $localName = null, ?string $namespaceUri = null): iterable
    {
        $position = 0;
        foreach ($this->node->childNodes as $child) {
            if ($child instanceof DOMElement) {
                ++$position;
                if ($localName === null || ($child->localName === $localName && $child->namespaceURI === $namespaceUri)) {
                    yield new self($child, $this->path . '/*[' . $position . ']');
                }
            }
        }
    }

    public function attribute(string $localName, ?string $namespaceUri = null): ?SourceAttribute
    {
        foreach ($this->attributes() as $attribute) {
            if ($attribute->localName === $localName && $attribute->namespaceUri === $namespaceUri) {
                return $attribute;
            }
        }

        return null;
    }

    /** @return list<SourceAttribute> */
    public function attributes(): array
    {
        $attributes = [];
        $position = 0;
        foreach ($this->node->getAttributeNames() as $name) {
            $attribute = $this->node->getAttributeNode($name);
            $location = new SourceLocation($this->path . '/@*[' . ++$position . ']');
            if ($attribute instanceof \DOMAttr) {
                $attributes[] = new SourceAttribute(
                    $attribute->namespaceURI,
                    $attribute->prefix === '' ? null : $attribute->prefix,
                    $attribute->localName ?? $attribute->name,
                    $attribute->value,
                    $location,
                );
            } else {
                // Legacy DOM enumerates namespace declarations separately from DOMAttr.
                $attributes[] = new SourceAttribute(
                    'http://www.w3.org/2000/xmlns/',
                    $name === 'xmlns' ? null : 'xmlns',
                    $name === 'xmlns' ? 'xmlns' : substr($name, 6),
                    $this->node->getAttribute($name),
                    $location,
                );
            }
        }

        return $attributes;
    }

    /** @return list<SourceElement|SourcePart> */
    public function children(): array
    {
        $children = [];
        $position = 0;
        foreach ($this->node->childNodes as $child) {
            if ($child instanceof DOMElement) {
                $children[] = new self($child, $this->path . '/*[' . ++$position . ']');
                continue;
            }

            $kind = match ($child->nodeType) {
                XML_TEXT_NODE => SourcePartKind::Text,
                XML_CDATA_SECTION_NODE => SourcePartKind::Cdata,
                XML_COMMENT_NODE => SourcePartKind::Comment,
                XML_PI_NODE => SourcePartKind::ProcessingInstruction,
                default => throw new \LogicException('Unexpected node in parsed XML.'),
            };
            $children[] = new SourcePart(
                $kind,
                $child->nodeValue ?? '',
                $child instanceof DOMProcessingInstruction ? $child->target : null,
            );
        }

        return $children;
    }

    public function text(): string
    {
        return $this->node->textContent;
    }
}
