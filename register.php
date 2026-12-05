<?php
/* Registration with validation (A2). The email address must be verified before the first order. */
require __DIR__ . '/includes/bootstrap.php';
$errors = [];
if (is_post()) {
    $name = post('full_name');
    $email = strtolower(post('email'));
    $mobile = str_replace(' ', '', post('mobile'));
    $pw = (string)($_POST['password'] ?? '');
    $reg = post('region');
    if (mb_strlen($name) < 3) $errors['full_name'] = 'Please enter your full name.';
    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) $errors['email'] = 'Please enter a valid email address.';
    elseif (q_one('SELECT 1 FROM users WHERE email=?', [$email])) $errors['email'] = 'An account with this email already exists.';
    if (!in_array($reg, ['PK', 'UK'], true)) $errors['region'] = 'Please choose Pakistan or United Kingdom.';
    elseif ($reg === 'PK' && !preg_match('/^\+923\d{9}$/', $mobile)) $errors['mobile'] = 'Pakistan numbers must be +92 then 10 digits starting with 3.';
    elseif ($reg === 'UK' && !preg_match('/^\+447\d{9}$/', $mobile)) $errors['mobile'] = 'UK numbers must be +44 then 10 digits starting with 7.';
    if (!preg_match('/^(?=.*[a-z])(?=.*[A-Z])(?=.*\d).{8,}$/', $pw)) $errors['password'] = 'Use at least 8 characters with upper case, lower case and a number.';
    if ($pw !== (string)($_POST['confirm'] ?? '')) $errors['confirm'] = 'The passwords do not match.';
    if (!$errors) {
        $token = new_token();
        q('INSERT INTO users(full_name,email,mobile,password_hash,region,verify_token,created_at) VALUES(?,?,?,?,?,?,?)',
          [$name, $email, $mobile, password_hash($pw, PASSWORD_DEFAULT), $reg, $token, now_str()]);
        $uid = (int)db()->lastInsertId();
        notify($uid, "Welcome to Metro Shoes. Verify your email: verify.php?token=$token");
        session_regenerate_id(true);
        $_SESSION['uid'] = $uid;
        merge_cart();
        flash('Account created. We have sent a verification link to your email (see Inbox in this demo).', 'success');
        redirect('account.php');
    }
}
page_top('Register');
$fields = [['full_name', 'Full name', 'text'], ['email', 'Email address', 'email'], ['mobile', 'Mobile number (+92 3XX... or +44 7XXX...)', 'tel'],
           ['password', 'Password', 'password'], ['confirm', 'Confirm password', 'password']];
?>
<div class="auth">
<div class="auth_side"><h2>Welcome to Metro Shoes</h2><p>Ladies' footwear, handbags and accessories, delivered across Pakistan and to the UK.</p>
  <div class="perk"><i>&#10022;</i><div><b>Loyalty discounts</b><span>Up to 10% off as you shop with us</span></div></div>
  <div class="perk"><i>&#10003;</i><div><b>Track every order</b><span>Updates by email and SMS at each stage</span></div></div>
  <div class="perk"><i>&#9825;</i><div><b>Wishlist and saved cart</b><span>Your cart is kept for 30 days</span></div></div></div>
<div class="auth_form">
  <div class="tabs"><a href="<?= h(url('login.php')) ?>">Log in</a><a class="on" href="<?= h(url('register.php')) ?>">Sign up</a></div>
  <h1>Create an account</h1><p class="muted" style="margin-top:0">Passwords need 8 characters with upper case, lower case and a number.</p>
<form method="post" novalidate><?= csrf_field() ?>
<?php foreach ($fields as [$n, $lab, $t]): ?>
<label for="<?= $n ?>"><?= h($lab) ?></label><input id="<?= $n ?>" name="<?= $n ?>" type="<?= $t ?>" value="<?= $t !== 'password' ? h(post($n)) : '' ?>">
<?php if (isset($errors[$n])): ?><div class="field-err"><?= h($errors[$n]) ?></div><?php endif; ?>
<?php endforeach; ?>
<label for="region">Region</label><select id="region" name="region"><option value="">Choose</option><option value="PK" <?= post('region') === 'PK' ? 'selected' : '' ?>>Pakistan</option><option value="UK" <?= post('region') === 'UK' ? 'selected' : '' ?>>United Kingdom</option></select>
<?php if (isset($errors['region'])): ?><div class="field-err"><?= h($errors['region']) ?></div><?php endif; ?>
<p style="margin-top:22px"><button class="btn block big">Register</button></p></form>
</div></div>
<?php page_bottom();
