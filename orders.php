<?php
require __DIR__ . '/includes/bootstrap.php';
$u = require_login();
$rows = q_all('SELECT * FROM orders WHERE user_id=? ORDER BY id DESC', [$u['id']]);
page_top('Order history');
?>
<h1>Order history</h1>
<table><tr><th>Order</th><th>Placed</th><th>Status</th><th class="num">Total</th></tr>
<?php foreach ($rows as $o): ?><tr><td><a href="<?= h(url('order.php?no=' . urlencode($o['order_no']))) ?>"><?= h($o['order_no']) ?></a></td><td><?= h($o['placed_at']) ?></td><td><?= h(CUSTOMER_TEXT[$o['status']]) ?></td><td class="num"><?= fmt((int)$o['total'], $o['currency']) ?></td></tr><?php endforeach; ?>
<?php if (!$rows): ?><tr><td colspan="4">No orders yet.</td></tr><?php endif; ?></table>
<?php page_bottom();
