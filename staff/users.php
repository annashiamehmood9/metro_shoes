<?php
/*
 * User management for administrators (A14): create staff accounts, change a staff member's role and
 * unlock accounts locked after five failed logins (A2). Staff passwords follow the customer rules.
 */
require dirname(__DIR__) . '/includes/bootstrap.php';
$me = require_staff('admin');
const STAFF_ROLES = ['handler' => 'Order Handler', 'warehouse' => 'Warehouse / Dispatch', 'admin' => 'Administrator'];
$errors = [];
if (is_post()) {
    $action = post('action');
    $target = q_one('SELECT * FROM users WHERE id=?', [as_int(post('user_id')) ?? 0]);
    if ($action === 'create') {
        $name = post('full_name');
        $email = strtolower(post('email'));
        $mobile = str_replace(' ', '', post('mobile'));
        $role = post('role');
        $pw = (string)($_POST['password'] ?? '');
        if (mb_strlen($name) < 3) $errors['full_name'] = 'Please enter the full name.';
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) $errors['email'] = 'Please enter a valid email address.';
        elseif (q_one('SELECT 1 FROM users WHERE email=?', [$email])) $errors['email'] = 'An account with this email already exists.';
        if (!preg_match('/^\+923\d{9}$/', $mobile) && !preg_match('/^\+447\d{9}$/', $mobile)) $errors['mobile'] = 'Use +92 then 10 digits starting with 3, or +44 then 10 digits starting with 7.';
        if (!isset(STAFF_ROLES[$role])) $errors['role'] = 'Please choose a role.';
        if (!preg_match('/^(?=.*[a-z])(?=.*[A-Z])(?=.*\d).{8,}$/', $pw)) $errors['password'] = 'Use at least 8 characters with upper case, lower case and a number.';
        if (!$errors) {
            q('INSERT INTO users(full_name,email,mobile,password_hash,region,role,email_verified,created_at) VALUES(?,?,?,?,?,?,1,?)',
              [$name, $email, $mobile, password_hash($pw, PASSWORD_DEFAULT), str_starts_with($mobile, '+44') ? 'UK' : 'PK', $role, now_str()]);
            flash("Staff account created for $email (" . STAFF_ROLES[$role] . '). Ask them to change the temporary password.', 'success');
            redirect('staff/users.php');
        }
    } elseif ($action === 'role' && $target) {
        $role = post('role');
        if ($target['role'] === 'customer' || !isset(STAFF_ROLES[$role])) {
            flash('Only staff roles can be changed here.', 'error');
        } elseif ((int)$target['id'] === (int)$me['id']) {
            flash('You cannot change your own role. Ask another administrator.', 'error');
        } else {
            q('UPDATE users SET role=? WHERE id=?', [$role, $target['id']]);
            flash($target['email'] . ' is now ' . STAFF_ROLES[$role] . '.', 'success');
        }
        redirect('staff/users.php');
    } elseif ($action === 'unlock' && $target) {
        q('UPDATE users SET failed_logins=0, locked_until=NULL WHERE id=?', [$target['id']]);
        flash($target['email'] . ' has been unlocked.', 'success');
        redirect('staff/users.php');
    } else {
        flash('Please choose a user.', 'error');
        redirect('staff/users.php');
    }
}
$staff = q_all("SELECT * FROM users WHERE role <> 'customer' ORDER BY FIELD(role,'admin','handler','warehouse'), full_name");
$search = get('q');
$customers = $search === ''
    ? q_all("SELECT u.*, (SELECT COUNT(*) FROM orders o WHERE o.user_id=u.id) AS orders FROM users u WHERE role='customer' ORDER BY id DESC LIMIT 50")
    : q_all("SELECT u.*, (SELECT COUNT(*) FROM orders o WHERE o.user_id=u.id) AS orders FROM users u WHERE role='customer' AND (email LIKE ? OR full_name LIKE ?) ORDER BY id DESC LIMIT 50",
            ['%' . $search . '%', '%' . $search . '%']);
$locked = fn(array $u) => $u['locked_until'] !== null && $u['locked_until'] > now_str();
$err = fn(string $k) => isset($errors[$k]) ? '<div class="field-err">' . h($errors[$k]) . '</div>' : '';
page_top('Users');
?>
<h1>Users</h1>
<div class="two"><div>
<h3>Staff accounts</h3>
<table><tr><th>Name</th><th>Email</th><th>Role</th><th>Status</th></tr>
<?php foreach ($staff as $s): ?><tr><td><?= h($s['full_name']) ?></td><td><?= h($s['email']) ?></td>
<td><?php if ((int)$s['id'] === (int)$me['id']): ?><?= h(STAFF_ROLES[$s['role']] ?? $s['role']) ?> (you)<?php else: ?>
<form method="post" class="nowrap" style="display:flex;gap:4px"><?= csrf_field() ?><input type="hidden" name="action" value="role"><input type="hidden" name="user_id" value="<?= (int)$s['id'] ?>">
<select name="role" aria-label="Role for <?= h($s['email']) ?>"><?php foreach (STAFF_ROLES as $k => $lab): ?><option value="<?= $k ?>" <?= $s['role'] === $k ? 'selected' : '' ?>><?= h($lab) ?></option><?php endforeach; ?></select><button class="btn ghost">Save</button></form><?php endif; ?></td>
<td><?php if ($locked($s)): ?><form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="unlock"><input type="hidden" name="user_id" value="<?= (int)$s['id'] ?>"><span class="stock out">Locked</span> <button class="btn ghost">Unlock</button></form><?php else: ?>Active<?php endif; ?></td></tr><?php endforeach; ?></table>
<h3>Customers</h3>
<form class="noprint" style="display:flex;gap:6px;margin-bottom:8px"><input name="q" value="<?= h($search) ?>" placeholder="Search name or email" aria-label="Search customers"><button class="btn ghost">Search</button></form>
<table><tr><th>Name</th><th>Email</th><th>Region</th><th>Email verified</th><th class="num">Orders</th><th>Status</th></tr>
<?php foreach ($customers as $c): ?><tr><td><?= h($c['full_name']) ?></td><td><?= h($c['email']) ?></td><td><?= $c['region'] === 'PK' ? 'Pakistan' : 'UK' ?></td><td><?= $c['email_verified'] ? 'Yes' : 'No' ?></td><td class="num"><?= (int)$c['orders'] ?></td>
<td><?php if ($locked($c)): ?><form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="unlock"><input type="hidden" name="user_id" value="<?= (int)$c['id'] ?>"><span class="stock out">Locked</span> <button class="btn ghost">Unlock</button></form><?php else: ?>Active<?php endif; ?></td></tr><?php endforeach; ?>
<?php if (!$customers): ?><tr><td colspan="6">No customers found.</td></tr><?php endif; ?></table>
</div><div class="card"><h3 style="margin-top:0">Create a staff account</h3>
<form method="post" novalidate><?= csrf_field() ?><input type="hidden" name="action" value="create">
<label for="full_name">Full name</label><input id="full_name" name="full_name" value="<?= h(post('full_name')) ?>"><?= $err('full_name') ?>
<label for="email">Email address</label><input id="email" name="email" type="email" value="<?= h(post('email')) ?>"><?= $err('email') ?>
<label for="mobile">Mobile number</label><input id="mobile" name="mobile" type="tel" value="<?= h(post('mobile')) ?>"><?= $err('mobile') ?>
<label for="role">Role</label><select id="role" name="role"><option value="">Choose</option><?php foreach (STAFF_ROLES as $k => $lab): ?><option value="<?= $k ?>" <?= post('role') === $k ? 'selected' : '' ?>><?= h($lab) ?></option><?php endforeach; ?></select><?= $err('role') ?>
<label for="password">Temporary password</label><input id="password" name="password" type="password"><?= $err('password') ?>
<p><button class="btn">Create account</button></p></form>
<p class="muted">Staff accounts follow the same password and lockout rules as customers. Each role only sees the functions it needs.</p></div></div>
<?php page_bottom();
