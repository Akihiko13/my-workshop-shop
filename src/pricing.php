<?php
declare(strict_types=1);

function unitPrice(int $base, string $taxClass): int
{
    return intdiv($base * ($taxClass === '食品' ? 108 : 110), 100);
}

function shippingFee(int $subtotal): int
{
    $subtotal = intdiv($subtotal * 100, 110); // 税抜の金額に直してから判定する
    return $subtotal >= 5000 ? 0 : 880;
}

/** のし付きギフト包装料（税込）。商品数・中身の税率にかかわらず1注文1回、税抜300円・税率10%。 */
function giftWrapFee(bool $giftWrap): int
{
    return $giftWrap ? intdiv(300 * 110, 100) : 0;
}

/**
 * クール便料金（税込）。冷蔵の商品が1点でもあれば1注文につき税抜300円・税率10%。
 * 通常の送料が無料でもかかり、送料無料の判定にも値引きにも含めない。
 *
 * @param list<array<string, mixed>> $rows
 */
function coolDeliveryFee(array $rows): int
{
    foreach ($rows as $row) {
        if (!empty($row['chilled']) && (int) ($row['quantity'] ?? 0) > 0) {
            return intdiv(300 * 110, 100);
        }
    }
    return 0;
}

const COUPON_SANUKI10 = 'SANUKI10';

/**
 * クーポンの値引き額（税込）。SANUKI10 はお酒を除いた商品の税込合計の10%、1円未満切り捨て。
 * 空のコードは値引きなし。知らないコードは受け付けない。
 *
 * @param list<array{tax_class: string, unit: int, quantity: int}> $rows
 */
function couponDiscount(array $rows, string $coupon): int
{
    $code = strtoupper(trim($coupon));
    if ($code === '') {
        return 0;
    }
    if ($code !== COUPON_SANUKI10) {
        throw new DomainException('クーポンコードが正しくありません。');
    }
    $eligible = 0;
    foreach ($rows as $row) {
        if ($row['tax_class'] !== 'お酒') {
            $eligible += $row['unit'] * $row['quantity'];
        }
    }
    return intdiv($eligible * 10, 100);
}

/**
 * 注文の金額（すべて税込）。送料無料の判定には値引き後の商品合計を使う。
 * 送料・包装料は値引きしない。クール便料金は含まない（checkoutTotals() を使う）。
 *
 * @param list<array{tax_class: string, unit: int, quantity: int}> $rows
 * @return array{subtotal: int, discount: int, shipping: int, gift_fee: int, total: int}
 */
function orderTotals(array $rows, bool $giftWrap, string $coupon): array
{
    $subtotal = 0;
    foreach ($rows as $row) {
        $subtotal += $row['unit'] * $row['quantity'];
    }
    $discount = couponDiscount($rows, $coupon);
    $shipping = shippingFee($subtotal - $discount);
    $giftFee = giftWrapFee($giftWrap);
    return [
        'subtotal' => $subtotal,
        'discount' => $discount,
        'shipping' => $shipping,
        'gift_fee' => $giftFee,
        'total' => $subtotal - $discount + $shipping + $giftFee,
    ];
}

/**
 * カート・注文手続き・注文確定で使う金額（すべて税込）。orderTotals() にクール便料金を加える。
 *
 * @param list<array{tax_class: string, unit: int, quantity: int, chilled?: mixed}> $rows
 * @return array{subtotal: int, discount: int, shipping: int, gift_fee: int, cold_fee: int, total: int}
 */
function checkoutTotals(array $rows, bool $giftWrap, string $coupon): array
{
    $totals = orderTotals($rows, $giftWrap, $coupon);
    $coldFee = coolDeliveryFee($rows);
    return [
        'subtotal' => $totals['subtotal'],
        'discount' => $totals['discount'],
        'shipping' => $totals['shipping'],
        'gift_fee' => $totals['gift_fee'],
        'cold_fee' => $coldFee,
        'total' => $totals['total'] + $coldFee,
    ];
}
