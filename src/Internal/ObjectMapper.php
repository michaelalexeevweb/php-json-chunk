<?php

declare(strict_types=1);

namespace PhpJsonChunk\Internal;

use ArgumentCountError;
use BackedEnum;
use Closure;
use DateTimeImmutable;
use DateTimeInterface;
use Exception;
use InvalidArgumentException;
use PhpJsonChunk\Attribute\Discriminator;
use PhpJsonChunk\Attribute\JsonKey;
use PhpJsonChunk\Attribute\MapType;
use PhpJsonChunk\MappingException;
use ReflectionClass;
use ReflectionEnum;
use ReflectionIntersectionType;
use ReflectionNamedType;
use ReflectionParameter;
use ReflectionType;
use ReflectionUnionType;
use TypeError;
use UnitEnum;
use ValueError;

/**
 * Builds an object of a class from a decoded JSON object, through the class's constructor: each
 * parameter is filled from the key of the same name.
 *
 * What a parameter is built from follows its type: a scalar is passed as it is (an int is let into a
 * float), a backed enum from its value, a date from its string, another class the same way as this
 * one — and an array of any of those from its phpdoc, `@param list<Tag> $tags`. A key the class has no
 * parameter for is ignored; a parameter with a default may be left out. Types are checked strictly: a
 * "5" is not an int.
 *
 * Everything that can be worked out from the class is worked out once, the first time the class is
 * asked for, into one closure per class; an item then costs a C-level pick of its pass-through fields
 * and one call for each field that has to be built. No code is generated and nothing is written.
 *
 * @internal
 */
final class ObjectMapper
{
    /** @var array<class-string, Closure(mixed): object> */
    private static array $mappers = [];

    /** @var array<class-string, class-string> classes whose mapper is being built right now */
    private static array $building = [];

    /** The #[Discriminator] of the parameter whose type is being read, for its unions of classes. */
    private static Discriminator|null $parameterDiscriminator = null;

    /** @var array<int|string, string> values of the parameter's #[Discriminator] its type has built a class for */
    private static array $parameterDiscriminatorUsed = [];

    /**
     * The mapper for $class, built and checked now — a class that cannot be mapped is refused here,
     * before anything is read.
     *
     * @template T of object
     *
     * @param class-string<T> $class
     *
     * @return Closure(mixed): T
     *
     * @throws InvalidArgumentException
     */
    public static function for(string $class): Closure
    {
        // A class mapped before is not built again: classPlan() takes its mapper from self::$mappers.
        if (!class_exists($class) && !interface_exists($class)) {
            throw new InvalidArgumentException(sprintf('Class "%s" does not exist.', $class));
        }

        // Built as a parameter typed by the class would be: an interface with a #[Discriminator], a
        // backed enum from its value and a date from its string too.
        $plan = self::classPlan($class, false, $class);
        $build = reset($plan);

        /** @var Closure(mixed): T */
        return $build;
    }

    /**
     * @param class-string $class
     *
     * @return Closure(mixed): object
     *
     * @throws InvalidArgumentException
     */
    private static function build(string $class): Closure
    {
        // classPlan() has seen that the class exists and can be instantiated.
        $reflection = new ReflectionClass($class);
        $constructor = $reflection->getConstructor();
        if ($constructor === null) {
            throw new InvalidArgumentException(sprintf(
                '%s cannot be mapped onto: it has no constructor, and fields are filled through one.',
                $class,
            ));
        }

        self::$building[$class] = $class;

        try {
            $docTypes = DocType::ofConstructorParameters($reflection, $constructor);
            $passed = [];
            $built = [];
            $required = [];
            $keys = [];

            foreach ($constructor->getParameters() as $parameter) {
                $name = $parameter->getName();
                if ($parameter->isVariadic()) {
                    throw new InvalidArgumentException(sprintf('%s::$%s is variadic; a field cannot fill it.', $class, $name));
                }

                $key = self::keyOf($parameter);
                $other = array_search($key, $keys, true);
                if ($other !== false) {
                    throw new InvalidArgumentException(sprintf(
                        '%s::$%s and $%s are both filled from "%s".',
                        $class,
                        $other,
                        $name,
                        $key,
                    ));
                }

                $keys[$name] = $key;
                if (!$parameter->isOptional()) {
                    $required[$name] = $key;
                }

                $convert = self::converterFor($parameter, $reflection, $docTypes[$name] ?? null);
                if ($convert === null && $key === $name) {
                    $passed[$name] = $name;
                } else {
                    // Built, or only renamed: picked by its key one at a time.
                    $built[$key] = [$name, $convert];
                }
            }
        } finally {
            unset(self::$building[$class]);
        }

        return self::$mappers[$class] = self::objectMapper($class, $passed, $built, $required);
    }

    /**
     * @param class-string $class
     * @param array<string, string> $passed fields handed on as they are, under their own names
     * @param array<string, array{0: string, 1: (Closure(mixed): mixed)|null}> $built by key: the
     *        parameter, and how it is built — null for a field only renamed
     * @param array<string, string> $required parameter => key
     *
     * @return Closure(mixed): object
     */
    private static function objectMapper(string $class, array $passed, array $built, array $required): Closure
    {
        return static function (mixed $data) use ($class, $passed, $built, $required): object {
            if (!is_array($data)) {
                throw new TypeError(sprintf('%s is built from a JSON object, got %s.', $class, get_debug_type($data)));
            }

            $arguments = array_intersect_key($data, $passed);
            foreach ($built as $key => [$name, $convert]) {
                $value = $data[$key] ?? null;
                if ($value === null) {
                    // A null the item holds is handed on — to a parameter that takes null, or to the
                    // TypeError of one that does not; a key it lacks is left out, for a default to fill.
                    if (array_key_exists($key, $data)) {
                        $arguments[$name] = null;
                    }

                    continue;
                }

                if ($convert === null) {
                    $arguments[$name] = $value;
                    continue;
                }

                try {
                    $arguments[$name] = $convert($value);
                } catch (TypeError | ValueError | Exception $exception) {
                    throw MappingException::inField($class, $key, $exception);
                }
            }

            try {
                return new $class(...$arguments);
            } catch (ArgumentCountError $exception) {
                $missing = array_diff_key($required, $arguments);
                if ($missing === []) {
                    // Thrown inside the constructor, by something it called.
                    throw $exception;
                }

                throw MappingException::missingFields($class, $missing);
            }
        };
    }

    /**
     * The key a parameter is filled from: its #[JsonKey], or its own name.
     */
    private static function keyOf(ReflectionParameter $parameter): string
    {
        $jsonKey = $parameter->getAttributes(JsonKey::class)[0] ?? null;

        return $jsonKey === null ? $parameter->getName() : $jsonKey->newInstance()->name;
    }

    /**
     * How a parameter is built from its field; null when the field is handed on as it is.
     *
     * The type comes from #[MapType] when the parameter has one; else from the phpdoc, when the
     * declared type names no class — `array`, `mixed`, `int|string` say less than a phpdoc can; else
     * from the declared type.
     *
     * @param ReflectionClass<object> $declaring
     *
     * @return (Closure(mixed): mixed)|null
     *
     * @throws InvalidArgumentException
     */
    private static function converterFor(ReflectionParameter $parameter, ReflectionClass $declaring, string|null $docType): Closure|null
    {
        $outer = self::$parameterDiscriminator;
        $outerUsed = self::$parameterDiscriminatorUsed;
        $attribute = $parameter->getAttributes(Discriminator::class)[0] ?? null;
        $discriminator = $attribute?->newInstance();
        if ($discriminator !== null) {
            self::assertDiscriminator($discriminator, sprintf('%s::$%s', $declaring->getName(), $parameter->getName()));
        }

        self::$parameterDiscriminator = $discriminator;
        self::$parameterDiscriminatorUsed = [];

        try {
            $converter = self::typeConverterFor($parameter, $declaring, $docType);

            if ($discriminator !== null) {
                // A value of the map the type never reaches is a mistake in one of the two, not a
                // choice: said now, rather than when an item with that value comes, or never.
                $where = sprintf('%s::$%s', $declaring->getName(), $parameter->getName());
                $used = self::parameterDiscriminatorUsed();
                if ($used === []) {
                    throw new InvalidArgumentException(sprintf(
                        '%s has #[Discriminator], but its type holds none of the classes it maps.',
                        $where,
                    ));
                }

                foreach ($discriminator->map as $value => $mapped) {
                    if (!array_key_exists($value, $used)) {
                        throw new InvalidArgumentException(sprintf(
                            '%s: #[Discriminator] maps "%s" to %s, which its type does not hold.',
                            $where,
                            $value,
                            $mapped,
                        ));
                    }
                }
            }

            return $converter;
        } finally {
            self::$parameterDiscriminator = $outer;
            self::$parameterDiscriminatorUsed = $outerUsed;
        }
    }

    /**
     * Read through a call: the property is filled by the calls that build the type.
     *
     * @return array<int|string, string>
     */
    private static function parameterDiscriminatorUsed(): array
    {
        return self::$parameterDiscriminatorUsed;
    }

    /**
     * @param ReflectionClass<object> $declaring
     *
     * @return (Closure(mixed): mixed)|null
     *
     * @throws InvalidArgumentException
     */
    private static function typeConverterFor(ReflectionParameter $parameter, ReflectionClass $declaring, string|null $docType): Closure|null
    {
        $where = sprintf('%s::$%s', $declaring->getName(), $parameter->getName());

        $mapType = $parameter->getAttributes(MapType::class)[0] ?? null;
        if ($mapType !== null) {
            $written = $mapType->newInstance()->type;
            $node = TypeExpression::parse($written, $declaring);
            if ($node[0] === 'unknown') {
                throw new InvalidArgumentException(sprintf('%s has #[MapType(\'%s\')], which is not a type this reads.', $where, $written));
            }

            return self::converter($node, $declaring->getName(), $where);
        }

        $declared = TypeExpression::normalize(self::nodeOfDeclared($parameter->getType(), $declaring, $where));
        if ($docType === null || self::namesAClass($declared)) {
            return self::converter($declared, $declaring->getName(), $where);
        }

        $node = TypeExpression::parse($docType, $declaring);
        if ($node[0] === 'unknown') {
            $classes = DocType::classesIn($docType, $declaring);
            // Nothing to build in it: the declared type says as much.
            $node = $declared;
            if ($classes !== []) {
                throw new InvalidArgumentException(sprintf(
                    '%s is %s in its phpdoc, which names %s in a type this does not read. '
                        . 'Say it with #[MapType], or map such items with mapWith().',
                    $where,
                    $docType,
                    implode(', ', $classes),
                ));
            }
        }

        return self::converter($node, $declaring->getName(), $where);
    }

    /**
     * The declared type as a tree, the shape TypeExpression gives.
     *
     * @param ReflectionClass<object> $declaring
     *
     * @return array<int, mixed>
     *
     * @throws InvalidArgumentException
     */
    private static function nodeOfDeclared(ReflectionType|null $type, ReflectionClass $declaring, string $where): array
    {
        if ($type === null) {
            return ['any'];
        }

        if ($type instanceof ReflectionUnionType) {
            return ['union', array_map(
                static fn(ReflectionType $member): array => self::nodeOfDeclared($member, $declaring, $where),
                $type->getTypes(),
            )];
        }

        if (!$type instanceof ReflectionNamedType) {
            throw new InvalidArgumentException(sprintf('%s is %s, an intersection; no one class to build.', $where, (string) $type));
        }

        // A null is dealt with where the value is held, so a declared ?T is read as T.
        $name = $type->getName();

        return match ($name) {
            'int' => ['scalar', 'int'],
            'float' => ['scalar', 'float'],
            'string' => ['scalar', 'string'],
            'bool', 'true', 'false' => ['scalar', 'bool'],
            'null' => ['scalar', 'null'],
            'array', 'iterable' => ['array'],
            'mixed', 'object', 'callable' => ['any'],
            'self' => ['class', $declaring->getName(), false],
            default => ['class', $name, false],
        };
    }

    /**
     * @param array<int, mixed> $node
     */
    private static function namesAClass(array $node): bool
    {
        return match ($node[0]) {
            'class' => true,
            'union' => (bool) array_filter(
                (array) $node[1],
                static fn(mixed $member): bool => is_array($member) && self::namesAClass($member),
            ),
            default => false,
        };
    }

    /**
     * What builds a value of $node from a decoded one; null when it is handed on as it is.
     *
     * @param array<int, mixed> $node
     * @param class-string $class the class whose parameter this fills, for errors
     *
     * @return (Closure(mixed): mixed)|null
     *
     * @throws InvalidArgumentException
     */
    private static function converter(array $node, string $class, string $where): Closure|null
    {
        $plan = self::plan($node, $class, $where);
        // A null is dealt with where the value is held: an object's field, an array's item.
        unset($plan['null']);

        if (count($plan) === 1) {
            // One kind of value: its builder, called directly — and strict about what it is given.
            return reset($plan);
        }

        $plan = array_filter($plan, static fn(Closure|null $build): bool => $build !== null);
        if ($plan === []) {
            return null;
        }

        return static function (mixed $value) use ($plan): mixed {
            $build = $plan[self::kindOf($value)] ?? null;

            return $build === null ? $value : $build($value);
        };
    }

    /**
     * What each kind of decoded value — `array`, `string`, `int`, `float`, `bool`, `null` — becomes
     * for $node: a builder, or null for "as it is". A kind left out is one the type does not take.
     *
     * @param array<int, mixed> $node
     * @param class-string $class
     *
     * @return array<string, (Closure(mixed): mixed)|null>
     *
     * @throws InvalidArgumentException
     */
    private static function plan(array $node, string $class, string $where): array
    {
        switch ($node[0]) {
            case 'scalar':
                return match ($node[1]) {
                    'float' => ['float' => null, 'int' => static fn(mixed $value): float => (float) $value],
                    'int' => ['int' => null],
                    'string' => ['string' => null],
                    'bool' => ['bool' => null],
                    default => ['null' => null],
                };

            case 'array':
                return ['array' => null];

            case 'list':
                /** @var array<int, mixed> $item */
                $item = $node[1];

                return ['array' => self::listConverter($item, $class, $where)];

            case 'shape':
                /** @var array<int|string, array<int, mixed>> $members */
                $members = $node[1];

                return ['array' => self::shapeConverter($members, $class, $where)];

            case 'class':
                return self::classPlan((string) $node[1], (bool) $node[2], $where);

            case 'union':
                /** @var array<int, array<int, mixed>> $members */
                $members = $node[1];

                return self::unionPlan($members, $class, $where);
        }

        // 'any': anything, as it is — nothing to build, nothing to check. A union with it is it, by
        // TypeExpression::normalize(), so it is never one member of several here.
        return [];
    }

    /**
     * @param array<int, array<int, mixed>> $members
     * @param class-string $class
     *
     * @return array<string, (Closure(mixed): mixed)|null>
     *
     * @throws InvalidArgumentException
     */
    private static function unionPlan(array $members, string $class, string $where): array
    {
        /** @var array<string, array<int, array{0: (Closure(mixed): mixed)|null, 1: array<int, mixed>}>> $byKind */
        $byKind = [];
        foreach ($members as $member) {
            foreach (self::plan($member, $class, $where) as $kind => $build) {
                $byKind[$kind][] = [$build, $member];
            }
        }

        $plan = [];
        foreach ($byKind as $kind => $candidates) {
            $builders = array_filter(
                array_column($candidates, 0),
                static fn(Closure|null $build): bool => $build !== null,
            );

            if ($builders === []) {
                $plan[$kind] = null;
                continue;
            }

            if (count($candidates) === 1) {
                $plan[$kind] = $candidates[0][0];
                continue;
            }

            if ($kind === 'int' && count($builders) < count($candidates)) {
                // int|float: an int stays an int; only a float alone takes it in as a float.
                $plan[$kind] = null;
                continue;
            }

            if ($kind === 'array') {
                $classes = [];
                foreach ($candidates as [, $member]) {
                    $name = $member[1] ?? null;
                    // A class here has been through classPlan(), which refuses one that does not exist.
                    if ($member[0] === 'class' && is_string($name) && (class_exists($name) || interface_exists($name))) {
                        $classes[] = $name;
                    }
                }

                if (count($classes) === count($candidates)) {
                    $discriminator = self::discriminatorCovering($classes);
                    if ($discriminator !== null) {
                        $plan[$kind] = self::discriminated($discriminator, $classes, $where);
                        continue;
                    }

                    $gap = self::discriminatorGap($classes);
                    if ($gap !== null) {
                        throw new InvalidArgumentException(sprintf(
                            '%s: a JSON object could be %s, and the #[Discriminator] %s maps no class for %s.',
                            $where,
                            implode(' or ', $classes),
                            $gap[0],
                            implode(', ', $gap[1]),
                        ));
                    }
                }
            }

            throw new InvalidArgumentException(sprintf(
                '%s: a JSON %s could be %s — nothing in the value says which. %s',
                $where,
                $kind === 'array' ? 'object or array' : $kind,
                implode(' or ', array_map(static fn(array $candidate): string => self::describe($candidate[1]), $candidates)),
                $kind === 'array'
                    ? 'Say it with #[Discriminator], or map such items with mapWith().'
                    : 'Map such items with mapWith().',
            ));
        }

        return $plan;
    }

    /**
     * @param array<int, mixed> $item
     * @param class-string $class
     *
     * @return (Closure(mixed): mixed)|null
     *
     * @throws InvalidArgumentException
     */
    private static function listConverter(array $item, string $class, string $where): Closure|null
    {
        $plan = self::plan($item, $class, $where);
        $takesNull = array_key_exists('null', $plan);
        $build = self::converter($item, $class, $where);
        if ($build === null) {
            return null;
        }

        return static function (mixed $items) use ($build, $takesNull, $class): array {
            if (!is_array($items)) {
                throw new TypeError(sprintf('An array was expected, got %s.', get_debug_type($items)));
            }

            foreach ($items as $key => $value) {
                if ($value === null && $takesNull) {
                    continue;
                }

                try {
                    $items[$key] = $value === null ? self::nullNotTaken() : $build($value);
                } catch (TypeError | ValueError | Exception $exception) {
                    throw MappingException::inField($class, $key, $exception);
                }
            }

            return $items;
        };
    }

    /**
     * @param array<int|string, array<int, mixed>> $members
     * @param class-string $class
     *
     * @return (Closure(mixed): mixed)|null
     *
     * @throws InvalidArgumentException
     */
    private static function shapeConverter(array $members, string $class, string $where): Closure|null
    {
        $built = [];
        foreach ($members as $key => $member) {
            $build = self::converter($member, $class, $where);
            if ($build !== null) {
                $built[$key] = [$build, array_key_exists('null', self::plan($member, $class, $where))];
            }
        }

        if ($built === []) {
            return null;
        }

        return static function (mixed $value) use ($built, $class): array {
            if (!is_array($value)) {
                throw new TypeError(sprintf('A JSON object was expected, got %s.', get_debug_type($value)));
            }

            foreach ($built as $key => [$build, $takesNull]) {
                // A key the item lacks is left out: a shape's keys are not checked, only built.
                if (!array_key_exists($key, $value) || ($value[$key] === null && $takesNull)) {
                    continue;
                }

                try {
                    $value[$key] = $value[$key] === null ? self::nullNotTaken() : $build($value[$key]);
                } catch (TypeError | ValueError | Exception $exception) {
                    throw MappingException::inField($class, $key, $exception);
                }
            }

            return $value;
        };
    }

    /**
     * The one kind of value a class is built from, and how: a class always has a builder.
     *
     * @return non-empty-array<string, Closure(mixed): mixed>
     *
     * @throws InvalidArgumentException
     */
    private static function classPlan(string $name, bool $generic, string $where): array
    {
        if (!class_exists($name) && !interface_exists($name)) {
            throw new InvalidArgumentException(sprintf('%s: the type names "%s", which is not a class.', $where, $name));
        }

        if ($generic) {
            throw new InvalidArgumentException(sprintf(
                '%s is %s<…>, a generic class; what it holds is not built from a JSON object. Map such items with mapWith().',
                $where,
                $name,
            ));
        }

        if (is_a($name, BackedEnum::class, true)) {
            /** @var class-string<BackedEnum> $name */
            $backing = (string) (new ReflectionEnum($name))->getBackingType();

            // The enum's own from(), called directly: a closure around it would be a call more per value.
            return [$backing === 'int' ? 'int' : 'string' => Closure::fromCallable([$name, 'from'])];
        }

        if (is_a($name, UnitEnum::class, true)) {
            throw new InvalidArgumentException(sprintf(
                '%s is %s, an enum without values; a field cannot name its case. Give it a backing type.',
                $where,
                $name,
            ));
        }

        if ($name === DateTimeInterface::class || $name === DateTimeImmutable::class) {
            return ['string' => static fn(mixed $value): DateTimeImmutable => new DateTimeImmutable(self::dateString($value))];
        }

        if (is_a($name, DateTimeInterface::class, true)) {
            // DateTime, or a date class of its own: built from its string.
            return ['string' => static fn(mixed $value): object => new $name(self::dateString($value))];
        }

        // The parameter's, when it maps this class; else the class's own — a concrete class whose parent
        // has one is still built as itself.
        $parameter = self::$parameterDiscriminator;
        $discriminator = $parameter !== null && self::coversAll($parameter, [$name])
            ? $parameter
            : ((new ReflectionClass($name))->getAttributes(Discriminator::class)[0] ?? null)?->newInstance();
        $base = $discriminator !== null && $discriminator !== $parameter ? $name : null;

        if ($discriminator === null && !(class_exists($name) && (new ReflectionClass($name))->isInstantiable())) {
            $discriminator = self::discriminatorCovering([$name]);
            if ($discriminator === null) {
                throw new InvalidArgumentException(sprintf(
                    '%s is %s, which cannot be instantiated. Say which class to build with #[Discriminator].',
                    $where,
                    $name,
                ));
            }
        }

        if ($discriminator !== null) {
            return ['array' => self::discriminated($discriminator, [$name], $where, $base)];
        }

        /** @var class-string $name */
        return ['array' => self::mapperOf($name)];
    }

    /**
     * @param class-string $name
     *
     * @return Closure(mixed): object
     *
     * @throws InvalidArgumentException
     */
    private static function mapperOf(string $name): Closure
    {
        if (array_key_exists($name, self::$building)) {
            // A class that holds itself, directly or further down: its mapper is not finished yet, so
            // it is looked up when an item gets that far.
            return static fn(mixed $value): object => self::$mappers[$name]($value);
        }

        return self::$mappers[$name] ?? self::build($name);
    }

    /**
     * The #[Discriminator] that can tell $classes apart: the parameter's, then one on a class,
     * interface or parent all of them share. Null when none maps a class of each.
     *
     * @param array<int, class-string> $classes
     */
    private static function discriminatorCovering(array $classes): Discriminator|null
    {
        $candidates = [];
        if (self::$parameterDiscriminator !== null) {
            $candidates[] = self::$parameterDiscriminator;
        }

        // Each class has been through classPlan() already, which refuses one that does not exist.
        $shared = null;
        foreach ($classes as $class) {
            $found = [];
            $names = [$class, ...array_values(class_parents($class) ?: []), ...array_values(class_implements($class) ?: [])];
            foreach ($names as $name) {
                $attribute = (new ReflectionClass($name))->getAttributes(Discriminator::class)[0] ?? null;
                if ($attribute !== null) {
                    $found[$name] = $attribute;
                }
            }

            $shared = $shared === null ? $found : array_intersect_key($shared, $found);
        }

        foreach ($shared ?? [] as $attribute) {
            $candidates[] = $attribute->newInstance();
        }

        foreach ($candidates as $discriminator) {
            if (self::coversAll($discriminator, $classes)) {
                return $discriminator;
            }
        }

        return null;
    }

    /**
     * @throws InvalidArgumentException
     */
    private static function assertDiscriminator(Discriminator $discriminator, string $where): void
    {
        if ($discriminator->field === '' || $discriminator->map === []) {
            throw new InvalidArgumentException(sprintf('%s: #[Discriminator] needs a field and a map of its values.', $where));
        }
    }

    /**
     * A #[Discriminator] that was meant to tell $classes apart but leaves some out: where it is, and
     * the classes it has nothing for. Null when there is none at all.
     *
     * @param array<int, class-string> $classes
     *
     * @return array{0: string, 1: array<int, string>}|null
     */
    private static function discriminatorGap(array $classes): array|null
    {
        $found = [];
        if (self::$parameterDiscriminator !== null) {
            $found['of the parameter'] = self::$parameterDiscriminator;
        }

        foreach ($classes as $class) {
            foreach ([$class, ...array_values(class_parents($class) ?: []), ...array_values(class_implements($class) ?: [])] as $name) {
                $attribute = (new ReflectionClass($name))->getAttributes(Discriminator::class)[0] ?? null;
                if ($attribute !== null) {
                    $found['on ' . $name] ??= $attribute->newInstance();
                }
            }
        }

        foreach ($found as $where => $discriminator) {
            $missing = array_filter(
                $classes,
                static fn(string $class): bool => !self::coversAll($discriminator, [$class]),
            );

            return [$where, $missing];
        }

        return null;
    }

    /**
     * @param array<int, string> $classes
     */
    private static function coversAll(Discriminator $discriminator, array $classes): bool
    {
        foreach ($classes as $class) {
            $covered = false;
            foreach ($discriminator->map as $mapped) {
                if (is_a($mapped, $class, true)) {
                    $covered = true;
                    break;
                }
            }

            if (!$covered) {
                return false;
            }
        }

        return true;
    }

    /**
     * Builds the class the discriminator's field names, of those in its map that are one of $classes.
     *
     * @param array<int, string> $classes
     * @param string|null $base the class the attribute is on, which every class of its map must be
     *
     * @return Closure(mixed): object
     *
     * @throws InvalidArgumentException
     */
    private static function discriminated(Discriminator $discriminator, array $classes, string $where, string|null $base = null): Closure
    {
        self::assertDiscriminator($discriminator, $where);
        $field = $discriminator->field;

        $builders = [];
        foreach ($discriminator->map as $value => $mapped) {
            if (!class_exists($mapped) || !(new ReflectionClass($mapped))->isInstantiable()) {
                throw new InvalidArgumentException(sprintf(
                    '%s: #[Discriminator] maps "%s" to %s, which cannot be instantiated.',
                    $where,
                    $value,
                    $mapped,
                ));
            }

            if ($base !== null && !is_a($mapped, $base, true)) {
                throw new InvalidArgumentException(sprintf(
                    '%s: #[Discriminator] on %s maps "%s" to %s, which is not one.',
                    $where,
                    $base,
                    $value,
                    $mapped,
                ));
            }

            foreach ($classes as $class) {
                if (is_a($mapped, $class, true)) {
                    $builders[$value] = self::mapperOf($mapped);
                    if ($discriminator === self::$parameterDiscriminator) {
                        self::$parameterDiscriminatorUsed[$value] = $mapped;
                    }
                    break;
                }
            }
        }

        $known = implode(', ', array_map(static fn(int|string $value): string => sprintf('"%s"', $value), array_keys($builders)));

        return static function (mixed $value) use ($field, $builders, $known): object {
            if (!is_array($value)) {
                throw new TypeError(sprintf('A JSON object was expected, got %s.', get_debug_type($value)));
            }

            $tag = $value[$field] ?? null;
            if (!is_int($tag) && !is_string($tag)) {
                throw new ValueError(sprintf(
                    'The "%s" field says which to build — %s — and it is %s.',
                    $field,
                    $known,
                    $tag === null ? 'missing' : get_debug_type($tag),
                ));
            }

            $build = $builders[$tag] ?? throw new ValueError(sprintf('The "%s" field is "%s", not one of %s.', $field, $tag, $known));

            return $build($value);
        };
    }

    /**
     * @param array<int, mixed> $node
     */
    private static function describe(array $node): string
    {
        return match ($node[0]) {
            'class' => (string) $node[1],
            'scalar' => (string) $node[1],
            // A list, a shape or an array: a union is flattened, and one with 'any' is 'any', before here.
            default => 'an array',
        };
    }

    /**
     * The kinds a builder is kept for: an object or an array, a string, an int. Whatever else a
     * value is — a float, a bool — it is handed on as it is.
     */
    private static function kindOf(mixed $value): string
    {
        return match (true) {
            is_array($value) => 'array',
            is_string($value) => 'string',
            is_int($value) => 'int',
            default => 'other',
        };
    }

    private static function nullNotTaken(): never
    {
        throw new TypeError('null given, which the type does not take.');
    }

    private static function dateString(mixed $value): string
    {
        if (!is_string($value)) {
            throw new TypeError(sprintf('A date is built from a string, got %s.', get_debug_type($value)));
        }

        return $value;
    }
}
