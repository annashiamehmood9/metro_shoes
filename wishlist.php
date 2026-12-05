<?php
require __DIR__ . '/includes/bootstrap.php';
$u = require_login();
$pid = as_int(post('pid'));
if (is_post() && $pid && q_one('SELECT 1 FROM products WHERE id=?', [$pid])) {
    if (q_one('SELECT 1 FROM wishlist WHERE user_id=? AND product_id=?', [$u['id'], $pid])) {
        q('DELETE FROM wishlist WHERE user_id=? AND product_id=?', [$u['id'], $pid]);
        flash('Removed from your wishlist.', 'info');
    } else {
        q('INSERT INTO wishlist(user_id, product_id) VALUES(?,?)', [$u['id'], $pid]);
        flash('Saved to your wishlist.', 'success');
    }
}
back('account.php');
