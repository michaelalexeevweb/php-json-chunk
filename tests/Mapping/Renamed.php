<?php

declare(strict_types=1);

namespace PhpJsonChunk\Tests\Mapping;

use DateTimeImmutable;
use PhpJsonChunk\Attribute\JsonKey;
use PhpJsonChunk\Attribute\MapType;
use PhpJsonChunk\Tests\Mapping\Parts\Label;

final class Renamed
{
    /**
     * @param list<string> $labels the phpdoc says strings; the attribute is what the mapper follows
     */
    public function __construct(
        #[JsonKey('order_id')]
        public readonly int $orderId,
        #[JsonKey('created_at')]
        public readonly DateTimeImmutable $createdAt,
        #[JsonKey('billing_address')]
        public readonly Address|null $billingAddress,
        #[JsonKey('labels'), MapType('list<Label>')]
        public readonly array $labels,
        #[MapType('array<string, Address>')]
        public readonly array $byName = [],
        #[JsonKey('total_sum')]
        public readonly float $total = 0.0,
        public readonly string $plain = 'default',
    ) {
    }
}
