<?php

declare(strict_types=1);

namespace PhpJsonChunk\Tests\Mapping\Deep;

use DateTimeImmutable;
use PhpJsonChunk\Attribute\Discriminator;
use PhpJsonChunk\Attribute\JsonKey;
use PhpJsonChunk\Attribute\MapType;
use PhpJsonChunk\Tests\Mapping\Status;

// Ten classes, each holding the next in another way: a list, a map, a shape, a declared union, a list
// of lists with nulls, a discriminated interface, a renamed key, a #[MapType] union, then an enum,
// a date and the last class.

final class Level1
{
    /**
     * @param list<Level2> $items
     */
    public function __construct(
        public readonly array $items,
    ) {
    }
}

final class Level2
{
    /**
     * @param array<string, Level3> $byKey
     */
    public function __construct(
        public readonly array $byKey,
    ) {
    }
}

final class Level3
{
    /**
     * @param array{inner: Level4, count: int} $pair
     */
    public function __construct(
        public readonly array $pair,
    ) {
    }
}

final class Level4
{
    public function __construct(
        public readonly Level5|int $either,
    ) {
    }
}

final class Level5
{
    /**
     * @param list<list<Level6|null>> $grid
     */
    public function __construct(
        public readonly array $grid,
    ) {
    }
}

final class Level6
{
    public function __construct(
        public readonly Level7 $pet,
    ) {
    }
}

#[Discriminator('kind', ['a' => Level7a::class, 'b' => Level7b::class])]
interface Level7
{
}

final class Level7a implements Level7
{
    public function __construct(
        #[JsonKey('next_level')]
        public readonly Level8 $next,
    ) {
    }
}

final class Level7b implements Level7
{
    public function __construct(
        public readonly string $note,
    ) {
    }
}

final class Level8
{
    public function __construct(
        #[MapType('array<int|Level9>')]
        public readonly array $mixed,
    ) {
    }
}

final class Level9
{
    public function __construct(
        public readonly Status $status,
        public readonly DateTimeImmutable $at,
        public readonly Level10 $last,
    ) {
    }
}

final class Level10
{
    public function __construct(
        public readonly string $value,
        public readonly float $ratio,
    ) {
    }
}

// Two classes that hold each other.

final class Branch
{
    /**
     * @param list<Leaf> $leaves
     */
    public function __construct(
        public readonly string $name,
        public readonly array $leaves = [],
    ) {
    }
}

final class Leaf
{
    public function __construct(
        public readonly string $name,
        public readonly Branch|null $branch = null,
    ) {
    }
}
