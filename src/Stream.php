<?php

declare(strict_types=1);

namespace Catenary;

use Closure;
use Generator;
use InvalidArgumentException;
use IteratorAggregate;
use Traversable;

use function count;
use function is_array;

/**
 * A lazy pipeline that requests a fresh iterable for every traversal.
 * 走査のたびに新しいiterableを要求する遅延処理パイプラインです。
 *
 * Values are not cached; factories must return a fresh iterable each time.
 * 値はキャッシュしません。生成処理は毎回新しいiterableを返す必要があります。
 *
 * Each stage reads its upstream factory directly, so a traversal runs one generator per stage.
 * 各段は上流の生成処理を直接読むため、一回の走査で動くジェネレータは段ごとに一つです。
 *
 * @template-covariant T
 * @implements \IteratorAggregate<int, T>
 */
final readonly class Stream implements IteratorAggregate
{
    /**
     * Stores the factory without opening its source.
     * 入力を開かずに生成処理を保持します。
     *
     * @param \Closure(): iterable<mixed, T> $factory
     * @return void
     */
    private function __construct(private Closure $factory)
    {
    }

    /**
     * Defers a factory that must provide a fresh iterable for each traversal.
     * 走査ごとに新しいiterableを提供する生成処理を遅延登録します。
     *
     * @template U
     * @param callable(): iterable<mixed, U> $factory
     * @return \Catenary\Stream<U>
     */
    public static function fromFactory(callable $factory): Stream
    {
        return new self(factory: Closure::fromCallable($factory));
    }

    /**
     * Opens the source on first iteration and discards its keys.
     * 最初の反復時に入力を開き、入力のキーを捨てて走査します。
     *
     * @return \Traversable<int, T>
     */
    #[\Override]
    public function getIterator(): Traversable
    {
        foreach (($this->factory)() as $value) {
            yield $value;
        }
    }

    /**
     * Lazily transforms each requested value once per traversal.
     * 各走査で要求された値を一度ずつ遅延変換します。
     *
     * @template U
     * @param callable(T): U $mapper
     * @return \Catenary\Stream<U>
     */
    public function map(callable $mapper): Stream
    {
        $source = $this->factory;
        return new self(factory: static function () use ($source, $mapper): Generator {
            foreach ($source() as $value) {
                yield $mapper($value);
            }
        });
    }

    /**
     * Lazily retains values satisfying the predicate, in source order.
     * 条件を満たす値を入力順に遅延して残します。
     *
     * @param callable(T): bool $predicate
     * @return \Catenary\Stream<T>
     */
    public function filter(callable $predicate): Stream
    {
        $source = $this->factory;
        return new self(factory: static function () use ($source, $predicate): Generator {
            foreach ($source() as $value) {
                $retained = $value;
                if ($predicate($value)) {
                    yield $retained;
                }
            }
        });
    }

    /**
     * Lazily extracts present mapped values, including explicit nulls.
     * 変換結果の存在する値を、明示的なnullを含めて遅延抽出します。
     *
     * @template U
     * @param callable(T): \Catenary\Option<U> $mapper
     * @return \Catenary\Stream<U>
     */
    public function filterMap(callable $mapper): Stream
    {
        $source = $this->factory;
        return new self(factory: static function () use ($source, $mapper): Generator {
            foreach ($source() as $value) {
                $option = $mapper($value);
                if ($option->isSome()) {
                    yield $option->getOrThrow();
                }
            }
        });
    }

    /**
     * Lazily flattens one level of mapped iterables, discarding inner keys.
     * 変換したiterableを遅延して一段平坦化し、内側のキーを捨てます。
     *
     * A mapper result that cannot be iterated fails with a TypeError when the traversal reaches it.
     * 変換結果が走査できない値の場合、走査がそこへ達した時点でTypeErrorになります。
     *
     * @template U
     * @param callable(T): iterable<mixed, U> $mapper
     * @return \Catenary\Stream<U>
     */
    public function flatMap(callable $mapper): Stream
    {
        $source = $this->factory;
        return new self(factory: static function () use ($source, $mapper): Generator {
            foreach ($source() as $value) {
                $mapped = $mapper($value);
                if (!is_array($mapped)) {
                    $mapped = self::asIterable(values: $mapped);
                }
                // Only values are read. "yield from" would also ask an inner iterator for each key.
                // 値だけを読みます。yield fromは内側のイテレータへ各キーも要求してしまいます。
                foreach ($mapped as $inner) {
                    yield $inner;
                }
            }
        });
    }

    /**
     * Yields at most count values without reading a subsequent source value.
     * 次の入力値を余分に読まず、指定個数を上限として値を返します。
     *
     * @return \Catenary\Stream<T>
     * @throws \InvalidArgumentException For a negative count, immediately. / 個数が負の場合に即座に送出します。
     * @param int $count
     */
    public function take(int $count): Stream
    {
        if ($count < 0) {
            throw new InvalidArgumentException('The take count must be non-negative.');
        }
        $source = $this->factory;
        return new self(factory: static function () use ($source, $count): Generator {
            if ($count === 0) {
                return;
            }
            $remaining = $count;
            foreach ($source() as $value) {
                yield $value;
                if (--$remaining === 0) {
                    return;
                }
            }
        });
    }

    /**
     * Lazily skips count leading values before yielding subsequent values.
     * 先頭の指定個数を遅延して読み飛ばし、その後の値を返します。
     *
     * @return \Catenary\Stream<T>
     * @throws \InvalidArgumentException For a negative count, immediately. / 個数が負の場合に即座に送出します。
     * @param int $count
     */
    public function drop(int $count): Stream
    {
        if ($count < 0) {
            throw new InvalidArgumentException('The drop count must be non-negative.');
        }
        $source = $this->factory;
        return new self(factory: static function () use ($source, $count): Generator {
            $remaining = $count;
            foreach ($source() as $value) {
                if ($remaining > 0) {
                    --$remaining;
                    continue;
                }
                yield $value;
            }
        });
    }

    /**
     * Lazily yields leading values while the predicate accepts them, then stops reading the source.
     * 述語が受け入れる間だけ先頭の値を遅延して返し、その後は入力を読みません。
     *
     * The first rejected value is read and tested once but not yielded.
     * 最初に不一致となった値は一度だけ読んで判定し、出力しません。
     *
     * @param callable(T): bool $predicate
     * @return \Catenary\Stream<T>
     */
    public function takeWhile(callable $predicate): Stream
    {
        $source = $this->factory;
        return new self(factory: static function () use ($source, $predicate): Generator {
            foreach ($source() as $value) {
                $retained = $value;
                if (!$predicate($value)) {
                    return;
                }
                yield $retained;
            }
        });
    }

    /**
     * Lazily skips leading values while the predicate accepts them, then yields the rest untested.
     * 述語が受け入れる間だけ先頭の値を遅延して読み飛ばし、残りは判定せずに返します。
     *
     * @param callable(T): bool $predicate
     * @return \Catenary\Stream<T>
     */
    public function dropWhile(callable $predicate): Stream
    {
        $source = $this->factory;
        return new self(factory: static function () use ($source, $predicate): Generator {
            $dropping = true;
            foreach ($source() as $value) {
                $retained = $value;
                if ($dropping && $predicate($value)) {
                    continue;
                }
                $dropping = false;
                yield $retained;
            }
        });
    }

    /**
     * Lazily groups values into Vec chunks, yielding each as soon as it is full and keeping the remainder.
     * 値をVecのチャンクへ遅延してまとめ、満たされた時点で一つずつ返し、末尾の余りも保持します。
     *
     * @return \Catenary\Stream<\Catenary\Vec<T>>
     * @throws \InvalidArgumentException For a non-positive size, immediately. / サイズが正でない場合に即座に送出します。
     * @param int $size
     */
    public function chunk(int $size): Stream
    {
        if ($size < 1) {
            throw new InvalidArgumentException('The chunk size must be positive.');
        }
        $source = $this->factory;
        return new self(factory: static function () use ($source, $size): Generator {
            $chunk = [];
            foreach ($source() as $value) {
                $chunk[] = $value;
                if (count($chunk) === $size) {
                    yield Vec::fromIterable(items: $chunk);
                    $chunk = [];
                }
            }
            if ($chunk !== []) {
                yield Vec::fromIterable(items: $chunk);
            }
        });
    }

    /**
     * Returns the first output value and closes this traversal early.
     * 最初の出力値を返し、この走査を途中で終了します。
     *
     * @return \Catenary\Option<T>
     */
    public function first(): Option
    {
        foreach (($this->factory)() as $value) {
            return Option::some(value: $value);
        }
        return Option::none();
    }

    /**
     * Returns the first accepted output value, including null, and reads nothing after it.
     * nullを含め最初に合致した出力値を返し、それより後を読みません。
     *
     * @param callable(T): bool $predicate
     * @return \Catenary\Option<T>
     */
    public function find(callable $predicate): Option
    {
        foreach (($this->factory)() as $value) {
            $retained = $value;
            if ($predicate($value)) {
                return Option::some(value: $retained);
            }
        }
        return Option::none();
    }

    /**
     * Checks for an output value without materializing the stream.
     * ストリームを実体化せず、出力値があるかを調べます。
     *
     * @return bool
     */
    public function isEmpty(): bool
    {
        return $this->first()->isNone();
    }

    /**
     * Stops at the first match; returns false for an empty stream.
     * 最初に条件を満たした時点で終了し、空の場合はfalseを返します。
     *
     * @param callable(T): bool $predicate
     * @return bool
     */
    public function any(callable $predicate): bool
    {
        foreach (($this->factory)() as $value) {
            if ($predicate($value)) {
                return true;
            }
        }
        return false;
    }

    /**
     * Stops at the first rejection; returns true for an empty stream.
     * 最初に条件を満たさなかった時点で終了し、空の場合はtrueを返します。
     *
     * @param callable(T): bool $predicate
     * @return bool
     */
    public function every(callable $predicate): bool
    {
        foreach (($this->factory)() as $value) {
            if (!$predicate($value)) {
                return false;
            }
        }
        return true;
    }

    /**
     * Consumes a finite stream with a left fold from an explicit initial value.
     * 明示した初期値から左方向へ畳み込み、有限ストリームを走査し切ります。
     *
     * @template A
     * @template B
     * @param A $initial
     * @param callable(A|B, T): B $reducer
     * @return A|B
     */
    public function fold(mixed $initial, callable $reducer): mixed
    {
        $accumulator = $initial;
        foreach (($this->factory)() as $value) {
            $accumulator = $reducer($accumulator, $value);
        }
        return $accumulator;
    }

    /**
     * Materializes a finite stream into an explicit immutable snapshot.
     * 有限ストリームを明示的な不変スナップショットとして実体化します。
     *
     * @return \Catenary\Vec<T>
     */
    public function toVec(): Vec
    {
        return Vec::fromIterable(items: ($this->factory)());
    }

    /**
     * Returns an iterable unchanged; its parameter type makes PHP reject a value that cannot be iterated.
     * iterableをそのまま返します。引数の型により、走査できない値はPHPが拒否します。
     *
     * PHP itself raises the TypeError when the call is made with a value that is neither an array nor a
     * Traversable, so nothing is thrown from this body.
     * 配列でもTraversableでもない値で呼び出した時点でPHP自身がTypeErrorを送出するため、この本体からは何も送出しません。
     *
     * @template U
     * @param iterable<mixed, U> $values
     * @return iterable<mixed, U>
     */
    private static function asIterable(iterable $values): iterable
    {
        return $values;
    }
}
