<?php

declare(strict_types=1);

namespace Catenary\Tests\Unit;

use LogicException;
use PHPUnit\Framework\TestCase;
use Catenary\Option;
use UnderflowException;

/**
 * Tests the distinction between absence and a present value.
 * 値がない状態と、値が存在する状態の区別を検証します。
 */
final class OptionTest extends TestCase
{
    /**
     * Preserves null, false, zero and empty strings when explicitly present.
     * 明示的に保持したnull・false・ゼロ・空文字を欠損扱いしないことを検証します。
     *
     * @return void
     */
    public function testSomePreservesEveryValue(): void
    {
        foreach ([null, false, 0, '', []] as $value) {
            $option = Option::some(value: $value);
            self::assertTrue($option->isSome());
            self::assertFalse($option->isNone());
            self::assertSame($value, $option->getOrThrow());
        }
    }

    /**
     * Converts only null into absence at nullable boundaries.
     * nullableな境界でnullだけを欠損へ変換することを検証します。
     *
     * @return void
     */
    public function testFromNullable(): void
    {
        self::assertTrue(Option::fromNullable(value: null)->isNone());
        foreach ([false, 0, ''] as $value) {
            self::assertSame($value, Option::fromNullable(value: $value)->getOrThrow());
        }
    }

    /**
     * Evaluates null-only mapping and its fallback once while preserving explicit Some(null).
     * nullだけを返す変換と代替処理を各一度評価し、明示したSome(null)を保持します。
     *
     * @return void
     */
    public function testNullOnlyMappingAndFallback(): void
    {
        // GIVEN: a nullable conversion and an explicit present null use different contracts.
        $maps = $fallbacks = 0;
        $mapper = function () use (&$maps): null {
            ++$maps;
            return null;
        };
        $fallback = function () use (&$fallbacks): string {
            ++$fallbacks;
            return 'missing';
        };

        // WHEN: null-only results are consumed through the lazy fallback.
        $direct = Option::fromNullable(value: null)->getOrElse(fallback: $fallback);
        $mapped = Option::some(value: 1)->mapNullable(mapper: $mapper)->getOrElse(fallback: $fallback);
        $absent = Option::none()->mapNullable(mapper: $mapper)->getOrElse(fallback: $fallback);
        $presentNull = Option::some(value: null)->getOrElse(fallback: $fallback);

        // THEN: only the present branch maps, and only absent values evaluate the fallback.
        self::assertSame(['missing', 'missing', 'missing', null], [$direct, $mapped, $absent, $presentNull]);
        self::assertSame(1, $maps);
        self::assertSame(3, $fallbacks);
    }

    /**
     * Distinguishes ordinary mapping from nullable mapping.
     * 通常の変換とnullを欠損へ変換する操作の違いを検証します。
     *
     * @return void
     */
    public function testMapping(): void
    {
        $some = Option::some(value: 2);
        self::assertSame('4', $some->map(fn (int $n): string => (string) ($n * 2))->getOrThrow());
        self::assertTrue($some->map(fn (): null => null)->isSome());
        self::assertTrue($some->mapNullable(fn (): null => null)->isNone());
        self::assertSame(4, $some->mapNullable(fn (int $n): ?int => $n * 2)->getOrThrow());
        self::assertSame(3, $some->flatMap(fn (int $n): Option => Option::some(value: $n + 1))->getOrThrow());
        self::assertTrue($some->filter(fn (int $n): bool => $n > 5)->isNone());
        self::assertSame($some, $some->filter(fn (int $n): bool => $n === 2));
        self::assertSame(2, $some->getOrThrow());
    }

    /**
     * Never invokes value callbacks for an absent option.
     * 値がない場合に値用コールバックを呼ばないことを検証します。
     *
     * @return void
     */
    public function testNoneShortCircuits(): void
    {
        $fail = fn () => self::fail('An absent option evaluated a value callback.');
        $none = Option::none();
        self::assertTrue($none->map($fail)->isNone());
        self::assertTrue($none->mapNullable($fail)->isNone());
        self::assertTrue($none->flatMap($fail)->isNone());
        self::assertTrue($none->filter($fail)->isNone());
        self::assertSame('missing', $none->fold(fn (): string => 'missing', $fail));
    }

    /**
     * Evaluates only the selected fallback or fold branch.
     * 選択された代替処理またはfoldの分岐だけを評価することを検証します。
     *
     * @return void
     */
    public function testLazyFallbackAndFold(): void
    {
        self::assertSame(4, Option::none()->getOrElse(fn (): int => 4));
        $fail = fn () => self::fail('An unused fallback was evaluated.');
        self::assertSame(null, Option::some(value: null)->getOrElse($fail));
        self::assertSame('3', Option::some(value: 3)->fold($fail, fn (int $n): string => (string) $n));
    }

    /**
     * Throws a standard exception when an absent value is required.
     * 欠損値を取り出そうとした場合に標準例外を送出することを検証します。
     *
     * @return void
     */
    public function testMissingValueThrows(): void
    {
        $this->expectException(UnderflowException::class);
        Option::none()->getOrThrow();
    }

    /**
     * Supports a lazily created domain-specific exception.
     * 呼び出し側固有の例外を必要時だけ生成できることを検証します。
     *
     * @return void
     */
    public function testCustomException(): void
    {
        $exception = new LogicException('Missing record');
        $this->expectExceptionObject($exception);
        Option::none()->getOrThrow(fn (): LogicException => $exception);
    }

    /**
     * Checks identity, composition and monadic laws over representative values.
     * 代表値を使って恒等則・合成則・モナド則を検証します。
     *
     * @return void
     */
    public function testAlgebraicLaws(): void
    {
        $f = fn (int $n): int => $n + 3;
        $g = fn (int $n): int => $n * 2;
        $bind = fn (int $n): Option => $n < 0 ? Option::none() : Option::some(value: $n + 1);
        $next = fn (int $n): Option => Option::some(value: $n * 3);
        foreach (range(-10, 10) as $value) {
            $option = Option::some(value: $value);
            self::assertEquals($option, $option->map(fn (int $n): int => $n));
            self::assertEquals($option->map($f)->map($g), $option->map(fn (int $n): int => $g($f($n))));
            self::assertEquals($bind($value), $option->flatMap($bind));
            self::assertEquals($option, $option->flatMap(Option::some(...)));
            self::assertEquals(
                $option->flatMap($bind)->flatMap($next),
                $option->flatMap(fn (int $n): Option => $bind($n)->flatMap($next)),
            );
        }
    }

    /**
     * Reads a value directly as null or a supplied default without invoking anything.
     * 何も呼び出さず、値をnullまたは指定した既定値として直接取り出します。
     *
     * @return void
     */
    public function testGetOrNullAndGetOrDefaultReadWithoutCallbacks(): void
    {
        // GIVEN: A callable used as a plain default value / 通常の既定値として渡すcallableです。
        $callable = fn () => throw new LogicException('A value default must not be invoked.');

        // WHEN / THEN: Presence wins, including a present null / 存在するnullも含め、存在する値を優先します。
        self::assertSame(3, Option::some(value: 3)->getOrNull());
        self::assertSame(0, Option::some(value: 0)->getOrNull());
        self::assertNull(Option::none()->getOrNull());
        self::assertNull(Option::some(value: null)->getOrNull());
        self::assertSame(0, Option::some(value: 0)->getOrDefault(default: 9));
        self::assertNull(Option::some(value: null)->getOrDefault(default: 9));
        self::assertSame(9, Option::none()->getOrDefault(default: 9));
        self::assertNull(Option::none()->getOrDefault(default: null));
        self::assertSame($callable, Option::none()->getOrDefault(default: $callable));
        self::assertSame('kept', Option::some(value: 'kept')->getOrDefault(default: $callable));
    }

    /**
     * Keeps a present option, including Some(null), and evaluates the alternative only when absent.
     * Some(null)を含め存在するOptionはそのまま返し、欠損時だけ代わりのOptionを評価します。
     *
     * @return void
     */
    public function testOrElseEvaluatesTheAlternativeOnlyWhenAbsent(): void
    {
        // GIVEN: A counted alternative / 呼出し回数を数える代替処理です。
        $calls = 0;
        $alternative = Option::some(value: 2);
        $supply = function () use (&$calls, $alternative): Option {
            ++$calls;
            return $alternative;
        };
        $presentNull = Option::some(value: null);

        // WHEN / THEN: The same instances come back and the alternative runs once / 同じインスタンスを返し、代替は一回だけ実行します。
        self::assertSame($presentNull, $presentNull->orElse(alternative: $supply));
        self::assertSame(0, $calls);
        self::assertSame($alternative, Option::none()->orElse(alternative: $supply));
        self::assertSame(1, $calls);
        self::assertTrue(Option::none()->orElse(alternative: fn (): Option => Option::none())->isNone());
        self::assertSame(
            'fallback',
            Option::none()->orElse(alternative: fn (): Option => Option::none())
                ->orElse(alternative: fn (): Option => Option::some(value: 'fallback'))->getOrThrow(),
        );
    }
}
