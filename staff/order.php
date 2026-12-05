<?php
/* Order handling (A10, A11, A14): confirmation calls, amendments, pick list, stage moves, bank transfers. */
require dirname(__DIR__) . '/includes/bootstrap.php';
$u = require_staff();
$o = q_one('SELECT * FROM orders WHERE order_no=?', [get('no')]);
if (!$o) {
    not_found();
}
$role = $u['role'];

/** A10.5: reduce or remove items during confirmation, then recalculate discounts, delivery, tax and total. */
function amend_order(array $o, array $u): void
{
    in_transaction(function () use ($o, $u) {
        $o = q_one('SELECT * FROM orders WHERE id=? FOR UPDATE', [$o['id']]);
        if ($o['status'] !== 'Awaiting confirmation') {
            throw new BusinessError('Orders can only be amended during confirmation.');
        }
        $item = q_one('SELECT * FROM order_items WHERE id=? AND order_id=?', [as_int(post('item_id')), $o['id']]);
        $new = as_int(post('qty'));
        if (!$item || $new === null || $new < 0 || $new >= (int)$item['qty']) {
            throw new BusinessError('During confirmation a quantity can only be reduced.');
        }
        move_stock((int)$item['variant_id'], 'Amended during confirmation', 0, -((int)$item['qty'] - $new), $u['email'],
            'Quantity reduced', $o['order_no']);
        if ($new === 0) {
            q('DELETE FROM order_items WHERE id=?', [$item['id']]);
        } else {
            q('UPDATE order_items SET qty=? WHERE id=?', [$new, $item['id']]);
        }
        $rows = q_all('SELECT oi.*, p.price_paisa FROM order_items oi JOIN variants v ON v.id=oi.variant_id
                       JOIN products p ON p.id=v.product_id WHERE oi.order_id=?', [$o['id']]);
        if (!$rows) {
            cancel_order($o, $u['email'], 'All items removed during confirmation');
            return;
        }
        $lines = array_map(fn($r) => ['name' => $r['name'], 'qty' => (int)$r['qty'], 'unit_price' => (int)$r['unit_price'],
                                      'is_sale' => (bool)$r['is_sale'], 'category' => $r['category']], $rows);
        [, $pct] = loyalty_tier(loyalty_spend((int)$o['user_id']));
        // keep the customer's promo code as long as the order still meets its minimum spend
        $promo = null;
        $note = '';
        if ($o['promo_code']) {
            $row = q_one('SELECT * FROM promo_codes WHERE code=?', [$o['promo_code']]);
            $full = array_sum(array_map(fn($r) => $r['is_sale'] ? 0 : (int)$r['price_paisa'] * (int)$r['qty'], $rows));
            if ($row && $full >= (int)$row['min_spend_paisa']) {
                $promo = ['kind' => $row['kind'], 'value' => (int)$row['value']];
            } else {
                $note = "; promo {$o['promo_code']} removed because the order is now below its minimum spend";
            }
        }
        $s = settings_all();
        $bd = price_cart($lines, $o['region'], $pct, $promo, $o['payment_method'], (int)$o['fx_rate_h'], $s);
        foreach (check_limits($bd, $o['region'], $o['payment_method'], $s) as $e) {
            if (str_contains($e, 'minimum') || str_contains($e, 'maximum')) {
                throw new BusinessError($e . ' Cancel the order instead if the customer no longer wants it.');
            }
        }
        q('UPDATE orders SET goods=?, discounts=?, delivery=?, total=?, tax=? WHERE id=?',
          [$bd['goods'], $bd['discounts'], $bd['delivery'], $bd['total'], $bd['tax'], $o['id']]);
        q('INSERT INTO order_status_log(order_id,status,staff,created_at,note) VALUES(?,?,?,?,?)',
          [$o['id'], $o['status'], $u['email'], now_str(), "Amended: {$item['name']} qty {$item['qty']} to $new; total recalculated$note"]);
    });
}

if (is_post()) {
    $action = post('action');
    try {
        if ($action === 'contact') {
            if (!has_role('handler')) forbidden();
            if (!in_array(post('method'), ['phone', 'email', 'sms'], true)
                || !in_array(post('outcome'), ['Confirmed', 'Amended', 'Cancelled by customer', 'No response'], true)) {
                throw new BusinessError('Please choose a contact method and outcome.');
            }
            record_contact($o, post('method'), post('outcome'), mb_substr(post('notes'), 0, 500), $u['email']);
        } elseif ($action === 'pick') {
            if (!has_role('warehouse')) forbidden();
            if ($o['status'] !== 'Picking and packing') {
                throw new BusinessError('Items can only be ticked while the order is being picked and packed.');
            }
            q('UPDATE order_items SET picked=1 WHERE id=? AND order_id=?', [as_int(post('item_id')), $o['id']]);
        } elseif ($action === 'advance') {
            advance($o, post('to'), $u['email'], $role, post('courier') ?: null, post('tracking') ?: null, post('reason') ?: null);
        } elseif ($action === 'amend') {
            if (!has_role('handler')) forbidden();
            amend_order($o, $u);
        } elseif ($action === 'bank_paid') {
            if (!has_role('handler')) forbidden();
            record_bank_payment($o, $u['email']);
        }
        flash('Order updated.', 'success');
    } catch (BusinessError $e) {
        flash($e->getMessage(), 'error');
    }
    redirect('staff/order.php?no=' . urlencode($o['order_no']));
}

$items = q_all('SELECT * FROM order_items WHERE order_id=? ORDER BY id', [$o['id']]);
$attempts = q_all('SELECT * FROM contact_attempts WHERE order_id=? ORDER BY id', [$o['id']]);
$log = q_all('SELECT * FROM order_status_log WHERE order_id=? ORDER BY id', [$o['id']]);
$cust = q_one('SELECT * FROM users WHERE id=?', [$o['user_id']]);
$nxt = array_values(array_filter(NEXT_STAGES[$o['status']] ?? [], fn($n) => in_array($role, ROLE_STAGES[$n] ?? [], true)));
$can_handle = has_role('handler');
$can_pick = has_role('warehouse');
$cur = $o['currency'];
page_top($o['order_no']);
?>
<h1><?= h($o['order_no']) ?> <span class="muted"><?= h($o['status']) ?></span></h1>
<div class="two"><div>
<p class="muted"><?= h($cust['full_name']) ?> &middot; <?= h($cust['mobile']) ?> &middot; <?= h($cust['email']) ?> &middot; <?= h($o['address']) ?></p>
<table><tr><th>Item</th><th>Qty</th><th class="num">Price</th><th>Pick list</th></tr>
<?php foreach ($items as $i): ?><tr><td><?= h($i['name']) ?></td><td><?php if ($o['status'] === 'Awaiting confirmation' && $can_handle): ?>
<form method="post" class="nowrap" style="display:flex;gap:4px;align-items:center"><?= csrf_field() ?><input type="hidden" name="action" value="amend"><input type="hidden" name="item_id" value="<?= (int)$i['id'] ?>"><span style="min-width:18px"><?= (int)$i['qty'] ?></span><input name="qty" type="number" min="0" max="<?= (int)$i['qty'] - 1 ?>" placeholder="new" style="width:64px" aria-label="New quantity"><button class="btn ghost">Reduce</button></form><?php else: ?><?= (int)$i['qty'] ?><?php endif; ?></td>
<td class="num"><?= fmt((int)$i['unit_price'], $cur) ?></td>
<td><?php if ($i['picked']): ?>Picked<?php elseif ($o['status'] === 'Picking and packing' && $can_pick): ?><form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="pick"><input type="hidden" name="item_id" value="<?= (int)$i['id'] ?>"><button class="btn ghost">Tick</button></form><?php else: ?>-<?php endif; ?></td></tr><?php endforeach; ?></table>
<p>Total <b><?= fmt((int)$o['total'], $cur) ?></b> &middot; <?= h(['card' => 'card ending ' . ($o['card_last4'] ?? ''), 'cod' => 'cash on delivery', 'bank' => 'bank transfer'][$o['payment_method']]) ?>
<?php if ($o['payment_method'] === 'bank'): ?> &middot; <?= $o['paid_at'] ? 'transfer received ' . h($o['paid_at']) : 'transfer not yet received' ?><?php endif; ?></p>
<?php $returns = q_all('SELECT r.*, i.name FROM return_requests r JOIN order_items i ON i.id=r.item_id WHERE r.order_id=? ORDER BY r.id', [$o['id']]); ?>
<?php if ($returns): ?><h3>Returns</h3><table><tr><th>Item</th><th>Reason</th><th>Status</th><th>Condition</th><th>Refund</th></tr>
<?php foreach ($returns as $r): ?><tr><td><?= h($r['name']) ?></td><td><?= h($r['reason']) ?></td><td><?= h($r['status']) ?></td><td><?= h($r['item_condition'] ?? '-') ?></td><td><?= h($r['refund_type']) ?></td></tr><?php endforeach; ?></table><?php endif; ?>
<?php if ($o['confirmed_at'] !== null && has_role('warehouse', 'handler')): ?><p><a class="btn ghost" href="<?= h(url('staff/print.php?no=' . urlencode($o['order_no']) . '&doc=invoice')) ?>">Print invoice</a> <a class="btn ghost" href="<?= h(url('staff/print.php?no=' . urlencode($o['order_no']) . '&doc=slip')) ?>">Print packing slip</a></p><?php endif; ?>
<h3>Status history</h3><table><?php foreach ($log as $l): ?><tr><td class="nowrap"><?= h($l['created_at']) ?></td><td><?= h($l['status']) ?></td><td><?= h($l['staff']) ?></td><td><?= h($l['note'] ?? '') ?></td></tr><?php endforeach; ?></table>
</div><div>
<?php if ($o['status'] === 'Awaiting confirmation'): ?>
<div class="card"><h3 style="margin-top:0">Confirm with customer</h3><p class="muted">Auto-cancel in <?= time_left($o) ?>. Attempts <?= count($attempts) ?>/3.<?= in_array($o['payment_method'], ['cod', 'bank'], true) ? ' This order must be confirmed by phone.' : '' ?></p>
<?php if ($can_handle): ?><form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="contact">
<label for="method">Method</label><select id="method" name="method"><option value="phone">Phone</option><option value="email">Email</option><option value="sms">SMS reply</option></select>
<label for="outcome">Outcome</label><select id="outcome" name="outcome"><option>Confirmed</option><option>Amended</option><option>Cancelled by customer</option><option>No response</option></select>
<label for="notes">Notes</label><textarea id="notes" name="notes" rows="2"></textarea><p><button class="btn">Record contact</button></p></form>
<?php else: ?><p class="muted">An Order Handler confirms this order.</p><?php endif; ?>
<table><?php foreach ($attempts as $a): ?><tr><td><?= h($a['created_at']) ?></td><td><?= h($a['method']) ?></td><td><?= h($a['outcome']) ?></td></tr><?php endforeach; ?></table></div>
<?php endif; ?>
<?php if ($o['payment_method'] === 'bank' && !$o['paid_at'] && in_array($o['status'], ['Awaiting confirmation', 'Confirmed'], true) && $can_handle): ?>
<div class="card" style="margin-top:12px"><h3 style="margin-top:0">Bank transfer</h3><p class="muted">Must arrive within 48 hours of the order or it is cancelled automatically.</p>
<form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="bank_paid"><button class="btn alt">Record transfer received</button></form></div><?php endif; ?>
<?php if ($nxt && $o['status'] !== 'Awaiting confirmation'): ?><div class="card" style="margin-top:12px"><h3 style="margin-top:0">Move to next stage</h3>
<?php foreach ($nxt as $n): ?><form method="post" style="margin-bottom:10px"><?= csrf_field() ?><input type="hidden" name="action" value="advance"><input type="hidden" name="to" value="<?= h($n) ?>">
<?php if ($n === 'Dispatched'): ?><input name="courier" placeholder="Courier name" aria-label="Courier name"><input name="tracking" placeholder="Tracking number" aria-label="Tracking number" style="margin-top:4px"><?php endif; ?>
<?php if (in_array($n, ['Not delivered', 'Cancelled'], true)): ?><input name="reason" placeholder="Reason" aria-label="Reason"><?php endif; ?>
<button class="btn <?= in_array($n, ['Cancelled', 'Not delivered'], true) ? 'danger' : '' ?>" style="margin-top:4px"><?= h($n) ?></button></form><?php endforeach; ?></div><?php endif; ?>
</div></div>
<?php page_bottom();
