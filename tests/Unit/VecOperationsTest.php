<?php

declare(strict_types=1);

namespace Catenary\Tests\Unit;

use Catenary\Dict;
use Catenary\Vec;
use Generator;
use InvalidArgumentException;
use LogicException;
use PHPUnit\Framework\TestCase;
use stdClass;
use TypeError;

/**
 * Verifies list aggregation, grouping, ordering and pairing with explicit evaluation counts.
 * リストの集計・分類・並べ替え・組合せを、評価回数を明示して検証します。
 */
final class VecOperationsTest extends TestCase
{
    /**
     * Counts every predicate match while the argument-free count stays the list size.
     * 述語に合致した全件を数え、引数なしの件数取得は従来どおりリストの大きさを返します。
     *
     * @return void
     */
    public function testPredicateCountVisitsEveryValueAndPlainCountRemainsCompatible(): void
    {
        // GIVEN: Null and false-like values reach the predicate unchanged / nullと偽相当の値をそのまま述語へ渡します。
        $values = Vec::of(null, 0, '', null, 'x');
        $visited = [];

        // WHEN: Count the nulls without stopping early / 短絡せずnullを数えます。
        $nulls = $values->count(predicate: function (mixed $value) use (&$visited): bool {
            $visited[] = $value;
            return $value === null;
        });

        // THEN: Every value was tested once in order / 全ての値を順番に一回ずつ判定します。
        self::assertSame(2, $nulls);
        self::assertSame([null, 0, '', null, 'x'], $visited);
        self::assertSame(5, $values->count());
        self::assertSame(5, count($values));
        self::assertSame(5, $values->count(predicate: null));
        self::assertSame(0, $values->count(predicate: fn (): bool => false));
    }

    /**
     * Finds a value by strict identity without converting types.
     * 型を変換せず、厳密な同一性で値の有無を調べます。
     *
     * @return void
     */
    public function testContainsUsesStrictIdentity(): void
    {
        // GIVEN: Look-alike scalars and one shared object / 表記の似たスカラーと共有オブジェクトです。
        $object = new stdClass();
        $values = Vec::of(1, '2', null, 0.5, $object);

        // WHEN / THEN: Only the exact type and identity match / 型と同一性が一致する場合だけ見つかります。
        self::assertTrue($values->contains(value: 1));
        self::assertFalse($values->contains(value: '1'));
        self::assertFalse($values->contains(value: 1.0));
        self::assertTrue($values->contains(value: '2'));
        self::assertFalse($values->contains(value: 2));
        self::assertTrue($values->contains(value: null));
        self::assertFalse($values->contains(value: false));
        self::assertFalse($values->contains(value: 0));
        self::assertTrue($values->contains(value: $object));
        self::assertFalse($values->contains(value: new stdClass()));
        self::assertFalse(Vec::empty()->contains(value: null));
    }

    /**
     * Sums native numbers in order, preserving empty zero, overflow and floating-point behavior.
     * ネイティブ数値を順番に加算し、空のゼロ・桁あふれ・浮動小数点の動作を保持します。
     *
     * @return void
     */
    public function testSumSupportsIntegersFloatsOverflowAndNativeNonFiniteValues(): void
    {
        self::assertSame(0, Vec::empty()->sum());
        self::assertSame(6, Vec::of(3, 4, -1)->sum());
        self::assertSame(2.5, Vec::of(1, 2.5, -1)->sum());
        self::assertSame(0.0, Vec::of(0.0)->sum());
        self::assertSame(PHP_INT_MAX + 1, Vec::of(PHP_INT_MAX, 1)->sum());
        self::assertSame(INF, Vec::of(INF)->sum());
        self::assertTrue(is_nan(Vec::of(NAN)->sum()));
        self::assertSame(1.0, Vec::of(1.0e16, -1.0e16, 1.0)->sum());
    }

    /**
     * Rejects every nonnumeric value instead of coercing strings, booleans or null.
     * 文字列・真偽値・null等を暗黙変換せず、数値以外を拒否します。
     *
     * @return void
     */
    public function testSumRejectsNonnumericValuesWithoutChangingItsSource(): void
    {
        foreach (['2', '2.5', 'text', true, false, null, [], new stdClass()] as $value) {
            $values = Vec::of(1, $value);
            try {
                $values->sum();
                self::fail('Nonnumeric values must not be coerced into a total.');
            } catch (TypeError) {
                self::assertSame([1, $value], $values->toList());
            }
        }
    }

    /**
     * Formats each value once in order and joins with explicit separators and delimiters.
     * 各値を順番に一回整形し、明示した区切りと囲みで結合します。
     *
     * @return void
     */
    public function testMkStringUsesExplicitFormattingAndPreservesAllText(): void
    {
        // GIVEN: Null and empty text need caller-defined rendering / nullと空文字を呼出し側の指定で整形します。
        $values = Vec::of(null, '日本語', '');
        $visited = [];

        // WHEN: Render with separator and wrappers / 区切りと囲みを指定して整形します。
        $text = $values->mkString(
            formatter: function (?string $value) use (&$visited): string {
                $visited[] = $value;
                return $value ?? '<null>';
            },
            separator: ' | ',
            prefix: '[',
            suffix: ']',
        );

        // THEN: Nothing is skipped and separators only sit between entries / 省略せず、区切りは項目間だけに入ります。
        self::assertSame('[<null> | 日本語 | ]', $text);
        self::assertSame([null, '日本語', ''], $visited);
        self::assertSame('ab', Vec::of('a', 'b')->mkString(formatter: fn (string $value): string => $value));
        self::assertSame('<only>', Vec::of('only')->mkString(
            formatter: fn (string $value): string => $value,
            separator: ',',
            prefix: '<',
            suffix: '>',
        ));
    }

    /**
     * Groups values under strictly typed keys in first-seen group order, keeping member order.
     * 型を区別したキーで値を分類し、グループの初出順と各グループ内の順序を保持します。
     *
     * @return void
     */
    public function testGroupByKeepsFirstSeenGroupsStrictKeysAndMemberOrder(): void
    {
        // GIVEN: Integer and string classifications that look alike / 表記の似た整数と文字列の分類キーです。
        $values = Vec::of(1, '1', 2, 11, '21', null);
        $visited = [];

        // WHEN: Classify each value once / 各値を一回ずつ分類します。
        $groups = $values->groupBy(keyOf: function (int|string|null $value) use (&$visited): int|string {
            $visited[] = $value;
            return match (true) {
                $value === null => '',
                is_int($value) => $value % 10,
                default => (string) ((int) $value % 10),
            };
        });

        // THEN: Integer 1 and string '1' are separate groups of Vec / 整数1と文字列'1'は別グループのVecです。
        self::assertInstanceOf(Dict::class, $groups);
        self::assertSame([1, '1', 2, ''], $groups->keys()->toList());
        self::assertSame([1, 11], $groups->get(key: 1)->getOrThrow()->toList());
        self::assertSame(['1', '21'], $groups->get(key: '1')->getOrThrow()->toList());
        self::assertSame([2], $groups->get(key: 2)->getOrThrow()->toList());
        self::assertSame([null], $groups->get(key: '')->getOrThrow()->toList());
        self::assertSame([1, '1', 2, 11, '21', null], $visited);
        self::assertSame([1, '1', 2, 11, '21', null], $values->toList());
        self::assertSame(4, $groups->count());
    }

    /**
     * Combines values from the first one without an initial value and reports an empty list as None.
     * 初期値なしで先頭の値から順に結合し、空リストはNoneとして返します。
     *
     * @return void
     */
    public function testReduceStartsFromTheFirstValueAndDistinguishesEmptyFromNull(): void
    {
        // GIVEN: A reducer that records its arguments / 引数を記録する集約処理です。
        $visited = [];
        $reducer = function (int $accumulator, int $value) use (&$visited): int {
            $visited[] = [$accumulator, $value];
            return $accumulator * 10 + $value;
        };
        $fail = fn () => throw new LogicException('The reducer must not run.');

        // WHEN / THEN: Left-to-right combination; one value needs no call; empty is None / 左から結合します。
        self::assertSame(123, Vec::of(1, 2, 3)->reduce(reducer: $reducer)->getOrThrow());
        self::assertSame([[1, 2], [12, 3]], $visited);
        self::assertSame('only', Vec::of('only')->reduce(reducer: $fail)->getOrThrow());
        self::assertTrue(Vec::empty()->reduce(reducer: $fail)->isNone());
        $nulls = Vec::of(null, null)->reduce(reducer: fn (mixed $accumulator, mixed $value): mixed => $accumulator);
        self::assertTrue($nulls->isSome());
        self::assertNull($nulls->getOrThrow());
        self::assertSame('1:2', Vec::of(1, 2)->reduce(
            reducer: fn (int|string $accumulator, int $value): string => $accumulator . ':' . $value,
        )->getOrThrow());
    }

    /**
     * Returns the first value with the smallest or largest key, computing each key once.
     * 各キーを一回だけ計算し、最小・最大のキーを持つ最初の値を返します。
     *
     * @return void
     */
    public function testMinByAndMaxByReturnTheFirstExtremeAndCallKeyOfOncePerValue(): void
    {
        // GIVEN: Ties at both the minimum and the maximum / 最小・最大の両方に同点があります。
        $items = Vec::of(['b', 2], ['a', 1], ['c', 1], ['d', 3], ['e', 3]);
        $calls = 0;
        $rank = function (array $item) use (&$calls): int {
            ++$calls;
            return $item[1];
        };

        // WHEN / THEN: The earlier of equal keys wins / 同点では先に現れた値を返します。
        self::assertSame(['a', 1], $items->minBy(keyOf: $rank)->getOrThrow());
        self::assertSame(5, $calls);
        self::assertSame(['d', 3], $items->maxBy(keyOf: $rank)->getOrThrow());
        self::assertSame(10, $calls);
        $words = Vec::of('pear', 'Apple', 'fig', 'apple');
        self::assertSame('Apple', $words->minBy(keyOf: fn (string $word): string => $word)->getOrThrow());
        self::assertSame('pear', $words->maxBy(keyOf: fn (string $word): string => $word)->getOrThrow());
        $numbers = Vec::of(2, 1.5, -INF, 3, INF);
        self::assertSame(-INF, $numbers->minBy(keyOf: fn (int|float $number): int|float => $number)->getOrThrow());
        self::assertSame(INF, $numbers->maxBy(keyOf: fn (int|float $number): int|float => $number)->getOrThrow());
        self::assertSame('10', Vec::of('9', '10')->minBy(keyOf: fn (string $text): string => $text)->getOrThrow());
        self::assertSame('9', Vec::of('9', '10')->minBy(keyOf: fn (string $text): int => (int) $text)->getOrThrow());
        $onlyNull = Vec::of(null)->minBy(keyOf: fn (): int => 0);
        self::assertTrue($onlyNull->isSome());
        self::assertNull($onlyNull->getOrThrow());
        self::assertTrue(Vec::of(null)->maxBy(keyOf: fn (): string => '')->isSome());
    }

    /**
     * Sorts by keys computed once, numerically for numbers and bytewise for strings, keeping ties stable.
     * 一回だけ計算したキーで並べ替えます。数値は数値順、文字列はバイト順で、同点は元の順序を保ちます。
     *
     * @return void
     */
    public function testSortedByOrdersNumbersNumericallyAndStringsBytewiseStably(): void
    {
        // GIVEN: Equal ages in a known original order / 同じ年齢を既知の順序で持つ入力です。
        $people = Vec::of(['b', 30], ['a', 25], ['c', 30], ['d', 25]);
        $calls = [];

        // WHEN: Sort by age / 年齢で並べ替えます。
        $sorted = $people->sortedBy(keyOf: function (array $person) use (&$calls): int {
            $calls[] = $person[0];
            return $person[1];
        });

        // THEN: Equal keys keep source order and keyOf ran once per value in order / 同点は元の順序で、キー計算は一回ずつです。
        self::assertSame([['a', 25], ['d', 25], ['b', 30], ['c', 30]], $sorted->toList());
        self::assertSame(['b', 'a', 'c', 'd'], $calls);
        self::assertSame([['b', 30], ['a', 25], ['c', 30], ['d', 25]], $people->toList());
        self::assertSame(
            ['10', '9', 'B', 'a', 'a2', 'b'],
            Vec::of('b', 'a', 'B', '10', '9', 'a2')->sortedBy(keyOf: fn (string $text): string => $text)->toList(),
        );
        self::assertSame(
            ['9', '10'],
            Vec::of('10', '9')->sortedBy(keyOf: fn (string $text): int => (int) $text)->toList(),
        );
        self::assertSame(
            [-1, 2, 9.5, 10],
            Vec::of(10, 9.5, -1, 2)->sortedBy(keyOf: fn (int|float $number): int|float => $number)->toList(),
        );
        self::assertSame(
            [PHP_INT_MAX - 2, PHP_INT_MAX - 1, PHP_INT_MAX],
            Vec::of(PHP_INT_MAX, PHP_INT_MAX - 2, PHP_INT_MAX - 1)->sortedBy(keyOf: fn (int $number): int => $number)
                ->toList(),
        );
        self::assertSame(
            ['1e3', '1000'],
            Vec::of('1e3', '1000')->sortedBy(keyOf: fn (string $text): string => 'same')->toList(),
        );
        self::assertSame(
            ['1000', '1e3'],
            Vec::of('1e3', '1000')->sortedBy(keyOf: fn (string $text): string => $text)->toList(),
        );
    }

    /**
     * Rejects ordering keys that mix numbers with strings, have another type, or are NAN.
     * 数値と文字列が混在するキー、他の型のキー、NANのキーを拒否します。
     *
     * @return void
     */
    public function testOrderingRejectsMixedUnsupportedAndNanKeys(): void
    {
        $operations = [
            'sortedBy' => static fn (Vec $values, callable $keyOf): mixed => $values->sortedBy(keyOf: $keyOf),
            'minBy' => static fn (Vec $values, callable $keyOf): mixed => $values->minBy(keyOf: $keyOf),
            'maxBy' => static fn (Vec $values, callable $keyOf): mixed => $values->maxBy(keyOf: $keyOf),
        ];
        foreach ($operations as $name => $operation) {
            // GIVEN / WHEN / THEN: Numbers and strings have no shared order / 数値と文字列に共通の順序はありません。
            foreach ([[1, 'a'], ['a', 1], [1.5, '2'], ['2', 3]] as $mixed) {
                try {
                    $operation(Vec::fromIterable(items: $mixed), static fn (mixed $value): mixed => $value);
                    self::fail($name . ' accepted mixed ordering keys.');
                } catch (TypeError) {
                    self::addToAssertionCount(1);
                }
            }
            foreach ([null, true, [], new stdClass()] as $unsupported) {
                try {
                    $operation(Vec::of(1, 2), static fn (): mixed => $unsupported);
                    self::fail($name . ' accepted an unsupported ordering key.');
                } catch (TypeError) {
                    self::addToAssertionCount(1);
                }
            }
            try {
                $operation(Vec::of(1, 2), static fn (int $value): float => $value === 2 ? NAN : 1.0);
                self::fail($name . ' accepted NAN as an ordering key.');
            } catch (InvalidArgumentException) {
                self::addToAssertionCount(1);
            }
        }
    }

    /**
     * Returns the values in opposite order without changing the source.
     * 元のリストを変更せず、逆順の値を返します。
     *
     * @return void
     */
    public function testReversedReturnsAReindexedCopy(): void
    {
        $values = Vec::of('a', null, 'c');
        $reversed = $values->reversed();
        self::assertSame(['c', null, 'a'], $reversed->toList());
        self::assertSame([0, 1, 2], array_keys($reversed->toList()));
        self::assertSame(['a', null, 'c'], $values->toList());
        self::assertSame([], Vec::empty()->reversed()->toList());
        self::assertSame($values->toList(), $reversed->reversed()->toList());
    }

    /**
     * Pairs values by position up to the shorter input and reads nothing beyond it.
     * 短い方の長さまで位置ごとに組にし、それより先を読みません。
     *
     * @return void
     */
    public function testZipPairsUpToTheShorterInputWithoutReadingFurther(): void
    {
        // GIVEN: A generator that fails if a third value is requested / 三つ目を要求すると失敗するジェネレータです。
        $numbers = Vec::of(1, 2);
        $letters = (static function (): Generator {
            yield 'x' => 'a';
            yield 'x' => null;
            throw new LogicException('Read too far');
        })();

        // WHEN / THEN: Keys of the other input are discarded and null survives / 相手のキーを捨て、nullを保持します。
        self::assertSame([[1, 'a'], [2, null]], $numbers->zip(other: $letters)->toList());
        self::assertSame([[1, 'a']], Vec::of(1, 2, 3)->zip(other: ['only' => 'a'])->toList());
        self::assertSame([[1, 3], [2, 4]], $numbers->zip(other: Vec::of(3, 4, 5))->toList());
        self::assertSame(
            [[1, ['k', 'v']]],
            $numbers->zip(other: Dict::fromPairs(pairs: [['k', 'v']]))->toList(),
        );
        self::assertSame([], $numbers->zip(other: [])->toList());
        $unopened = (static function (): Generator {
            throw new LogicException('An empty list must not open the other input.');
            yield 1;
        })();
        self::assertSame([], Vec::empty()->zip(other: $unopened)->toList());
        self::assertSame([1, 2], $numbers->toList());
    }

    /**
     * Keeps or skips the leading run of accepted values, testing nothing after the first rejection.
     * 先頭から合致が続く範囲を残す・読み飛ばす操作で、最初の不一致より後を判定しません。
     *
     * @return void
     */
    public function testTakeWhileAndDropWhileStopTestingAtTheFirstRejection(): void
    {
        // GIVEN: A later value would match again / 後続に再び合致する値があります。
        $values = Vec::of(1, 2, 5, 1, null);
        $taken = $dropped = [];

        // WHEN: Split at the first value that is not below three / 3未満でない最初の値で区切ります。
        $head = $values->takeWhile(predicate: function (?int $value) use (&$taken): bool {
            $taken[] = $value;
            return $value !== null && $value < 3;
        });
        $tail = $values->dropWhile(predicate: function (?int $value) use (&$dropped): bool {
            $dropped[] = $value;
            return $value !== null && $value < 3;
        });

        // THEN: Both tested exactly the first three values / どちらも先頭の三つだけを判定します。
        self::assertSame([1, 2], $head->toList());
        self::assertSame([5, 1, null], $tail->toList());
        self::assertSame([1, 2, 5], $taken);
        self::assertSame([1, 2, 5], $dropped);
        self::assertSame([1, 2, 5, 1, null], $values->takeWhile(predicate: fn (): bool => true)->toList());
        self::assertSame([], $values->takeWhile(predicate: fn (): bool => false)->toList());
        self::assertSame([], $values->dropWhile(predicate: fn (): bool => true)->toList());
        self::assertSame([1, 2, 5, 1, null], $values->dropWhile(predicate: fn (): bool => false)->toList());
        self::assertSame([1, 2, 5, 1, null], $values->toList());
    }

    /**
     * Keeps the first occurrence of each strictly typed integer or string value.
     * 型を区別した整数・文字列の値ごとに、最初の出現だけを残します。
     *
     * @return void
     */
    public function testUniqueKeepsFirstOccurrencesOfStrictlyTypedIntegersAndStrings(): void
    {
        $values = Vec::of(1, '1', '01', 1, '1', 0, '0', '', "\0", "\0", '', -1, '-1', "\x001", '-0', 0);
        self::assertSame(
            [1, '1', '01', 0, '0', '', "\0", -1, '-1', "\x001", '-0'],
            $values->unique()->toList(),
        );
        self::assertSame([], Vec::empty()->unique()->toList());
        self::assertSame(
            $values->uniqueBy(keyOf: fn (int|string $value): int|string => $value)->toList(),
            $values->unique()->toList(),
        );
        foreach ([1.5, null, true, [], new stdClass()] as $unsupported) {
            try {
                Vec::of(1, $unsupported)->unique();
                self::fail('Only integers and strings have a defined strict identity key.');
            } catch (TypeError) {
                self::addToAssertionCount(1);
            }
        }
    }

    /**
     * Rejects deduplication and grouping keys that are neither integers nor strings without converting them.
     * 整数でも文字列でもない重複判定・分類のキーを、変換せずに拒否します。
     *
     * @return void
     */
    public function testUniqueByAndGroupByRejectKeysThatAreNotIntegersOrStrings(): void
    {
        foreach ([1.5, 1.0, null, true, [], new stdClass()] as $unsupported) {
            foreach (['uniqueBy', 'groupBy', 'keyBy'] as $operation) {
                // WHEN / THEN: The key type fails; a float is not truncated to an integer key / 浮動小数点数を切り捨てません。
                try {
                    Vec::of('a', 'b')->$operation(static fn (): mixed => $unsupported);
                    self::fail($operation . ' accepted a key that is neither an integer nor a string.');
                } catch (TypeError) {
                    self::addToAssertionCount(1);
                }
            }
        }
        self::assertSame(
            [1, '1', 2.5],
            Vec::of(1, '1', 2.5, 1)->uniqueBy(keyOf: fn (int|string|float $value): int|string =>
                is_float($value) ? 'float' : $value)->toList(),
        );
    }

    /**
     * Accepts callbacks that take their arguments by reference and keeps the original values in every result.
     * 引数を参照で受け取るコールバックを受け入れ、どの結果にも元の値を保持します。
     *
     * @return void
     */
    public function testByReferenceCallbacksCannotReplaceRetainedValues(): void
    {
        // GIVEN: Callbacks that overwrite their parameter after reading it / 引数を読んだ後で上書きするコールバックです。
        $values = Vec::of('a', 'b');
        $accept = static function (string &$value): bool {
            $value = 'REPLACED';
            return true;
        };
        $keyOf = static function (string &$value): string {
            $key = 'key:' . $value;
            $value = 'REPLACED';
            return $key;
        };
        $sum = static fn (int $carry, int &$item): int => $carry + $item;

        // WHEN / THEN: Results hold the values the list was built with / 結果はリスト構築時の値を保持します。
        self::assertSame(['a', 'b'], $values->filter(predicate: $accept)->toList());
        self::assertSame('a', $values->find(predicate: $accept)->getOrThrow());
        self::assertSame(['a', 'b'], $values->partition(predicate: $accept)[0]->toList());
        self::assertSame(['a', 'b'], $values->takeWhile(predicate: $accept)->toList());
        self::assertSame([], $values->dropWhile(predicate: $accept)->toList());
        self::assertSame(['a', 'b'], $values->uniqueBy(keyOf: $keyOf)->toList());
        self::assertSame([['key:a', 'a'], ['key:b', 'b']], $values->keyBy(keyOf: $keyOf)->toPairs());
        self::assertSame(['a'], $values->groupBy(keyOf: $keyOf)->get(key: 'key:a')->getOrThrow()->toList());
        self::assertSame(2, $values->count(predicate: $accept));
        self::assertSame(6, Vec::of(1, 2, 3)->fold(initial: 0, reducer: $sum));
        self::assertSame(6, Vec::of(1, 2, 3)->reduce(reducer: $sum)->getOrThrow());
        self::assertSame(['a', 'b'], $values->toList());

        // Lazy stages keep the same guarantee / 遅延処理の各段も同じ保証を持ちます。
        $stream = $values->stream();
        self::assertSame(['a', 'b'], $stream->filter(predicate: $accept)->toVec()->toList());
        self::assertSame(['a', 'b'], $stream->takeWhile(predicate: $accept)->toVec()->toList());
        self::assertSame('a', $stream->find(predicate: $accept)->getOrThrow());
        $reject = static function (string &$value): bool {
            $value = 'REPLACED';
            return false;
        };
        self::assertSame(['a', 'b'], $stream->dropWhile(predicate: $reject)->toVec()->toList());
        self::assertSame(['a', 'b'], $values->dropWhile(predicate: $reject)->toList());
    }

    /**
     * Flattens, joins and pairs with other lists exactly as with any other iterable of the same values.
     * 別のリストを相手にした平坦化・連結・組合せが、同じ値を持つ他のiterableの場合と同じ結果になります。
     *
     * @return void
     */
    public function testOtherVecsBehaveLikeAnyIterableOfTheSameValues(): void
    {
        // GIVEN: The same values as a Vec, an array with keys, a generator and a Dict of pairs / 同じ値の各種iterableです。
        $left = Vec::of(1, null, 'x');
        $right = Vec::of('a', null);
        $generate = static function (): Generator {
            yield 'k' => 'a';
            yield 'k' => null;
        };

        // WHEN / THEN: A Vec argument gives the same list, and neither source changes / Vecを渡しても同じリストになります。
        self::assertSame([1, null, 'x', 'a', null], $left->concat(items: $right)->toList());
        $joined = $left->concat(items: $right)->toList();
        self::assertSame($left->concat(items: ['p' => 'a', 'q' => null])->toList(), $joined);
        self::assertSame($left->concat(items: $generate())->toList(), $joined);
        self::assertSame([1, null, 'x', 1, null, 'x'], $left->concat(items: $left)->toList());
        self::assertSame([1, null, 'x'], $left->concat(items: Vec::empty())->toList());
        self::assertSame(['a', null], Vec::empty()->concat(items: $right)->toList());
        self::assertSame([[1, 'a'], [null, null]], $left->zip(other: $right)->toList());
        self::assertSame($left->zip(other: $generate())->toList(), $left->zip(other: $right)->toList());
        self::assertSame([1, null, 'x'], $left->toList());
        self::assertSame(['a', null], $right->toList());

        $nested = Vec::of($right, Vec::empty(), $left);
        self::assertSame(['a', null, 1, null, 'x'], $nested->flatMap(mapper: fn (Vec $inner): Vec => $inner)->toList());
        $mixed = Vec::of(1, 2, 3, 4)->flatMap(mapper: fn (int $n): iterable => match ($n) {
            1 => Vec::of('vec', null),
            2 => ['key' => 'array'],
            3 => $generate(),
            default => Dict::fromPairs(pairs: [['k', 'pair']]),
        });
        self::assertSame(['vec', null, 'array', 'a', null, ['k', 'pair']], $mixed->toList());
    }

    /**
     * Fails with a type error when a flatMap mapper returns something that cannot be iterated.
     * flatMapの変換処理が走査できない値を返した場合、型エラーで失敗します。
     *
     * @return void
     */
    public function testFlatMapRejectsAMapperResultThatIsNotIterable(): void
    {
        foreach ([null, 5, 'text', new stdClass()] as $result) {
            try {
                Vec::of(1, 2)->flatMap(mapper: static fn (): mixed => $result);
                self::fail('A mapper result that is not iterable was accepted.');
            } catch (TypeError) {
                self::addToAssertionCount(1);
            }
        }
    }

    /**
     * Produces empty results without invoking any callback.
     * コールバックを一度も呼ばず、空リストに対応した結果を返します。
     *
     * @return void
     */
    public function testEmptyOperationsNeverInvokeTheirCallbacks(): void
    {
        $values = Vec::empty();
        $fail = fn () => throw new LogicException('Empty lists must not evaluate callbacks.');
        self::assertSame(0, $values->count(predicate: $fail));
        self::assertSame('', $values->mkString(formatter: $fail));
        self::assertSame('[]', $values->mkString(formatter: $fail, separator: ',', prefix: '[', suffix: ']'));
        self::assertTrue($values->groupBy(keyOf: $fail)->isEmpty());
        self::assertTrue($values->reduce(reducer: $fail)->isNone());
        self::assertTrue($values->minBy(keyOf: $fail)->isNone());
        self::assertTrue($values->maxBy(keyOf: $fail)->isNone());
        self::assertSame([], $values->sortedBy(keyOf: $fail)->toList());
        self::assertSame([], $values->takeWhile(predicate: $fail)->toList());
        self::assertSame([], $values->dropWhile(predicate: $fail)->toList());
    }

    /**
     * Propagates callback failures unchanged and stops before later values.
     * コールバックの例外をそのまま伝播し、後続の値を評価しません。
     *
     * @return void
     */
    public function testCallbackFailuresPropagateUnchangedWithoutReadingLaterValues(): void
    {
        // GIVEN: Every operation fails at the second value / 全ての操作が二番目の値で失敗します。
        $values = Vec::of(1, 2, 3);
        $failure = new LogicException('Expected callback failure');
        $operations = ['count', 'mkString', 'groupBy', 'minBy', 'maxBy', 'sortedBy', 'takeWhile', 'dropWhile'];
        foreach ($operations as $operation) {
            $visited = [];
            $callback = function (int $value) use (&$visited, $operation, $failure): mixed {
                $visited[] = $value;
                if ($value === 2) {
                    throw $failure;
                }
                return match ($operation) {
                    'mkString', 'groupBy' => 'text',
                    'minBy', 'maxBy', 'sortedBy' => $value,
                    default => true,
                };
            };

            // WHEN / THEN: The same exception escapes and the third value stays unread / 同じ例外で三番目を読みません。
            try {
                $values->$operation($callback);
                self::fail('The callback failure must propagate.');
            } catch (LogicException $caught) {
                self::assertSame($failure, $caught);
            }
            self::assertSame([1, 2], $visited);
            self::assertSame([1, 2, 3], $values->toList());
        }
        try {
            $values->reduce(reducer: fn () => throw $failure);
            self::fail('The reducer failure must propagate.');
        } catch (LogicException $caught) {
            self::assertSame($failure, $caught);
        }
    }
}
