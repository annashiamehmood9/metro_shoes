<?php
/* Log in. Accounts lock for 15 minutes after 5 failed attempts (A2, A14). */
require __DIR__ . '/includes/bootstrap.php';
if (is_post()) {
    $u = q_one('SELECT * FROM users WHERE email=?', [strtolower(post('email'))]);
    if ($u && $u['locked_until'] && hours_since($u['locked_until']) < 0) {
        flash('This account is locked for 15 minutes after 5 failed attempts.', 'error');
    } elseif ($u && password_verify((string)($_POST['password'] ?? ''), $u['password_hash'])) {
        q('UPDATE users SET failed_logins=0, locked_until=NULL WHERE id=?', [$u['id']]);
        session_regenerate_id(true);  // stops session fixation
        $_SESSION['uid'] = (int)$u['id'];
        if ($u['role'] === 'customer') {
            merge_cart();
            $next = get('next');
            if ($next !== '' && str_starts_with($next, '/') && !str_starts_with($next, '//')) {
                header('Location: ' . $next);  // a page on this site only
                exit;
            }
            redirect('index.php');
        }
        redirect('staff/index.php');
    } else {
        if ($u) {
            $fails = (int)$u['failed_logins'] + 1;
            $lock = $fails >= 5 ? now_dt()->modify('+15 minutes')->format('Y-m-d H:i:s') : null;
            q('UPDATE users SET failed_logins=?, locked_until=? WHERE id=?', [$lock ? 0 : $fails, $lock, $u['id']]);
        }
        flash('The email or password is not correct.', 'error');
    }
}
page_top('Log in');
?>
<div class="auth">
<div class="auth_side"><h2>Welcome to Metro Shoes</h2><p>Ladies' footwear, handbags and accessories, delivered across Pakistan and to the UK.</p>
  <div class="perk"><i>&#10022;</i><div><b>Loyalty discounts</b><span>Up to 10% off as you shop with us</span></div></div>
  <div class="perk"><i>&#10003;</i><div><b>Track every order</b><span>Updates by email and SMS at each stage</span></div></div>
  <div class="perk"><i>&#9825;</i><div><b>Wishlist and saved cart</b><span>Your cart is kept for 30 days</span></div></div></div>
<div class="auth_form">
  <div class="tabs"><a class="on" href="<?= h(url('login.php')) ?>">Log in</a><a href="<?= h(url('register.php')) ?>">Sign up</a></div>
  <h1>Welcome back</h1><p class="muted" style="margin-top:0">Log in to your account. Staff use the same page.</p>
  <form method="post"><?= csrf_field() ?><label for="email">Email address</label><input id="email" name="email" type="email" placeholder="Enter your email" required>
  <label for="password">Password</label><input id="password" name="password" type="password" placeholder="Enter your password" required>
  <p style="text-align:right;margin:8px 0 18px"><a href="<?= h(url('reset.php')) ?>" class="muted">Forgotten password?</a></p>
  <button class="btn block big">Log in</button></form>
  <p class="muted center" style="margin-top:22px">New to Metro Shoes? <a href="<?= h(url('register.php')) ?>"><b>Create an account</b></a></p>
</div></div>
<?php page_bottom();
