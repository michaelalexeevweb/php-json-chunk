<?php

declare(strict_types=1);

namespace PhpJsonChunk\Tests\Mapping;

use DateTimeImmutable;
use PhpJsonChunk\Tests\Mapping\Parts\Label as Tag;

final class Order
{
    /**
     * @param list<Tag> $tags the order's tags
     */
    public function __construct(
        public readonly int $id,
        public readonly Status $status,
        public readonly Address $address,
        public readonly array $tags,
        public readonly DateTimeImmutable $createdAt,
        public readonly float $total = 0.0,
        public readonly Address|null $billing = null,
        public readonly string|null $note = 'none',
    ) {
    }
}
