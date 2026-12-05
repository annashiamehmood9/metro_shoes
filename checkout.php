<?php
/* One-page checkout (A4 to A10): currency and rate lock, discounts, delivery, tax, limits, payment, order placement. */
require __DIR__ . '/includes/bootstrap.php';
$u = require_login();
if ($u['role'] !== 'customer') {
    forbidden();
}
$reg = $u['region'];
if ($reg === 'UK') {
    [$rate, $usable] = current_rate();
    if (!$usable) {
        flash('UK checkout is unavailable because we cannot get a current exchange rate. Please try later.', 'error');
        redirect('cart.php');
    }
    if (locked_rate() === null) {  // A4: lock the rate for 30 minutes when checkout starts
        $_SESSION['locked_rate'] = ['rate_h' => $rate, 'at' => now_str()];
    }
}
$lines = build_cart();
if (!$lines) {
    redirect('cart.php');
}
$payment = is_post() ? post('payment', 'card') : get('payment', 'card');
if (!in_array($payment, ['card', 'cod', 'bank'], true) || ($reg !== 'PK' && $payment !== 'card')) {
    $payment = 'card';
}
$bd = price_current($lines, $payment);
$addrs = q_all('SELECT * FROM addresses WHERE user_id=? ORDER BY id', [$u['id']]);
$errors = check_limits($bd, $reg, $payment, settings_all());

if (is_post()) {
    if (!$u['email_verified']) {
        $errors[] = 'Please verify your email address before placing your first order.';
    }
    $addr = null;
    foreach ($addrs as $a) {
        if ((string)$a['id'] === post('address_id')) {
            $addr = $a;
        }
    }
    if (!$addr) {
        $errors[] = 'Please choose a delivery address.';
    }
    $card = null;
    if ($payment === 'card' && !$errors) {
        try {
            $card = fake_gateway_tokenise(post('card_number'));
        } catch (BusinessError $e) {
            $errors[] = $e->getMessage();
        }
    }
    if (!$errors) {
        try {
            $text = implode(', ', array_filter([$addr['line1'], $addr['city'], $addr['province'], $addr['postcode'], $addr['country']]));
            $order = place_order($u, $lines, $bd, $payment, $text, (int)($bd['rate'] ?? 0), $_SESSION['promo'] ?? null, $card);
            $_SESSION['cart'] = [];
            unset($_SESSION['promo'], $_SESSION['locked_rate']);
            save_cart();
            flash("Thank you. Order {$order['order_no']} has been placed. We will contact you to confirm it.", 'success');
            redirect('order.php?no=' . urlencode($order['order_no']));
        } catch (BusinessError $e) {
            $errors[] = $e->getMessage();
        }
    }
    foreach ($errors as $e) {
        flash($e, 'error');
    }
}
$cur = $bd['currency'];
$lock = $_SESSION['locked_rate'] ?? null;
page_top('Checkout');
?>
<h1>Checkout</h1>
<form method="post" class="two"><?= csrf_field() ?>
<div class="card">
  <h3 style="margin-top:0">1. Delivery address</h3>
  <?php foreach ($addrs as $i => $a): ?><label style="color:var(--ink)"><input type="radio" name="address_id" value="<?= (int)$a['id'] ?>" style="width:auto" <?= $i === 0 ? 'checked' : '' ?>> <?= h(implode(', ', array_filter([$a['line1'], $a['city'], $a['province'], $a['postcode'], $a['country']]))) ?></label><?php endforeach; ?>
  <?php if (!$addrs): ?><p>You have no saved addresses. <a href="<?= h(url('account.php')) ?>">Add one in your account</a>.</p><?php endif; ?>
  <h3>2. Payment</h3>
  <select name="payment" aria-label="Payment method" onchange="window.location.search='?payment='+encodeURIComponent(this.value)">
    <option value="card" <?= $payment === 'card' ? 'selected' : '' ?>>Debit or credit card (sandbox)</option>
    <?php if ($reg === 'PK'): ?><option value="cod" <?= $payment === 'cod' ? 'selected' : '' ?>>Cash on delivery (+Rs 100.00)</option>
    <option value="bank" <?= $payment === 'bank' ? 'selected' : '' ?>>Bank transfer (pay within 48 hours)</option><?php endif; ?>
  </select>
  <?php if ($payment === 'card'): ?><label for="card">Card number</label><input id="card" name="card_number" placeholder="4242 4242 4242 4242" autocomplete="off">
  <p class="muted">Test mode. Only a gateway token and the last four digits are stored.</p><?php endif; ?>
  <?php if ($lock && $reg === 'UK'): ?><p class="muted">Exchange rate locked at Rs <?= minor_to_str((int)$lock['rate_h']) ?> per &pound;1 for 30 minutes.</p><?php endif; ?>
</div>
<div class="card">
  <h3 style="margin-top:0">Order summary</h3>
  <table><?php foreach ($bd['lines'] as $ln): ?><tr><td><?= (int)$ln['qty'] ?> x <?= h($ln['name']) ?></td><td class="num"><?= fmt($ln['line_total'], $cur) ?></td></tr><?php endforeach; ?>
  <?php if ($bd['bundle']): ?><tr><td>Bundle offer</td><td class="num"><?= fmt(-$bd['bundle'], $cur) ?></td></tr><?php endif; ?>
  <?php if ($bd['loyalty']): ?><tr><td>Loyalty (<?= h($bd['tier']) ?>)</td><td class="num"><?= fmt(-$bd['loyalty'], $cur) ?></td></tr><?php endif; ?>
  <?php if ($bd['promo']): ?><tr><td>Promo code</td><td class="num"><?= fmt(-$bd['promo'], $cur) ?></td></tr><?php endif; ?>
  <tr><td>Goods after discounts</td><td class="num"><?= fmt($bd['goods'], $cur) ?></td></tr>
  <tr><td>Delivery</td><td class="num"><?= fmt($bd['delivery'], $cur) ?></td></tr>
  <?php if ($bd['cod_fee']): ?><tr><td>Cash on delivery fee</td><td class="num"><?= fmt($bd['cod_fee'], $cur) ?></td></tr><?php endif; ?>
  <tr><th>Order total</th><th class="num"><?= fmt($bd['total'], $cur) ?></th></tr>
  <tr><td class="muted"><?= $reg === 'PK' ? 'Sales tax ' . (int)get_setting('tax_pk') . '%' : 'VAT ' . (int)get_setting('tax_uk') . '%' ?> included</td><td class="num muted"><?= fmt($bd['tax'], $cur) ?></td></tr></table>
  <p><button class="btn" <?= $errors && !is_post() ? 'disabled' : '' ?>>Place order</button></p>
  <?php if (!is_post()): foreach ($errors as $e): ?><div class="field-err"><?= h($e) ?></div><?php endforeach; endif; ?>
</div>
</form>
<?php page_bottom();
