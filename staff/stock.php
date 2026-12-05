<?php
/* Live stock (A12): one record per variant shared with the store tills, with a full history. */
require dirname(__DIR__) . '/includes/bootstrap.php';
$u = require_staff('warehouse');
if (is_post()) {
    $vid = as_int(post('variant_id'));
    $qty = as_int(post('qty'));
    $kind = post('kind');
    $reason = mb_substr(post('reason'), 0, 255);
    try {
        if (!$vid || !q_one('SELECT 1 FROM variants WHERE id=?', [$vid])) {
            throw new BusinessError('Please choose a variant.');
        }
        if (!$qty || $qty <= 0) {
            throw new BusinessError('Quantity must be a positive whole number.');
        }
        if ($kind === 'pos') {
            if (available($vid) < $qty) {
                throw new BusinessError('Not enough available stock for this in-store sale.');
            }
            move_stock($vid, 'Sale in store (POS)', -$qty, 0, $u['email'], $reason ?: 'Till sale');
        } elseif ($kind === 'supplier') {
            move_stock($vid, 'Supplier delivery', $qty, 0, $u['email'], $reason ?: 'Goods received');
        } elseif (in_array($kind, ['adjust_up', 'adjust_down'], true)) {
            if ($u['role'] !== 'admin') forbidden();
            if ($reason === '') {
                throw new BusinessError('A reason is required for a manual adjustment.');
            }
            move_stock($vid, 'Manual adjustment', $kind === 'adjust_up' ? $qty : -$qty, 0, $u['email'], $reason);
        } else {
            throw new BusinessError('Please choose a movement.');
        }
        flash('Stock updated.', 'success');
    } catch (BusinessError $e) {
        flash($e->getMessage(), 'error');
    }
    redirect('staff/stock.php');
}
$variants = q_all('SELECT v.*, p.name, v.on_hand - v.reserved AS avail FROM variants v JOIN products p ON p.id=v.product_id ORDER BY p.name, v.sku');
$hist = q_all('SELECT h.*, v.sku FROM stock_history h JOIN variants v ON v.id=h.variant_id ORDER BY h.id DESC LIMIT 25');
page_top('Live stock');
?>
<h1>Live stock</h1>
<p><a href="<?= h(url('staff/reorder.php')) ?>">Reorder report</a> (variants at or below the low-stock level)</p>
<div class="two"><div><table><tr><th>SKU</th><th>Product</th><th class="num">On hand</th><th class="num">Reserved</th><th class="num">Available</th></tr>
<?php foreach ($variants as $v): ?><tr><td><?= h($v['sku']) ?></td><td><?= h($v['name']) ?></td><td class="num"><?= (int)$v['on_hand'] ?></td><td class="num"><?= (int)$v['reserved'] ?></td><td class="num stock <?= stock_class((int)$v['avail']) ?>"><?= (int)$v['avail'] ?></td></tr><?php endforeach; ?></table></div>
<div class="card"><h3 style="margin-top:0">Record a movement</h3><form method="post"><?= csrf_field() ?>
<label for="variant">Variant</label><select id="variant" name="variant_id"><?php foreach ($variants as $v): ?><option value="<?= (int)$v['id'] ?>"><?= h($v['sku']) ?></option><?php endforeach; ?></select>
<label for="kind">Movement</label><select id="kind" name="kind"><option value="pos">Sale in store (POS)</option><option value="supplier">Delivery from supplier</option><?php if ($u['role'] === 'admin'): ?><option value="adjust_up">Adjustment + (stock count)</option><option value="adjust_down">Adjustment - (damage, loss)</option><?php endif; ?></select>
<label for="qty">Quantity</label><input id="qty" name="qty" type="number" min="1"><label for="reason">Reason</label><input id="reason" name="reason"><p><button class="btn">Save</button></p></form></div></div>
<h3>Stock history (latest 25)</h3><table><tr><th>When</th><th>SKU</th><th>Event</th><th class="num">On hand</th><th class="num">Reserved</th><th>By</th><th>Order</th><th>Reason</th></tr>
<?php foreach ($hist as $r): ?><tr><td class="nowrap"><?= h($r['created_at']) ?></td><td><?= h($r['sku']) ?></td><td><?= h($r['event']) ?></td><td class="num"><?= sprintf('%+d', $r['on_hand_change']) ?></td><td class="num"><?= sprintf('%+d', $r['reserved_change']) ?></td><td><?= h($r['actor']) ?></td><td><?= h($r['order_no'] ?? '') ?></td><td><?= h($r['reason'] ?? '') ?></td></tr><?php endforeach; ?></table>
<?php page_bottom();
