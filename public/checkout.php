<?php
declare(strict_types=1);
require __DIR__ . '/../src/web.php';
require __DIR__ . '/../src/orders.php';
$member = requireMember();
$post = isPost();
$key = input($_POST, 'key');
if ($post && $key !== '') {
    $existing = query('SELECT id FROM orders WHERE checkout_key=? AND member_id=?', [
        $key,
        $member['id'],
    ])->fetchColumn();
    if ($existing) {
        redirect('/order.php?id=' . $existing);
    }
}
$cart = $_SESSION['cart'] ?? [];
if (!$cart) {
    redirect('/cart.php');
}
$rows = cartRows($cart);
$address = input($_POST, 'address');
$date = input($_POST, 'delivery_date');
$note = input($_POST, 'note');
$giftWrap = $post && input($_POST, 'gift_wrap') === '1';
$coupon = mb_substr(input($_POST, 'coupon'), 0, 32);
$applyOnly = $post && input($_POST, 'action') === 'apply';
$tomorrow = (new DateTimeImmutable('tomorrow'))->format('Y-m-d');
$error = '';
// 画面の金額は包装なしで計算し、包装ありの合計には包装料を足して見せる。
try {
    $totals = checkoutTotals($rows, false, $coupon);
} catch (DomainException $e) {
    $totals = checkoutTotals($rows, false, '');
    if ($post) {
        $error = $e->getMessage();
    }
}
if ($post && !$applyOnly && $error === '') {
    $parsed = DateTimeImmutable::createFromFormat('!Y-m-d', $date);
    if (empty($_SESSION['checkout']) || !hash_equals($_SESSION['checkout']['key'], $key)) {
        $error = 'カートの内容を確認して、もう一度注文してください。';
    } elseif ($address === '' || mb_strlen($address) > 200 || mb_strlen($note) > 500) {
        $error = 'お届け先は200文字以内、配送メモは500文字以内で入力してください。';
    } elseif ($date !== '' && (!$parsed || $parsed->format('Y-m-d') !== $date || $date < $tomorrow)) {
        $error = 'お届け希望日は明日以降の日付を選んでください。';
    } else {
        try {
            $id = createOrder(
                (int) $member['id'],
                $cart,
                $key,
                $_SESSION['checkout']['quote'],
                $address,
                $date,
                $note,
                $giftWrap,
                $coupon,
            );
            unset($_SESSION['cart'], $_SESSION['checkout']);
            redirect('/order.php?id=' . $id);
        } catch (DomainException $e) {
            $error = $e->getMessage();
        }
    }
}
$_SESSION['checkout'] = ['key' => bin2hex(random_bytes(16)), 'quote' => cartSignature($rows)];
pageStart('注文手続き');
?>
<a class="back" href="/cart.php">← カート</a>
<h1>注文手続き</h1>
<div class="columns">
    <form method="post" class="panel form"><?= csrfField() ?>
        <input type="hidden" name="key" value="<?= h($_SESSION['checkout']['key']) ?>">
        <?php if ($error): ?>
        <p role="alert" class="error"><?= h($error) ?></p>
        <?php endif; ?>
        <label>お届け先（架空の住所）
            <input name="address" maxlength="200" value="<?= h($address) ?>" required>
        </label>
        <label>お届け希望日（任意）
            <input name="delivery_date" type="date" min="<?= $tomorrow ?>" value="<?= h($date) ?>">
        </label>
        <label>配送メモ（任意）<textarea name="note" maxlength="500"><?= h($note) ?></textarea>
        </label>
        <label class="check"><input type="checkbox" name="gift_wrap" value="1" <?= $giftWrap ? 'checked' : '' ?>>
            お歳暮用のし付きギフト包装にする（1注文につき<?= yen(giftWrapFee(true)) ?>）
        </label>
        <label>クーポンコード（任意・1注文につき1枚）
            <input name="coupon" maxlength="32" autocomplete="off" value="<?= h($coupon) ?>">
        </label>
        <button name="action" value="apply" class="secondary" formnovalidate>クーポンを適用</button>
        <p>決済方法は研修用ダミー決済です。</p>
        <button name="action" value="order">注文を確定する</button>
    </form>
    <section class="summary">
        <h2>注文内容</h2><?php foreach ($rows as $row): ?><p><?= h($row['name']) ?> × <?= $row['quantity'] ?>
            <b><?= yen($row['unit'] * $row['quantity']) ?></b></p>
        <?php endforeach; ?>
        <?php if ($totals['discount'] > 0): ?>
        <p>クーポン値引き（お酒を除く商品の10%） <b>-<?= yen($totals['discount']) ?></b></p>
        <?php endif; ?>
        <p>送料 <b><?= yen($totals['shipping']) ?></b></p>
        <?php if ($totals['cold_fee'] > 0): ?>
        <p>クール便料金（冷蔵商品を含むため） <b><?= yen($totals['cold_fee']) ?></b></p>
        <?php endif; ?>
        <p>お支払い合計（包装なし） <strong><?= yen($totals['total']) ?></strong></p>
        <p>のし付きギフト包装を選んだ場合 <b>+<?= yen(giftWrapFee(true)) ?></b></p>
        <p>お支払い合計（包装あり） <strong><?= yen($totals['total'] + giftWrapFee(true)) ?></strong></p>
    </section>
</div>
<?php pageEnd(); ?>
