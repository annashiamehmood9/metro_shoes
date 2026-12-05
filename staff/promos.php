<?php
/* Promo codes (A6): percentage or fixed amount, dates, minimum spend and usage limits. */
require dirname(__DIR__) . '/includes/bootstrap.php';
require_staff('admin');
require __DIR__ . '/product_helpers.php';
if (is_post()) {
    try {
        $code = strtoupper(post('code'));
        if (!preg_match('/^[A-Z0-9]{4,15}$/', $code)) throw new BusinessError('Codes are 4 to 15 letters or numbers, for example EID500.');
        if (q_one('SELECT 1 FROM promo_codes WHERE code=?', [$code])) throw new BusinessError('That promo code already exists.');
        $kind = post('kind');
        if (!in_array($kind, ['percent', 'fixed'], true)) throw new BusinessError('Choose percentage or fixed amount.');
        if ($kind === 'percent') {
            $value = as_int(post('value'));
            if ($value === null || $value < 1 || $value > 100) throw new BusinessError('A percentage code must be a whole number from 1 to 100.');
        } else {
            $value = money_input(post('value'));
        }
        $starts = DateTimeImmutable::createFromFormat('!Y-m-d', post('starts'));
        $ends = DateTimeImmutable::createFromFormat('!Y-m-d', post('ends'));
        if (!$starts || !$ends) throw new BusinessError('Please enter start and end dates.');
        if ($ends < $starts) throw new BusinessError('The end date must be on or after the start date.');
        $min = money_input(post('min_spend'), false) ?? 0;
        $total = post('total_limit') === '' ? null : as_int(post('total_limit'));
        $per = post('per_customer') === '' ? null : as_int(post('per_customer'));
        if ((post('total_limit') !== '' && (!$total || $total < 1)) || (post('per_customer') !== '' && (!$per || $per < 1))) {
            throw new BusinessError('Usage limits must be at least 1, or left blank for no limit.');
        }
        q('INSERT INTO promo_codes(code,kind,value,starts,ends,min_spend_paisa,total_limit,per_customer) VALUES(?,?,?,?,?,?,?,?)',
          [$code, $kind, $value, $starts->format('Y-m-d'), $ends->format('Y-m-d'), $min, $total, $per]);
        flash("Promo code $code created.", 'success');
    } catch (BusinessError $e) {
        flash($e->getMessage(), 'error');
    }
    redirect('staff/promos.php');
}
$promos = q_all('SELECT * FROM promo_codes ORDER BY ends DESC');
$today = now_dt()->format('Y-m-d');
page_top('Promo codes');
?>
<h1>Promo codes</h1>
<div class="two"><div><table><tr><th>Code</th><th>Type</th><th class="num">Value</th><th>Valid</th><th class="num">Min spend</th><th class="num">Used</th><th>Per customer</th><th>Status</th></tr>
<?php foreach ($promos as $p): ?><tr><td><?= h($p['code']) ?></td><td><?= $p['kind'] === 'percent' ? 'Percentage' : 'Fixed (PKR)' ?></td><td class="num"><?= $p['kind'] === 'percent' ? (int)$p['value'] . '%' : fmt((int)$p['value'], 'PKR') ?></td>
<td><?= h($p['starts']) ?> to <?= h($p['ends']) ?></td><td class="num"><?= fmt((int)$p['min_spend_paisa'], 'PKR') ?></td><td class="num"><?= (int)$p['used'] ?><?= $p['total_limit'] ? '/' . (int)$p['total_limit'] : '' ?></td><td><?= $p['per_customer'] ? (int)$p['per_customer'] : 'No limit' ?></td>
<td><?= $p['ends'] < $today ? 'Expired' : ($p['starts'] > $today ? 'Not started' : ($p['total_limit'] && $p['used'] >= $p['total_limit'] ? 'Used up' : 'Active')) ?></td></tr><?php endforeach; ?></table></div>
<form method="post" class="card"><?= csrf_field() ?><h3 style="margin-top:0">New promo code</h3>
<label for="code">Code</label><input id="code" name="code" placeholder="EID500">
<label for="kind">Type</label><select id="kind" name="kind"><option value="percent">Percentage</option><option value="fixed">Fixed amount in PKR (converted for GBP orders)</option></select>
<label for="value">Value</label><input id="value" name="value" inputmode="decimal">
<label for="starts">Start date</label><input id="starts" name="starts" type="date">
<label for="ends">End date</label><input id="ends" name="ends" type="date">
<label for="min_spend">Minimum spend on full-price items (Rs, optional)</label><input id="min_spend" name="min_spend" inputmode="decimal">
<label for="total_limit">Total uses (optional)</label><input id="total_limit" name="total_limit" type="number" min="1">
<label for="per_customer">Uses per customer (optional)</label><input id="per_customer" name="per_customer" type="number" min="1">
<p class="muted">Codes never apply to sale items. One code per order.</p>
<p><button class="btn">Create code</button></p></form></div>
<?php page_bottom();
