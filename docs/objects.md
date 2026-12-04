# Items as objects: `mapTo()`

Each item handed back as an object of your class instead of an array. Back to the [README](../README.md).

## A class instead of an array

```php
<?php

declare(strict_types=1);

use PhpJsonChunk\JsonChunkReader;
use PhpJsonChunk\Source\StringSource;

final class Address
{
    public function __construct(
        public readonly string $city,
        public readonly string $zip,
    ) {
    }
}

final class Tag
{
    public function __construct(
        public readonly string $label,
    ) {
    }
}

enum Status: string
{
    case Active = 'active';
    case Blocked = 'blocked';
}

final class Order
{
    /**
     * @param list<Tag> $tags
     */
    public function __construct(
        public readonly int $id,
        public readonly Status $status,
        public readonly Address $address,
        public readonly array $tags,
        public readonly DateTimeImmutable $createdAt,
        public readonly string|null $note = null,
    ) {
    }
}

$json = <<<'JSON'
    {"data": {"orders": [
        {"id": 1, "status": "active", "address": {"city": "Lisbon", "zip": "1100"},
         "tags": [{"label": "gift"}], "createdAt": "2024-05-06T10:00:00+00:00"}
    ]}}
    JSON;

$orders = (new JsonChunkReader())->mapTo(Order::class);

foreach ($orders->readGenerator(new StringSource($json), keyPath: 'data.orders') as $order) {
    echo $order->address->city, ' ', $order->tags[0]->label, PHP_EOL;   // Lisbon gift
}
```

`mapTo()` gives back a reader of the same reads — `read()`, `readIterator()`, `readGenerator()`,
`getValue()`, `getFirst()`, `getLast()`, `getNth()`, `readValues()`, `readFrom()`, `forEach()`,
`readInParallel()`, `forEachInParallel()` — with the same arguments: paths, limits, chunks, indexes and
workers. Only what comes out differs. Memory stays what it was: an object lives as long as the array
it was built from did.

What does not hand back values — `count()`, `index()`, `validate()` — and the raw reads, which hand back
bytes, stay on the reader itself.

## How an object is built

Through its constructor: each parameter is filled from the key of the same name.

| Parameter type | Built from |
|---|---|
| `int`, `string`, `bool`, `array`, `mixed`, a union of these | the value, as it is |
| `float` | a number; an integer is let in as a float |
| a backed enum | its value, by `Status::from()` |
| `DateTimeImmutable`, `DateTimeInterface`, `DateTime`, another date class | a string, by its constructor |
| another class | a JSON object, the same way, to any depth — a class that holds itself too |
| an interface or a base class with `#[Discriminator]` | a JSON object, as the class its field names |
| `array` with a phpdoc type | what it holds — items, shape keys, union members — the same way |
| nullable | `null` when the item holds `null` |

- **A key the class has no parameter for is ignored.** A parameter with a default may be missing; a
  `null` the item does hold is handed on, not replaced by the default.
- **Types are checked strictly.** `"5"` is not an `int`, and `1.5` is not one either; nothing is
  converted but an integer into a float.
- **Names are matched exactly.** `created_at` does not fill `$createdAt` — unless the parameter
  says so, below.

## Another key: `#[JsonKey]`

```php
<?php

declare(strict_types=1);

use PhpJsonChunk\Attribute\JsonKey;
use PhpJsonChunk\JsonChunkReader;
use PhpJsonChunk\Source\StringSource;

final class Invoice
{
    public function __construct(
        #[JsonKey('invoice_id')]
        public readonly int $invoiceId,
        #[JsonKey('created_at')]
        public readonly DateTimeImmutable $createdAt,
    ) {
    }
}

$json = '[{"invoice_id": 7, "created_at": "2024-05-06T10:00:00+00:00"}]';

$invoice = (new JsonChunkReader())->mapTo(Invoice::class)->getFirst(new StringSource($json));
echo $invoice->invoiceId, ' ', $invoice->createdAt->format('Y-m-d'), PHP_EOL;   // 7 2024-05-06
```

The parameter is filled from that key, and from no other: an `orderId` in the item is ignored. Errors
name the key, as the item has it. Two parameters filled from one key are refused by `mapTo()`.

## Arrays, shapes and unions: phpdoc

PHP has no array types of its own, so what an array holds is read from the phpdoc — of the
constructor, or of the promoted property:

```php
<?php

declare(strict_types=1);

use PhpJsonChunk\JsonChunkReader;
use PhpJsonChunk\Source\StringSource;

final class Tag
{
    public function __construct(
        public readonly string $label,
    ) {
    }
}

enum Status: string
{
    case Active = 'active';
    case Blocked = 'blocked';
}

final class Catalog
{
    /**
     * @param list<Tag> $tags
     * @param list<list<Tag>> $grid
     * @param array{main: Tag, count: int} $pair
     * @param array<int|Tag> $mixed
     * @param list<Tag|null> $maybe
     */
    public function __construct(
        public readonly array $tags,
        public readonly array $grid,
        public readonly array $pair,
        public readonly array $mixed,
        public readonly array $maybe,
        /** @var array<string, Status> */
        public readonly array $statuses,
    ) {
    }
}

$json = <<<'JSON'
    [{"tags": [{"label": "a"}], "grid": [[{"label": "b"}]], "pair": {"main": {"label": "c"}, "count": 2},
      "mixed": [1, {"label": "d"}], "maybe": [null, {"label": "e"}], "statuses": {"x": "active"}}]
    JSON;

$catalog = (new JsonChunkReader())->mapTo(Catalog::class)->getFirst(new StringSource($json));
echo $catalog->pair['main']->label, ' ', $catalog->mixed[1]->label, ' ', $catalog->statuses['x']->name, PHP_EOL;   // c d Active
```

The phpdoc is read as a whole type, as PHPStan writes it: `list<T>`, `array<K, T>`, `T[]`,
`iterable<T>`, `non-empty-` ones, array shapes `array{key: T, other?: T, ...}`, unions, `?T`,
parentheses, nested to any depth; scalar keywords like `positive-int`, `non-empty-string`,
`class-string<T>`, literals and constants are understood as what the value already is. Names are
resolved as PHP resolves them: against the `use` statements and the namespace of the class's file,
aliases included. Keys stay as they were; in a shape, only the keys it names are built.

The phpdoc is used where the declared type names no class — `array`, `mixed`, `int|string` say less
than a phpdoc can. Where it names one, `Address|null $billing`, the declared type is followed.

### Unions: told apart by the value

A union is built when the value itself says which member it is: `int|Tag` — a JSON object becomes a
`Tag`, a number stays a number; `Tag|null`; `int|Address` as a declared type too. Refused, before
anything is read, where it does not:

- `Address|Point` — two classes, both from a JSON object, unless a [`#[Discriminator]`](#one-of-several-classes-discriminator) says which;
- `Tag|array<string>` — a JSON object or array is either;
- `Status|string` — a string-backed enum and a string; an int-backed one and `int` alike.

`int|float` keeps an int an int; `float` alone takes it in as a float.

### Or an attribute: `#[MapType]`

```php
<?php

declare(strict_types=1);

use PhpJsonChunk\Attribute\MapType;
use PhpJsonChunk\JsonChunkReader;
use PhpJsonChunk\Source\StringSource;

final class Tag
{
    public function __construct(
        public readonly string $label,
    ) {
    }
}

final class Pair
{
    public function __construct(
        #[MapType('array{main: Tag, count: int}')]
        public readonly array $pair,
    ) {
    }
}

$pair = (new JsonChunkReader())->mapTo(Pair::class)
    ->getFirst(new StringSource('[{"pair": {"main": {"label": "a"}, "count": 2}}]'));
echo $pair->pair['main']->label, PHP_EOL;   // a
```

Any type the phpdoc can say, for where there is no phpdoc, or where it says something else for
static analysis. It comes before the phpdoc and the declared type; names resolve as in the class's
file.

## One of several classes: `#[Discriminator]`

When the JSON object itself says what it is, in a field of its own:

```php
<?php

declare(strict_types=1);

use PhpJsonChunk\Attribute\Discriminator;
use PhpJsonChunk\JsonChunkReader;
use PhpJsonChunk\Source\StringSource;

#[Discriminator('type', ['cat' => Cat::class, 'dog' => Dog::class])]
interface Pet
{
}

final class Cat implements Pet
{
    public function __construct(
        public readonly string $name,
    ) {
    }
}

final class Dog implements Pet
{
    public function __construct(
        public readonly string $name,
    ) {
    }
}

final class Owner
{
    /**
     * @param list<Pet> $pets
     */
    public function __construct(
        public readonly Pet $pet,
        public readonly array $pets,
        public readonly Cat|Dog $either,   // told apart by Pet's discriminator
    ) {
    }
}

$json = <<<'JSON'
    [{"pet": {"type": "dog", "name": "Rex"},
      "pets": [{"type": "cat", "name": "Tom"}, {"type": "dog", "name": "Max"}],
      "either": {"type": "cat", "name": "Kit"}}]
    JSON;

$owner = (new JsonChunkReader())->mapTo(Owner::class)->getFirst(new StringSource($json));
echo $owner->pet::class, ' ', $owner->pets[0]::class, ' ', $owner->either::class, PHP_EOL;   // Dog Cat Cat
```

- **On an interface or a base class**, it makes a parameter typed by it buildable — `Pet $pet`,
  `list<Pet>`, `array<string, Pet>` — and a union of the classes it maps, `Cat|Dog`, which shares it.
  Every class in the map must be one of it. A concrete class is still built as itself: `Cat $cat`
  does not look at `Pet`'s field.
- **On a parameter**, it settles that parameter's unions of classes that share no such base, at any
  depth of its type — a map of them too, as OpenAPI's `additionalProperties` with a `oneOf`:
  `#[MapType('array<string, Card|Transfer>')] #[Discriminator('method', ['card' => Card::class, 'transfer' => Transfer::class])] array $payments`.
- **A map of one class** is allowed: that class, and an error for any other value. On a parameter of
  that very class the field is still asked for — the attribute says it is there.
- **On a parameter, the map and the type must agree.** A value that maps a class the type does not
  hold — `array<string, Card>` with `'transfer' => Transfer::class` — and a type with classes the map
  has nothing for — `Card|Transfer` with only `'card'` — are refused by `mapTo()`, as is the attribute
  on a type with no class in it.
- The field is read, not removed: a class with a parameter of that name is given it too.
- A value not in the map, or no field at all, ends the read with `MappingException` at that object:
  `The "type" field is "fish", not one of "cat", "dog"`.

## What cannot be mapped

Refused by `mapTo()` itself, before anything is read:

- a union the value does not settle and no `#[Discriminator]` does;
- an enum without values — a field cannot name its case;
- an interface or an abstract class without a `#[Discriminator]`, a class with no public constructor,
  a variadic parameter; a `#[Discriminator]` whose map names a class that is not one of it, or cannot
  be instantiated; one on a parameter whose map and type do not agree;
- a generic class, `ArrayObject<int, Tag>` — what it holds is not built from a JSON object;
- a type that names a class that does not exist; a `#[MapType]` that is not a type; a phpdoc that
  names a class in a type the mapper does not read — an intersection, a callable;
- two parameters filled from one key.

Map such items with [`mapWith()`](#your-own-mapper-mapwith).

## When an item does not fit

An item that is read without fault but does not fit the class — a field missing, a wrong type, a value
no case of the enum has, a string that is not a date — ends the read with `MappingException`:

```
Item 1532 cannot be mapped to App\Order at "address": App\Address::__construct(): Argument #2 ($zip)
must be of type string, int given
```

`getItemKey()` is the item's position in the document — not in its chunk — or its name in an
object; `getPath()` is the way down to the field, `['tags', 1]` for the second tag; `getPrevious()` is
what PHP threw. An element that is not valid JSON is not a mapping error: it goes to `onInvalidItem`,
or ends the read, as without `mapTo()`.

## Your own mapper: `mapWith()`

Any callable, given each value as the reader would hand it back:

```php
$orders = $reader->mapWith(static fn(array $row): Order => $serializer->denormalize($row, Order::class));
```

For a key computed rather than named, a library you already use — Symfony Serializer, Valinor, generated DTOs with their
own `fromArray()` — or anything `mapTo()` refuses. What the callable throws is passed on as it is.

## What it costs

Measured on a hundred thousand records, as the time of the read with arrays:

| Records | Arrays | `mapTo()` |
|---|---:|---:|
| four scalar fields | ×1 | ×2.1 |
| an enum, a nested object, a date, a list of two objects | ×1 | ×3.4 |

Building objects costs what building them by hand would, plus a little: written out by hand,
`new Order(...)` for the second kind took ×2.1. Everything that can be worked out from the class is
worked out once, the first time the class is asked for; no code is generated, and nothing is written
to disk.
