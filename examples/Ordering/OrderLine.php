<?php

declare(strict_types=1);

namespace Example\Ordering;

use DomainException;

/**
 * One line of an order: an immutable value with its own behavior.
 * 注文の一行を表す、自身の振る舞いを持つ不変の値です。
 */
final readonly class OrderLine
{
    /**
     * Rejects quantities and prices that no order line may have.
     * 注文行として成り立たない数量・単価を拒否します。
     *
     * @param string $sku
     * @param string $category
     * @param int $unitPrice
     * @param int $quantity
     * @return void
     * @throws \DomainException For a non-positive quantity or a negative price. / 数量が正でない、または単価が負の場合。
     */
    public function __construct(
        public string $sku,
        public string $category,
        public int $unitPrice,
        public int $quantity,
    ) {
        if ($quantity < 1 || $unitPrice < 0) {
            throw new DomainException('An order line needs a positive quantity and a non-negative price.');
        }
    }

    /**
     * Returns the price of this line.
     * この行の金額を返します。
     *
     * @return int
     */
    public function subtotal(): int
    {
        return $this->unitPrice * $this->quantity;
    }
}
