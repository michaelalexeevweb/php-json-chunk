<?php

declare(strict_types=1);

namespace PhpJsonChunk\Tests\Mapping\Parts;

final class Label
{
    public function __construct(
        public readonly string $text,
    ) {
    }
}
