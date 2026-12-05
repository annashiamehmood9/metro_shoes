<?php
/*
 * Reorder report (A12): every variant whose available stock is at or below the low-stock threshold,
 * with recent sales to help decide how much to order. Can be downloaded as a CSV file for suppliers.
 */
require dirname(__DIR__) . '/includes/bootstrap.php';
require_staff('warehouse');
$threshold = (int)get_setting('low_stock', '5');
$since = now_dt()->modify('-30 days')->format('Y-m-d H:i:s');
// units that left stock in the last 30 days: confirmed online orders and in-store (POS) sales
$rows = q_all("SELECT v.id, v.sku, p.code, p.name, c.name AS category, v.size, v.colour, v.on_hand, v.reserved,
                      v.on_hand - v.reserved AS avail,
                      COALESCE((SELECT -SUM(h.on_hand_change) FROM stock_history h WHERE h.variant_id = v.id
                                AND h.event IN ('Order confirmed', 'Sale in store (POS)') AND h.created_at >= ?), 0) AS sold_30
               FROM variants v JOIN products p ON p.id = v.product_id
               JOIN subcategories s ON s.id = p.subcategory_id JOIN categories c ON c.id = s.category_id
               WHERE p.discontinued = 0 AND v.on_hand - v.reserved <= ?
               ORDER BY avail, sold_30 DESC, v.sku", [$since, $threshold]);

if (get('format') === 'csv') {
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="reorder-report-' . now_dt()->format('Ymd') . '.csv"');
    $out = fopen('php://output', 'w');
    fputcsv($out, ['SKU', 'Product code', 'Product', 'Category', 'Size', 'Colour', 'On hand', 'Reserved', 'Available', 'Sold in last 30 days']);
    foreach ($rows as $r) {
        fputcsv($out, [$r['sku'], $r['code'], $r['name'], $r['category'], $r['size'] ?? '', $r['colour'],
                       (int)$r['on_hand'], (int)$r['reserved'], (int)$r['avail'], (int)$r['sold_30']]);
    }
    fclose($out);
    exit;
}
page_top('Reorder report');
?>
<h1>Reorder report</h1>
<p class="muted">Variants with <?= $threshold ?> or fewer available (on hand minus reserved), most urgent first. Discontinued products are left out.
<a href="<?= h(url('staff/reorder.php?format=csv')) ?>">Download as CSV</a> &middot; <a href="<?= h(url('staff/stock.php')) ?>">Record a supplier delivery</a></p>
<table><tr><th>SKU</th><th>Product</th><th>Category</th><th>Size</th><th>Colour</th><th class="num">On hand</th><th class="num">Reserved</th><th class="num">Available</th><th class="num">Sold (30 days)</th></tr>
<?php foreach ($rows as $r): ?><tr><td><?= h($r['sku']) ?></td><td><?= h($r['name']) ?></td><td><?= h($r['category']) ?></td><td><?= h($r['size'] ?? '-') ?></td><td><?= h($r['colour']) ?></td>
<td class="num"><?= (int)$r['on_hand'] ?></td><td class="num"><?= (int)$r['reserved'] ?></td><td class="num stock <?= stock_class((int)$r['avail']) ?>"><?= (int)$r['avail'] ?></td><td class="num"><?= (int)$r['sold_30'] ?></td></tr><?php endforeach; ?>
<?php if (!$rows): ?><tr><td colspan="9">No variants need reordering.</td></tr><?php endif; ?></table>
<?php page_bottom();
