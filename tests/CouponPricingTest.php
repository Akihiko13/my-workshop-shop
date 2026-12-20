<?php
declare(strict_types=1);
require_once __DIR__ . '/../src/pricing.php';
use PHPUnit\Framework\TestCase;

final class CouponPricingTest extends TestCase
{
    private static function row(string $taxClass, int $unit, int $quantity): array
    {
        return ['tax_class' => $taxClass, 'unit' => $unit, 'quantity' => $quantity];
    }

    public function testNoCouponMeansNoDiscount(): void
    {
        self::assertSame(0, couponDiscount([self::row('食品', 1080, 1)], ''));
    }

    public function testCodeIsTrimmedAndCaseInsensitive(): void
    {
        self::assertSame(108, couponDiscount([self::row('食品', 1080, 1)], ' sanuki10 '));
    }

    public function testAlcoholIsExcluded(): void
    {
        self::assertSame(0, couponDiscount([self::row('お酒', 2200, 3)], 'SANUKI10'));
    }

    public function testDiscountIsRoundedDownOncePerOrder(): void
    {
        // 864 + 1382 = 2246 → 224.6 → 224（行ごとに切り捨てると 86 + 138 = 224 だが、合計で1回だけ切り捨てる）
        self::assertSame(224, couponDiscount([self::row('食品', 864, 1), self::row('食品', 1382, 1)], 'SANUKI10'));
    }

    public function testUnknownCodeIsRejected(): void
    {
        $this->expectException(DomainException::class);
        couponDiscount([self::row('食品', 1080, 1)], 'SANUKI20');
    }

    public function testFreeShippingUsesDiscountedSubtotal(): void
    {
        // 値引き前は 5,000円以上でも、値引き後が 5,000円未満なら送料がかかる
        $paid = orderTotals([self::row('食品', 5000, 1)], false, 'SANUKI10');
        self::assertSame(['subtotal' => 5000, 'discount' => 500, 'shipping' => 880, 'gift_fee' => 0, 'total' => 5380], $paid);
        // 値引き後がちょうど 5,000円なら送料無料（お酒 500円は値引きの対象外）
        $edge = orderTotals([self::row('食品', 5000, 1), self::row('お酒', 500, 1)], false, 'SANUKI10');
        self::assertSame(['subtotal' => 5500, 'discount' => 500, 'shipping' => 0, 'gift_fee' => 0, 'total' => 5000], $edge);
    }

    public function testGiftWrapIsNotDiscounted(): void
    {
        $totals = orderTotals([self::row('食品', 1080, 1)], true, 'SANUKI10');
        self::assertSame(330, $totals['gift_fee']);
        self::assertSame(1080 - 108 + 880 + 330, $totals['total']);
    }
}
