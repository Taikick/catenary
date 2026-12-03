<?php

declare(strict_types=1);

namespace Catenary\Tests\Unit;

use Catenary\Tests\Unit\Support\KeylessIterator;
use Generator;
use Iterator;
use LogicException;
use PHPUnit\Framework\TestCase;
use stdClass;
use Catenary\Dict;
use Catenary\Option;
use Catenary\Stream;
use Catenary\Vec;

/**
 * Exercises ownership, failure propagation and deterministic reference properties.
 * 所有・例外伝播・決定的な参照実装との性質を検証します。
 */
final class BoundaryTest extends TestCase
{
    /**
     * Isolates array structure while deliberately sharing mutable object elements.
     * 配列構造を分離しつつ、変更可能な要素オブジェクトは意図的に共有します。
     *
     * @return void
     */
    public function testShallowImmutability(): void
    {
        $object = new stdClass();
        $object->value = 1;
        $input = [$object, 2];
        $vec = Vec::fromIterable($input);
        $input[] = 3;
        $output = $vec->toList();
        $output[] = 4;
        self::assertSame([$object, 2], $vec->toList());
        $object->value = 9;
        self::assertSame($object, $vec->first()->getOrThrow());
        self::assertSame(9, $vec->first()->getOrThrow()->value);
    }

    /**
     * Keeps first-level values independent from references in input arrays.
     * 入力配列内の参照から第一階層の値を分離して保持します。
     *
     * @return void
     */
    public function testInputReferencesAreDetached(): void
    {
        $value = 1;
        $key = 'original';
        $vec = Vec::fromIterable([&$value]);
        $dict = Dict::fromPairs([[&$key, &$value]]);
        $joined = Vec::of(0)->concat(items: [&$value]);
        $zipped = Vec::of(0)->zip(other: [&$value]);
        $flattened = Vec::of(0)->flatMap(mapper: function () use (&$value): array {
            return [&$value];
        });
        $value = 2;
        $key = 'changed';
        self::assertSame([1], $vec->toList());
        self::assertSame([['original', 1]], $dict->toPairs());
        self::assertSame([0, 1], $joined->toList());
        self::assertSame([[0, 1]], $zipped->toList());
        self::assertSame([1], $flattened->toList());
    }

    /**
     * Reads iterables for their values only: no operation asks an iterator for its keys.
     * iterableからは値だけを読みます。どの操作も、イテレータにキーを要求しません。
     *
     * @return void
     */
    public function testIterablesAreReadForTheirValuesOnly(): void
    {
        // GIVEN: Iterators that fail when anything asks for a key / キーを要求されると失敗するイテレータです。
        $values = [1, 2, 3];
        $pairs = [['a', 1], ['b', 2]];
        $children = static fn (int $n): Iterator => new KeylessIterator([$n, -$n]);

        // WHEN / THEN: Eager operations collect the values / 即時の操作は値を収集します。
        self::assertSame($values, Vec::fromIterable(items: new KeylessIterator($values))->toList());
        self::assertSame([0, 1, 2, 3], Vec::of(0)->concat(items: new KeylessIterator($values))->toList());
        self::assertSame([[0, 1], [1, 2]], Vec::of(0, 1)->zip(other: new KeylessIterator($values))->toList());
        self::assertSame([1, -1, 2, -2], Vec::of(1, 2)->flatMap(mapper: $children)->toList());
        self::assertSame($pairs, Dict::fromPairs(pairs: new KeylessIterator($pairs))->toPairs());
        self::assertSame(
            [['a', 1], ['b', 2]],
            Dict::fromPairs(pairs: [['x', 1]])
                ->flatMap(mapper: fn (): Iterator => new KeylessIterator($pairs))->toPairs(),
        );

        // Every lazy stage and terminal operation does the same / 遅延処理の各段と終端操作も同じです。
        $stream = Stream::fromFactory(factory: fn (): Iterator => new KeylessIterator($values));
        self::assertSame($values, iterator_to_array($stream));
        self::assertSame([1, -1, 2, -2, 3, -3], $stream->flatMap(mapper: $children)->toVec()->toList());
        self::assertSame(
            [[40, -40]],
            $stream
                ->map(mapper: fn (int $n): int => $n * 10)
                ->filter(predicate: fn (int $n): bool => $n > 0)
                ->filterMap(mapper: fn (int $n): Option => Option::some(value: $n + 10))
                ->flatMap(mapper: $children)
                ->drop(count: 1)
                ->dropWhile(predicate: fn (int $n): bool => $n < 0)
                ->takeWhile(predicate: fn (int $n): bool => $n !== 0)
                ->take(count: 5)
                ->chunk(size: 2)
                ->map(mapper: fn (Vec $chunk): array => $chunk->toList())
                ->drop(count: 1)
                ->toVec()->toList(),
        );
        self::assertSame(1, $stream->first()->getOrThrow());
        self::assertSame(2, $stream->find(predicate: fn (int $n): bool => $n === 2)->getOrThrow());
        self::assertTrue($stream->any(predicate: fn (int $n): bool => $n === 3));
        self::assertTrue($stream->every(predicate: fn (int $n): bool => $n > 0));
        self::assertFalse($stream->isEmpty());
        self::assertSame(6, $stream->fold(initial: 0, reducer: fn (int $sum, int $n): int => $sum + $n));

        // Keys that repeat, or that no array could hold, matter just as little / 重複するキーや配列に持てないキーも同じく無関係です。
        $oddKeys = static function (): Generator {
            yield new stdClass() => 1;
            yield 'same' => 2;
            yield 'same' => 3;
        };
        self::assertSame($values, Vec::fromIterable(items: $oddKeys())->toList());
        self::assertSame($values, iterator_to_array(Stream::fromFactory(factory: $oddKeys)));
        self::assertSame(
            [1, 2, 3, 1, 2, 3],
            iterator_to_array(Stream::fromFactory(factory: fn (): array => [0, 0])->flatMap(mapper: $oddKeys)),
        );
    }

    /**
     * Enforces the scalar types a callback declares instead of converting values to fit them.
     * コールバックが宣言したスカラー型に合わせて値を変換せず、型を厳密に検査します。
     *
     * @return void
     */
    public function testCallbackParameterTypesAreEnforcedStrictly(): void
    {
        // GIVEN: Numeric strings and callbacks that declare an integer parameter / 数値文字列と、整数の引数を宣言した処理です。
        $texts = Vec::of('5', '6');
        $typed = static fn (int $number): int => $number + 1;
        $accepts = static fn (int $number): bool => $number > 0;
        $operations = [
            'Vec::map' => static fn (): Vec => $texts->map(mapper: $typed),
            'Vec::filter' => static fn (): Vec => $texts->filter(predicate: $accepts),
            'Vec::fold' => static fn (): int => $texts->fold(
                initial: 0,
                reducer: static fn (int $sum, int $number): int => $sum + $number,
            ),
            'Vec::mkString' => static fn (): string => $texts->mkString(
                formatter: static fn (int $number): string => (string) $number,
            ),
            'Vec::count' => static fn (): int => $texts->count(predicate: $accepts),
            'Dict::mapValues' => static fn (): Dict => Dict::fromPairs(pairs: [['a', '5']])->mapValues(mapper: $typed),
            'Dict::filter' => static fn (): Dict => Dict::fromPairs(pairs: [['a', '5']])->filter(predicate: $accepts),
            'Stream::map' => static fn (): Vec => $texts->stream()->map(mapper: $typed)->toVec(),
            'Option::map' => static fn (): Option => Option::some(value: '5')->map(mapper: $typed),
        ];
        foreach ($operations as $name => $operation) {
            // WHEN / THEN: '5' is not turned into 5 behind the caller's back / '5'を黙って5へ変換しません。
            try {
                $operation();
                self::fail($name . ' converted a string to satisfy an integer parameter.');
            } catch (\TypeError) {
                self::addToAssertionCount(1);
            }
        }
    }

    /**
     * Preserves exception identity at eager and lazy callback boundaries.
     * 即時・遅延コールバックの境界で例外の同一性を保持することを検証します。
     *
     * @return void
     */
    public function testExceptionsPropagateUnchanged(): void
    {
        $failure = new LogicException('Expected failure');
        $throw = fn () => throw $failure;
        foreach (
            [
            fn () => Option::some(value: 1)->map($throw),
            fn () => Vec::of(1)->map($throw),
            fn () => Dict::fromPairs([['a', 1]])->mapValues($throw),
            fn () => Stream::fromFactory($throw)->toVec(),
            fn () => Vec::of(1)->stream()->fold(0, $throw),
            ] as $operation
        ) {
            try {
                $operation();
                self::fail('The exception was swallowed.');
            } catch (LogicException $error) {
                self::assertSame($failure, $error);
            }
        }
        self::assertSame(1, Option::some(value: 1)->getOrThrow($throw));
    }

    /**
     * Collects generator values once, preserving duplicate source keys as values.
     * ジェネレータを一度だけ収集し、入力キーが重複してもすべての値を保持します。
     *
     * @return void
     */
    public function testGeneratorCollectionAndEmptyFolds(): void
    {
        $source = static function (): Generator {
            yield 'same' => 1;
            yield 'same' => 2;
        };
        self::assertSame([1, 2], Vec::fromIterable($source())->toList());
        self::assertSame([1, 2], Stream::fromFactory($source)->toVec()->toList());
        self::assertSame([], Vec::empty()->fold([], fn () => self::fail('Unexpected reduction')));
        self::assertSame([], Vec::empty()->stream()->fold([], fn () => self::fail('Unexpected reduction')));
        self::assertSame([], Dict::fromPairs([])->toPairs());
        self::assertSame([1], Vec::of(first: 1)->toList());
    }

    /**
     * Checks strict deduplication, partitions and eager/lazy equivalence on many inputs.
     * 複数の入力で厳密な重複排除・分割・即時遅延処理の同等性を検証します。
     *
     * @return void
     */
    public function testReferenceProperties(): void
    {
        $pool = [0, '0', 1, '1', -1, '-1', '', '01', 'i:1', "\0"];
        foreach (range(0, 60) as $length) {
            $values = [];
            for ($i = 0; $i < $length; ++$i) {
                $values[] = $pool[($i * 7 + $length * 3) % count($pool)];
            }
            $expected = [];
            foreach ($values as $value) {
                if (!in_array($value, $expected, true)) {
                    $expected[] = $value;
                }
            }
            $vec = Vec::fromIterable($values);
            self::assertSame($expected, $vec->uniqueBy(fn (int|string $v): int|string => $v)->toList());
            [$ints, $strings] = $vec->partition('is_int');
            self::assertSame(array_values(array_filter($values, 'is_int')), $ints->toList());
            self::assertSame(array_values(array_filter($values, 'is_string')), $strings->toList());
            self::assertSame(
                $vec->filter('is_string')->map('strlen')->drop(1)->take(4)->toList(),
                $vec->stream()->filter('is_string')->map('strlen')->drop(1)->take(4)->toVec()->toList(),
            );
        }
    }

    /**
     * Keeps equal elements in their original order during sorting.
     * ソート時に比較結果が等しい要素の元の順序を保持します。
     *
     * @return void
     */
    public function testStableSorting(): void
    {
        $values = [[2, 'first'], [1, 'middle'], [2, 'last']];
        $sorted = Vec::fromIterable($values)->sorted(fn (array $a, array $b): int => $a[0] <=> $b[0]);
        self::assertSame([[1, 'middle'], [2, 'first'], [2, 'last']], $sorted->toList());
    }
}
