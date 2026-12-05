<?php
/* Guests choose the display currency; customers' currency follows their account region (A4). */
require __DIR__ . '/includes/bootstrap.php';
$code = get('code');
if (in_array($code, ['PK', 'UK'], true) && !is_customer()) {
    $_SESSION['region'] = $code;
}
back();
