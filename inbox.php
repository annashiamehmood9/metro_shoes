<?php
/* Demo view of the email and SMS messages the system sends (simulated, not sent). */
require __DIR__ . '/includes/bootstrap.php';
$u = require_login();
$rows = q_all("SELECT * FROM notifications WHERE user_id=? AND audience='customer' ORDER BY id DESC", [$u['id']]);
page_top('Inbox');
?>
<h1>Inbox</h1><p class="muted">Demo view of the email and SMS messages the system sends.</p>
<table><tr><th>When</th><th>Channel</th><th>Message</th></tr>
<?php foreach ($rows as $r): ?><tr><td class="nowrap"><?= h($r['created_at']) ?></td><td><?= h(strtoupper($r['channel'])) ?></td>
<td><?php if (preg_match('/^(.*): ((?:verify|reset)\.php\?token=\w+)$/', $r['message'], $m)): ?><?= h($m[1]) ?>: <a href="<?= h(url($m[2])) ?>">open link</a><?php else: ?><?= h($r['message']) ?><?php endif; ?></td></tr><?php endforeach; ?>
</table>
<?php page_bottom();
