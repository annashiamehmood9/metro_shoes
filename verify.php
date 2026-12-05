<?php
require __DIR__ . '/includes/bootstrap.php';
$u = q_one('SELECT * FROM users WHERE verify_token=?', [get('token')]);
if (!$u || get('token') === '') {
    flash('This verification link is not valid.', 'error');
} else {
    q('UPDATE users SET email_verified=1, verify_token=NULL WHERE id=?', [$u['id']]);
    flash('Thank you, your email is verified.', 'success');
}
redirect(current_user() ? 'account.php' : 'login.php');
