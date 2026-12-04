<?php

declare(strict_types=1);

// No namespace: the imports of the file are the global namespace's.
use PhpJsonChunk\Tests\Mapping\Address as GlobalPlace;

final class GlobalPlaceHolder
{
    /**
     * @param list<GlobalPlace> $places
     */
    public function __construct(
        public readonly array $places,
    ) {
    }
}
