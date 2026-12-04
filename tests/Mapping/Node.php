<?php

declare(strict_types=1);

namespace PhpJsonChunk\Tests\Mapping;

final class Node
{
    /**
     * @param list<self> $children
     */
    public function __construct(
        public readonly string $name,
        public readonly array $children = [],
        public readonly Node|null $parent = null,
    ) {
    }
}
