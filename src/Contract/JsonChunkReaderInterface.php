<?php

declare(strict_types=1);

namespace PhpJsonChunk\Contract;

use Generator;
use InvalidArgumentException;
use Iterator;
use PhpJsonChunk\Contract\JsonSourceInterface;
use PhpJsonChunk\JsonIndex;
use PhpJsonChunk\MappedReader;
use PhpJsonChunk\Partition;
use PhpJsonChunk\ValidationError;
use PhpJsonChunk\Workers;
use RuntimeException;

/**
 * The reader's methods, for type declarations: every public method of JsonChunkReader is here. A
 * method added to it is a major release, since a class that implements this has to add it too.
 */
interface JsonChunkReaderInterface
{
    /**
     * Returns the total number of elements in the target JSON array.
     *
     * @throws InvalidArgumentException
     * @throws RuntimeException
     *
     * @param string|array<int, string>|null $keyPath a dotted path, or its segments taken literally
     */
    public function count(string|JsonSourceInterface|JsonIndex $filePath, string|array|null $keyPath = null): int;

    /**
     * Reads a JSON file and returns data split into chunks.
     *
     * @return array<int, array<int|string, mixed>> a chunk of a list is a list; an object's keeps its names
     *
     * @throws InvalidArgumentException
     * @throws RuntimeException
     *
     * @param string|array<int, string>|null $keyPath a dotted path, or its segments taken literally
     */
    public function read(
        string|JsonSourceInterface $filePath,
        int|null $chunkSize = null,
        int|null $limit = null,
        int $offset = 0,
        string|array|null $keyPath = null,
        string|null $tempChunkDir = null,
    ): array;

    /**
     * Returns an iterator of items (or chunks when chunk size is provided).
     *
     * @throws InvalidArgumentException
     * @throws RuntimeException
     *
     * @param string|array<int, string>|null $keyPath a dotted path, or its segments taken literally
     */
    public function readIterator(
        string|JsonSourceInterface $filePath,
        int|null $chunkSize = null,
        int|null $limit = null,
        int $offset = 0,
        string|array|null $keyPath = null,
        string|null $tempChunkDir = null,
    ): Iterator;

    /**
     * Returns a generator of items (or chunks when chunk size is provided).
     *
     * @return Generator<int|string, mixed>
     *
     * @throws InvalidArgumentException
     * @throws RuntimeException
     *
     * @param string|array<int, string>|null $keyPath a dotted path, or its segments taken literally
     */
    public function readGenerator(
        string|JsonSourceInterface $filePath,
        int|null $chunkSize = null,
        int|null $limit = null,
        int $offset = 0,
        string|array|null $keyPath = null,
        string|null $tempChunkDir = null,
    ): Generator;

    /**
     * Returns the one value a path names — a scalar, an object or a list, decoded whole — reading
     * the document up to that value and no further.
     *
     * @param string|array<int, string> $keyPath a dotted path, or its segments taken literally
     *
     * @throws InvalidArgumentException
     * @throws RuntimeException
     */
    public function getValue(string|JsonSourceInterface $filePath, string|array $keyPath): mixed;

    /**
     * Returns the first element of the target JSON array.
     *
     * @throws InvalidArgumentException
     * @throws RuntimeException
     *
     * @param string|array<int, string>|null $keyPath a dotted path, or its segments taken literally
     */
    public function getFirst(string|JsonSourceInterface|JsonIndex $filePath, string|array|null $keyPath = null): mixed;

    /**
     * Returns the last element of the target JSON array.
     *
     * @throws InvalidArgumentException
     * @throws RuntimeException
     *
     * @param string|array<int, string>|null $keyPath a dotted path, or its segments taken literally
     */
    public function getLast(string|JsonSourceInterface|JsonIndex $filePath, string|array|null $keyPath = null): mixed;

    /**
     * Returns the Nth element (0-based index) of the target JSON array.
     *
     * @throws InvalidArgumentException
     * @throws RuntimeException
     *
     * @param string|array<int, string>|null $keyPath a dotted path, or its segments taken literally
     */
    public function getNth(string|JsonSourceInterface|JsonIndex $filePath, int $index, string|array|null $keyPath = null): mixed;

    /**
     * Reads a sequence of JSON documents in one file — pretty-printed one after another, one per line,
     * with nothing between them, or after RFC 7464 record separators — one document at a time.
     *
     * @return Generator<int|string, mixed> keyed by the document's number, from 0
     *
     * @throws InvalidArgumentException
     * @throws RuntimeException
     */
    public function readValues(string|JsonSourceInterface $filePath, int|null $limit = null, int $offset = 0): Generator;

    /**
     * Indexes the entries of one container in a file — where the first starts, then about every
     * $every — so that readFrom() can seek to any of them.
     *
     * @param string|array<int, string>|null $keyPath
     *
     * @throws InvalidArgumentException
     * @throws RuntimeException
     */
    public function index(string|JsonSourceInterface $filePath, string|array|null $keyPath = null, int $every = 1000): JsonIndex;

    /**
     * Indexes the documents of a sequence — JSON Lines, NDJSON, as readValues() reads them — for
     * readFrom(), partitions() and the parallel reads.
     *
     * @throws InvalidArgumentException
     * @throws RuntimeException
     */
    public function indexValues(string|JsonSourceInterface $filePath, int $every = 1000, int|Workers $workers = 1): JsonIndex;

    /**
     * Reads an indexed container from entry number $offset, seeking to it instead of reading every
     * entry before it.
     *
     * @return Generator<int|string, mixed>
     *
     * @throws InvalidArgumentException
     * @throws RuntimeException
     */
    public function readFrom(JsonIndex $index, int $offset = 0, int|null $limit = null): Generator;

    /**
     * readFrom(), the entries as the JSON they are written in.
     *
     * @return Generator<int|string, string>
     *
     * @throws InvalidArgumentException
     * @throws RuntimeException
     */
    public function readFromRaw(JsonIndex $index, int $offset = 0, int|null $limit = null): Generator;

    /**
     * An index of a sequence brought up to a file that has grown since, reading only what is new.
     * Refused when the file was changed rather than appended to.
     *
     * @throws InvalidArgumentException
     * @throws RuntimeException
     */
    public function extendIndex(JsonIndex $index): JsonIndex;

    /**
     * The entries of one container as the JSON they are written in, each checked to be valid.
     *
     * @param string|array<int, string>|null $keyPath
     *
     * @return Generator<int|string, string>
     *
     * @throws InvalidArgumentException
     * @throws RuntimeException
     */
    public function readRaw(string|JsonSourceInterface $filePath, int|null $limit = null, int $offset = 0, string|array|null $keyPath = null): Generator;

    /**
     * The documents of a sequence as the JSON they are written in, each checked to be valid.
     *
     * @return Generator<int|string, string>
     *
     * @throws InvalidArgumentException
     * @throws RuntimeException
     */
    public function readValuesRaw(string|JsonSourceInterface $filePath, int|null $limit = null, int $offset = 0): Generator;

    /**
     * Null when the document is valid JSON, why and where when it is not.
     *
     * @throws RuntimeException
     */
    public function validate(string|JsonSourceInterface $filePath): ValidationError|null;

    /**
     * validate() for a sequence of documents.
     *
     * @throws RuntimeException
     */
    public function validateValues(string|JsonSourceInterface $filePath): ValidationError|null;

    /**
     * Reads an indexed container with $workers processes forked side by side, $handler called in them
     * with every entry and its key. Needs pcntl.
     *
     * @param callable(mixed, int|string): mixed $handler
     *
     * @throws InvalidArgumentException
     * @throws RuntimeException
     */
    public function forEachInParallel(JsonIndex $index, int|Workers $workers, callable $handler): void;

    /**
     * Reads an indexed container with $workers processes forked side by side, $handler called once in
     * each with a generator of its part's entries; returns what each returned, by part. Needs pcntl.
     *
     * @template T
     *
     * @param callable(Generator<int|string, mixed>, Partition): T $handler
     *
     * @return array<int, T>
     *
     * @throws InvalidArgumentException
     * @throws RuntimeException
     */
    public function readInParallel(JsonIndex $index, int|Workers $workers, callable $handler): array;

    /**
     * Several key paths, read in ONE pass over the document, yielding `path => value`.
     *
     * The key is the path that matched, so a `foreach` reads as "this value, from that path".
     * Generators allow repeated keys, so a path matching many values simply appears many times.
     *
     * @param array<int, string|array<int, string>> $keyPaths
     *
     * @return Generator<string, mixed>
     *
     * @throws InvalidArgumentException
     * @throws RuntimeException
     */
    public function readPaths(string|JsonSourceInterface $filePath, array $keyPaths): Generator;

    /**
     * Executes a callback for each element in the target JSON array.
     *
     * @param callable(mixed): mixed $callback returning `false` stops the walk; any other value,
     *                                          including none, carries on
     * @param string|array<int, string>|null $keyPath a dotted path, or its segments taken literally
     *
     * @return int Total number of elements processed
     *
     * @throws InvalidArgumentException
     * @throws RuntimeException
     *
     * @param string|array<int, string>|null $keyPath a dotted path, or its segments taken literally
     */
    public function forEach(
        string|JsonSourceInterface $filePath,
        callable $callback,
        string|array|null $keyPath = null,
    ): int;

    /**
     * This reader, handing back each value as an object of $class, built through its constructor.
     *
     * @template T of object
     *
     * @param class-string<T> $class
     *
     * @return MappedReader<T>
     *
     * @throws InvalidArgumentException
     */
    public function mapTo(string $class): MappedReader;

    /**
     * This reader, handing back what $map makes of each value.
     *
     * @template T
     *
     * @param callable(mixed): T $map
     *
     * @return MappedReader<T>
     */
    public function mapWith(callable $map): MappedReader;
}
