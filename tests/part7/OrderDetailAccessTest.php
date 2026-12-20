<?php
declare(strict_types=1);

require_once __DIR__ . '/../part2/WorkshopOrderTestCase.php';
require_once __DIR__ . '/../../src/order-detail.php';

final class OrderDetailAccessTest extends WorkshopOrderTestCase
{
    private const MEMBER_A = ['id' => 1, 'name' => '会員A', 'email' => 'member-a@example.test'];
    private const MEMBER_B = ['id' => 2, 'name' => '会員B', 'email' => 'member-b@example.test'];

    private function orderWithNote(int $member, string $note): int
    {
        $cart = [1 => 1];
        $key = bin2hex(random_bytes(16));
        return createOrder($member, $cart, $key, cartSignature(cartRows($cart)), '架空のお届け先', '', $note);
    }

    public function testSampleOrderOpensOnlyForItsOwner(): void
    {
        $own = loadOrderDetail(self::MEMBER_B, 2);
        self::assertNotNull($own);
        self::assertSame(2, $own['member_id']);

        self::assertNull(loadOrderDetail(self::MEMBER_A, 2), '会員Bの見本注文');
        self::assertNull(loadOrderDetail(self::MEMBER_A, 1002), '会員Bの見本注文');
        self::assertNull(loadOrderDetail(self::MEMBER_B, 1), '会員Aの見本注文');
    }

    public function testSampleOrderNeedsMatchingWorkshopAccount(): void
    {
        $impostor = ['id' => 1, 'name' => '別人', 'email' => 'someone@example.test'];
        self::assertNull(loadOrderDetail($impostor, 1));
    }

    public function testNewOrderOpensOnlyForItsOwner(): void
    {
        $id = $this->orderWithNote(1, '午前中に');
        $own = loadOrderDetail(self::MEMBER_A, $id);
        self::assertNotNull($own);
        self::assertSame($id, (int) $own['id']);
        self::assertSame('会員A', $own['customer']);
        self::assertCount(1, $own['items']);

        $other = loadOrderDetail(self::MEMBER_B, $id);
        // 空のテーブルでは最初の注文が1番になり、見本注文1（会員A）と番号が重なる。会員Bには見本も見せない。
        self::assertNull($other, '会員Aの注文');
    }

    public function testSampleOrderNoteTagsAreShownAsText(): void
    {
        $order = loadOrderDetail(self::MEMBER_B, 2);
        self::assertNotNull($order);
        self::assertSame('<b>不在時は宅配ボックスへ</b>', $order['note']);
        self::assertSame('&lt;b&gt;不在時は宅配ボックスへ&lt;/b&gt;', orderNoteHtml($order['note']));

        $order = loadOrderDetail(['id' => 3, 'name' => '会員C', 'email' => 'member-c@example.test'], 3);
        self::assertNotNull($order);
        self::assertSame('受け取りは&lt;b&gt;午前中&lt;/b&gt;を希望します', orderNoteHtml($order['note']));
    }

    public function testNewOrderNoteTagsAreShownAsText(): void
    {
        $note = '<b>太字</b> &lt;x&gt; "引用" \'単\'';
        $id = $this->orderWithNote(2, $note);
        $order = loadOrderDetail(self::MEMBER_B, $id);
        self::assertNotNull($order);
        self::assertSame($note, $order['note'], 'DBにも表示用にも入力どおり');
        self::assertSame(
            '&lt;b&gt;太字&lt;/b&gt; &amp;lt;x&amp;gt; &quot;引用&quot; &#039;単&#039;',
            orderNoteHtml(orderConfirmation(2, $order)['delivery_note']),
        );
        self::assertSame($note, html_entity_decode(orderNoteHtml($note), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
    }

    public function testBlankNoteOnNewOrderIsNotReplacedBySampleNote(): void
    {
        // 空のテーブルでは注文番号1になり、見本注文1（メモあり）と番号も持ち主も重なる。
        $id = $this->orderWithNote(1, '');
        self::assertSame(1, $id);
        $order = loadOrderDetail(self::MEMBER_A, $id);
        self::assertNotNull($order);
        self::assertSame('', $order['note']);
        self::assertSame('', orderNoteHtml($order['note']));
    }
}
