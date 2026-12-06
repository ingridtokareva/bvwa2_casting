<?php
require_once __DIR__ . '/../includes/init.php';
require_once __DIR__ . '/../includes/admin_nav.php';
requireAdmin();

$q    = trim((string) ($_GET['q'] ?? ''));
$role = $_GET['role'] ?? 'all';
if (!in_array($role, ['all', 'user', 'admin'], true)) {
    $role = 'all';
}

// jméno, e-mail a telefon jsou v DB šifrované, proto se filtruje až po rozšifrování
$stmt = db()->query(
    'SELECT *, (locked_until IS NOT NULL AND locked_until > NOW()) AS is_locked FROM users ORDER BY id'
);
$users = [];
foreach ($stmt->fetchAll() as $row) {
    $u              = decryptUser($row);
    $u['is_locked'] = (bool) $row['is_locked'];

    if ($role !== 'all' && $u['role'] !== $role) {
        continue;
    }
    if ($q !== '') {
        $hay = $u['login'] . ' ' . $u['first_name'] . ' ' . $u['last_name'] . ' ' . $u['email'];
        if (mb_stripos($hay, $q) === false) {
            continue;
        }
    }
    $users[] = $u;
}

$tabUrl = function (string $r) use ($q): string {
    $query = [];
    if ($r !== 'all') {
        $query['role'] = $r;
    }
    if ($q !== '') {
        $query['q'] = $q;
    }
    return url('admin/users.php' . ($query ? '?' . http_build_query($query) : ''));
};

$pageTitle = 'Uživatelé';
require __DIR__ . '/../includes/header.php';
?>

<div class="page-head">
    <h1>Uživatelé</h1>
</div>
<?= adminNav('users.php') ?>

<form class="search-bar" method="get">
    <input type="search" name="q" value="<?= e($q) ?>" placeholder="Hledat podle jména, loginu nebo e-mailu" maxlength="100" aria-label="Hledat uživatele">
    <?php if ($role !== 'all'): ?><input type="hidden" name="role" value="<?= e($role) ?>"><?php endif; ?>
    <button type="submit" class="btn">Hledat</button>
</form>

<nav class="filter-tabs" aria-label="Filtr podle role">
    <a href="<?= e($tabUrl('all')) ?>"<?= $role === 'all' ? ' aria-current="page"' : '' ?>>Všichni</a>
    <a href="<?= e($tabUrl('user')) ?>"<?= $role === 'user' ? ' aria-current="page"' : '' ?>>Uživatelé</a>
    <a href="<?= e($tabUrl('admin')) ?>"<?= $role === 'admin' ? ' aria-current="page"' : '' ?>>Administrátoři</a>
</nav>

<?php if (!$users): ?>
    <div class="card empty-state"><p>Žádní uživatelé neodpovídají filtru.</p></div>
<?php else: ?>
    <div class="table-wrap">
        <table>
            <thead>
                <tr>
                    <th>Jméno</th>
                    <th>Login</th>
                    <th>E-mail</th>
                    <th>Role</th>
                    <th>Účet</th>
                    <th>Registrace</th>
                    <th>Akce</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($users as $u): ?>
                    <tr>
                        <td><strong><?= e(userFullName($u)) ?></strong></td>
                        <td><?= e($u['login']) ?></td>
                        <td><?= e($u['email']) ?></td>
                        <td><span class="status <?= $u['role'] === 'admin' ? 'status-admin' : 'status-user' ?>"><?= $u['role'] === 'admin' ? 'Administrátor' : 'Uživatel' ?></span></td>
                        <td><?= $u['is_locked'] ? '<span class="status status-rejected">Zamčený</span>' : '<span class="status status-accepted">Aktivní</span>' ?></td>
                        <td><?= e($u['created_at'] ? date('j. n. Y', strtotime($u['created_at'])) : '') ?></td>
                        <td class="row-actions">
                            <a class="btn btn-small" href="<?= e(url('admin/user_edit.php?id=' . (int) $u['id'])) ?>">Spravovat</a>
                            <?php if ((int) $u['id'] !== currentUserId()): ?>
                                <a class="btn btn-small btn-secondary" href="<?= e(url('message_send.php?to=' . (int) $u['id'])) ?>">Napsat</a>
                            <?php endif; ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
    <p class="hint">Celkem zobrazeno: <?= count($users) ?></p>
<?php endif; ?>

<?php require __DIR__ . '/../includes/footer.php'; ?>
