<?php

declare(strict_types=1);

namespace Catenary;

use Catenary\Internal\Key;
use Countable;
use InvalidArgumentException;
use IteratorAggregate;
use JsonSerializable;
use stdClass;
use Traversable;
use TypeError;

use function array_diff_key;
use function array_intersect_key;
use function array_key_exists;
use function array_key_first;
use function array_keys;
use function array_replace;
use function array_sum;
use function array_values;
use function count;
use function implode;
use function is_float;
use function is_int;
use function is_string;
use function str_starts_with;

/**
 * An insertion-ordered immutable dictionary that distinguishes 1 from '1'.
 * 整数1と文字列'1'を区別する、挿入順を保持した不変辞書です。
 *
 * Iteration yields [key, value] pairs to preserve key types losslessly.
 * キーの型を損なわないよう、走査では[key, value]の組を返します。
 *
 * Values live in one native array under their own keys; only string keys that PHP would turn into integers,
 * and string keys starting with a NUL byte, are stored under an escaped key. Dictionaries with equal entries
 * in equal order hold equal internal state.
 * 値は一つのネイティブ配列に、そのキー自身で保持します。PHPが整数へ変える文字列キーと、NULバイトで始まる文字列キーだけ、
 * 退避したキーで格納します。同じ項目を同じ順序で持つ辞書は、内部状態も等しくなります。
 *
 * @template-covariant K of int|string = never
 * @template-covariant V = never
 * @implements \IteratorAggregate<int, array{K, V}>
 */
final readonly class Dict implements Countable, IteratorAggregate, JsonSerializable
{
    /**
     * Stores values under storage keys, with the exact set of escaped keys and whether an integer key exists.
     * 値を格納用キーで保持し、退避したキーの正確な集合と、整数キーの有無を併せて記録します。
     *
     * @param array<K, V> $values Storage keys stand for K. / 格納用キーがKを表します。
     * @param array<K, K> $originals Every escaped storage key mapped to the string key it stands for.
     *     退避した格納用キーの全てと、それが表す文字列キーの対応。
     * @param bool $ints Whether an integer key is stored. / 整数キーを格納しているか。
     * @return void
     */
    private function __construct(
        private array $values = [],
        private array $originals = [],
        private bool $ints = false,
    ) {
    }

    /**
     * Creates an empty dictionary compatible with any key and value types.
     * 任意のキー型・値型と互換性を持つ空の辞書を作成します。
     *
     * @return \Catenary\Dict<never, never>
     */
    public static function empty(): Dict
    {
        return new self();
    }

    /**
     * Consumes key-value pairs once and rejects duplicate keys and malformed pairs.
     * キーと値の組を一度走査して収集し、重複キーと形の崩れた組を拒否します。
     *
     * @template KNew of int|string = never
     * @template VNew = never
     * @param iterable<mixed, array{KNew, VNew}> $pairs
     * @return ($pairs is array{} ? \Catenary\Dict<never, never> : \Catenary\Dict<KNew, VNew>)
     * @throws \InvalidArgumentException For a duplicate key or an entry that is not a two-element pair.
     *     キーが重複した場合、または二要素の組でない項目を受け取った場合。
     * @throws \TypeError For an entry that is not an array, or a key that is neither an integer nor a string.
     *     配列でない項目、または整数でも文字列でもないキーの場合。
     */
    public static function fromPairs(iterable $pairs): Dict
    {
        if ($pairs === []) {
            return self::empty();
        }
        $values = [];
        $originals = [];
        $ints = false;
        self::collect(pairs: $pairs, values: $values, originals: $originals, ints: $ints, replaceWith: 'with()');
        // collect() checked every pair at runtime; its storage keys stand for the keys of these pairs.
        // collect()が各組を実行時に検査済みです。格納用キーは、これらの組のキーを表します。
        /**
         * @var array<KNew, VNew> $values
         * @var array<KNew, KNew> $originals
         */
        return new self(values: $values, originals: $originals, ints: $ints);
    }

    /**
     * Copies a native array once, keeping the integer and string keys exactly as PHP stores them.
     * ネイティブ配列を一度だけ複製し、PHPが保持している整数キー・文字列キーをそのまま使います。
     *
     * PHP turns a numeric string key such as '1' into an integer key when an array is written, so
     * ['1' => 'a'] yields the integer key 1; build dictionaries that need the string key with fromPairs.
     * PHPは配列への書込み時に'1'のような数値文字列キーを整数キーへ変えるため、['1' => 'a']は整数キー1になります。文字列キーが必要な辞書はfromPairsで構築します。
     *
     * @template KNew of int|string = never
     * @template VNew = never
     * @param array<KNew, VNew> $array
     * @return ($array is array{} ? \Catenary\Dict<never, never> : \Catenary\Dict<KNew, VNew>)
     */
    public static function fromArray(array $array): Dict
    {
        $values = [];
        $originals = [];
        $ints = false;
        foreach ($array as $key => $value) {
            $stored = $key;
            if (is_int($key)) {
                $ints = true;
            } elseif (
                ($key[0] ?? '') === Key::ESCAPE
                || (!isset($key[Key::BEYOND_INTEGER_LENGTH]) && (string) (int) $key === $key)
            ) {
                // The same test as Key::encode. A few PHP functions, such as get_defined_vars(), do return
                // arrays that hold a numeric string key, and writing it back unescaped would make it an integer.
                // Key::encodeと同じ判定です。get_defined_vars()など一部の関数は数値文字列キーを持つ配列を返し、退避せずに書き戻すと整数キーになります。
                $stored = Key::standingFor(key: $key, stored: Key::ESCAPE . $key);
                $originals[$stored] = $key;
            }
            $values[$stored] = $value;
        }
        return new self(values: $values, originals: $originals, ints: $ints);
    }

    /**
     * Returns lossless key-value pairs in insertion order.
     * 型を失わないキーと値の組を挿入順で返します。
     *
     * @return list<array{K, V}>
     */
    public function toPairs(): array
    {
        $pairs = [];
        $originals = $this->originals;
        $escaped = $originals !== [];
        foreach ($this->values as $stored => $value) {
            $pairs[] = [$escaped ? ($originals[$stored] ?? $stored) : $stored, $value];
        }
        return $pairs;
    }

    /**
     * Exports a native array only when PHP preserves every original key type.
     * PHPが全ての元のキー型を保持できる場合だけネイティブ配列へ変換します。
     *
     * Numeric string keys that PHP converts to integers throw even without collisions; use toPairs losslessly.
     * 整数へ変わる文字列キーは衝突がなくても拒否します。型を損なわない変換にはtoPairsを使います。
     *
     * @return array<K, V>
     * @throws \InvalidArgumentException If PHP would change a key's type. / キーの型が変わる場合。
     */
    public function toArray(): array
    {
        if ($this->originals === []) {
            return $this->values;
        }
        $result = [];
        foreach ($this->values as $stored => $value) {
            $key = $this->originals[$stored] ?? $stored;
            if ($key !== $stored && array_key_first([$key => true]) !== $key) {
                throw new InvalidArgumentException('Native arrays would change a key type. Use toPairs() instead.');
            }
            $result[$key] = $value;
        }
        return $result;
    }

    /**
     * Encodes as a JSON object in insertion order, even when empty or keyed 0, 1, 2.
     * 空の場合やキーが0・1・2の場合も含め、挿入順のJSONオブジェクトとして出力します。
     *
     * JSON object keys are strings, so an integer key and a string key with the same digits would collide; that
     * and a key starting with a NUL byte throw instead of dropping an entry. Use toPairs losslessly.
     * JSONオブジェクトのキーは文字列のため、同じ数字の整数キーと文字列キーは衝突します。この場合とNULバイトで始まるキーは、項目を捨てずに例外にします。損失のない変換にはtoPairsを使います。
     *
     * @return \stdClass
     * @throws \InvalidArgumentException If two keys collide or a key cannot be an object member.
     *     キーが衝突する場合、またはオブジェクトのメンバーにできないキーの場合。
     */
    #[\Override]
    public function jsonSerialize(): stdClass
    {
        if ($this->originals === []) {
            return (object) $this->values;
        }
        $members = [];
        foreach ($this->values as $stored => $value) {
            $key = $this->originals[$stored] ?? $stored;
            if ($key !== $stored) {
                if (is_string($key) && str_starts_with($key, Key::ESCAPE)) {
                    throw new InvalidArgumentException(
                        'A key starting with a NUL byte cannot be a JSON object member in PHP. Use toPairs() instead.',
                    );
                }
                if (array_key_exists((int) $key, $this->values)) {
                    throw new InvalidArgumentException(
                        'An integer key and a string key with the same digits collide in JSON. Use toPairs() instead.',
                    );
                }
            }
            $members[$key] = $value;
        }
        return (object) $members;
    }

    /**
     * Iterates over key-value pairs with zero-based sequence indexes.
     * ゼロ始まりの連番でキーと値の組を走査します。
     *
     * @return \Traversable<int, array{K, V}>
     */
    #[\Override]
    public function getIterator(): Traversable
    {
        $originals = $this->originals;
        $escaped = $originals !== [];
        foreach ($this->values as $stored => $value) {
            yield [$escaped ? ($originals[$stored] ?? $stored) : $stored, $value];
        }
    }

    /**
     * Counts all entries in constant time, or visits every entry once to count predicate matches.
     * 述語なしなら定数時間で全件数を返し、指定時は全登録を一回ずつ判定して一致件数を返します。
     *
     * @param (callable(V, K): bool)|null $predicate
     * @return int
     * @throws \Throwable Propagates predicate exceptions unchanged. / 述語の例外をそのまま送出します。
     */
    #[\Override]
    public function count(?callable $predicate = null): int
    {
        if ($predicate === null) {
            return count($this->values);
        }
        $count = 0;
        $originals = $this->originals;
        $escaped = $originals !== [];
        foreach ($this->values as $stored => $value) {
            $key = $escaped ? ($originals[$stored] ?? $stored) : $stored;
            if ($predicate($value, $key)) {
                ++$count;
            }
        }
        return $count;
    }

    /**
     * Checks whether the dictionary has no entries.
     * 辞書に登録値がないかどうかを調べます。
     *
     * @return bool
     */
    public function isEmpty(): bool
    {
        return $this->values === [];
    }

    /**
     * Checks key presence without confusing null values with missing entries.
     * nullの値を欠損と混同せずにキーの存在を調べます。
     *
     * @param int|string $key
     * @return bool
     */
    public function has(int|string $key): bool
    {
        if (
            is_int($key)
            || (!$this->ints && $this->originals === [])
            || $key >= Key::AFTER_DIGITS
            || (isset($key[1]) && $key[0] === '0')
        ) {
            return array_key_exists($key, $this->values);
        }
        if ($this->originals !== [] && array_key_exists(Key::ESCAPE . $key, $this->values)) {
            return true;
        }
        $stored = $this->unescapedSlotOf(key: $key);
        return $stored !== null && array_key_exists($stored, $this->values);
    }

    /**
     * Looks up a strictly typed key and preserves a present null value.
     * キーの型を厳密に区別して検索し、存在するnullを保持します。
     *
     * @return \Catenary\Option<V>
     * @param int|string $key
     */
    public function get(int|string $key): Option
    {
        $stored = $key;
        if (
            is_string($key)
            && ($this->ints || $this->originals !== [])
            && $key < Key::AFTER_DIGITS
            && !(isset($key[1]) && $key[0] === '0')
        ) {
            $escaped = Key::ESCAPE . $key;
            if ($this->originals !== [] && array_key_exists($escaped, $this->values)) {
                return Option::some(value: $this->values[$escaped]);
            }
            $stored = $this->unescapedSlotOf(key: $key);
        }
        return $stored !== null && array_key_exists($stored, $this->values)
            ? Option::some(value: $this->values[$stored])
            : Option::none();
    }

    /**
     * Returns a present value, including null, or the supplied default only when the typed key is absent.
     * 型を区別したキーに値があればnullも保持し、未登録の場合だけ指定した既定値を返します。
     *
     * A callable default is returned as a value and is never invoked by this method.
     * callableの既定値も値としてそのまま返し、このメソッドから呼び出しません。
     *
     * @template D
     * @param int|string $key
     * @param D $default
     * @return V|D
     */
    public function getOrDefault(int|string $key, mixed $default): mixed
    {
        $stored = $key;
        if (
            is_string($key)
            && ($this->ints || $this->originals !== [])
            && $key < Key::AFTER_DIGITS
            && !(isset($key[1]) && $key[0] === '0')
        ) {
            $escaped = Key::ESCAPE . $key;
            if ($this->originals !== [] && array_key_exists($escaped, $this->values)) {
                return $this->values[$escaped];
            }
            $stored = $this->unescapedSlotOf(key: $key);
        }
        return $stored !== null && array_key_exists($stored, $this->values) ? $this->values[$stored] : $default;
    }

    /**
     * Returns the first matching key-value pair, stopping before later entries; no match yields None.
     * 最初に一致したキーと値の組で走査を終了し、一致がなければNoneを返します。
     *
     * A null value remains present inside its pair; the predicate receives value then key in insertion order.
     * nullの値も組の中に保持し、述語には挿入順で値・キーの順に渡します。
     *
     * @param callable(V, K): bool $predicate
     * @return \Catenary\Option<array{K, V}>
     * @throws \Throwable Propagates predicate exceptions unchanged. / 述語の例外をそのまま送出します。
     */
    public function find(callable $predicate): Option
    {
        $originals = $this->originals;
        $escaped = $originals !== [];
        foreach ($this->values as $stored => $value) {
            $key = $escaped ? ($originals[$stored] ?? $stored) : $stored;
            if ($predicate($value, $key)) {
                return Option::some(
                    value: [$escaped ? ($originals[$stored] ?? $stored) : $stored, $this->values[$stored]],
                );
            }
        }
        return Option::none();
    }

    /**
     * Stops at the first accepted entry; empty dictionaries return false without invoking the predicate.
     * 最初の一致で終了し、空辞書では述語を呼ばずfalseを返します。
     *
     * @param callable(V, K): bool $predicate
     * @return bool
     * @throws \Throwable Propagates predicate exceptions unchanged. / 述語の例外をそのまま送出します。
     */
    public function any(callable $predicate): bool
    {
        $originals = $this->originals;
        $escaped = $originals !== [];
        foreach ($this->values as $stored => $value) {
            $key = $escaped ? ($originals[$stored] ?? $stored) : $stored;
            if ($predicate($value, $key)) {
                return true;
            }
        }
        return false;
    }

    /**
     * Stops at the first rejected entry; empty dictionaries return true without invoking the predicate.
     * 最初の不一致で終了し、空辞書では述語を呼ばずtrueを返します。
     *
     * @param callable(V, K): bool $predicate
     * @return bool
     * @throws \Throwable Propagates predicate exceptions unchanged. / 述語の例外をそのまま送出します。
     */
    public function every(callable $predicate): bool
    {
        $originals = $this->originals;
        $escaped = $originals !== [];
        foreach ($this->values as $stored => $value) {
            $key = $escaped ? ($originals[$stored] ?? $stored) : $stored;
            if (!$predicate($value, $key)) {
                return false;
            }
        }
        return true;
    }

    /**
     * Inserts or replaces a value in a new dictionary, preserving existing positions.
     * 新しい辞書へ値を挿入または置換し、既存キーの位置は保持します。
     *
     * @template KAdded of int|string
     * @template VAdded
     * @param KAdded $key
     * @param VAdded $value
     * @return \Catenary\Dict<K|KAdded, V|VAdded>
     */
    public function with(int|string $key, mixed $value): Dict
    {
        $stored = Key::encode(key: $key);
        $values = $this->values;
        $values[$stored] = $value;
        $originals = $this->originals;
        if ($stored !== $key) {
            $originals[$stored] = $key;
        }
        return new self(values: $values, originals: $originals, ints: $this->ints || is_int($key));
    }

    /**
     * Combines dictionaries once, with right-hand values replacing exactly matching typed keys.
     * 二つの辞書を一括結合し、型を含めて一致するキーを右側の値で置換します。
     *
     * Existing left positions stay fixed; new keys follow right insertion order without changing either source.
     * 左側の既存位置を保持し、新規キーを右側の挿入順で追加して、元の両辞書は変更しません。
     *
     * @template KOther of int|string
     * @template VOther
     * @param \Catenary\Dict<KOther, VOther> $other
     * @return \Catenary\Dict<K|KOther, V|VOther>
     */
    public function merge(Dict $other): Dict
    {
        return new self(
            values: array_replace($this->values, $other->values),
            originals: array_replace($this->originals, $other->originals),
            ints: $this->ints || $other->ints,
        );
    }

    /**
     * Removes a key from a new dictionary; an absent key returns this unchanged dictionary.
     * 新しい辞書からキーを除去します。存在しないキーの場合は、変更のないこの辞書をそのまま返します。
     *
     * @return \Catenary\Dict<K, V>
     * @param int|string $key
     */
    public function without(int|string $key): Dict
    {
        $stored = $key;
        if (
            is_string($key)
            && ($this->ints || $this->originals !== [])
            && $key < Key::AFTER_DIGITS
            && !(isset($key[1]) && $key[0] === '0')
        ) {
            $escaped = Key::ESCAPE . $key;
            $stored = array_key_exists($escaped, $this->values) ? $escaped : $this->unescapedSlotOf(key: $key);
        }
        if ($stored === null || !array_key_exists($stored, $this->values)) {
            return $this;
        }
        // Rebuilding, rather than unsetting in a copy, keeps PHP's next append index in step with the keys left.
        // 複製に対するunsetではなく再構築することで、PHPの次の追加位置を、残ったキーに合った値に保ちます。
        return self::subset(
            values: array_diff_key($this->values, [$stored => true]),
            originals: $this->originals,
            ints: $this->ints,
        );
    }

    /**
     * Eagerly tests each entry once and retains matching values with their original typed keys and order.
     * 各項目を即時に一回判定し、一致した値を元のキー型と順序のまま保持します。
     *
     * @param callable(V, K): bool $predicate
     * @return \Catenary\Dict<K, V>
     * @throws \Throwable Propagates predicate exceptions unchanged. / 述語の例外をそのまま送出します。
     */
    public function filter(callable $predicate): Dict
    {
        $values = [];
        $originals = $this->originals;
        $escaped = $originals !== [];
        foreach ($this->values as $stored => $value) {
            $key = $escaped ? ($originals[$stored] ?? $stored) : $stored;
            $retained = $value;
            if ($predicate($value, $key)) {
                $values[$stored] = $retained;
            }
        }
        return self::subset(values: $values, originals: $originals, ints: $this->ints);
    }

    /**
     * Groups original dictionaries by strictly typed keys in first-seen group order.
     * 型を区別したキーで辞書を分類し、グループの初出順と各登録の元のキー・順序を保持します。
     *
     * Calls keyOf once per entry with value then key; builds each group without repeated immutable copies.
     * 値・キーの順で各登録を一回分類し、不変辞書の反復コピーをせずグループを構築します。
     *
     * @template G of int|string = never
     * @param callable(V, K): G $keyOf
     * @return \Catenary\Dict<G, \Catenary\Dict<K, V>>
     * @throws \Throwable Propagates classifier exceptions unchanged. / 分類処理の例外をそのまま送出します。
     */
    public function groupBy(callable $keyOf): Dict
    {
        $groupKeys = [];
        $members = [];
        $escapedMembers = [];
        $originals = $this->originals;
        $escaped = $originals !== [];
        foreach ($this->values as $stored => $value) {
            $key = $escaped ? ($originals[$stored] ?? $stored) : $stored;
            $retained = $value;
            $group = $keyOf($value, $key);
            $storedGroup = Key::encode(key: $group);
            $groupKeys[$storedGroup] = $group;
            $members[$storedGroup][$stored] = $retained;
            if ($escaped && isset($originals[$stored])) {
                $escapedMembers[$storedGroup][$stored] = $originals[$stored];
            }
        }
        $pairs = [];
        foreach ($members as $storedGroup => $values) {
            $pairs[] = [
                $groupKeys[$storedGroup],
                self::subset(values: $values, originals: $escapedMembers[$storedGroup] ?? [], ints: $this->ints),
            ];
        }
        return self::fromPairs(pairs: $pairs);
    }

    /**
     * Splits original entries into accepted and rejected dictionaries with one ordered predicate pass.
     * 挿入順の一回の判定で元の登録を合致・非合致の二辞書へ分け、キー型と値を保持します。
     *
     * @param callable(V, K): bool $predicate
     * @return array{\Catenary\Dict<K, V>, \Catenary\Dict<K, V>}
     * @throws \Throwable Propagates predicate exceptions unchanged. / 述語の例外をそのまま送出します。
     */
    public function partition(callable $predicate): array
    {
        $accepted = [];
        $rejected = [];
        $originals = $this->originals;
        $escaped = $originals !== [];
        foreach ($this->values as $stored => $value) {
            $key = $escaped ? ($originals[$stored] ?? $stored) : $stored;
            $retained = $value;
            if ($predicate($value, $key)) {
                $accepted[$stored] = $retained;
            } else {
                $rejected[$stored] = $retained;
            }
        }
        return [
            self::subset(values: $accepted, originals: $originals, ints: $this->ints),
            self::subset(values: $rejected, originals: $originals, ints: $this->ints),
        ];
    }

    /**
     * Eagerly flattens one level of mapped key-value pairs in source and inner traversal order.
     * 変換したキーと値の組を一段だけ即時に平坦化し、元の挿入順と内側の走査順を保持します。
     *
     * Every mapped iterable is consumed once; duplicate typed keys throw rather than overwrite.
     * 各変換結果を一度だけ走査し、型まで同じ重複キーは上書きせず例外にします。
     *
     * @template KNew of int|string = never
     * @template VNew = never
     * @param callable(V, K): iterable<mixed, array{KNew, VNew}> $mapper
     * @return ($mapper is (callable(never, never): array{})
     *     ? \Catenary\Dict<never, never> : \Catenary\Dict<KNew, VNew>)
     * @throws \InvalidArgumentException For duplicate output keys or an entry that is not a two-element pair.
     *     出力キーが重複した場合、または二要素の組でない項目を受け取った場合。
     * @throws \TypeError For a mapper result that is not iterable, an entry that is not an array, or a key that
     *     is neither an integer nor a string.
     *     変換結果がiterableでない場合、配列でない項目の場合、または整数でも文字列でもないキーの場合。
     * @throws \Throwable Propagates mapper and iterable exceptions unchanged. / 変換・走査の例外をそのまま送出します。
     */
    public function flatMap(callable $mapper): Dict
    {
        $values = [];
        $newOriginals = [];
        $ints = false;
        $originals = $this->originals;
        $escaped = $originals !== [];
        foreach ($this->values as $stored => $value) {
            $key = $escaped ? ($originals[$stored] ?? $stored) : $stored;
            self::collect(
                pairs: $mapper($value, $key),
                values: $values,
                originals: $newOriginals,
                ints: $ints,
                replaceWith: 'merge()',
            );
        }
        // collect() checked every pair at runtime; its storage keys stand for the keys of the mapped pairs.
        // collect()が各組を実行時に検査済みです。格納用キーは、変換結果の組のキーを表します。
        /**
         * @var array<KNew, VNew> $values
         * @var array<KNew, KNew> $newOriginals
         */
        return new self(values: $values, originals: $newOriginals, ints: $ints);
    }

    /**
     * Transforms values with their keys while preserving key types and order.
     * キーとともに値を変換し、キーの型と順序は保持します。
     *
     * @template U
     * @param callable(V, K): U $mapper
     * @return \Catenary\Dict<K, U>
     */
    public function mapValues(callable $mapper): Dict
    {
        $values = [];
        $originals = $this->originals;
        $escaped = $originals !== [];
        foreach ($this->values as $stored => $value) {
            $key = $escaped ? ($originals[$stored] ?? $stored) : $stored;
            $values[$stored] = $mapper($value, $key);
        }
        return new self(values: $values, originals: $originals, ints: $this->ints);
    }

    /**
     * Folds once in insertion order, passing accumulator, value and key; empty dictionaries return the initial value.
     * 挿入順で一度集約し累積値・値・キーを渡します。空辞書では初期値をそのまま返します。
     *
     * @template A
     * @template B
     * @param A $initial
     * @param callable(A|B, V, K): B $reducer
     * @return A|B
     * @throws \Throwable Propagates reducer exceptions unchanged. / 集約処理の例外をそのまま送出します。
     */
    public function fold(mixed $initial, callable $reducer): mixed
    {
        $accumulator = $initial;
        $originals = $this->originals;
        $escaped = $originals !== [];
        foreach ($this->values as $stored => $value) {
            $key = $escaped ? ($originals[$stored] ?? $stored) : $stored;
            $accumulator = $reducer($accumulator, $value, $key);
        }
        return $accumulator;
    }

    /**
     * Adds numeric values in insertion order, returning integer zero for an empty dictionary.
     * 挿入順に数値を加算し、空辞書では整数のゼロを返します。
     *
     * Accepts only int and float values; native floating-point and integer-overflow behavior is preserved.
     * intとfloatの値だけを受け入れ、浮動小数点と整数オーバーフローはPHP本来の計算に従います。
     *
     * @return int|float
     * @throws \TypeError For any non-numeric value, including numeric strings. / 数値文字列を含む非数値型の場合。
     */
    public function sum(): int|float
    {
        foreach ($this->values as $value) {
            if (!is_int($value) && !is_float($value)) {
                throw new TypeError('Dict::sum() accepts only int and float values.');
            }
        }
        // Every value is a number now, so PHP's own summation adds them in insertion order.
        // 全ての値が数値だと確認済みのため、PHP自身の合計処理が挿入順に加算します。
        return array_sum($this->values);
    }

    /**
     * Formats entries once in insertion order and joins them with an explicit separator and wrappers.
     * 挿入順に各登録を一回整形し、指定した区切り文字・接頭辞・接尾辞で結合します。
     *
     * The formatter receives value then key; empty dictionaries return prefix plus suffix without calling it.
     * 整形処理には値・キーの順で渡し、空辞書では呼び出さず接頭辞と接尾辞だけを返します。
     *
     * @param callable(V, K): string $formatter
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
        $originals = $this->originals;
        $escaped = $originals !== [];
        foreach ($this->values as $stored => $value) {
            $key = $escaped ? ($originals[$stored] ?? $stored) : $stored;
            $parts[] = $formatter($value, $key);
        }
        return $prefix . implode($separator, $parts) . $suffix;
    }

    /**
     * Returns keys in their insertion order, retaining their original types.
     * 元の型を維持したキーを挿入順で返します。
     *
     * @return \Catenary\Vec<K>
     */
    public function keys(): Vec
    {
        if ($this->originals === []) {
            return Vec::fromIterable(items: array_keys($this->values));
        }
        $keys = [];
        foreach ($this->values as $stored => $value) {
            $keys[] = $this->originals[$stored] ?? $stored;
        }
        return Vec::fromIterable(items: $keys);
    }

    /**
     * Returns values in their keys' insertion order.
     * 対応するキーの挿入順に値を返します。
     *
     * @return \Catenary\Vec<V>
     */
    public function values(): Vec
    {
        return Vec::fromIterable(items: array_values($this->values));
    }

    /**
     * Returns the unescaped storage key that could hold a string key, or null when no such slot can hold it.
     * 文字列キーを保持し得る、退避していない格納用キーを返します。そのような位置がなければnullを返します。
     *
     * Call it after the escaped slot missed, and only once integer or escaped keys exist: a native lookup could
     * then land on the integer with the same digits, or on the escaped form of another key.
     * 退避した位置に無かった後、かつ整数キーまたは退避したキーがある場合にだけ呼びます。その場合、ネイティブ配列の検索は同じ数字の整数キーや、別のキーの退避した形に当たり得ます。
     *
     * Lookups skip this path for a string that can be neither escaped nor read as an integer: one that sorts at
     * or after Key::AFTER_DIGITS, or one of two or more characters that starts with '0'.
     * 退避の対象にも整数にもなり得ない文字列では、検索はこの経路を通りません。Key::AFTER_DIGITS以降に並ぶ文字列と、'0'で始まる二文字以上の文字列が該当します。
     *
     * @param string $key
     * @return string|null
     */
    private function unescapedSlotOf(string $key): ?string
    {
        if (isset($this->originals[$key])) {
            return null;
        }
        // With integer keys present, a string PHP reads as an integer would land on that integer's slot.
        // 整数キーがある場合、PHPが整数として読む文字列は、その整数の位置に当たります。
        if ($this->ints && !isset($key[Key::BEYOND_INTEGER_LENGTH]) && (string) (int) $key === $key) {
            return null;
        }
        return $key;
    }

    /**
     * Wraps storage taken from one dictionary, keeping exactly the escaped keys and integer flag that remain.
     * 一つの辞書から取り出した格納内容を包み、残っている退避キーと整数キーの有無を正確に保ちます。
     *
     * Costs one pass over the source's escaped keys, plus a scan that stops at the first integer key.
     * 元の辞書の退避キーを一回走査し、加えて最初の整数キーで止まる走査を行います。
     *
     * @template KKept of int|string
     * @template VKept
     * @param array<KKept, VKept> $values Entries under their storage keys. / 格納用キーのままの項目。
     * @param array<KKept, KKept> $originals The source's escaped keys. / 元の辞書の退避キー。
     * @param bool $ints Whether the source stored an integer key. / 元の辞書が整数キーを格納していたか。
     * @return \Catenary\Dict<KKept, VKept>
     */
    private static function subset(array $values, array $originals, bool $ints): Dict
    {
        if ($ints) {
            $ints = false;
            foreach ($values as $stored => $value) {
                if (is_int($stored)) {
                    $ints = true;
                    break;
                }
            }
        }
        return new self(
            values: $values,
            originals: $originals === [] ? [] : array_intersect_key($originals, $values),
            ints: $ints,
        );
    }

    /**
     * Adds pairs to storage under construction, rejecting malformed pairs and duplicate typed keys.
     * 構築中の格納内容へ組を追加し、形の崩れた組と型まで同じ重複キーを拒否します。
     *
     * PHP does not enforce the documented pair shape for callers, so every entry is checked here at runtime.
     * The storage is therefore loosely typed inside; the builders declare it under the types of their pairs.
     * PHPは文書上の組の形を呼出し側へ強制しないため、ここで各項目を実行時に検査します。そのため内部では緩い型の格納内容を扱い、構築処理が組の型として宣言します。
     *
     * @template TElement
     * @param iterable<mixed, array<int, TElement>> $pairs
     * @param array<int|string, TElement> $values
     * @param array<int|string, int|string> $originals
     * @param bool $ints
     * @param string $replaceWith The operation to name when a key repeats. / キー重複時に案内する操作名。
     * @param-out array<int|string, TElement> $values
     * @param-out array<int|string, int|string> $originals
     * @param-out bool $ints
     * @return void
     * @throws \InvalidArgumentException For a duplicate key or an entry that is not a two-element pair.
     *     キーが重複した場合、または二要素の組でない項目を受け取った場合。
     * @throws \TypeError For an entry that is not an array, or a key that is neither an integer nor a string.
     *     配列でない項目、または整数でも文字列でもないキーの場合。
     */
    private static function collect(
        iterable $pairs,
        array &$values,
        array &$originals,
        bool &$ints,
        string $replaceWith,
    ): void {
        foreach ($pairs as $pair) {
            // array_key_exists() comes first: it raises a TypeError for anything that is not an array.
            // array_key_existsを先に評価します。配列でない値に対してTypeErrorを送出するためです。
            if (!array_key_exists(0, $pair) || !array_key_exists(1, $pair) || count($pair) !== 2) {
                throw new InvalidArgumentException(
                    'Each dictionary entry must be a [key, value] pair of two elements.',
                );
            }
            $key = $pair[0];
            if (is_int($key)) {
                $ints = true;
            } elseif (!is_string($key)) {
                throw new TypeError('Dictionary keys must be int or string values.');
            } elseif (
                ($key[0] ?? '') === Key::ESCAPE
                || (!isset($key[Key::BEYOND_INTEGER_LENGTH]) && (string) (int) $key === $key)
            ) {
                // The same test as Key::encode, inlined so that building costs no call per key.
                // Key::encodeと同じ判定です。構築時にキーごとの呼出しが発生しないようインライン化しています。
                $original = $key;
                $key = Key::ESCAPE . $key;
                $originals[$key] = $original;
            }
            if (array_key_exists($key, $values)) {
                throw new InvalidArgumentException(
                    'Duplicate dictionary key. Use ' . $replaceWith . ' for explicit replacement.',
                );
            }
            $values[$key] = $pair[1];
        }
    }
}
