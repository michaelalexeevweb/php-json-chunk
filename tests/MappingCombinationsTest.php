<?php

declare(strict_types=1);

namespace PhpJsonChunk\Tests;

use DateTimeImmutable;
use PhpJsonChunk\JsonChunkReader;
use PhpJsonChunk\MappingException;
use PhpJsonChunk\Source\StringSource;
use PhpJsonChunk\Tests\Mapping\Address;
use PhpJsonChunk\Tests\Mapping\Pets\Cat;
use PhpJsonChunk\Tests\Mapping\Pets\Dog;
use PhpJsonChunk\Tests\Mapping\Pets\Pet;
use PhpJsonChunk\Tests\Mapping\Status;
use PHPUnit\Framework\TestCase;
use Throwable;

require_once __DIR__ . '/Mapping/Pets.php';

/**
 * mapTo() over every type built from a few blocks, three deep: each leaf — a scalar, a float, an enum,
 * a date, a class, a discriminated interface — inside lists, maps, shapes, nullables and unions with
 * an int, in every order.
 *
 * Each type comes with the value it is given, the value it must become, and values it must refuse
 * with the path to where they go wrong — worked out alongside the type, by the plain recursion below,
 * not by the mapper. And each type is written several ways — `list<T>`, `T[]`, `array<int, T>`;
 * `T|null`, `null|T`, `?T`; members in another order and grouped by parentheses; in #[MapType], in
 * `@param`, in `@var` — and every way must give the same object, or the same error at the same path.
 */
final class MappingCombinationsTest extends TestCase
{
    private const DEPTH = 3;

    private const PARAMETERS = ['byAttribute', 'byParam', 'byVar'];

    private static int $classes = 0;

    public function testEveryCombinationThreeDeepIsBuiltAndRefusedTheSameWayHoweverItIsWritten(): void
    {
        $types = 0;
        $checks = 0;

        foreach (self::types(self::DEPTH) as $type) {
            $types++;
            $written = self::writings($type);

            // What it becomes: one class per writing, whose three parameters are typed by #[MapType],
            // by `@param` and by `@var`.
            foreach ($written as $writing) {
                $object = $this->map(self::classFor($writing), array_fill_keys(self::PARAMETERS, $type['value']), $writing);
                foreach (self::PARAMETERS as $parameter) {
                    self::assertEquals($type['expected'], $object->{$parameter}, sprintf('%s via %s', $writing, $parameter));
                    // assertEquals takes 2 for 2.0: the types must match too.
                    self::assertSame(var_export($type['expected'], true), var_export($object->{$parameter}, true), sprintf('%s via %s', $writing, $parameter));
                    $checks++;
                }
            }

            // What it refuses: the same error at the same path, whichever way it is written. The fault
            // goes to one parameter at a time, the others given what they take.
            foreach ($type['bad'] as [$value, $path, $fragment]) {
                $messages = [];
                foreach ($written as $writing) {
                    foreach (self::PARAMETERS as $parameter) {
                        $fields = array_fill_keys(self::PARAMETERS, $type['value']);
                        $fields[$parameter] = $value;
                        $label = sprintf('%s via %s, given %s', $writing, $parameter, json_encode($value));
                        try {
                            $this->map(self::classFor($writing), $fields, $label, rethrow: true);
                            self::fail(sprintf('%s: no MappingException.', $label));
                        } catch (MappingException $exception) {
                            self::assertSame([$parameter, ...$path], $exception->getPath(), $label . ': ' . $exception->getMessage());
                            self::assertStringContainsString($fragment, $exception->getMessage(), $label);
                            // The class and the parameter differ between writings; the rest must not.
                            $message = $exception->getMessage();
                            $messages[] = substr($message, (int) strpos($message, '"', (int) strpos($message, ' at "') + 5));
                        }
                        $checks++;
                    }
                }

                self::assertCount(1, array_unique($messages), sprintf('%s: messages differ: %s', $type['text'], implode(' | ', array_unique($messages))));
            }

            self::forgetGeneratedMappers();
        }

        // A guard on the generator itself: fewer means a block stopped combining.
        self::assertSame(884, $types);
        self::assertGreaterThan(16000, $checks);
    }

    /**
     * Every type up to $depth composites over the leaves, with what it is given, what it becomes and
     * what it refuses.
     *
     * @return iterable<int, array{text: string, node: array<int, mixed>, value: mixed, expected: mixed, bad: array<int, array{0: mixed, 1: array<int, int|string>, 2: string}>}>
     */
    private static function types(int $depth): iterable
    {
        $level = self::leaves();
        yield from $level;

        for ($i = 1; $i <= $depth; $i++) {
            $next = [];
            foreach ($level as $inner) {
                foreach (self::composites($inner) as $outer) {
                    $next[] = $outer;
                }
            }

            yield from $next;
            $level = $next;
        }
    }

    /**
     * @return array<int, array{text: string, node: array<int, mixed>, value: mixed, expected: mixed, bad: array<int, array{0: mixed, 1: array<int, int|string>, 2: string}>, builds: bool, kinds: array<int, string>}>
     */
    private static function leaves(): array
    {
        $date = '2024-05-06T10:00:00+00:00';

        return [
            ['text' => 'int', 'node' => ['int'], 'value' => 7, 'expected' => 7, 'bad' => [], 'builds' => false, 'kinds' => ['int']],
            ['text' => 'string', 'node' => ['string'], 'value' => 's', 'expected' => 's', 'bad' => [], 'builds' => false, 'kinds' => ['string']],
            ['text' => 'float', 'node' => ['float'], 'value' => 2, 'expected' => 2.0, 'bad' => [], 'builds' => true, 'kinds' => ['float', 'int']],
            [
                'text' => '\\' . Status::class,
                'node' => ['class', Status::class],
                'value' => 'blocked',
                'expected' => Status::Blocked,
                'bad' => [['gone', [], '"gone" is not a valid backing value']],
                'builds' => true,
                'kinds' => ['string'],
            ],
            [
                'text' => '\\' . DateTimeImmutable::class,
                'node' => ['class', DateTimeImmutable::class],
                'value' => $date,
                'expected' => new DateTimeImmutable($date),
                'bad' => [[5, [], 'A date is built from a string, got int']],
                'builds' => true,
                'kinds' => ['string'],
            ],
            [
                'text' => '\\' . Address::class,
                'node' => ['class', Address::class],
                'value' => ['city' => 'c', 'zip' => 'z'],
                'expected' => new Address('c', 'z'),
                'bad' => [[['city' => 'c'], [], 'needs "zip"'], [['city' => 'c', 'zip' => 1], [], 'Argument #2 ($zip) must be of type string, int given']],
                'builds' => true,
                'kinds' => ['array'],
            ],
            [
                'text' => '\\' . Pet::class,
                'node' => ['class', Pet::class],
                'value' => ['type' => 'dog', 'name' => 'Rex'],
                'expected' => new Dog('Rex'),
                'bad' => [[['type' => 'cow'], [], 'The "type" field is "cow", not one of "cat", "dog"']],
                'builds' => true,
                'kinds' => ['array'],
            ],
        ];
    }

    /**
     * What $inner can be put inside: a list, a map, a shape, a nullable, a union with an int.
     *
     * @param array{text: string, node: array<int, mixed>, value: mixed, expected: mixed, bad: array<int, array{0: mixed, 1: array<int, int|string>, 2: string}>, builds: bool, kinds: array<int, string>} $inner
     *
     * @return iterable<int, array{text: string, node: array<int, mixed>, value: mixed, expected: mixed, bad: array<int, array{0: mixed, 1: array<int, int|string>, 2: string}>, builds: bool, kinds: array<int, string>}>
     */
    private static function composites(array $inner): iterable
    {
        $prefix = static fn(array $bad, int|string $key): array => array_map(
            static fn(array $case): array => [$case[0], [$key, ...$case[1]], $case[2]],
            $bad,
        );
        $nullable = in_array('null', $inner['kinds'], true);

        // list<T>: two items, a fault in the second.
        $bad = array_map(
            static fn(array $case): array => [[$inner['value'], $case[0]], [1, ...$case[1]], $case[2]],
            $inner['bad'],
        );
        if ($inner['builds'] && !$nullable) {
            $bad[] = [[$inner['value'], null], [1], 'null given'];
        }
        yield [
            'text' => 'list<' . $inner['text'] . '>',
            'node' => ['list', $inner['node']],
            'value' => [$inner['value'], $inner['value']],
            'expected' => [$inner['expected'], $inner['expected']],
            'bad' => $bad,
            'builds' => $inner['builds'],
            'kinds' => ['array'],
        ];

        // array<string, T>
        yield [
            'text' => 'array<string, ' . $inner['text'] . '>',
            'node' => ['map', $inner['node']],
            'value' => ['k' => $inner['value']],
            'expected' => ['k' => $inner['expected']],
            'bad' => array_map(
                static fn(array $case): array => [['k' => $case[0]], ['k', ...$case[1]], $case[2]],
                $inner['bad'],
            ),
            'builds' => $inner['builds'],
            'kinds' => ['array'],
        ];

        // array{item: T, n: int} — a key it does not name is kept as it is.
        yield [
            'text' => 'array{item: ' . $inner['text'] . ', n: int}',
            'node' => ['shape', $inner['node']],
            'value' => ['item' => $inner['value'], 'n' => 1, 'other' => 'kept'],
            'expected' => ['item' => $inner['expected'], 'n' => 1, 'other' => 'kept'],
            'bad' => array_map(
                static fn(array $case): array => [['item' => $case[0], 'n' => 1], ['item', ...$case[1]], $case[2]],
                $inner['bad'],
            ),
            'builds' => $inner['builds'],
            'kinds' => ['array'],
        ];

        // T|null
        if (!$nullable) {
            yield [
                'text' => $inner['text'] . '|null',
                'node' => ['nullable', $inner['node']],
                'value' => $inner['value'],
                'expected' => $inner['expected'],
                'bad' => $inner['bad'],
                'builds' => $inner['builds'],
                'kinds' => [...$inner['kinds'], 'null'],
            ];
        }

        // T|int, where an int is not already something T takes.
        if (!in_array('int', $inner['kinds'], true)) {
            yield [
                'text' => $inner['text'] . '|int',
                'node' => ['orInt', $inner['node']],
                'value' => $inner['value'],
                'expected' => $inner['expected'],
                // An int is now taken as it is: a fault that was an int is no fault here.
                'bad' => array_values(array_filter($inner['bad'], static fn(array $case): bool => !is_int($case[0]))),
                'builds' => $inner['builds'],
                'kinds' => [...$inner['kinds'], 'int'],
            ];
        }
    }

    /**
     * The ways of writing $type: as it was built, and two others, each with every composite written
     * differently.
     *
     * @param array{node: array<int, mixed>} $type
     *
     * @return array<int, string>
     */
    private static function writings(array $type): array
    {
        return array_values(array_unique([
            self::write($type['node'], 0),
            self::write($type['node'], 1),
            self::write($type['node'], 2),
        ]));
    }

    /**
     * @param array<int, mixed> $node
     */
    private static function write(array $node, int $style): string
    {
        $inner = is_array($node[1] ?? null) ? $node[1] : null;
        $innerText = $inner === null ? '' : self::write($inner, $style);
        // A union written inside `T[]` or after `?` needs parentheses to stay one.
        $grouped = str_contains($innerText, '|') ? '(' . $innerText . ')' : $innerText;

        return match ($node[0]) {
            'int', 'string', 'float' => (string) $node[0],
            'class' => '\\' . (string) $node[1],
            'list' => match ($style) {
                0 => 'list<' . $innerText . '>',
                1 => $grouped . '[]',
                default => 'array<int, ' . $innerText . '>',
            },
            'map' => $style === 2 ? 'non-empty-array<string, ' . $innerText . '>' : 'array<string, ' . $innerText . '>',
            'shape' => match ($style) {
                0 => 'array{item: ' . $innerText . ', n: int}',
                1 => 'array{n: int, item: ' . $innerText . '}',
                default => 'array{item: ' . $innerText . ', n?: int, ...}',
            },
            'nullable' => match ($style) {
                0 => $innerText . '|null',
                1 => 'null|' . $innerText,
                default => '?' . $grouped,
            },
            'orInt' => match ($style) {
                0 => $innerText . '|int',
                1 => 'int|' . $innerText,
                default => '(int)|(' . $innerText . ')',
            },
            default => throw new \LogicException('Unknown node.'),
        };
    }

    /**
     * A class whose parameters are typed $type three ways: `byAttribute` by #[MapType], `byParam` by
     * `@param`, `byVar` by `@var` on the promoted property.
     *
     * @return class-string
     */
    private static function classFor(string $type): string
    {
        static $made = [];
        if (array_key_exists($type, $made)) {
            return $made[$type];
        }

        $name = 'MappingCombination' . ++self::$classes;
        // Declared at run time, one per writing: the mapper keeps one mapper per class.
        eval(sprintf(
            "namespace PhpJsonChunk\\Tests\\Generated;\nfinal class %s\n{\n"
                . "    /**\n     * @param %s \$byParam\n     */\n"
                . "    public function __construct(\n"
                . "        #[\\PhpJsonChunk\\Attribute\\MapType(%s)]\n        public readonly mixed \$byAttribute,\n"
                . "        public readonly mixed \$byParam,\n"
                . "        /** @var %s */\n        public readonly mixed \$byVar,\n"
                . "    ) {\n    }\n}\n",
            $name,
            $type,
            var_export($type, true),
            $type,
        ));

        /** @var class-string $class */
        $class = 'PhpJsonChunk\\Tests\\Generated\\' . $name;

        return $made[$type] = $class;
    }

    /**
     * Some three thousand classes are declared here, and PHP never lets a class go; their mappers can
     * go, and must, or the suite runs out of memory after this test.
     */
    private static function forgetGeneratedMappers(): void
    {
        (static function (): void {
            foreach (array_keys(self::$mappers) as $class) {
                if (str_starts_with($class, 'PhpJsonChunk\\Tests\\Generated\\')) {
                    unset(self::$mappers[$class]);
                }
            }
        })->bindTo(null, \PhpJsonChunk\Internal\ObjectMapper::class)();
    }

    /**
     * @param class-string $class
     * @param array<string, mixed> $fields
     */
    private function map(string $class, array $fields, string $label, bool $rethrow = false): object
    {
        $json = (string) json_encode([$fields], JSON_THROW_ON_ERROR);

        try {
            return (new JsonChunkReader())->mapTo($class)->getFirst(new StringSource($json));
        } catch (MappingException $exception) {
            if ($rethrow) {
                throw $exception;
            }

            self::fail(sprintf('%s: %s', $label, $exception->getMessage()));
        } catch (Throwable $exception) {
            self::fail(sprintf('%s: %s: %s', $label, $exception::class, $exception->getMessage()));
        }
    }
}
