<?php
require dirname(__DIR__) . '/includes/bootstrap.php';
require_staff('admin');
$rows = q_all('SELECT * FROM error_log ORDER BY id DESC LIMIT 20');
page_top('Error log');
?>
<h1>Error log</h1><table><tr><th>When</th><th>Route</th><th>Message</th><th>Reference</th></tr>
<?php foreach ($rows as $r): ?><tr><td class="nowrap"><?= h($r['created_at']) ?></td><td><?= h($r['route']) ?></td><td><?= h($r['message']) ?></td><td><?= h(json_decode((string)$r['context'], true)['ref'] ?? '') ?></td></tr><?php endforeach; ?>
<?php if (!$rows): ?><tr><td colspan="4">No errors logged</td></tr><?php endif; ?></table>
<?php page_bottom();
