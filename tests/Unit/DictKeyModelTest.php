<?php

declare(strict_types=1);

namespace Catenary\Tests\Unit;

use Catenary\Dict;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

/**
 * Compares dictionaries with a list-of-pairs reference model over keys that PHP arrays would coerce or confuse.
 * PHP配列が型変換・混同するキーを使い、組のリストによる参照モデルと辞書の動作を比較します。
 */
final class DictKeyModelTest extends TestCase
{
    /**
     * Lists integer keys, their string twins, escape-like prefixes and integer range boundaries.
     * 整数キーと同じ表記の文字列、退避用の接頭辞に似た文字列、整数範囲の境界を列挙します。
     *
     * @return list<int|string>
     */
    private static function keyPool(): array
    {
        return [
            0, '0', 1, '1', -1, '-1', '-0', '01', '00', '+1', '1.0', ' 1', '1 ', '1e3', '0x1A', '',
            "\0", "\0\0", "\x001", "\0abc", "\0\x001", "1\0", 'abc', 'i:1', 's:1', ':', '9', '-', '/',
            PHP_INT_MAX, (string) PHP_INT_MAX, PHP_INT_MIN, (string) PHP_INT_MIN, "\0" . PHP_INT_MAX,
            PHP_INT_MAX . '0', '9223372036854775808', '-9223372036854775809',
            '123456789012345678', '1234567890123456789', '12345678901234567890', '123456789012345678901',
            '0123456789012345678', '550e8400-e29b-41d4-a716-446655440000', '2026-12-03', '12e4567',
        ];
    }

    /**
     * Finds a pair by strict key identity in the reference model.
     * 参照モデルから、型も一致するキーの位置を検索します。
     *
     * @param list<array{int|string, mixed}> $model
     * @param int|string $key
     * @return int|null
     */
    private static function position(array $model, int|string $key): ?int
    {
        foreach ($model as $index => [$candidate]) {
            if ($candidate === $key) {
                return $index;
            }
        }
        return null;
    }

    /**
     * Applies explicit replacement or insertion to the reference model.
     * 参照モデルへ明示的な置換または末尾への追加を適用します。
     *
     * @param list<array{int|string, mixed}> $model
     * @param int|string $key
     * @param mixed $value
     * @return list<array{int|string, mixed}>
     */
    private static function put(array $model, int|string $key, mixed $value): array
    {
        $position = self::position(model: $model, key: $key);
        if ($position === null) {
            $model[] = [$key, $value];
        } else {
            $model[$position] = [$key, $value];
        }
        return $model;
    }

    /**
     * Asserts every observable query against the reference model, including absent twins of present keys.
     * 存在するキーと同じ表記で型の違う欠損キーも含め、観測できる全ての問合せを参照モデルと照合します。
     *
     * @param list<array{int|string, mixed}> $model
     * @param \Catenary\Dict<int|string, mixed> $dict
     * @param string $context
     * @return void
     */
    private function assertMatchesModel(array $model, Dict $dict, string $context): void
    {
        self::assertSame($model, $dict->toPairs(), $context);
        self::assertSame($model, iterator_to_array($dict), $context);
        self::assertSame(count($model), $dict->count(), $context);
        self::assertSame($model === [], $dict->isEmpty(), $context);
        self::assertSame(array_column($model, 0), $dict->keys()->toList(), $context);
        self::assertSame(array_column($model, 1), $dict->values()->toList(), $context);
        $missing = new \stdClass();
        foreach (self::keyPool() as $key) {
            $position = self::position(model: $model, key: $key);
            $label = $context . ' key ' . var_export($key, true);
            self::assertSame($position !== null, $dict->has(key: $key), $label);
            self::assertSame($position !== null, $dict->get(key: $key)->isSome(), $label);
            $expected = $position === null ? $missing : $model[$position][1];
            self::assertSame($expected, $dict->getOrDefault(key: $key, default: $missing), $label);
            self::assertSame($expected, $dict->get(key: $key)->getOrElse(fallback: fn (): object => $missing), $label);
        }
        // Equal contents compare equal whatever operations produced them / 生成経路が違っても同じ内容なら等しくなります。
        self::assertEquals(Dict::fromPairs(pairs: $model), $dict, $context);
    }

    /**
     * Keeps each coercible or prefix-like key under its own type and position.
     * 型変換され得るキーや接頭辞に似たキーを、それぞれの型と位置のまま保持します。
     *
     * @return void
     */
    public function testEveryPoolKeyKeepsItsTypePositionAndValue(): void
    {
        // GIVEN: Every pool key maps to its own index / プールの各キーにその添字を対応させます。
        $pairs = [];
        foreach (self::keyPool() as $index => $key) {
            $pairs[] = [$key, $index];
        }

        // WHEN / THEN: Whole and half dictionaries answer exactly like the model / 全件・半数の辞書がモデルと一致します。
        $this->assertMatchesModel(model: $pairs, dict: Dict::fromPairs(pairs: $pairs), context: 'all keys');
        $even = array_values(array_filter($pairs, static fn (array $pair): bool => $pair[1] % 2 === 0));
        $odd = array_values(array_filter($pairs, static fn (array $pair): bool => $pair[1] % 2 === 1));
        $this->assertMatchesModel(model: $even, dict: Dict::fromPairs(pairs: $even), context: 'even keys');
        $this->assertMatchesModel(model: $odd, dict: Dict::fromPairs(pairs: $odd), context: 'odd keys');
        $this->assertMatchesModel(model: [], dict: Dict::empty(), context: 'empty');
    }

    /**
     * Replays deterministic update sequences and checks the dictionary after every step.
     * 決定的な更新列を再生し、各手順の後で辞書を参照モデルと照合します。
     *
     * @return void
     */
    public function testRandomizedOperationSequencesMatchTheReferenceModel(): void
    {
        $pool = self::keyPool();
        $size = count($pool);
        foreach ([1, 7, 2026] as $seed) {
            // GIVEN: An empty dictionary and model evolve together / 空の辞書とモデルを同時に更新します。
            $model = [];
            $dict = Dict::empty();
            for ($step = 0; $step < 160; ++$step) {
                $seed = ($seed * 1103515245 + 12345) & 0x7fffffff;
                $key = $pool[($seed >> 8) % $size];
                $other = $pool[($seed >> 16) % $size];
                $context = 'seed step ' . $step;

                // WHEN: One deterministic operation changes both / 決定的な一操作を両方へ適用します。
                switch ($seed % 6) {
                    case 0:
                    case 1:
                        $model = self::put(model: $model, key: $key, value: $step);
                        $dict = $dict->with(key: $key, value: $step);
                        break;
                    case 2:
                        $position = self::position(model: $model, key: $key);
                        if ($position !== null) {
                            array_splice($model, $position, 1);
                        }
                        $dict = $dict->without(key: $key);
                        break;
                    case 3:
                        $right = [[$key, null], [$other, -$step]];
                        if ($key === $other) {
                            $right = [[$key, null]];
                        }
                        foreach ($right as [$rightKey, $rightValue]) {
                            $model = self::put(model: $model, key: $rightKey, value: $rightValue);
                        }
                        $dict = $dict->merge(other: Dict::fromPairs(pairs: $right));
                        break;
                    case 4:
                        $keep = static fn (mixed $value, int|string $candidate): bool =>
                            $candidate !== $key && (is_int($candidate) || $step % 3 !== 0);
                        $model = array_values(array_filter(
                            $model,
                            static fn (array $pair): bool => $keep($pair[1], $pair[0]),
                        ));
                        $dict = $dict->filter(predicate: $keep);
                        break;
                    default:
                        $dict = $dict->flatMap(mapper: static fn (mixed $value, int|string $candidate): array =>
                            [[$candidate, $value]]);
                        break;
                }

                // THEN: Every query still agrees with the model / 全ての問合せがモデルと一致します。
                $this->assertMatchesModel(model: $model, dict: $dict, context: $context);
            }
        }
    }

    /**
     * Splits, groups and maps without changing how any original key is stored or reported.
     * 分割・分類・値の変換を行っても、元のキーの保持と報告のしかたを変えません。
     *
     * @return void
     */
    public function testDerivedDictionariesKeepExactKeysForEveryPoolKey(): void
    {
        // GIVEN: All pool keys in one dictionary / プールの全キーを持つ辞書です。
        $pairs = [];
        foreach (self::keyPool() as $index => $key) {
            $pairs[] = [$key, $index];
        }
        $dict = Dict::fromPairs(pairs: $pairs);
        $isInt = static fn (int $value, int|string $key): bool => is_int($key);

        // WHEN: Derive dictionaries by key type and by value parity / キーの型と値の偶奇で派生辞書を作ります。
        [$ints, $strings] = $dict->partition(predicate: $isInt);
        $groups = $dict->groupBy(keyOf: static fn (int $value, int|string $key): int|string =>
            is_int($key) ? $value % 2 : (string) ($value % 2));
        $mapped = $dict->mapValues(mapper: static fn (int $value, int|string $key): array => [$key, $value]);

        // THEN: Each derived dictionary equals the model of its own entries / 各派生辞書が自身の項目のモデルと一致します。
        $intPairs = array_values(array_filter($pairs, static fn (array $pair): bool => is_int($pair[0])));
        $stringPairs = array_values(array_filter($pairs, static fn (array $pair): bool => is_string($pair[0])));
        $this->assertMatchesModel(model: $intPairs, dict: $ints, context: 'int partition');
        $this->assertMatchesModel(model: $stringPairs, dict: $strings, context: 'string partition');
        self::assertSame([0, '1', '0', 1], $groups->keys()->toList());
        foreach ([0, 1, '0', '1'] as $group) {
            $expected = array_values(array_filter($pairs, static fn (array $pair): bool =>
                is_int($pair[0]) === is_int($group) && $pair[1] % 2 === (int) $group));
            $this->assertMatchesModel(
                model: $expected,
                dict: $groups->get(key: $group)->getOrThrow(),
                context: 'group ' . var_export($group, true),
            );
        }
        $this->assertMatchesModel(
            model: array_map(static fn (array $pair): array => [$pair[0], $pair], $pairs),
            dict: $mapped,
            context: 'mapped values',
        );
        $this->assertMatchesModel(model: $pairs, dict: $dict, context: 'source after derivation');
    }

    /**
     * Exports exactly the keys PHP arrays keep unchanged and rejects every other key.
     * PHP配列が型を保つキーだけを変換し、それ以外のキーを全て拒否します。
     *
     * @return void
     */
    public function testNativeArrayExportAgreesWithPhpKeyCoercionForEveryPoolKey(): void
    {
        foreach (self::keyPool() as $index => $key) {
            // GIVEN: A one-entry dictionary beside an ordinary key / 通常のキーと並べた一件の辞書です。
            $pairs = [['plain', null], [$key, $index]];
            $dict = Dict::fromPairs(pairs: $pairs);
            $preserved = array_key_first([$key => true]) === $key;

            // WHEN / THEN: Export succeeds exactly when PHP keeps the key type / PHPが型を保つ場合だけ成功します。
            try {
                $array = $dict->toArray();
                self::assertTrue($preserved, 'Coerced key was exported: ' . var_export($key, true));
                self::assertSame(['plain', $key], array_keys($array));
                self::assertSame([null, $index], array_values($array));
            } catch (InvalidArgumentException) {
                self::assertFalse($preserved, 'Preserved key was rejected: ' . var_export($key, true));
            }
            self::assertSame($pairs, $dict->toPairs());
        }
    }
}
