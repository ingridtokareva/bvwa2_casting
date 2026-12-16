<?php
require_once __DIR__ . '/includes/init.php';
requireLogin();

require_once __DIR__ . '/includes/messages.php';

$user      = currentUser();
$photoUrl  = userPhotoUrl($user);
$genders   = genderOptions();
$isAdmin   = $user['role'] === 'admin';

// přehled zpráv (interní komunikační systém)
$unreadCount = unreadMessagesCount();
$inbox       = getFolderMessages((int) $user['id'], 'inbox', 5);
$stmt = db()->prepare('SELECT COUNT(*) FROM messages WHERE sender_id = ?');
$stmt->execute([$user['id']]);
$sentCount = (int) $stmt->fetchColumn();

$pageTitle = 'Můj profil';
require __DIR__ . '/includes/header.php';
?>

<div class="page-head">
    <h1>Můj profil</h1>
    <span class="status <?= $isAdmin ? 'status-admin' : 'status-user' ?>">Role: <?= $isAdmin ? 'Administrátor' : 'Uživatel' ?></span>
</div>

<section class="card profile-card">
    <div class="profile-photo">
        <?php if ($photoUrl): ?>
            <img src="<?= e($photoUrl) ?>" alt="Profilová fotka uživatele <?= e(userFullName($user)) ?>">
        <?php else: ?>
            <div class="avatar" aria-hidden="true"><?= e(userInitials($user)) ?></div>
        <?php endif; ?>
    </div>

    <dl class="profile-data">
        <dt>Jméno</dt>          <dd><?= e(userFullName($user)) ?></dd>
        <dt>Přihlašovací jméno</dt> <dd><?= e($user['login']) ?></dd>
        <dt>E-mail</dt>         <dd><?= e($user['email']) ?></dd>
        <dt>Telefon</dt>        <dd><?= e($user['phone']) ?></dd>
        <dt>Pohlaví</dt>        <dd><?= e($genders[$user['gender']] ?? '') ?></dd>
        <dt>Role</dt>           <dd><?= $isAdmin
            ? 'Administrátor – může prohlížet a upravovat údaje všech uživatelů a přidělovat roli admina'
            : 'Uživatel – může upravovat jen své vlastní údaje' ?></dd>
        <dt>O mně</dt>          <dd><?= $user['bio'] !== '' ? nl2br(e($user['bio'])) : '<span class="hint">nevyplněno</span>' ?></dd>
    </dl>
</section>

<p>
    <a class="btn btn-secondary" href="<?= e(url('edit_profile.php')) ?>">Upravit profil a heslo</a>
    <?php if ($isAdmin): ?>
        <a class="btn btn-secondary" href="<?= e(url('admin/users.php')) ?>">Správa uživatelů</a>
    <?php endif; ?>
</p>

<section class="card casting-detail">
    <div class="page-head">
        <h2 style="margin:0">Zprávy</h2>
        <a class="btn btn-small" href="<?= e(url('message_send.php')) ?>">Nová zpráva</a>
    </div>

    <?php if ($unreadCount > 0): ?>
        <div class="alert alert-info">
            Máš <strong><?= $unreadCount ?></strong> <?= $unreadCount === 1 ? 'novou zprávu' : ($unreadCount < 5 ? 'nové zprávy' : 'nových zpráv') ?>.
            <a href="<?= e(url('messages.php?folder=inbox')) ?>">Zobrazit přijaté</a>
        </div>
    <?php endif; ?>

    <nav class="filter-tabs" aria-label="Složky zpráv">
        <a href="<?= e(url('messages.php?folder=inbox')) ?>">Přijaté<?= $unreadCount > 0 ? ' <span class="badge">' . $unreadCount . '</span>' : '' ?></a>
        <a href="<?= e(url('messages.php?folder=sent')) ?>">Odeslané (<?= $sentCount ?>)</a>
        <a href="<?= e(url('messages.php')) ?>">Konverzace</a>
    </nav>

    <?php if (!$inbox): ?>
        <p class="hint">Zatím ti nikdo nenapsal.</p>
    <?php else: ?>
        <div class="conv-list">
            <?php foreach ($inbox as $m):
                $from    = getUserById((int) $m['sender_id']);
                if ($from === null) { continue; }
                $preview = mb_strimwidth(($m['subject'] !== '' ? $m['subject'] . ' – ' : '') . $m['body'], 0, 90, '…', 'UTF-8');
            ?>
                <a class="card conv-item<?= !$m['is_read'] ? ' conv-unread' : '' ?>" href="<?= e(url('messages.php?with=' . (int) $from['id'])) ?>">
                    <span class="conv-text">
                        <strong>Od: <?= e(userFullName($from)) ?></strong>
                        <span class="conv-preview"><?= e($preview) ?></span>
                    </span>
                    <span class="conv-side">
                        <span class="hint"><?= e(formatMessageTime($m['created_at'])) ?></span>
                        <?php if (!$m['is_read']): ?><span class="badge">nová</span><?php endif; ?>
                    </span>
                </a>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
</section>

<?php require __DIR__ . '/includes/footer.php'; ?>
