<?php
/* Password reset. Links expire after 30 minutes (A2). */
require __DIR__ . '/includes/bootstrap.php';
$token = get('token');
if ($token !== '') {
    $u = q_one('SELECT * FROM users WHERE reset_token=?', [$token]);
    if (!$u || hours_since($u['reset_expires']) > 0) {
        flash('This reset link has expired. Please request a new one.', 'error');
        redirect('reset.php');
    }
    if (is_post()) {
        $pw = (string)($_POST['password'] ?? '');
        if (!preg_match('/^(?=.*[a-z])(?=.*[A-Z])(?=.*\d).{8,}$/', $pw)) {
            flash('Use at least 8 characters with upper case, lower case and a number.', 'error');
        } else {
            q('UPDATE users SET password_hash=?, reset_token=NULL, failed_logins=0, locked_until=NULL WHERE id=?',
              [password_hash($pw, PASSWORD_DEFAULT), $u['id']]);
            flash('Password updated. Please log in.', 'success');
            redirect('login.php');
        }
    }
} elseif (is_post()) {
    $u = q_one('SELECT * FROM users WHERE email=?', [strtolower(post('email'))]);
    if ($u) {
        $t = new_token();
        q('UPDATE users SET reset_token=?, reset_expires=? WHERE id=?', [$t, now_dt()->modify('+30 minutes')->format('Y-m-d H:i:s'), $u['id']]);
        notify((int)$u['id'], "Reset your password within 30 minutes: reset.php?token=$t");
    }
    flash('If that email is registered, a reset link has been sent.', 'info');
    redirect('login.php');
}
page_top('Reset password');
?>
<div class="card" style="max-width:420px;margin:auto"><h1>Reset password</h1>
<form method="post"><?= csrf_field() ?><?php if ($token !== ''): ?><label for="password">New password</label><input id="password" name="password" type="password"><?php else: ?><label for="email">Email</label><input id="email" name="email" type="email"><?php endif; ?>
<p><button class="btn">Continue</button></p></form></div>
<?php page_bottom();
