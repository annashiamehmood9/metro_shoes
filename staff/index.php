<?php
/* Staff dashboard (A14): new orders with time left, orders by status, sales chart, best sellers, low stock, stage times. */
require dirname(__DIR__) . '/includes/bootstrap.php';
require_staff();
foreach (auto_cancel_overdue() as $no) {
    flash("Order $no was cancelled automatically because it was not confirmed in time.", 'info');
}
$awaiting = q_all("SELECT o.*, u.full_name FROM orders o JOIN users u ON u.id=o.user_id WHERE status='Awaiting confirmation' ORDER BY placed_at");
$by_status = q_all('SELECT status, COUNT(*) AS n FROM orders GROUP BY status ORDER BY n DESC, status');
// GBP amounts count in PKR at the rate stored on each order
$sales = [];
foreach (q_all("SELECT oi.category, SUM(oi.qty * oi.unit_price * CASE WHEN o.currency='GBP' THEN o.fx_rate_h ELSE 100 END DIV 100) AS v
                FROM order_items oi JOIN orders o ON o.id=oi.order_id
                WHERE o.status NOT IN ('Cancelled','Awaiting confirmation') GROUP BY oi.category") as $r) {
    $sales[$r['category']] = (int)$r['v'];
}
$total_since = function (int $days): int {
    $since = now_dt()->modify("-$days days")->format('Y-m-d 00:00:00');
    return (int)q_val("SELECT COALESCE(SUM(total * CASE WHEN currency='GBP' THEN fx_rate_h ELSE 100 END DIV 100), 0) FROM orders
                       WHERE status NOT IN ('Cancelled','Awaiting confirmation') AND placed_at >= ?", [$since]);
};
$top = q_all("SELECT oi.name, SUM(oi.qty) AS q FROM order_items oi JOIN orders o ON o.id=oi.order_id WHERE o.status<>'Cancelled'
              GROUP BY oi.name ORDER BY q DESC, oi.name LIMIT 10");
$low = q_all('SELECT v.sku, p.name, v.on_hand - v.reserved AS avail FROM variants v JOIN products p ON p.id=v.product_id
              WHERE v.on_hand - v.reserved <= ? ORDER BY avail, v.sku', [(int)get_setting('low_stock', '5')]);
$stage_times = q_all('SELECT a.status, ROUND(AVG(TIMESTAMPDIFF(SECOND, a.created_at, b.created_at)) / 3600, 1) AS hrs
                      FROM order_status_log a JOIN order_status_log b ON b.order_id = a.order_id
                      AND b.id = (SELECT MIN(id) FROM order_status_log WHERE order_id = a.order_id AND id > a.id AND status <> a.status)
                      GROUP BY a.status ORDER BY FIELD(a.status, ' . implode(',', array_map(fn($s) => "'$s'", array_merge(STAGES, ['Not delivered']))) . ')');
$done = q_one("SELECT SUM(status='Cancelled') AS c, SUM(confirmed_at IS NOT NULL) AS k, COUNT(*) AS n FROM orders");
$alerts = q_all("SELECT * FROM notifications WHERE audience='staff' ORDER BY id DESC LIMIT 6");
page_top('Staff dashboard');
$mx = max(array_merge(array_values($sales), [1]));
?>
<h1>Staff dashboard</h1>
<div class="kpi">
<div class="card"><span class="muted">Awaiting confirmation</span><b><?= count($awaiting) ?></b></div>
<div class="card"><span class="muted">Sales today</span><b><?= fmt($total_since(0), 'PKR') ?></b></div>
<div class="card"><span class="muted">Sales last 7 days</span><b><?= fmt($total_since(7), 'PKR') ?></b></div>
<div class="card"><span class="muted">Confirmed / cancelled</span><b><?php if ((int)$done['n']): ?><?= round(100 * $done['k'] / $done['n']) ?>% / <?= round(100 * $done['c'] / $done['n']) ?>%<?php else: ?>-<?php endif; ?></b></div>
</div>
<div class="two"><div>
<h3>New orders awaiting confirmation</h3>
<table><tr><th>Order</th><th>Customer</th><th>Payment</th><th>Time left</th></tr>
<?php foreach ($awaiting as $o): ?><tr><td><a href="<?= h(url('staff/order.php?no=' . urlencode($o['order_no']))) ?>"><?= h($o['order_no']) ?></a></td><td><?= h($o['full_name']) ?></td><td><?= h($o['payment_method']) ?></td><td><?= time_left($o) ?></td></tr><?php endforeach; ?>
<?php if (!$awaiting): ?><tr><td colspan="4">None</td></tr><?php endif; ?></table>
<h3>Sales by category (PKR)</h3>
<svg viewBox="0 0 640 170" style="max-width:640px" width="100%" role="img" aria-label="Sales by category">
<?php foreach (['Shoes', 'Handbags', 'Accessories'] as $i => $c): $v = $sales[$c] ?? 0; $w = 330 * $v / $mx; ?>
<text x="0" y="<?= 40 + $i * 50 ?>" font-family="Poppins, Arial" font-size="13" fill="#250013"><?= $c ?></text>
<rect x="100" y="<?= 24 + $i * 50 ?>" width="<?= round($w, 1) ?>" height="24" fill="<?= ['#5c002f', '#fd0054', '#c27a98'][$i] ?>" rx="3"/>
<text x="<?= round(108 + $w, 1) ?>" y="<?= 41 + $i * 50 ?>" font-family="Poppins, Arial" font-size="12" fill="#666666"><?= fmt($v, 'PKR') ?></text>
<?php endforeach; ?>
</svg>
<h3>Average hours in each stage</h3>
<table><?php foreach ($stage_times as $s): ?><tr><td><?= h($s['status']) ?></td><td class="num"><?= h($s['hrs']) ?></td></tr><?php endforeach; ?><?php if (!$stage_times): ?><tr><td>No data yet</td></tr><?php endif; ?></table>
<h3>Top 10 best sellers</h3><table><?php foreach ($top as $t): ?><tr><td><?= h($t['name']) ?></td><td class="num"><?= (int)$t['q'] ?></td></tr><?php endforeach; ?></table>
</div><div>
<h3>Orders by status</h3><table><?php foreach ($by_status as $s): ?><tr><td><a href="<?= h(url('staff/orders.php?status=' . urlencode($s['status']))) ?>"><?= h($s['status']) ?></a></td><td class="num"><?= (int)$s['n'] ?></td></tr><?php endforeach; ?></table>
<h3>Low stock <?php if (has_role('warehouse')): ?><a class="muted" style="font-size:13px;font-weight:normal" href="<?= h(url('staff/reorder.php')) ?>">reorder report</a><?php endif; ?></h3><table><?php foreach ($low as $l): ?><tr><td><?= h($l['sku']) ?></td><td class="num stock <?= (int)$l['avail'] <= 0 ? 'out' : 'low' ?>"><?= (int)$l['avail'] ?></td></tr><?php endforeach; ?></table>
<h3>Alerts</h3><?php foreach ($alerts as $a): ?><div class="flash info" style="font-size:12px"><?= h($a['message']) ?></div><?php endforeach; ?>
</div></div>
<?php page_bottom();
