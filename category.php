<?php
/* Category page with filters and sorting (A1); live availability from the stock record (A12). */
require __DIR__ . '/includes/bootstrap.php';
$name = get('name');
if (!in_array($name, ['Shoes', 'Handbags', 'Accessories'], true)) {
    not_found();
}
$sql = PRODUCT_SQL . ' AND c.name=?';
$args = [$name];
if (get('sub') !== '') { $sql .= ' AND s.name=?'; $args[] = get('sub'); }
if (get('size') !== '') { $sql .= ' AND EXISTS (SELECT 1 FROM variants v WHERE v.product_id=p.id AND v.size=?)'; $args[] = get('size'); }
if (get('colour') !== '') { $sql .= ' AND EXISTS (SELECT 1 FROM variants v WHERE v.product_id=p.id AND v.colour=?)'; $args[] = get('colour'); }
if (get('instock') !== '') { $sql .= ' HAVING avail > 0'; }
$sorts = ['newest' => 'p.created_at DESC', 'price_asc' => 'COALESCE(p.sale_price_paisa, p.price_paisa) ASC',
          'price_desc' => 'COALESCE(p.sale_price_paisa, p.price_paisa) DESC', 'best' => 'sold DESC'];
$sort = $sorts[get('sort')] ?? $sorts['newest'];
$rows = decorate(q_all("$sql ORDER BY (avail <= 0), $sort", $args));   // sold-out products go last
// the price filter works on the displayed currency
$lo = get('min') === '' ? null : get('min');
$hi = get('max') === '' ? null : get('max');
try {
    $lo = $lo === null ? null : to_minor($lo);
    $hi = $hi === null ? null : to_minor($hi);
} catch (InvalidArgumentException $e) {
    $lo = $hi = null;
    flash('Price filters must be numbers.', 'error');
}
$rows = array_values(array_filter($rows, function ($r) use ($lo, $hi) {
    $p = $r['sale'] ?? $r['price'];
    return ($lo === null || $p >= $lo) && ($hi === null || $p <= $hi);
}));
$subs = q_all('SELECT s.name FROM subcategories s JOIN categories c ON c.id=s.category_id WHERE c.name=? ORDER BY s.id', [$name]);
$sizes = q_all('SELECT DISTINCT v.size FROM variants v JOIN products p ON p.id=v.product_id JOIN subcategories s ON s.id=p.subcategory_id
                JOIN categories c ON c.id=s.category_id WHERE c.name=? AND v.size IS NOT NULL ORDER BY v.size', [$name]);
$colours = q_all('SELECT DISTINCT v.colour FROM variants v JOIN products p ON p.id=v.product_id JOIN subcategories s ON s.id=p.subcategory_id
                  JOIN categories c ON c.id=s.category_id WHERE c.name=? ORDER BY v.colour', [$name]);
page_top("$name | Metro Shoes", true);
$sel = fn($k, $v) => get($k) === $v ? 'selected' : '';
$keep = function (array $change): string {          // same filters, one value changed
    $q = array_merge(array_filter($_GET, fn($v) => $v !== ''), $change);
    return url('category.php?' . http_build_query(array_filter($q, fn($v) => $v !== '' && $v !== null)));
};
$blurb = ['Shoes' => 'Heels, flats, sandals, sneakers, boots and bridal shoes', 'Handbags' => 'Totes, clutches, shoulder, crossbody bags and backpacks',
          'Accessories' => 'Wallets, belts, sunglasses, scarves, jewellery and shoe care'][$name];
?>
<section class="page_hero photo banner-<?= h(strtolower($name)) ?>"><h1><?= h($name) ?></h1><p><?= h($blurb) ?></p></section>
<div class="container" style="padding-top:40px;padding-bottom:70px">
<div class="pills" aria-label="Sub-categories">
  <a class="<?= get('sub') === '' ? 'on' : '' ?>" href="<?= h($keep(['sub' => null])) ?>">All</a>
  <?php foreach ($subs as $s): ?><a class="<?= get('sub') === $s['name'] ? 'on' : '' ?>" href="<?= h($keep(['sub' => $s['name']])) ?>"><?= h($s['name']) ?></a><?php endforeach; ?>
</div>
<form class="filters card">
  <input type="hidden" name="name" value="<?= h($name) ?>"><?php if (get('sub') !== ''): ?><input type="hidden" name="sub" value="<?= h(get('sub')) ?>"><?php endif; ?>
  <div><label for="f-size">Size</label><select id="f-size" name="size"><option value="">Any</option><?php foreach ($sizes as $s): ?><option <?= $sel('size', $s['size']) ?>><?= h($s['size']) ?></option><?php endforeach; ?></select></div>
  <div><label for="f-col">Colour</label><select id="f-col" name="colour"><option value="">Any</option><?php foreach ($colours as $c): ?><option <?= $sel('colour', $c['colour']) ?>><?= h($c['colour']) ?></option><?php endforeach; ?></select></div>
  <div><label>Price from / to</label><div style="display:flex;gap:6px"><input name="min" value="<?= h(get('min')) ?>" placeholder="min" aria-label="Minimum price"><input name="max" value="<?= h(get('max')) ?>" placeholder="max" aria-label="Maximum price"></div></div>
  <div><label for="f-sort">Sort by</label><select id="f-sort" name="sort"><option value="newest">Newest</option><option value="price_asc" <?= $sel('sort', 'price_asc') ?>>Price low to high</option><option value="price_desc" <?= $sel('sort', 'price_desc') ?>>Price high to low</option><option value="best" <?= $sel('sort', 'best') ?>>Best selling</option></select></div>
  <div><label for="f-stock">Availability</label><label style="margin:0;display:flex;gap:8px;align-items:center;text-transform:none;font-size:13px;letter-spacing:0;color:var(--dark);padding:10px 0"><input id="f-stock" type="checkbox" name="instock" value="1" <?= get('instock') !== '' ? 'checked' : '' ?>> In stock only</label></div>
  <div><button class="btn">Apply</button></div>
</form>
<p class="muted result_count"><?= count($rows) ?> products</p>
<div class="grid"><?php foreach ($rows as $p) product_card($p); ?><?php if (!$rows): ?><p>No products match these filters.</p><?php endif; ?></div>
</div>
<?php page_bottom();
