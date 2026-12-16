<?php
/**
 * Pomocné funkce pro přihlášky na castingy (Ingrid).
 * Načti na stránce za init.php:  require_once __DIR__ . '/includes/applications.php';
 */

/** Stavy přihlášky: klíč v DB => popisek. */
function applicationStatuses(): array
{
    return [
        'pending'  => 'Čeká na vyřízení',
        'accepted' => 'Přijata',
        'rejected' => 'Zamítnuta',
    ];
}

/** HTML štítek stavu přihlášky (barvy .status-pending / -accepted / -rejected ve style.css). */
function applicationStatusBadge(string $status): string
{
    $labels = applicationStatuses();
    return '<span class="status status-' . e($status) . '">' . e($labels[$status] ?? $status) . '</span>';
}

/** Přihláška uživatele na casting, nebo null (kontrola zákazu opakované přihlášky). */
function findApplication(int $userId, int $castingId): ?array
{
    $stmt = db()->prepare('SELECT * FROM applications WHERE user_id = ? AND casting_id = ?');
    $stmt->execute([$userId, $castingId]);
    $row = $stmt->fetch();
    return $row ?: null;
}
