<?php

declare(strict_types=1);

namespace Catenary;

use Catenary\Internal\None;
use Catenary\Internal\Some;
use JsonSerializable;
use Throwable;
use UnderflowException;

/**
 * Represents either a present value (including null) or absence.
 * nullを含む値の存在、または値の欠損を表します。
 *
 * JSON has no distinct form for absence, so encoding yields the value or null.
 * JSONには欠損を区別する表現がないため、JSONへは値またはnullとして出力します。
 *
 * @template-covariant T
 */
abstract readonly class Option implements JsonSerializable
{
    /**
     * Wraps a value without interpreting null as absence.
     * nullを欠損と解釈せず、そのまま値として包みます。
     *
     * @template U
     * @param U $value
     * @return \Catenary\Option<U>
     */
    final public static function some(mixed $value): Option
    {
        return new Some(value: $value);
    }

    /**
     * Creates an absent option, compatible with any value type.
     * 任意の値型と互換性のある欠損状態を作成します。
     *
     * @return \Catenary\Option<never>
     */
    final public static function none(): Option
    {
        return new None();
    }

    /**
     * Converts null to absence and preserves every other value.
     * nullを欠損へ変換し、それ以外の値は保持します。
     * Null-only input infers Option<never>, preserving the fallback result type.
     * nullだけの入力はOption<never>と推論し、代替処理の戻り型を保持します。
     *
     * @template U
     * @param U $value
     * @return \Catenary\Option<(U is null ? never : U)>
     */
    final public static function fromNullable(mixed $value): Option
    {
        return $value === null ? self::none() : self::some(value: $value);
    }

    /**
     * Reports whether a value is present, even when that value is null.
     * 値がnullの場合も含め、値が存在するかを返します。
     *
     * @return bool
     */
    abstract public function isSome(): bool;

    /**
     * Reports whether the option is absent.
     * 値が欠損しているかを返します。
     *
     * @return bool
     */
    final public function isNone(): bool
    {
        return !$this->isSome();
    }

    /**
     * Returns the value or throws a lazily created exception on absence.
     * 値を返し、欠損時は必要になった時点で生成した例外を送出します。
     *
     * @param callable(): \Throwable|null $exception
     * @return T
     * @throws \UnderflowException When absent and no exception factory is supplied. / 欠損時に例外生成処理の指定がない場合。
     * @throws \Throwable The exception produced by the supplied factory. / 指定した処理が生成する例外。
     */
    abstract public function getOrThrow(?callable $exception = null): mixed;

    /**
     * Returns the value or evaluates a fallback only on absence.
     * 値を返すか、欠損の場合だけ代替処理を評価します。
     *
     * @template U
     * @param callable(): U $fallback
     * @return T|U
     */
    final public function getOrElse(callable $fallback): mixed
    {
        return $this->isSome() ? $this->getOrThrow() : $fallback();
    }

    /**
     * Returns the value, or the supplied default only on absence; the default is never invoked.
     * 値を返し、欠損の場合だけ指定した既定値を返します。既定値がcallableでも呼び出しません。
     *
     * @template D
     * @param D $default
     * @return T|D
     */
    final public function getOrDefault(mixed $default): mixed
    {
        return $this->isSome() ? $this->getOrThrow() : $default;
    }

    /**
     * Returns the value, or null on absence, for nullable boundaries; a present null also reads as null.
     * nullableな境界向けに、値または欠損時のnullを返します。存在するnullもnullとして読み取ります。
     *
     * @return T|null
     */
    final public function getOrNull(): mixed
    {
        return $this->isSome() ? $this->getOrThrow() : null;
    }

    /**
     * Keeps a present option, or evaluates an alternative option only on absence.
     * 存在する場合はこのOptionを返し、欠損の場合だけ代わりのOptionを評価します。
     *
     * @template U
     * @param callable(): \Catenary\Option<U> $alternative
     * @return \Catenary\Option<T|U>
     */
    final public function orElse(callable $alternative): Option
    {
        return $this->isSome() ? $this : $alternative();
    }

    /**
     * Maps a present value once; a null result remains present.
     * 存在する値を一度変換し、結果がnullでも存在する値として保持します。
     *
     * @template U
     * @param callable(T): U $mapper
     * @return \Catenary\Option<U>
     */
    final public function map(callable $mapper): Option
    {
        return $this->isSome() ? self::some(value: $mapper($this->getOrThrow())) : self::none();
    }

    /**
     * Maps a present value, converting a null result into absence.
     * 存在する値を変換し、結果がnullなら欠損へ変換します。
     * Null-only mapper results infer Option<never>; other result types exclude null.
     * nullだけの変換結果はOption<never>と推論し、他の結果型からもnullを除外します。
     *
     * @template U
     * @param callable(T): U $mapper
     * @return \Catenary\Option<(U is null ? never : U)>
     */
    final public function mapNullable(callable $mapper): Option
    {
        return $this->isSome() ? self::fromNullable(value: $mapper($this->getOrThrow())) : self::none();
    }

    /**
     * Chains an option-producing operation without nesting options.
     * Optionを返す処理を、Optionを入れ子にせず連結します。
     *
     * @template U
     * @param callable(T): \Catenary\Option<U> $mapper
     * @return \Catenary\Option<U>
     */
    final public function flatMap(callable $mapper): Option
    {
        return $this->isSome() ? $mapper($this->getOrThrow()) : self::none();
    }

    /**
     * Keeps a present value only when the predicate accepts it.
     * 存在する値が条件を満たす場合だけ保持します。
     *
     * @param callable(T): bool $predicate
     * @return \Catenary\Option<T>
     */
    final public function filter(callable $predicate): Option
    {
        return $this->isSome() && $predicate($this->getOrThrow()) ? $this : self::none();
    }

    /**
     * Evaluates exactly one branch and returns its result.
     * 存在状態に対応する一方の分岐だけを評価して結果を返します。
     *
     * @template U
     * @param callable(): U $ifNone
     * @param callable(T): U $ifSome
     * @return U
     */
    final public function fold(callable $ifNone, callable $ifSome): mixed
    {
        return $this->isSome() ? $ifSome($this->getOrThrow()) : $ifNone();
    }

    /**
     * Encodes a present value as itself and absence as null; Some(null) and None are not distinguished.
     * 存在する値はその値、欠損はnullとしてJSONへ渡します。Some(null)とNoneは区別されません。
     *
     * @return T|null
     */
    #[\Override]
    final public function jsonSerialize(): mixed
    {
        return $this->getOrNull();
    }
}
