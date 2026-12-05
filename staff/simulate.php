<?php
/* Demonstration hooks for the error-handling requirements (administrators only). */
require dirname(__DIR__) . '/includes/bootstrap.php';
require_staff('admin');
if (get('kind') === 'internal') {
    throw new RuntimeException('Simulated internal error for testing');
}
if (get('kind') === 'network') {
    throw new NetworkError('Simulated network failure: database server unreachable');
}
not_found();
