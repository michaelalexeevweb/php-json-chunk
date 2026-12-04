<?php

declare(strict_types=1);

namespace PhpJsonChunk\Tests\Mapping\Edges;

use Countable;
use DateTime;
use DateTimeImmutable;
use PhpJsonChunk\Attribute\Discriminator;
use PhpJsonChunk\Attribute\MapType;
use PhpJsonChunk\Tests\Mapping\Address;
use PhpJsonChunk\Tests\Mapping\Pets\Pet;
use Traversable;

final class LocalDate extends DateTimeImmutable
{
}

final class Untyped
{
    /** @phpstan-ignore-next-line an untyped parameter is the point */
    public function __construct(public $v)
    {
    }
}

final class Intersected
{
    public function __construct(
        public readonly Countable&Traversable $v,
    ) {
    }
}

final class Flags
{
    public function __construct(
        public readonly bool $on,
        public readonly self|null $next = null,
    ) {
    }
}

final class Documented
{
    /**
     * @param Address $address the declared type names a class, so it is followed, not this
     */
    public function __construct(
        public readonly Address $address,
    ) {
    }
}

final class Collections
{
    /**
     * @param array<string, mixed> $anything
     * @param list<Address> $addresses
     * @param array{a: Address|null, b?: Address} $shape
     */
    public function __construct(
        public readonly array $anything = [],
        public readonly array $addresses = [],
        public readonly array $shape = [],
    ) {
    }
}

final class Dates
{
    public function __construct(
        public readonly DateTime $mutable,
        public readonly LocalDate $local,
    ) {
    }
}

final class EmptyDiscriminator
{
    public function __construct(
        #[Discriminator('', [])]
        public readonly Address $value,
    ) {
    }
}

final class PetHolder
{
    public function __construct(
        public readonly Pet $pet,
    ) {
    }
}

final class ArrayOrList
{
    /**
     * @param Address|list<string> $value
     */
    public function __construct(
        public readonly mixed $value,
    ) {
    }
}

final class BoolOrAddress
{
    /**
     * @param bool|Address $value
     */
    public function __construct(
        public readonly mixed $value,
    ) {
    }
}

final class FailsInside
{
    public function __construct(
        public readonly string $value,
    ) {
        (static fn(int $required): int => $required)();
    }
}

final class UnreadWithClass
{
    /**
     * @param Address&Countable $value
     */
    public function __construct(
        public readonly mixed $value,
    ) {
    }
}

final class UnreadWithSelf
{
    /**
     * @param self&Countable $value
     */
    public function __construct(
        public readonly mixed $value,
    ) {
    }
}

final class UnreadWithoutClass
{
    /**
     * @param callable(int): void $value
     */
    public function __construct(
        public readonly mixed $value,
    ) {
    }
}

final class Written
{
    public function __construct(
        #[MapType("'a'|'b'|1|1.5|\\PhpJsonChunk\\Tests\\Mapping\\Status::Active")]
        public readonly mixed $literal = null,
        #[MapType('list<$this>')]
        public readonly array $selves = [],
        #[MapType('array')]
        public readonly mixed $bare = null,
        #[MapType('array<>')]
        public readonly mixed $emptyGenerics = null,
        #[MapType('object{a: \PhpJsonChunk\Tests\Mapping\Address}')]
        public readonly mixed $object = null,
        #[MapType('bool|\PhpJsonChunk\Tests\Mapping\Address')]
        public readonly mixed $boolOrClass = null,
        #[MapType('mixed')]
        public readonly mixed $mixed = null,
        #[MapType('array{a: \PhpJsonChunk\Tests\Mapping\Address, ...<string, int>}')]
        public readonly mixed $unsealed = null,
        #[MapType('array{\PhpJsonChunk\Tests\Mapping\Address, int}')]
        public readonly mixed $positional = null,
    ) {
    }
}

final class BadMapType1
{
    public function __construct(#[MapType('list<}>')] public readonly mixed $v)
    {
    }
}

final class BadMapType2
{
    public function __construct(#[MapType('array<int, string, bool>')] public readonly mixed $v)
    {
    }
}

final class BadMapType3
{
    public function __construct(#[MapType('list<')] public readonly mixed $v)
    {
    }
}

final class BadMapType4
{
    public function __construct(#[MapType('int string')] public readonly mixed $v)
    {
    }
}

final class BadMapType5
{
    public function __construct(#[MapType('Countable&Traversable')] public readonly mixed $v)
    {
    }
}

final class PrivateConstructor
{
    private function __construct()
    {
    }
}

#[Discriminator('type', [])]
interface EmptyMap
{
}

final class EmptyMapHolder
{
    public function __construct(
        public readonly EmptyMap $value,
    ) {
    }
}

final class Spaced
{
    /**
     * @param list<Address> | null $addresses spaces beside `|` are part of the type
     * @param array<string, Address|int> |null $byName
     */
    public function __construct(
        public readonly array|null $addresses,
        public readonly array|null $byName = null,
    ) {
    }
}

enum Priority: int
{
    case Low = 1;
    case High = 2;
}

final class DeclaredUnions
{
    public function __construct(
        public readonly string|Address $text,
        public readonly bool|Address $flag,
        public readonly float|Address $number,
        public readonly iterable $items,
        public readonly string|false $maybe,
        public readonly Priority|string $priority,
        public readonly object|null $anything = null,
    ) {
    }
}

final class CallableHolder
{
    public readonly mixed $call;

    public function __construct(callable $call)
    {
        $this->call = $call;
    }
}

final class DocDisagrees
{
    /**
     * @param array{city: string, zip: string} $address the JSON it comes from; the declared type is built
     * @param array<string, mixed>|int $either
     */
    public function __construct(
        public readonly Address $address,
        public readonly Address|int $either,
    ) {
    }
}

final class Settled
{
    /**
     * @param float|int|array{a: Address} $scalarsAndShape
     * @param \PhpJsonChunk\Tests\Mapping\Pets\Cat|\PhpJsonChunk\Tests\Mapping\Pets\Dog|\PhpJsonChunk\Tests\Mapping\Status $petsAndStatus
     * @param mixed|Address $mixedOrAddress
     */
    public function __construct(
        public readonly mixed $scalarsAndShape = null,
        public readonly mixed $petsAndStatus = null,
        public readonly mixed $mixedOrAddress = null,
        #[MapType('1|2.5|\PhpJsonChunk\Tests\Mapping\Address')]
        public readonly mixed $numberLiterals = null,
        #[MapType("'a'|\\PhpJsonChunk\\Tests\\Mapping\\Address")]
        public readonly mixed $stringLiteral = null,
        #[MapType('Array<int, \PhpJsonChunk\Tests\Mapping\Address>')]
        public readonly mixed $upperCase = null,
        #[MapType('object')]
        public readonly mixed $object = null,
        #[MapType('boolean|\PhpJsonChunk\Tests\Mapping\Address')]
        public readonly mixed $boolean = null,
        #[MapType('true|\PhpJsonChunk\Tests\Mapping\Address')]
        public readonly mixed $true = null,
        #[MapType("array{'first name': \\PhpJsonChunk\\Tests\\Mapping\\Address, \"last\": \\PhpJsonChunk\\Tests\\Mapping\\Address}")]
        public readonly mixed $quotedKeys = null,
        #[MapType('array{int, \PhpJsonChunk\Tests\Mapping\Address}')]
        public readonly mixed $secondPositional = null,
        #[MapType('array{..., a: \PhpJsonChunk\Tests\Mapping\Address}')]
        public readonly mixed $unsealedFirst = null,
        #[MapType('\PhpJsonChunk\Tests\Mapping\Address|\PhpJsonChunk\Tests\Mapping\address')]
        public readonly mixed $differentCase = null,
        #[MapType('\PhpJsonChunk\Tests\Mapping\Address|\PhpJsonChunk\Tests\Mapping\Address')]
        public readonly mixed $twice = null,
    ) {
    }
}

final class FloatOrPriority
{
    /**
     * @param float|Priority $value
     */
    public function __construct(
        public readonly mixed $value,
    ) {
    }
}

final class AddressOrArray
{
    public function __construct(
        public readonly Address|array $value,
    ) {
    }
}

final class AddressOrShape
{
    /**
     * @param Address|array{a: int} $value
     */
    public function __construct(
        public readonly mixed $value,
    ) {
    }
}

final class ShapeMissingComma
{
    public function __construct(
        #[MapType('array{a: int b: \PhpJsonChunk\Tests\Mapping\Address}')]
        public readonly mixed $value,
    ) {
    }
}

final class LabelOrAddressInShape
{
    /**
     * @param array{a: \PhpJsonChunk\Tests\Mapping\Parts\Label|Address} $value
     */
    public function __construct(
        public readonly mixed $value,
    ) {
    }
}

final class AddressOrLabelInShape
{
    /**
     * @param array{a: Address|\PhpJsonChunk\Tests\Mapping\Parts\Label} $value
     */
    public function __construct(
        public readonly mixed $value,
    ) {
    }
}

final class ParameterDiscriminatorBesideAClass
{
    public function __construct(
        #[Discriminator('method', ['card' => \PhpJsonChunk\Tests\Mapping\Pets\Card::class])]
        #[MapType('array{card: \PhpJsonChunk\Tests\Mapping\Pets\Card, address: \PhpJsonChunk\Tests\Mapping\Address}')]
        public readonly array $value,
    ) {
    }
}

final class Variadic
{
    public function __construct(string ...$values)
    {
    }
}

final class HoldsVariadic
{
    public function __construct(
        public readonly Variadic $inner,
    ) {
    }
}

final class UnreadUpperSelf
{
    /**
     * @param SELF&Countable $value
     */
    public function __construct(
        public readonly mixed $value,
    ) {
    }
}

final class UnreadQualified
{
    /**
     * @param \PhpJsonChunk\Tests\Mapping\Address&Countable&\PhpJsonChunk\Tests\Mapping\Address $value
     */
    public function __construct(
        public readonly mixed $value,
    ) {
    }
}

final class UnreadClassString
{
    /**
     * @param class-string<Address>&Countable $value
     */
    public function __construct(
        public readonly mixed $value,
    ) {
    }
}

final class UnreadShapeKey
{
    /**
     * @param array{Address: int}&Countable $value
     */
    public function __construct(
        public readonly mixed $value,
    ) {
    }
}

final class QualifiedInterface
{
    public function __construct(
        #[MapType('\Countable')]
        public readonly mixed $value,
    ) {
    }
}

final class DeclaredArrayOrString
{
    /**
     * @param list<Address>|string $value
     */
    public function __construct(
        public readonly array|string $value,
    ) {
    }
}

final class Literals
{
    public function __construct(
        #[MapType('1|\PhpJsonChunk\Tests\Mapping\Address')]
        public readonly mixed $one = null,
        #[MapType('list<?\PhpJsonChunk\Tests\Mapping\Address>')]
        public readonly mixed $nullableItems = null,
    ) {
    }
}

final class LiteralOrEnum
{
    public function __construct(
        #[MapType("'a'|\\PhpJsonChunk\\Tests\\Mapping\\Status")]
        public readonly mixed $value,
    ) {
    }
}

final class CardOrInterface
{
    public function __construct(
        #[Discriminator('method', ['card' => \PhpJsonChunk\Tests\Mapping\Pets\Card::class])]
        public readonly \PhpJsonChunk\Tests\Mapping\Pets\Card|Countable $value,
    ) {
    }
}

#[Discriminator('kind', ['animal' => Animal::class, 'bird' => Bird::class])]
class Animal
{
    public function __construct(
        public readonly string $name,
    ) {
    }
}

final class Bird extends Animal
{
}

final class AnimalOrBird
{
    public function __construct(
        public readonly Animal|Bird $value,
    ) {
    }
}

final class AnimalOrCard
{
    public function __construct(
        public readonly Animal|\PhpJsonChunk\Tests\Mapping\Pets\Card $value,
    ) {
    }
}
