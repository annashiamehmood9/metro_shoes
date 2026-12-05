<?php
/* Page header and footer shared by every page. Works even when the database is down. */

/**
 * Start a page. $full = true lets a page draw full-width bands (home and category pages);
 * every other page sits in the normal 1200px column.
 */
function page_top(string $title = 'Metro Shoes', bool $full = false): void
{
    $user = null;
    $unread = 0;
    if (empty($GLOBALS['ERROR_PAGE'])) {
        try {
            $user = function_exists('current_user') ? current_user() : null;
            if ($user && $user['role'] === 'customer') {
                $unread = (int)q_val("SELECT COUNT(*) FROM notifications WHERE user_id=? AND audience='customer'", [$user['id']]);
            }
        } catch (Throwable $e) {
            $user = null;
        }
    }
    $staff = $user && $user['role'] !== 'customer';
    $region = function_exists('region') && empty($GLOBALS['ERROR_PAGE']) ? region() : ($_SESSION['region'] ?? 'PK');
    $cart_count = array_sum(array_column($_SESSION['cart'] ?? [], 'qty'));
    $here = basename($_SERVER['SCRIPT_NAME'] ?? '');
    $cat_now = $_GET['name'] ?? '';
    ?><!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="csrf-token" content="<?= h(csrf_token()) ?>">
<title><?= h($title) ?></title>
<link rel="icon" type="image/svg+xml" href="<?= h(url('assets/favicon.svg')) ?>">
<link rel="stylesheet" href="<?= h(url('assets/style.css')) ?>">
<script src="<?= h(url('assets/app.js')) ?>" defer></script>
</head>
<body>
<header class="site-header<?= $staff ? ' staff' : '' ?>" id="siteHeader"><div class="bar">
  <a class="logo" href="<?= h(url($staff ? 'staff/index.php' : 'index.php')) ?>">METRO SHOES</a>
  <button class="hamburger" type="button" aria-label="Open menu" aria-expanded="false" aria-controls="mainMenu"><span></span><span></span><span></span></button>
  <div class="menu" id="mainMenu">
  <?php if ($staff): ?>
  <nav class="nav" aria-label="Staff"><a href="<?= h(url('staff/index.php')) ?>">Dashboard</a><a href="<?= h(url('staff/orders.php')) ?>">Orders</a>
  <a href="<?= h(url('staff/stock.php')) ?>">Stock</a><a href="<?= h(url('staff/returns.php')) ?>">Returns</a>
  <?php if ($user['role'] === 'admin'): ?><a href="<?= h(url('staff/products.php')) ?>">Products</a><a href="<?= h(url('staff/promos.php')) ?>">Promo codes</a><a href="<?= h(url('staff/users.php')) ?>">Users</a><a href="<?= h(url('staff/settings.php')) ?>">Settings</a><a href="<?= h(url('staff/errors.php')) ?>">Error log</a><?php endif; ?></nav>
  <?php else: ?>
  <nav class="nav" aria-label="Shop"><?php foreach (['Shoes', 'Handbags', 'Accessories'] as $c): ?><a class="<?= $here === 'category.php' && $cat_now === $c ? 'on' : '' ?>" href="<?= h(url('category.php?name=' . $c)) ?>"><?= $c ?></a><?php endforeach; ?></nav>
  <form class="search" action="<?= h(url('search.php')) ?>" role="search"><input name="q" placeholder="Search shoes, bags..." aria-label="Search products"></form>
  <?php endif; ?>
  <div class="right">
    <?php if (!$staff): ?>
      <?php if (!$user): ?><span class="region" aria-label="Currency"><a class="<?= $region === 'PK' ? 'on' : '' ?>" href="<?= h(url('region.php?code=PK')) ?>">PKR</a><a class="<?= $region === 'UK' ? 'on' : '' ?>" href="<?= h(url('region.php?code=UK')) ?>">GBP</a></span><?php endif; ?>
      <a href="<?= h(url('cart.php')) ?>">Cart <span class="pill"><?= (int)$cart_count ?></span></a>
    <?php endif; ?>
    <?php if ($user): ?>
      <?php if (!$staff): ?><a href="<?= h(url('orders.php')) ?>">Orders</a><a href="<?= h(url('inbox.php')) ?>">Inbox <span class="pill"><?= $unread ?></span></a><a href="<?= h(url('account.php')) ?>"><?= h(explode(' ', $user['full_name'])[0]) ?></a>
      <?php else: ?><span class="who"><?= h($user['full_name']) ?> (<?= h($user['role']) ?>)</span><?php endif; ?>
      <a class="login_btn" href="<?= h(url('logout.php')) ?>">Log out</a>
    <?php else: ?><a href="<?= h(url('register.php')) ?>">Register</a><a class="login_btn" href="<?= h(url('login.php')) ?>">Log in</a><?php endif; ?>
  </div>
  </div>
</div></header>
<main class="<?= $full ? 'full' : '' ?>">
<?php foreach (function_exists('take_flashes') && session_status() === PHP_SESSION_ACTIVE ? take_flashes() : [] as [$cat, $m]): ?><div class="flash <?= h($cat) ?>"><?= h($m) ?></div><?php endforeach;
}

function page_bottom(): void
{
    ?>
</main>
<footer class="site-footer"><div class="container">
  <div class="footer_grid">
    <div class="footer_col"><div class="footer_logo">METRO SHOES</div>
      <p>Ladies' shoes, handbags and accessories from Pakistan, delivered across Pakistan and to the United Kingdom. All prices include tax.</p></div>
    <div class="footer_col"><h4>Shop</h4><ul>
      <li><a href="<?= h(url('category.php?name=Shoes')) ?>">Shoes</a></li><li><a href="<?= h(url('category.php?name=Handbags')) ?>">Handbags</a></li>
      <li><a href="<?= h(url('category.php?name=Accessories')) ?>">Accessories</a></li><li><a href="<?= h(url('search.php?q=')) ?>">All products</a></li></ul></div>
    <div class="footer_col"><h4>Customer care</h4><ul>
      <li><a href="<?= h(url('orders.php')) ?>">Track my orders</a></li><li><a href="<?= h(url('orders.php')) ?>">Returns within 14 days</a></li>
      <li><a href="<?= h(url('inbox.php')) ?>">Messages</a></li><li><a href="<?= h(url('account.php')) ?>">My account</a></li></ul></div>
    <div class="footer_col"><h4>Shopping with us</h4><ul>
      <li>Prices in PKR in Pakistan, GBP in the UK</li><li>Card, cash on delivery or bank transfer</li>
      <li>Every order confirmed by phone, email or SMS</li></ul></div>
  </div>
  <div class="footer_bottom">&copy; <?= date('Y') ?> Metro Shoes. Built by <span>Radissons Technologies</span>.</div>
</div></footer>
</body></html>
<?php
}

/** Product card used on the home, category, search and product pages. */
function product_card(array $p): void
{
    $cur = currency();
    $link = url('product.php?code=' . urlencode($p['code']));
    $avail = (int)$p['avail'];
    ?>
<div class="product_card">
  <a class="product_image" href="<?= h($link) ?>"><img src="<?= h(url('assets/img/' . $p['image'])) ?>" alt="<?= h($p['name']) ?>" loading="lazy">
  <?php if ($avail <= 0): ?><span class="product_badge out">SOLD OUT</span><?php elseif ($p['sale'] !== null): ?><span class="product_badge sale">SALE</span><?php endif; ?></a>
  <div class="product_info">
    <h3><a href="<?= h($link) ?>"><?= h($p['name']) ?></a></h3>
    <p class="product_category"><?= h($p['sub']) ?></p>
    <div class="stock <?= stock_class($avail) ?>"><?= h($p['label']) ?></div>
    <div class="product_footer">
      <span class="product_price price"><?php if ($p['sale'] !== null): ?><?= fmt($p['sale'], $cur) ?><span class="was"><?= fmt($p['price'], $cur) ?></span><?php else: ?><?= fmt($p['price'], $cur) ?><?php endif; ?></span>
      <a class="btn_add_cart" href="<?= h($link) ?>"><?= $avail > 0 ? 'Choose' : 'View' ?></a>
    </div>
  </div>
</div>
<?php
}
