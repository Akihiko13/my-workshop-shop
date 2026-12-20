<?php
declare(strict_types=1);

use PHPUnit\Framework\Attributes\DataProvider;

require_once __DIR__ . '/../../part2/WorkshopOrderTestCase.php';

// 決まり：1注文につき同じ商品は10個まで。別の商品にはそれぞれの上限を適用する。
// 在庫は注文確定時に減らす。在庫不足なら注文を受け付けず、在庫も変えない。
// 初期データの在庫：1 乾麺 50、2 半生 30、3 生 10、7 地酒 12。
final class OrderQuantityTest extends WorkshopOrderTestCase
{
    public static function acceptedCarts(): array
    {
        return [
            'Q1 同じ商品10個（上限ちょうど）' => [[1 => 10]],
            'Q2 別の商品をそれぞれ10個' => [[1 => 10, 2 => 10]],
            'Q3 在庫と同じ数量' => [[3 => 10]],
        ];
    }

    #[DataProvider('acceptedCarts')]
    public function testOrderWithinLimitReducesStock(array $cart): void
    {
        $before = $this->stocks();
        $order = $this->placeOrder($cart);

        $items = query('SELECT product_id, quantity FROM order_items WHERE order_id=? ORDER BY product_id', [
            $order['id'],
        ])->fetchAll();
        $ordered = array_combine(
            array_map('intval', array_column($items, 'product_id')),
            array_map('intval', array_column($items, 'quantity')),
        );
        ksort($cart);
        self::assertSame($cart, $ordered, '注文明細の数量');

        $expected = $before;
        foreach ($cart as $id => $quantity) {
            $expected[$id] -= $quantity;
        }
        self::assertSame($expected, $this->stocks(), '注文した分だけ在庫が減る');
    }

    public static function overLimitCarts(): array
    {
        return [
            'Q4 同じ商品11個（在庫は足りる）' => [[1 => 11]],
            'Q5 在庫12の地酒を11個' => [[7 => 11]],
            'Q6 1点は10個・もう1点が11個' => [[1 => 10, 2 => 11]],
        ];
    }

    #[DataProvider('overLimitCarts')]
    public function testOrderOverLimitIsRejectedWithoutChanges(array $cart): void
    {
        $this->assertRejectedWithoutChanges($cart);
    }

    public static function shortStockCarts(): array
    {
        return [
            'Q7 在庫3の商品を4個' => [[1 => 4], [1 => 3]],
            'Q8 2点のうち1点だけ在庫不足' => [[1 => 2, 2 => 5], [2 => 4]],
            'Q9 在庫0の商品' => [[1 => 1], [1 => 0]],
        ];
    }

    #[DataProvider('shortStockCarts')]
    public function testOrderWithShortStockIsRejectedWithoutChanges(array $cart, array $stock): void
    {
        foreach ($stock as $id => $quantity) {
            query('UPDATE products SET stock=? WHERE id=?', [$quantity, $id]);
        }
        $this->assertRejectedWithoutChanges($cart);
    }

    public function testStockIsCheckedAtConfirmationNotWhenQuoted(): void
    {
        // Q10 見積もり（カート表示）の後に在庫が減った場合、確定時の在庫で判断する。
        $cart = [1 => 5];
        $quote = cartSignature(cartRows($cart));
        query('UPDATE products SET stock=4 WHERE id=1');
        $before = $this->stocks();

        try {
            createOrder(1, $cart, bin2hex(random_bytes(16)), $quote, '架空のお届け先', '', '');
            self::fail('在庫不足の注文が受け付けられました。');
        } catch (DomainException) {
        }
        self::assertSame(0, $this->orderCount());
        self::assertSame($before, $this->stocks());
    }

    private function assertRejectedWithoutChanges(array $cart): void
    {
        $before = $this->stocks();
        try {
            $this->placeOrder($cart);
            self::fail('受け付けてはいけない注文が受け付けられました。');
        } catch (DomainException) {
        }
        self::assertSame(0, $this->orderCount(), '注文を作らない');
        self::assertSame(
            0,
            (int) query('SELECT COUNT(*) FROM order_items')->fetchColumn(),
            '注文明細を作らない',
        );
        self::assertSame($before, $this->stocks(), '在庫を変えない');
        self::assertSame([], glob($this->receipts . '/*') ?: [], '注文控えを残さない');
    }

    /** @return array<int, int> */
    private function stocks(): array
    {
        $stocks = [];
        foreach (query('SELECT id, stock FROM products ORDER BY id')->fetchAll() as $row) {
            $stocks[(int) $row['id']] = (int) $row['stock'];
        }
        return $stocks;
    }

    private function orderCount(): int
    {
        return (int) query('SELECT COUNT(*) FROM orders')->fetchColumn();
    }
}
