<?php

declare(strict_types=1);

namespace PhpJsonChunk\Tests\Mapping\First;

use PhpJsonChunk\Tests\Mapping\Address as Thing;

final class Holder
{
    /**
     * @param list<Thing> $things
     */
    public function __construct(
        public readonly array $things,
    ) {
    }
}

namespace PhpJsonChunk\Tests\Mapping\Second;

// The second namespace of the file, written without braces: its own Thing.
use PhpJsonChunk\Tests\Mapping\Parts\Label as Thing;

final class Holder
{
    /**
     * @param list<Thing> $things
     */
    public function __construct(
        public readonly array $things,
    ) {
    }
}
