<?php

declare(strict_types=1);

namespace PhpJsonChunk\Tests\Mapping\Imports {
    use PhpJsonChunk\Tests\Mapping\{Address as Place, Parts\Label,};
    use PhpJsonChunk\Tests\Mapping as M;
    use PhpJsonChunk\Tests\Mapping\Address /* a comment inside the statement */ as Spot;
    use \PhpJsonChunk\Tests\Mapping\Parts\Label as Badge;
    use PhpJsonChunk\Tests\Mapping\{
        function helper,
        Address as Where,
        FUNCTION strlen AS Spot,
        const LIMIT,
    };
    USE FUNCTION strlen AS length;
    use const PHP_EOL;

    final class Holder
    {
        /**
         * @param list<Place> $places
         * @param list<Label> $labels
         * @param list<M\Parts\Label> $nested
         * @param list<Spot> $spots
         * @param list<Badge> $badges
         * @param list<Where> $wheres
         */
        public function __construct(
            public readonly array $places = [],
            public readonly array $labels = [],
            public readonly array $nested = [],
            public readonly array $spots = [],
            public readonly array $badges = [],
            public readonly array $wheres = [],
        ) {
            $name = 'x';
            // A brace opened inside a string is closed inside it: the depth of what follows stays right.
            $unused = "{$name}" . strlen(PHP_EOL) . length('');
        }
    }
}

namespace PhpJsonChunk\Tests\Mapping\Imports\Other {
    // The same alias as above, for another class: imports are per namespace, not per file.
    use PhpJsonChunk\Tests\Mapping\Address as Label;

    final class Holder
    {
        /**
         * @param list<Label> $labels
         */
        public function __construct(
            public readonly array $labels,
        ) {
        }
    }
}

namespace PhpJsonChunk\Tests\Mapping\Parts {
    // A function imported under a class's name is not that class.
    use function strlen as Label;

    final class LabelHolder
    {
        /**
         * @param list<Label> $labels
         */
        public function __construct(
            public readonly array $labels,
        ) {
            $unused = Label('');
        }
    }
}
