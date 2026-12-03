<?php

declare(strict_types=1);

use Catenary\Vec;
use Example\Ordering\OrderLine;
use Example\Ordering\OrderLines;

// Accept a consumer autoloader when running the installed example / 配布例では利用先のautoloadを指定できます。
require $argv[1] ?? dirname(__DIR__) . '/vendor/autoload.php';
// The domain classes live beside this script, as an application would keep them in its own namespace.
// ドメインのクラスは、アプリケーションが自身の名前空間に置くのと同じように、このスクリプトの隣に置いています。
require __DIR__ . '/Ordering/OrderLine.php';
require __DIR__ . '/Ordering/OrderLines.php';

$order = OrderLines::empty()
    ->add(line: new OrderLine(sku: 'A-1', category: 'book', unitPrice: 1200, quantity: 1))
    ->add(line: new OrderLine(sku: 'B-7', category: 'food', unitPrice: 150, quantity: 2))
    ->add(line: new OrderLine(sku: 'A-2', category: 'book', unitPrice: 800, quantity: 1));

$duplicateRejected = false;
try {
    $order->add(line: new OrderLine(sku: 'A-1', category: 'book', unitPrice: 1, quantity: 1));
} catch (DomainException) {
    $duplicateRejected = true;
}

$actual = [
    $order->total(),
    $order->find(sku: 'B-7')->map(mapper: fn (OrderLine $line): int => $line->subtotal())->getOrNull(),
    $order->find(sku: 'missing')->getOrNull(),
    $order->mostExpensive()->getOrThrow()->sku,
    OrderLines::empty()->mostExpensive()->isNone(),
    $order->subtotalsByCategory()->toArray(),
    $order->toRows(),
    json_encode(['lines' => Vec::fromIterable(items: $order->toRows())], JSON_THROW_ON_ERROR),
    $duplicateRejected,
];
$expected = [
    2300,
    300,
    null,
    'A-1',
    true,
    ['book' => 2000, 'food' => 300],
    [['sku' => 'B-7', 'subtotal' => 300], ['sku' => 'A-2', 'subtotal' => 800], ['sku' => 'A-1', 'subtotal' => 1200]],
    '{"lines":[{"sku":"B-7","subtotal":300},{"sku":"A-2","subtotal":800},{"sku":"A-1","subtotal":1200}]}',
    true,
];
if ($actual !== $expected) {
    throw new RuntimeException('The first-class collection example produced an unexpected result.');
}
echo json_encode($order->toRows(), JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR) . PHP_EOL;
