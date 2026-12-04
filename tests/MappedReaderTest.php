<?php

declare(strict_types=1);

namespace PhpJsonChunk\Tests;

use DateTimeImmutable;
use InvalidArgumentException;
use PhpJsonChunk\JsonChunkReader;
use PhpJsonChunk\MappingException;
use PhpJsonChunk\Partition;
use PhpJsonChunk\Source\StringSource;
use PhpJsonChunk\Tests\Mapping\Address;
use PhpJsonChunk\Tests\Mapping\ClassInShape;
use PhpJsonChunk\Tests\Mapping\ClassInUnion;
use PhpJsonChunk\Tests\Mapping\Collections;
use PhpJsonChunk\Tests\Mapping\Deep\Branch;
use PhpJsonChunk\Tests\Mapping\Deep\Leaf;
use PhpJsonChunk\Tests\Mapping\Deep\Level1;
use PhpJsonChunk\Tests\Mapping\Deep\Level10;
use PhpJsonChunk\Tests\Mapping\Deep\Level7a;
use PhpJsonChunk\Tests\Mapping\Deep\Level7b;
use PhpJsonChunk\Tests\Mapping\Deep\Level9;
use PhpJsonChunk\Tests\Mapping\EitherHolder;
use PhpJsonChunk\Tests\Mapping\InterfaceHolder;
use PhpJsonChunk\Tests\Mapping\NoConstructor;
use PhpJsonChunk\Tests\Mapping\Node;
use PhpJsonChunk\Tests\Mapping\NothingToBuild;
use PhpJsonChunk\Tests\Mapping\Order;
use PhpJsonChunk\Tests\Mapping\Parts\Label;
use PhpJsonChunk\Tests\Mapping\Pets\BadMapHolder;
use PhpJsonChunk\Tests\Mapping\Pets\Card;
use PhpJsonChunk\Tests\Mapping\Pets\Transfer;
use PhpJsonChunk\Tests\Mapping\Pets\DiscriminatorOnStrings;
use PhpJsonChunk\Tests\Mapping\Pets\MapWiderThanType;
use PhpJsonChunk\Tests\Mapping\Pets\OneClassDiscriminated;
use PhpJsonChunk\Tests\Mapping\Pets\OnlyCatsHolder;
use PhpJsonChunk\Tests\Mapping\Pets\TypeWiderThanMap;
use PhpJsonChunk\Tests\Mapping\Pets\Wallet;
use PhpJsonChunk\Tests\Mapping\Pets\Cat;
use PhpJsonChunk\Tests\Mapping\Pets\CatOrBird;
use PhpJsonChunk\Tests\Mapping\Pets\Dog;
use PhpJsonChunk\Tests\Mapping\Pets\FlyerHolder;
use PhpJsonChunk\Tests\Mapping\Pets\Owner;
use PhpJsonChunk\Tests\Mapping\Pets\ShapeHolder;
use PhpJsonChunk\Tests\Mapping\AmbiguousString;
use PhpJsonChunk\Tests\Mapping\GenericHolder;
use PhpJsonChunk\Tests\Mapping\MapTypeMissing;
use PhpJsonChunk\Tests\Mapping\MapTypeUnreadable;
use PhpJsonChunk\Tests\Mapping\PlainEnumHolder;
use PhpJsonChunk\Tests\Mapping\Renamed;
use PhpJsonChunk\Tests\Mapping\SameKeyTwice;
use PhpJsonChunk\Tests\Mapping\Status;
use PhpJsonChunk\Tests\Mapping\Unions;
use PhpJsonChunk\Tests\Mapping\UnknownItemHolder;
use PhpJsonChunk\Tests\Mapping\VariadicHolder;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Generator;
use TypeError;
use ValueError;

require_once __DIR__ . '/Mapping/Unmappable.php';
require_once __DIR__ . '/Mapping/Pets.php';
require_once __DIR__ . '/Mapping/Deep.php';

/**
 * mapTo() hands back objects built from each item; mapWith() what a callable makes of it. Reading
 * itself is the reader's — these tests are about what comes out.
 */
final class MappedReaderTest extends TestCase
{
    private const ORDER = '{"id":1,"status":"active","address":{"city":"Paris","zip":"75001"},'
        . '"tags":[{"text":"a"},{"text":"b"}],"createdAt":"2023-01-02T03:04:05+00:00"}';

    /** @var array<int, string> */
    private array $files = [];

    protected function tearDown(): void
    {
        foreach ($this->files as $file) {
            @unlink($file);
        }
    }

    public function testBuildsNestedObjectsEnumsDatesAndListsFromPhpdoc(): void
    {
        $order = (new JsonChunkReader())->mapTo(Order::class)->getFirst(new StringSource('[' . self::ORDER . ']'));

        self::assertInstanceOf(Order::class, $order);
        self::assertSame(1, $order->id);
        self::assertSame(Status::Active, $order->status);
        self::assertEquals(new Address('Paris', '75001'), $order->address);
        // The phpdoc says list<Tag>, Tag being an alias of Label imported in Order's file.
        self::assertEquals([new Label('a'), new Label('b')], $order->tags);
        self::assertEquals(new DateTimeImmutable('2023-01-02T03:04:05+00:00'), $order->createdAt);
    }

    public function testDefaultsFillMissingKeysAndUnknownKeysAreIgnored(): void
    {
        $order = $this->mapOne(Order::class, substr(self::ORDER, 0, -1) . ',"unknown":true}');

        self::assertSame(0.0, $order->total);
        self::assertNull($order->billing);
        self::assertSame('none', $order->note);
    }

    public function testAnExplicitNullReachesANullableParameterInsteadOfItsDefault(): void
    {
        $order = $this->mapOne(Order::class, substr(self::ORDER, 0, -1) . ',"note":null,"billing":null}');

        self::assertNull($order->note);
        self::assertNull($order->billing);
    }

    public function testAnIntegerIsLetIntoAFloat(): void
    {
        $order = $this->mapOne(Order::class, substr(self::ORDER, 0, -1) . ',"total":5}');

        self::assertSame(5.0, $order->total);
    }

    public function testCollectionsFromPhpdocAndFromPropertyVar(): void
    {
        $collections = $this->mapOne(Collections::class, '{"prices":{"a":1,"b":2.5},'
            . '"grid":[[{"text":"x"}],[{"text":"y"},{"text":"z"}]],'
            . '"addresses":{"home":{"city":"Rome","zip":"001"}},'
            . '"statuses":["blocked","active"],"dates":["2024-01-01T00:00:00+00:00"],'
            . '"shape":{"a":1},"plain":[{"text":"kept as an array"}]}');

        self::assertSame(['a' => 1.0, 'b' => 2.5], $collections->prices);
        self::assertEquals([[new Label('x')], [new Label('y'), new Label('z')]], $collections->grid);
        self::assertEquals(['home' => new Address('Rome', '001')], $collections->addresses);
        self::assertSame([Status::Blocked, Status::Active], $collections->statuses);
        self::assertEquals([new DateTimeImmutable('2024-01-01T00:00:00+00:00')], $collections->dates);
        self::assertSame(['a' => 1], $collections->shape);
        self::assertSame([['text' => 'kept as an array']], $collections->plain);
    }

    public function testJsonKeyRenamesAndMapTypeGoesBeforeThePhpdoc(): void
    {
        $renamed = $this->mapOne(Renamed::class, '{"order_id":7,"orderId":"ignored","created_at":"2024-05-06T00:00:00+00:00",'
            . '"billing_address":{"city":"Oslo","zip":"0150"},"labels":[{"text":"x"}],"byName":{"home":{"city":"a","zip":"1"}},'
            . '"total_sum":3,"plain":"given"}');

        self::assertSame(7, $renamed->orderId);
        self::assertEquals(new DateTimeImmutable('2024-05-06T00:00:00+00:00'), $renamed->createdAt);
        self::assertEquals(new Address('Oslo', '0150'), $renamed->billingAddress);
        self::assertEquals([new Label('x')], $renamed->labels);
        self::assertEquals(['home' => new Address('a', '1')], $renamed->byName);
        self::assertSame(3.0, $renamed->total);
        self::assertSame('given', $renamed->plain);

        $defaults = $this->mapOne(Renamed::class, '{"order_id":1,"created_at":"2024-05-06","billing_address":null,"labels":[]}');
        self::assertNull($defaults->billingAddress);
        self::assertSame(0.0, $defaults->total);
        self::assertSame('default', $defaults->plain);
    }

    public function testARenamedFieldIsNamedByItsKeyInErrors(): void
    {
        try {
            $this->mapOne(Renamed::class, '{"orderId":1,"billing_address":null,"labels":[]}');
            self::fail('No MappingException was thrown.');
        } catch (MappingException $exception) {
            self::assertStringContainsString('needs "order_id", "created_at", missing from the item', $exception->getMessage());
        }

        try {
            $this->mapOne(Renamed::class, '{"order_id":1,"created_at":"2024-05-06","billing_address":{"city":"x"},"labels":[]}');
            self::fail('No MappingException was thrown.');
        } catch (MappingException $exception) {
            self::assertSame(['billing_address'], $exception->getPath());
        }
    }

    public function testAUnionOfScalarsAndOneClassIsToldApartByTheValue(): void
    {
        $value = $this->mapOne(ClassInUnion::class, '{"items":[1,{"text":"a"},2,{"text":"b"}]}');

        self::assertEquals([1, new Label('a'), 2, new Label('b')], $value->items);
    }

    public function testAShapeIsBuiltKeyByKey(): void
    {
        $value = $this->mapOne(ClassInShape::class, '{"pair":{"first":{"city":"x","zip":"1"},"count":2,"extra":true}}');

        self::assertEquals(['first' => new Address('x', '1'), 'count' => 2, 'extra' => true], $value->pair);
    }

    public function testAnItemInAShapeThatDoesNotFitIsNamedByItsPath(): void
    {
        try {
            $this->mapOne(ClassInShape::class, '{"pair":{"first":{"city":"x"},"count":2}}');
            self::fail('No MappingException was thrown.');
        } catch (MappingException $exception) {
            self::assertSame(['pair', 'first'], $exception->getPath());
        }
    }

    public function testUnionsNullsAndMapTypeOnAParameter(): void
    {
        $value = $this->mapOne(Unions::class, '{"either":{"city":"x","zip":"1"},"maybe":[null,{"text":"a"}],'
            . '"numbers":{"a":1,"b":1.5},"meta":{"at":"2024-01-01T00:00:00+00:00","tags":[{"text":"t"}]}}');

        self::assertEquals(new Address('x', '1'), $value->either);
        self::assertEquals([null, new Label('a')], $value->maybe);
        self::assertSame(['a' => 1, 'b' => 1.5], $value->numbers);
        self::assertEquals(['at' => new DateTimeImmutable('2024-01-01T00:00:00+00:00'), 'tags' => [new Label('t')]], $value->meta);

        self::assertSame(5, $this->mapOne(Unions::class, '{"either":5}')->either);
    }

    public function testANullItemWhereTheTypeTakesNoneIsRefused(): void
    {
        try {
            $this->mapOne(Unions::class, '{"either":1,"never":[{"text":"a"},null]}');
            self::fail('No MappingException was thrown.');
        } catch (MappingException $exception) {
            self::assertSame(['never', 1], $exception->getPath());
            self::assertStringContainsString('null given', $exception->getMessage());
        }
    }

    public function testADiscriminatorPicksTheClassByAField(): void
    {
        $owner = $this->mapOne(Owner::class, '{"pet":{"type":"dog","name":"Rex","friends":[{"type":"cat","name":"Tom"}]},'
            . '"pets":[{"type":"cat","name":"A","lives":3},{"type":"dog","name":"B"}],'
            . '"either":{"type":"cat","name":"E"},"thing":{"kind":"label","text":"t"},"cat":{"name":"plain"}}');

        self::assertEquals(new Dog('Rex', [new Cat('Tom')]), $owner->pet);
        self::assertEquals([new Cat('A', 3), new Dog('B')], $owner->pets);
        self::assertEquals(new Cat('E'), $owner->either);
        self::assertEquals(new Label('t'), $owner->thing);
        // A concrete class is built as itself: its interface's discriminator is not asked.
        self::assertEquals(new Cat('plain'), $owner->cat);
    }

    public function testAMapOfClassesADiscriminatorTellsApart(): void
    {
        $wallet = $this->mapOne(Wallet::class, '{"payments":{"p1":{"method":"card","last4":"4242"},"p2":{"method":"transfer","iban":"DE00"}},'
            . '"petsByName":{"Rex":{"type":"dog","name":"Rex"},"Tom":{"type":"cat","name":"Tom"}},'
            . '"petsByOwner":{"ann":[{"type":"cat","name":"A"},{"type":"dog","name":"B"}]}}');

        self::assertEquals(['p1' => new Card('4242'), 'p2' => new Transfer('DE00')], $wallet->payments);
        self::assertEquals(['Rex' => new Dog('Rex'), 'Tom' => new Cat('Tom')], $wallet->petsByName);
        self::assertEquals(['ann' => [new Cat('A'), new Dog('B')]], $wallet->petsByOwner);

        try {
            $this->mapOne(Wallet::class, '{"payments":{"p1":{"method":"cash"}}}');
            self::fail('No MappingException was thrown.');
        } catch (MappingException $exception) {
            self::assertSame(['payments', 'p1'], $exception->getPath());
            self::assertStringContainsString('The "method" field is "cash", not one of "card", "transfer"', $exception->getMessage());
        }
    }

    public function testADiscriminatorOfOneClass(): void
    {
        // On an interface: that class, and nothing else.
        self::assertEquals(new Cat('Tom'), $this->mapOne(OnlyCatsHolder::class, '{"pet":{"type":"cat","name":"Tom"}}')->pet);
        self::assertNull($this->mapOne(OnlyCatsHolder::class, '{"pet":null}')->pet);

        try {
            $this->mapOne(OnlyCatsHolder::class, '{"pet":{"type":"dog","name":"Rex"}}');
            self::fail('No MappingException was thrown.');
        } catch (MappingException $exception) {
            self::assertStringContainsString('The "type" field is "dog", not one of "cat"', $exception->getMessage());
        }

        // On a parameter of that very class: written, so the field is asked for.
        self::assertEquals(new Card('4242'), $this->mapOne(OneClassDiscriminated::class, '{"payment":{"method":"card","last4":"4242"}}')->payment);

        $this->expectException(MappingException::class);
        $this->expectExceptionMessage('The "method" field says which to build — "card" — and it is missing');
        $this->mapOne(OneClassDiscriminated::class, '{"payment":{"last4":"4242"}}');
    }

    /**
     * @return iterable<string, array{0: string, 1: array<int, int|string>, 2: string}>
     */
    public static function badDiscriminators(): iterable
    {
        yield 'a value not in the map' => ['{"pet":{"type":"fish","name":"x"}}', ['pet'], 'The "type" field is "fish", not one of "cat", "dog"'];
        yield 'no field' => ['{"pet":{"name":"x"}}', ['pet'], 'The "type" field says which to build — "cat", "dog" — and it is missing'];
        yield 'a field that is not a scalar' => ['{"pet":{"type":[],"name":"x"}}', ['pet'], 'and it is array'];
        yield 'deep in a list' => ['{"pet":{"type":"cat","name":"x"},"pets":[{"type":"dog","name":"d","friends":[{"type":"cow"}]}]}', ['pets', 0, 'friends', 0], '"cow", not one of'];
        yield 'one a parameter maps' => ['{"pet":{"type":"cat","name":"x"},"thing":{"kind":"cat"}}', ['thing'], 'The "kind" field is "cat", not one of "address", "label"'];
        yield 'a union narrows the map' => ['{"pet":{"type":"cat","name":"x"},"either":{"type":"cow"}}', ['either'], 'not one of "cat", "dog"'];
    }

    /**
     * @param array<int, int|string> $path
     */
    #[DataProvider('badDiscriminators')]
    public function testADiscriminatorThatNamesNothingItMapsIsNamedByItsPath(string $json, array $path, string $reason): void
    {
        try {
            $this->mapOne(Owner::class, $json);
            self::fail('No MappingException was thrown.');
        } catch (MappingException $exception) {
            self::assertSame($path, $exception->getPath());
            self::assertStringContainsString($reason, $exception->getMessage());
        }
    }

    /**
     * The ten classes of Mapping/Deep.php, each held by the one above in another way. $last is what
     * the tenth gets; $kind is the discriminator's field at the seventh.
     */
    private static function tenLevels(string $last = '{"value":"bottom","ratio":2}', string $kind = 'a'): string
    {
        $level9 = '{"status":"blocked","at":"2024-01-02T00:00:00+00:00","last":' . $last . '}';
        $level7 = '{"kind":"' . $kind . '","next_level":{"mixed":[5,' . $level9 . ']}}';
        $level5 = '{"grid":[[null],[{"pet":{"kind":"b","note":"other"}},{"pet":' . $level7 . '}]]}';

        return '{"items":[{"byKey":{"k":{"pair":{"inner":{"either":' . $level5 . '},"count":3}}}}]}';
    }

    public function testTenLevelsEachHeldInAnotherWay(): void
    {
        $top = $this->mapOne(Level1::class, self::tenLevels());

        $level5 = $top->items[0]->byKey['k']->pair['inner']->either;
        self::assertSame(3, $top->items[0]->byKey['k']->pair['count']);
        self::assertNull($level5->grid[0][0]);
        self::assertInstanceOf(Level7b::class, $level5->grid[1][0]->pet);
        self::assertInstanceOf(Level7a::class, $level5->grid[1][1]->pet);

        $mixed = $level5->grid[1][1]->pet->next->mixed;
        self::assertSame(5, $mixed[0]);
        self::assertInstanceOf(Level9::class, $mixed[1]);
        self::assertSame(Status::Blocked, $mixed[1]->status);
        self::assertEquals(new DateTimeImmutable('2024-01-02T00:00:00+00:00'), $mixed[1]->at);
        self::assertEquals(new Level10('bottom', 2.0), $mixed[1]->last);
    }

    /**
     * @return iterable<string, array{0: string, 1: array<int, int|string>, 2: string}>
     */
    public static function deepFaults(): iterable
    {
        $down = ['items', 0, 'byKey', 'k', 'pair', 'inner', 'either', 'grid', 1, 1, 'pet'];

        yield 'a wrong type at the tenth class' => [
            self::tenLevels('{"value":"bottom","ratio":"high"}'),
            [...$down, 'next_level', 'mixed', 1, 'last'],
            'Argument #2 ($ratio) must be of type float, string given',
        ];
        yield 'a field missing at the tenth class' => [
            self::tenLevels('{"value":"bottom"}'),
            [...$down, 'next_level', 'mixed', 1, 'last'],
            Level10::class . ' needs "ratio"',
        ];
        yield 'a discriminator at the seventh that maps nothing' => [
            self::tenLevels(kind: 'z'),
            $down,
            'The "kind" field is "z", not one of "a", "b"',
        ];
    }

    /**
     * @param array<int, int|string> $path
     */
    #[DataProvider('deepFaults')]
    public function testAFaultTenLevelsDownIsNamedByTheWholePath(string $json, array $path, string $reason): void
    {
        try {
            $this->mapOne(Level1::class, $json);
            self::fail('No MappingException was thrown.');
        } catch (MappingException $exception) {
            self::assertSame($path, $exception->getPath());
            self::assertStringContainsString($reason, $exception->getMessage());
            self::assertStringContainsString('at "' . implode('.', $path) . '"', $exception->getMessage());
        }
    }

    public function testAClassThatHoldsItselfAHundredDeep(): void
    {
        $json = '{"name":"n100"}';
        for ($depth = 99; $depth >= 1; $depth--) {
            $json = sprintf('{"name":"n%d","children":[%s],"parent":{"name":"p%d"}}', $depth, $json, $depth);
        }

        $node = $this->mapOne(Node::class, $json);
        for ($depth = 1; $depth < 100; $depth++) {
            self::assertSame('n' . $depth, $node->name);
            self::assertSame('p' . $depth, $node->parent?->name);
            $node = $node->children[0];
        }
        self::assertSame('n100', $node->name);
        self::assertSame([], $node->children);
    }

    public function testTwoClassesThatHoldEachOther(): void
    {
        $json = '{"name":"b1","leaves":[{"name":"l1","branch":{"name":"b2","leaves":[{"name":"l2","branch":'
            . '{"name":"b3","leaves":[{"name":"l3"}]}}]}},{"name":"l1b"}]}';

        $branch = $this->mapOne(Branch::class, $json);

        self::assertInstanceOf(Leaf::class, $branch->leaves[0]);
        self::assertSame('l3', $branch->leaves[0]->branch?->leaves[0]->branch?->leaves[0]->name);
        self::assertNull($branch->leaves[1]->branch);
    }

    public function testAPhpdocWithNothingToBuildInItIsHandedOnAsItIs(): void
    {
        $value = $this->mapOne(NothingToBuild::class, '{"mixed":[1,["a","b"]],"classes":["App\\\\Address"],"shape":{"city":"x","zip-code":1}}');

        self::assertSame([1, ['a', 'b']], $value->mixed);
        self::assertSame(['App\\Address'], $value->classes);
        self::assertSame(['city' => 'x', 'zip-code' => 1], $value->shape);
    }

    public function testAClassThatHoldsItself(): void
    {
        $node = $this->mapOne(Node::class, '{"name":"root","children":[{"name":"a","children":[{"name":"a1"}]},{"name":"b"}],'
            . '"parent":{"name":"above"}}');

        self::assertSame('a1', $node->children[0]->children[0]->name);
        self::assertSame('b', $node->children[1]->name);
        self::assertSame('above', $node->parent?->name);
    }

    /**
     * @return iterable<string, array{0: string, 1: array<int, int|string>, 2: string, 3: class-string|null}>
     */
    public static function badItems(): iterable
    {
        yield 'a missing field' => [
            '{"id":1,"status":"active"}',
            [],
            'needs "address", "tags", "createdAt", missing from the item',
            null,
        ];
        yield 'a wrong type at the top' => [
            str_replace('"id":1', '"id":"1"', self::ORDER),
            [],
            'Argument #1 ($id) must be of type int, string given',
            TypeError::class,
        ];
        yield 'a wrong type one level down' => [
            str_replace('"zip":"75001"', '"zip":75001', self::ORDER),
            ['address'],
            'Argument #2 ($zip) must be of type string, int given',
            TypeError::class,
        ];
        yield 'a missing field in a list item' => [
            str_replace('{"text":"b"}', '{}', self::ORDER),
            ['tags', 1],
            'Label needs "text"',
            null,
        ];
        yield 'a value no case has' => [
            str_replace('"active"', '"gone"', self::ORDER),
            ['status'],
            '"gone" is not a valid backing value',
            ValueError::class,
        ];
        yield 'a date that is not one' => [
            str_replace('2023-01-02T03:04:05+00:00', 'not a date', self::ORDER),
            ['createdAt'],
            'not a date',
            null,
        ];
        yield 'an object where a string is wanted for a date' => [
            str_replace('"2023-01-02T03:04:05+00:00"', '{}', self::ORDER),
            ['createdAt'],
            'A date is built from a string, got array',
            TypeError::class,
        ];
        yield 'a null for a parameter that takes none' => [
            str_replace('"status":"active"', '"status":null', self::ORDER),
            [],
            'Argument #2 ($status) must be of type',
            TypeError::class,
        ];
        yield 'a scalar where an object is wanted' => [
            str_replace('{"city":"Paris","zip":"75001"}', '"Paris"', self::ORDER),
            ['address'],
            'is built from a JSON object, got string',
            TypeError::class,
        ];
    }

    /**
     * @param array<int, int|string> $path
     * @param class-string|null $previous
     */
    #[DataProvider('badItems')]
    public function testAnItemThatDoesNotFitNamesTheItemAndTheField(string $item, array $path, string $reason, string|null $previous): void
    {
        $source = new StringSource('[' . self::ORDER . ',' . $item . ']');

        try {
            foreach ((new JsonChunkReader())->mapTo(Order::class)->readGenerator($source) as $ignored) {
            }
            self::fail('No MappingException was thrown.');
        } catch (MappingException $exception) {
            self::assertSame(Order::class, $exception->getClass());
            self::assertSame(1, $exception->getItemKey());
            self::assertSame($path, $exception->getPath());
            self::assertStringStartsWith('Item 1 cannot be mapped to ' . Order::class, $exception->getMessage());
            self::assertStringContainsString($reason, $exception->getMessage());
            if ($previous !== null) {
                self::assertInstanceOf($previous, $exception->getPrevious());
            }
        }
    }

    public function testATopLevelItemThatIsNotAnObject(): void
    {
        $this->expectException(MappingException::class);
        $this->expectExceptionMessage('Item 0 cannot be mapped to ' . Address::class . ': ' . Address::class . ' is built from a JSON object, got int');

        (new JsonChunkReader())->mapTo(Address::class)->read(new StringSource('[5]'));
    }

    /**
     * @return iterable<string, array{0: class-string, 1: string}>
     */
    public static function unmappableClasses(): iterable
    {
        yield 'a union of classes' => [EitherHolder::class, 'a JSON object or array could be PhpJsonChunk\Tests\Mapping\Address or PhpJsonChunk\Tests\Mapping\Parts\Label'];
        yield 'a string that could be an enum or a string' => [AmbiguousString::class, 'a JSON string could be PhpJsonChunk\Tests\Mapping\Status or string'];
        yield 'a generic class' => [GenericHolder::class, 'ArrayObject<…>, a generic class'];
        yield 'an enum without values' => [PlainEnumHolder::class, 'an enum without values'];
        yield 'no constructor' => [NoConstructor::class, 'it has no constructor'];
        yield 'a variadic parameter' => [VariadicHolder::class, 'is variadic'];
        yield 'an interface' => [InterfaceHolder::class, 'cannot be instantiated'];
        yield 'a phpdoc naming no class' => [UnknownItemHolder::class, 'Mapping\Missing", which is not a class'];
        yield 'two parameters from one key' => [SameKeyTwice::class, '$id and $otherId are both filled from "id"'];
        yield '#[MapType] that is not a type' => [MapTypeUnreadable::class, "has #[MapType('array<int, (Address>')], which is not a type this reads"];
        yield '#[MapType] naming no class' => [MapTypeMissing::class, 'Mapping\Nowhere", which is not a class'];
        yield 'a union of classes no discriminator covers' => [CatOrBird::class, 'and the #[Discriminator] on PhpJsonChunk\Tests\Mapping\Pets\Pet maps no class for PhpJsonChunk\Tests\Mapping\Pets\Bird'];
        yield 'a discriminator mapping more than the type holds' => [MapWiderThanType::class, '$payments: #[Discriminator] maps "transfer" to PhpJsonChunk\Tests\Mapping\Pets\Transfer, which its type does not hold'];
        yield 'a type holding more than the discriminator maps' => [TypeWiderThanMap::class, 'and the #[Discriminator] of the parameter maps no class for PhpJsonChunk\Tests\Mapping\Pets\Transfer'];
        yield 'a discriminator on a type with no class' => [DiscriminatorOnStrings::class, '$names has #[Discriminator], but its type holds none of the classes it maps'];
        yield 'an abstract class without a discriminator' => [ShapeHolder::class, 'Pets\Shape, which cannot be instantiated. Say which class to build with #[Discriminator]'];
        yield 'a discriminator mapping an abstract class' => [BadMapHolder::class, '#[Discriminator] maps "a" to PhpJsonChunk\Tests\Mapping\Pets\Shape, which cannot be instantiated'];
        yield 'a discriminator mapping a class that is not its own' => [FlyerHolder::class, '#[Discriminator] on PhpJsonChunk\Tests\Mapping\Pets\Flyer maps "bird" to PhpJsonChunk\Tests\Mapping\Pets\Bird, which is not one'];
        yield 'not a class at all' => ['PhpJsonChunk\Tests\Mapping\Nowhere', 'does not exist'];
    }

    #[DataProvider('unmappableClasses')]
    public function testAClassThatCannotBeMappedOntoIsRefusedBeforeReading(string $class, string $reason): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage($reason);

        /** @phpstan-ignore-next-line a class that is not one is the point */
        (new JsonChunkReader())->mapTo($class);
    }

    public function testChunksKeepTheirShapeAndErrorsNameThePositionInTheDocument(): void
    {
        $items = [];
        for ($i = 0; $i < 7; $i++) {
            $items[] = sprintf('{"city":"c%d","zip":"%d"}', $i, $i);
        }
        $items[5] = '{"city":"c5"}';
        $json = '[' . implode(',', $items) . ']';
        $addresses = (new JsonChunkReader())->mapTo(Address::class);

        $chunks = iterator_to_array($addresses->readGenerator(new StringSource($json), chunkSize: 2, limit: 3, offset: 1));
        self::assertEquals([[new Address('c1', '1'), new Address('c2', '2')], [new Address('c3', '3')]], $chunks);

        try {
            $addresses->read(new StringSource($json), chunkSize: 2, offset: 1);
            self::fail('No MappingException was thrown.');
        } catch (MappingException $exception) {
            self::assertSame(5, $exception->getItemKey());
        }

        try {
            foreach ($addresses->readGenerator(new StringSource($json), chunkSize: 3, offset: 2) as $ignored) {
            }
            self::fail('No MappingException was thrown.');
        } catch (MappingException $exception) {
            self::assertSame(5, $exception->getItemKey());
        }
    }

    public function testAnObjectsMembersKeepTheirNames(): void
    {
        $json = '{"home":{"city":"a","zip":"1"},"work":{"city":"b"}}';
        $addresses = (new JsonChunkReader())->mapTo(Address::class);

        self::assertEquals(['home' => new Address('a', '1')], iterator_to_array($addresses->readGenerator(new StringSource($json), limit: 1)));

        $this->expectException(MappingException::class);
        $this->expectExceptionMessage('Item "work" cannot be mapped');
        iterator_to_array($addresses->readGenerator(new StringSource($json)));
    }

    public function testSingleValuesAndPaths(): void
    {
        $json = '{"data":{"first":{"city":"x","zip":"0"},"list":[{"city":"a","zip":"1"},{"city":"b","zip":"2"},{"city":"c","zip":"3"}]}}';
        $source = static fn(): StringSource => new StringSource($json);
        $addresses = (new JsonChunkReader())->mapTo(Address::class);

        self::assertEquals(new Address('x', '0'), $addresses->getValue($source(), 'data.first'));
        self::assertEquals(new Address('a', '1'), $addresses->getFirst($source(), 'data.list'));
        self::assertEquals(new Address('b', '2'), $addresses->getNth($source(), 1, 'data.list'));
        self::assertEquals(new Address('c', '3'), $addresses->getLast($source(), 'data.list'));

        $seen = [];
        $count = $addresses->forEach($source(), static function (Address $address) use (&$seen): bool {
            $seen[] = $address->city;

            return count($seen) < 2;
        }, 'data.list');
        self::assertSame(2, $count);
        self::assertSame(['a', 'b'], $seen);
    }

    public function testValuesOfASequenceAndAnIndex(): void
    {
        $addresses = (new JsonChunkReader())->mapTo(Address::class);

        $values = iterator_to_array($addresses->readValues(new StringSource("{\"city\":\"a\",\"zip\":\"1\"}\n{\"city\":\"b\",\"zip\":\"2\"}\n")));
        self::assertEquals([new Address('a', '1'), new Address('b', '2')], $values);

        $file = $this->file('{"rows":[' . implode(',', array_map(
            static fn(int $i): string => sprintf('{"city":"c%d","zip":"%d"}', $i, $i),
            range(0, 9),
        )) . ']}');
        $index = (new JsonChunkReader())->index($file, 'rows', every: 3);

        self::assertEquals([7 => new Address('c7', '7'), 8 => new Address('c8', '8')], iterator_to_array($addresses->readFrom($index, 7, 2)));
        self::assertEquals(new Address('c0', '0'), $addresses->getFirst($index));
    }

    public function testAReaderOfObjectsStillMapsFromArraysAndKeepsItsInvalidItemHandler(): void
    {
        $skipped = 0;
        $reader = new JsonChunkReader(associative: false, onInvalidItem: static function () use (&$skipped): void {
            $skipped++;
        });

        $addresses = iterator_to_array($reader->mapTo(Address::class)->readGenerator(
            new StringSource('[{"city":"a","zip":"1"},{"city":"\x01"},{"city":"b","zip":"2"}]'),
        ), false);

        self::assertEquals([new Address('a', '1'), new Address('b', '2')], $addresses);
        self::assertSame(1, $skipped);
    }

    public function testMapWithHandsEachValueToTheCallableAndPassesItsExceptionsOn(): void
    {
        $json = '[{"city":"a"},{"city":"b"}]';
        $cities = (new JsonChunkReader())->mapWith(static fn(array $row): string => strtoupper($row['city']));

        self::assertSame(['A', 'B'], iterator_to_array($cities->readGenerator(new StringSource($json))));

        $failing = (new JsonChunkReader())->mapWith(static function (mixed $row): never {
            throw new TypeError('mine');
        });
        $this->expectException(TypeError::class);
        $this->expectExceptionMessage('mine');
        $failing->getFirst(new StringSource($json));
    }

    public function testReadInParallelMapsInTheWorkers(): void
    {
        if (!function_exists('pcntl_fork')) {
            self::markTestSkipped('pcntl is not available.');
        }

        $file = $this->file('{"rows":[' . implode(',', array_map(
            static fn(int $i): string => sprintf('{"city":"c%d","zip":"%d"}', $i, $i),
            range(0, 99),
        )) . ']}');
        $reader = new JsonChunkReader();
        $index = $reader->index($file, 'rows', every: 10);

        $parts = $reader->mapTo(Address::class)->readInParallel($index, 2, static function (Generator $addresses, Partition $partition): array {
            $zips = [];
            foreach ($addresses as $address) {
                self::assertInstanceOf(Address::class, $address);
                $zips[] = (int) $address->zip;
            }

            return $zips;
        });

        self::assertSame(range(0, 99), array_merge(...$parts));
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

    private function file(string $json): string
    {
        $path = (string) tempnam(sys_get_temp_dir(), 'mapped_');
        file_put_contents($path, $json);
        $this->files[] = $path;

        return $path;
    }
}
