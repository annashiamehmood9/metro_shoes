<?php
/*
 * My account: profile, password, delivery addresses (up to 5, validated by country), loyalty tier and wishlist.
 * The email address and region are fixed after registration: the email is the verified login and the
 * region sets the checkout currency (A2, A4).
 */
require __DIR__ . '/includes/bootstrap.php';
$u = require_login();
$errors = [];
if (is_post()) {
    $action = post('action', 'address');
    if ($action === 'profile') {
        $name = post('full_name');
        $mobile = str_replace(' ', '', post('mobile'));
        if (mb_strlen($name) < 3 || mb_strlen($name) > 100) $errors['full_name'] = 'Please enter your full name.';
        if ($u['region'] === 'PK' && !preg_match('/^\+923\d{9}$/', $mobile)) $errors['mobile'] = 'Pakistan numbers must be +92 then 10 digits starting with 3.';
        if ($u['region'] === 'UK' && !preg_match('/^\+447\d{9}$/', $mobile)) $errors['mobile'] = 'UK numbers must be +44 then 10 digits starting with 7.';
        if (!$errors) {
            q('UPDATE users SET full_name=?, mobile=? WHERE id=?', [$name, $mobile, $u['id']]);
            flash('Your details have been updated.', 'success');
            redirect('account.php');
        }
    } elseif ($action === 'password') {
        $current = (string)($_POST['current'] ?? '');
        $new = (string)($_POST['new_password'] ?? '');
        $hash = (string)q_val('SELECT password_hash FROM users WHERE id=?', [$u['id']]);
        if (!password_verify($current, $hash)) $errors['current'] = 'Your current password is not correct.';
        if (!preg_match('/^(?=.*[a-z])(?=.*[A-Z])(?=.*\d).{8,}$/', $new)) $errors['new_password'] = 'Use at least 8 characters with upper case, lower case and a number.';
        elseif ($new !== (string)($_POST['confirm'] ?? '')) $errors['confirm'] = 'The new passwords do not match.';
        if (!$errors) {
            q('UPDATE users SET password_hash=?, reset_token=NULL WHERE id=?', [password_hash($new, PASSWORD_DEFAULT), $u['id']]);
            session_regenerate_id(true);
            notify((int)$u['id'], 'Your Metro Shoes password was changed. If this was not you, contact us straight away.');
            flash('Your password has been changed.', 'success');
            redirect('account.php');
        }
    } elseif ($action === 'delete_address') {
        q('DELETE FROM addresses WHERE id=? AND user_id=?', [as_int(post('address_id')) ?? 0, $u['id']]);
        flash('Address removed.', 'success');
        redirect('account.php');
    } else {
        $count = (int)q_val('SELECT COUNT(*) FROM addresses WHERE user_id=?', [$u['id']]);
        $country = $u['region'] === 'PK' ? 'Pakistan' : 'United Kingdom';
        $err = null;
        if ($count >= 5) $err = 'You can save up to 5 delivery addresses.';
        elseif (mb_strlen(post('line1')) < 5 || post('city') === '') $err = 'Please enter the street address and city.';
        elseif ($country === 'Pakistan' && !in_array(post('province'), PROVINCES, true)) $err = 'Please choose a province.';
        elseif ($country === 'United Kingdom' && !preg_match('/^[A-Z]{1,2}\d[A-Z\d]?\s?\d[A-Z]{2}$/i', post('postcode'))) $err = 'Please enter a valid UK postcode, for example SW1A 1AA.';
        if ($err) {
            flash($err, 'error');
        } else {
            q('INSERT INTO addresses(user_id,line1,city,province,postcode,country) VALUES(?,?,?,?,?,?)',
              [$u['id'], post('line1'), post('city'), $country === 'Pakistan' ? post('province') : null,
               $country === 'Pakistan' ? null : strtoupper(post('postcode')), $country]);
            flash('Address saved.', 'success');
        }
        redirect('account.php');
    }
}
$addrs = q_all('SELECT * FROM addresses WHERE user_id=? ORDER BY id', [$u['id']]);
[$tier, $pct] = loyalty_tier(loyalty_spend((int)$u['id']));
$wish = decorate(q_all(PRODUCT_SQL . ' AND p.id IN (SELECT product_id FROM wishlist WHERE user_id=?)', [$u['id']]));
$err = fn(string $k) => isset($errors[$k]) ? '<div class="field-err">' . h($errors[$k]) . '</div>' : '';
page_top('My account');
?>
<h1>My account</h1>
<div class="two"><div class="card">
<p><b><?= h($u['full_name']) ?></b><br><span class="muted"><?= h($u['email']) ?> &middot; <?= h($u['mobile']) ?> &middot; <?= $u['region'] === 'PK' ? 'Pakistan' : 'United Kingdom' ?></span></p>
<p class="muted">Email <?= $u['email_verified'] ? 'verified' : 'not verified yet. Check your Inbox for the link.' ?> &middot; Loyalty tier: <?= h($tier) ?> (<?= $pct ?>%)</p>
<h3>Delivery addresses (<?= count($addrs) ?>/5)</h3>
<?php foreach ($addrs as $a): ?><form method="post" class="addr"><?= csrf_field() ?><input type="hidden" name="action" value="delete_address"><input type="hidden" name="address_id" value="<?= (int)$a['id'] ?>">
<span><?= h($a['line1']) ?>, <?= h($a['city']) ?> <?= h($a['province'] ?? '') ?> <?= h($a['postcode'] ?? '') ?></span> <button class="btn ghost" aria-label="Remove this address">Remove</button></form><?php endforeach; ?>
<?php if (count($addrs) < 5): ?>
<form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="address"><label for="line1">Street address</label><input id="line1" name="line1"><label for="city">City</label><input id="city" name="city">
<?php if ($u['region'] === 'PK'): ?><label for="province">Province</label><select id="province" name="province"><option value="">Choose</option><?php foreach (PROVINCES as $pv): ?><option><?= h($pv) ?></option><?php endforeach; ?></select>
<?php else: ?><label for="postcode">Postcode</label><input id="postcode" name="postcode"><?php endif; ?><p><button class="btn">Save address</button></p></form>
<?php endif; ?>
</div><div>
<div class="card"><h3 style="margin-top:0">Wishlist</h3><?php foreach ($wish as $p): ?><p><a href="<?= h(url('product.php?code=' . urlencode($p['code']))) ?>"><?= h($p['name']) ?></a> <span class="stock <?= stock_class($p['avail']) ?>"><?= h($p['label']) ?></span></p><?php endforeach; ?><?php if (!$wish): ?><p class="muted">Nothing saved yet.</p><?php endif; ?></div>
<div class="card" style="margin-top:12px"><h3 style="margin-top:0">Your details</h3>
<form method="post" novalidate><?= csrf_field() ?><input type="hidden" name="action" value="profile">
<label for="full_name">Full name</label><input id="full_name" name="full_name" value="<?= h(post('full_name') ?: $u['full_name']) ?>"><?= $err('full_name') ?>
<label for="mobile">Mobile number</label><input id="mobile" name="mobile" type="tel" value="<?= h(post('mobile') ?: $u['mobile']) ?>"><?= $err('mobile') ?>
<p class="muted">Your email address is your login and cannot be changed here.</p><p><button class="btn">Save details</button></p></form></div>
<div class="card" style="margin-top:12px"><h3 style="margin-top:0">Change password</h3>
<form method="post" novalidate><?= csrf_field() ?><input type="hidden" name="action" value="password">
<label for="current">Current password</label><input id="current" name="current" type="password"><?= $err('current') ?>
<label for="new_password">New password</label><input id="new_password" name="new_password" type="password"><?= $err('new_password') ?>
<label for="confirm">Confirm new password</label><input id="confirm" name="confirm" type="password"><?= $err('confirm') ?>
<p><button class="btn">Change password</button></p></form></div>
</div></div>
<?php page_bottom();
