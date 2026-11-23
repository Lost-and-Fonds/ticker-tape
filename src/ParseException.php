<?php

declare(strict_types=1);

namespace TickerTape;

final class ParseException extends \RuntimeException
{
    /**
     * @internal
     * @param non-empty-list<Issue> $issues
     */
    public function __construct(public readonly array $issues)
    {
        parent::__construct($issues[0]->message);
    }
}
