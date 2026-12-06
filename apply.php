<?php
require_once __DIR__ . '/includes/init.php';
require_once __DIR__ . '/includes/castings.php';
require_once __DIR__ . '/includes/applications.php';
requireLogin();

$castingId = (int) ($_GET['casting_id'] ?? $_POST['casting_id'] ?? 0);
$casting   = $castingId > 0 ? getCasting($castingId) : null;
if ($casting === null) {
    http_response_code(404);
    die('Casting nenalezen.');
}
$back = 'casting.php?id=' . (int) $casting['id'];

// ---------- kdo a kdy se smí přihlásit (kontrola vždy na serveru) ----------
if (isAdmin()) {
    flash('Administrátor se na castingy nepřihlašuje, přihlášky spravuje.', 'error');
    redirect($back);
}
if ($casting['status'] !== 'open') {
    flash('Tento casting je uzavřený, přihlášky se už nepřijímají.', 'error');
    redirect($back);
}
if (findApplication((int) currentUserId(), (int) $casting['id']) !== null) {
    flash('Na tento casting ses už přihlásil(a).', 'info');
    redirect($back);
}

$errors  = [];
$message = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verifyCsrf();
    $message = trim((string) ($_POST['message'] ?? ''));

    if (mb_strlen($message) > 1000) {
        $errors['message'] = 'Zpráva může mít nejvýše 1000 znaků.';
    }

    if (!$errors) {
        try {
            $stmt = db()->prepare('INSERT INTO applications (user_id, casting_id, message) VALUES (?, ?, ?)');
            $stmt->execute([currentUserId(), $casting['id'], $message !== '' ? encryptText($message) : null]);
        } catch (PDOException $ex) {
            // 23000 = porušení UNIQUE (user_id, casting_id): dvojité odeslání formuláře
            if ($ex->getCode() === '23000') {
                flash('Na tento casting ses už přihlásil(a).', 'info');
                redirect($back);
            }
            throw $ex;
        }
        flash('Přihláška byla odeslána.', 'success');
        redirect('my_applications.php');
    }
}

$pageTitle = 'Přihláška na casting';
require __DIR__ . '/includes/header.php';
?>

<p><a href="<?= e(url($back)) ?>">&larr; Zpět na casting</a></p>
<h1>Přihláška na casting</h1>

<div class="card casting-detail">
    <h2><?= e($casting['title']) ?></h2>
    <p class="hint"><?= e(formatCastingDate($casting['casting_date'])) ?>
        <?= $casting['location'] ? ' · ' . e($casting['location']) : '' ?></p>
</div>

<form class="form form-wide card" method="post">
    <?= csrfField() ?>
    <input type="hidden" name="casting_id" value="<?= (int) $casting['id'] ?>">

    <div class="form-group">
        <label for="message">Zpráva pro organizátory (nepovinné)</label>
        <textarea id="message" name="message" maxlength="1000"
                  class="<?= isset($errors['message']) ? 'is-invalid' : '' ?>"><?= e($message) ?></textarea>
        <div class="hint">Napiš, proč tě role zajímá nebo jaké máš zkušenosti (max. 1000 znaků).</div>
        <?= fieldError($errors, 'message') ?>
    </div>

    <button type="submit" class="btn">Odeslat přihlášku</button>
    <a class="btn btn-secondary" href="<?= e(url($back)) ?>">Zrušit</a>
</form>

<?php require __DIR__ . '/includes/footer.php'; ?>
