<?php
/**
 * Vydá profilovou fotku jen přihlášenému uživateli.
 * Složka uploads/profile_photos/ je pro přímý přístup z webu zakázaná (.htaccess),
 * takže fotku (osobní údaj dle GDPR) neuvidí nikdo, kdo zná jen její adresu.
 */
require_once __DIR__ . '/includes/init.php';

if (!isLoggedIn() || currentUser() === null) {
    http_response_code(403);
    exit;
}
session_write_close();      // session už nepotřebujeme, ať se neblokují souběžné požadavky

$name = (string) ($_GET['f'] ?? '');
// jen jména, která generuje processProfilePhoto() -> nejde se dostat k jinému souboru (../ apod.)
$path = preg_match('/^[a-f0-9]{32}\.jpg$/', $name) ? config('upload')['dir'] . $name : null;
if ($path === null || !is_file($path)) {
    http_response_code(404);
    exit;
}

header('Content-Type: image/jpeg');
header('Content-Length: ' . filesize($path));
header('Cache-Control: private, max-age=3600');   // jen do prohlížeče, ne do sdílených cache
header('X-Content-Type-Options: nosniff');
readfile($path);
