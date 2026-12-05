<?php
/* Returns received (A13): condition recorded, only resellable items go back into stock. */
require dirname(__DIR__) . '/includes/bootstrap.php';
$u = require_staff('warehouse');
if (is_post()) {
    try {
        receive_return(q_one('SELECT * FROM return_requests WHERE id=?', [as_int(post('return_id'))]), post('condition'), $u['email']);
        flash('Return recorded.', 'success');
    } catch (BusinessError $e) {
        flash($e->getMessage(), 'error');
    }
    redirect('staff/returns.php');
}
$rows = q_all('SELECT r.*, o.order_no, i.name FROM return_requests r JOIN orders o ON o.id=r.order_id JOIN order_items i ON i.id=r.item_id ORDER BY r.id DESC');
page_top('Returns');
?>
<h1>Returns</h1><table><tr><th>Order</th><th>Item</th><th>Reason</th><th>Refund</th><th>Status</th><th></th></tr>
<?php foreach ($rows as $r): ?><tr><td><?= h($r['order_no']) ?></td><td><?= h($r['name']) ?></td><td><?= h($r['reason']) ?></td><td><?= h($r['refund_type']) ?></td>
<td><?= h($r['status']) ?><?php if ($r['item_condition']): ?> (<?= h($r['item_condition']) ?><?= $r['refund_delivery'] ? ', delivery refunded' : '' ?>)<?php endif; ?></td>
<td><?php if ($r['status'] === 'Requested'): ?><form method="post" style="display:flex;gap:4px"><?= csrf_field() ?><input type="hidden" name="return_id" value="<?= (int)$r['id'] ?>"><select name="condition" aria-label="Condition"><?php foreach (RETURN_CONDITIONS as $c): ?><option><?= h($c) ?></option><?php endforeach; ?></select><button class="btn">Receive</button></form><?php endif; ?></td></tr><?php endforeach; ?>
<?php if (!$rows): ?><tr><td colspan="6">No returns</td></tr><?php endif; ?></table>
<?php page_bottom();
