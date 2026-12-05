<?php
/*
 * Pricing engine (Annexe A4 to A9). Pure functions with no database access, so they can be
 * tested on their own against the worked examples in Annexe A16.
 *
 * PHP has no decimal type and floating-point numbers cannot hold values such as 0.1 exactly,
 * so every amount is a whole number of the smallest unit (paisa or pence) and every division
 * is rounded half up in integer arithmetic, at each step.
 */

const DEFAULT_SETTINGS = [
    'fx_margin' => '1.02', 'tax_pk' => '18', 'tax_uk' => '20', 'discount_cap_pct' => '30',
    'bundle_pct' => '10', 'cod_fee' => '100.00', 'cod_limit' => '50000.00', 'low_stock' => '5',
];

const LIMITS = [  // A5, in the smallest unit of each currency
    'PK' => ['min' => 150000, 'max' => 50000000, 'max_qty' => 5],
    'UK' => ['min' => 1000, 'max' => 200000, 'max_qty' => 5],
];

const DELIVERY = [  // A7: [goods total below this, charge]
    'PK' => [[500000, 25000], [1000000, 15000]],
    'UK' => [[5000, 499], [10000, 299]],
];

const LOYALTY_TIERS = [  // A6: [lower bound in paisa, name, percent]
    [15000000, 'Gold', 10],
    [5000000, 'Silver', 5],
    [0, 'Bronze', 0],
];

/** a / b rounded half up, in whole numbers. */
function round_div(int $a, int $b): int
{
    if ($a < 0) {
        return -round_div(-$a, $b);
    }
    return intdiv(2 * $a + $b, 2 * $b);
}

/** "12,000.5" -> 1200050. Throws InvalidArgumentException for anything that is not a money amount. */
function to_minor(string $text): int
{
    $t = str_replace([',', ' '], '', trim($text));
    if (!preg_match('/^(\d{1,12})(?:\.(\d{1,2}))?$/', $t, $m)) {
        throw new InvalidArgumentException("Not an amount: $text");
    }
    return (int)$m[1] * 100 + (int)str_pad($m[2] ?? '0', 2, '0');
}

/** 1200050 -> "12,000.50" */
function minor_to_str(int $minor, bool $commas = true): string
{
    $sign = $minor < 0 ? '-' : '';
    $minor = abs($minor);
    $whole = intdiv($minor, 100);
    $frac = str_pad((string)($minor % 100), 2, '0', STR_PAD_LEFT);
    return $sign . ($commas ? number_format($whole) : (string)$whole) . '.' . $frac;
}

/** Display format required by A4: Rs 12,000.00 or £24.48 */
function fmt(int $minor, string $currency): string
{
    $symbol = $currency === 'PKR' ? 'Rs ' : '£';
    return ($minor < 0 ? '-' : '') . $symbol . minor_to_str(abs($minor));
}

function setting_int(array $s, string $key): int
{
    return (int)$s[$key];
}

function setting_minor(array $s, string $key): int
{
    return to_minor((string)$s[$key]);
}

/** A4: GBP price = (PKR price / rate) x 1.02, rounded at each step. Rate and margin in hundredths. */
function to_gbp(int $paisa, int $rate_h, int $margin_h = 102): int
{
    $base = round_div($paisa * 100, $rate_h);
    return round_div($base * $margin_h, 100);
}

/** Convert a fixed PKR amount (such as a promo value) to the order currency, without the margin. */
function convert_pkr(int $paisa, string $currency, int $rate_h): int
{
    return $currency === 'PKR' ? $paisa : round_div($paisa * 100, $rate_h);
}

/** @return array{0:string,1:int} [tier name, percent] */
function loyalty_tier(int $spend_paisa): array
{
    foreach (LOYALTY_TIERS as [$bound, $name, $pct]) {
        if ($spend_paisa >= $bound) {
            return [$name, $pct];
        }
    }
    return ['Bronze', 0];
}

function delivery_charge(int $goods, string $region): int
{
    foreach (DELIVERY[$region] as [$upper, $charge]) {
        if ($goods < $upper) {
            return $charge;
        }
    }
    return 0;
}

/** A8: tax included = total x rate / (100 + rate) */
function tax_included(int $total, string $region, ?array $settings = null): int
{
    $s = $settings ?? DEFAULT_SETTINGS;
    $rate = setting_int($s, $region === 'PK' ? 'tax_pk' : 'tax_uk');
    return round_div($total * $rate, 100 + $rate);
}

/**
 * Price a cart (A6 order: sale price, bundle, loyalty, promo; then the 30% cap, delivery and fees).
 *
 * @param array $lines each: unit_price (smallest unit of the order currency), qty, category, is_sale, name
 * @param array|null $promo kind ('percent' or 'fixed'), value (percent, or paisa); validity is checked before this
 */
function price_cart(array $lines, string $region, int $loyalty_pct = 0, ?array $promo = null,
                    string $payment = 'card', ?int $rate_h = null, ?array $settings = null): array
{
    $s = $settings ?? DEFAULT_SETTINGS;
    $currency = $region === 'PK' ? 'PKR' : 'GBP';
    $full_total = 0;
    $sale_total = 0;
    foreach ($lines as &$ln) {
        $ln['line_total'] = $ln['unit_price'] * $ln['qty'];
        if ($ln['is_sale']) {
            $sale_total += $ln['line_total'];
        } else {
            $full_total += $ln['line_total'];
        }
    }
    unset($ln);
    $full = array_values(array_filter($lines, fn($l) => !$l['is_sale']));

    // Step 2: bundle offer, the cheapest full-price handbag gets the bundle discount (one per order)
    $bundle = 0;
    $shoes = array_filter($full, fn($l) => $l['category'] === 'Shoes');
    $bags = array_values(array_filter($full, fn($l) => $l['category'] === 'Handbags'));
    if ($shoes && $bags) {
        $cheapest = min(array_column($bags, 'unit_price'));
        $bundle = round_div($cheapest * setting_int($s, 'bundle_pct'), 100);
    }

    // Step 3: loyalty on the remaining full-price goods
    $loyalty = round_div(($full_total - $bundle) * $loyalty_pct, 100);

    // Step 4: promo code, never on sale items
    $promo_amt = 0;
    if ($promo) {
        $remaining = $full_total - $bundle - $loyalty;
        if ($promo['kind'] === 'percent') {
            $promo_amt = round_div($remaining * (int)$promo['value'], 100);
        } else {
            $promo_amt = min(convert_pkr((int)$promo['value'], $currency, (int)$rate_h), $remaining);
        }
    }

    // Discounts from steps 2 to 4 are capped at a share of the full-price goods
    $cap = round_div($full_total * setting_int($s, 'discount_cap_pct'), 100);
    $capped = false;
    if ($bundle + $loyalty + $promo_amt > $cap) {
        $promo_amt = max(0, $cap - $bundle - $loyalty);
        if ($bundle + $loyalty > $cap) {
            $loyalty = max(0, $cap - $bundle);
        }
        $capped = true;
    }

    $discounts = $bundle + $loyalty + $promo_amt;
    $goods = $full_total - $discounts + $sale_total;
    $delivery = delivery_charge($goods, $region);
    $cod_fee = $payment === 'cod' ? setting_minor($s, 'cod_fee') : 0;
    $total = $goods + $delivery + $cod_fee;
    return [
        'currency' => $currency, 'lines' => $lines, 'full_total' => $full_total, 'sale_total' => $sale_total,
        'bundle' => $bundle, 'loyalty' => $loyalty, 'promo' => $promo_amt, 'discounts' => $discounts, 'cap' => $cap,
        'capped' => $capped, 'goods' => $goods, 'delivery' => $delivery, 'cod_fee' => $cod_fee, 'total' => $total,
        'tax' => tax_included($total, $region, $s),
    ];
}

/** A5 and A9 limits. Returns a list of messages, empty when the order is allowed. */
function check_limits(array $bd, string $region, string $payment = 'card', ?array $settings = null): array
{
    $s = $settings ?? DEFAULT_SETTINGS;
    $lim = LIMITS[$region];
    $cur = $bd['currency'];
    $errs = [];
    if ($bd['goods'] < $lim['min']) {
        $errs[] = 'The minimum order is ' . fmt($lim['min'], $cur) . ' after discounts.';
    }
    if ($bd['goods'] > $lim['max']) {
        $errs[] = 'The maximum order is ' . fmt($lim['max'], $cur) . ' after discounts.';
    }
    foreach ($bd['lines'] as $ln) {
        if ($ln['qty'] > $lim['max_qty']) {
            $errs[] = "You can order at most {$lim['max_qty']} of {$ln['name']}.";
        }
    }
    if (in_array($payment, ['cod', 'bank'], true) && $region !== 'PK') {
        $errs[] = 'Cash on delivery and bank transfer are only available in Pakistan.';
    }
    if ($payment === 'cod' && $bd['total'] > setting_minor($s, 'cod_limit')) {
        $errs[] = 'Cash on delivery is only available for orders up to ' . fmt(setting_minor($s, 'cod_limit'), 'PKR') . '.';
    }
    return $errs;
}
