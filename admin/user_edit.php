<?php
require_once __DIR__ . '/../includes/init.php';
require_once __DIR__ . '/../includes/admin_nav.php';
requireAdmin();

$id = (int) ($_GET['id'] ?? $_POST['id'] ?? 0);

$stmt = db()->prepare(
    'SELECT *, (locked_until IS NOT NULL AND locked_until > NOW()) AS is_locked FROM users WHERE id = ?'
);
$stmt->execute([$id]);
$row = $stmt->fetch();
if (!$row) {
    http_response_code(404);
    die('Uživatel nenalezen.');
}
$target = decryptUser($row);
$isSelf = $id === currentUserId();
$back   = 'admin/user_edit.php?id=' . $id;

// počty navázaných záznamů (castingy vytvořené uživatelem se při smazání účtu smažou kaskádou)
$stmt = db()->prepare('SELECT COUNT(*) FROM castings WHERE created_by = ?');
$stmt->execute([$id]);
$castingCount = (int) $stmt->fetchColumn();

$stmt = db()->prepare('SELECT COUNT(*) FROM applications WHERE user_id = ?');
$stmt->execute([$id]);
$applicationCount = (int) $stmt->fetchColumn();

$errors = [];
$old    = $target;      // hodnoty ve formuláři (po chybě to, co admin zadal)

// ---------- akce ----------
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verifyCsrf();
    $action = (string) ($_POST['action'] ?? '');

    // úprava osobních údajů libovolného uživatele (přihlašovací jméno a heslo se tady neměnní)
    if ($action === 'update') {
        [$errors, $clean] = validateProfileFields($_POST);
        $old = $clean + $target;

        if (!isset($errors['email']) && emailTaken($clean['email'], $id)) {
            $errors['email'] = 'Účet s tímto e-mailem už existuje.';
        }

        if (!$errors) {
            try {
                $stmt = db()->prepare(
                    'UPDATE users SET email_hash = ?, email = ?, first_name = ?, last_name = ?,
                            phone = ?, gender = ?, bio = ? WHERE id = ?'
                );
                $stmt->execute([
                    emailHash($clean['email']), encryptText($clean['email']),
                    encryptText($clean['first_name']), encryptText($clean['last_name']),
                    encryptText($clean['phone']), encryptText($clean['gender']),
                    encryptText($clean['bio']), $id,
                ]);
                flash('Údaje uživatele byly uloženy.', 'success');
                redirect($back);
            } catch (PDOException $ex) {
                if ($ex->getCode() === '23000') {
                    $errors['email'] = 'Účet s tímto e-mailem už existuje.';
                } else {
                    throw $ex;
                }
            }
        }
        // chyby -> formulář se zobrazí znovu níže (bez redirectu)
    } elseif ($action === 'set_role') {
        $newRole = (string) ($_POST['role'] ?? '');
        if ($isSelf) {
            flash('Vlastní roli změnit nelze, aby nezůstal systém bez administrátora.', 'error');
        } elseif (!in_array($newRole, ['user', 'admin'], true)) {
            flash('Neplatná role.', 'error');
        } else {
            $stmt = db()->prepare('UPDATE users SET role = ? WHERE id = ?');
            $stmt->execute([$newRole, $id]);
            flash($newRole === 'admin' ? 'Uživatel je nyní administrátor.' : 'Uživateli byla odebrána role administrátora.', 'success');
        }
        redirect($back);
    } elseif ($action === 'unlock') {
        $stmt = db()->prepare('UPDATE users SET failed_logins = 0, locked_until = NULL WHERE id = ?');
        $stmt->execute([$id]);
        flash('Účet byl odemčen.', 'success');
        redirect($back);
    } elseif ($action === 'delete') {
        if ($isSelf) {
            flash('Vlastní účet smazat nelze.', 'error');
            redirect($back);
        }
        if ($castingCount > 0) {
            flash('Uživatel vytvořil castingy, jejich smazáním by zmizela i data castingů. Účet nelze smazat.', 'error');
            redirect($back);
        }

        // smazat i nahranou profilovou fotku (název souboru bereme jen jako basename)
        if (!empty($target['photo'])) {
            $file = rtrim((string) config('upload')['dir'], '/\\') . '/' . basename($target['photo']);
            if (is_file($file)) {
                @unlink($file);
            }
        }
        $stmt = db()->prepare('DELETE FROM users WHERE id = ?');
        $stmt->execute([$id]);
        flash('Účet byl smazán.', 'success');
        redirect('admin/users.php');
    } else {
        flash('Neplatný požadavek.', 'error');
        redirect($back);
    }
}

$genders = genderOptions();

$pageTitle = 'Správa uživatele';
require __DIR__ . '/../includes/header.php';
?>

<p><a href="<?= e(url('admin/users.php')) ?>">&larr; Všichni uživatelé</a></p>
<div class="page-head">
    <h1><?= e(userFullName($target)) ?></h1>
</div>

<section class="card profile-card">
    <div class="profile-photo">
        <?php if ($photoUrl = userPhotoUrl($target)): ?>
            <img src="<?= e($photoUrl) ?>" alt="Profilová fotka uživatele <?= e(userFullName($target)) ?>">
        <?php else: ?>
            <div class="avatar" aria-hidden="true"><?= e(userInitials($target)) ?></div>
        <?php endif; ?>
    </div>
    <dl class="profile-data">
        <dt>Přihlašovací jméno</dt> <dd><?= e($target['login']) ?></dd>
        <dt>E-mail</dt>             <dd><?= e($target['email']) ?></dd>
        <dt>Telefon</dt>            <dd><?= e($target['phone']) ?></dd>
        <dt>Pohlaví</dt>            <dd><?= e($genders[$target['gender']] ?? '') ?></dd>
        <dt>Role</dt>               <dd><?= $target['role'] === 'admin' ? 'Administrátor' : 'Uživatel' ?></dd>
        <dt>Účet</dt>               <dd><?= $row['is_locked'] ? 'Zamčený do ' . e(date('j. n. Y H:i', strtotime($row['locked_until']))) : 'Aktivní' ?></dd>
        <dt>Registrace</dt>         <dd><?= e($target['created_at'] ? date('j. n. Y', strtotime($target['created_at'])) : '') ?></dd>
        <dt>Přihlášky</dt>          <dd><?= $applicationCount ?></dd>
        <dt>Vytvořené castingy</dt> <dd><?= $castingCount ?></dd>
    </dl>
</section>

<section class="card casting-detail">
    <h2>Upravit údaje</h2>
    <p class="hint">Přihlašovací jméno <strong><?= e($target['login']) ?></strong> a heslo se tady neměnní.</p>

    <form class="form" method="post" data-validate novalidate>
        <?= csrfField() ?>
        <input type="hidden" name="id" value="<?= $id ?>">
        <input type="hidden" name="action" value="update">

        <div class="form-row">
            <div class="form-group">
                <label for="first_name">Jméno</label>
                <input type="text" id="first_name" name="first_name" required maxlength="100" value="<?= e($old['first_name']) ?>">
                <?= fieldError($errors, 'first_name') ?>
            </div>
            <div class="form-group">
                <label for="last_name">Příjmení</label>
                <input type="text" id="last_name" name="last_name" required maxlength="100" value="<?= e($old['last_name']) ?>">
                <?= fieldError($errors, 'last_name') ?>
            </div>
        </div>

        <div class="form-group">
            <label for="email">E-mail</label>
            <input type="email" id="email" name="email" required maxlength="254" value="<?= e($old['email']) ?>">
            <?= fieldError($errors, 'email') ?>
        </div>

        <div class="form-row">
            <div class="form-group">
                <label for="phone">Telefon</label>
                <input type="tel" id="phone" name="phone" required pattern="\+?[0-9 \-]{9,20}"
                       data-msg="Zadej telefon ve tvaru +420123456789 (9 až 15 číslic)." value="<?= e($old['phone']) ?>">
                <?= fieldError($errors, 'phone') ?>
            </div>
            <div class="form-group">
                <label for="gender">Pohlaví</label>
                <select id="gender" name="gender" required>
                    <?php foreach (genderOptions() as $key => $label): ?>
                        <option value="<?= e($key) ?>" <?= $old['gender'] === $key ? 'selected' : '' ?>><?= e($label) ?></option>
                    <?php endforeach; ?>
                </select>
                <?= fieldError($errors, 'gender') ?>
            </div>
        </div>

        <div class="form-group">
            <label for="bio">O uživateli</label>
            <textarea id="bio" name="bio" maxlength="1000"><?= e($old['bio']) ?></textarea>
            <?= fieldError($errors, 'bio') ?>
        </div>

        <button type="submit" class="btn">Uložit údaje</button>
    </form>
</section>

<section class="card casting-detail">
    <h2>Správa účtu</h2>

    <div class="casting-actions">
        <?php if (!$isSelf): ?>
            <form class="inline-form" method="post">
                <?= csrfField() ?>
                <input type="hidden" name="id" value="<?= $id ?>">
                <input type="hidden" name="action" value="set_role">
                <input type="hidden" name="role" value="<?= $target['role'] === 'admin' ? 'user' : 'admin' ?>">
                <button type="submit" class="btn btn-secondary">
                    <?= $target['role'] === 'admin' ? 'Odebrat roli administrátora' : 'Udělat administrátorem' ?>
                </button>
            </form>
        <?php endif; ?>

        <?php if ($row['is_locked'] || (int) $row['failed_logins'] > 0): ?>
            <form class="inline-form" method="post">
                <?= csrfField() ?>
                <input type="hidden" name="id" value="<?= $id ?>">
                <input type="hidden" name="action" value="unlock">
                <button type="submit" class="btn btn-secondary">Odemknout účet</button>
            </form>
        <?php endif; ?>

        <?php if (!$isSelf): ?>
            <a class="btn btn-secondary" href="<?= e(url('message_send.php?to=' . $id)) ?>">Napsat zprávu</a>
            <form class="inline-form" method="post"
                  onsubmit="return confirm('Opravdu smazat účet včetně přihlášek a zpráv? Akci nelze vrátit.');">
                <?= csrfField() ?>
                <input type="hidden" name="id" value="<?= $id ?>">
                <input type="hidden" name="action" value="delete">
                <button type="submit" class="btn btn-danger">Smazat účet</button>
            </form>
        <?php endif; ?>
    </div>

    <?php if ($isSelf): ?>
        <p class="hint">Vlastní roli ani účet tady měnit nelze. Foto a heslo upravíš v <a href="<?= e(url('edit_profile.php')) ?>">profilu</a>.</p>
    <?php elseif ($castingCount > 0): ?>
        <p class="hint">Účet nelze smazat, protože uživatel vytvořil <?= $castingCount ?> castingů.</p>
    <?php endif; ?>
</section>

<script src="<?= e(url('js/auth.js')) ?>"></script>
<?php require __DIR__ . '/../includes/footer.php'; ?>
