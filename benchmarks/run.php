<?php

declare(strict_types=1);

use Catenary\Dict;
use Catenary\Vec;

require dirname(__DIR__) . '/vendor/autoload.php';

/**
 * Measures equivalent operations after warmup and verifies every returned value.
 * ウォームアップ後に同等な操作を測定し、毎回の返却値を検証します。
 *
 * @param callable(): mixed $operation
 * @param mixed $expected
 * @param int $iterations
 * @return array{median_ms: float, median_additional_peak_bytes: int}
 */
$measure = static function (callable $operation, mixed $expected, int $iterations): array {
    if ($operation() !== $expected) {
        throw new RuntimeException('Benchmark warmup produced a different result.');
    }
    $times = [];
    $peaks = [];
    for ($run = 0; $run < $iterations; ++$run) {
        gc_collect_cycles();
        memory_reset_peak_usage();
        $before = memory_get_usage();
        $start = hrtime(true);
        $result = $operation();
        $times[] = (hrtime(true) - $start) / 1_000_000;
        $peaks[] = max(0, memory_get_peak_usage() - $before);
        if ($result !== $expected) {
            throw new RuntimeException('Benchmark produced a different result.');
        }
        unset($result);
    }
    sort($times);
    sort($peaks);
    $middle = intdiv($iterations, 2);
    return ['median_ms' => round($times[$middle], 4), 'median_additional_peak_bytes' => $peaks[$middle]];
};

/**
 * Measures the allocator bytes a built value keeps holding, excluding its construction peak.
 * 構築時のピークを含めず、構築した値が保持し続けるアロケータ使用量を測定します。
 *
 * @param callable(): mixed $build
 * @return int
 */
$retain = static function (callable $build): int {
    gc_collect_cycles();
    $before = memory_get_usage();
    $value = $build();
    $bytes = max(0, memory_get_usage() - $before);
    unset($value);
    return $bytes;
};

$options = getopt('', ['size:', 'iterations:']);
$size = filter_var($options['size'] ?? 20_000, FILTER_VALIDATE_INT);
$iterations = filter_var($options['iterations'] ?? 7, FILTER_VALIDATE_INT);
if ($size === false || $size < 1 || $iterations === false || $iterations < 1 || $iterations % 2 !== 1) {
    fwrite(STDERR, "Use --size=<positive integer> and --iterations=<positive odd integer>.\n");
    exit(1);
}

$values = range(0, $size - 1);
$unique = [
    'native_strict_key_loop' => static function () use ($values): array {
        $seen = [];
        $result = [];
        foreach ($values as $value) {
            $key = 'i:' . $value;
            if (!isset($seen[$key])) {
                $seen[$key] = true;
                $result[] = $value;
            }
        }
        return $result;
    },
    'vec_unique_by' => static fn (): array => Vec::fromIterable($values)->uniqueBy(fn (int $n): int => $n)->toList(),
];
$results = [];
foreach ($unique as $name => $operation) {
    $results['unique_integer_ids'][$name] = $measure($operation, $values, $iterations);
}

$eager = static fn (): array => Vec::fromIterable($values)->map(fn (int $n): int => $n * 2)->take(10)->toList();
$lazy = static fn (): array => Vec::fromIterable($values)
    ->stream()->map(fn (int $n): int => $n * 2)->take(10)->toVec()->toList();
$expected = array_map(fn (int $n): int => $n * 2, array_slice($values, 0, 10));
$results['map_then_take_10']['eager'] = $measure($eager, $expected, $iterations);
$results['map_then_take_10']['lazy'] = $measure($lazy, $expected, $iterations);

$snapshot = Vec::fromIterable($values);
$positions = ['first' => 0, 'middle' => intdiv($size, 2), 'last' => $size - 1, 'missing' => $size];
foreach ($positions as $position => $target) {
    $matches = static fn (int $value): bool => $value === $target;
    $accepts = static fn (int $value): bool => $value !== $target;
    $expectedValue = $target < $size ? $target : null;
    $results['find_' . $position] = [
        'filter_then_first' => $measure(
            static fn (): ?int => $snapshot->filter($matches)->first()->getOrElse(static fn () => null),
            $expectedValue,
            $iterations,
        ),
        'direct_find' => $measure(
            static fn (): ?int => $snapshot->find($matches)->getOrElse(static fn () => null),
            $expectedValue,
            $iterations,
        ),
    ];
    $results['any_' . $position] = [
        'filter_then_nonempty' => $measure(
            static fn (): bool => !$snapshot->filter($matches)->isEmpty(),
            $target < $size,
            $iterations,
        ),
        'direct_any' => $measure(static fn (): bool => $snapshot->any($matches), $target < $size, $iterations),
    ];
    $results['every_' . $position] = [
        'filter_then_count' => $measure(
            static fn (): bool => $snapshot->filter($accepts)->count() === $size,
            $target >= $size,
            $iterations,
        ),
        'direct_every' => $measure(static fn (): bool => $snapshot->every($accepts), $target >= $size, $iterations),
    ];
}
$results['reuse_existing_vec'] = [
    'recollect_iterator' => $measure(
        static fn (): array => Vec::fromIterable($snapshot->getIterator())->toList(),
        $values,
        $iterations,
    ),
    'reuse_snapshot' => $measure(static fn (): array => Vec::fromIterable($snapshot)->toList(), $values, $iterations),
];
if (Vec::fromIterable($snapshot) !== $snapshot) {
    throw new RuntimeException('Snapshot reuse must retain the Vec identity.');
}

$pairs = [];
$rightPairs = [];
$expectedMerged = [];
$newPairs = [];
$expectedFiltered = [];
foreach ($values as $value) {
    $pairs[] = [$value, $value];
    $pairs[] = [(string) $value, $value];
    $replacement = $value % 5 === 0 ? null : -$value;
    $rightPairs[] = [(string) $value, $replacement];
    $rightPairs[] = ['new:' . $value, $value];
    $expectedMerged[] = [$value, $value];
    $expectedMerged[] = [(string) $value, $replacement];
    $newPairs[] = ['new:' . $value, $value];
    if ($value % 2 === 0) {
        $expectedFiltered[] = [(string) $value, $value];
    }
}
$expectedMerged = [...$expectedMerged, ...$newPairs];
$dictionary = Dict::fromPairs(pairs: $pairs);
$rightDictionary = Dict::fromPairs(pairs: $rightPairs);
$results['dict_filter_typed_keys'] = [
    'native_pair_loop' => $measure(static function () use ($pairs): array {
        $filtered = [];
        foreach ($pairs as [$key, $value]) {
            if (is_string($key) && $value % 2 === 0) {
                $filtered[] = [$key, $value];
            }
        }
        return $filtered;
    }, $expectedFiltered, $iterations),
    'dict_filter' => $measure(
        static fn (): array => $dictionary
            ->filter(predicate: static fn (int $value, int|string $key): bool => is_string($key) && $value % 2 === 0)
            ->toPairs(),
        $expectedFiltered,
        $iterations,
    ),
];
foreach ($positions as $position => $target) {
    $matchesKey = static fn (int $value, int|string $key): bool => $key === (string) $target;
    $acceptsKey = static fn (int $value, int|string $key): bool => $key !== (string) $target;
    $expectedPair = $target < $size ? [(string) $target, $target] : null;
    $results['dict_find_' . $position] = [
        'filter_then_first_pair' => $measure(
            static fn (): ?array => $dictionary->filter(predicate: $matchesKey)->toPairs()[0] ?? null,
            $expectedPair,
            $iterations,
        ),
        'direct_find' => $measure(
            static fn (): ?array => $dictionary->find(predicate: $matchesKey)
                ->getOrElse(fallback: static fn () => null),
            $expectedPair,
            $iterations,
        ),
    ];
    $results['dict_any_' . $position] = [
        'filter_then_nonempty' => $measure(
            static fn (): bool => !$dictionary->filter(predicate: $matchesKey)->isEmpty(),
            $target < $size,
            $iterations,
        ),
        'direct_any' => $measure(
            static fn (): bool => $dictionary->any(predicate: $matchesKey),
            $target < $size,
            $iterations,
        ),
    ];
    $results['dict_every_' . $position] = [
        'filter_then_count' => $measure(
            static fn (): bool => $dictionary->filter(predicate: $acceptsKey)->count() === count($pairs),
            $target >= $size,
            $iterations,
        ),
        'direct_every' => $measure(
            static fn (): bool => $dictionary->every(predicate: $acceptsKey),
            $target >= $size,
            $iterations,
        ),
    ];
}
$results['dict_merge_typed_keys'] = [
    'native_encoded_pair_loop' => $measure(static function () use ($pairs, $rightPairs): array {
        $merged = [];
        foreach ([$pairs, $rightPairs] as $source) {
            foreach ($source as [$key, $value]) {
                $merged[(is_int($key) ? 'i:' : 's:') . $key] = [$key, $value];
            }
        }
        return array_values($merged);
    }, $expectedMerged, $iterations),
    'dict_merge' => $measure(
        static fn (): array => $dictionary->merge(other: $rightDictionary)->toPairs(),
        $expectedMerged,
        $iterations,
    ),
];
if ($dictionary->toPairs() !== $pairs || $rightDictionary->toPairs() !== $rightPairs) {
    throw new RuntimeException('Dictionary operations must leave both input snapshots unchanged.');
}
// The same five operations without the conversion of their results into pairs: each returns only a size, so
// the operation itself can be compared with the workloads above, which include toPairs().
// 同じ5操作を、結果を組へ変換せずに測ります。件数だけを返すため、toPairs()を含む上の測定と操作そのものを比較できます。
$typedPredicate = static fn (int $value, int|string $key): bool => is_string($key) && $value % 2 === 0;
$results['dict_typed_keys_without_export'] = [
    'dict_filter' => $measure(
        static fn (): int => $dictionary->filter(predicate: $typedPredicate)->count(),
        count($expectedFiltered),
        $iterations,
    ),
    'dict_merge' => $measure(
        static fn (): int => $dictionary->merge(other: $rightDictionary)->count(),
        3 * $size,
        $iterations,
    ),
    'dict_group_by' => $measure(
        static fn (): int => $dictionary
            ->groupBy(keyOf: static fn (int $value, int|string $key): int|string =>
                is_int($key) ? $value % 4 : (string) ($value % 4))
            ->fold(initial: 0, reducer: static fn (int $sum, Dict $group): int => $sum + $group->count()),
        2 * $size,
        $iterations,
    ),
    'dict_partition' => $measure(static function () use ($dictionary, $typedPredicate): int {
        [$accepted, $rejected] = $dictionary->partition(predicate: $typedPredicate);
        return $accepted->count() - $rejected->count();
    }, count($expectedFiltered) - (2 * $size - count($expectedFiltered)), $iterations),
    'dict_flat_map' => $measure(
        static fn (): int => $dictionary->flatMap(mapper: static fn (int $value, int|string $key): array => [
            [$key, $value],
            ['extra:' . (is_int($key) ? 'i:' : 's:') . $key, -$value],
        ])->count(),
        4 * $size,
        $iterations,
    ),
];
unset($rightDictionary, $rightPairs, $expectedMerged, $newPairs, $typedPredicate);

$expectedGroups = [];
$expectedRejected = [];
foreach ($pairs as [$key, $value]) {
    $group = is_int($key) ? $value % 4 : (string) ($value % 4);
    $encoded = (is_int($group) ? 'i:' : 's:') . $group;
    if (!isset($expectedGroups[$encoded])) {
        $expectedGroups[$encoded] = [$group, []];
    }
    $expectedGroups[$encoded][1][] = [$key, $value];
    if (!is_string($key) || $value % 2 !== 0) {
        $expectedRejected[] = [$key, $value];
    }
}
$expectedGroups = array_values($expectedGroups);
$results['dict_group_by_typed_keys'] = [
    'native_encoded_pair_loop' => $measure(static function () use ($pairs): array {
        $groups = [];
        foreach ($pairs as [$key, $value]) {
            $group = is_int($key) ? $value % 4 : (string) ($value % 4);
            $encoded = (is_int($group) ? 'i:' : 's:') . $group;
            if (!isset($groups[$encoded])) {
                $groups[$encoded] = [$group, []];
            }
            $groups[$encoded][1][] = [$key, $value];
        }
        return array_values($groups);
    }, $expectedGroups, $iterations),
    'dict_group_by' => $measure(
        static fn (): array => $dictionary
            ->groupBy(keyOf: static fn (int $value, int|string $key): int|string =>
                is_int($key) ? $value % 4 : (string) ($value % 4))
            ->mapValues(mapper: static fn (Dict $group): array => $group->toPairs())
            ->toPairs(),
        $expectedGroups,
        $iterations,
    ),
];
unset($expectedGroups);
$results['dict_partition_typed_keys'] = [
    'native_pair_loop' => $measure(static function () use ($pairs): array {
        $accepted = [];
        $rejected = [];
        foreach ($pairs as [$key, $value]) {
            if (is_string($key) && $value % 2 === 0) {
                $accepted[] = [$key, $value];
            } else {
                $rejected[] = [$key, $value];
            }
        }
        return [$accepted, $rejected];
    }, [$expectedFiltered, $expectedRejected], $iterations),
    'dict_partition' => $measure(static function () use ($dictionary): array {
        [$accepted, $rejected] = $dictionary->partition(
            predicate: static fn (int $value, int|string $key): bool => is_string($key) && $value % 2 === 0,
        );
        return [$accepted->toPairs(), $rejected->toPairs()];
    }, [$expectedFiltered, $expectedRejected], $iterations),
];
unset($expectedRejected, $expectedFiltered);
$expectedExpanded = [];
foreach ($pairs as [$key, $value]) {
    $expectedExpanded[] = [$key, $value];
    $expectedExpanded[] = ['extra:' . (is_int($key) ? 'i:' : 's:') . $key, -$value];
}
$results['dict_flat_map_typed_keys'] = [
    'native_unique_pair_loop' => $measure(static function () use ($pairs): array {
        $expanded = [];
        foreach ($pairs as [$key, $value]) {
            foreach ([[$key, $value], ['extra:' . (is_int($key) ? 'i:' : 's:') . $key, -$value]] as $pair) {
                $encoded = (is_int($pair[0]) ? 'i:' : 's:') . $pair[0];
                if (isset($expanded[$encoded])) {
                    throw new InvalidArgumentException('Duplicate benchmark output key.');
                }
                $expanded[$encoded] = $pair;
            }
        }
        return array_values($expanded);
    }, $expectedExpanded, $iterations),
    'dict_flat_map' => $measure(
        static fn (): array => $dictionary->flatMap(mapper: static fn (int $value, int|string $key): array => [
            [$key, $value],
            ['extra:' . (is_int($key) ? 'i:' : 's:') . $key, -$value],
        ])->toPairs(),
        $expectedExpanded,
        $iterations,
    ),
];
if ($dictionary->toPairs() !== $pairs) {
    throw new RuntimeException('Dictionary extensions must leave the input snapshot unchanged.');
}

unset($expectedExpanded);

// Workloads below were added after v0.3.0. Operations that v0.3.0 lacks are skipped when this file runs against
// that source, so the remaining keys can be compared between the two versions.
// 以下はv0.3.0より後に追加した測定です。v0.3.0に無い操作は、このファイルをそのソースで実行すると省略するため、残りのキーは両バージョン間で比較できます。
$integerMap = [];
$stringMap = [];
$integerPairs = [];
$stringPairs = [];
foreach ($values as $value) {
    $integerMap[$value * 3] = $value;
    $stringMap['key:' . $value] = $value;
    $integerPairs[] = [$value * 3, $value];
    $stringPairs[] = ['key:' . $value, $value];
}
$integerKeys = array_keys($integerMap);
$stringKeys = array_keys($stringMap);
$typedKeys = array_column($pairs, 0);
$expectedTotal = array_sum($values);
$hasFromArray = method_exists(Dict::class, 'fromArray');

$numericPairs = [];
foreach ($values as $value) {
    $numericPairs[] = [(string) ($value * 3), $value];
}
$builds = [
    'dict_build_integer_keys' => $integerPairs,
    'dict_build_string_keys' => $stringPairs,
    'dict_build_numeric_string_keys' => $numericPairs,
];
foreach ($builds as $name => $buildPairs) {
    // Construction only: the size is returned and the full contents are compared once, outside the timing.
    // 構築だけを測ります。件数を返し、内容全体の照合は測定区間の外で一回行います。
    $results[$name] = [
        'native_strict_key_loop' => $measure(static function () use ($buildPairs): int {
            $built = [];
            foreach ($buildPairs as [$key, $value]) {
                $built[(is_int($key) ? 'i:' : 's:') . $key] = $value;
            }
            return count($built);
        }, $size, $iterations),
        'dict_from_pairs' => $measure(
            static fn (): int => Dict::fromPairs(pairs: $buildPairs)->count(),
            $size,
            $iterations,
        ),
    ];
    if (Dict::fromPairs(pairs: $buildPairs)->toPairs() !== $buildPairs) {
        throw new RuntimeException('A built dictionary must contain exactly its input pairs.');
    }
}
if ($hasFromArray) {
    $results['dict_build_integer_keys']['dict_from_array'] = $measure(
        static fn (): int => Dict::fromArray(array: $integerMap)->count(),
        $size,
        $iterations,
    );
    $results['dict_build_string_keys']['dict_from_array'] = $measure(
        static fn (): int => Dict::fromArray(array: $stringMap)->count(),
        $size,
        $iterations,
    );
    if (
        Dict::fromArray(array: $integerMap)->toPairs() !== $integerPairs
        || Dict::fromArray(array: $stringMap)->toPairs() !== $stringPairs
    ) {
        throw new RuntimeException('A dictionary built from an array must contain exactly its entries.');
    }
}
unset($numericPairs, $builds);

$integerDictionary = Dict::fromPairs(pairs: $integerPairs);
$stringDictionary = Dict::fromPairs(pairs: $stringPairs);
$lookups = [
    'dict_lookup_integer_keys' => [$integerMap, $integerDictionary, $integerKeys, $expectedTotal],
    'dict_lookup_string_keys' => [$stringMap, $stringDictionary, $stringKeys, $expectedTotal],
];
foreach ($lookups as $name => [$native, $lookupDictionary, $lookupKeys, $total]) {
    $results[$name] = [
        'native_array_key_exists' => $measure(static function () use ($native, $lookupKeys): int {
            $sum = 0;
            foreach ($lookupKeys as $key) {
                if (array_key_exists($key, $native)) {
                    $sum += $native[$key];
                }
            }
            return $sum;
        }, $total, $iterations),
        'dict_has' => $measure(static function () use ($lookupDictionary, $lookupKeys): int {
            $hits = 0;
            foreach ($lookupKeys as $key) {
                if ($lookupDictionary->has(key: $key)) {
                    ++$hits;
                }
            }
            return $hits;
        }, count($lookupKeys), $iterations),
        'dict_get_or_default' => $measure(static function () use ($lookupDictionary, $lookupKeys): int {
            $sum = 0;
            foreach ($lookupKeys as $key) {
                $sum += $lookupDictionary->getOrDefault(key: $key, default: 0);
            }
            return $sum;
        }, $total, $iterations),
        'dict_get_option' => $measure(static function () use ($lookupDictionary, $lookupKeys): int {
            $sum = 0;
            foreach ($lookupKeys as $key) {
                $sum += $lookupDictionary->get(key: $key)->getOrThrow();
            }
            return $sum;
        }, $total, $iterations),
    ];
}
// One integer key beside ordinary string keys, and numeric codes with and without a leading zero: both make
// string lookups take the path that must tell '1' from 1.
// 通常の文字列キーに整数キーを一つ加えた辞書と、先頭ゼロの有無が混在する数値コードの辞書です。どちらも文字列の検索が'1'と1を区別する経路を通ります。
$besideInteger = $stringDictionary->with(key: -1, value: 0);
$codePairs = [];
foreach ($values as $value) {
    $codePairs[] = [$value % 2 === 0 ? sprintf('%06d', $value) : (string) (1_000_000 + $value), $value];
}
$codeDictionary = Dict::fromPairs(pairs: $codePairs);
$mixedLookups = [
    'dict_lookup_string_keys_beside_integer_key' => [$besideInteger, $stringKeys],
    'dict_lookup_numeric_code_keys' => [$codeDictionary, array_column($codePairs, 0)],
];
foreach ($mixedLookups as $name => [$lookupDictionary, $lookupKeys]) {
    $results[$name] = [
        'dict_has' => $measure(static function () use ($lookupDictionary, $lookupKeys): int {
            $hits = 0;
            foreach ($lookupKeys as $key) {
                if ($lookupDictionary->has(key: $key)) {
                    ++$hits;
                }
            }
            return $hits;
        }, $size, $iterations),
        'dict_get_or_default' => $measure(static function () use ($lookupDictionary, $lookupKeys): int {
            $sum = 0;
            foreach ($lookupKeys as $key) {
                $sum += $lookupDictionary->getOrDefault(key: $key, default: 0);
            }
            return $sum;
        }, $expectedTotal, $iterations),
    ];
}
if ($codeDictionary->toPairs() !== $codePairs || $besideInteger->count() !== $size + 1) {
    throw new RuntimeException('Mixed-key lookup inputs must stay unchanged.');
}
unset($besideInteger, $codePairs, $codeDictionary, $mixedLookups);
$encodedMap = [];
foreach ($pairs as [$key, $value]) {
    $encodedMap[(is_int($key) ? 'i:' : 's:') . $key] = $value;
}
$results['dict_lookup_typed_keys'] = [
    'native_encoded_isset' => $measure(static function () use ($encodedMap, $typedKeys): int {
        $hits = 0;
        foreach ($typedKeys as $key) {
            if (isset($encodedMap[(is_int($key) ? 'i:' : 's:') . $key])) {
                ++$hits;
            }
        }
        return $hits;
    }, count($typedKeys), $iterations),
    'dict_has' => $measure(static function () use ($dictionary, $typedKeys): int {
        $hits = 0;
        foreach ($typedKeys as $key) {
            if ($dictionary->has(key: $key)) {
                ++$hits;
            }
        }
        return $hits;
    }, count($typedKeys), $iterations),
];
unset($encodedMap);
$results['dict_export_native_array'] = [
    'native_array_copy_loop' => $measure(static function () use ($stringMap): array {
        $copy = [];
        foreach ($stringMap as $key => $value) {
            $copy[$key] = $value;
        }
        return $copy;
    }, $stringMap, $iterations),
    'dict_to_array' => $measure(static fn (): array => $stringDictionary->toArray(), $stringMap, $iterations),
];
$results['dict_export_pairs'] = [
    'native_pair_loop' => $measure(static function () use ($stringMap): array {
        $exported = [];
        foreach ($stringMap as $key => $value) {
            $exported[] = [$key, $value];
        }
        return $exported;
    }, $stringPairs, $iterations),
    'dict_to_pairs' => $measure(static fn (): array => $stringDictionary->toPairs(), $stringPairs, $iterations),
];
$results['dict_iterate_pairs'] = [
    'native_foreach' => $measure(static function () use ($stringMap): int {
        $sum = 0;
        foreach ($stringMap as $key => $value) {
            $sum += strlen($key) > 0 ? $value : 0;
        }
        return $sum;
    }, $expectedTotal, $iterations),
    'dict_foreach_pairs' => $measure(static function () use ($stringDictionary): int {
        $sum = 0;
        foreach ($stringDictionary as [$key, $value]) {
            $sum += strlen($key) > 0 ? $value : 0;
        }
        return $sum;
    }, $expectedTotal, $iterations),
    'dict_to_pairs' => $measure(static function () use ($stringDictionary): int {
        $sum = 0;
        foreach ($stringDictionary->toPairs() as [$key, $value]) {
            $sum += strlen($key) > 0 ? $value : 0;
        }
        return $sum;
    }, $expectedTotal, $iterations),
    'dict_fold' => $measure(
        static fn (): int => $stringDictionary->fold(
            initial: 0,
            reducer: static fn (int $sum, int $value, string $key): int => $sum + (strlen($key) > 0 ? $value : 0),
        ),
        $expectedTotal,
        $iterations,
    ),
];

$expectedPipeline = 0;
foreach ($values as $value) {
    if (($value + 1) % 2 === 0) {
        $expectedPipeline += ($value + 1) * 2;
    }
}
$increment = static fn (int $n): int => $n + 1;
$isEven = static fn (int $n): bool => $n % 2 === 0;
$double = static fn (int $n): int => $n * 2;
$add = static fn (int $sum, int $n): int => $sum + $n;
$results['pipeline_full_traversal'] = [
    'native_single_loop' => $measure(static function () use ($values): int {
        $sum = 0;
        foreach ($values as $value) {
            if (($value + 1) % 2 === 0) {
                $sum += ($value + 1) * 2;
            }
        }
        return $sum;
    }, $expectedPipeline, $iterations),
    'eager_vec' => $measure(
        static fn (): int => $snapshot->map($increment)->filter($isEven)->map($double)->fold(0, $add),
        $expectedPipeline,
        $iterations,
    ),
    'lazy_stream' => $measure(
        static fn (): int => $snapshot->stream()->map($increment)->filter($isEven)->map($double)->fold(0, $add),
        $expectedPipeline,
        $iterations,
    ),
];

$results['vec_iterate'] = [
    'native_foreach' => $measure(static function () use ($values): int {
        $sum = 0;
        foreach ($values as $value) {
            $sum += $value;
        }
        return $sum;
    }, $expectedTotal, $iterations),
    'vec_foreach' => $measure(static function () use ($snapshot): int {
        $sum = 0;
        foreach ($snapshot as $value) {
            $sum += $value;
        }
        return $sum;
    }, $expectedTotal, $iterations),
    'vec_to_list_foreach' => $measure(static function () use ($snapshot): int {
        $sum = 0;
        foreach ($snapshot->toList() as $value) {
            $sum += $value;
        }
        return $sum;
    }, $expectedTotal, $iterations),
];

// Parents that each own a short child list, as an aggregate owns its parts.
// 集約がその部品を持つように、短い子リストを一つずつ持つ親の並びです。
$childLists = array_chunk($values, 4);
$parents = Vec::fromIterable(array_map(static fn (array $children): Vec => Vec::fromIterable($children), $childLists));
$results['vec_flat_map_child_lists'] = [
    'native_nested_loop' => $measure(static function () use ($childLists): array {
        $flat = [];
        foreach ($childLists as $children) {
            foreach ($children as $child) {
                $flat[] = $child;
            }
        }
        return $flat;
    }, $values, $iterations),
    'vec_flat_map_arrays' => $measure(
        static fn (): array => $parents->flatMap(static fn (Vec $children): array => $children->toList())->toList(),
        $values,
        $iterations,
    ),
    'vec_flat_map_vecs' => $measure(
        static fn (): array => $parents->flatMap(static fn (Vec $children): Vec => $children)->toList(),
        $values,
        $iterations,
    ),
];
unset($childLists, $parents);
$doubled = array_merge($values, $values);
$results['vec_concat'] = [
    'native_array_merge' => $measure(static fn (): array => array_merge($values, $values), $doubled, $iterations),
    'vec_concat_array' => $measure(
        static fn (): array => $snapshot->concat($values)->toList(),
        $doubled,
        $iterations,
    ),
    'vec_concat_vec' => $measure(
        static fn (): array => $snapshot->concat($snapshot)->toList(),
        $doubled,
        $iterations,
    ),
];
unset($doubled);
if (method_exists(Vec::class, 'sum')) {
    $results['vec_sum_integers'] = [
        'native_array_sum' => $measure(static fn (): int => array_sum($values), $expectedTotal, $iterations),
        'vec_sum' => $measure(static fn (): int|float => $snapshot->sum(), $expectedTotal, $iterations),
    ];
}

$rows = [];
foreach ($values as $value) {
    $rows[] = [$value, ($value * 7919) % $size];
}
$expectedRows = $rows;
usort($expectedRows, static fn (array $left, array $right): int => $left[1] <=> $right[1]);
$records = Vec::fromIterable($rows);
$results['vec_sort_by_integer_key'] = [
    'sorted_with_comparator' => $measure(
        static fn (): array => $records
            ->sorted(compare: static fn (array $left, array $right): int => $left[1] <=> $right[1])->toList(),
        $expectedRows,
        $iterations,
    ),
];
if (method_exists(Vec::class, 'sortedBy')) {
    $results['vec_sort_by_integer_key']['sorted_by_key'] = $measure(
        static fn (): array => $records->sortedBy(keyOf: static fn (array $row): int => $row[1])->toList(),
        $expectedRows,
        $iterations,
    );
}
unset($rows, $expectedRows, $records);

if (method_exists(Vec::class, 'groupBy')) {
    $expectedBuckets = [];
    foreach ($values as $value) {
        $expectedBuckets[$value % 8][1][] = $value;
        $expectedBuckets[$value % 8][0] = $value % 8;
    }
    $expectedBuckets = array_map(
        static fn (array $bucket): array => [$bucket[0], $bucket[1]],
        array_values($expectedBuckets),
    );
    $results['vec_group_by_integer_key'] = [
        'native_loop' => $measure(static function () use ($values): array {
            $buckets = [];
            foreach ($values as $value) {
                $buckets[$value % 8][] = $value;
            }
            $grouped = [];
            foreach ($buckets as $bucket => $members) {
                $grouped[] = [$bucket, $members];
            }
            return $grouped;
        }, $expectedBuckets, $iterations),
        'vec_group_by' => $measure(
            static fn (): array => $snapshot->groupBy(keyOf: static fn (int $value): int => $value % 8)
                ->mapValues(mapper: static fn (Vec $group): array => $group->toList())
                ->toPairs(),
            $expectedBuckets,
            $iterations,
        ),
    ];
    unset($expectedBuckets);
    $results['unique_integer_ids']['vec_unique'] = $measure(
        static fn (): array => Vec::fromIterable($values)->unique()->toList(),
        $values,
        $iterations,
    );
}

$retainedBytes = [
    'native_array_integer_keys' => $retain(static function () use ($integerPairs): array {
        $built = [];
        foreach ($integerPairs as [$key, $value]) {
            $built[$key] = $value;
        }
        return $built;
    }),
    'dict_integer_keys' => $retain(static fn (): Dict => Dict::fromPairs(pairs: $integerPairs)),
    'native_array_string_keys' => $retain(static function () use ($stringPairs): array {
        $built = [];
        foreach ($stringPairs as [$key, $value]) {
            $built[$key] = $value;
        }
        return $built;
    }),
    'dict_string_keys' => $retain(static fn (): Dict => Dict::fromPairs(pairs: $stringPairs)),
    'native_encoded_typed_keys' => $retain(static function () use ($pairs): array {
        $encoded = [];
        foreach ($pairs as [$key, $value]) {
            $encoded[(is_int($key) ? 'i:' : 's:') . $key] = [$key, $value];
        }
        return $encoded;
    }),
    'dict_typed_keys' => $retain(static fn (): Dict => Dict::fromPairs(pairs: $pairs)),
];
if (
    $integerDictionary->toPairs() !== $integerPairs || $stringDictionary->toPairs() !== $stringPairs
    || $dictionary->toPairs() !== $pairs || $snapshot->toList() !== $values
) {
    throw new RuntimeException('Added workloads must leave every input snapshot unchanged.');
}

echo json_encode([
    'environment' => [
        'php' => PHP_VERSION,
        'os' => PHP_OS_FAMILY,
        'architecture' => php_uname('m'),
        'xdebug_loaded' => extension_loaded('xdebug'),
        'memory_limit' => ini_get('memory_limit'),
        'opcache_cli' => ini_get('opcache.enable_cli'),
        'jit' => ini_get('opcache.jit'),
        'jit_buffer_size' => ini_get('opcache.jit_buffer_size'),
        'size' => $size,
        'iterations' => $iterations,
    ],
    'results' => $results,
    'retained_bytes' => $retainedBytes,
], JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR) . PHP_EOL;
