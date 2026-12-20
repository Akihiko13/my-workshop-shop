<?php
declare(strict_types=1);

require_once __DIR__ . '/../../part2/WorkshopOrderTestCase.php';

final class InvalidCouponOrderTest extends WorkshopOrderTestCase
{
    public function testUnknownCouponRejectsOrderWithoutChangingStock(): void
    {
        $cart = [1 => 2];
        $key = bin2hex(random_bytes(16));
        try {
            createOrder(1, $cart, $key, cartSignature(cartRows($cart)), '見本のお届け先', '', '', false, 'SANUKI99');
            self::fail('不正なクーポンで注文が作られた');
        } catch (DomainException $e) {
            self::assertSame('クーポンコードが正しくありません。', $e->getMessage());
        }
        self::assertSame(0, (int) query('SELECT COUNT(*) FROM orders')->fetchColumn());
        self::assertSame(50, (int) query('SELECT stock FROM products WHERE id=1')->fetchColumn());
        self::assertSame([], glob($this->receipts . '/*') ?: []);
    }
}
