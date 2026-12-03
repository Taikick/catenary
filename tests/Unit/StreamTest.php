<?php

declare(strict_types=1);

namespace Catenary\Tests\Unit;

use Generator;
use InvalidArgumentException;
use LogicException;
use PHPUnit\Framework\TestCase;
use stdClass;
use TypeError;
use Catenary\Option;
use Catenary\Stream;
use Catenary\Vec;

/**
 * Tests deferred evaluation, short-circuiting and explicit stream lifetime.
 * 遅延評価・短絡評価・明示的なストリームの寿命を検証します。
 */
final class StreamTest extends TestCase
{
    /**
     * Defers factories and mappers and does not read beyond a take boundary.
     * 生成処理と変換を遅延し、takeの境界より先を読まないことを検証します。
     *
     * @return void
     */
    public function testLazyTakeDoesNotOverRead(): void
    {
        $factories = $visits = $maps = 0;
        $source = Stream::fromFactory(function () use (&$factories, &$visits): Generator {
            ++$factories;
            for ($n = 0;; ++$n) {
                ++$visits;
                yield $n;
            }
        });
        $chain = $source->map(function (int $n) use (&$maps): int {
            ++$maps;
            return $n * 2;
        })->take(3);
        self::assertSame([0, 0, 0], [$factories, $visits, $maps]);
        self::assertSame([0, 2, 4], $chain->toVec()->toList());
        self::assertSame([1, 3, 3], [$factories, $visits, $maps]);
        self::assertSame([0, 2, 4], $chain->toVec()->toList());
        self::assertSame([2, 6, 6], [$factories, $visits, $maps]);
    }

    /**
     * Avoids opening the source at all when taking zero values.
     * 取り出し数がゼロなら入力を開かないことを検証します。
     *
     * @return void
     */
    public function testTakeZero(): void
    {
        $source = Stream::fromFactory(fn () => throw new LogicException('Must not be opened'));
        self::assertSame([], $source->take(0)->toVec()->toList());
    }

    /**
     * Inspects at most one yielded element for first and emptiness checks.
     * 先頭取得と空判定で高々一つの出力要素だけを確認することを検証します。
     *
     * @return void
     */
    public function testFirstAndIsEmptyShortCircuit(): void
    {
        $source = Stream::fromFactory(function (): Generator {
            yield null;
            throw new LogicException('Read too far');
        });
        self::assertTrue($source->first()->isSome());
        self::assertNull($source->first()->getOrThrow());
        self::assertFalse($source->isEmpty());
        self::assertTrue(Stream::fromFactory(fn (): array => [])->isEmpty());
        self::assertTrue(Stream::fromFactory(fn (): array => [])->first()->isNone());
    }

    /**
     * Composes lazy transformations while discarding all source keys.
     * 入力のキーを捨てながら遅延変換を合成することを検証します。
     *
     * @return void
     */
    public function testTransformations(): void
    {
        $stream = Stream::fromFactory(fn (): array => ['a' => 1, 'b' => 2, 'c' => 3]);
        self::assertSame([1, 2, 3], iterator_to_array($stream));
        self::assertSame(
            [2, -2],
            $stream->filter(fn (int $n): bool => $n % 2 === 0)
                ->flatMap(fn (int $n): array => ['a' => $n, 'b' => -$n])->toVec()->toList(),
        );
        self::assertSame([null, 3], $stream->filterMap(fn (int $n): Option => match ($n) {
            1 => Option::some(value: null),
            2 => Option::none(),
            default => Option::some(value: $n),
        })->toVec()->toList());
        self::assertSame([2, 3], $stream->drop(1)->toVec()->toList());
        self::assertSame([], $stream->drop(9)->toVec()->toList());
        self::assertSame(6, $stream->fold(0, fn (int $sum, int $n): int => $sum + $n));
    }

    /**
     * Stops predicates as soon as the terminal result is known.
     * 終端結果が確定した時点で条件の評価を止めることを検証します。
     *
     * @return void
     */
    public function testAnyAndEvery(): void
    {
        $source = Stream::fromFactory(function (): Generator {
            yield 1;
            yield 2;
            throw new LogicException('Read too far');
        });
        self::assertTrue($source->any(fn (int $n): bool => $n === 2));
        self::assertFalse($source->every(fn (int $n): bool => $n < 2));
        $empty = Stream::fromFactory(fn (): array => []);
        self::assertFalse($empty->any(fn (): bool => true));
        self::assertTrue($empty->every(fn (): bool => false));
        self::assertFalse(Vec::of(1, 2)->stream()->any(fn (int $n): bool => $n > 3));
        self::assertTrue(Vec::of(1, 2)->stream()->every(fn (int $n): bool => $n > 0));
    }

    /**
     * Releases generator resources after early termination and exceptions.
     * 途中終了や例外の発生後にジェネレータの資源を解放することを検証します。
     *
     * @return void
     */
    public function testResourceCleanup(): void
    {
        $closed = 0;
        $source = Stream::fromFactory(function () use (&$closed): Generator {
            try {
                yield 1;
                yield 2;
            } finally {
                ++$closed;
            }
        });
        self::assertSame([1], $source->take(1)->toVec()->toList());
        self::assertSame(1, $closed);
        self::assertSame(1, $source->first()->getOrThrow());
        self::assertSame(2, $closed);
        try {
            $source->map(fn () => throw new LogicException('mapper failed'))->toVec();
            self::fail('Mapper exception was swallowed.');
        } catch (LogicException $error) {
            self::assertSame('mapper failed', $error->getMessage());
        }
        self::assertSame(3, $closed);
    }

    /**
     * Rejects negative sizes immediately, before consuming the source.
     * 入力の走査前に負のサイズを即座に拒否することを検証します。
     *
     * @return void
     */
    public function testInvalidSizes(): void
    {
        $source = Stream::fromFactory(fn () => throw new LogicException('Must not be opened'));
        foreach ([fn () => $source->take(-1), fn () => $source->drop(-1)] as $operation) {
            try {
                $operation();
                self::fail('Invalid size was accepted.');
            } catch (InvalidArgumentException) {
                self::addToAssertionCount(1);
            }
        }
    }

    /**
     * Materializes an explicit snapshot without hidden caching in the stream.
     * ストリーム内で暗黙にキャッシュせず、明示的なスナップショットを作れることを検証します。
     *
     * @return void
     */
    public function testMaterialization(): void
    {
        $generation = 0;
        $source = Stream::fromFactory(function () use (&$generation): array {
            return [++$generation];
        });
        $snapshot = $source->toVec();
        self::assertSame([1], $snapshot->toList());
        self::assertSame([2], $source->toVec()->toList());
        self::assertSame([1], $snapshot->stream()->toVec()->toList());
        self::assertSame([1], $snapshot->stream()->toVec()->toList());
        self::assertSame(2, $generation);
    }

    /**
     * Finds the first accepted output and stops reading, keeping a present null distinct from absence.
     * 最初に合致した出力で読取りを止め、存在するnullと欠損を区別します。
     *
     * @return void
     */
    public function testFindStopsAtTheFirstMatchAndPreservesNull(): void
    {
        // GIVEN: Reading past the null match is an error / nullの一致より先を読むと失敗する入力です。
        $visited = [];
        $source = Stream::fromFactory(factory: function (): Generator {
            yield 'before';
            yield null;
            throw new LogicException('Read too far');
        });

        // WHEN: Search for the null / nullを検索します。
        $found = $source->find(predicate: function (?string $value) use (&$visited): bool {
            $visited[] = $value;
            return $value === null;
        });

        // THEN: The match is present and nothing later was read / 一致は存在し、後続を読みません。
        self::assertTrue($found->isSome());
        self::assertNull($found->getOrThrow());
        self::assertSame(['before', null], $visited);
        $finite = Stream::fromFactory(factory: fn (): array => [1, 2]);
        self::assertTrue($finite->find(predicate: fn (int $n): bool => $n > 5)->isNone());
        self::assertSame(2, $finite->find(predicate: fn (int $n): bool => $n > 1)->getOrThrow());
        $empty = Stream::fromFactory(factory: fn (): array => []);
        self::assertTrue($empty->find(predicate: fn () => self::fail('Empty streams have nothing to test.'))->isNone());
    }

    /**
     * Bounds an unbounded source by a condition, reading exactly one rejected value and nothing after it.
     * 条件で無限の入力を区切り、不一致の値をちょうど一つだけ読んでそれ以降を読みません。
     *
     * @return void
     */
    public function testTakeWhileStopsAtTheFirstRejectionWithoutReadingFurther(): void
    {
        // GIVEN: An unbounded counter that records every read / 読取りを記録する無限の計数入力です。
        $reads = 0;
        $tested = [];
        $naturals = Stream::fromFactory(factory: function () use (&$reads): Generator {
            for ($n = 1;; ++$n) {
                ++$reads;
                yield $n;
            }
        });

        // WHEN: Keep the leading values below four / 先頭から4未満の値を残します。
        $taken = $naturals->takeWhile(predicate: function (int $n) use (&$tested): bool {
            $tested[] = $n;
            return $n < 4;
        });

        // THEN: Nothing runs before traversal, and the rejected value ends it / 走査前は何も実行せず、不一致で終了します。
        self::assertSame(0, $reads);
        self::assertSame([1, 2, 3], $taken->toVec()->toList());
        self::assertSame(4, $reads);
        self::assertSame([1, 2, 3, 4], $tested);
        $values = Stream::fromFactory(factory: fn (): array => [null, 1, null]);
        self::assertSame([null], $values->takeWhile(predicate: fn (?int $n): bool => $n === null)->toVec()->toList());
        self::assertSame([], $values->takeWhile(predicate: fn (): bool => false)->toVec()->toList());
        self::assertSame([null, 1, null], $values->takeWhile(predicate: fn (): bool => true)->toVec()->toList());
    }

    /**
     * Skips the leading accepted values and never tests a value after the first rejection.
     * 先頭の合致する値を読み飛ばし、最初の不一致より後の値は判定しません。
     *
     * @return void
     */
    public function testDropWhileTestsOnlyUntilTheFirstRejection(): void
    {
        // GIVEN: Later values would match again / 後続に再び合致する値がある入力です。
        $tested = [];
        $source = Stream::fromFactory(factory: fn (): array => [1, 2, 5, 1, 2]);

        // WHEN: Drop the leading values below three / 先頭から3未満の値を読み飛ばします。
        $dropped = $source->dropWhile(predicate: function (int $n) use (&$tested): bool {
            $tested[] = $n;
            return $n < 3;
        });

        // THEN: The rest is kept untested, and each traversal starts over / 残りは判定せず、走査ごとに最初から判定します。
        self::assertSame([], $tested);
        self::assertSame([5, 1, 2], $dropped->toVec()->toList());
        self::assertSame([1, 2, 5], $tested);
        self::assertSame([5, 1, 2], $dropped->toVec()->toList());
        self::assertSame([1, 2, 5, 1, 2, 5], $tested);
        self::assertSame([1, 2, 5, 1, 2], $source->dropWhile(predicate: fn (): bool => false)->toVec()->toList());
        self::assertSame([], $source->dropWhile(predicate: fn (): bool => true)->toVec()->toList());
    }

    /**
     * Emits each full chunk as soon as it is complete and keeps the trailing remainder.
     * 各チャンクが満たされた時点で出力し、末尾の余りも保持します。
     *
     * @return void
     */
    public function testChunkEmitsVecsLazilyWithoutReadingAhead(): void
    {
        // GIVEN: Five recorded reads / 読取りを記録する5件の入力です。
        $reads = 0;
        $source = Stream::fromFactory(factory: function () use (&$reads): Generator {
            foreach ([1, 2, null, 4, 5] as $value) {
                ++$reads;
                yield $value;
            }
        });

        // WHEN: Group by two / 2件ずつにまとめます。
        $chunks = $source->chunk(size: 2);

        // THEN: The first chunk needs exactly two reads; all chunks keep order and null / 先頭は2回の読取りで得られます。
        self::assertSame(0, $reads);
        self::assertSame([1, 2], $chunks->first()->getOrThrow()->toList());
        self::assertSame(2, $reads);
        $lists = $chunks->map(mapper: fn (Vec $chunk): array => $chunk->toList())->toVec()->toList();
        self::assertSame([[1, 2], [null, 4], [5]], $lists);
        self::assertSame([], Stream::fromFactory(factory: fn (): array => [])->chunk(size: 3)->toVec()->toList());
        $unbounded = Stream::fromFactory(factory: function (): Generator {
            for ($n = 0;; ++$n) {
                yield $n;
            }
        });
        self::assertSame(
            [[0, 1, 2], [3, 4, 5]],
            $unbounded->chunk(size: 3)->take(count: 2)->map(mapper: fn (Vec $chunk): array => $chunk->toList())
                ->toVec()->toList(),
        );
    }

    /**
     * Rejects a non-positive chunk size immediately, before opening the source.
     * 入力を開く前に、正でないチャンクサイズを即座に拒否します。
     *
     * @return void
     */
    public function testChunkRejectsNonPositiveSizesBeforeOpeningTheSource(): void
    {
        $source = Stream::fromFactory(factory: fn () => throw new LogicException('Must not be opened'));
        foreach ([0, -1] as $size) {
            try {
                $source->chunk(size: $size);
                self::fail('A non-positive chunk size was accepted.');
            } catch (InvalidArgumentException) {
                self::addToAssertionCount(1);
            }
        }
    }

    /**
     * Opens the factory once per traversal however many stages are chained, and only when traversal starts.
     * 段をいくつ連結しても、走査を開始した時点で走査ごとに一回だけ生成処理を開きます。
     *
     * @return void
     */
    public function testChainedStagesOpenTheFactoryOncePerTraversal(): void
    {
        // GIVEN: A counted factory behind every lazy stage / 全ての遅延段の後ろに回数を数える生成処理を置きます。
        $opened = 0;
        $source = Stream::fromFactory(factory: function () use (&$opened): array {
            ++$opened;
            return ['a' => 1, 'b' => 2, 'c' => 3, 'd' => 4, 'e' => 5, 'f' => 6];
        });
        $chain = $source
            ->map(mapper: fn (int $n): int => $n * 10)
            ->filter(predicate: fn (int $n): bool => $n !== 20)
            ->filterMap(mapper: fn (int $n): Option => $n === 30 ? Option::none() : Option::some(value: $n))
            ->flatMap(mapper: fn (int $n): array => ['x' => $n, 'y' => $n + 1])
            ->drop(count: 1)
            ->takeWhile(predicate: fn (int $n): bool => $n < 60)
            ->dropWhile(predicate: fn (int $n): bool => $n < 40)
            ->chunk(size: 2)
            ->take(count: 5);

        // WHEN / THEN: Building opens nothing; each traversal opens once and renumbers keys / 構築では開かず、走査ごとに一回開きます。
        self::assertSame(0, $opened);
        $expected = [[40, 41], [50, 51]];
        self::assertSame($expected, $chain->map(mapper: fn (Vec $chunk): array => $chunk->toList())->toVec()->toList());
        self::assertSame(1, $opened);
        self::assertSame([0, 1], array_keys(iterator_to_array($chain)));
        self::assertSame(2, $opened);
        self::assertFalse($chain->isEmpty());
        self::assertSame(3, $opened);
    }

    /**
     * Flattens lazily: only the inner values that are requested are read, and inner keys never surface.
     * 遅延して平坦化します。要求された内側の値だけを読み、内側のキーは外へ現れません。
     *
     * @return void
     */
    public function testFlatMapReadsInnerValuesOnDemandAndDiscardsInnerKeys(): void
    {
        // GIVEN: Every outer read, mapper call, inner read and inner close is recorded / 読取りと解放を全て記録します。
        $events = [];
        $source = Stream::fromFactory(factory: function () use (&$events): Generator {
            foreach ([1, 2, 3] as $n) {
                $events[] = 'outer:' . $n;
                yield $n;
            }
        });
        $flat = $source->flatMap(mapper: function (int $n) use (&$events): Generator {
            $events[] = 'map:' . $n;
            try {
                foreach (['a', 'b'] as $suffix) {
                    $events[] = 'inner:' . $n . $suffix;
                    yield 'same-key' => $n . $suffix;
                }
            } finally {
                $events[] = 'closed:' . $n;
            }
        });

        // WHEN: Take three of the six values / 六つの値のうち三つだけを取ります。
        self::assertSame([], $events);
        $taken = $flat->take(count: 3)->toVec()->toList();

        // THEN: The second inner generator stops after one value and is closed / 二つ目は一件で止めて解放します。
        self::assertSame(['1a', '1b', '2a'], $taken);
        self::assertSame(
            ['outer:1', 'map:1', 'inner:1a', 'inner:1b', 'closed:1', 'outer:2', 'map:2', 'inner:2a', 'closed:2'],
            $events,
        );
        self::assertSame([0, 1, 2, 3, 4, 5], array_keys(iterator_to_array($flat)));
        self::assertSame(['1a', '1b', '2a', '2b', '3a', '3b'], iterator_to_array($flat));
        $kinds = Stream::fromFactory(factory: fn (): array => [1, 2, 3, 4])->flatMap(
            mapper: fn (int $n): iterable => match ($n) {
                1 => Vec::of('vec', null),
                2 => ['key' => 'array'],
                3 => Stream::fromFactory(factory: fn (): array => ['stream']),
                default => [],
            },
        );
        self::assertSame(['vec', null, 'array', 'stream'], $kinds->toVec()->toList());
        self::assertSame([0, 1, 2, 3], array_keys(iterator_to_array($kinds)));
    }

    /**
     * Fails during traversal, not during construction, when a flatMap mapper returns something not iterable.
     * flatMapの変換処理が走査できない値を返した場合、構築時ではなく走査時に失敗します。
     *
     * @return void
     */
    public function testFlatMapRejectsAMapperResultThatIsNotIterableDuringTraversal(): void
    {
        foreach ([null, 5, 'text', new stdClass()] as $result) {
            $stream = Stream::fromFactory(factory: fn (): array => [1, 2])
                ->flatMap(mapper: static fn (): mixed => $result);
            try {
                $stream->toVec();
                self::fail('A mapper result that is not iterable was accepted.');
            } catch (TypeError) {
                self::addToAssertionCount(1);
            }
        }
    }

    /**
     * Keeps only the current values in memory while a long pipeline runs.
     * 長いパイプラインの実行中も、処理中の値だけをメモリに保持します。
     *
     * @return void
     */
    public function testLongPipelinesHoldOnlyTheValuesInFlight(): void
    {
        // GIVEN: Fifty thousand strings of about one kilobyte, generated one at a time / 約1KBの文字列を一つずつ生成します。
        $count = 50_000;
        $source = Stream::fromFactory(factory: function () use ($count): Generator {
            for ($n = 0; $n < $count; ++$n) {
                yield str_repeat(chr(65 + $n % 26), 1024);
            }
        });
        $pipeline = $source
            ->map(mapper: fn (string $text): string => $text . '!')
            ->filter(predicate: fn (string $text): bool => $text[0] !== 'Z')
            ->flatMap(mapper: fn (string $text): array => [$text, strtolower($text)])
            ->chunk(size: 100)
            ->map(mapper: fn (Vec $chunk): int => $chunk->count());

        // WHEN: Fold the whole stream / ストリーム全体を畳み込みます。
        gc_collect_cycles();
        memory_reset_peak_usage();
        $before = memory_get_usage();
        $total = $pipeline->fold(initial: 0, reducer: fn (int $sum, int $size): int => $sum + $size);
        $peak = memory_get_peak_usage() - $before;

        // THEN: Values totalling about 100 MB were processed within a few megabytes / 合計約100MBの値を数MBで処理します。
        self::assertSame(2 * ($count - intdiv($count, 26)), $total);
        self::assertLessThan(4 * 1024 * 1024, $peak);
    }
}
