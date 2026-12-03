<?php

declare(strict_types=1);

namespace Catenary;

use Catenary\Internal\Key;
use Countable;
use InvalidArgumentException;
use IteratorAggregate;
use JsonSerializable;
use Traversable;
use TypeError;

use function array_chunk;
use function array_key_exists;
use function array_reverse;
use function array_slice;
use function array_sum;
use function array_values;
use function asort;
use function count;
use function implode;
use function in_array;
use function is_array;
use function is_float;
use function is_int;
use function is_nan;
use function is_string;
use function strcmp;
use function usort;

use const SORT_REGULAR;
use const SORT_STRING;

/**
 * An eagerly evaluated, ordered, shallowly immutable list of values.
 * 即時評価される、順序付きの浅い不変性を持つ値のリストです。
 *
 * @template-covariant T = never
 * @implements \IteratorAggregate<int, T>
 */
final readonly class Vec implements Countable, IteratorAggregate, JsonSerializable
{
    /**
     * Stores an already normalized list.
     * 連続した整数キーに正規化済みのリストを保持します。
     *
     * @param list<T> $items
     * @return void
     */
    private function __construct(private array $items = [])
    {
    }

    /**
     * Creates an empty list compatible with every element type.
     * あらゆる要素型と互換性を持つ空のリストを作成します。
     *
     * @return \Catenary\Vec<never>
     */
    public static function empty(): Vec
    {
        return new self();
    }

    /**
     * Collects arguments in their supplied order, discarding argument names.
     * 引数名を捨て、渡された順に値を収集します。
     *
     * @template U
     * @param U ...$items
     * @return \Catenary\Vec<U>
     */
    public static function of(mixed ...$items): Vec
    {
        return new self(items: array_values($items));
    }

    /**
     * Reuses a Vec snapshot; eagerly consumes every other iterable once, discarding keys.
     * Vecは同じスナップショットを再利用し、他のiterableはキーを捨てて一度だけ即時走査します。
     *
     * @template U
     * @param iterable<mixed, U> $items
     * @return \Catenary\Vec<U>
     */
    public static function fromIterable(iterable $items): Vec
    {
        if ($items instanceof self) {
            return $items;
        }
        $values = [];
        foreach ($items as $item) {
            $values[] = $item;
        }
        return new self(items: $values);
    }

    /**
     * Returns a zero-based PHP list; modifying it does not modify this Vec.
     * ゼロ始まりのPHPリストを返します。返却配列の変更はVecに影響しません。
     *
     * @return list<T>
     */
    public function toList(): array
    {
        return $this->items;
    }

    /**
     * Encodes as a JSON array, even when empty; nested containers follow their own rules.
     * 空の場合も含めJSON配列として出力します。入れ子のコンテナはそれぞれの規則に従います。
     *
     * @return list<T>
     */
    #[\Override]
    public function jsonSerialize(): array
    {
        return $this->items;
    }

    /**
     * Iterates over values with consecutive zero-based indexes.
     * ゼロ始まりの連続したインデックスで値を走査します。
     *
     * @return \Traversable<int, T>
     */
    #[\Override]
    public function getIterator(): Traversable
    {
        yield from $this->items;
    }

    /**
     * Counts all elements in constant time, or visits every element once to count predicate matches.
     * 述語なしなら定数時間で要素数を返し、指定時は全要素を一回ずつ判定して一致件数を返します。
     *
     * @param (callable(T): bool)|null $predicate
     * @return int
     * @throws \Throwable Propagates predicate exceptions unchanged. / 述語の例外をそのまま送出します。
     */
    #[\Override]
    public function count(?callable $predicate = null): int
    {
        if ($predicate === null) {
            return count($this->items);
        }
        $count = 0;
        foreach ($this->items as $item) {
            if ($predicate($item)) {
                ++$count;
            }
        }
        return $count;
    }

    /**
     * Checks for an empty list in constant time.
     * リストが空かどうかを定数時間で調べます。
     *
     * @return bool
     */
    public function isEmpty(): bool
    {
        return $this->items === [];
    }

    /**
     * Looks up a zero-based index; negative or missing indexes return None.
     * ゼロ始まりの位置を検索し、負数や存在しない位置ならNoneを返します。
     *
     * @return \Catenary\Option<T>
     * @param int $index
     */
    public function at(int $index): Option
    {
        return array_key_exists($index, $this->items) ? Option::some(value: $this->items[$index]) : Option::none();
    }

    /**
     * Returns the first element, preserving a present null.
     * 存在するnullを保持したまま先頭要素を返します。
     *
     * @return \Catenary\Option<T>
     */
    public function first(): Option
    {
        return $this->at(index: 0);
    }

    /**
     * Returns the last element in constant time, preserving present null and empty absence.
     * 定数時間で末尾を取得し、存在するnullと空リストの欠損を区別します。
     *
     * @return \Catenary\Option<T>
     */
    public function last(): Option
    {
        return $this->at(index: count($this->items) - 1);
    }

    /**
     * Returns the first matching value, including null; later predicates are not evaluated.
     * nullを含め最初に合致した値を返し、それ以降の述語を評価しません。空ならNoneです。
     *
     * @param callable(T): bool $predicate
     * @return \Catenary\Option<T>
     * @throws \Throwable Propagates predicate exceptions unchanged. / 述語の例外をそのまま送出します。
     */
    public function find(callable $predicate): Option
    {
        foreach ($this->items as $item) {
            $retained = $item;
            if ($predicate($item)) {
                return Option::some(value: $retained);
            }
        }
        return Option::none();
    }

    /**
     * Stops at the first accepted value; empty vectors return false without invoking the predicate.
     * 最初の一致で終了し、空リストでは述語を呼ばずfalseを返します。
     *
     * @param callable(T): bool $predicate
     * @return bool
     * @throws \Throwable Propagates predicate exceptions unchanged. / 述語の例外をそのまま送出します。
     */
    public function any(callable $predicate): bool
    {
        foreach ($this->items as $item) {
            if ($predicate($item)) {
                return true;
            }
        }
        return false;
    }

    /**
     * Stops at the first rejected value; empty vectors return true without invoking the predicate.
     * 最初の不一致で終了し、空リストでは述語を呼ばずtrueを返します。
     *
     * @param callable(T): bool $predicate
     * @return bool
     * @throws \Throwable Propagates predicate exceptions unchanged. / 述語の例外をそのまま送出します。
     */
    public function every(callable $predicate): bool
    {
        foreach ($this->items as $item) {
            if (!$predicate($item)) {
                return false;
            }
        }
        return true;
    }

    /**
     * Checks whether a value is present by strict identity, without converting types.
     * 型を変換せず、厳密な同一性で値が含まれるかを調べます。
     *
     * Objects match only the same instance; compare value objects with any() and their own equality.
     * オブジェクトは同じインスタンスだけが一致します。値オブジェクトの比較にはany()と独自の等価判定を使います。
     *
     * @param mixed $value
     * @return bool
     */
    public function contains(mixed $value): bool
    {
        return in_array($value, $this->items, true);
    }

    /**
     * Transforms every element once in encounter order.
     * 各要素を出現順に一度ずつ変換します。
     *
     * @template U
     * @param callable(T): U $mapper
     * @return \Catenary\Vec<U>
     */
    public function map(callable $mapper): Vec
    {
        $values = [];
        foreach ($this->items as $item) {
            $values[] = $mapper($item);
        }
        return new self(items: $values);
    }

    /**
     * Retains matching elements in order and reindexes the result.
     * 条件に合う要素を順序を保って残し、結果の添字を振り直します。
     *
     * @param callable(T): bool $predicate
     * @return \Catenary\Vec<T>
     */
    public function filter(callable $predicate): Vec
    {
        $values = [];
        foreach ($this->items as $item) {
            $retained = $item;
            if ($predicate($item)) {
                $values[] = $retained;
            }
        }
        return new self(items: $values);
    }

    /**
     * Maps to options and retains only present values, including null.
     * Optionへ変換し、nullを含めて存在する値だけを収集します。
     *
     * @template U
     * @param callable(T): \Catenary\Option<U> $mapper
     * @return \Catenary\Vec<U>
     */
    public function filterMap(callable $mapper): Vec
    {
        $values = [];
        foreach ($this->items as $item) {
            $option = $mapper($item);
            if ($option->isSome()) {
                $values[] = $option->getOrThrow();
            }
        }
        return new self(items: $values);
    }

    /**
     * Flattens one level of mapped iterables, discarding inner keys.
     * 変換したiterableを一段だけ平坦化し、内側のキーを捨てます。
     *
     * @template U
     * @param callable(T): iterable<mixed, U> $mapper
     * @return \Catenary\Vec<U>
     */
    public function flatMap(callable $mapper): Vec
    {
        $values = [];
        foreach ($this->items as $item) {
            $mapped = $mapper($item);
            if (!is_array($mapped) && self::isVec(values: $mapped)) {
                // A Vec already holds a plain list, so it is read directly instead of through its iterator.
                // Vecは素のリストを保持しているため、イテレータを介さず直接読みます。
                $mapped = $mapped->items;
            }
            foreach ($mapped as $value) {
                $values[] = $value;
            }
        }
        return new self(items: $values);
    }

    /**
     * Folds left from an explicit initial value.
     * 明示した初期値から左方向へ順に畳み込みます。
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
        foreach ($this->items as $item) {
            $accumulator = $reducer($accumulator, $item);
        }
        return $accumulator;
    }

    /**
     * Combines values from the first one in order, without an initial value; an empty list yields None.
     * 初期値を使わず先頭の値から順に結合します。空リストではNoneを返します。
     *
     * A single value is returned as is, without invoking the reducer.
     * 値が一つだけなら、集約処理を呼ばずにその値を返します。
     *
     * @template U
     * @param callable(T|U, T): U $reducer
     * @return \Catenary\Option<T|U>
     * @throws \Throwable Propagates reducer exceptions unchanged. / 集約処理の例外をそのまま送出します。
     */
    public function reduce(callable $reducer): Option
    {
        if ($this->items === []) {
            return Option::none();
        }
        $accumulator = $this->items[0];
        $count = count($this->items);
        for ($index = 1; $index < $count; ++$index) {
            $item = $this->items[$index];
            $accumulator = $reducer($accumulator, $item);
        }
        return Option::some(value: $accumulator);
    }

    /**
     * Adds numeric values in order, returning integer zero for an empty list.
     * 順番に数値を加算し、空リストでは整数のゼロを返します。
     *
     * Accepts only int and float values; native floating-point and integer-overflow behavior is preserved.
     * intとfloatの値だけを受け入れ、浮動小数点と整数オーバーフローはPHP本来の計算に従います。
     *
     * @return int|float
     * @throws \TypeError For any non-numeric value, including numeric strings. / 数値文字列を含む非数値型の場合。
     */
    public function sum(): int|float
    {
        foreach ($this->items as $item) {
            if (!is_int($item) && !is_float($item)) {
                throw new TypeError('Vec::sum() accepts only int and float values.');
            }
        }
        // Every value is a number now, so PHP's own summation adds them in the same order.
        // 全ての値が数値だと確認済みのため、PHP自身の合計処理が同じ順序で加算します。
        return array_sum($this->items);
    }

    /**
     * Formats values once in order and joins them with an explicit separator and wrappers.
     * 各値を順番に一回整形し、指定した区切り文字・接頭辞・接尾辞で結合します。
     *
     * Empty lists return prefix plus suffix without calling the formatter.
     * 空リストでは整形処理を呼び出さず、接頭辞と接尾辞だけを返します。
     *
     * @param callable(T): string $formatter
     * @param string $separator
     * @param string $prefix
     * @param string $suffix
     * @return string
     * @throws \Throwable Propagates formatter exceptions unchanged. / 整形処理の例外をそのまま送出します。
     */
    public function mkString(
        callable $formatter,
        string $separator = '',
        string $prefix = '',
        string $suffix = '',
    ): string {
        $parts = [];
        foreach ($this->items as $item) {
            $parts[] = $formatter($item);
        }
        return $prefix . implode($separator, $parts) . $suffix;
    }

    /**
     * Returns a new list with an appended value, widening the element type.
     * 要素型を拡張し、末尾に値を追加した新しいリストを返します。
     *
     * @template U
     * @param U $value
     * @return \Catenary\Vec<T|U>
     */
    public function append(mixed $value): Vec
    {
        return new self(items: [...$this->items, $value]);
    }

    /**
     * Appends values from another iterable without preserving its keys.
     * 別のiterableのキーを捨てて値を末尾に連結します。
     *
     * @template U
     * @param iterable<mixed, U> $items
     * @return \Catenary\Vec<T|U>
     */
    public function concat(iterable $items): Vec
    {
        if (self::isVec(values: $items)) {
            // Both lists are free of references, so PHP can join them without visiting each value here.
            // どちらのリストも参照を含まないため、ここで値を一件ずつ辿らずにPHPが連結できます。
            return new self(items: [...$this->items, ...$items->items]);
        }
        $values = $this->items;
        foreach ($items as $item) {
            $values[] = $item;
        }
        return new self(items: $values);
    }

    /**
     * Takes at most the requested number of leading elements.
     * 指定した個数を上限として先頭から要素を取り出します。
     *
     * @return \Catenary\Vec<T>
     * @throws \InvalidArgumentException For a negative count. / 個数が負の場合。
     * @param int $count
     */
    public function take(int $count): Vec
    {
        if ($count < 0) {
            throw new InvalidArgumentException('The take count must be non-negative.');
        }
        return new self(items: array_slice($this->items, 0, $count));
    }

    /**
     * Skips the requested number of leading elements.
     * 指定した個数だけ先頭の要素を読み飛ばします。
     *
     * @return \Catenary\Vec<T>
     * @throws \InvalidArgumentException For a negative count. / 個数が負の場合。
     * @param int $count
     */
    public function drop(int $count): Vec
    {
        if ($count < 0) {
            throw new InvalidArgumentException('The drop count must be non-negative.');
        }
        return new self(items: array_slice($this->items, $count));
    }

    /**
     * Keeps the leading values the predicate accepts and tests nothing after the first rejection.
     * 述語が受け入れる先頭の値を残し、最初の不一致より後は判定しません。
     *
     * @param callable(T): bool $predicate
     * @return \Catenary\Vec<T>
     * @throws \Throwable Propagates predicate exceptions unchanged. / 述語の例外をそのまま送出します。
     */
    public function takeWhile(callable $predicate): Vec
    {
        $length = 0;
        foreach ($this->items as $item) {
            if (!$predicate($item)) {
                break;
            }
            ++$length;
        }
        return new self(items: array_slice($this->items, 0, $length));
    }

    /**
     * Skips the leading values the predicate accepts and keeps the rest untested.
     * 述語が受け入れる先頭の値を読み飛ばし、残りは判定せずに保持します。
     *
     * @param callable(T): bool $predicate
     * @return \Catenary\Vec<T>
     * @throws \Throwable Propagates predicate exceptions unchanged. / 述語の例外をそのまま送出します。
     */
    public function dropWhile(callable $predicate): Vec
    {
        $offset = 0;
        foreach ($this->items as $item) {
            if (!$predicate($item)) {
                break;
            }
            ++$offset;
        }
        return new self(items: array_slice($this->items, $offset));
    }

    /**
     * Returns the values in opposite order.
     * 値を逆順に並べた新しいリストを返します。
     *
     * @return \Catenary\Vec<T>
     */
    public function reversed(): Vec
    {
        return new self(items: array_reverse($this->items));
    }

    /**
     * Pairs each value with the value at the same position of another iterable, up to the shorter length.
     * 別のiterableの同じ位置の値と組にします。短い方の長さで終了します。
     *
     * The other iterable's keys are discarded and it is not read beyond the last pair.
     * 相手のキーは捨て、最後の組より先を読みません。
     *
     * @template U
     * @param iterable<mixed, U> $other
     * @return \Catenary\Vec<array{T, U}>
     */
    public function zip(iterable $other): Vec
    {
        $count = count($this->items);
        if ($count === 0) {
            return self::empty();
        }
        if (self::isVec(values: $other)) {
            // Another Vec is read from its list directly instead of through its iterator.
            // 別のVecは、イテレータを介さずそのリストから直接読みます。
            $other = $other->items;
        }
        $pairs = [];
        $index = 0;
        foreach ($other as $value) {
            $pairs[] = [$this->items[$index], $value];
            if (++$index === $count) {
                break;
            }
        }
        return new self(items: $pairs);
    }

    /**
     * Splits values into nonempty chunks no larger than the requested size.
     * 指定サイズ以下の空でないチャンクへ値を分割します。
     *
     * @return \Catenary\Vec<\Catenary\Vec<T>>
     * @throws \InvalidArgumentException For a non-positive size. / サイズが正でない場合。
     * @param int $size
     */
    public function chunk(int $size): Vec
    {
        if ($size < 1) {
            throw new InvalidArgumentException('The chunk size must be positive.');
        }
        $chunks = [];
        foreach (array_chunk($this->items, $size) as $chunk) {
            $chunks[] = new self(items: $chunk);
        }
        return new self(items: $chunks);
    }

    /**
     * Separates accepted and rejected values, preserving order in each list.
     * 条件に合う値と合わない値を、それぞれの順序を保って分離します。
     *
     * @param callable(T): bool $predicate
     * @return array{\Catenary\Vec<T>, \Catenary\Vec<T>}
     */
    public function partition(callable $predicate): array
    {
        $yes = [];
        $no = [];
        foreach ($this->items as $item) {
            $retained = $item;
            if ($predicate($item)) {
                $yes[] = $retained;
            } else {
                $no[] = $retained;
            }
        }
        return [new self(items: $yes), new self(items: $no)];
    }

    /**
     * Keeps the first value per strict key using expected linear-time hashing.
     * 型を区別するキーごとの最初の値を、期待線形時間のハッシュ処理で残します。
     *
     * @param callable(T): (int|string) $keyOf
     * @return \Catenary\Vec<T>
     */
    public function uniqueBy(callable $keyOf): Vec
    {
        // Integers and strings are tracked apart, so PHP's numeric-string key coercion cannot merge 1 with '1'.
        // 整数と文字列を別々に記録するため、PHPの数値文字列キーの変換で1と'1'が混ざることはありません。
        $integers = [];
        $strings = [];
        $values = [];
        foreach ($this->items as $item) {
            $retained = $item;
            $key = self::identityKey(key: $keyOf($item));
            if (is_int($key)) {
                if (isset($integers[$key])) {
                    continue;
                }
                $integers[$key] = true;
            } else {
                if (isset($strings[$key])) {
                    continue;
                }
                $strings[$key] = true;
            }
            $values[] = $retained;
        }
        return new self(items: $values);
    }

    /**
     * Keeps the first occurrence of each integer or string value, distinguishing 1 from '1'.
     * 整数1と文字列'1'を区別し、整数・文字列の値ごとに最初の出現だけを残します。
     *
     * Other value types have no strict identity key here; use uniqueBy with an explicit key.
     * それ以外の型には厳密な同一性のキーを定義しません。明示的なキーを返すuniqueByを使います。
     *
     * @return \Catenary\Vec<T>
     * @throws \TypeError For a value that is neither an integer nor a string. / 整数でも文字列でもない値の場合。
     */
    public function unique(): Vec
    {
        $integers = [];
        $strings = [];
        $values = [];
        foreach ($this->items as $item) {
            $key = $item;
            if (is_int($key)) {
                if (isset($integers[$key])) {
                    continue;
                }
                $integers[$key] = true;
            } elseif (is_string($key)) {
                if (isset($strings[$key])) {
                    continue;
                }
                $strings[$key] = true;
            } else {
                throw new TypeError('Vec::unique() accepts only int and string values.');
            }
            $values[] = $item;
        }
        return new self(items: $values);
    }

    /**
     * Groups values under strictly typed keys in first-seen group order, keeping member order.
     * 型を区別したキーで値を分類し、グループの初出順と各グループ内の順序を保持します。
     *
     * Calls keyOf once per value in order.
     * 各値につき一回、出現順に分類処理を呼びます。
     *
     * @template G of int|string = never
     * @param callable(T): G $keyOf
     * @return \Catenary\Dict<G, \Catenary\Vec<T>>
     * @throws \Throwable Propagates classifier exceptions unchanged. / 分類処理の例外をそのまま送出します。
     */
    public function groupBy(callable $keyOf): Dict
    {
        $groupKeys = [];
        $groups = [];
        foreach ($this->items as $item) {
            $retained = $item;
            $group = $keyOf($item);
            $stored = Key::encode(key: $group);
            $groupKeys[$stored] = $group;
            $groups[$stored][] = $retained;
        }
        $pairs = [];
        foreach ($groups as $stored => $members) {
            $pairs[] = [$groupKeys[$stored], new self(items: $members)];
        }
        return Dict::fromPairs(pairs: $pairs);
    }

    /**
     * Indexes values by strict keys, rejecting duplicates rather than overwriting.
     * 型を区別するキーで値に索引を付け、重複時は上書きせず拒否します。
     *
     * @template K of array-key
     * @param callable(T): K $keyOf
     * @return \Catenary\Dict<K, T>
     * @throws \InvalidArgumentException For a duplicate key. / キーが重複した場合。
     */
    public function keyBy(callable $keyOf): Dict
    {
        $pairs = [];
        foreach ($this->items as $item) {
            $retained = $item;
            $pairs[] = [$keyOf($item), $retained];
        }
        return Dict::fromPairs(pairs: $pairs);
    }

    /**
     * Returns a stably sorted copy using an explicit comparator.
     * 明示した比較処理を使い、安定ソートしたコピーを返します。
     *
     * @param callable(T, T): int $compare
     * @return \Catenary\Vec<T>
     */
    public function sorted(callable $compare): Vec
    {
        $items = $this->items;
        usort($items, $compare);
        return new self(items: $items);
    }

    /**
     * Returns a stably sorted copy ordered by keys that are computed once per value.
     * 各値につき一回だけ計算したキーで、安定ソートしたコピーを返します。
     *
     * Number keys compare numerically and string keys bytewise; equal keys keep their original order.
     * 数値キーは数値として、文字列キーはバイト列として比較し、キーが等しい値は元の順序を保ちます。
     *
     * @param callable(T): (int|float|string) $keyOf
     * @return \Catenary\Vec<T>
     * @throws \TypeError For keys that mix numbers with strings or have another type.
     *     数値と文字列が混在するキー、または他の型のキーの場合。
     * @throws \InvalidArgumentException For a NAN key. / キーがNANの場合。
     * @throws \Throwable Propagates key function exceptions unchanged. / キー計算の例外をそのまま送出します。
     */
    public function sortedBy(callable $keyOf): Vec
    {
        $keys = [];
        $strings = null;
        foreach ($this->items as $item) {
            $key = self::orderingKey(key: $keyOf($item));
            if ($strings === null) {
                $strings = is_string($key);
            } elseif ($strings !== is_string($key)) {
                throw new TypeError('Ordering keys must be all numbers or all strings.');
            }
            $keys[] = $key;
        }
        asort($keys, $strings === true ? SORT_STRING : SORT_REGULAR);
        $sorted = [];
        foreach ($keys as $index => $key) {
            $sorted[] = $this->items[$index];
        }
        return new self(items: $sorted);
    }

    /**
     * Returns the first value with the smallest key, computing each key once; an empty list yields None.
     * 各キーを一回だけ計算し、最小のキーを持つ最初の値を返します。空リストではNoneを返します。
     *
     * @param callable(T): (int|float|string) $keyOf
     * @return \Catenary\Option<T>
     * @throws \TypeError For keys that mix numbers with strings or have another type.
     *     数値と文字列が混在するキー、または他の型のキーの場合。
     * @throws \InvalidArgumentException For a NAN key. / キーがNANの場合。
     * @throws \Throwable Propagates key function exceptions unchanged. / キー計算の例外をそのまま送出します。
     */
    public function minBy(callable $keyOf): Option
    {
        return $this->extremeBy(keyOf: $keyOf, direction: -1);
    }

    /**
     * Returns the first value with the largest key, computing each key once; an empty list yields None.
     * 各キーを一回だけ計算し、最大のキーを持つ最初の値を返します。空リストではNoneを返します。
     *
     * @param callable(T): (int|float|string) $keyOf
     * @return \Catenary\Option<T>
     * @throws \TypeError For keys that mix numbers with strings or have another type.
     *     数値と文字列が混在するキー、または他の型のキーの場合。
     * @throws \InvalidArgumentException For a NAN key. / キーがNANの場合。
     * @throws \Throwable Propagates key function exceptions unchanged. / キー計算の例外をそのまま送出します。
     */
    public function maxBy(callable $keyOf): Option
    {
        return $this->extremeBy(keyOf: $keyOf, direction: 1);
    }

    /**
     * Creates a lazy stream that traverses this snapshot on each evaluation.
     * 評価のたびにこのスナップショットを走査する遅延ストリームを作成します。
     *
     * @return \Catenary\Stream<T>
     */
    public function stream(): Stream
    {
        return Stream::fromFactory(factory: fn (): array => $this->items);
    }

    /**
     * Scans once for the first value whose key lies furthest in the given direction.
     * 一回の走査で、指定した向きに最も遠いキーを持つ最初の値を探します。
     *
     * @param callable(T): (int|float|string) $keyOf
     * @param int $direction 1 for the largest key, -1 for the smallest. / 最大なら1、最小なら-1。
     * @return \Catenary\Option<T>
     */
    private function extremeBy(callable $keyOf, int $direction): Option
    {
        $bestIndex = 0;
        $bestNumber = 0;
        $bestString = '';
        $strings = null;
        foreach ($this->items as $index => $item) {
            $key = self::orderingKey(key: $keyOf($item));
            if (is_string($key)) {
                if ($strings === false) {
                    throw new TypeError('Ordering keys must be all numbers or all strings.');
                }
                if ($strings === null || strcmp($key, $bestString) * $direction > 0) {
                    $bestString = $key;
                    $bestIndex = $index;
                }
                $strings = true;
            } else {
                if ($strings === true) {
                    throw new TypeError('Ordering keys must be all numbers or all strings.');
                }
                if ($strings === null || ($key <=> $bestNumber) * $direction > 0) {
                    $bestNumber = $key;
                    $bestIndex = $index;
                }
                $strings = false;
            }
        }
        return $strings === null ? Option::none() : Option::some(value: $this->items[$bestIndex]);
    }

    /**
     * Reports whether an iterable is a Vec, whose list can then be read directly instead of through its iterator.
     * iterableがVecかどうかを返します。Vecであれば、イテレータを介さずそのリストを直接読めます。
     *
     * The assertion only restates the argument's own element type: a Vec that is an iterable of U is a Vec<U>.
     * 表明は引数自身の要素型を言い直すだけです。Uのiterableであるvecは、Vec<U>です。
     *
     * @template U
     * @param iterable<mixed, U> $values
     * @return bool
     * @phpstan-assert-if-true \Catenary\Vec<U> $values
     * @psalm-assert-if-true \Catenary\Vec<U> $values
     */
    private static function isVec(iterable $values): bool
    {
        return $values instanceof self;
    }

    /**
     * Accepts a deduplication key only when it is an integer or a string.
     * 整数または文字列の場合だけ、重複判定用のキーとして受け入れます。
     *
     * PHP does not enforce a callback's documented return type, so the key is checked at runtime.
     * PHPはコールバックの文書上の戻り型を強制しないため、キーを実行時に検査します。
     *
     * @param mixed $key
     * @return int|string
     * @throws \TypeError For any other type. / それ以外の型の場合。
     */
    private static function identityKey(mixed $key): int|string
    {
        if (is_int($key) || is_string($key)) {
            return $key;
        }
        throw new TypeError('Deduplication keys must be int or string values.');
    }

    /**
     * Accepts an ordering key only when it is an integer, a non-NAN float or a string.
     * 整数・NANでない浮動小数点数・文字列の場合だけ、並べ替え用のキーとして受け入れます。
     *
     * PHP does not enforce a callback's documented return type, so the key is checked at runtime.
     * PHPはコールバックの文書上の戻り型を強制しないため、キーを実行時に検査します。
     *
     * @param mixed $key
     * @return int|float|string
     * @throws \TypeError For any other type. / それ以外の型の場合。
     * @throws \InvalidArgumentException For NAN. / NANの場合。
     */
    private static function orderingKey(mixed $key): int|float|string
    {
        if (is_int($key) || is_string($key)) {
            return $key;
        }
        if (!is_float($key)) {
            throw new TypeError('Ordering keys must be int, float or string values.');
        }
        if (is_nan($key)) {
            throw new InvalidArgumentException('An ordering key cannot be NAN.');
        }
        return $key;
    }
}
