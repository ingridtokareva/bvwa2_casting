<?php
require_once __DIR__ . '/includes/init.php';
require_once __DIR__ . '/includes/messages.php';
requireLogin();

$userId    = (int) currentUserId();
$partnerId = (int) ($_GET['with'] ?? 0);

// ---------- detail konverzace ----------
if ($partnerId > 0) {
    $partner = $partnerId !== $userId ? getUserById($partnerId) : null;
    if ($partner === null) {
        flash('Uživatel nenalezen.', 'error');
        redirect('messages.php');
    }

    // před načtením hlavičky, aby se počítadlo nepřečtených hned snížilo
    markThreadRead($userId, $partnerId);
    $thread = getThread($userId, $partnerId);

    $pageTitle = 'Konverzace – ' . userFullName($partner);
    require __DIR__ . '/includes/header.php';
    ?>

    <p><a href="<?= e(url('messages.php')) ?>">&larr; Všechny konverzace</a></p>
    <div class="page-head">
        <h1><?= e(userFullName($partner)) ?></h1>
        <span class="hint"><?= e($partner['login']) ?></span>
    </div>

    <div class="thread">
        <?php if (!$thread): ?>
            <div class="card empty-state"><p>Zatím žádné zprávy. Napiš první.</p></div>
        <?php endif; ?>
        <?php foreach ($thread as $m): $mine = (int) $m['sender_id'] === $userId; ?>
            <div class="msg <?= $mine ? 'msg-mine' : 'msg-theirs' ?>">
                <?php if ($m['subject'] !== ''): ?>
                    <strong class="msg-subject"><?= e($m['subject']) ?></strong>
                <?php endif; ?>
                <div class="msg-body"><?= nl2br(e($m['body'])) ?></div>
                <div class="msg-meta">
                    <?= e(formatMessageTime($m['created_at'])) ?>
                    <?php if ($mine): ?>· <?= $m['is_read'] ? 'přečteno' : 'odesláno' ?><?php endif; ?>
                </div>
            </div>
        <?php endforeach; ?>
    </div>

    <form class="form form-wide card" method="post" action="<?= e(url('message_send.php')) ?>" data-validate novalidate>
        <?= csrfField() ?>
        <input type="hidden" name="to" value="<?= (int) $partnerId ?>">
        <div class="form-group">
            <label for="body">Odpovědět</label>
            <textarea id="body" name="body" required maxlength="2000"></textarea>
            <div class="field-error" data-error-for="body" role="alert"></div>
        </div>
        <button type="submit" class="btn">Odeslat</button>
    </form>

    <script src="<?= e(url('js/auth.js')) ?>"></script>
    <?php
    require __DIR__ . '/includes/footer.php';
    exit;
}

// ---------- seznam: konverzace / přijaté / odeslané ----------
$folder = $_GET['folder'] ?? 'conv';
if (!in_array($folder, ['conv', 'inbox', 'sent'], true)) {
    $folder = 'conv';
}

$conversations = $folder === 'conv' ? getConversations($userId) : [];

$folderRows = [];
if ($folder !== 'conv') {
    $partners = [];
    foreach (getFolderMessages($userId, $folder) as $m) {
        $pid = (int) ($folder === 'sent' ? $m['receiver_id'] : $m['sender_id']);
        $partners[$pid] ??= getUserById($pid);
        if ($partners[$pid] !== null) {
            $folderRows[] = ['partner' => $partners[$pid], 'msg' => $m];
        }
    }
}

$tabUrl = fn(string $f): string => url('messages.php' . ($f === 'conv' ? '' : '?folder=' . $f));

$pageTitle = 'Zprávy';
require __DIR__ . '/includes/header.php';
?>

<div class="page-head">
    <h1>Zprávy</h1>
    <a class="btn" href="<?= e(url('message_send.php')) ?>">Nová zpráva</a>
</div>

<nav class="filter-tabs" aria-label="Složky zpráv">
    <a href="<?= e($tabUrl('conv')) ?>"<?= $folder === 'conv' ? ' aria-current="page"' : '' ?>>Konverzace</a>
    <a href="<?= e($tabUrl('inbox')) ?>"<?= $folder === 'inbox' ? ' aria-current="page"' : '' ?>>Přijaté</a>
    <a href="<?= e($tabUrl('sent')) ?>"<?= $folder === 'sent' ? ' aria-current="page"' : '' ?>>Odeslané</a>
</nav>

<?php if ($folder === 'conv'): ?>

    <?php if (!$conversations): ?>
        <div class="card empty-state">
            <p>Zatím nemáš žádné zprávy.</p>
            <p><a class="btn" href="<?= e(url('message_send.php')) ?>">Napsat zprávu</a></p>
        </div>
    <?php else: ?>
        <div class="conv-list">
            <?php foreach ($conversations as $c):
                $p       = $c['partner'];
                $subject = $c['last']['subject'];
                $preview = mb_strimwidth(($subject !== '' ? $subject . ' – ' : '') . $c['last']['body'], 0, 110, '…', 'UTF-8');
            ?>
                <a class="card conv-item<?= $c['unread'] > 0 ? ' conv-unread' : '' ?>" href="<?= e(url('messages.php?with=' . (int) $p['id'])) ?>">
                    <?php if ($photo = userPhotoUrl($p)): ?>
                        <img class="user-avatar" src="<?= e($photo) ?>" alt="">
                    <?php else: ?>
                        <span class="user-avatar" aria-hidden="true"><?= e(userInitials($p)) ?></span>
                    <?php endif; ?>
                    <span class="conv-text">
                        <strong><?= e(userFullName($p)) ?></strong>
                        <span class="conv-preview"><?= $c['mine'] ? 'Ty: ' : '' ?><?= e($preview) ?></span>
                    </span>
                    <span class="conv-side">
                        <span class="hint"><?= e(formatMessageTime($c['last']['created_at'])) ?></span>
                        <?php if ($c['unread'] > 0): ?>
                            <span class="badge"><?= (int) $c['unread'] ?></span>
                        <?php endif; ?>
                    </span>
                </a>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>

<?php elseif (!$folderRows): ?>

    <div class="card empty-state">
        <p><?= $folder === 'sent' ? 'Zatím jsi nic neodeslal(a).' : 'Zatím ti nikdo nenapsal.' ?></p>
    </div>

<?php else: ?>

    <div class="conv-list">
        <?php foreach ($folderRows as $r):
            $p       = $r['partner'];
            $m       = $r['msg'];
            $unread  = $folder === 'inbox' && !$m['is_read'];
            $preview = mb_strimwidth(($m['subject'] !== '' ? $m['subject'] . ' – ' : '') . $m['body'], 0, 110, '…', 'UTF-8');
        ?>
            <a class="card conv-item<?= $unread ? ' conv-unread' : '' ?>" href="<?= e(url('messages.php?with=' . (int) $p['id'])) ?>">
                <?php if ($photo = userPhotoUrl($p)): ?>
                    <img class="user-avatar" src="<?= e($photo) ?>" alt="">
                <?php else: ?>
                    <span class="user-avatar" aria-hidden="true"><?= e(userInitials($p)) ?></span>
                <?php endif; ?>
                <span class="conv-text">
                    <strong><?= $folder === 'sent' ? 'Komu: ' : 'Od: ' ?><?= e(userFullName($p)) ?></strong>
                    <span class="conv-preview"><?= e($preview) ?></span>
                </span>
                <span class="conv-side">
                    <span class="hint"><?= e(formatMessageTime($m['created_at'])) ?></span>
                    <?php if ($folder === 'sent'): ?>
                        <span class="hint"><?= $m['is_read'] ? 'přečteno' : 'odesláno' ?></span>
                    <?php elseif ($unread): ?>
                        <span class="badge">nová</span>
                    <?php endif; ?>
                </span>
            </a>
        <?php endforeach; ?>
    </div>

<?php endif; ?>

<?php require __DIR__ . '/includes/footer.php'; ?>
