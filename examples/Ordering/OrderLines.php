<?php

declare(strict_types=1);

namespace Example\Ordering;

use Catenary\Dict;
use Catenary\Option;
use Catenary\Vec;
use DomainException;

/**
 * A first-class collection: it wraps a Vec and is the only place that enforces the rules of the whole set.
 * ファーストクラスコレクションです。Vecを包み、集合全体の規則を守る唯一の場所になります。
 *
 * Vec and Dict are final, so a domain collection composes them instead of extending them.
 * VecとDictはfinalのため、ドメインの集合は継承ではなく合成で作ります。
 */
final readonly class OrderLines
{
    /**
     * Wraps lines that already satisfy the rules of this collection.
     * この集合の規則を満たしている注文行を包みます。
     *
     * @param \Catenary\Vec<\Example\Ordering\OrderLine> $lines
     * @return void
     */
    private function __construct(private Vec $lines)
    {
    }

    /**
     * Starts an order without lines.
     * 行のない注文から始めます。
     *
     * @return self
     */
    public static function empty(): self
    {
        return new self(lines: Vec::empty());
    }

    /**
     * Returns a new collection with the line added; the same SKU may appear only once.
     * 行を追加した新しい集合を返します。同じSKUは一度しか含められません。
     *
     * @param \Example\Ordering\OrderLine $line
     * @return self
     * @throws \DomainException If the SKU is already present. / SKUが既に含まれている場合。
     */
    public function add(OrderLine $line): self
    {
        if ($this->lines->any(predicate: fn (OrderLine $each): bool => $each->sku === $line->sku)) {
            throw new DomainException('The SKU is already in this order.');
        }
        return new self(lines: $this->lines->append(value: $line));
    }

    /**
     * Returns the total price of all lines; an empty order totals zero.
     * 全ての行の合計金額を返します。空の注文の合計はゼロです。
     *
     * @return int
     */
    public function total(): int
    {
        return $this->lines->fold(
            initial: 0,
            reducer: fn (int $sum, OrderLine $line): int => $sum + $line->subtotal(),
        );
    }

    /**
     * Finds a line by SKU; absence is a value, not null.
     * SKUで行を検索します。見つからない場合もnullではなく値として返します。
     *
     * @param string $sku
     * @return \Catenary\Option<\Example\Ordering\OrderLine>
     */
    public function find(string $sku): Option
    {
        return $this->lines->find(predicate: fn (OrderLine $line): bool => $line->sku === $sku);
    }

    /**
     * Returns the first line with the largest subtotal, or None for an empty order.
     * 金額が最大の最初の行を返します。空の注文ではNoneを返します。
     *
     * @return \Catenary\Option<\Example\Ordering\OrderLine>
     */
    public function mostExpensive(): Option
    {
        return $this->lines->maxBy(keyOf: fn (OrderLine $line): int => $line->subtotal());
    }

    /**
     * Returns the subtotal of each category in first-seen category order.
     * カテゴリの初出順に、カテゴリごとの小計を返します。
     *
     * @return \Catenary\Dict<string, int>
     */
    public function subtotalsByCategory(): Dict
    {
        return $this->lines
            ->groupBy(keyOf: fn (OrderLine $line): string => $line->category)
            ->mapValues(mapper: fn (Vec $group): int => $group->fold(
                initial: 0,
                reducer: fn (int $sum, OrderLine $line): int => $sum + $line->subtotal(),
            ));
    }

    /**
     * Converts explicitly at the boundary: plain rows for storage or a response, cheapest line first.
     * 境界で明示的に変換します。保存や応答に使う素の行を、金額の小さい順に返します。
     *
     * @return list<array{sku: string, subtotal: int}>
     */
    public function toRows(): array
    {
        return $this->lines
            ->sortedBy(keyOf: fn (OrderLine $line): int => $line->subtotal())
            ->map(mapper: fn (OrderLine $line): array => ['sku' => $line->sku, 'subtotal' => $line->subtotal()])
            ->toList();
    }
}
