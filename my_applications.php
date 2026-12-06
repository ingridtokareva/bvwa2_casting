<?php
require_once __DIR__ . '/includes/init.php';
require_once __DIR__ . '/includes/castings.php';
require_once __DIR__ . '/includes/applications.php';
requireLogin();

// administrátor přihlášky nepodává, ty spravuje v administraci
if (isAdmin()) {
    redirect('admin/applications.php');
}

$stmt = db()->prepare(
    'SELECT a.id, a.status, a.message, a.created_at,
            c.id AS casting_id, c.title, c.casting_date, c.status AS casting_status
     FROM applications a
     JOIN castings c ON c.id = a.casting_id
     WHERE a.user_id = ?
     ORDER BY a.created_at DESC, a.id DESC'
);
$stmt->execute([currentUserId()]);
$applications = $stmt->fetchAll();

$pageTitle = 'Moje přihlášky';
require __DIR__ . '/includes/header.php';
?>

<div class="page-head">
    <h1>Moje přihlášky</h1>
    <a class="btn btn-secondary" href="<?= e(url('castings.php')) ?>">Najít casting</a>
</div>

<?php if (!$applications): ?>
    <div class="card empty-state">
        <p>Zatím ses nepřihlásil(a) na žádný casting.</p>
        <p><a class="btn" href="<?= e(url('castings.php')) ?>">Zobrazit castingy</a></p>
    </div>
<?php else: ?>
    <div class="table-wrap">
        <table>
            <thead>
                <tr>
                    <th>Casting</th>
                    <th>Termín</th>
                    <th>Odesláno</th>
                    <th>Stav přihlášky</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($applications as $a):
                    $a['message'] = decryptText($a['message']);   // text přihlášky je v DB šifrovaný
                ?>
                    <tr>
                        <td>
                            <a href="<?= e(url('casting.php?id=' . (int) $a['casting_id'])) ?>"><?= e($a['title']) ?></a>
                            <?php if ($a['casting_status'] === 'closed'): ?>
                                <?= castingStatusBadge('closed') ?>
                            <?php endif; ?>
                            <?php if ($a['message']): ?>
                                <div class="hint">Tvoje zpráva: <?= e(mb_strimwidth($a['message'], 0, 120, '…', 'UTF-8')) ?></div>
                            <?php endif; ?>
                        </td>
                        <td><?= e(formatCastingDate($a['casting_date'])) ?></td>
                        <td><?= e(date('j. n. Y', strtotime($a['created_at']))) ?></td>
                        <td><?= applicationStatusBadge($a['status']) ?></td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
<?php endif; ?>

<?php require __DIR__ . '/includes/footer.php'; ?>
