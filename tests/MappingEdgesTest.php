<?php

declare(strict_types=1);

namespace PhpJsonChunk\Tests;

use ArgumentCountError;
use DateTime;
use InvalidArgumentException;
use PhpJsonChunk\Internal\ObjectMapper;
use PhpJsonChunk\JsonChunkReader;
use PhpJsonChunk\MappingException;
use PhpJsonChunk\Partition;
use PhpJsonChunk\Source\StringSource;
use PhpJsonChunk\Tests\Mapping\Address;
use PhpJsonChunk\Tests\Mapping\Edges;
use PhpJsonChunk\Tests\Mapping\Imports;
use PhpJsonChunk\Tests\Mapping\Parts\Label;
use PhpJsonChunk\Tests\Mapping\Pets\Card;
use PhpJsonChunk\Tests\Mapping\Pets\Cat;
use PhpJsonChunk\Tests\Mapping\Pets\Dog;
use PhpJsonChunk\Tests\Mapping\Pets\Pet;
use PhpJsonChunk\Tests\Mapping\Status;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Generator;

require_once __DIR__ . '/Mapping/Pets.php';
require_once __DIR__ . '/Mapping/Edges.php';
require_once __DIR__ . '/Mapping/Imports.php';
require_once __DIR__ . '/Mapping/GlobalImports.php';
require_once __DIR__ . '/Mapping/TwoNamespaces.php';

/**
 * The corners of mapTo() one at a time: each declared type and phpdoc form the mapper reads, each
 * refusal, and each read of MappedReader that the other tests do not reach.
 */
final class MappingEdgesTest extends TestCase
{
    /** @var array<int, string> */
    private array $files = [];

    protected function tearDown(): void
    {
        foreach ($this->files as $file) {
            @unlink($file);
        }
    }

    public function testDeclaredTypesOfEveryKind(): void
    {
        self::assertSame(['any' => [1]], $this->mapOne(Edges\Untyped::class, '{"v":{"any":[1]}}')->v);

        $flags = $this->mapOne(Edges\Flags::class, '{"on":true,"next":{"on":false}}');
        self::assertTrue($flags->on);
        self::assertFalse($flags->next?->on);

        self::assertEquals(new Address('a', '1'), $this->mapOne(Edges\Documented::class, '{"address":{"city":"a","zip":"1"}}')->address);

        $dates = $this->mapOne(Edges\Dates::class, '{"mutable":"2024-01-01T00:00:00+00:00","local":"2024-02-02T00:00:00+00:00"}');
        self::assertEquals(new DateTime('2024-01-01T00:00:00+00:00'), $dates->mutable);
        self::assertInstanceOf(Edges\LocalDate::class, $dates->local);
        self::assertSame('2024-02-02', $dates->local->format('Y-m-d'));
    }

    public function testCollectionsOfMixedNullsAndShapes(): void
    {
        $collections = $this->mapOne(Edges\Collections::class, '{"anything":{"a":[1,{"b":2}]},"shape":{"a":null,"b":{"city":"x","zip":"0"}}}');

        self::assertSame(['a' => [1, ['b' => 2]]], $collections->anything);
        self::assertEquals(['a' => null, 'b' => new Address('x', '0')], $collections->shape);
    }

    public function testTheTypeAsItCanBeWritten(): void
    {
        $written = $this->mapOne(Edges\Written::class, '{"literal":"a","selves":[{"literal":1}],"bare":[1,2],"emptyGenerics":{"k":"v"},'
            . '"object":{"a":{"city":"kept"}},"boolOrClass":true,"mixed":{"m":1},'
            . '"unsealed":{"a":{"city":"x","zip":"0"},"b":2},"positional":[{"city":"y","zip":"1"},2]}');

        self::assertSame('a', $written->literal);
        self::assertInstanceOf(Edges\Written::class, $written->selves[0]);
        self::assertSame(1, $written->selves[0]->literal);
        self::assertSame([1, 2], $written->bare);
        self::assertSame(['k' => 'v'], $written->emptyGenerics);
        // An object shape is a JSON object as it is: its members are not built.
        self::assertSame(['a' => ['city' => 'kept']], $written->object);
        self::assertTrue($written->boolOrClass);
        self::assertSame(['m' => 1], $written->mixed);
        self::assertEquals(['a' => new Address('x', '0'), 'b' => 2], $written->unsealed);
        self::assertEquals([new Address('y', '1'), 2], $written->positional);

        self::assertEquals(new Address('z', '2'), $this->mapOne(Edges\BoolOrAddress::class, '{"value":{"city":"z","zip":"2"}}')->value);
        self::assertFalse($this->mapOne(Edges\BoolOrAddress::class, '{"value":false}')->value);
    }

    public function testAPhpdocThisDoesNotReadAndThatNamesNoClassFallsBackToTheDeclaredType(): void
    {
        self::assertSame('anything', $this->mapOne(Edges\UnreadWithoutClass::class, '{"value":"anything"}')->value);
    }

    public function testAPhpdocTypeWithSpacesBesideItsBars(): void
    {
        $spaced = $this->mapOne(Edges\Spaced::class, '{"addresses":[{"city":"a","zip":"1"}],"byName":{"x":{"city":"b","zip":"2"},"y":3}}');

        self::assertEquals([new Address('a', '1')], $spaced->addresses);
        self::assertEquals(['x' => new Address('b', '2'), 'y' => 3], $spaced->byName);
        self::assertNull($this->mapOne(Edges\Spaced::class, '{"addresses":null}')->addresses);
    }

    public function testAClassWithNoFileResolvesShortNamesInItsNamespace(): void
    {
        eval('namespace PhpJsonChunk\\Tests\\Mapping; final class Evaluated { /** @param list<Address> $v */ public function __construct(public readonly array $v) {} }');

        /** @var class-string $class */
        $class = 'PhpJsonChunk\\Tests\\Mapping\\Evaluated';
        $mapped = (new JsonChunkReader())->mapTo($class)->getFirst(new StringSource('[{"v":[{"city":"e","zip":"5"}]}]'));

        self::assertEquals([new Address('e', '5')], $mapped->v);
    }

    public function testImportsAreReadPerNamespaceWithGroupsAliasesAndBraces(): void
    {
        $holder = $this->mapOne(Imports\Holder::class, '{"places":[{"city":"a","zip":"1"}],"labels":[{"text":"t"}]}');
        self::assertEquals([new Address('a', '1')], $holder->places);
        self::assertEquals([new Label('t')], $holder->labels);

        // In the other namespace of the same file, Label is Address.
        $other = $this->mapOne(Imports\Other\Holder::class, '{"labels":[{"city":"b","zip":"2"}]}');
        self::assertEquals([new Address('b', '2')], $other->labels);

        $all = $this->mapOne(Imports\Holder::class, '{"nested":[{"text":"n"}],"spots":[{"city":"s","zip":"3"}],'
            . '"badges":[{"text":"b"}],"wheres":[{"city":"w","zip":"4"}]}');
        self::assertEquals([new Label('n')], $all->nested, 'an alias of a namespace, and a path under it');
        self::assertEquals([new Address('s', '3')], $all->spots, 'a comment inside the use statement');
        self::assertEquals([new Label('b')], $all->badges, 'a use statement with a leading backslash');
        self::assertEquals([new Address('w', '4')], $all->wheres, 'a group over lines, with a function and a constant in it');

        // A function imported under a class's name leaves the class to the namespace.
        $parts = $this->mapOne(\PhpJsonChunk\Tests\Mapping\Parts\LabelHolder::class, '{"labels":[{"text":"p"}]}');
        self::assertEquals([new Label('p')], $parts->labels);

        self::assertEquals([new Address('g', '5')], $this->mapOne(\GlobalPlaceHolder::class, '{"places":[{"city":"g","zip":"5"}]}')->places);
        self::assertEquals([new Address('f', '6')], $this->mapOne(\PhpJsonChunk\Tests\Mapping\First\Holder::class, '{"things":[{"city":"f","zip":"6"}]}')->things);
        self::assertEquals([new Label('s')], $this->mapOne(\PhpJsonChunk\Tests\Mapping\Second\Holder::class, '{"things":[{"text":"s"}]}')->things);
    }

    public function testDeclaredUnionsOfScalarsAndAClass(): void
    {
        $unions = $this->mapOne(Edges\DeclaredUnions::class, '{"text":"t","flag":true,"number":5,"items":[1],"maybe":false,"priority":2}');
        self::assertSame('t', $unions->text);
        self::assertTrue($unions->flag);
        self::assertSame(5.0, $unions->number);
        self::assertSame([1], $unions->items);
        self::assertFalse($unions->maybe);
        self::assertSame(Edges\Priority::High, $unions->priority);

        $objects = $this->mapOne(Edges\DeclaredUnions::class, '{"text":{"city":"a","zip":"1"},"flag":{"city":"b","zip":"2"},'
            . '"number":{"city":"c","zip":"3"},"items":[],"maybe":"m","priority":"p"}');
        self::assertEquals(new Address('a', '1'), $objects->text);
        self::assertEquals(new Address('b', '2'), $objects->flag);
        self::assertEquals(new Address('c', '3'), $objects->number);
        self::assertSame('m', $objects->maybe);
        self::assertSame('p', $objects->priority);

        self::assertSame('strlen', $this->mapOne(Edges\CallableHolder::class, '{"call":"strlen"}')->call);
    }

    public function testThePhpdocIsFollowedWhereTheDeclaredTypeNamesNoClass(): void
    {
        self::assertEquals([new Address('a', '1')], $this->mapOne(Edges\DeclaredArrayOrString::class, '{"value":[{"city":"a","zip":"1"}]}')->value);
        self::assertSame('s', $this->mapOne(Edges\DeclaredArrayOrString::class, '{"value":"s"}')->value);
    }

    public function testLiteralsAndNullableItems(): void
    {
        $literals = $this->mapOne(Edges\Literals::class, '{"one":1,"nullableItems":[null,{"city":"n","zip":"1"}]}');

        self::assertSame(1, $literals->one, 'a literal 1 is an int: no float takes it');
        self::assertEquals([null, new Address('n', '1')], $literals->nullableItems);
    }

    public function testAConcreteBaseWithItsOwnDiscriminatorSettlesAUnionWithItsChild(): void
    {
        self::assertEquals(new Edges\Bird('tweety'), $this->mapOne(Edges\AnimalOrBird::class, '{"value":{"kind":"bird","name":"tweety"}}')->value);
        self::assertEquals(new Edges\Animal('rex'), $this->mapOne(Edges\AnimalOrBird::class, '{"value":{"kind":"animal","name":"rex"}}')->value);
    }

    /**
     * PHP 8.2 and later: `true` as a declared type of its own.
     */
    public function testTrueAsADeclaredType(): void
    {
        if (PHP_VERSION_ID < 80200) {
            self::markTestSkipped('`true` is a type from PHP 8.2 on.');
        }

        eval('namespace PhpJsonChunk\\Tests\\Mapping\\Edges; final class TrueOrAddress { public function __construct(public readonly true|\\PhpJsonChunk\\Tests\\Mapping\\Address $value) {} }');

        /** @var class-string $class */
        $class = 'PhpJsonChunk\\Tests\\Mapping\\Edges\\TrueOrAddress';
        self::assertTrue($this->mapOne($class, '{"value":true}')->value);
        self::assertEquals(new Address('t', '1'), $this->mapOne($class, '{"value":{"city":"t","zip":"1"}}')->value);
    }

    public function testTheDeclaredTypeIsFollowedWhereItNamesAClass(): void
    {
        $value = $this->mapOne(Edges\DocDisagrees::class, '{"address":{"city":"a","zip":"1"},"either":{"city":"b","zip":"2"}}');

        self::assertEquals(new Address('a', '1'), $value->address);
        self::assertEquals(new Address('b', '2'), $value->either);
    }

    public function testUnionsTheValueSettles(): void
    {
        $settled = $this->mapOne(Edges\Settled::class, '{"scalarsAndShape":{"a":{"city":"a","zip":"1"}},"petsAndStatus":"active",'
            . '"mixedOrAddress":{"city":"kept"},"numberLiterals":1,"stringLiteral":{"city":"s","zip":"2"},'
            . '"upperCase":[{"city":"u","zip":"3"}],"object":{"o":1},"boolean":{"city":"b","zip":"4"},"true":true,'
            . '"quotedKeys":{"first name":{"city":"f","zip":"5"},"last":{"city":"l","zip":"6"}},'
            . '"secondPositional":[1,{"city":"p","zip":"7"}],"unsealedFirst":{"a":{"city":"x","zip":"8"},"b":1},'
            . '"differentCase":{"city":"d","zip":"9"},"twice":{"city":"t","zip":"0"}}');

        self::assertEquals(['a' => new Address('a', '1')], $settled->scalarsAndShape);
        self::assertSame(Status::Active, $settled->petsAndStatus);
        self::assertSame(['city' => 'kept'], $settled->mixedOrAddress, 'mixed|Address is mixed');
        self::assertSame(1, $settled->numberLiterals, 'a literal 1 is an int, and stays one');
        self::assertEquals(new Address('s', '2'), $settled->stringLiteral);
        self::assertEquals([new Address('u', '3')], $settled->upperCase);
        self::assertSame(['o' => 1], $settled->object);
        self::assertEquals(new Address('b', '4'), $settled->boolean);
        self::assertTrue($settled->true);
        self::assertEquals(['first name' => new Address('f', '5'), 'last' => new Address('l', '6')], $settled->quotedKeys);
        self::assertEquals([1, new Address('p', '7')], $settled->secondPositional);
        self::assertEquals(['a' => new Address('x', '8'), 'b' => 1], $settled->unsealedFirst);
        self::assertEquals(new Address('d', '9'), $settled->differentCase, 'class names are not case-sensitive');
        self::assertEquals(new Address('t', '0'), $settled->twice);

        self::assertSame(2.5, $this->mapOne(Edges\Settled::class, '{"numberLiterals":2.5}')->numberLiterals);
        self::assertSame(2, $this->mapOne(Edges\Settled::class, '{"scalarsAndShape":2}')->scalarsAndShape);
    }

    public function testAParameterDiscriminatorLeavesAClassItDoesNotMapAlone(): void
    {
        $value = $this->mapOne(Edges\ParameterDiscriminatorBesideAClass::class, '{"value":{"card":{"method":"card","last4":"1"},"address":{"city":"a","zip":"1"}}}');

        self::assertEquals(['card' => new Card('1'), 'address' => new Address('a', '1')], $value->value);
    }

    public function testAnAmbiguityIsToldTheSameWayInEitherOrder(): void
    {
        $messages = [];
        foreach ([Edges\LabelOrAddressInShape::class, Edges\AddressOrLabelInShape::class] as $class) {
            try {
                (new JsonChunkReader())->mapTo($class);
                self::fail('No InvalidArgumentException was thrown.');
            } catch (InvalidArgumentException $exception) {
                $messages[] = substr($exception->getMessage(), (int) strpos($exception->getMessage(), ':'));
            }
        }

        self::assertSame($messages[0], $messages[1]);
        self::assertStringContainsString('could be ' . Address::class . ' or ' . Label::class, $messages[0]);
    }

    public function testAClassWhoseMapperFailedStaysRefused(): void
    {
        foreach ([Edges\Variadic::class, Edges\HoldsVariadic::class] as $class) {
            try {
                (new JsonChunkReader())->mapTo($class);
                self::fail(sprintf('%s: no InvalidArgumentException was thrown.', $class));
            } catch (InvalidArgumentException $exception) {
                self::assertStringContainsString('is variadic', $exception->getMessage());
            }
        }
    }

    public function testAMapperIsBuiltOnceForAClass(): void
    {
        self::assertSame(ObjectMapper::for(Address::class), ObjectMapper::for(Address::class));
    }

    /**
     * @return iterable<string, array{0: class-string, 1: string}>
     */
    public static function refusedClasses(): iterable
    {
        yield 'an intersection declared' => [Edges\Intersected::class, '$v is Countable&Traversable, an intersection; no one class to build'];
        yield 'an empty discriminator' => [Edges\EmptyDiscriminator::class, '#[Discriminator] needs a field and a map of its values'];
        yield 'an empty discriminator on an interface' => [Edges\EmptyMapHolder::class, '#[Discriminator] needs a field and a map of its values'];
        yield 'a class or an array' => [Edges\ArrayOrList::class, 'a JSON object or array could be ' . Address::class . ' or an array'];
        yield 'an unread phpdoc naming a class' => [Edges\UnreadWithClass::class, 'is Address&Countable in its phpdoc, which names ' . Address::class . ', Countable in a type this does not read'];
        yield 'an unread phpdoc naming self' => [Edges\UnreadWithSelf::class, 'which names ' . Edges\UnreadWithSelf::class . ', Countable'];
        yield 'a #[MapType] with a stray token' => [Edges\BadMapType1::class, "#[MapType('list<}>')], which is not a type this reads"];
        yield 'a #[MapType] with three generics' => [Edges\BadMapType2::class, "#[MapType('array<int, string, bool>')]"];
        yield 'a #[MapType] that ends early' => [Edges\BadMapType3::class, "#[MapType('list<')]"];
        yield 'a #[MapType] with text after it' => [Edges\BadMapType4::class, "#[MapType('int string')]"];
        yield 'a #[MapType] intersection' => [Edges\BadMapType5::class, "#[MapType('Countable&Traversable')]"];
        yield 'a float or an int-backed enum' => [Edges\FloatOrPriority::class, 'a JSON int could be ' . Edges\Priority::class . ' or float — nothing in the value says which. Map such items with mapWith().'];
        yield 'a class or a declared array' => [Edges\AddressOrArray::class, 'could be an array or ' . Address::class];
        yield 'a class or a shape' => [Edges\AddressOrShape::class, 'could be ' . Address::class . ' or an array'];
        yield 'a shape with a comma missing' => [Edges\ShapeMissingComma::class, 'which is not a type this reads'];
        yield 'an unread phpdoc naming SELF' => [Edges\UnreadUpperSelf::class, 'which names ' . Edges\UnreadUpperSelf::class . ', Countable'];
        yield 'an unread phpdoc naming a class twice, qualified' => [Edges\UnreadQualified::class, ', which names ' . Address::class . ', Countable in a type this does not read. Say it with #[MapType], or map such items with mapWith().'];
        yield 'an unread phpdoc with a class-string' => [Edges\UnreadClassString::class, ', which names Countable in'];
        yield 'an unread phpdoc with a shape key' => [Edges\UnreadShapeKey::class, ', which names Countable in'];
        yield 'a qualified interface' => [Edges\QualifiedInterface::class, '$value is Countable, which cannot be instantiated'];
        yield 'a string literal or a string-backed enum' => [Edges\LiteralOrEnum::class, 'a JSON string could be ' . Status::class . ' or string'];
        yield 'a parameter discriminator beside an interface it does not map' => [Edges\CardOrInterface::class, 'is Countable, which cannot be instantiated'];
        yield 'a union a class\'s own discriminator leaves part of' => [Edges\AnimalOrCard::class, 'and the #[Discriminator] on ' . Edges\Animal::class . ' maps no class for ' . Card::class];
        yield 'a private constructor' => [Edges\PrivateConstructor::class, Edges\PrivateConstructor::class . ', which cannot be instantiated'];
        yield 'an interface with no discriminator' => [\Countable::class, 'Countable, which cannot be instantiated'];
    }

    /**
     * @param class-string $class
     */
    #[DataProvider('refusedClasses')]
    public function testRefusedBeforeReading(string $class, string $reason): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage($reason);

        (new JsonChunkReader())->mapTo($class);
    }

    /**
     * @return iterable<string, array{0: class-string, 1: string, 2: array<int, int|string>, 3: string}>
     */
    public static function refusedItems(): iterable
    {
        yield 'a list given a string' => [Edges\Collections::class, '{"addresses":"x"}', ['addresses'], 'An array was expected, got string'];
        yield 'a shape given a string' => [Edges\Collections::class, '{"shape":"x"}', ['shape'], 'A JSON object was expected, got string'];
        yield 'a null for a shape key that takes none' => [Edges\Collections::class, '{"shape":{"a":null,"b":null}}', ['shape', 'b'], 'null given'];
        yield 'a discriminated interface given a string' => [Edges\PetHolder::class, '{"pet":"cat"}', ['pet'], 'A JSON object was expected, got string'];
    }

    /**
     * @param class-string $class
     * @param array<int, int|string> $path
     */
    #[DataProvider('refusedItems')]
    public function testRefusedWhileReading(string $class, string $json, array $path, string $reason): void
    {
        try {
            $this->mapOne($class, $json);
            self::fail('No MappingException was thrown.');
        } catch (MappingException $exception) {
            self::assertSame($path, $exception->getPath());
            self::assertStringContainsString($reason, $exception->getMessage());
        }
    }

    public function testAnArgumentCountErrorFromInsideTheConstructorIsNotTakenForAMissingField(): void
    {
        try {
            $this->mapOne(Edges\FailsInside::class, '{"value":"x"}');
            self::fail('No MappingException was thrown.');
        } catch (MappingException $exception) {
            self::assertInstanceOf(ArgumentCountError::class, $exception->getPrevious());
            self::assertStringNotContainsString('missing from the item', $exception->getMessage());
        }
    }

    public function testMapToTakesWhatAParameterCanBe(): void
    {
        $reader = new JsonChunkReader();

        self::assertEquals(
            [new Cat('a'), new Dog('b')],
            $reader->mapTo(Pet::class)->read(new StringSource('[{"type":"cat","name":"a"},{"type":"dog","name":"b"}]'))[0],
        );
        self::assertSame(
            [Status::Active, Status::Blocked],
            iterator_to_array($reader->mapTo(Status::class)->readIterator(new StringSource('["active","blocked"]'))),
        );
    }

    public function testReadsOfMappedReaderKeepKeysChunksAndPositions(): void
    {
        $reader = new JsonChunkReader();
        $json = '[' . implode(',', array_map(
            static fn(int $i): string => sprintf('{"city":"c%d","zip":"%d"}', $i, $i),
            range(0, 4),
        )) . ']';

        self::assertCount(3, $reader->mapTo(Address::class)->read(new StringSource($json), chunkSize: 2));

        // A fault second in its chunk is named by its place in the document.
        $faulty = str_replace('{"city":"c3","zip":"3"}', '{"city":"c3"}', $json);
        try {
            $reader->mapTo(Address::class)->read(new StringSource($faulty), chunkSize: 2);
            self::fail('No MappingException was thrown.');
        } catch (MappingException $exception) {
            self::assertSame(3, $exception->getItemKey());
        }

        self::assertSame(
            ['a' => 'A', 'b' => 'B'],
            iterator_to_array($reader->mapWith(static fn(string $value): string => strtoupper($value))->readGenerator(new StringSource('{"a":"a","b":"b"}'))),
        );

        $file = (string) tempnam(sys_get_temp_dir(), 'mapped_');
        $this->files[] = $file;
        file_put_contents($file, $json);
        $first = $reader->mapTo(Address::class)->readFrom($reader->index($file, every: 2))->current();
        self::assertEquals(new Address('c0', '0'), $first, 'readFrom() starts at the first entry');
    }

    public function testAValueAnEnumHasNoCaseForIsAMappingError(): void
    {
        $statuses = (new JsonChunkReader())->mapTo(Status::class);

        try {
            iterator_to_array($statuses->readGenerator(new StringSource('["active","gone"]')));
            self::fail('No MappingException was thrown.');
        } catch (MappingException $exception) {
            self::assertSame(1, $exception->getItemKey());
        }

        $this->expectException(MappingException::class);
        $statuses->getFirst(new StringSource('["gone"]'));
    }

    public function testForEachInParallelMapsInTheWorkers(): void
    {
        if (!function_exists('pcntl_fork')) {
            self::markTestSkipped('pcntl is not available.');
        }

        $file = (string) tempnam(sys_get_temp_dir(), 'mapped_');
        $this->files[] = $file;
        $out = $file . '.out';
        $this->files[] = $out;
        file_put_contents($file, '[' . implode(',', array_map(
            static fn(int $i): string => sprintf('{"city":"c%d","zip":"%d"}', $i, $i),
            range(0, 19),
        )) . ']');

        $reader = new JsonChunkReader();
        $reader->mapTo(Address::class)->forEachInParallel(
            $reader->index($file, every: 5),
            2,
            static function (Address $address, int|string $key) use ($out): void {
                file_put_contents($out, $key . ':' . $address->zip . "\n", FILE_APPEND | LOCK_EX);
            },
        );

        $lines = file($out, FILE_IGNORE_NEW_LINES) ?: [];
        sort($lines);
        $expected = array_map(static fn(int $i): string => $i . ':' . $i, range(0, 19));
        sort($expected);
        self::assertSame($expected, $lines);
    }

    /**
     * @template T of object
     *
     * @param class-string<T> $class
     *
     * @return T
     */
    private function mapOne(string $class, string $json): object
    {
        return (new JsonChunkReader())->mapTo($class)->getFirst(new StringSource('[' . $json . ']'));
    }
}
