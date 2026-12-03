<?php

declare(strict_types=1);

namespace Catenary\Tests\Unit;

use Catenary\Dict;
use ArrayObject;
use Catenary\Vec;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;
use stdClass;
use TypeError;

/**
 * Tests insertion-ordered dictionaries with strictly distinguished key types.
 * キーの型を厳密に区別する挿入順辞書を検証します。
 */
final class DictTest extends TestCase
{
    /**
     * Preserves numeric strings, integers, empty keys and present nulls.
     * 数値文字列・整数・空キー・存在するnullを保持することを検証します。
     *
     * @return void
     */
    public function testStrictKeysAndNull(): void
    {
        $pairs = [[1, 'integer'], ['1', 'string'], ['', null], ['i:1', 'prefix'], ["\0", false]];
        $dict = Dict::fromPairs($pairs);
        self::assertSame($pairs, $dict->toPairs());
        self::assertSame($pairs, iterator_to_array($dict));
        self::assertSame(5, count($dict));
        self::assertFalse($dict->isEmpty());
        self::assertSame('integer', $dict->get(1)->getOrThrow());
        self::assertSame('string', $dict->get('1')->getOrThrow());
        self::assertTrue($dict->has(''));
        self::assertTrue($dict->get('')->isSome());
        self::assertNull($dict->get('')->getOrThrow());
        self::assertFalse($dict->has(99));
        self::assertTrue($dict->get(99)->isNone());
        self::assertTrue(Dict::empty()->isEmpty());
    }

    /**
     * Rejects repeated keys even when the previous value was null.
     * 先行する値がnullでも重複キーを拒否することを検証します。
     *
     * @return void
     */
    public function testDuplicateKeysAreRejected(): void
    {
        $this->expectException(InvalidArgumentException::class);
        Dict::fromPairs([['x', null], ['x', 1]]);
    }

    /**
     * Rejects anything that is not exactly a [key, value] pair instead of guessing missing or extra elements.
     * 欠けた要素や余分な要素を推測せず、[キー, 値]の組でない入力を拒否します。
     *
     * @return void
     */
    public function testMalformedPairsAreRejectedDuringConstructionAndExpansion(): void
    {
        // GIVEN: Too few, too many, keyed and non-array pairs / 要素の過不足、連想配列、配列でない組です。
        $malformed = [
            'one element' => [[1]],
            'three elements' => [[1, 2, 3]],
            'empty pair' => [[]],
            'named elements' => [['key' => 'a', 'value' => 1]],
            'shifted offsets' => [[1 => 'value', 2 => 'extra']],
            'second pair malformed' => [['valid', 1], [2]],
        ];
        $source = Dict::fromPairs(pairs: [['source', 0]]);
        foreach ($malformed as $label => $pairs) {
            // WHEN / THEN: Neither builder stores a guessed entry / どちらの構築処理も推測した項目を保存しません。
            foreach (
                [
                    static fn (): Dict => Dict::fromPairs(pairs: $pairs),
                    static fn (): Dict => $source->flatMap(mapper: static fn (): array => $pairs),
                ] as $build
            ) {
                try {
                    $build();
                    self::fail('A malformed pair was accepted: ' . $label);
                } catch (InvalidArgumentException $error) {
                    self::assertStringContainsString('[key, value]', $error->getMessage(), $label);
                }
            }
        }
        self::assertSame([['source', 0]], $source->toPairs());
    }

    /**
     * Rejects keys that are neither integers nor strings, and entries that are not arrays, without converting them.
     * 整数でも文字列でもないキーと、配列でない項目を、変換せずに拒否します。
     *
     * @return void
     */
    public function testNonScalarAndFloatKeysAndNonArrayEntriesAreTypeErrors(): void
    {
        $source = Dict::fromPairs(pairs: [['source', 0]]);
        $entries = [];
        foreach ([1.5, 1.0, true, null, [], new stdClass()] as $key) {
            $entries[] = [$key, 'value'];
        }
        $countables = [
            Vec::of('k', 'v'), Vec::of('k', 'v', 'x'), Vec::empty(), Dict::empty(),
            new ArrayObject(['k']), new ArrayObject(['k', 'v']),
        ];
        foreach ([...$entries, ...$countables, 'ab', null, 5, new stdClass()] as $entry) {
            // WHEN / THEN: The type fails before any entry is stored / 項目を保存する前に型で失敗します。
            foreach (
                [
                    static fn (): Dict => Dict::fromPairs(pairs: [$entry]),
                    static fn (): Dict => $source->flatMap(mapper: static fn (): array => [$entry]),
                    static fn (): Dict => Dict::fromPairs(pairs: [['valid', 1], $entry]),
                ] as $build
            ) {
                try {
                    $build();
                    self::fail('A wrongly typed key or entry was accepted.');
                } catch (TypeError) {
                    self::addToAssertionCount(1);
                }
            }
        }
        self::assertSame([['source', 0]], $source->toPairs());
    }

    /**
     * Fails with a type error when a flatMap mapper returns something that cannot be iterated.
     * flatMapの変換処理が走査できない値を返した場合、型エラーで失敗します。
     *
     * @return void
     */
    public function testFlatMapRejectsAMapperResultThatIsNotIterable(): void
    {
        $source = Dict::fromPairs(pairs: [['a', 1], ['b', 2]]);
        foreach ([null, 5, 'text', new stdClass()] as $result) {
            try {
                $source->flatMap(mapper: static fn (): mixed => $result);
                self::fail('A mapper result that is not iterable was accepted.');
            } catch (TypeError) {
                self::assertSame([['a', 1], ['b', 2]], $source->toPairs());
            }
        }
    }

    /**
     * Builds from a native array in one pass, keeping PHP's own key types, values and order.
     * ネイティブ配列から一回の走査で構築し、PHPが持つキーの型・値・順序をそのまま保持します。
     *
     * @return void
     */
    public function testFromArrayKeepsNativeKeysValuesAndOrder(): void
    {
        // GIVEN: Keys PHP stores as integers and as strings, including marker-like prefixes / 整数・文字列キーの配列です。
        $object = new stdClass();
        $array = [
            5 => null, 'name' => false, '' => 0, "\0" => 'nul', "\x001" => 'prefixed', -3 => $object,
            '01' => 'leading zero', '1.5' => 'decimal', "\0\0" => 'double',
        ];
        $pairs = [
            [5, null], ['name', false], ['', 0], ["\0", 'nul'], ["\x001", 'prefixed'], [-3, $object],
            ['01', 'leading zero'], ['1.5', 'decimal'], ["\0\0", 'double'],
        ];

        // WHEN: Build without writing pairs by hand / 組を手書きせずに構築します。
        $dict = Dict::fromArray(array: $array);

        // THEN: Queries distinguish types and the array converts back unchanged / 型を区別し、元の配列へ戻せます。
        self::assertSame($pairs, $dict->toPairs());
        self::assertEquals(Dict::fromPairs(pairs: $pairs), $dict);
        self::assertTrue($dict->has(key: 5));
        self::assertFalse($dict->has(key: '5'));
        self::assertFalse($dict->has(key: '1'));
        self::assertFalse($dict->has(key: 1));
        self::assertSame('prefixed', $dict->get(key: "\x001")->getOrThrow());
        self::assertSame($object, $dict->get(key: -3)->getOrThrow());
        self::assertSame($array, $dict->toArray());
        self::assertSame([[0, 'a'], [1, 'b']], Dict::fromArray(array: ['a', 'b'])->toPairs());
        self::assertTrue(Dict::fromArray(array: [])->isEmpty());
        self::assertEquals(Dict::empty(), Dict::fromArray(array: []));
    }

    /**
     * Detaches first-level references and later changes to the source array.
     * 第一階層の参照と、構築後の元配列への変更を切り離します。
     *
     * @return void
     */
    public function testFromArrayDetachesReferencesAndLaterArrayChanges(): void
    {
        // GIVEN: One element is a reference to a mutable variable / 一つの要素が変更可能な変数への参照です。
        $value = 1;
        $array = ['referenced' => &$value, 'plain' => 2];
        $dict = Dict::fromArray(array: $array);

        // WHEN: Change the variable and the source array afterwards / 構築後に変数と元配列を変更します。
        $value = 99;
        $array['plain'] = 20;
        $array['added'] = 3;

        // THEN: The dictionary still holds the values it was built from / 構築時の値を保持します。
        self::assertSame([['referenced', 1], ['plain', 2]], $dict->toPairs());
    }

    /**
     * Keeps a numeric string key as a string when PHP really stores one in a native array.
     * PHPが実際に数値文字列キーをネイティブ配列へ格納している場合、そのキーを文字列のまま保持します。
     *
     * @return void
     */
    public function testFromArrayKeepsRealNumericStringKeysApartFromIntegerKeys(): void
    {
        // GIVEN: get_defined_vars() returns the variable name '1' as a string key / 変数名'1'が文字列キーのまま返ります。
        $array = (static function (): array {
            ${'1'} = 'string key';
            return get_defined_vars();
        })();
        self::assertSame('1', array_key_first($array));
        $array[1] = 'integer key';
        self::assertCount(2, $array);

        // WHEN: Build from the array that holds both keys / 両方のキーを持つ配列から構築します。
        $dict = Dict::fromArray(array: $array);

        // THEN: Neither entry is lost or confused with the other / どちらの項目も失わず、取り違えません。
        $pairs = [['1', 'string key'], [1, 'integer key']];
        self::assertSame($pairs, $dict->toPairs());
        self::assertEquals(Dict::fromPairs(pairs: $pairs), $dict);
        self::assertSame('string key', $dict->get(key: '1')->getOrThrow());
        self::assertSame('integer key', $dict->get(key: 1)->getOrThrow());
        self::assertSame([[1, 'integer key']], $dict->without(key: '1')->toPairs());
    }

    /**
     * Exports arrays that continue numbering from their own keys, whatever was removed before.
     * 以前に何を除去していても、自身のキーの続きから番号を振る配列を出力します。
     *
     * @return void
     */
    public function testExportedArraysAppendAfterTheirOwnKeysEvenAfterRemoval(): void
    {
        // GIVEN: Dictionaries whose highest integer key was removed / 最大の整数キーを除去した辞書です。
        $shortened = Dict::fromArray(array: ['a', 'b', 'c'])->without(key: 2)->toArray();
        $emptied = Dict::empty()->with(key: 5, value: 'v')->without(key: 5)->toArray();
        $extended = Dict::fromArray(array: ['a', 'b', 'c'])->without(key: 2)->with(key: 'x', value: 1)->toArray();

        // WHEN: Append to the exported native arrays / 出力したネイティブ配列へ追加します。
        $shortened[] = 'z';
        $emptied[] = 'first';
        $extended[] = 'z';

        // THEN: The new index follows the remaining keys, as for a freshly built array / 残ったキーの続きになります。
        self::assertSame(['a', 'b', 'z'], $shortened);
        self::assertSame(['first'], $emptied);
        self::assertSame([0 => 'a', 1 => 'b', 'x' => 1, 2 => 'z'], $extended);
    }

    /**
     * Makes replacement explicit while retaining the original insertion position.
     * 置換を明示的に行い、元の挿入位置を保つことを検証します。
     *
     * @return void
     */
    public function testImmutableUpdates(): void
    {
        $dict = Dict::fromPairs([['a', 1], ['b', 2]]);
        $updated = $dict->with('a', null)->with(1, 'x');
        self::assertSame([['a', null], ['b', 2], [1, 'x']], $updated->toPairs());
        self::assertSame([['a', 1], ['b', 2]], $dict->toPairs());
        self::assertSame([['b', 2]], $dict->without('a')->toPairs());
        self::assertSame([['a', 1], ['b', 2]], $dict->without('missing')->toPairs());
        self::assertSame([['b', 2], ['a', 3]], $dict->without('a')->with('a', 3)->toPairs());
    }

    /**
     * Maps values with their original key and extracts ordered views.
     * 元のキーとともに値を変換し、順序付きの一覧を取り出せることを検証します。
     *
     * @return void
     */
    public function testMapValuesAndViews(): void
    {
        $dict = Dict::fromPairs([[1, 'a'], ['1', 'b']]);
        self::assertSame([1, '1'], $dict->keys()->toList());
        self::assertSame(['a', 'b'], $dict->values()->toList());
        self::assertSame(
            [[1, 'int:a'], ['1', 'string:b']],
            $dict->mapValues(
                fn (string $value, int|string $key): string => get_debug_type($key) . ':' . $value,
            )->toPairs(),
        );
    }
}
