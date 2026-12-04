<?php

declare(strict_types=1);

namespace PhpJsonChunk\Tests\Mapping;

use DateTimeInterface;

final class Collections
{
    /**
     * @param array<string, float> $prices
     * @param list<list<Parts\Label>> $grid
     * @param array<string, \PhpJsonChunk\Tests\Mapping\Address> $addresses
     * @param array{a: int} $shape
     */
    public function __construct(
        public readonly array $prices,
        public readonly array $grid,
        public readonly array $addresses,
        /** @var Status[] */
        public readonly array $statuses,
        /** @var list<DateTimeInterface>|null */
        public readonly array|null $dates,
        public readonly array $shape,
        public readonly array $plain,
    ) {
    }
}
