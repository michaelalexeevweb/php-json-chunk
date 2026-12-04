<?php

declare(strict_types=1);

namespace PhpJsonChunk\Tests\Mapping;

use Countable;

enum Plain
{
    case One;
}

final class EitherHolder
{
    public function __construct(
        public readonly Address|Parts\Label $value,
    ) {
    }
}

final class PlainEnumHolder
{
    public function __construct(
        public readonly Plain $value,
    ) {
    }
}

final class NoConstructor
{
    public int $id = 0;
}

final class VariadicHolder
{
    public function __construct(int ...$ids)
    {
    }
}

final class InterfaceHolder
{
    public function __construct(
        public readonly Countable $value,
    ) {
    }
}

final class UnknownItemHolder
{
    /**
     * @param list<Missing> $items
     */
    public function __construct(
        public readonly array $items,
    ) {
    }
}

final class SameKeyTwice
{
    public function __construct(
        public readonly int $id,
        #[\PhpJsonChunk\Attribute\JsonKey('id')]
        public readonly int $otherId,
    ) {
    }
}

final class MapTypeUnreadable
{
    public function __construct(
        #[\PhpJsonChunk\Attribute\MapType('array<int, (Address>')]
        public readonly array $value,
    ) {
    }
}

final class MapTypeMissing
{
    public function __construct(
        #[\PhpJsonChunk\Attribute\MapType('list<Nowhere>')]
        public readonly array $value,
    ) {
    }
}

final class AmbiguousString
{
    /**
     * @param list<Status|string> $values
     */
    public function __construct(
        public readonly array $values,
    ) {
    }
}

final class GenericHolder
{
    /**
     * @param \ArrayObject<int, Address> $values
     */
    public function __construct(
        public readonly mixed $values,
    ) {
    }
}

final class ClassInUnion
{
    /**
     * @param array<int|Parts\Label> $items
     */
    public function __construct(
        public readonly array $items,
    ) {
    }
}

final class ClassInShape
{
    /**
     * @param array{first: Address, count: int} $pair
     */
    public function __construct(
        public readonly array $pair,
    ) {
    }
}

final class NothingToBuild
{
    /**
     * @param array<int|array<string>> $mixed
     * @param list<class-string<Address>> $classes
     * @param array{city: string, 'zip-code': int} $shape
     */
    public function __construct(
        public readonly array $mixed,
        public readonly array $classes,
        public readonly array $shape,
    ) {
    }
}

final class Unions
{
    /**
     * @param list<Parts\Label|null> $maybe
     * @param list<Parts\Label> $never
     * @param array<string, int|float> $numbers
     */
    public function __construct(
        public readonly int|Address $either,
        public readonly array $maybe = [],
        public readonly array $never = [],
        public readonly array $numbers = [],
        #[\PhpJsonChunk\Attribute\MapType('array{at: \DateTimeImmutable, tags?: list<Parts\Label>}')]
        public readonly array $meta = [],
    ) {
    }
}
