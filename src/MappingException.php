<?php

declare(strict_types=1);

namespace PhpJsonChunk;

use Throwable;
use UnexpectedValueException;

/**
 * An item read without fault that does not fit the class it was to be mapped onto: a field missing, a
 * string where the constructor wants an int, a value no case of the enum has.
 *
 * The message names the item, the field it went wrong at and what PHP said about it:
 * `Item 1532 cannot be mapped to App\Order at "address": App\Address::__construct(): Argument #2 ($zip)
 * must be of type string, int given`. What PHP threw is kept as the previous exception.
 */
final class MappingException extends UnexpectedValueException
{
    /**
     * @param class-string $class
     * @param array<int, int|string> $path
     */
    private function __construct(
        private readonly string $class,
        private readonly int|string|null $itemKey,
        private readonly array $path,
        private readonly string $reason,
        Throwable|null $previous,
    ) {
        parent::__construct(self::describe($class, $itemKey, $path, $reason), previous: $previous);
    }

    /**
     * @internal the mapper wraps what a field threw, one level at a time on the way out
     *
     * @param class-string $class
     */
    public static function inField(string $class, int|string $field, Throwable $problem): self
    {
        if ($problem instanceof self) {
            return new self($class, null, [$field, ...$problem->path], $problem->reason, $problem->getPrevious());
        }

        return new self($class, null, [$field], $problem->getMessage(), $problem);
    }

    /**
     * @internal
     *
     * @param class-string $class
     * @param array<string> $missing
     */
    public static function missingFields(string $class, array $missing): self
    {
        return new self(
            $class,
            null,
            [],
            sprintf('%s needs %s, missing from the item.', $class, implode(', ', array_map(
                static fn(string $name): string => sprintf('"%s"', $name),
                $missing,
            ))),
            null,
        );
    }

    /**
     * @internal the reader adds which item it was, and the class asked for
     *
     * @param class-string $class
     */
    public static function forItem(string $class, int|string|null $itemKey, Throwable $problem): self
    {
        if ($problem instanceof self) {
            return new self($class, $itemKey, $problem->path, $problem->reason, $problem->getPrevious());
        }

        return new self($class, $itemKey, [], $problem->getMessage(), $problem);
    }

    /**
     * The class the item was to become — the one given to mapTo(), not a nested one.
     *
     * @return class-string
     */
    public function getClass(): string
    {
        return $this->class;
    }

    /**
     * The item's key in its container — its index in an array, its name in an object; null for a
     * value read by getValue(), getFirst(), getLast() or getNth().
     */
    public function getItemKey(): int|string|null
    {
        return $this->itemKey;
    }

    /**
     * The fields from the item down to where it went wrong: `['tags', 1]` is the second tag. Empty
     * when it went wrong at the item itself.
     *
     * @return array<int, int|string>
     */
    public function getPath(): array
    {
        return $this->path;
    }

    /**
     * @param class-string $class
     * @param array<int, int|string> $path
     */
    private static function describe(string $class, int|string|null $itemKey, array $path, string $reason): string
    {
        $where = $itemKey === null ? 'The value' : sprintf('Item %s', is_int($itemKey) ? $itemKey : sprintf('"%s"', $itemKey));
        $at = $path === [] ? '' : sprintf(' at "%s"', implode('.', $path));

        return sprintf('%s cannot be mapped to %s%s: %s', $where, $class, $at, $reason);
    }
}
