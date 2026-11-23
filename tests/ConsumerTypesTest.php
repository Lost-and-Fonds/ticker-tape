<?php

declare(strict_types=1);

namespace TickerTape\Tests;

use PHPStan\Testing\TypeInferenceTestCase;
use PHPUnit\Framework\Attributes\DataProvider;

final class ConsumerTypesTest extends TypeInferenceTestCase
{
    /** @return iterable<string, array{string, string, ...}> */
    public static function consumerAssertions(): iterable
    {
        yield from self::gatherAssertTypes(__DIR__ . '/types/consumer.php');
    }

    #[DataProvider('consumerAssertions')]
    public function testConsumerTypes(string $kind, string $file, mixed ...$assertion): void
    {
        $this->assertFileAsserts($kind, $file, ...$assertion);
    }
}
