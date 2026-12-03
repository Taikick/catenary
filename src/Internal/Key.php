<?php

declare(strict_types=1);

namespace Catenary\Internal;

use function is_int;

/**
 * Maps typed keys to native array keys without PHP's numeric-string key coercion.
 * PHPによる数値文字列キーの変換を避けて、型付きキーをPHP配列のキーへ対応付けます。
 *
 * Integers and ordinary strings are stored unchanged. Only a string that PHP would turn into an integer key, or
 * that already starts with the marker, is stored behind a one-byte marker.
 * 整数と通常の文字列はそのまま格納します。PHPが整数キーへ変える文字列と、目印で始まる文字列だけを一バイトの目印の後ろに格納します。
 *
 * @internal
 */
final class Key
{
    /**
     * First byte of every escaped storage key; no unescaped storage key starts with it.
     * 退避した格納用キーの先頭バイトです。退避していない格納用キーはこのバイトで始まりません。
     */
    public const string ESCAPE = "\0";

    /**
     * The character after '9'. A string that does not sort below it starts with neither a digit, a minus sign
     * nor the marker, so it is never escaped and PHP never turns it into an integer key.
     * '9'の次の文字です。この文字より前に並ばない文字列は、数字・負号・目印のいずれでも始まりません。そのため退避の対象にならず、PHPが整数キーへ変えることもありません。
     */
    public const string AFTER_DIGITS = ':';

    /**
     * Offset that only exists in strings longer than any decimal integer PHP can use as a key.
     * PHPがキーにできる十進整数のどれよりも長い文字列にだけ存在する位置です。
     */
    public const int BEYOND_INTEGER_LENGTH = 20;

    /**
     * Prevents constructing this stateless internal utility.
     * 状態を持たない内部ユーティリティの生成を防ぎます。
     *
     * @return void
     */
    private function __construct()
    {
    }

    /**
     * Returns the storage key that stands for a typed key, in constant time for bounded key lengths.
     * 型付きキーの代わりに格納へ使うキーを返します。キー長が有界なら定数時間です。
     *
     * The result differs from the key exactly when the key had to be escaped. The declared type keeps the
     * caller's key type so containers stay generic over it.
     * 戻り値がキーと異なるのは、退避が必要だった場合だけです。宣言上の型は呼出し側のキー型を保ち、コンテナがその型について総称的なままになります。
     *
     * @template T of int|string
     * @param T $key
     * @return T
     */
    public static function encode(int|string $key): int|string
    {
        if (
            is_int($key)
            || $key === ''
            || ($key[0] !== self::ESCAPE
                && (isset($key[self::BEYOND_INTEGER_LENGTH]) || (string) (int) $key !== $key))
        ) {
            return $key;
        }
        return self::standingFor(key: $key, stored: self::ESCAPE . $key);
    }

    /**
     * Declares that a storage key stands for a typed key and returns it under that key's type.
     * 格納用キーが型付きキーの代わりであることを宣言し、そのキーの型として返します。
     *
     * PHP erases generic types at runtime. Containers type their storage keys as the keys they stand for, so
     * this is the single place where an escaped string takes on its key's static type.
     * PHPは総称型を実行時に保持しません。コンテナは格納用キーを、それが表すキーの型として扱います。退避した文字列がキーの静的な型を持つのは、この一箇所だけです。
     *
     * @template T of int|string
     * @param T $key The typed key. / 型付きキー。
     * @param int|string $stored Its storage form. / その格納用の形。
     * @return T
     */
    public static function standingFor(int|string $key, int|string $stored): int|string
    {
        /** @var T $stored */
        return $stored;
    }
}
