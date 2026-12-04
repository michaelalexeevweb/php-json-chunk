<?php

declare(strict_types=1);

namespace PhpJsonChunk\Tests\Mapping\Pets;

use PhpJsonChunk\Attribute\Discriminator;
use PhpJsonChunk\Attribute\MapType;
use PhpJsonChunk\Tests\Mapping\Address;
use PhpJsonChunk\Tests\Mapping\Parts\Label;

#[Discriminator('type', ['cat' => Cat::class, 'dog' => Dog::class])]
interface Pet
{
}

final class Cat implements Pet, OnlyCats
{
    public function __construct(
        public readonly string $name,
        public readonly int $lives = 9,
    ) {
    }
}

final class Dog implements Pet
{
    /**
     * @param list<Pet> $friends
     */
    public function __construct(
        public readonly string $name,
        public readonly array $friends = [],
    ) {
    }
}

final class Bird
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
        public readonly array $pets = [],
        public readonly Cat|Dog|null $either = null,
        #[Discriminator('kind', ['address' => Address::class, 'label' => Label::class])]
        public readonly Address|Label|null $thing = null,
        public readonly Cat|null $cat = null,
    ) {
    }
}

final class CatOrBird
{
    public function __construct(
        public readonly Cat|Bird $value,
    ) {
    }
}

abstract class Shape
{
}

final class ShapeHolder
{
    public function __construct(
        public readonly Shape $value,
    ) {
    }
}

#[Discriminator('type', ['a' => Shape::class])]
interface BadMap
{
}

final class BadMapHolder
{
    public function __construct(
        public readonly BadMap $value,
    ) {
    }
}

#[Discriminator('type', ['bird' => Bird::class])]
interface Flyer
{
}

final class FlyerHolder
{
    public function __construct(
        public readonly Flyer $value,
    ) {
    }
}

final class Card
{
    public function __construct(
        public readonly string $last4,
    ) {
    }
}

final class Transfer
{
    public function __construct(
        public readonly string $iban,
    ) {
    }
}

final class Wallet
{
    /**
     * @param array<string, Pet> $petsByName
     * @param array<string, list<Pet>> $petsByOwner
     */
    public function __construct(
        #[MapType('array<string, Card|Transfer>')]
        #[Discriminator('method', ['card' => Card::class, 'transfer' => Transfer::class])]
        public readonly array $payments,
        public readonly array $petsByName = [],
        public readonly array $petsByOwner = [],
    ) {
    }
}

#[Discriminator('type', ['cat' => Cat::class])]
interface OnlyCats
{
}

final class OnlyCatsHolder
{
    public function __construct(
        public readonly OnlyCats|null $pet = null,
    ) {
    }
}

final class MapWiderThanType
{
    public function __construct(
        #[MapType('array<string, Card>')]
        #[Discriminator('method', ['card' => Card::class, 'transfer' => Transfer::class])]
        public readonly array $payments,
    ) {
    }
}

final class TypeWiderThanMap
{
    public function __construct(
        #[Discriminator('method', ['card' => Card::class])]
        public readonly Card|Transfer $payment,
    ) {
    }
}

final class DiscriminatorOnStrings
{
    /**
     * @param array<string, string> $names
     */
    public function __construct(
        #[Discriminator('method', ['card' => Card::class])]
        public readonly array $names,
    ) {
    }
}

final class OneClassDiscriminated
{
    public function __construct(
        #[Discriminator('method', ['card' => Card::class])]
        public readonly Card $payment,
    ) {
    }
}
