<?php

declare(strict_types=1);

use Catenary\Dict;
use Catenary\Option;
use Catenary\Stream;
use Catenary\Vec;

// Accept a consumer autoloader when running the installed example / 配布例では利用先のautoloadを指定できます。
require $argv[1] ?? dirname(__DIR__) . '/vendor/autoload.php';

$names = Vec::of(' Ada ', '', ' Grace ')
    ->map('trim')
    ->filterMap(fn (string $name): Option => $name === '' ? Option::none() : Option::some(value: $name))
    ->map('strtoupper');

$dictionary = Dict::fromPairs([[1, 'integer'], ['1', 'string'], ['nullable', null]]);
$numbers = Stream::fromFactory(function (): Generator {
    for ($n = 0;; ++$n) {
        yield $n;
    }
})->map(fn (int $n): int => $n * 2)->take(3)->toVec();

$actual = [$names->toList(), $dictionary->toPairs(), $numbers->toList()];
$expected = [['ADA', 'GRACE'], [[1, 'integer'], ['1', 'string'], ['nullable', null]], [0, 2, 4]];
if ($actual !== $expected || !$dictionary->get('nullable')->isSome()) {
    throw new RuntimeException('The public API example produced an unexpected result.');
}
$visited = 0;
$found = $numbers->find(predicate: function (int $number) use (&$visited): bool {
    ++$visited;
    return $number === 2;
});
if (
    $found->getOrThrow() !== 2 || $visited !== 2 || $numbers->last()->getOrThrow() !== 4
    || !$numbers->any(predicate: fn (int $number): bool => $number === 4)
    || !$numbers->every(predicate: fn (int $number): bool => $number % 2 === 0)
    || Vec::fromIterable(items: $numbers) !== $numbers
) {
    throw new RuntimeException('The public query example produced an unexpected result.');
}
// Exercise the installed dictionary APIs without development dependencies / 開発依存なしで配布版の辞書APIを確認します。
$amounts = Dict::fromPairs(pairs: [[1, 100], ['1', 200], ['fee', -50]]);
[$positive, $negative] = $amounts->partition(predicate: fn (int $amount): bool => $amount >= 0);
$dictActual = [
    $amounts->groupBy(keyOf: fn (int $amount, int|string $key): int|string => is_int($key) ? 1 : '1')
        ->mapValues(mapper: fn (Dict $group): array => $group->toPairs())->toPairs(),
    [$positive->toPairs(), $negative->toPairs()],
    $amounts->flatMap(mapper: fn (int $amount, int|string $key): array => [
        [$key, $amount],
        ['double:' . (is_int($key) ? 'i:' : 's:') . $key, $amount * 2],
    ])->toPairs(),
    [$amounts->count(), count($amounts), $amounts->count(predicate: fn (int $amount): bool => $amount >= 0)],
    $amounts->sum(),
    $amounts->mkString(
        formatter: fn (int $amount, int|string $key): string =>
            (is_int($key) ? 'i:' : 's:') . $key . '=' . $amount,
        separator: '|',
        prefix: '[',
        suffix: ']',
    ),
    $amounts->without(key: '1')->toArray(),
    [$dictionary->getOrDefault(key: 'nullable', default: 'missing'),
        $dictionary->getOrDefault(key: 'absent', default: 'missing')],
];
$dictExpected = [
    [[1, [[1, 100]]], ['1', [['1', 200], ['fee', -50]]]],
    [[[1, 100], ['1', 200]], [['fee', -50]]],
    [[1, 100], ['double:i:1', 200], ['1', 200], ['double:s:1', 400], ['fee', -50], ['double:s:fee', -100]],
    [3, 3, 2],
    250,
    '[i:1=100|s:1=200|s:fee=-50]',
    [1 => 100, 'fee' => -50],
    [null, 'missing'],
];
$fallback = static fn (): string => 'lazy value';
if (
    $dictActual !== $dictExpected
    || $amounts->toPairs() !== [[1, 100], ['1', 200], ['fee', -50]]
    || $dictionary->getOrDefault(key: 'absent', default: $fallback) !== $fallback
) {
    throw new RuntimeException('The public dictionary example produced an unexpected result.');
}

// Native arrays cannot preserve the numeric string key / 数値文字列キーの型を保てない配列変換は拒否します。
$coercionRejected = false;
try {
    $amounts->toArray();
} catch (InvalidArgumentException) {
    $coercionRejected = true;
}
if (!$coercionRejected) {
    throw new RuntimeException('The dictionary export must reject native key coercion.');
}

// Exercise the list, option, stream and array-boundary additions / リスト・Option・Stream・配列境界の追加APIを確認します。
$scores = Vec::of(['ada', 90], ['grace', 75], ['linus', 90], ['ken', 60]);
$byScore = $scores->groupBy(keyOf: fn (array $entry): int => $entry[1]);
$naturals = Stream::fromFactory(factory: function (): Generator {
    for ($n = 1;; ++$n) {
        yield $n;
    }
});
$additionsActual = [
    $scores->count(predicate: fn (array $entry): bool => $entry[1] >= 75),
    $scores->map(mapper: fn (array $entry): int => $entry[1])->sum(),
    $byScore->keys()->toList(),
    $byScore->get(key: 90)->getOrThrow()->map(mapper: fn (array $entry): string => $entry[0])->toList(),
    $scores->sortedBy(keyOf: fn (array $entry): int => $entry[1])
        ->mkString(formatter: fn (array $entry): string => $entry[0], separator: '<'),
    [$scores->minBy(keyOf: fn (array $entry): int => $entry[1])->getOrThrow()[0],
        $scores->maxBy(keyOf: fn (array $entry): int => $entry[1])->getOrThrow()[0]],
    Vec::of(1, '1', 1, 2)->unique()->toList(),
    Vec::of(1, 2, 3)->reduce(reducer: fn (int $product, int $n): int => $product * $n)->getOrNull(),
    Vec::of(1, 2, 3)->reversed()->zip(other: ['a', 'b'])->toList(),
    [Vec::of(1, '1')->contains(value: '1'), Vec::of(1)->contains(value: '1')],
    [Option::none()->getOrNull(), Option::none()->getOrDefault(default: 'fallback'),
        Option::none()->orElse(alternative: fn (): Option => Option::some(value: 'other'))->getOrThrow()],
    Dict::fromArray(array: ['apple' => 120, 10 => 'ten'])->toPairs(),
    $naturals->dropWhile(predicate: fn (int $n): bool => $n < 3)
        ->takeWhile(predicate: fn (int $n): bool => $n < 8)
        ->chunk(size: 2)
        ->map(mapper: fn (Vec $chunk): array => $chunk->toList())
        ->toVec()->toList(),
    $naturals->find(predicate: fn (int $n): bool => $n % 5 === 0)->getOrThrow(),
    json_encode(
        [Vec::of(1, 2), Dict::fromArray(array: [5 => 'x']), Dict::empty(), Option::none()],
        JSON_THROW_ON_ERROR,
    ),
];
$additionsExpected = [
    3,
    315,
    [90, 75, 60],
    ['ada', 'linus'],
    'ken<grace<ada<linus',
    ['ken', 'ada'],
    [1, '1', 2],
    6,
    [[3, 'a'], [2, 'b']],
    [true, false],
    [null, 'fallback', 'other'],
    [['apple', 120], [10, 'ten']],
    [[3, 4], [5, 6], [7]],
    5,
    '[[1,2],{"5":"x"},{},null]',
];
$malformedPairRejected = false;
try {
    Dict::fromPairs(pairs: [['key', 'value', 'extra']]);
} catch (InvalidArgumentException) {
    $malformedPairRejected = true;
}
if ($additionsActual !== $additionsExpected || !$malformedPairRejected) {
    throw new RuntimeException('The collection additions example produced an unexpected result.');
}
echo json_encode($actual, JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR) . PHP_EOL;
