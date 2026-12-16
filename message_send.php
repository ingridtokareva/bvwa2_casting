<?php
require_once __DIR__ . '/includes/init.php';
require_once __DIR__ . '/includes/messages.php';
requireLogin();

$userId = (int) currentUserId();
$toId   = (int) ($_GET['to'] ?? $_POST['to'] ?? 0);
$errors = [];
$old    = ['subject' => '', 'body' => ''];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verifyCsrf();
    $old['subject'] = trim((string) ($_POST['subject'] ?? ''));
    $old['body']    = trim((string) ($_POST['body'] ?? ''));

    // příjemce musí existovat a nesmí to být odesílatel
    if ($toId <= 0 || $toId === $userId || getUserById($toId) === null) {
        $errors['to'] = 'Vyber příjemce zprávy.';
    }
    if (mb_strlen($old['subject']) > 150) {
        $errors['subject'] = 'Předmět může mít nejvýše 150 znaků.';
    }
    $len = mb_strlen($old['body']);
    if ($len < 1 || $len > 2000) {
        $errors['body'] = 'Text zprávy musí mít 1 až 2000 znaků.';
    }

    if (!$errors) {
        sendMessage($userId, $toId, $old['subject'], $old['body']);
        flash('Zpráva byla odeslána.', 'success');
        redirect('messages.php?with=' . $toId);
    }
}

$recipients = messageRecipients($userId);

$pageTitle = 'Nová zpráva';
require __DIR__ . '/includes/header.php';
?>

<p><a href="<?= e(url('messages.php')) ?>">&larr; Zprávy</a></p>
<h1>Nová zpráva</h1>

<?php if (!$recipients): ?>
    <div class="card empty-state"><p>V systému zatím není žádný další uživatel, kterému by šlo psát.</p></div>
<?php else: ?>
    <form class="form form-wide card" method="post" data-validate novalidate>
        <?= csrfField() ?>

        <div class="form-group">
            <label for="to">Příjemce</label>
            <select id="to" name="to" required class="<?= isset($errors['to']) ? 'is-invalid' : '' ?>">
                <option value="">– vyber –</option>
                <?php foreach ($recipients as $id => $label): ?>
                    <option value="<?= (int) $id ?>" <?= $toId === (int) $id ? 'selected' : '' ?>><?= e($label) ?></option>
                <?php endforeach; ?>
            </select>
            <?= fieldError($errors, 'to') ?>
        </div>

        <div class="form-group">
            <label for="subject">Předmět (nepovinné)</label>
            <input type="text" id="subject" name="subject" maxlength="150"
                   class="<?= isset($errors['subject']) ? 'is-invalid' : '' ?>" value="<?= e($old['subject']) ?>">
            <?= fieldError($errors, 'subject') ?>
        </div>

        <div class="form-group">
            <label for="body">Zpráva</label>
            <textarea id="body" name="body" required maxlength="2000"
                      class="<?= isset($errors['body']) ? 'is-invalid' : '' ?>"><?= e($old['body']) ?></textarea>
            <div class="hint">Zprávy se v databázi ukládají šifrovaně.</div>
            <?= fieldError($errors, 'body') ?>
        </div>

        <button type="submit" class="btn">Odeslat</button>
        <a class="btn btn-secondary" href="<?= e(url('messages.php')) ?>">Zrušit</a>
    </form>
<?php endif; ?>

<script src="<?= e(url('js/auth.js')) ?>"></script>
<?php require __DIR__ . '/includes/footer.php'; ?>
