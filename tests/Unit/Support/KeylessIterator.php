<?php

declare(strict_types=1);

namespace Catenary\Tests\Unit\Support;

use ArrayIterator;
use LogicException;

/**
 * An iterator whose values can be read but whose keys cannot: asking for a key fails.
 * 値は読めますが、キーは読めないイテレータです。キーを要求すると失敗します。
 *
 * @extends \ArrayIterator<array-key, mixed>
 */
final class KeylessIterator extends ArrayIterator
{
    /**
     * Refuses to report a key, because reading values must never need one.
     * キーの報告を拒否します。値の読取りにキーは不要なためです。
     *
     * @return never
     * @throws \LogicException Always. / 常に送出します。
     */
    #[\Override]
    public function key(): never
    {
        throw new LogicException('Only values may be read from this iterator.');
    }
}
