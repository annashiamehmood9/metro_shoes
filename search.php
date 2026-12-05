<?php
require __DIR__ . '/includes/bootstrap.php';
$q = get('q');
$rows = $q === '' ? decorate(q_all(PRODUCT_SQL . ' ORDER BY (avail <= 0), p.name')) : decorate(q_all(PRODUCT_SQL . ' AND (p.name LIKE ? OR p.description LIKE ?) ORDER BY (avail <= 0), p.name',
    ['%' . $q . '%', '%' . $q . '%']));
page_top('Search | Metro Shoes');
?>
<h1><?= $q === '' ? 'All products' : 'Search: "' . h($q) . '"' ?></h1>
<p class="muted"><?= count($rows) ?> products</p>
<div class="grid"><?php foreach ($rows as $p) product_card($p); ?><?php if (!$rows): ?><p>No products match your search.</p><?php endif; ?></div>
<?php page_bottom();
