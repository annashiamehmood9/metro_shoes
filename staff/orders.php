<?php
require dirname(__DIR__) . '/includes/bootstrap.php';
require_staff();
$status = get('status');
$rows = $status !== ''
    ? q_all('SELECT o.*, u.full_name FROM orders o JOIN users u ON u.id=o.user_id WHERE status=? ORDER BY o.id DESC', [$status])
    : q_all('SELECT o.*, u.full_name FROM orders o JOIN users u ON u.id=o.user_id ORDER BY o.id DESC');
page_top('Orders');
?>
<h1>Orders<?= $status !== '' ? ': ' . h($status) : '' ?></h1>
<p class="muted"><?php foreach (array_keys(NEXT_STAGES) as $s): ?><a href="<?= h(url('staff/orders.php?status=' . urlencode($s))) ?>"><?= h($s) ?></a> &middot; <?php endforeach; ?><a href="<?= h(url('staff/orders.php')) ?>">All</a></p>
<table><tr><th>Order</th><th>Customer</th><th>Status</th><th>Payment</th><th class="num">Total</th></tr>
<?php foreach ($rows as $o): ?><tr><td><a href="<?= h(url('staff/order.php?no=' . urlencode($o['order_no']))) ?>"><?= h($o['order_no']) ?></a></td><td><?= h($o['full_name']) ?></td><td><?= h($o['status']) ?></td><td><?= h($o['payment_method']) ?></td><td class="num"><?= fmt((int)$o['total'], $o['currency']) ?></td></tr><?php endforeach; ?></table>
<?php page_bottom();
