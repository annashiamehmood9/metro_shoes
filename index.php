<?php
/* Home page: hero, shop by category, new arrivals with live availability (A12), why shop with us, sign-up band. */
require __DIR__ . '/includes/bootstrap.php';
$products = decorate(q_all(PRODUCT_SQL . ' ORDER BY (avail <= 0), p.created_at DESC, p.id LIMIT 8'));
$img = function (string $code): string {
    $f = q_val('SELECT image FROM products WHERE code=?', [$code]);
    return url('assets/img/' . ($f ?: 'placeholder.svg'));
};
$cats = [];
foreach (['Shoes' => 'SH-HEEL-01', 'Handbags' => 'HB-TOTE-01', 'Accessories' => 'AC-SCRF-01'] as $c => $code) {
    $subs = q_all('SELECT s.name FROM subcategories s JOIN categories c ON c.id=s.category_id WHERE c.name=? ORDER BY s.id', [$c]);
    $photo_file = 'assets/img/scenes/cat-' . strtolower($c) . '.jpg';      // category scene when present, else the product image
    $cats[$c] = [is_file(__DIR__ . '/' . $photo_file) ? url($photo_file) : $img($code), implode(', ', array_column($subs, 'name'))];
}
$edit = [['Bridal khussas', 'Hand-embellished for the wedding season', 'Shoes', 'Bridal/formal'], ['Clutch bags', 'Evening clutches for mehndi and walima', 'Handbags', 'Clutch'],
         ['Jewellery', 'Pearl drops and statement pieces', 'Accessories', 'Jewellery'], ['Heels', 'Block and stiletto heels for every outfit', 'Shoes', 'Heels']];
$cur = currency();
$tiers = DELIVERY[region()];
$free = fmt($tiers[count($tiers) - 1][0], $cur);    // free delivery from this goods total (A7)
$photo = is_file(__DIR__ . '/assets/img/hero.jpg'); // drop a photo here to use it as the hero background
$user = current_user();
page_top('Metro Shoes | Shoes, handbags and accessories', true);
?>
<section class="hero<?= $photo ? ' photo' : '' ?>"<?= $photo ? ' style="--hero-img:url(\'' . h(url('assets/img/hero.jpg')) . '\')"' : '' ?>>
  <div class="hero_inner">
    <div>
      <div class="hero_kicker">New season &middot; Pakistan &amp; United Kingdom</div>
      <h1 class="hero_title">Step into Elegance</h1>
      <p class="hero_subtitle">Heels, flats, bridal shoes, handbags and accessories, with live stock and prices in rupees or pounds.</p>
      <div class="hero_buttons">
        <a class="btn light big" href="<?= h(url('category.php?name=Shoes')) ?>">SHOP SHOES</a>
        <a class="btn outline-light big" href="<?= h(url('category.php?name=Handbags')) ?>">EXPLORE HANDBAGS</a>
      </div>
    </div>
    <div class="hero_art" aria-hidden="true">
      <div class="tile t1"><img src="<?= h($img('SH-HEEL-01')) ?>" alt=""></div>
      <div class="tile t2"><img src="<?= h($img('HB-TOTE-01')) ?>" alt=""></div>
      <div class="tile t3"><img src="<?= h($img('SH-BOOT-01')) ?>" alt=""></div>
    </div>
  </div>
</section>

<section class="section gray"><div class="container">
  <div class="section_header"><h2 class="section_title">Shop by Category</h2><p class="section_subtitle">Discover your perfect style</p></div>
  <div class="categories_grid">
  <?php foreach ($cats as $c => [$src, $subs]): ?>
    <a class="category_card" href="<?= h(url('category.php?name=' . $c)) ?>"><img src="<?= h($src) ?>" alt="<?= h($c) ?>">
      <div class="category_overlay"><h3><?= h($c) ?></h3><p><?= h($subs) ?></p><span class="category_btn">Shop now</span></div></a>
  <?php endforeach; ?>
  </div>
</div></section>

<section class="section" id="new"><div class="container">
  <div class="section_header"><h2 class="section_title">New in</h2><p class="section_subtitle">Handpicked arrivals, with availability updated live from our stores</p></div>
  <div class="grid"><?php foreach ($products as $p) product_card($p); ?></div>
  <p class="center" style="margin-top:40px"><a class="btn ghost big" href="<?= h(url('search.php?q=')) ?>">EXPLORE FULL COLLECTION</a></p>
</div></section>

<section class="section gray"><div class="container">
  <div class="section_header"><h2 class="section_title">Bridal &amp; Festive Edit</h2><p class="section_subtitle">Shoes, clutches and jewellery for weddings and Eid</p></div>
  <div class="edit_grid">
    <div class="edit_list"><?php foreach ($edit as [$t, $d, $c, $s]): ?><a class="edit_item" href="<?= h(url('category.php?name=' . $c . '&sub=' . urlencode($s))) ?>"><b><?= h($t) ?></b><span><?= h($d) ?></span></a><?php endforeach; ?></div>
    <div class="edit_photo"><img src="<?= h(url('assets/img/scenes/festive.jpg')) ?>" alt="Ivory embellished khussa, black clutch and pearl drop earrings" loading="lazy"></div>
  </div>
</div></div></section>

<section class="features"><div class="container"><div class="features_grid">
  <div class="feature_card"><div class="feature_icon"><svg viewBox="0 0 24 24"><path d="M3 7h11v9H3zM14 10h4l3 3v3h-7"/><circle cx="7" cy="17.5" r="1.8"/><circle cx="17" cy="17.5" r="1.8"/></svg></div>
    <h3>Free Delivery</h3><p>On orders of <?= h($free) ?> or more</p></div>
  <div class="feature_card"><div class="feature_icon"><svg viewBox="0 0 24 24"><path d="M4 12a8 8 0 1 0 3-6.2"/><path d="M4 4v4h4"/></svg></div>
    <h3>Easy Returns</h3><p>14 days for unworn items in their box</p></div>
  <div class="feature_card"><div class="feature_icon"><svg viewBox="0 0 24 24"><rect x="5" y="11" width="14" height="9" rx="2"/><path d="M8 11V8a4 4 0 0 1 8 0v3"/></svg></div>
    <h3>Secure Payment</h3><p>Card, cash on delivery or bank transfer</p></div>
  <div class="feature_card"><div class="feature_icon"><svg viewBox="0 0 24 24"><path d="M5 4h4l2 5-2.5 1.5a11 11 0 0 0 5 5L15 13l5 2v4a2 2 0 0 1-2 2A16 16 0 0 1 3 6a2 2 0 0 1 2-2"/></svg></div>
    <h3>Personal Confirmation</h3><p>We contact you to confirm every order</p></div>
</div></div></section>

<section class="cta"><div class="container">
<?php if ($user && $user['role'] === 'customer'): ?>
  <h2>Welcome back, <?= h(explode(' ', $user['full_name'])[0]) ?></h2>
  <p>Follow every order from confirmation to delivery, and keep your favourite pieces in your wishlist.</p>
  <a class="btn dark big" href="<?= h(url('orders.php')) ?>">TRACK MY ORDERS</a>
<?php else: ?>
  <h2>Join Metro Shoes</h2>
  <p>Create an account to check out, track every order, save a wishlist and earn loyalty discounts of up to 10%.</p>
  <a class="btn dark big" href="<?= h(url('register.php')) ?>">CREATE AN ACCOUNT</a>
<?php endif; ?>
</div></section>
<?php page_bottom();
