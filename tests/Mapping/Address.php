<?php

declare(strict_types=1);

namespace PhpJsonChunk\Tests\Mapping;

final class Address
{
    public function __construct(
        public readonly string $city,
        public readonly string $zip,
    ) {
    }
}
