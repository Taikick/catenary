<?php

declare(strict_types=1);

namespace Catenary\Tests\Types;

use Catenary\Dict;
use Catenary\Option;
use Catenary\Stream;
use Catenary\Vec;
use Generator;

use function PHPStan\Testing\assertType;

/**
 * Asserts inferred types without annotating or overriding intermediate values.
 * 中間値の型を注釈で上書きせず、推論された型を検証します。
 *
 * @param list<int> $numbers
 * @param list<string> $strings
 * @param string|null $nullable
 * @param int $number
 * @param string $text
 * @return void
 */
function inference(array $numbers, array $strings, ?string $nullable, int $number, string $text): void
{
    $vec = Vec::fromIterable($numbers);
    assertType('Catenary\\Vec<int>', $vec);
    assertType('Catenary\\Vec<int>', Vec::fromIterable($vec));
    assertType('Catenary\\Option<int>', $vec->find(fn (int $n): bool => $n > 0));
    assertType('Catenary\\Option<int>', $vec->last());
    assertType('bool', $vec->any(fn (int $n): bool => $n > 0));
    assertType('bool', $vec->every(fn (int $n): bool => $n > 0));
    assertType('Catenary\\Option<null>', Vec::of(null)->find(fn (): bool => true));
    assertType('Catenary\\Option<null>', Vec::of(null)->last());
    assertType('Catenary\\Option<never>', Vec::empty()->last());
    assertType('Catenary\\Vec<decimal-int-string>', $vec->map(fn (int $n): string => (string) $n));
    assertType('Catenary\\Vec<int|string>', $vec->append($text));
    assertType('Catenary\\Vec<int|string>', $vec->concat($strings));
    assertType('Catenary\\Vec<Catenary\\Vec<int>>', $vec->chunk(2));
    assertType('Catenary\\Option<int>', $vec->first());
    assertType('Catenary\\Vec<int>', $vec->filterMap(fn (int $n): Option => Option::some(value: $n)));
    assertType('Catenary\\Vec<int>', $vec->flatMap(fn (int $n): array => [$n]));
    assertType('int', $vec->fold(0, fn (int $a, int $n): int => $a + $n));
    assertType('Catenary\\Option<string>', Option::fromNullable(value: $nullable));
    $nullOnly = Option::fromNullable(value: null);
    assertType('Catenary\\Option<never>', $nullOnly);
    assertType('string', $nullOnly->getOrElse(fallback: fn (): string => $text));
    $nullOnlyMap = Option::some(value: $number)->mapNullable(mapper: fn (): null => null);
    assertType('Catenary\\Option<never>', $nullOnlyMap);
    assertType('string', $nullOnlyMap->getOrElse(fallback: fn (): string => $text));
    assertType('Catenary\\Option<null>', Option::some(value: null));
    assertType('Catenary\\Option<never>', Option::none());
    assertType(
        'Catenary\\Option<decimal-int-string>',
        Option::some(value: $number)->map(fn (int $n): string => (string) $n),
    );
    assertType('Catenary\\Option<string>', Option::some(value: $number)->mapNullable(fn (): ?string => $nullable));
    assertType(
        'Catenary\\Option<string>',
        Option::some(value: $number)->flatMap(fn (): Option => Option::fromNullable(value: $nullable)),
    );
    assertType('int|string', Option::some(value: $number)->getOrElse(fn (): string => $text));
    $dict = Dict::fromPairs([[$text, $number]]);
    assertType('Catenary\\Dict<string, int>', $dict);
    assertType('Catenary\\Dict<int|string, int|string>', $dict->with($number, $text));
    assertType(
        'Catenary\\Dict<string, non-empty-string>',
        $dict->mapValues(fn (int $n, string $k): string => $k . $n),
    );
    assertType(
        'Catenary\\Dict<string, int>',
        $dict->filter(predicate: fn (int $value, string $key): bool => $value > 0 && $key !== ''),
    );
    assertType(
        'Catenary\\Option<array{string, int}>',
        $dict->find(predicate: fn (int $value, string $key): bool => $value > 0 && $key !== ''),
    );
    assertType('bool', $dict->any(predicate: fn (int $value, string $key): bool => $value > 0 && $key !== ''));
    assertType('bool', $dict->every(predicate: fn (int $value, string $key): bool => $value > 0 && $key !== ''));
    assertType(
        'int',
        $dict->fold(
            initial: 0,
            reducer: fn (int $total, int $value, string $key): int => $total + $value + strlen($key),
        ),
    );
    assertType(
        'int|null',
        $dict->fold(
            initial: null,
            reducer: fn (?int $total, int $value, string $key): int =>
                ($total ?? 0) + $value + strlen($key),
        ),
    );
    assertType(
        'string',
        Dict::empty()->fold(initial: $text, reducer: fn (string $total): string => $total),
    );
    $otherDict = Dict::fromPairs(pairs: [[$number, $text]]);
    assertType('Catenary\\Dict<int|string, int|string>', $dict->merge(other: $otherDict));
    assertType('Catenary\\Dict<string, int>', $dict->merge(other: Dict::empty()));
    assertType('Catenary\\Dict<string, int>', Dict::empty()->merge(other: $dict));
    assertType('Catenary\\Dict<never, never>', Dict::empty()->merge(other: Dict::empty()));
    assertType('Catenary\\Dict<never, never>', Dict::empty()->filter(predicate: fn (): bool => true));
    $nullableDict = Dict::fromPairs(pairs: [[$number, $nullable], [$text, null]]);
    assertType('Catenary\\Dict<int|string, string|null>', $nullableDict->filter(predicate: fn (): bool => true));
    assertType('Catenary\\Option<array{int|string, string|null}>', $nullableDict->find(predicate: fn (): bool => true));
    $nullDict = Dict::fromPairs(pairs: [[$text, null]]);
    assertType('Catenary\\Option<array{string, null}>', $nullDict->find(predicate: fn (): bool => true));
    assertType('Catenary\\Option<int>', $dict->get($text));
    assertType('Catenary\\Vec<string>', $dict->keys());
    assertType('Catenary\\Vec<int>', $dict->values());
    assertType('Catenary\\Dict<string, int>', $vec->keyBy(fn (int $n): string => (string) $n));
    $stream = Stream::fromFactory(fn (): array => $numbers);
    assertType('Catenary\\Stream<int>', $stream);
    assertType(
        'Catenary\\Stream<decimal-int-string>',
        $stream->map(fn (int $n): string => (string) $n)->filter(fn (string $s): bool => $s !== '0')->take(2),
    );
    assertType('Catenary\\Vec<int>', $stream->toVec());
    assertType('Catenary\\Stream<int>', $vec->stream());
    assertType('Catenary\\Vec<never>', Vec::empty());
    assertType('Catenary\\Vec<*NEVER*>', Vec::of());
    assertType('Catenary\\Vec<*NEVER*>', Vec::fromIterable([]));
    assertType('Catenary\\Dict<never, never>', Dict::empty());
    assertType('Catenary\\Dict<never, never>', Dict::fromPairs([]));
    assertType('Catenary\\Stream<*NEVER*>', Stream::fromFactory(fn (): array => []));
}


/**
 * Checks dictionary extensions without replacing their inferred result types.
 * 辞書拡張の結果型を注釈で置き換えず、推論した型を検査します。
 *
 * @param int $number
 * @param string $text
 * @param string|null $nullable
 * @return void
 */
function dictExtensionInference(int $number, string $text, ?string $nullable): void
{
    $dict = Dict::fromPairs(pairs: [[$text, $number]]);
    assertType(
        'Catenary\\Dict<string, Catenary\\Dict<string, int>>',
        $dict->groupBy(keyOf: fn (int $value, string $key): string => $key),
    );
    assertType(
        'Catenary\\Dict<int|string, Catenary\\Dict<string, int>>',
        $dict->groupBy(keyOf: fn (int $value): int|string => $value > 0 ? $number : $text),
    );
    assertType(
        'array{Catenary\\Dict<string, int>, Catenary\\Dict<string, int>}',
        $dict->partition(predicate: fn (int $value, string $key): bool => $value > 0 && $key !== ''),
    );
    assertType(
        'Catenary\\Dict<int, string>',
        $dict->flatMap(mapper: fn (int $value, string $key): array => [[$value, $key]]),
    );
    assertType(
        'Catenary\\Dict<int, string>',
        $dict->flatMap(mapper: fn (int $value, string $key): Dict => Dict::fromPairs(pairs: [[$value, $key]])),
    );
    assertType(
        'Catenary\\Dict<int, string>',
        $dict->flatMap(mapper: static function (int $value, string $key): Generator {
            yield [$value, $key];
        }),
    );
    assertType('int', $dict->count());
    assertType('int', $dict->count(predicate: fn (int $value, string $key): bool => $value > 0 && $key !== ''));
    assertType('float|int', $dict->sum());
    assertType('string', $dict->mkString(formatter: fn (int $value, string $key): string => $key . $value));
    assertType('array<string, int>', $dict->toArray());
    assertType('int|string', $dict->getOrDefault(key: $text, default: $text));
    assertType('int|null', $dict->getOrDefault(key: $text, default: null));
    $nullableDict = Dict::fromPairs(pairs: [[$number, $nullable], [$text, null]]);
    assertType('int|string|null', $nullableDict->getOrDefault(key: $text, default: $number));
    assertType('array<int|string, string|null>', $nullableDict->toArray());
    assertType(
        'Catenary\\Dict<int, Catenary\\Dict<int|string, string|null>>',
        $nullableDict->groupBy(keyOf: fn (?string $value, int|string $key): int => $number),
    );
    assertType('Catenary\\Dict<never, never>', $dict->flatMap(mapper: fn (): array => []));
    assertType(
        'Catenary\\Dict<never, never>',
        $dict->flatMap(mapper: fn (int $value, string $key): array => []),
    );
    assertType(
        'Catenary\\Dict<string, Catenary\\Dict<never, never>>',
        Dict::empty()->groupBy(keyOf: fn (): string => $text),
    );
    assertType(
        'array{Catenary\\Dict<never, never>, Catenary\\Dict<never, never>}',
        Dict::empty()->partition(predicate: fn (): bool => true),
    );
    assertType('array{}', Dict::empty()->toArray());
    assertType('string', Dict::empty()->getOrDefault(key: $text, default: $text));
    $defaultClosure = fn (): string => $text;
    $preservedClosure = Dict::empty()->getOrDefault(key: $text, default: $defaultClosure);
    assertType('Closure(): string', $preservedClosure);
    assertType('string', $preservedClosure());
    $wide = $dict->with(key: $number, value: $text);
    assertType(
        'array{Catenary\\Dict<int|string, int|string>, Catenary\\Dict<int|string, int|string>}',
        $wide->partition(predicate: fn (int|string $value, int|string $key): bool => $value === $key),
    );
}


/**
 * Checks list, option, stream and array-boundary additions without replacing their inferred result types.
 * リスト・Option・Stream・配列境界の追加APIについて、結果型を注釈で置き換えず推論した型を検査します。
 *
 * @param list<int> $numbers
 * @param list<string> $strings
 * @param array<string, int> $byName
 * @param array<int, string> $byId
 * @param string|null $nullable
 * @param int $number
 * @param string $text
 * @return void
 */
function collectionAdditionInference(
    array $numbers,
    array $strings,
    array $byName,
    array $byId,
    ?string $nullable,
    int $number,
    string $text,
): void {
    $vec = Vec::fromIterable(items: $numbers);
    assertType('int', $vec->count());
    assertType('int', $vec->count(predicate: fn (int $n): bool => $n > 0));
    assertType('bool', $vec->contains(value: $text));
    assertType('float|int', $vec->sum());
    assertType('string', $vec->mkString(formatter: fn (int $n): string => 'n' . $n, separator: ','));
    assertType(
        'Catenary\\Dict<string, Catenary\\Vec<int>>',
        $vec->groupBy(keyOf: fn (int $n): string => $text),
    );
    assertType(
        'Catenary\\Dict<int<-1, 1>, Catenary\\Vec<int>>',
        $vec->groupBy(keyOf: fn (int $n): int => $n % 2),
    );
    assertType(
        'Catenary\\Dict<int|string, Catenary\\Vec<int>>',
        $vec->groupBy(keyOf: fn (int $n): int|string => $n > 0 ? $number : $text),
    );
    assertType(
        'Catenary\\Dict<string, Catenary\\Vec<never>>',
        Vec::empty()->groupBy(keyOf: fn (): string => $text),
    );
    assertType('Catenary\\Option<int>', $vec->reduce(reducer: fn (int $total, int $n): int => $total + $n));
    assertType(
        'Catenary\\Option<int|non-empty-string>',
        $vec->reduce(reducer: fn (int|string $joined, int $n): string => $joined . $n),
    );
    assertType('Catenary\\Option<int>', $vec->minBy(keyOf: fn (int $n): int => -$n));
    assertType('Catenary\\Option<int>', $vec->maxBy(keyOf: fn (int $n): string => $text));
    assertType('Catenary\\Option<never>', Vec::empty()->minBy(keyOf: fn (): float => 1.5));
    assertType('Catenary\\Vec<int>', $vec->sortedBy(keyOf: fn (int $n): float => $n / 2));
    assertType('Catenary\\Vec<int>', $vec->reversed());
    assertType('Catenary\\Vec<array{int, string}>', $vec->zip(other: $strings));
    assertType('Catenary\\Vec<array{int, int}>', $vec->zip(other: $vec));
    assertType('Catenary\\Vec<int>', $vec->takeWhile(predicate: fn (int $n): bool => $n > 0));
    assertType('Catenary\\Vec<int>', $vec->dropWhile(predicate: fn (int $n): bool => $n > 0));
    assertType('Catenary\\Vec<int>', $vec->unique());
    assertType('list<int>', $vec->jsonSerialize());

    $option = Option::fromNullable(value: $nullable);
    assertType('string|null', $option->getOrNull());
    assertType('null', Option::none()->getOrNull());
    assertType('int|string', Option::some(value: $number)->getOrDefault(default: $text));
    assertType('string', Option::none()->getOrDefault(default: $text));
    assertType('string|null', $option->getOrDefault(default: null));
    assertType(
        'Catenary\\Option<int|string>',
        Option::some(value: $number)->orElse(alternative: fn (): Option => Option::some(value: $text)),
    );
    assertType(
        'Catenary\\Option<string>',
        Option::none()->orElse(alternative: fn (): Option => Option::fromNullable(value: $nullable)),
    );
    assertType(
        'Catenary\\Option<int>',
        Option::some(value: $number)->orElse(alternative: fn (): Option => Option::none()),
    );
    assertType('string|null', $option->jsonSerialize());

    assertType('Catenary\\Dict<string, int>', Dict::fromArray(array: $byName));
    assertType('Catenary\\Dict<int, string>', Dict::fromArray(array: $byId));
    assertType('Catenary\\Dict<never, never>', Dict::fromArray(array: []));
    assertType('Catenary\\Dict<int<0, max>, string>', Dict::fromArray(array: $strings));
    assertType('array<string, int>', Dict::fromArray(array: $byName)->toArray());
    assertType('stdClass', Dict::fromArray(array: $byName)->jsonSerialize());

    $stream = Stream::fromFactory(factory: fn (): array => $numbers);
    assertType('Catenary\\Option<int>', $stream->find(predicate: fn (int $n): bool => $n > 0));
    assertType('Catenary\\Stream<int>', $stream->takeWhile(predicate: fn (int $n): bool => $n > 0));
    assertType('Catenary\\Stream<int>', $stream->dropWhile(predicate: fn (int $n): bool => $n > 0));
    assertType('Catenary\\Stream<Catenary\\Vec<int>>', $stream->chunk(size: 2));
    assertType(
        'Catenary\\Vec<Catenary\\Vec<decimal-int-string>>',
        $stream->map(mapper: fn (int $n): string => (string) $n)->chunk(size: 2)->toVec(),
    );
}
