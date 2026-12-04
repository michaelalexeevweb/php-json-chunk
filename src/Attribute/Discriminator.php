<?php

declare(strict_types=1);

namespace PhpJsonChunk\Attribute;

use Attribute;

/**
 * Which class to build, read from a field of the JSON object itself:
 *
 * ```php
 * #[Discriminator('type', ['cat' => Cat::class, 'dog' => Dog::class])]
 * interface Pet {}
 * ```
 *
 * On an interface or a base class, it lets mapTo() build a parameter typed by it — `Pet $pet`,
 * `list<Pet>` — and a union of classes it maps, `Cat|Dog`. On a parameter, it settles that
 * parameter's unions of classes that share no such base.
 */
#[Attribute(Attribute::TARGET_CLASS | Attribute::TARGET_PARAMETER | Attribute::TARGET_PROPERTY)]
final class Discriminator
{
    /**
     * @param string $field the key of the JSON object that says which class it is
     * @param array<int|string, class-string> $map the value of that key => the class to build
     */
    public function __construct(
        public readonly string $field,
        public readonly array $map,
    ) {
    }
}
