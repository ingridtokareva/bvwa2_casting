<?php
require_once __DIR__ . '/../includes/init.php';
require_once __DIR__ . '/../includes/admin_nav.php';
requireAdmin();

/** Jedno číslo z DB (dotazy bez parametrů). */
$count = fn(string $sql): int => (int) db()->query($sql)->fetchColumn();

$stats = [
    'users'    => $count('SELECT COUNT(*) FROM users'),
    'admins'   => $count("SELECT COUNT(*) FROM users WHERE role = 'admin'"),
    'locked'   => $count('SELECT COUNT(*) FROM users WHERE locked_until IS NOT NULL AND locked_until > NOW()'),
    'open'     => $count("SELECT COUNT(*) FROM castings WHERE status = 'open'"),
    'closed'   => $count("SELECT COUNT(*) FROM castings WHERE status = 'closed'"),
    'pending'  => $count("SELECT COUNT(*) FROM applications WHERE status = 'pending'"),
    'accepted' => $count("SELECT COUNT(*) FROM applications WHERE status = 'accepted'"),
    'rejected' => $count("SELECT COUNT(*) FROM applications WHERE status = 'rejected'"),
];

$pageTitle = 'Administrace';
require __DIR__ . '/../includes/header.php';
?>

<div class="page-head">
    <h1>Administrace</h1>
</div>
<?= adminNav('index.php') ?>

<div class="grid">
    <a class="card admin-tile" href="<?= e(url('admin/users.php')) ?>">
        <h2>Uživatelé</h2>
        <p class="admin-number"><?= $stats['users'] ?></p>
        <p class="hint">z toho administrátorů: <?= $stats['admins'] ?>, zamčených účtů: <?= $stats['locked'] ?></p>
    </a>
    <a class="card admin-tile" href="<?= e(url('admin/applications.php?status=pending')) ?>">
        <h2>Přihlášky k vyřízení</h2>
        <p class="admin-number"><?= $stats['pending'] ?></p>
        <p class="hint">přijato: <?= $stats['accepted'] ?>, zamítnuto: <?= $stats['rejected'] ?></p>
    </a>
    <a class="card admin-tile" href="<?= e(url('castings.php')) ?>">
        <h2>Castingy</h2>
        <p class="admin-number"><?= $stats['open'] ?></p>
        <p class="hint">otevřených, uzavřených: <?= $stats['closed'] ?></p>
    </a>
</div>

<p><a class="btn" href="<?= e(url('casting_edit.php')) ?>">Nový casting</a></p>

<?php require __DIR__ . '/../includes/footer.php'; ?>
