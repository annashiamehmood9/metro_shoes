<?php
/*
 * Printable invoice and packing slip for an order (A11, Picking and packing).
 * The invoice shows the tax included, worked out when the order was placed (A8).
 * Both are only available once the customer has confirmed the order (A10).
 */
require dirname(__DIR__) . '/includes/bootstrap.php';
require_staff('warehouse', 'handler');
$o = q_one('SELECT * FROM orders WHERE order_no=?', [get('no')]);
if (!$o) {
    not_found();
}
$doc = get('doc') === 'slip' ? 'slip' : 'invoice';
if ($o['confirmed_at'] === null) {
    flash('The invoice and packing slip are available once the order has been confirmed with the customer.', 'error');
    redirect('staff/order.php?no=' . urlencode($o['order_no']));
}
$items = q_all('SELECT i.*, v.sku, v.size, v.colour FROM order_items i JOIN variants v ON v.id=i.variant_id WHERE i.order_id=? ORDER BY i.id', [$o['id']]);
$cust = q_one('SELECT full_name, mobile, email FROM users WHERE id=?', [$o['user_id']]);
$cur = $o['currency'];
$subtotal = array_sum(array_map(fn($i) => (int)$i['qty'] * (int)$i['unit_price'], $items));  // before discounts; orders.goods is after them
$goods_net = (int)$o['total'] - (int)$o['tax'];
$rate = $goods_net > 0 ? (int)round(100 * (int)$o['tax'] / $goods_net) : 0;  // 18 or 20, as charged on this order
$tax_name = $o['region'] === 'UK' ? 'VAT' : 'Sales tax';
$pay = ['card' => 'Card ending ' . ($o['card_last4'] ?? ''), 'cod' => 'Cash on delivery', 'bank' => 'Bank transfer'][$o['payment_method']] ?? $o['payment_method'];
page_top(($doc === 'invoice' ? 'Invoice ' : 'Packing slip ') . $o['order_no']);
?>
<p class="noprint"><a href="<?= h(url('staff/order.php?no=' . urlencode($o['order_no']))) ?>">Back to the order</a> &middot;
<a href="<?= h(url('staff/print.php?no=' . urlencode($o['order_no']) . '&doc=' . ($doc === 'invoice' ? 'slip' : 'invoice'))) ?>"><?= $doc === 'invoice' ? 'Packing slip' : 'Invoice' ?></a>
&middot; <button class="btn" onclick="window.print()">Print</button></p>
<div class="card printable">
<div style="display:flex;justify-content:space-between;gap:16px;flex-wrap:wrap">
<div><h1 style="margin:0">METRO SHOES</h1><p class="muted" style="margin:4px 0">Ladies' footwear, handbags and accessories</p></div>
<div style="text-align:right"><h2 style="margin:0"><?= $doc === 'invoice' ? 'Invoice' : 'Packing slip' ?></h2>
<p style="margin:4px 0">Order <b><?= h($o['order_no']) ?></b><br>Placed <?= h(substr($o['placed_at'], 0, 16)) ?><br>Confirmed <?= h(substr($o['confirmed_at'], 0, 16)) ?></p></div>
</div>
<p><b>Deliver to</b><br><?= h($cust['full_name']) ?><br><?= h($o['address']) ?><br><?= h($cust['mobile']) ?></p>
<?php if ($doc === 'invoice'): ?>
<table><tr><th>Item</th><th class="num">Qty</th><th class="num">Unit price</th><th class="num">Line total</th></tr>
<?php foreach ($items as $i): ?><tr><td><?= h($i['name']) ?><?= $i['is_sale'] ? ' <span class="muted">(sale)</span>' : '' ?></td><td class="num"><?= (int)$i['qty'] ?></td><td class="num"><?= fmt((int)$i['unit_price'], $cur) ?></td><td class="num"><?= fmt((int)$i['qty'] * (int)$i['unit_price'], $cur) ?></td></tr><?php endforeach; ?>
<?php if ((int)$o['discounts']): ?><tr><td colspan="3">Goods</td><td class="num"><?= fmt($subtotal, $cur) ?></td></tr>
<tr><td colspan="3">Discounts<?= $o['promo_code'] ? ' (including promo ' . h($o['promo_code']) . ')' : '' ?></td><td class="num">-<?= fmt((int)$o['discounts'], $cur) ?></td></tr><?php endif; ?>
<tr><td colspan="3">Goods after discounts</td><td class="num"><?= fmt((int)$o['goods'], $cur) ?></td></tr>
<tr><td colspan="3">Delivery</td><td class="num"><?= fmt((int)$o['delivery'], $cur) ?></td></tr>
<?php if ((int)$o['cod_fee']): ?><tr><td colspan="3">Cash on delivery fee</td><td class="num"><?= fmt((int)$o['cod_fee'], $cur) ?></td></tr><?php endif; ?>
<tr><th colspan="3">Order total</th><th class="num"><?= fmt((int)$o['total'], $cur) ?></th></tr>
<tr><td colspan="3"><?= $tax_name ?> included at <?= $rate ?>%</td><td class="num"><?= fmt((int)$o['tax'], $cur) ?></td></tr>
</table>
<p>Payment: <?= h($pay) ?><?= $o['payment_method'] === 'cod' ? ' (to be collected on delivery)' : '' ?>. All prices include tax.</p>
<?php else: ?>
<table><tr><th>Packed</th><th>SKU</th><th>Item</th><th>Size</th><th>Colour</th><th class="num">Qty</th></tr>
<?php foreach ($items as $i): ?><tr><td><span class="tickbox"><?= $i['picked'] ? '&#10003;' : '' ?></span></td><td><?= h($i['sku']) ?></td><td><?= h($i['name']) ?></td><td><?= h($i['size'] ?? '-') ?></td><td><?= h($i['colour']) ?></td><td class="num"><?= (int)$i['qty'] ?></td></tr><?php endforeach; ?>
</table>
<p>Items: <?= array_sum(array_column($items, 'qty')) ?><?= $o['payment_method'] === 'cod' ? ' &middot; Cash on delivery: collect ' . fmt((int)$o['total'], $cur) : '' ?></p>
<p class="muted">Packed by: ______________________ &nbsp; Checked by: ______________________</p>
<?php endif; ?>
</div>
<?php page_bottom();
