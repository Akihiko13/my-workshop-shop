<?php
declare(strict_types=1);
require_once __DIR__ . '/../database/review-orders.php';

/**
 * ログイン中の会員が、自分の注文として開ける注文の詳細を返す。ほかの会員の注文は null。
 */
function loadOrderDetail(array $member, int $orderId): ?array
{
    // DBに保存された住所・メモ・明細は、ログイン中の本人の注文からのみ取得する。
    $order = query('SELECT * FROM orders WHERE id=? AND member_id=?', [$orderId, $member['id']])->fetch();
    if ($order) {
        $order['customer'] = $member['name'];
        $order['items'] = query('SELECT * FROM order_items WHERE order_id=? ORDER BY product_id', [$orderId])->fetchAll();
        return $order;
    }

    // DBにない見本注文は、見本会員本人の注文に限って固定の控えを見せる。
    $archive = workshopOrderArchive();
    $isWorkshopMember = ($archive['accounts'][$member['id']] ?? null) === $member['email'];
    $sample = $archive['orders'][$orderId] ?? null;
    if (!$isWorkshopMember || $sample === null || $sample['member_id'] !== (int) $member['id']) {
        return null;
    }
    return $sample;
}

/**
 * 配送メモの表示用HTML。見本注文でも新しい注文でも、タグを含めて入力どおりの文字として表示する。
 */
function orderNoteHtml(string $note): string
{
    return htmlspecialchars($note, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}
