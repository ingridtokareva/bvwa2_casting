<?php
/**
 * Pomocné funkce pro interní zprávy (Ingrid).
 * Předmět i text zprávy jsou v DB šifrované (encryptText / decryptText).
 * Načti na stránce za init.php:  require_once __DIR__ . '/includes/messages.php';
 */

/** Uloží zprávu (zašifrovaně). Vrací ID zprávy. */
function sendMessage(int $fromId, int $toId, ?string $subject, string $body): int
{
    $stmt = db()->prepare('INSERT INTO messages (sender_id, receiver_id, subject, body) VALUES (?, ?, ?, ?)');
    $stmt->execute([
        $fromId,
        $toId,
        ($subject !== null && $subject !== '') ? encryptText($subject) : null,
        encryptText($body),
    ]);
    return (int) db()->lastInsertId();
}

/** Rozšifruje předmět a text řádku z tabulky messages. */
function decryptMessage(array $row): array
{
    $row['subject'] = decryptText($row['subject'] ?? null) ?? '';
    $row['body']    = decryptText($row['body'] ?? null) ?? '[zprávu se nepodařilo rozšifrovat]';
    return $row;
}

/**
 * Seznam konverzací uživatele: poslední zpráva s každým protějškem + počet nepřečtených.
 * Vrací pole: ['partner' => user, 'last' => zpráva, 'unread' => int, 'mine' => bool]
 */
function getConversations(int $userId): array
{
    // poslední zpráva z každé dvojice (menší ID, větší ID) účastníků
    $stmt = db()->prepare(
        'SELECT * FROM messages
         WHERE id IN (
             SELECT MAX(id) FROM messages
             WHERE sender_id = ? OR receiver_id = ?
             GROUP BY LEAST(sender_id, receiver_id), GREATEST(sender_id, receiver_id)
         )
         ORDER BY id DESC'
    );
    $stmt->execute([$userId, $userId]);
    $rows = $stmt->fetchAll();

    $stmt = db()->prepare(
        'SELECT sender_id, COUNT(*) AS cnt FROM messages
         WHERE receiver_id = ? AND is_read = 0 GROUP BY sender_id'
    );
    $stmt->execute([$userId]);
    $unreadBy = [];
    foreach ($stmt->fetchAll() as $r) {
        $unreadBy[(int) $r['sender_id']] = (int) $r['cnt'];
    }

    $result = [];
    foreach ($rows as $row) {
        $mine      = (int) $row['sender_id'] === $userId;
        $partnerId = (int) ($mine ? $row['receiver_id'] : $row['sender_id']);
        $partner   = getUserById($partnerId);
        if ($partner === null) {
            continue;
        }
        $result[] = [
            'partner' => $partner,
            'last'    => decryptMessage($row),
            'unread'  => $unreadBy[$partnerId] ?? 0,
            'mine'    => $mine,
        ];
    }
    return $result;
}

/** Posledních $limit zpráv mezi dvěma uživateli, od nejstarší (jen jejich vlastní konverzace). */
function getThread(int $userId, int $partnerId, int $limit = 200): array
{
    $stmt = db()->prepare(
        'SELECT * FROM (
             SELECT * FROM messages
             WHERE (sender_id = ? AND receiver_id = ?) OR (sender_id = ? AND receiver_id = ?)
             ORDER BY id DESC
             LIMIT ' . (int) $limit . '
         ) t
         ORDER BY id ASC'
    );
    $stmt->execute([$userId, $partnerId, $partnerId, $userId]);
    return array_map('decryptMessage', $stmt->fetchAll());
}

/** Označí zprávy od protějšku jako přečtené (jen ty adresované přihlášenému uživateli). */
function markThreadRead(int $userId, int $partnerId): void
{
    $stmt = db()->prepare('UPDATE messages SET is_read = 1 WHERE receiver_id = ? AND sender_id = ? AND is_read = 0');
    $stmt->execute([$userId, $partnerId]);
}

/**
 * Zprávy ve složce: 'inbox' = přijaté, 'sent' = odeslané (nejnovější první, rozšifrované).
 */
function getFolderMessages(int $userId, string $folder, int $limit = 200): array
{
    $column = $folder === 'sent' ? 'sender_id' : 'receiver_id';   // pevný seznam, žádný vstup od uživatele
    $stmt = db()->prepare("SELECT * FROM messages WHERE $column = ? ORDER BY id DESC LIMIT " . (int) $limit);
    $stmt->execute([$userId]);
    return array_map('decryptMessage', $stmt->fetchAll());
}

/** Možní příjemci: všichni ostatní uživatelé jako [id => "Jméno Příjmení (login)"], seřazení podle jména. */
function messageRecipients(int $exceptId): array
{
    $stmt = db()->prepare('SELECT * FROM users WHERE id <> ?');
    $stmt->execute([$exceptId]);

    $list = [];
    foreach ($stmt->fetchAll() as $row) {
        $u    = decryptUser($row);
        $name = userFullName($u);
        $list[$u['id']] = ($name !== '' ? $name : $u['login']) . ' (' . $u['login'] . ')';
    }
    uasort($list, fn(string $a, string $b): int => strcmp(mb_strtolower($a), mb_strtolower($b)));
    return $list;
}

/** Datum a čas zprávy pro zobrazení. */
function formatMessageTime(string $dateTime): string
{
    return date('j. n. Y, H:i', strtotime($dateTime));
}
