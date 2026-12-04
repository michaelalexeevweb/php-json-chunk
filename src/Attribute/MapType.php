<?php

declare(strict_types=1);

namespace PhpJsonChunk\Attribute;

use Attribute;

/**
 * The type a constructor parameter is built as, written as in phpdoc:
 * `#[MapType('array<int|Tag>')]`, `#[MapType('array{first: Address, count: int}')]`. Read by mapTo()
 * before the phpdoc and the declared type, and needed only where neither says it — there is no phpdoc,
 * or it says something else for static analysis. Names resolve as in the class's file.
 */
#[Attribute(Attribute::TARGET_PARAMETER | Attribute::TARGET_PROPERTY)]
final class MapType
{
    public function __construct(
        public readonly string $type,
    ) {
    }
}
