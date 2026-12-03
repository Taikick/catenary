<?php

declare(strict_types=1);

namespace Catenary\Tests\Unit;

use Catenary\Dict;
use Catenary\Option;
use Catenary\Vec;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

/**
 * Verifies the JSON shape of each value container, including the cases JSON cannot represent.
 * 値を保持する各コンテナのJSON表現と、JSONで表せない場合の拒否を検証します。
 */
final class JsonEncodingTest extends TestCase
{
    /**
     * Encodes a list as a JSON array and nested containers by their own rules.
     * リストをJSON配列として出力し、入れ子のコンテナはそれぞれの規則で出力します。
     *
     * @return void
     */
    public function testVecEncodesAsAJsonArrayIncludingNestedContainers(): void
    {
        // GIVEN: Scalars, null and every nested container kind / スカラー・nullと各種の入れ子コンテナです。
        $values = Vec::of(
            1,
            'a',
            null,
            Vec::of(2, 3),
            Dict::fromPairs(pairs: [['k', 'v']]),
            Option::none(),
            Option::some(value: 5),
        );

        // WHEN / THEN: The list never becomes an object / リストはオブジェクトになりません。
        self::assertSame('[1,"a",null,[2,3],{"k":"v"},null,5]', json_encode($values, JSON_THROW_ON_ERROR));
        self::assertSame('[]', json_encode(Vec::empty(), JSON_THROW_ON_ERROR));
        self::assertSame('[[]]', json_encode(Vec::of(Vec::empty()), JSON_THROW_ON_ERROR));
        self::assertSame([1, 2], Vec::of(1, 2)->jsonSerialize());
    }

    /**
     * Encodes a dictionary as a JSON object in insertion order, even when empty or keyed like a list.
     * 辞書を挿入順のJSONオブジェクトとして出力します。空の場合やリストのようなキーの場合も同じです。
     *
     * @return void
     */
    public function testDictEncodesAsAJsonObjectEvenWhenEmptyOrListLike(): void
    {
        self::assertSame('{}', json_encode(Dict::empty(), JSON_THROW_ON_ERROR));
        self::assertSame(
            '{"0":"a","1":"b"}',
            json_encode(Dict::fromPairs(pairs: [[0, 'a'], [1, 'b']]), JSON_THROW_ON_ERROR),
        );
        self::assertSame(
            '{"name":"Ada","5":null,"":0,"-3":[1],"01":false}',
            json_encode(
                Dict::fromPairs(pairs: [['name', 'Ada'], [5, null], ['', 0], [-3, Vec::of(1)], ['01', false]]),
                JSON_THROW_ON_ERROR,
            ),
        );
        self::assertSame(
            '{"first":1,"1":"numeric string","second":{"nested":null}}',
            json_encode(
                Dict::fromPairs(pairs: [
                    ['first', 1], ['1', 'numeric string'], ['second', Dict::fromPairs(pairs: [['nested', null]])],
                ]),
                JSON_THROW_ON_ERROR,
            ),
        );
        self::assertSame(
            '{"0":"zero"}',
            json_encode(Dict::fromPairs(pairs: [['0', 'zero']]), JSON_THROW_ON_ERROR),
        );
    }

    /**
     * Rejects keys that would collide or disappear in a JSON object instead of dropping an entry.
     * JSONオブジェクトで衝突または消失するキーを、項目を捨てずに拒否します。
     *
     * @return void
     */
    public function testDictRejectsJsonKeyCollisionsAndUnrepresentableKeys(): void
    {
        // GIVEN: Twins of one number, and keys PHP cannot expose as object members / 同じ数の整数・文字列キーなどです。
        $cases = [
            'int then string' => [[1, 'int'], ['1', 'string']],
            'string then int' => [['-7', 'string'], ['plain', null], [-7, 'int']],
            'zero twins' => [['0', 'string'], [0, 'int']],
            'nul prefix' => [["\0hidden", 1]],
            'nul only' => [['plain', 1], ["\0", 2]],
        ];
        foreach ($cases as $label => $pairs) {
            $dict = Dict::fromPairs(pairs: $pairs);

            // WHEN / THEN: Encoding fails loudly and the dictionary is unchanged / 明示的に失敗し、辞書は変わりません。
            try {
                json_encode($dict, JSON_THROW_ON_ERROR);
                self::fail('A lossy JSON object was produced: ' . $label);
            } catch (InvalidArgumentException $error) {
                self::assertStringContainsString('toPairs()', $error->getMessage(), $label);
            }
            self::assertSame($pairs, $dict->toPairs(), $label);
        }
    }

    /**
     * Encodes a present value as itself and absence as null.
     * 存在する値はその値として、欠損はnullとして出力します。
     *
     * @return void
     */
    public function testOptionEncodesItsValueOrNull(): void
    {
        self::assertSame('5', json_encode(Option::some(value: 5), JSON_THROW_ON_ERROR));
        self::assertSame('null', json_encode(Option::none(), JSON_THROW_ON_ERROR));
        self::assertSame('null', json_encode(Option::some(value: null), JSON_THROW_ON_ERROR));
        self::assertSame('[1,2]', json_encode(Option::some(value: Vec::of(1, 2)), JSON_THROW_ON_ERROR));
        self::assertSame(
            '{"present":"x","absent":null}',
            json_encode(['present' => Option::some(value: 'x'), 'absent' => Option::none()], JSON_THROW_ON_ERROR),
        );
    }
}
