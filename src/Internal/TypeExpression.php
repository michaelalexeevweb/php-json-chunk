<?php

declare(strict_types=1);

namespace PhpJsonChunk\Internal;

use InvalidArgumentException;
use ReflectionClass;

/**
 * Parses a phpdoc type — or the same text in #[MapType] — into a tree the mapper builds values from.
 *
 * Nodes:
 * - `['any']` — anything, handed on as it is: `mixed`, a constant, a type with nothing to build in it;
 * - `['scalar', 'int'|'float'|'string'|'bool'|'null']`;
 * - `['array']` — an array whose items are not said;
 * - `['list', node]` — an array of node, keys kept: `list<T>`, `array<K, T>`, `T[]`, `iterable<T>`;
 * - `['shape', array<int|string, node>]` — `array{id: int, tag?: Tag}`;
 * - `['class', name, bool $generic]` — a class, an enum, a date class;
 * - `['union', list<node>]` — `int|Tag`, `?Tag`;
 * - `['unknown', string]` — what this does not read: an intersection, a conditional type.
 *
 * Names are resolved where the class is declared, by DocType::resolve().
 *
 * @internal
 */
final class TypeExpression
{
    private const INT_KEYWORDS = [
        'int', 'integer', 'positive-int', 'negative-int', 'non-negative-int', 'non-positive-int',
        'non-zero-int', 'int-mask', 'int-mask-of',
    ];

    private const STRING_KEYWORDS = [
        'string', 'non-empty-string', 'numeric-string', 'non-falsy-string', 'truthy-string',
        'literal-string', 'non-empty-literal-string', 'lowercase-string', 'non-empty-lowercase-string',
        'uppercase-string', 'non-empty-uppercase-string', 'callable-string', 'class-string',
        'interface-string', 'trait-string', 'enum-string',
    ];

    private const ANY_KEYWORDS = [
        'mixed', 'scalar', 'numeric', 'array-key', 'object', 'callable', 'resource', 'void', 'never',
        'key-of', 'value-of',
    ];

    private const ARRAY_KEYWORDS = ['array', 'list', 'iterable', 'non-empty-array', 'non-empty-list'];

    /** @var array<int, string> */
    private array $tokens;

    private int $position = 0;

    /**
     * @param ReflectionClass<object> $context
     */
    private function __construct(string $type, private readonly ReflectionClass $context)
    {
        preg_match_all(
            '/\.\.\.|[<>{}()\[\],|&?:=]|\'(?:[^\'\\\\]|\\\\.)*\'|"(?:[^"\\\\]|\\\\.)*"|-?\d[\d_.]*|[\\\\A-Za-z_][\\\\\w-]*(?:::[\w*]+)?|\$\w+|\S/',
            $type,
            $matches,
        );
        $this->tokens = $matches[0];
    }

    /**
     * The tree of $type; `['unknown', $type]` when it is not one this reads.
     *
     * @param ReflectionClass<object> $context
     *
     * @return array<int, mixed>
     */
    public static function parse(string $type, ReflectionClass $context): array
    {
        $parser = new self($type, $context);

        try {
            $node = $parser->union();
            if ($parser->position !== count($parser->tokens)) {
                throw new InvalidArgumentException('Text after the type.');
            }

            return self::normalize($node);
        } catch (InvalidArgumentException) {
            return ['unknown', $type];
        }
    }

    /**
     * One tree for every way of writing a type: unions inside unions flattened — `(Cat|int)|Dog` is
     * `Cat|Dog|int`, `?Cat|Dog` is `Cat|Dog|null` — a member written twice kept once, and members in
     * one order, so that neither grouping nor order changes what is built, or what an error says.
     *
     * @param array<int, mixed> $node
     *
     * @return array<int, mixed>
     */
    public static function normalize(array $node): array
    {
        switch ($node[0]) {
            case 'list':
                /** @var array<int, mixed> $item */
                $item = $node[1];

                return ['list', self::normalize($item)];

            case 'shape':
                /** @var array<int|string, array<int, mixed>> $members */
                $members = $node[1];

                return ['shape', array_map(self::normalize(...), $members)];

            case 'union':
                $flat = [];
                /** @var array<int, array<int, mixed>> $members */
                $members = $node[1];
                foreach ($members as $member) {
                    $member = self::normalize($member);
                    foreach ($member[0] === 'union' ? (array) $member[1] : [$member] as $leaf) {
                        $flat[strtolower((string) json_encode($leaf))] = $leaf;
                    }
                }

                if (array_key_exists('["any"]', $flat)) {
                    // mixed|Tag is mixed: it takes anything, Tag and the rest.
                    return ['any'];
                }

                ksort($flat, SORT_STRING);
                $flat = array_values($flat);

                return count($flat) === 1 ? $flat[0] : ['union', $flat];
        }

        return $node;
    }

    /**
     * @return array<int, mixed>
     *
     * @throws InvalidArgumentException
     */
    private function union(): array
    {
        $members = [$this->postfix()];
        while ($this->peek() === '|') {
            $this->position++;
            $members[] = $this->postfix();
        }

        return count($members) === 1 ? $members[0] : ['union', $members];
    }

    /**
     * @return array<int, mixed>
     *
     * @throws InvalidArgumentException
     */
    private function postfix(): array
    {
        $node = $this->atom();
        while ($this->peek() === '[' && $this->peek(1) === ']') {
            $this->position += 2;
            $node = ['list', $node];
        }

        return $node;
    }

    /**
     * @return array<int, mixed>
     *
     * @throws InvalidArgumentException
     */
    private function atom(): array
    {
        $token = $this->next();

        if ($token === '?') {
            return ['union', [$this->postfix(), ['scalar', 'null']]];
        }

        if ($token === '(') {
            $node = $this->union();
            $this->expect(')');

            return $node;
        }

        if ($token[0] === '\'' || $token[0] === '"') {
            return ['scalar', 'string'];
        }

        if (ctype_digit($token[0]) || $token[0] === '-') {
            return ['scalar', str_contains($token, '.') ? 'float' : 'int'];
        }

        if (str_contains($token, '::')) {
            // A constant or an enum case: a value the item already is.
            return ['any'];
        }

        if ($token === '$this') {
            return ['class', $this->context->getName(), false];
        }

        if (preg_match('/^[\\\\A-Za-z_]/', $token) !== 1) {
            throw new InvalidArgumentException(sprintf('Unexpected "%s".', $token));
        }

        $lower = strtolower($token);
        $generics = $this->peek() === '<' ? $this->generics() : null;

        if (in_array($lower, self::ARRAY_KEYWORDS, true)) {
            if ($this->peek() === '{' && $generics === null) {
                return $this->shape();
            }

            if ($generics === null || $generics === []) {
                return ['array'];
            }

            if (count($generics) > 2) {
                throw new InvalidArgumentException('An array takes a key and a value.');
            }

            return ['list', $generics[count($generics) - 1]];
        }

        if ($this->peek() === '{' && $lower === 'object') {
            // An object shape: read past, and taken as `object` — its members are not built.
            $this->shape();
        }

        if (in_array($lower, self::INT_KEYWORDS, true)) {
            return ['scalar', 'int'];
        }

        if (in_array($lower, self::STRING_KEYWORDS, true)) {
            return ['scalar', 'string'];
        }

        if ($lower === 'float' || $lower === 'double') {
            return ['scalar', 'float'];
        }

        if ($lower === 'bool' || $lower === 'boolean' || $lower === 'true' || $lower === 'false') {
            return ['scalar', 'bool'];
        }

        if ($lower === 'null') {
            return ['scalar', 'null'];
        }

        if (in_array($lower, self::ANY_KEYWORDS, true)) {
            return ['any'];
        }

        return ['class', DocType::resolve($token, $this->context), $generics !== null];
    }

    /**
     * @return array<int, array<int, mixed>>
     *
     * @throws InvalidArgumentException
     */
    private function generics(): array
    {
        $this->expect('<');
        $arguments = [];
        if ($this->peek() === '>') {
            $this->position++;

            return $arguments;
        }

        do {
            $arguments[] = $this->union();
        } while ($this->accept(','));

        $this->expect('>');

        return $arguments;
    }

    /**
     * @return array<int, mixed>
     *
     * @throws InvalidArgumentException
     */
    private function shape(): array
    {
        $this->expect('{');
        $members = [];
        $index = 0;

        while ($this->peek() !== '}') {
            if ($this->accept('...')) {
                // An unsealed shape, `...` or `...<K, V>`: other keys are not said.
                if ($this->peek() === '<') {
                    $this->generics();
                }
                $this->accept(',');
                continue;
            }

            $key = null;
            $keyToken = $this->peek();
            if ($keyToken !== null && ($this->peek(1) === ':' || ($this->peek(1) === '?' && $this->peek(2) === ':'))) {
                $this->position++;
                $key = $keyToken[0] === '\'' || $keyToken[0] === '"' ? stripcslashes(substr($keyToken, 1, -1)) : $keyToken;
                $this->accept('?');
                $this->expect(':');
            }

            $value = $this->union();
            if ($key === null) {
                $members[$index++] = $value;
            } else {
                $members[$key] = $value;
            }

            if (!$this->accept(',')) {
                break;
            }
        }

        $this->expect('}');

        return ['shape', $members];
    }

    private function peek(int $ahead = 0): string|null
    {
        return $this->tokens[$this->position + $ahead] ?? null;
    }

    /**
     * @throws InvalidArgumentException
     */
    private function next(): string
    {
        $token = $this->tokens[$this->position] ?? null;
        if ($token === null) {
            throw new InvalidArgumentException('The type ends early.');
        }

        $this->position++;

        return $token;
    }

    private function accept(string $token): bool
    {
        if ($this->peek() !== $token) {
            return false;
        }

        $this->position++;

        return true;
    }

    /**
     * @throws InvalidArgumentException
     */
    private function expect(string $token): void
    {
        if (!$this->accept($token)) {
            throw new InvalidArgumentException(sprintf('"%s" expected.', $token));
        }
    }
}
