<?php
/* Customer order page: tracking (A11), cancelling before packing and requesting returns (A13). */
require __DIR__ . '/includes/bootstrap.php';
$u = require_login();
$o = q_one('SELECT * FROM orders WHERE order_no=?', [get('no')]);
if (!$o || ($u['role'] === 'customer' && (int)$o['user_id'] !== (int)$u['id'])) {
    not_found();
}
if (is_post()) {
    try {
        if (post('action') === 'cancel') {
            if (!in_array($o['status'], ['Awaiting confirmation', 'Confirmed'], true)) {
                throw new BusinessError('This order is already being prepared. Please contact Metro Shoes to cancel it.');
            }
            in_transaction(fn() => cancel_order($o, $u['email'], 'Cancelled by customer online'));
            flash('Your order has been cancelled.', 'success');
        } elseif (post('action') === 'return') {
            $item = q_one('SELECT * FROM order_items WHERE id=? AND order_id=?', [as_int(post('item_id')), $o['id']]);
            $reason = mb_substr(post('reason'), 0, 300);
            if (mb_strlen($reason) < 3) {
                throw new BusinessError('Please give a reason for the return.');
            }
            request_return($o, $item, $reason);
            flash('Return requested. Please send the item back unworn in its original packaging.', 'success');
        }
    } catch (BusinessError $e) {
        flash($e->getMessage(), 'error');
    }
    redirect('order.php?no=' . urlencode($o['order_no']));
}
$items = q_all('SELECT * FROM order_items WHERE order_id=? ORDER BY id', [$o['id']]);
$log = q_all('SELECT * FROM order_status_log WHERE order_id=? ORDER BY id', [$o['id']]);
$rets = [];
foreach (q_all('SELECT * FROM return_requests WHERE order_id=?', [$o['id']]) as $r) {
    $rets[(int)$r['item_id']] = $r;
}
$idx = array_search($o['status'], STAGES, true);
$cur = $o['currency'];
page_top('Order ' . $o['order_no']);
?>
<h1>Order <?= h($o['order_no']) ?></h1>
<p><b><?= h(CUSTOMER_TEXT[$o['status']]) ?></b><?php if ($o['tracking_no']): ?> &middot; <?= h($o['courier']) ?> tracking <?= h($o['tracking_no']) ?><?php endif; ?></p>
<div class="steps"><?php foreach (STAGES as $i => $s): ?><div class="<?= $idx !== false && $i <= $idx ? 'done' : '' ?>"><?= h($s) ?></div><?php endforeach; ?></div>
<div class="two"><div>
<table><tr><th>Item</th><th>Qty</th><th class="num">Price</th><th></th></tr>
<?php foreach ($items as $i): ?><tr><td><?= h($i['name']) ?></td><td><?= (int)$i['qty'] ?></td><td class="num"><?= fmt((int)$i['unit_price'], $cur) ?></td><td>
<?php if (isset($rets[(int)$i['id']])): ?><span class="muted">Return <?= h(strtolower($rets[(int)$i['id']]['status'])) ?></span>
<?php elseif ($o['status'] === 'Delivered'): ?><form method="post" style="display:flex;gap:4px"><?= csrf_field() ?><input type="hidden" name="action" value="return"><input type="hidden" name="item_id" value="<?= (int)$i['id'] ?>"><input name="reason" placeholder="Reason" aria-label="Reason for return"><button class="btn ghost">Return</button></form><?php endif; ?></td></tr><?php endforeach; ?></table>
<h3>Progress</h3><table><?php foreach ($log as $l): ?><tr><td class="nowrap"><?= h($l['created_at']) ?></td><td><?= h(CUSTOMER_TEXT[$l['status']] ?? $l['status']) ?></td></tr><?php endforeach; ?></table>
</div><div class="card">
<table><tr><td>Discounts</td><td class="num"><?= fmt(-(int)$o['discounts'], $cur) ?></td></tr><tr><td>Goods after discounts</td><td class="num"><?= fmt((int)$o['goods'], $cur) ?></td></tr>
<tr><td>Delivery</td><td class="num"><?= fmt((int)$o['delivery'], $cur) ?></td></tr><?php if ((int)$o['cod_fee']): ?><tr><td>COD fee</td><td class="num"><?= fmt((int)$o['cod_fee'], $cur) ?></td></tr><?php endif; ?>
<tr><th>Total</th><th class="num"><?= fmt((int)$o['total'], $cur) ?></th></tr><tr><td class="muted">Tax included</td><td class="num muted"><?= fmt((int)$o['tax'], $cur) ?></td></tr></table>
<p class="muted">Payment: <?= h(['card' => 'Card ending ' . ($o['card_last4'] ?? ''), 'cod' => 'Cash on delivery', 'bank' => 'Bank transfer'][$o['payment_method']]) ?><br>Deliver to: <?= h($o['address']) ?></p>
<?php if (in_array($o['status'], ['Awaiting confirmation', 'Confirmed'], true)): ?><form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="cancel"><button class="btn danger">Cancel order</button></form><?php endif; ?>
</div></div>
<?php page_bottom();
