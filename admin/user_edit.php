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

$errors   = [];
$pwErrors = [];
$old      = $target;    // hodnoty ve formuláři (po chybě to, co admin zadal)

// ---------- akce ----------
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verifyCsrf();
    $action = (string) ($_POST['action'] ?? '');

    // úprava libovolných údajů libovolného uživatele: osobní údaje, přihlašovací jméno, fotka
    if ($action === 'update') {
        [$errors, $clean] = validateProfileFields($_POST);
        $clean['login'] = trim((string) ($_POST['login'] ?? ''));
        $old = $clean + $target;

        if ($err = loginError($clean['login'])) {
            $errors['login'] = $err;
        } elseif (loginTaken($clean['login'], $id)) {
            $errors['login'] = 'Toto přihlašovací jméno už někdo používá.';
        }
        if (!isset($errors['email']) && emailTaken($clean['email'], $id)) {
            $errors['email'] = 'Účet s tímto e-mailem už existuje.';
        }

        // fotka je volitelná: když admin žádnou nevybere, zůstane stávající
        $newPhoto = null;
        $hasFile  = ($_FILES['photo']['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE;
        if ($hasFile && !$errors) {
            $photo = processProfilePhoto($_FILES['photo']);
            if ($photo['error'] !== null) {
                $errors['photo'] = $photo['error'];
            } else {
                $newPhoto = $photo['filename'];
            }
        } elseif ($hasFile) {
            $errors['photo'] = 'Vyber fotku znovu (prohlížeč ji z bezpečnostních důvodů nezachovává).';
        }

        if (!$errors) {
            try {
                $stmt = db()->prepare(
                    'UPDATE users SET login = ?, email_hash = ?, email = ?, first_name = ?, last_name = ?,
                            phone = ?, gender = ?, bio = ?, photo = COALESCE(?, photo) WHERE id = ?'
                );
                $stmt->execute([
                    $clean['login'],
                    emailHash($clean['email']), encryptText($clean['email']),
                    encryptText($clean['first_name']), encryptText($clean['last_name']),
                    encryptText($clean['phone']), encryptText($clean['gender']),
                    encryptText($clean['bio']), $newPhoto, $id,
                ]);
                if ($newPhoto !== null) {
                    deleteProfilePhoto($target['photo']);   // stará fotka už není potřeba
                }
                flash('Údaje uživatele byly uloženy.', 'success');
                redirect($back);
            } catch (PDOException $ex) {
                deleteProfilePhoto($newPhoto);
                if ($ex->getCode() === '23000') {
                    $errors['login'] = 'Přihlašovací jméno nebo e-mail už někdo používá.';
                } else {
                    throw $ex;
                }
            }
        }
        // chyby -> formulář se zobrazí znovu níže (bez redirectu)
    } elseif ($action === 'set_password') {
        // admin nastaví uživateli nové heslo (např. když ho zapomněl)
        $new  = (string) ($_POST['password'] ?? '');
        $new2 = (string) ($_POST['password2'] ?? '');
        if ($err = passwordError($new)) {
            $pwErrors['password'] = $err;
        } elseif ($new !== $new2) {
            $pwErrors['password2'] = 'Hesla se neshodují.';
        }
        if (!$pwErrors) {
            // nový hash = všechna jeho dosavadní přihlášení přestanou platit (viz currentUser())
            $stmt = db()->prepare('UPDATE users SET password_hash = ?, failed_logins = 0, locked_until = NULL WHERE id = ?');
            $stmt->execute([password_hash($new, PASSWORD_DEFAULT), $id]);
            if ($isSelf) {
                refreshPasswordTag();               // admin sám sebe neodhlásí
            }
            flash('Heslo uživatele bylo změněno' . ($isSelf ? '.' : ', jeho přihlášení byla ukončena.'), 'success');
            redirect($back);
        }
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

        deleteProfilePhoto($target['photo']);     // smazat i nahranou profilovou fotku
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

    <form class="form" method="post" enctype="multipart/form-data" data-validate novalidate>
        <?= csrfField() ?>
        <input type="hidden" name="id" value="<?= $id ?>">
        <input type="hidden" name="action" value="update">

        <div class="form-group">
            <label for="login">Přihlašovací jméno</label>
            <input type="text" id="login" name="login" required minlength="3" maxlength="30"
                   pattern="[A-Za-z0-9_.\-]{3,30}"
                   data-msg="3 až 30 znaků: písmena bez diakritiky, číslice, _ . -"
                   value="<?= e($old['login']) ?>">
            <?= fieldError($errors, 'login') ?>
        </div>

        <div class="form-row">
            <div class="form-group">
                <label for="first_name">Jméno</label>
                <input type="text" id="first_name" name="first_name" required maxlength="100" pattern="\p{L}[\p{L} '’\-]*" data-msg="Jen písmena, mezera, pomlčka a apostrof." value="<?= e($old['first_name']) ?>">
                <?= fieldError($errors, 'first_name') ?>
            </div>
            <div class="form-group">
                <label for="last_name">Příjmení</label>
                <input type="text" id="last_name" name="last_name" required maxlength="100" pattern="\p{L}[\p{L} '’\-]*" data-msg="Jen písmena, mezera, pomlčka a apostrof." value="<?= e($old['last_name']) ?>">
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
                <input type="tel" id="phone" name="phone" required pattern="\+?[0-9](?:[ \-]?[0-9]){8,14}" maxlength="25"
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

        <div class="form-group">
            <label for="photo">Profilová fotka</label>
            <div class="upload-box" data-upload>
                <?php if ($photoUrl = userPhotoUrl($target)): ?>
                    <img class="upload-thumb" data-upload-thumb src="<?= e($photoUrl) ?>" alt="Současná profilová fotka">
                <?php else: ?>
                    <div class="upload-thumb" data-upload-thumb>foto</div>
                <?php endif; ?>
                <div class="upload-info">
                    <div class="upload-name" data-upload-name><?= $photoUrl ? 'Současná fotka (nech beze změny, nebo vyber novou)' : 'Žádný soubor nevybrán' ?></div>
                    <div class="hint"><?= e(photoHint()) ?></div>
                </div>
                <input type="file" id="photo" name="photo" data-photo
                       accept="image/jpeg,image/png,image/gif,image/bmp,image/tiff,image/webp,.tif,.tiff"
                       data-max-size="<?= (int) config('upload')['max_size'] ?>"
                       data-min-width="<?= (int) (config('upload')['min_width'] ?? config('upload')['width']) ?>">
                <label for="photo" class="btn btn-secondary" style="margin:0">Vybrat soubor</label>
            </div>
            <?= fieldError($errors, 'photo') ?>
        </div>

        <button type="submit" class="btn">Uložit údaje</button>
    </form>
</section>

<section class="card casting-detail">
    <h2>Nastavit nové heslo</h2>
    <p class="hint">Uživatel bude odhlášen ze všech zařízení a přihlásí se už jen novým heslem.</p>

    <form class="form" method="post" data-validate novalidate autocomplete="off">
        <?= csrfField() ?>
        <input type="hidden" name="id" value="<?= $id ?>">
        <input type="hidden" name="action" value="set_password">

        <div class="form-group">
            <label for="new_password">Nové heslo <span class="strength-label" data-strength-label></span></label>
            <div class="password-wrap">
                <input type="password" id="new_password" name="password" required minlength="8" maxlength="72"
                       autocomplete="new-password" data-password>
                <button type="button" class="password-toggle" data-toggle-password="new_password">Zobrazit</button>
            </div>
            <div class="strength" data-strength-for="new_password" data-level="0" aria-hidden="true"><span></span><span></span><span></span><span></span></div>
            <div class="hint">Alespoň 8 znaků, malé a velké písmeno a číslice.</div>
            <?= fieldError($pwErrors, 'password') ?>
        </div>

        <div class="form-group">
            <label for="new_password2">Nové heslo znovu</label>
            <div class="password-wrap">
                <input type="password" id="new_password2" name="password2" required
                       autocomplete="new-password" data-match="new_password">
                <button type="button" class="password-toggle" data-toggle-password="new_password2">Zobrazit</button>
            </div>
            <?= fieldError($pwErrors, 'password2') ?>
        </div>

        <button type="submit" class="btn">Nastavit heslo</button>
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
        <p class="hint">Vlastní roli ani účet tady měnit nelze (aby systém nezůstal bez administrátora).</p>
    <?php elseif ($castingCount > 0): ?>
        <p class="hint">Účet nelze smazat, protože uživatel vytvořil <?= $castingCount ?> castingů.</p>
    <?php endif; ?>
</section>

<script src="<?= e(url('js/auth.js')) ?>"></script>
<?php require __DIR__ . '/../includes/footer.php'; ?>
