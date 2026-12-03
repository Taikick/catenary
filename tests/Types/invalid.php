<?php

declare(strict_types=1);

namespace Catenary\Tests\Types;

use Catenary\Dict;
use Catenary\Option;
use Catenary\Stream;
use Catenary\Vec;

/**
 * Intentionally violates contracts; both analyzers must reject every marked line.
 * 意図的に契約へ違反し、両解析器が印を付けた各行を拒否することを検証します。
 *
 * @return void
 */
function rejectedPrograms(): void
{
    Vec::of(1)->map(static fn (string $value): string => $value); // @expect-type-error
    Vec::of(1)->find(static fn (string $value): bool => $value !== ''); // @expect-type-error
    Vec::of(1)->any(static fn (string $value): bool => $value !== ''); // @expect-type-error
    Vec::of(1)->every(static fn (string $value): bool => $value !== ''); // @expect-type-error
    Vec::of(1)->find(static fn (int $value): int => $value); // @expect-type-error
    Vec::of(1)->any(static fn (int $value): int => $value); // @expect-type-error
    Vec::of(1)->every(static fn (int $value): int => $value); // @expect-type-error
    Option::some(value: 1)->flatMap(static fn (int $value): int => $value); // @expect-type-error
    Dict::empty()->with(1.5, 'value'); // @expect-type-error
    $dict = Dict::fromPairs(pairs: [['id', 1]]);
    $dict->filter(predicate: static fn (string $value): bool => $value !== ''); // @expect-type-error
    $dict->filter(predicate: static fn (int $value, int $key): bool => $value > $key); // @expect-type-error
    $dict->filter(predicate: static fn (int $value): int => $value); // @expect-type-error
    $dict->find(predicate: static fn (string $value): bool => $value !== ''); // @expect-type-error
    $dict->find(predicate: static fn (int $value, int $key): bool => $value > $key); // @expect-type-error
    $dict->find(predicate: static fn (int $value): int => $value); // @expect-type-error
    $dict->any(predicate: static fn (string $value): bool => $value !== ''); // @expect-type-error
    $dict->any(predicate: static fn (int $value, int $key): bool => $value > $key); // @expect-type-error
    $dict->any(predicate: static fn (int $value): int => $value); // @expect-type-error
    $dict->every(predicate: static fn (string $value): bool => $value !== ''); // @expect-type-error
    $dict->every(predicate: static fn (int $value, int $key): bool => $value > $key); // @expect-type-error
    $dict->every(predicate: static fn (int $value): int => $value); // @expect-type-error
    $wrongValueReducer = static fn (int $total, string $value): int => $total + strlen($value);
    $wrongKeyReducer = static fn (int $total, int $value, int $key): int => $total + $value + $key;
    $nonNullReducer = static fn (int $total, int $value): int => $total + $value;
    $dict->fold(initial: 0, reducer: $wrongValueReducer); // @expect-type-error
    $dict->fold(initial: 0, reducer: $wrongKeyReducer); // @expect-type-error
    $dict->fold(initial: null, reducer: $nonNullReducer); // @expect-type-error
    $dict->merge(other: [['next', 2]]); // @expect-type-error
    $dict->groupBy(keyOf: static fn (string $value): string => $value); // @expect-type-error
    $dict->groupBy(keyOf: static fn (int $value, int $key): int => $key); // @expect-type-error
    $dict->groupBy(keyOf: static fn (int $value): float => $value / 2); // @expect-type-error
    $dict->partition(predicate: static fn (string $value): bool => $value !== ''); // @expect-type-error
    $dict->partition(predicate: static fn (int $value): int => $value); // @expect-type-error
    $dict->flatMap(mapper: static fn (string $value): array => [[$value, $value]]); // @expect-type-error
    $dict->flatMap(mapper: static fn (int $value): array => [[1.5, $value]]); // @expect-type-error
    $dict->flatMap(mapper: static fn (int $value): int => $value); // @expect-type-error
    $dict->count(predicate: static fn (string $value): bool => $value !== ''); // @expect-type-error
    $dict->count(predicate: static fn (int $value, int $key): bool => $value === $key); // @expect-type-error
    $dict->count(predicate: static fn (int $value): int => $value); // @expect-type-error
    $dict->mkString(formatter: static fn (string $value): string => $value); // @expect-type-error
    $dict->mkString(formatter: static fn (int $value): int => $value); // @expect-type-error
    echo $dict->getOrDefault(key: 1.5, default: 0); // @expect-type-error
    $stream = Stream::fromFactory(static fn (): array => [1]);
    $stream->filter(static fn (int $n): string => (string) $n); // @expect-type-error
    echo (int) Vec::of(1)->at('first')->isSome(); // @expect-type-error
    Vec::of(1)->count(predicate: static fn (string $value): bool => $value !== ''); // @expect-type-error
    Vec::of(1)->count(predicate: static fn (int $value): int => $value); // @expect-type-error
    Vec::of(1)->mkString(formatter: static fn (string $value): string => $value); // @expect-type-error
    Vec::of(1)->mkString(formatter: static fn (int $value): int => $value); // @expect-type-error
    Vec::of(1)->groupBy(keyOf: static fn (string $value): string => $value); // @expect-type-error
    Vec::of(1)->groupBy(keyOf: static fn (int $value): float => $value / 2); // @expect-type-error
    $wrongAccumulator = static fn (string $joined, string $value): string => $joined . $value;
    Vec::of(1)->reduce(reducer: $wrongAccumulator); // @expect-type-error
    Vec::of(1)->minBy(keyOf: static fn (string $value): int => strlen($value)); // @expect-type-error
    Vec::of(1)->minBy(keyOf: static fn (int $value): bool => $value > 0); // @expect-type-error
    Vec::of(1)->maxBy(keyOf: static fn (int $value): array => [$value]); // @expect-type-error
    Vec::of(1)->sortedBy(keyOf: static fn (string $value): string => $value); // @expect-type-error
    Vec::of(1)->sortedBy(keyOf: static fn (int $value): ?int => null); // @expect-type-error
    Vec::of(1)->zip(other: 5); // @expect-type-error
    Vec::of(1)->takeWhile(predicate: static fn (string $value): bool => $value !== ''); // @expect-type-error
    Vec::of(1)->dropWhile(predicate: static fn (int $value): int => $value); // @expect-type-error
    Option::some(value: 1)->orElse(alternative: static fn (): int => 2); // @expect-type-error
    Dict::fromArray(array: 'text'); // @expect-type-error
    $stream->find(predicate: static fn (string $value): bool => $value !== ''); // @expect-type-error
    $stream->takeWhile(predicate: static fn (int $n): int => $n); // @expect-type-error
    $stream->dropWhile(predicate: static fn (string $value): bool => $value !== ''); // @expect-type-error
    $stream->chunk(size: 'two'); // @expect-type-error
}
