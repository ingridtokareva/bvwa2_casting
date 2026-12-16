<?php
/**
 * Testovací data (jen pro vývoj). Spuštění z příkazové řádky, až PO importu schema.sql:
 *
 *     php database/seed.php
 *
 * Vloží ukázkové castingy, uživatele, přihlášku a zprávu. NENÍ potřeba pro výchozího
 * administrátora – ten se vytvoří automaticky při prvním otevření webu (init.php),
 * údaje jsou v config/config.php -> 'default_admin' (výchozí admin / Admin123!).
 * Na ostrém serveru změň heslo admina!
 */
if (PHP_SAPI !== 'cli') {
    exit('Tento skript se spouští jen z příkazové řádky.');
}

require_once __DIR__ . '/../includes/init.php';

// --- výchozí administrátor ---
// vytvoří ho už init.php (ensureDefaultAdmin, údaje z config.php -> 'default_admin'), tady jen zjistíme jeho ID
$adminId = (int) db()->query("SELECT id FROM users WHERE role = 'admin' ORDER BY id LIMIT 1")->fetchColumn();
if ($adminId === 0) {
    exit("Admin neexistuje – zkontroluj, že je importovaný database/schema.sql.\n");
}
echo "Výchozí admin má id $adminId.\n";

// --- ukázkové castingy (jen když tabulka je prázdná) ---
if ((int) db()->query('SELECT COUNT(*) FROM castings')->fetchColumn() === 0) {
    $ins = db()->prepare(
        'INSERT INTO castings (title, description, location, casting_date, status, created_by) VALUES (?, ?, ?, ?, ?, ?)'
    );
    // data jsou relativně k dnešku, aby ukázkové otevřené castingy byly vždy v budoucnu
    $inDays = fn(int $d, string $time): string => date('Y-m-d', strtotime(($d >= 0 ? "+" : "") . "$d days")) . " $time";
    $rows = [
        ['Reklama na kávu', 'Hledáme tváře do televizní reklamy. Věk 25-40 let.', 'Praha', $inDays(14, '10:00:00'), 'open'],
        ['Studentský film "Návrat"', 'Casting do krátkého studentského filmu, hlavní i vedlejší role.', 'Pardubice', $inDays(21, '14:00:00'), 'open'],
        ['Divadelní hra - podzim', 'Amatérské divadlo hledá herce do nové inscenace.', 'Brno', $inDays(-30, '18:00:00'), 'closed'],
    ];

    foreach ($rows as $r) {
        $ins->execute([...$r, $adminId]);
    }
    echo "Vloženy ukázkové castingy.\n";
}

// --- ukázkový uživatel, přihláška a zpráva (pro zkoušení přihlášek, zpráv a administrace) ---
require_once __DIR__ . '/../includes/messages.php';

if (!loginTaken('jana')) {
    $janaId = createUser([
        'login'      => 'jana',
        'email'      => 'jana@casting.local',
        'password'   => 'Jana1234!',
        'first_name' => 'Jana',
        'last_name'  => 'Nováková',
        'phone'      => '+420111222333',
        'gender'     => 'female',
        'role'       => 'user',
    ]);
    echo "Vytvořen ukázkový uživatel jana (heslo Jana1234!).\n";

    $castingId = (int) db()->query("SELECT id FROM castings WHERE status = 'open' ORDER BY id LIMIT 1")->fetchColumn();
    if ($castingId > 0) {
        $stmt = db()->prepare('INSERT INTO applications (user_id, casting_id, message) VALUES (?, ?, ?)');
        $stmt->execute([$janaId, $castingId, encryptText('Dobrý den, mám zkušenosti s komerčním natáčením a ráda bych se zúčastnila.')]);   // zpráva je šifrovaná
        echo "Vložena ukázková přihláška.\n";
    }

    sendMessage($adminId, $janaId, 'Vítej v systému', 'Ahoj Jano, vítej v castingovém systému. Kdyby cokoliv, napiš mi.');
    echo "Vložena ukázková zpráva.\n";
}
