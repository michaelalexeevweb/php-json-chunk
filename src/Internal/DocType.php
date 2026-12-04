<?php

declare(strict_types=1);

namespace PhpJsonChunk\Internal;

use PhpToken;
use ReflectionClass;
use ReflectionMethod;

/**
 * Finds the phpdoc type of each constructor parameter — `@param list<Tag> $tags`, or `@var Tag[]` on
 * the promoted property — and resolves class names the way PHP would: against the `use` statements and
 * the namespace of the file the class is declared in. TypeExpression reads the type itself.
 *
 * @internal
 */
final class DocType
{
    /** @var array<string, array<string, array<string, string>>> file => namespace => alias (lowercase) => name */
    private static array $imports = [];

    /**
     * The phpdoc type of each constructor parameter that has one, as written.
     *
     * @param ReflectionClass<object> $class
     *
     * @return array<string, string>
     */
    public static function ofConstructorParameters(ReflectionClass $class, ReflectionMethod $constructor): array
    {
        $types = [];
        $doc = $constructor->getDocComment();
        if ($doc !== false) {
            preg_match_all('/@(?:phpstan-|psalm-)?param\s+(.*)/', $doc, $matches, PREG_SET_ORDER);
            foreach ($matches as $match) {
                [$type, $rest] = self::leadingType($match[1]);
                if (preg_match('/^(?:\.\.\.)?&?\$(\w+)/', $rest, $name) === 1) {
                    // phpstan- and psalm- tags come after the plain one when both are written, and say more.
                    $types[$name[1]] = $type;
                }
            }
        }

        foreach ($constructor->getParameters() as $parameter) {
            if (!$parameter->isPromoted() || array_key_exists($parameter->getName(), $types)) {
                continue;
            }

            $propertyDoc = $class->getProperty($parameter->getName())->getDocComment();
            if ($propertyDoc !== false && preg_match('/@(?:phpstan-|psalm-)?var\s+(.*)/', $propertyDoc, $match) === 1) {
                $types[$parameter->getName()] = self::leadingType(preg_replace('/\s*\*\/\s*$/', '', $match[1]) ?? '')[0];
            }
        }

        return $types;
    }

    /**
     * Splits a tag's text into its type and the rest: the type ends at the first space outside brackets.
     *
     * @return array{0: string, 1: string}
     */
    private static function leadingType(string $text): array
    {
        $depth = 0;
        $length = strlen($text);
        for ($i = 0; $i < $length; $i++) {
            $char = $text[$i];
            if ($char === '<' || $char === '{' || $char === '(') {
                $depth++;
            } elseif ($char === '>' || $char === '}' || $char === ')') {
                $depth--;
            } elseif ($depth === 0 && ctype_space($char)) {
                // `int | null`, `callable(int): void`: a space beside `|`, `&` or `:` is inside the type.
                $before = substr($text, 0, $i);
                $after = ltrim(substr($text, $i));
                if (in_array(substr($before, -1), ['|', '&', ':'], true) || in_array($after[0] ?? '', ['|', '&'], true)) {
                    continue;
                }

                return [$before, $after];
            }
        }

        return [$text, ''];
    }

    /**
     * The classes a type names that exist — to tell a type with nothing to build in it, handed on as
     * it is, from one that holds objects in a shape this does not read, which must not be.
     *
     * A class-string<Foo> names a string, not a Foo, and an array shape's keys are not names.
     *
     * @param ReflectionClass<object> $context
     *
     * @return array<int, string>
     */
    public static function classesIn(string $type, ReflectionClass $context): array
    {
        $type = preg_replace(['/(?:class|interface|enum|trait)-string<[^<>]*>/i', '/[\'"][^\'"]*[\'"]/', '/\b\w+\??\s*:/'], ' ', $type) ?? $type;
        preg_match_all('/\\\\?[A-Za-z_][\w\\\\]*/', $type, $names);

        $classes = [];
        foreach ($names[0] as $name) {
            // A keyword — int, list, non-empty — resolves to no class, and is left out by that.
            $resolved = self::resolve($name, $context);
            if (class_exists($resolved) || interface_exists($resolved) || enum_exists($resolved)) {
                $classes[] = $resolved;
            }
        }

        return array_unique($classes);
    }

    /**
     * A class name as written in $context's file, resolved the way PHP resolves it there.
     *
     * @param ReflectionClass<object> $context
     */
    public static function resolve(string $name, ReflectionClass $context): string
    {
        $lower = strtolower($name);
        if ($lower === 'self' || $lower === 'static') {
            return $context->getName();
        }

        if (str_starts_with($name, '\\')) {
            return substr($name, 1);
        }

        $parts = explode('\\', $name, 2);
        $imports = self::importsOf($context);
        $alias = strtolower($parts[0]);
        if (array_key_exists($alias, $imports)) {
            return $imports[$alias] . (count($parts) === 2 ? '\\' . $parts[1] : '');
        }

        $namespace = $context->getNamespaceName();

        return $namespace === '' ? $name : $namespace . '\\' . $name;
    }

    /**
     * The class imports in force where $context is declared: the `use` statements of its namespace in
     * its file.
     *
     * @param ReflectionClass<object> $context
     *
     * @return array<string, string>
     */
    private static function importsOf(ReflectionClass $context): array
    {
        $file = $context->getFileName();
        if ($file === false || !is_file($file)) {
            // A class of PHP itself, or one declared by eval(): no file, so no imports.
            return [];
        }

        self::$imports[$file] ??= self::readImports($file);

        return self::$imports[$file][$context->getNamespaceName()] ?? [];
    }

    /**
     * @return array<string, array<string, string>>
     */
    private static function readImports(string $file): array
    {
        $tokens = PhpToken::tokenize(file_get_contents($file) ?: '');
        $count = count($tokens);
        $imports = [];
        $namespace = '';
        // Where a namespace's own `use` statements sit: depth 0 after `namespace X;`, 1 inside `namespace X { }`.
        $useDepth = 0;
        $depth = 0;

        for ($i = 0; $i < $count; $i++) {
            $token = $tokens[$i];
            // `{$x}` in a string is a `{` too, and its `}` a `}`; `${x}` opens with a token of its own.
            if ($token->text === '{' || $token->is(T_DOLLAR_OPEN_CURLY_BRACES)) {
                $depth++;
                continue;
            }

            if ($token->text === '}') {
                $depth--;
                continue;
            }

            if ($token->is(T_NAMESPACE) && $depth === 0) {
                $name = '';
                for ($i++; $i < $count && $tokens[$i]->text !== ';' && $tokens[$i]->text !== '{'; $i++) {
                    $name .= $tokens[$i]->is([T_WHITESPACE, T_COMMENT, T_DOC_COMMENT]) ? '' : $tokens[$i]->text;
                }

                if ($i < $count && $tokens[$i]->text === '{') {
                    $depth++;
                    $useDepth = 1;
                } else {
                    $useDepth = 0;
                }

                $namespace = $name;
                continue;
            }

            if (!$token->is(T_USE) || $depth !== $useDepth) {
                continue;
            }

            $statement = '';
            for ($i++; $i < $count && $tokens[$i]->text !== ';'; $i++) {
                $statement .= $tokens[$i]->is([T_COMMENT, T_DOC_COMMENT]) ? ' ' : $tokens[$i]->text;
            }

            foreach (self::importsIn(trim($statement)) as $alias => $name) {
                $imports[$namespace][$alias] = $name;
            }
        }

        return $imports;
    }

    /**
     * @return array<string, string>
     */
    private static function importsIn(string $statement): array
    {
        $prefix = '';
        if (preg_match('/^\\\\?([\w\\\\]+)\\\\\{(.*)\}$/s', $statement, $group) === 1) {
            $prefix = $group[1] . '\\';
            $statement = $group[2];
        }

        $imports = [];
        foreach (explode(',', $statement) as $item) {
            $item = trim($item);
            if ($item === '' || preg_match('/^(?:function|const)\s/i', $item) === 1) {
                // The comma a group may end with; a function or a constant, in a group or alone.
                continue;
            }

            $parts = preg_split('/\s+as\s+/i', $item) ?: [$item];
            $name = $prefix . ltrim($parts[0], '\\');
            $alias = $parts[1] ?? substr((string) strrchr('\\' . $name, '\\'), 1);
            $imports[strtolower($alias)] = $name;
        }

        return $imports;
    }
}
