<?php

declare(strict_types=1);

namespace PhpJsonChunk\Attribute;

use Attribute;

/**
 * The key a constructor parameter is filled from, when it is not the parameter's own name:
 * `#[JsonKey('created_at')] public DateTimeImmutable $createdAt`. Read by mapTo().
 */
#[Attribute(Attribute::TARGET_PARAMETER | Attribute::TARGET_PROPERTY)]
final class JsonKey
{
    public function __construct(
        public readonly string $name,
    ) {
    }
}
