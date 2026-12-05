<?php
/* Configurable rates (marked "for assessment purposes" in Annexe A) and the exchange-rate source. */
require dirname(__DIR__) . '/includes/bootstrap.php';
$u = require_staff('admin');
$keys = ['fx_rate' => 'Exchange rate (PKR per GBP 1)', 'fx_margin' => 'Conversion margin', 'tax_pk' => 'Pakistan sales tax %',
         'tax_uk' => 'UK VAT %', 'discount_cap_pct' => 'Discount cap %', 'bundle_pct' => 'Bundle discount %',
         'cod_fee' => 'Cash on delivery fee (Rs)', 'cod_limit' => 'Cash on delivery limit (Rs)', 'low_stock' => 'Low-stock threshold'];
if (is_post()) {
    if (post('refresh') !== '') {
        flash(refresh_rate() ? 'Exchange rate refreshed from the live source.'
            : 'Live source unavailable. The stored rate is still used while it is under 72 hours old.', 'info');
    } else {
        $new = [];
        $ok = true;
        foreach ($keys as $k => $lab) {
            $v = post($k);
            if (in_array($k, ['tax_pk', 'tax_uk', 'discount_cap_pct', 'bundle_pct', 'low_stock'], true)) {
                $ok = $ok && preg_match('/^\d{1,3}$/', $v) && ($k === 'low_stock' || (int)$v <= 100);
            } else {
                try { $ok = $ok && to_minor($v) > 0; } catch (InvalidArgumentException $e) { $ok = false; }
            }
            $new[$k] = $v;
        }
        if (!$ok) {
            flash('Every setting must be a number. Percentages and the threshold are whole numbers, and percentages cannot be over 100.', 'error');
        } else {
            $rate_changed = to_minor(get_setting('fx_rate', '0')) !== to_minor($new['fx_rate']);
            foreach ($new as $k => $v) {
                set_setting($k, in_array($k, ['fx_rate', 'fx_margin', 'cod_fee', 'cod_limit'], true) ? minor_to_str(to_minor($v), false) : (string)(int)$v);
            }
            if ($rate_changed) {  // a manual rate counts as a new rate; other settings do not change its age
                set_setting('fx_fetched_at', now_str());
                set_setting('fx_source', 'manual (' . $u['email'] . ')');
            }
            flash('Settings saved.', 'success');
        }
    }
    redirect('staff/settings.php');
}
[$rate, $usable, $age] = current_rate();
page_top('Settings');
?>
<h1>Settings</h1>
<div class="two"><form method="post" class="card"><?= csrf_field() ?><h3 style="margin-top:0">Configurable rates</h3>
<?php foreach ($keys as $k => $lab): ?><label for="<?= $k ?>"><?= h($lab) ?></label><input id="<?= $k ?>" name="<?= $k ?>" value="<?= h(get_setting($k)) ?>"><?php endforeach; ?>
<p><button class="btn">Save</button> <button class="btn alt" name="refresh" value="1">Refresh rate from live source</button></p>
<p class="muted">Rate source: <?= h(get_setting('fx_source', 'seed')) ?>. Rate age: <?= h($age) ?> hours. UK checkout <?= $usable ? 'available' : 'disabled' ?>. Changing other settings does not change the rate's age.</p></form>
<div class="card"><h3 style="margin-top:0">Catalogue and promotions</h3>
<p><a class="btn ghost" href="<?= h(url('staff/products.php')) ?>">Manage products and categories</a></p>
<p><a class="btn ghost" href="<?= h(url('staff/promos.php')) ?>">Manage promo codes</a></p>
<h3>Test error handling</h3><a class="btn danger" href="<?= h(url('staff/simulate.php?kind=internal')) ?>">Simulate internal error</a> <a class="btn ghost" href="<?= h(url('staff/simulate.php?kind=network')) ?>">Simulate network failure</a></div></div>
<?php page_bottom();
