<?php

declare(strict_types=1);

namespace PhpJsonChunk;

use Closure;
use Exception;
use Generator;
use InvalidArgumentException;
use Iterator;
use PhpJsonChunk\Contract\JsonSourceInterface;
use RuntimeException;
use TypeError;
use ValueError;

/**
 * The reader's own reads, with every value handed back made into an object: by mapTo(), an object of
 * one class built from the item's fields; by mapWith(), whatever the given callable makes of it.
 *
 * Reading is the reader's, unchanged — the same paths, limits, chunks, indexes and workers, and the
 * same memory. Only the values that come out differ. What only counts, indexes or checks a document —
 * count(), index(), validate() — and the raw reads, which hand back bytes, stay on the reader.
 *
 * @template T
 */
final class MappedReader
{
    /**
     * @param Closure(mixed): T $map
     * @param class-string|null $class the class of mapTo(), whose mapping errors are told per item; null
     *        for mapWith(), whose callable's own exceptions are passed on as they are
     */
    public function __construct(
        private readonly JsonChunkReader $reader,
        private readonly Closure $map,
        private readonly string|null $class,
    ) {
    }

    /**
     * @param string|array<int, string>|null $keyPath a dotted path, or its segments taken literally
     *
     * @return array<int, array<int|string, T>>
     *
     * @throws InvalidArgumentException
     * @throws RuntimeException
     * @throws MappingException
     */
    public function read(
        string|JsonSourceInterface $filePath,
        int|null $chunkSize = null,
        int|null $limit = null,
        int $offset = 0,
        string|array|null $keyPath = null,
        string|null $tempChunkDir = null,
    ): array {
        $chunks = $this->reader->read($filePath, $chunkSize, $limit, $offset, $keyPath, $tempChunkDir);
        $first = $offset;
        foreach ($chunks as $index => $chunk) {
            $chunks[$index] = $this->mapChunk($chunk, $first);
            $first += count($chunk);
        }

        return $chunks;
    }

    /**
     * @param string|array<int, string>|null $keyPath a dotted path, or its segments taken literally
     *
     * @return Iterator<int|string, T|array<int|string, T>> items, or chunks of them with $chunkSize
     *
     * @throws InvalidArgumentException
     * @throws RuntimeException
     * @throws MappingException
     */
    public function readIterator(
        string|JsonSourceInterface $filePath,
        int|null $chunkSize = null,
        int|null $limit = null,
        int $offset = 0,
        string|array|null $keyPath = null,
        string|null $tempChunkDir = null,
    ): Iterator {
        return $this->readGenerator($filePath, $chunkSize, $limit, $offset, $keyPath, $tempChunkDir);
    }

    /**
     * @param string|array<int, string>|null $keyPath a dotted path, or its segments taken literally
     *
     * @return Generator<int|string, T|array<int|string, T>> items, or chunks of them with $chunkSize
     *
     * @throws InvalidArgumentException
     * @throws RuntimeException
     * @throws MappingException
     */
    public function readGenerator(
        string|JsonSourceInterface $filePath,
        int|null $chunkSize = null,
        int|null $limit = null,
        int $offset = 0,
        string|array|null $keyPath = null,
        string|null $tempChunkDir = null,
    ): Generator {
        // Asked of the reader now, so its checks of the arguments run at the call, as its own do.
        $inner = $this->reader->readGenerator($filePath, $chunkSize, $limit, $offset, $keyPath, $tempChunkDir);

        return $chunkSize === null ? $this->mapItems($inner) : $this->mapChunks($inner, $offset);
    }

    /**
     * @param string|array<int, string> $keyPath a dotted path, or its segments taken literally
     *
     * @return T
     *
     * @throws InvalidArgumentException
     * @throws RuntimeException
     * @throws MappingException
     */
    public function getValue(string|JsonSourceInterface $filePath, string|array $keyPath): mixed
    {
        return $this->mapOne($this->reader->getValue($filePath, $keyPath), null);
    }

    /**
     * @param string|array<int, string>|null $keyPath a dotted path, or its segments taken literally
     *
     * @return T
     *
     * @throws InvalidArgumentException
     * @throws RuntimeException
     * @throws MappingException
     */
    public function getFirst(string|JsonSourceInterface|JsonIndex $filePath, string|array|null $keyPath = null): mixed
    {
        return $this->mapOne($this->reader->getFirst($filePath, $keyPath), null);
    }

    /**
     * @param string|array<int, string>|null $keyPath a dotted path, or its segments taken literally
     *
     * @return T
     *
     * @throws InvalidArgumentException
     * @throws RuntimeException
     * @throws MappingException
     */
    public function getLast(string|JsonSourceInterface|JsonIndex $filePath, string|array|null $keyPath = null): mixed
    {
        return $this->mapOne($this->reader->getLast($filePath, $keyPath), null);
    }

    /**
     * @param string|array<int, string>|null $keyPath a dotted path, or its segments taken literally
     *
     * @return T
     *
     * @throws InvalidArgumentException
     * @throws RuntimeException
     * @throws MappingException
     */
    public function getNth(string|JsonSourceInterface|JsonIndex $filePath, int $index, string|array|null $keyPath = null): mixed
    {
        return $this->mapOne($this->reader->getNth($filePath, $index, $keyPath), $index);
    }

    /**
     * @return Generator<int, T>
     *
     * @throws InvalidArgumentException
     * @throws RuntimeException
     * @throws MappingException
     */
    public function readValues(string|JsonSourceInterface $filePath, int|null $limit = null, int $offset = 0): Generator
    {
        /** @var Generator<int, T> */
        return $this->mapItems($this->reader->readValues($filePath, $limit, $offset));
    }

    /**
     * @return Generator<int|string, T>
     *
     * @throws InvalidArgumentException
     * @throws RuntimeException
     * @throws MappingException
     */
    public function readFrom(JsonIndex $index, int $offset = 0, int|null $limit = null): Generator
    {
        return $this->mapItems($this->reader->readFrom($index, $offset, $limit));
    }

    /**
     * @param callable(T): mixed $callback returning `false` stops the walk
     * @param string|array<int, string>|null $keyPath a dotted path, or its segments taken literally
     *
     * @throws InvalidArgumentException
     * @throws RuntimeException
     * @throws MappingException
     */
    public function forEach(
        string|JsonSourceInterface $filePath,
        callable $callback,
        string|array|null $keyPath = null,
    ): int {
        $count = 0;
        foreach ($this->mapItems($this->reader->readGenerator(filePath: $filePath, keyPath: $keyPath)) as $item) {
            $count++;
            if ($callback($item) === false) {
                break;
            }
        }

        return $count;
    }

    /**
     * The reader's forEachInParallel(), each entry made into an object in the worker that reads it.
     *
     * @param callable(T, int|string): mixed $handler
     *
     * @throws InvalidArgumentException
     * @throws RuntimeException
     */
    public function forEachInParallel(JsonIndex $index, int|Workers $workers, callable $handler): void
    {
        $this->reader->forEachInParallel(
            index: $index,
            workers: $workers,
            handler: fn(mixed $value, int|string $key): mixed => $handler($this->mapOne($value, $key), $key),
        );
    }

    /**
     * The reader's readInParallel(), each entry made into an object in the worker that reads it.
     *
     * @template R
     *
     * @param callable(Generator<int|string, T>, Partition): R $handler
     *
     * @return array<int, R>
     *
     * @throws InvalidArgumentException
     * @throws RuntimeException
     */
    public function readInParallel(JsonIndex $index, int|Workers $workers, callable $handler): array
    {
        return $this->reader->readInParallel(
            index: $index,
            workers: $workers,
            handler: fn(Generator $entries, Partition $partition): mixed => $handler($this->mapItems($entries), $partition),
        );
    }

    /**
     * @param Generator<int|string, mixed> $items
     *
     * @return Generator<int|string, T>
     */
    private function mapItems(Generator $items): Generator
    {
        $map = $this->map;
        if ($this->class === null) {
            foreach ($items as $key => $item) {
                yield $key => $map($item);
            }

            return;
        }

        // mapOne() inlined: this loop runs once an item, and a call more is a tenth of the time.
        foreach ($items as $key => $item) {
            try {
                $object = $map($item);
            } catch (TypeError | ValueError | Exception $exception) {
                throw MappingException::forItem($this->class, $key, $exception);
            }

            yield $key => $object;
        }
    }

    /**
     * @param Generator<int|string, mixed> $chunks
     * @param int $first the position in the document of the first item of the first chunk
     *
     * @return Generator<int, array<int|string, T>>
     */
    private function mapChunks(Generator $chunks, int $first): Generator
    {
        foreach ($chunks as $chunk) {
            if (!is_array($chunk)) {
                // A chunked read always hands arrays; this only tells PHPStan so.
                throw new RuntimeException(sprintf('A chunk was expected, got %s.', get_debug_type($chunk))); // @codeCoverageIgnore
            }

            // Chunks are numbered 0, 1, 2 … as a generator numbers what it yields.
            yield $this->mapChunk($chunk, $first);
            $first += count($chunk);
        }
    }

    /**
     * A chunk of a list is numbered from 0; an error names the item by its position in the document.
     *
     * @param array<int|string, mixed> $chunk
     * @param int $first the position in the document of the chunk's first item
     *
     * @return array<int|string, T>
     */
    private function mapChunk(array $chunk, int $first): array
    {
        $position = $first;
        foreach ($chunk as $key => $item) {
            $chunk[$key] = $this->mapOne($item, is_int($key) ? $position : $key);
            $position++;
        }

        return $chunk;
    }

    /**
     * @return T
     *
     * @throws MappingException
     */
    private function mapOne(mixed $value, int|string|null $key): mixed
    {
        if ($this->class === null) {
            return ($this->map)($value);
        }

        try {
            return ($this->map)($value);
        } catch (TypeError | ValueError | Exception $exception) {
            throw MappingException::forItem($this->class, $key, $exception);
        }
    }
}
