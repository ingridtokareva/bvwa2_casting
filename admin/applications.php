<?php
require_once __DIR__ . '/../includes/init.php';
require_once __DIR__ . '/../includes/castings.php';
require_once __DIR__ . '/../includes/applications.php';
require_once __DIR__ . '/../includes/admin_nav.php';
requireAdmin();

// ---------- filtr ----------
$filterStatus  = $_GET['status'] ?? $_POST['filter_status'] ?? 'all';
if ($filterStatus !== 'all' && !array_key_exists($filterStatus, applicationStatuses())) {
    $filterStatus = 'all';
}
$filterCasting = (int) ($_GET['casting_id'] ?? $_POST['filter_casting'] ?? 0);
$page          = max(1, (int) ($_GET['page'] ?? $_POST['filter_page'] ?? 1));

/** Odkaz na tuto stránku se zachovaným filtrem. */
$listUrl = function (string $status, int $castingId, int $pageNo = 1): string {
    $query = [];
    if ($status !== 'all') {
        $query['status'] = $status;
    }
    if ($castingId > 0) {
        $query['casting_id'] = $castingId;
    }
    if ($pageNo > 1) {
        $query['page'] = $pageNo;
    }
    return 'admin/applications.php' . ($query ? '?' . http_build_query($query) : '');
};

// ---------- přijmutí / zamítnutí ----------
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verifyCsrf();
    $id     = (int) ($_POST['id'] ?? 0);
    $status = (string) ($_POST['status'] ?? '');

    if ($id > 0 && array_key_exists($status, applicationStatuses())) {
        $stmt = db()->prepare('UPDATE applications SET status = ? WHERE id = ?');
        $stmt->execute([$status, $id]);
        flash($status === 'accepted' ? 'Přihláška byla přijata.' : ($status === 'rejected' ? 'Přihláška byla zamítnuta.' : 'Přihláška je opět čekající.'), 'success');
    } else {
        flash('Neplatný požadavek.', 'error');
    }
    redirect($listUrl($filterStatus, $filterCasting, $page));
}

// ---------- načtení ----------
$where  = [];
$params = [];
if ($filterStatus !== 'all') {
    $where[]  = 'a.status = ?';
    $params[] = $filterStatus;
}
if ($filterCasting > 0) {
    $where[]  = 'a.casting_id = ?';
    $params[] = $filterCasting;
}
$whereSql = $where ? 'WHERE ' . implode(' AND ', $where) : '';

$perPage = 15;
$stmt = db()->prepare("SELECT COUNT(*) FROM applications a $whereSql");
$stmt->execute($params);
$total  = (int) $stmt->fetchColumn();
$pages  = max(1, (int) ceil($total / $perPage));
$page   = min($page, $pages);
$offset = ($page - 1) * $perPage;

$stmt = db()->prepare(
    "SELECT a.id, a.status, a.message, a.created_at,
            c.id AS casting_id, c.title AS casting_title,
            u.id AS user_id, u.login, u.first_name, u.last_name
     FROM applications a
     JOIN castings c ON c.id = a.casting_id
     JOIN users u    ON u.id = a.user_id
     $whereSql
     ORDER BY (a.status = 'pending') DESC, a.created_at DESC, a.id DESC
     LIMIT " . (int) $perPage . ' OFFSET ' . (int) $offset
);
$stmt->execute($params);
$rows = $stmt->fetchAll();

$filterCastingTitle = null;
if ($filterCasting > 0) {
    $c = getCasting($filterCasting);
    $filterCastingTitle = $c ? $c['title'] : null;
}

$pageTitle = 'Přihlášky';
require __DIR__ . '/../includes/header.php';
?>

<div class="page-head">
    <h1>Správa přihlášek</h1>
</div>
<?= adminNav('applications.php') ?>

<nav class="filter-tabs" aria-label="Filtr podle stavu">
    <a href="<?= e(url($listUrl('all', $filterCasting))) ?>"<?= $filterStatus === 'all' ? ' aria-current="page"' : '' ?>>Všechny</a>
    <?php foreach (applicationStatuses() as $key => $label): ?>
        <a href="<?= e(url($listUrl($key, $filterCasting))) ?>"<?= $filterStatus === $key ? ' aria-current="page"' : '' ?>><?= e($label) ?></a>
    <?php endforeach; ?>
</nav>

<?php if ($filterCastingTitle !== null): ?>
    <p class="alert alert-info">Zobrazeny jen přihlášky na casting <strong><?= e($filterCastingTitle) ?></strong>.
        <a href="<?= e(url($listUrl($filterStatus, 0))) ?>">Zrušit filtr</a></p>
<?php endif; ?>

<?php if (!$rows): ?>
    <div class="card empty-state"><p>Žádné přihlášky k zobrazení.</p></div>
<?php else: ?>
    <div class="table-wrap">
        <table>
            <thead>
                <tr>
                    <th>Uchazeč</th>
                    <th>Casting</th>
                    <th>Zpráva</th>
                    <th>Odesláno</th>
                    <th>Stav</th>
                    <th>Akce</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($rows as $r):
                    $name = trim((decryptText($r['first_name']) ?? '') . ' ' . (decryptText($r['last_name']) ?? ''));
                    $r['message'] = decryptText($r['message']);   // text přihlášky je v DB šifrovaný
                ?>
                    <tr>
                        <td>
                            <strong><?= e($name !== '' ? $name : $r['login']) ?></strong>
                            <div class="hint"><?= e($r['login']) ?></div>
                        </td>
                        <td><a href="<?= e(url('casting.php?id=' . (int) $r['casting_id'])) ?>"><?= e($r['casting_title']) ?></a></td>
                        <td><?= $r['message'] ? e(mb_strimwidth($r['message'], 0, 140, '…', 'UTF-8')) : '<span class="hint">bez zprávy</span>' ?></td>
                        <td><?= e(date('j. n. Y', strtotime($r['created_at']))) ?></td>
                        <td><?= applicationStatusBadge($r['status']) ?></td>
                        <td class="row-actions">
                            <?php foreach (['accepted' => ['Přijmout', 'btn-small'], 'rejected' => ['Zamítnout', 'btn-small btn-danger']] as $newStatus => [$btnLabel, $btnClass]): ?>
                                <?php if ($r['status'] !== $newStatus): ?>
                                    <form class="inline-form" method="post">
                                        <?= csrfField() ?>
                                        <input type="hidden" name="id" value="<?= (int) $r['id'] ?>">
                                        <input type="hidden" name="status" value="<?= e($newStatus) ?>">
                                        <input type="hidden" name="filter_status" value="<?= e($filterStatus) ?>">
                                        <input type="hidden" name="filter_casting" value="<?= (int) $filterCasting ?>">
                                        <input type="hidden" name="filter_page" value="<?= (int) $page ?>">
                                        <button type="submit" class="btn <?= e($btnClass) ?>"><?= e($btnLabel) ?></button>
                                    </form>
                                <?php endif; ?>
                            <?php endforeach; ?>
                            <a class="btn btn-small btn-secondary" href="<?= e(url('message_send.php?to=' . (int) $r['user_id'])) ?>">Napsat</a>
                        </td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>

    <?php if ($pages > 1): ?>
        <nav class="pagination" aria-label="Stránkování">
            <?php for ($i = 1; $i <= $pages; $i++): ?>
                <a href="<?= e(url($listUrl($filterStatus, $filterCasting, $i))) ?>"<?= $i === $page ? ' aria-current="page"' : '' ?>><?= $i ?></a>
            <?php endfor; ?>
        </nav>
    <?php endif; ?>
<?php endif; ?>

<?php require __DIR__ . '/../includes/footer.php'; ?>
