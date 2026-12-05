<?php
require dirname(__DIR__) . '/includes/bootstrap.php';
$u = require_staff('admin');
require __DIR__ . '/product_helpers.php';
$p = q_one('SELECT * FROM products WHERE code=?', [get('code')]);
if (!$p) {
    not_found();
}
if (is_post()) {
    try {
        if (post('action') === 'variant') {
            $size = post('size') ?: null;
            $colour = post('colour');
            if ($colour === '') throw new BusinessError('Every variant needs a colour.');
            $qty = as_int(post('qty', '0'));
            if ($qty === null || $qty < 0) throw new BusinessError('Opening stock must be zero or more.');
            $sku = implode('-', array_filter([$p['code'], strtoupper(str_replace(' ', '', (string)$size)), strtoupper(substr($colour, 0, 3))]));
            if (q_one('SELECT 1 FROM variants WHERE sku=?', [$sku])) throw new BusinessError("Variant $sku already exists.");
            q('INSERT INTO variants(product_id,sku,size,colour,material,on_hand) VALUES(?,?,?,?,?,0)', [$p['id'], $sku, $size, $colour, post('material') ?: null]);
            $vid = (int)db()->lastInsertId();
            if ($qty) {
                move_stock($vid, 'Opening stock', $qty, 0, $u['email'], 'New variant');
            }
            flash("Variant $sku added.", 'success');
        } else {
            $name = post('name');
            if (mb_strlen($name) < 3) throw new BusinessError('Please enter a product name.');
            $price = money_input(post('price'));
            $sale = money_input(post('sale_price'), false);
            if ($sale !== null && $sale >= $price) throw new BusinessError('The sale price must be lower than the normal price.');
            $image = save_image($p['code']) ?? $p['image'];
            q('UPDATE products SET name=?, description=?, price_paisa=?, sale_price_paisa=?, colour_family=?, image=?, hidden=?, discontinued=?, pierced=? WHERE id=?',
              [$name, post('description'), $price, $sale, post('colour_family') ?: null, $image, post('hidden') !== '' ? 1 : 0,
               post('discontinued') !== '' ? 1 : 0, post('pierced') !== '' ? 1 : 0, $p['id']]);
            flash('Product saved. Customers with this item in their cart will see the new price.', 'success');
        }
    } catch (BusinessError $e) {
        flash($e->getMessage(), 'error');
    }
    redirect('staff/product_edit.php?code=' . urlencode($p['code']));
}
$variants = q_all('SELECT *, on_hand - reserved AS avail FROM variants WHERE product_id=? ORDER BY id', [$p['id']]);
page_top($p['code']);
?>
<h1><?= h($p['code']) ?> <span class="muted"><?= $p['discontinued'] ? 'Discontinued' : ($p['hidden'] ? 'Hidden' : 'Live') ?></span></h1>
<p class="muted"><a href="<?= h(url('staff/products.php')) ?>">All products</a> &middot; <a href="<?= h(url('product.php?code=' . urlencode($p['code']))) ?>">View in shop</a></p>
<div class="two"><form method="post" enctype="multipart/form-data" class="card"><?= csrf_field() ?><h3 style="margin-top:0">Product details</h3>
<label for="name">Name</label><input id="name" name="name" value="<?= h($p['name']) ?>">
<label for="description">Description</label><textarea id="description" name="description" rows="3"><?= h($p['description'] ?? '') ?></textarea>
<label for="price">Price (Rs)</label><input id="price" name="price" value="<?= minor_to_str((int)$p['price_paisa'], false) ?>" inputmode="decimal">
<label for="sale_price">Sale price (Rs, leave blank for none)</label><input id="sale_price" name="sale_price" value="<?= $p['sale_price_paisa'] !== null ? minor_to_str((int)$p['sale_price_paisa'], false) : '' ?>" inputmode="decimal">
<label for="colour_family">Colour family</label><input id="colour_family" name="colour_family" value="<?= h($p['colour_family'] ?? '') ?>">
<label for="image">Replace image (PNG, JPG or WEBP)</label><input id="image" name="image" type="file" accept=".png,.jpg,.jpeg,.webp">
<label><input type="checkbox" name="hidden" value="1" style="width:auto" <?= $p['hidden'] ? 'checked' : '' ?>> Hidden from the shop</label>
<label><input type="checkbox" name="discontinued" value="1" style="width:auto" <?= $p['discontinued'] ? 'checked' : '' ?>> Discontinued</label>
<label><input type="checkbox" name="pierced" value="1" style="width:auto" <?= $p['pierced'] ? 'checked' : '' ?>> Pierced jewellery (cannot be returned)</label>
<p><button class="btn">Save product</button></p></form>
<div><div class="card"><h3 style="margin-top:0">Variants</h3>
<table><tr><th>SKU</th><th>Size</th><th>Colour</th><th class="num">On hand</th><th class="num">Available</th></tr>
<?php foreach ($variants as $v): ?><tr><td><?= h($v['sku']) ?></td><td><?= h($v['size'] ?? '-') ?></td><td><?= h($v['colour']) ?></td><td class="num"><?= (int)$v['on_hand'] ?></td><td class="num"><?= (int)$v['avail'] ?></td></tr><?php endforeach; ?>
<?php if (!$variants): ?><tr><td colspan="5">No variants yet</td></tr><?php endif; ?></table>
<form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="variant">
<label for="size">Size (UK 3 to UK 8, or S/M/L for belts; blank for bags)</label><input id="size" name="size">
<label for="colour">Colour</label><input id="colour" name="colour">
<label for="material">Material (handbags)</label><input id="material" name="material">
<label for="qty">Opening stock</label><input id="qty" name="qty" type="number" min="0" value="0">
<p><button class="btn ghost">Add variant</button></p></form></div></div></div>
<?php page_bottom();
