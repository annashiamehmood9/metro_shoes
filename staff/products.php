<?php
/* Administrators create, edit, hide and discontinue products, variants and sub-categories (A1, A14). */
require dirname(__DIR__) . '/includes/bootstrap.php';
require_staff('admin');
require __DIR__ . '/product_helpers.php';

if (is_post()) {
    try {
        if (post('action') === 'subcategory') {
            $cat = q_one('SELECT id FROM categories WHERE name=?', [post('category')]);
            $name = post('name');
            if (!$cat || mb_strlen($name) < 3) throw new BusinessError('Choose a category and enter a sub-category name of at least 3 letters.');
            if (q_one('SELECT 1 FROM subcategories WHERE category_id=? AND name=?', [$cat['id'], $name])) throw new BusinessError('That sub-category already exists.');
            q('INSERT INTO subcategories(category_id, name) VALUES(?,?)', [$cat['id'], $name]);
            flash("Sub-category $name added.", 'success');
            redirect('staff/products.php');
        }
        $code = strtoupper(post('code'));
        if (!preg_match('/^[A-Z]{2}-[A-Z]{4}-\d{2}$/', $code)) throw new BusinessError('Product codes look like SH-HEEL-02: two letters, four letters, two digits.');
        if (q_one('SELECT 1 FROM products WHERE code=?', [$code])) throw new BusinessError('That product code is already used.');
        $name = post('name');
        if (mb_strlen($name) < 3) throw new BusinessError('Please enter a product name.');
        $sub = q_one('SELECT id FROM subcategories WHERE id=?', [as_int(post('subcategory_id'))]);
        if (!$sub) throw new BusinessError('Please choose a sub-category.');
        $price = money_input(post('price'));
        $sale = money_input(post('sale_price'), false);
        if ($sale !== null && $sale >= $price) throw new BusinessError('The sale price must be lower than the normal price.');
        $image = save_image($code) ?? 'placeholder.svg';
        q('INSERT INTO products(code,name,subcategory_id,description,image,price_paisa,sale_price_paisa,colour_family,pierced,created_at)
           VALUES(?,?,?,?,?,?,?,?,?,?)', [$code, $name, $sub['id'], post('description'), $image, $price, $sale,
           post('colour_family') ?: null, post('pierced') !== '' ? 1 : 0, now_str()]);
        flash("Product $code created. Add at least one variant so customers can buy it.", 'success');
        redirect('staff/product_edit.php?code=' . urlencode($code));
    } catch (BusinessError $e) {
        flash($e->getMessage(), 'error');
        redirect('staff/products.php');
    }
}
$rows = q_all('SELECT p.*, s.name AS sub, c.name AS category, (SELECT COUNT(*) FROM variants v WHERE v.product_id=p.id) AS nv,
               (SELECT COALESCE(SUM(on_hand - reserved), 0) FROM variants v WHERE v.product_id=p.id) AS avail
               FROM products p JOIN subcategories s ON s.id=p.subcategory_id JOIN categories c ON c.id=s.category_id ORDER BY c.name, p.name');
$subs = q_all('SELECT s.id, s.name, c.name AS category FROM subcategories s JOIN categories c ON c.id=s.category_id ORDER BY c.name, s.name');
page_top('Products');
?>
<h1>Products and categories</h1>
<div class="two"><div>
<table><tr><th>Code</th><th>Product</th><th>Category</th><th class="num">Price</th><th class="num">Sale</th><th class="num">Variants</th><th class="num">Available</th><th>Status</th></tr>
<?php foreach ($rows as $p): ?><tr><td class="nowrap"><a href="<?= h(url('staff/product_edit.php?code=' . urlencode($p['code']))) ?>"><?= h($p['code']) ?></a></td><td><?= h($p['name']) ?></td><td><?= h($p['category']) ?> / <?= h($p['sub']) ?></td>
<td class="num"><?= fmt((int)$p['price_paisa'], 'PKR') ?></td><td class="num"><?= $p['sale_price_paisa'] !== null ? fmt((int)$p['sale_price_paisa'], 'PKR') : '-' ?></td><td class="num"><?= (int)$p['nv'] ?></td><td class="num"><?= (int)$p['avail'] ?></td>
<td><?= $p['discontinued'] ? 'Discontinued' : ($p['hidden'] ? 'Hidden' : 'Live') ?></td></tr><?php endforeach; ?></table>
</div><div>
<form method="post" enctype="multipart/form-data" class="card"><?= csrf_field() ?><h3 style="margin-top:0">New product</h3>
<label for="code">Product code</label><input id="code" name="code" placeholder="SH-HEEL-02">
<label for="name">Name</label><input id="name" name="name">
<label for="sub">Sub-category</label><select id="sub" name="subcategory_id"><option value="">Choose</option><?php foreach ($subs as $s): ?><option value="<?= (int)$s['id'] ?>"><?= h($s['category']) ?> / <?= h($s['name']) ?></option><?php endforeach; ?></select>
<label for="description">Description</label><textarea id="description" name="description" rows="2"></textarea>
<label for="price">Price (Rs)</label><input id="price" name="price" inputmode="decimal">
<label for="sale_price">Sale price (Rs, optional)</label><input id="sale_price" name="sale_price" inputmode="decimal">
<label for="colour_family">Colour family</label><input id="colour_family" name="colour_family" placeholder="Black, Brown, Neutral...">
<label for="image">Image (PNG, JPG or WEBP)</label><input id="image" name="image" type="file" accept=".png,.jpg,.jpeg,.webp">
<label><input type="checkbox" name="pierced" value="1" style="width:auto"> Pierced jewellery (cannot be returned)</label>
<p><button class="btn">Create product</button></p></form>
<form method="post" class="card" style="margin-top:12px"><?= csrf_field() ?><input type="hidden" name="action" value="subcategory"><h3 style="margin-top:0">New sub-category</h3>
<label for="cat">Category</label><select id="cat" name="category"><option>Shoes</option><option>Handbags</option><option>Accessories</option></select>
<label for="subname">Name</label><input id="subname" name="name"><p><button class="btn ghost">Add sub-category</button></p></form>
</div></div>
<?php page_bottom();
