<?php
/* Product page: variants with live stock labels (A12), size guide for shoes (A1), recommendations (A15). */
require __DIR__ . '/includes/bootstrap.php';
$row = q_one(PRODUCT_SQL . ' AND p.code=?', [get('code')]);
if (!$row) {
    not_found();
}
$p = decorate([$row])[0];
$variants = q_all('SELECT *, on_hand - reserved AS avail FROM variants WHERE product_id=? ORDER BY id', [$p['id']]);
$recs = recommendations($p);
$u = current_user();
$wished = $u && q_one('SELECT 1 FROM wishlist WHERE user_id=? AND product_id=?', [$u['id'], $p['id']]);
$cur = currency();
page_top($p['name'] . ' | Metro Shoes');
?>
<div class="product_page">
  <div class="product_media"><img src="<?= h(url('assets/img/' . $p['image'])) ?>" alt="<?= h($p['name']) ?>"></div>
  <div>
    <div class="crumbs"><a href="<?= h(url('category.php?name=' . urlencode($p['category']))) ?>"><?= h($p['category']) ?></a> / <?= h($p['sub']) ?> &middot; <?= h($p['code']) ?></div>
    <h1><?= h($p['name']) ?></h1>
    <div class="price big_price"><?php if ($p['sale'] !== null): ?><?= fmt($p['sale'], $cur) ?><span class="was"><?= fmt($p['price'], $cur) ?></span> <span class="product_badge sale" style="position:static;vertical-align:middle">SALE</span><?php else: ?><?= fmt($p['price'], $cur) ?><?php endif; ?></div>
    <p><?= h($p['description']) ?></p>
    <form method="post" action="<?= h(url('cart.php')) ?>" class="card"><?= csrf_field() ?>
      <input type="hidden" name="action" value="add"><input type="hidden" name="code" value="<?= h($p['code']) ?>">
      <label style="margin-top:0">Choose an option</label>
      <?php foreach ($variants as $v): $a = (int)$v['avail']; ?>
      <label class="opt"><input type="radio" name="variant_id" value="<?= (int)$v['id'] ?>" <?= $a <= 0 ? 'disabled' : '' ?>>
        <?= h(trim(($v['size'] ?? '') . ' ' . $v['colour'] . ' ' . ($v['material'] ?? ''))) ?> <span class="stock <?= stock_class($a) ?>"><?= h(stock_label($a)) ?></span></label>
      <?php endforeach; ?>
      <div class="buy_row"><div><label for="qty">Quantity</label><input id="qty" type="number" name="qty" value="1" min="1" max="5"></div>
      <button class="btn">Add to cart</button></div>
    </form>
    <?php if ($u && $u['role'] === 'customer'): ?>
    <form method="post" action="<?= h(url('wishlist.php')) ?>" style="margin-top:12px"><?= csrf_field() ?><input type="hidden" name="pid" value="<?= (int)$p['id'] ?>">
      <button class="btn ghost block"><?= $wished ? '&#9829; Remove from wishlist' : '&#9825; Add to wishlist' ?></button></form>
    <?php endif; ?>
    <?php if ($p['category'] === 'Shoes'): ?>
    <h3>Size guide</h3>
    <table><tr><th>UK</th><td>3</td><td>4</td><td>5</td><td>6</td><td>7</td><td>8</td></tr>
    <tr><th>EU</th><td>36</td><td>37</td><td>38</td><td>39</td><td>40</td><td>41</td></tr>
    <tr><th>Foot length (cm)</th><td>22.0</td><td>22.8</td><td>23.6</td><td>24.4</td><td>25.2</td><td>26.0</td></tr></table>
    <?php endif; ?>
  </div>
</div>
<?php if ($recs): ?><div class="section_header" style="margin:70px 0 30px"><h2 class="section_title">You may also like</h2><p class="section_subtitle">Chosen to go with this piece</p></div><div class="grid"><?php foreach ($recs as $r) product_card($r); ?></div><?php endif; ?>
<?php page_bottom();
