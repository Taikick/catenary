# Catenary

[![CI](https://github.com/Taikick/catenary/actions/workflows/ci.yml/badge.svg)](https://github.com/Taikick/catenary/actions/workflows/ci.yml)
[日本語](README.md)

Typed method chains for PHP arrays and iterables: transform, filter, search and aggregate values, and express missing values with `Option`.

**PHP 8.3+, MIT licensed, zero runtime dependencies.** PHPStan and Psalm inference is covered by tests. No framework integration is required.

**Latest release: `v0.3.0` (2026-11-25).** This is a pre-1.0 API: minor versions may introduce breaking changes, while patches remain compatible. The package is not registered on Packagist; install the tagged version using the VCS configuration below. Existing users should read the [rename migration guide](docs/migration-to-catenary.md#english).

The `main` branch contains unreleased changes made after `v0.3.0`. Sections that describe them are marked "Unreleased". See the [changelog](CHANGELOG.md) for the full list.

## Transform and filter values

```php
use Catenary\Vec;

$numbers = Vec::of(1, 2, 3, 4);

$result = $numbers
    ->filter(predicate: fn (int $number): bool => $number % 2 === 0)
    ->map(mapper: fn (int $number): int => $number * 10);

$result->toList();  // [20, 40]
$numbers->toList(); // [1, 2, 3, 4]: the original is unchanged

$total = $result->fold(initial: 0, reducer: fn (int $sum, int $number): int => $sum + $number);
// 60
```

`Vec` is an ordered list. `map` transforms each value, `filter` retains matching values, and `fold` aggregates from an initial value. These operations evaluate immediately. Use `Vec::fromIterable(items: $items)` to collect an array or generator; input keys are discarded and indexes start at zero.

| Type | Responsibility |
| --- | --- |
| `Vec<T>` | Eager ordered lists; transformations leave the original unchanged. |
| `Option<T>` | Presence or absence, including the distinction between a present `null` and no value. |
| `Dict<K, V>` | Insertion-ordered dictionaries with distinct integer and string keys. |
| `Stream<T>` | Lazy generation and transformation, consuming only the requested range. |

## Search and test conditions

```php
use Catenary\Vec;

$numbers = Vec::of(2, 5, 8);

$found = $numbers->find(predicate: fn (int $number): bool => $number > 5);
$found->getOrElse(fallback: fn (): int => 0); // 8

$numbers->any(predicate: fn (int $number): bool => $number > 10); // false
$numbers->every(predicate: fn (int $number): bool => $number > 0); // true
$numbers->last()->getOrThrow(); // 8
```

`find` returns the first match as an `Option`, or `None` if nothing matches. `any` stops at the first match; `every` stops at the first failure. On an empty list, `find`, `first` and `last` return `None`, `any` returns `false`, and `every` returns `true`; predicates are never called.

`first`, `last` and `at` preserve a present `null`. Passing an existing `Vec` to `Vec::fromIterable(items: $vec)` returns that same instance.

## Aggregate, group and order

Unreleased: the operations in this section are on `main` and are not part of the latest tag, `v0.3.0`.

```php
use Catenary\Vec;

$lines = Vec::of(
    ['sku' => 'A-1', 'category' => 'book', 'price' => 1200],
    ['sku' => 'B-7', 'category' => 'food', 'price' => 300],
    ['sku' => 'A-2', 'category' => 'book', 'price' => 800],
);

$lines->count(predicate: fn (array $line): bool => $line['price'] >= 800); // 2
$lines->map(mapper: fn (array $line): int => $line['price'])->sum();       // 2300

$byCategory = $lines->groupBy(keyOf: fn (array $line): string => $line['category']);
$byCategory->keys()->toList();                        // ['book', 'food']
$byCategory->get(key: 'book')->getOrThrow()->count(); // 2

$lines->minBy(keyOf: fn (array $line): int => $line['price'])->getOrThrow()['sku']; // 'B-7'
$lines->sortedBy(keyOf: fn (array $line): int => $line['price'])
    ->map(mapper: fn (array $line): string => $line['sku'])
    ->mkString(formatter: fn (string $sku): string => $sku, separator: ', '); // 'B-7, A-2, A-1'

Vec::of(3, 1, 3, 2, 1)->unique()->toList();                                           // [3, 1, 2]
Vec::of(1, 2, 3)->reduce(reducer: fn (int $a, int $b): int => $a * $b)->getOrThrow(); // 6
Vec::of(1, 2, 3)->zip(other: ['a', 'b'])->toList();                                   // [[1, 'a'], [2, 'b']]
Vec::of(1, 2, 5, 1)->takeWhile(predicate: fn (int $n): bool => $n < 3)->toList();     // [1, 2]
Vec::of(1, 2, 3)->reversed()->toList();                                               // [3, 2, 1]
Vec::of(1, '1')->contains(value: '1');                                                // true
Vec::of(1)->contains(value: '1');                                                     // false
```

`groupBy` returns `Dict<GroupKey, Vec<OriginalValue>>`. Groups appear in first-seen order and each group keeps the original order. Integer group key `1` and string group key `'1'` are separate groups.

`sum()` adds only int/float values, returning integer zero on empty and throwing `TypeError` for nonnumeric values. `reduce` combines values from the first one without an initial value and returns `None` for an empty list. `count` with a predicate tests every value once; without arguments it still returns the size in constant time. `mkString` requires an explicit string formatter.

`sortedBy`, `minBy` and `maxBy` compute each value's key once. Number keys compare numerically and string keys bytewise, so the string `'10'` sorts before `'9'`; return a number key to order numerically. Keys that mix numbers with strings throw `TypeError`, and a `NAN` key throws `InvalidArgumentException`. `sortedBy` keeps the order of equal keys; `minBy` and `maxBy` return the first of equal keys. Use `sorted` to supply your own comparison.

`unique()` keeps the first occurrence of each integer or string value, distinguishing their types. Values of any other type throw `TypeError`; use `uniqueBy` with an explicit key for those. `contains` compares with `===`. To find a value object by its own equality, use `any`.

`zip` stops at the shorter length and does not read the other iterable beyond it. `takeWhile` keeps the leading values that satisfy the condition and `dropWhile` skips them; neither tests a value after the first rejection.

## Handle absent values

```php
use Catenary\Option;
use Catenary\Vec;

$names = Vec::of(' Ada ', '', ' Grace ')
    ->map(mapper: 'trim')
    ->filterMap(mapper: fn (string $name) => $name === '' ? Option::none() : Option::some(value: $name))
    ->map(mapper: 'strtoupper');

$names->toList(); // ['ADA', 'GRACE']
$names->first()->getOrElse(fallback: fn (): string => 'UNKNOWN'); // 'ADA'

Option::some(value: null)->isSome();                         // true
Option::fromNullable(value: null)->isNone();                 // true
Option::some(value: 1)->map(mapper: fn () => null)->isSome();         // true
Option::some(value: 1)->mapNullable(mapper: fn () => null)->isNone();  // true
```

`filterMap` keeps the values of `Some` results. `Option::map` preserves a resulting `null`; `mapNullable` turns a resulting `null` into absence.

Value callbacks are not called on absence. `getOrElse` evaluates its fallback only when absent. `fold($ifNone, $ifSome)` evaluates exactly one branch. `getOrThrow` also accepts a lazily invoked exception factory.

The following three methods are unreleased (on `main`, not part of `v0.3.0`).

```php
use Catenary\Option;

$email = Option::fromNullable(value: $row['email'] ?? null);

$email->getOrNull();                      // the value, or null when absent
$email->getOrDefault(default: 'unknown'); // the value, or the default only when absent
$email->orElse(alternative: fn (): Option => Option::fromNullable(value: $row['contact'] ?? null));

Option::some(value: null)->getOrDefault(default: 'unknown'); // null: a present null is not replaced
```

Use `getOrNull` at boundaries that take nullable arguments or DTO fields. A present `null` and absence both read as `null`, so use `fold` where the difference matters. `getOrDefault` never invokes a callable default. `orElse` evaluates the alternative `Option` only on absence.

## Preserve key types

```php
use Catenary\Dict;

$labels = Dict::fromPairs(pairs: [[1, 'integer key'], ['1', 'string key'], ['memo', null]]);

$labels->get(key: 1)->getOrThrow();     // 'integer key'
$labels->get(key: '1')->getOrThrow();   // 'string key'
$labels->get(key: 'memo')->isSome();    // true
$labels->get(key: 'missing')->isNone(); // true

$updated = $labels->with(key: 'memo', value: 'added');
$labels->get(key: 'memo')->getOrThrow(); // null: the original is unchanged
```

`Dict::fromPairs` and `Vec::keyBy` reject duplicate keys with `InvalidArgumentException`. Use `with` for replacement; the existing key keeps its position. Iteration and `toPairs()` produce `[key, value]` pairs, preserving the distinction between integer `1` and string `'1'`.

### Build from an array

Unreleased: `fromArray` and the pair checks are on `main` and are not part of `v0.3.0`.

```php
use Catenary\Dict;

$prices = Dict::fromArray(array: ['apple' => 120, 'pear' => 90]);

$prices->get(key: 'apple')->getOrThrow(); // 120
$prices->toArray();                       // ['apple' => 120, 'pear' => 90]

Dict::fromArray(array: [10 => 'a'])->has(key: '10'); // false: an array's integer key stays an integer key
```

`fromArray` takes the keys and values of a PHP array as they are, in one pass. It builds no pairs, so it does less work than `fromPairs`. PHP turns a numeric string key such as `'1'` into an integer key when an array is written, so `['1' => 'a']` yields a dictionary with the integer key `1`; build dictionaries that need the string key `'1'` with `fromPairs`.

`fromPairs` and `flatMap` also check their entries at runtime. An array that is not a two-element `[key, value]` pair throws `InvalidArgumentException`; an entry that is not an array, or a key that is neither an integer nor a string, throws `TypeError`. A pair with a missing or an extra element is never accepted by guessing.

### Filter, search, fold and merge dictionaries

These six methods were added in `v0.2.0`.

```php
use Catenary\Dict;

$amounts = Dict::fromPairs(pairs: [[1, 100], ['1', 200], ['extra', 50]]);

$amounts->filter(predicate: fn (int $amount, int|string $key): bool => $amount >= 100)
    ->toPairs(); // [[1, 100], ['1', 200]]
$amounts->find(predicate: fn (int $amount, int|string $key): bool => $key === '1')
    ->getOrThrow(); // ['1', 200]: preserves the key as well as its value
$amounts->any(predicate: fn (int $amount): bool => $amount > 150);   // true
$amounts->every(predicate: fn (int $amount): bool => $amount > 0);   // true
$amounts->fold(
    initial: 0,
    reducer: fn (int $total, int $amount, int|string $key): int => $total + $amount,
); // 350

$amounts->merge(other: Dict::fromPairs(pairs: [['1', 250], ['new', 75]]))
    ->toPairs(); // [[1, 100], ['1', 250], ['extra', 50], ['new', 75]]
```

Predicates receive value then key. `filter` visits all entries; `find`, `any` and `every` visit entries in insertion order until the result is known. On an empty dictionary they return an empty Dict, None, false and true respectively, without invoking the predicate. `find` returns `Option<array{K, V}>`, preserving a matching null value as `Some([key, null])`. The third reducer argument of `fold` is the key; an empty dictionary returns the exact initial value.

`merge` takes the right-hand value for each matching typed key while keeping its original left-hand position. New keys append in right-hand order, and neither input dictionary changes. See the [API contracts](docs/contracts.md#dictキーの型を区別する辞書) for evaluation counts, types and complexity.

### Group, expand and export dictionaries

These eight APIs were added or extended in `v0.3.0`.

```php
use Catenary\Dict;

$amounts = Dict::fromPairs(pairs: [['base', 100], ['extra', 50], ['refund', -20]]);

$amounts->groupBy(keyOf: fn (int $amount): string => $amount >= 0 ? 'income' : 'refund')
    ->get(key: 'income')->getOrThrow()->toPairs(); // [['base', 100], ['extra', 50]]
[$income, $refund] = $amounts->partition(predicate: fn (int $amount): bool => $amount >= 0);
$income->toPairs(); // [['base', 100], ['extra', 50]]
$refund->toPairs(); // [['refund', -20]]

$amounts->flatMap(mapper: fn (int $amount, string $key): array => [
    [$key, $amount],
    [$key . ':double', $amount * 2],
])->toPairs(); // [['base', 100], ['base:double', 200], ['extra', 50], ...]

$amounts->count(predicate: fn (int $amount): bool => $amount > 0); // 2
$amounts->sum(); // 130
$amounts->mkString(
    formatter: fn (int $amount, string $key): string => $key . '=' . $amount,
    separator: ', ',
    prefix: '[',
    suffix: ']',
); // '[base=100, extra=50, refund=-20]'
$amounts->toArray(); // ['base' => 100, 'extra' => 50, 'refund' => -20]
$amounts->getOrDefault(key: 'missing', default: 0); // 0

Dict::fromPairs(pairs: [['memo', null]])->getOrDefault(key: 'memo', default: 'missing'); // null
```

`groupBy` returns `Dict<GroupKey, Dict<OriginalKey, OriginalValue>>`. Groups appear in first-seen order; each inner dictionary preserves original keys, insertion order and null values. `partition` returns accepted and rejected dictionaries without losing keys. Each callback receives value then key, once per entry.

`flatMap` eagerly flattens one level of an `iterable` of `[key, value]` pairs. Mappers may return a list of pairs, a generator or a Dict. Return pairs such as `[['key', $value]]`, not a plain associative array. Repeating the same strictly typed key throws `InvalidArgumentException` instead of silently replacing a value.

Argument-free `count()` and PHP's `count($dict)` still return the size in constant time. With a predicate, every entry is tested once. `sum()` adds only int/float values in insertion order, returning integer zero on empty and throwing `TypeError` for nonnumeric values. Numeric strings, bool and null are not coerced. Its return type is `int|float` because integer overflow may produce a float. `mkString` requires an explicit string formatter and returns just prefix plus suffix on empty.

`toArray()` rejects conversions that would change a key's type. For example, PHP arrays turn the string key `'1'` into integer 1, so even that key alone causes `InvalidArgumentException`. Use `toPairs()` for lossless storage or transport of such keys. `getOrDefault` uses its default only when the key is missing, preserving present null values. A callable default is returned as a value, never invoked. For lazy defaults, use the existing `get(...)->getOrElse(...)` chain.

## Generate values on demand

```php
use Catenary\Stream;

$stream = Stream::fromFactory(factory: function (): Generator {
    for ($number = 0; ; ++$number) {
        yield $number;
    }
});

$snapshot = $stream
    ->map(mapper: fn (int $number): int => $number * 2)
    ->take(count: 3)
    ->toVec();

$snapshot->toList(); // [0, 2, 4]
```

The factory must return a fresh iterable on each invocation. Do not return a previously created generator. Every terminal operation starts a traversal: side effects may run again, and external data may have changed. Call `toVec()` once when a reusable snapshot is needed.

`take(0)` does not open the source. `first` and `isEmpty` inspect at most one **output** value. An upstream `filter` may scan many inputs or never terminate on an infinite source with no match. `fold` and `toVec` require finite output. Release source resources in generator `finally` blocks.

The following four methods are unreleased (on `main`, not part of `v0.3.0`).

```php
$stream->takeWhile(predicate: fn (int $number): bool => $number * $number < 50)
    ->toVec()->toList(); // [0, 1, 2, 3, 4, 5, 6, 7]

$stream->find(predicate: fn (int $number): bool => $number > 0 && $number % 7 === 0)
    ->getOrThrow(); // 7

$stream->chunk(size: 3)->take(count: 2)
    ->map(mapper: fn (Vec $chunk): array => $chunk->toList())
    ->toVec()->toList(); // [[0, 1, 2], [3, 4, 5]]
```

`takeWhile` bounds an unbounded source by a condition. The first rejected value is read but not yielded, and nothing after it is read. `dropWhile` skips the leading accepted values and yields the rest untested. `find` stops reading at the first accepted output. `chunk` groups values into `Vec` chunks and yields each as soon as it is full, which suits batch work such as saving a fixed number of rows at a time.

## Encode as JSON

Unreleased: this behavior is on `main`; in `v0.3.0`, `json_encode` produces `{}`.

```php
use Catenary\Dict;
use Catenary\Option;
use Catenary\Vec;

json_encode(Vec::of(1, 2));                                  // [1,2]
json_encode(Dict::fromArray(array: ['a' => 1]));             // {"a":1}
json_encode(Dict::fromArray(array: [10 => 'x', 20 => 'y'])); // {"10":"x","20":"y"}
json_encode(Dict::empty());                                  // {}
json_encode(Option::some(value: 5));                         // 5
json_encode(Option::none());                                 // null
```

A `Vec` becomes a JSON array, even when empty. A `Dict` becomes a JSON object, even when empty or keyed 0, 1, 2. An `Option` encodes a present value as itself and absence as `null`; JSON cannot distinguish `Some(null)` from `None`.

JSON object keys are strings. A `Dict` holding both integer `1` and string `'1'` would collide, so it throws `InvalidArgumentException`. A key starting with a NUL byte is rejected too, because PHP cannot emit it as an object member. Use `toPairs()` to output such keys losslessly. `Stream` is not covered: materialize it with `toVec()` first.

## Use in a domain model

`Vec` and `Dict` are `final`. A domain collection wraps them and holds the rules, instead of extending them.

```php
use Catenary\Option;
use Catenary\Vec;

final readonly class OrderLines
{
    /** @param Vec<OrderLine> $lines */
    private function __construct(private Vec $lines)
    {
    }

    public static function empty(): self
    {
        return new self(lines: Vec::empty());
    }

    public function add(OrderLine $line): self
    {
        if ($this->lines->any(predicate: fn (OrderLine $each): bool => $each->sku === $line->sku)) {
            throw new DomainException('The SKU is already in this order.');
        }
        return new self(lines: $this->lines->append(value: $line));
    }

    public function total(): int
    {
        return $this->lines->fold(
            initial: 0,
            reducer: fn (int $sum, OrderLine $line): int => $sum + $line->subtotal(),
        );
    }

    /** @return Option<OrderLine> */
    public function find(string $sku): Option
    {
        return $this->lines->find(predicate: fn (OrderLine $line): bool => $line->sku === $sku);
    }
}
```

- **Keep the rules in the wrapper.** Invariants such as "no duplicates" or an upper bound belong to the constructor and the changing methods of the class that wraps the `Vec`. The `Vec` itself does not inspect its elements.
- **Return `Option` when a value may be missing.** Callers choose between `getOrThrow(fn () => new OrderLineNotFound(...))` and `getOrNull()` for a nullable boundary.
- **Convert explicitly at boundaries.** For storage, responses and other libraries, convert to PHP arrays with `toList()`, `toArray()` or `toPairs()`.
- **Make elements immutable values.** Container immutability is shallow, so use `readonly` value objects as elements.
- **Check types with static analysis.** Element types are not checked at runtime, so enable PHPStan or Psalm in the consuming project as well.

A complete runnable version of this shape is in [examples/first-class-collection.php](examples/first-class-collection.php) and [examples/Ordering](examples/Ordering); it also uses the unreleased `groupBy`, `maxBy` and `sortedBy`.

## Installation

Add the VCS repository and tagged-version requirement to the consuming project's `composer.json`, preserving unrelated requirements and repository settings. Publishing a GitHub tag and registering on Packagist are separate operations.

```json
{
    "repositories": [
        {"type": "vcs", "url": "https://github.com/Taikick/catenary"}
    ],
    "require": {"catenary/collections": "^0.3.0"}
}
```

```sh
composer update catenary/collections --with-dependencies
```

`^0.3.0` allows versions from `0.3.0` up to, but excluding, `0.4.0`. Composer classifies the suffix-free `v0.3.0` tag as `stable`. API compatibility follows the [pre-1.0 policy](CONTRIBUTING.md#compatibility--互換性). Review and commit the resulting `composer.lock`; use `composer install` for deployment. Follow the [migration guide](docs/migration-to-catenary.md#english) when upgrading from the previous package name.

Use `dev-main` only when intentionally trying unreleased changes, and keep the reviewed commit in the consuming project's `composer.lock`. The `main` branch may contain changes made after the latest tag.

## Types, immutability and performance

- PHPStan and Psalm check generic element types. PHP does not recursively enforce those generic types at runtime.
- Immutability is shallow. Contained objects and references are not recursively copied or frozen.
- `Vec` and `Dict` use PHP arrays. For bulk construction, `fromIterable` and `fromPairs` avoid the repeated copying of long `append` or `with` chains.
- On `main` (unreleased), a `Dict` keeps its values in a PHP array under their own keys. In the measured workloads it retains less memory and looks keys up in less time than `v0.3.0`. In exchange, `toPairs()` and iteration build a pair on every call. For large dictionaries, prefer operations that build no pairs, such as `get`, `mapValues`, `fold` and `toArray()`. Workloads and results are in [Benchmarks](benchmarks/README.md).
- Callback exceptions propagate unchanged. Evaluation timing, callback order, keys and null handling are public contracts.
- Iterating a `Vec` directly with `foreach` hands each value over through an iterator. For loops over many values, iterating the array from `toList()`, which is returned without copying, does less work. Use a `Vec` to process every value and a `Stream` to stop early or to avoid holding every value.
- Callbacks are called directly from strictly typed code. Passing `'5'` to a callback parameter declared as `int` raises `TypeError` instead of converting it.
- `serialize()` output is not a stable storage format. Convert values explicitly for storage or transport. A `Dict` serialized by `v0.3.0` or earlier cannot be restored by the unreleased code on `main`; unserializing it throws an `Error`.

See [API contracts and complexity](docs/contracts.md) for the complete behavior.

## Development and verification

Use a Git clone for development and tests. Distribution archives exclude tests, development tools and the development lockfile. Use an up-to-date PHP patch release for development tools; see `composer.json` for their requirements.

```sh
git clone https://github.com/Taikick/catenary.git
cd catenary
composer install
composer check
composer bench
```

`composer check` covers runtime tests, maximum-level PHPStan, level-1 Psalm, positive inference and negative type fixtures, bilingual PHPDoc, PSR-12 and the executable example. CI is configured for PHP 8.3, 8.4 and 8.5, minimum dependencies and an installation without development dependencies. Every class and named function/method is documented in English and Japanese.

[Contributing and compatibility](CONTRIBUTING.md) · [API contracts](docs/contracts.md) · [Benchmarks](benchmarks/README.md) · [Executable example](examples/basic.php) · [Domain model example](examples/first-class-collection.php) · [Migration](docs/migration-to-catenary.md#english) · [MIT license](LICENSE)
