# Casting – informační systém pro správu castingů (BVWA2)

Webová aplikace v PHP + MySQL. Uživatelé se registrují, prohlížejí castingy,
podávají přihlášky a píší si interní zprávy. Administrátor spravuje uživatele a role.

**Tým:** Aidai Donbaeva (uživatelé a autentizace), Ingrid Tokareva (castingy, zprávy, administrace)


## Struktura

```
config/      config.example.php (vzor), config.php (lokální, není v Gitu)
includes/    init.php, db.php, functions.php, header.php, footer.php,
             crypto.php (šifrování), validation.php, photo.php, users.php,
             castings.php (stavy, validace a načtení castingů),
             applications.php (stavy přihlášek), messages.php (šifrované zprávy), admin_nav.php
css/         style.css (společný vzhled)
js/          main.js, auth.js (validace formulářů registrace/přihlášení/profilu)
database/    schema.sql, seed.php (admin + ukázkové castingy)
js/          main.js, auth.js (validace formulářů registrace/přihlášení/profilu)
database/    schema.sql, seed.php (admin + ukázkové castingy)
uploads/     profile_photos/ (nahrané fotky, PHP se tu nespouští)
admin/       administrátorské stránky
*.php        veřejné stránky v kořeni (index, login, register, castings, ...)
```

## Instalace (lokálně, XAMPP)

1. Zkopíruj `config/config.example.php` jako `config/config.php`, nastav `base_url` a údaje k DB.
2. Vygeneruj šifrovací klíč a vlož ho do `config.php` jako `encryption_key`:
   `php -r "echo base64_encode(random_bytes(32));"`
3. Importuj `database/schema.sql` (phpMyAdmin nebo `mysql -u root < database/schema.sql`).
4. Otevři web – **výchozí administrátor se vytvoří automaticky** při prvním požadavku, pokud v DB žádný admin není
   (`admin` / `Admin123!`, údaje jsou v `config.php` → `default_admin`).
5. Volitelně spusť `php database/seed.php` – vloží ukázkové castingy a ukázkového uživatele
   (`jana` / `Jana1234!`) s přihláškou a zprávou.
6. TIFF fotky se převádějí i bez rozšíření **imagick** (vlastní dekodér v `includes/tiff.php`:
   RGB, šedá, paleta; bez komprese, LZW, ZIP, PackBits). Když imagick na serveru je, použije se přednostně.

Každý člen týmu má vlastní DB a vlastní klíč. Po změně klíče jsou už uložená data nečitelná,
takže po jeho změně znovu importuj `schema.sql` a spusť `seed.php`.

## Nasazení na hosting (InfinityFree)

1. Na infinityfree.com založ účet a hosting (zdarma subdoména, např. `casting-bvwa2.infinityfreeapp.com`).
2. Control Panel → **MySQL Databases** → vytvoř databázi (např. `casting`). Opiš MySQL Host, DB Name, Username, Password.
3. **phpMyAdmin** → vlevo vyber svou databázi → **Import** → `database/schema_hosting.sql`
   (je to `schema.sql` bez `CREATE DATABASE` a `USE`, které na sdíleném hostingu nejdou).
4. V `config/config.php` vyplň údaje k DB, `base_url` nech `''` (web je v kořeni), `debug` = `false`.
5. Obsah projektu nahraj do složky **htdocs** (File Manager nebo FTP, např. FileZilla).
6. Otevři web – výchozí admin (`admin` / `Admin123!`) se vytvoří sám. Hned mu změň heslo.

`seed.php` jde spustit jen z příkazové řádky, na InfinityFree se proto nepoužívá; uživatele vytvoř registrací.
Složky `config/`, `database/` a `includes/` jsou pro přímý přístup z webu zakázané (`.htaccess`).

## Šifrování a bezpečnost (užitečné i pro zprávy)

- Osobní údaje (e-mail, jméno, příjmení, telefon, pohlaví, popis) a text přihlášky (`applications.message`) jsou v DB šifrované
  AES-256-GCM: `encryptText()` / `decryptText()` v `includes/crypto.php`.
  **Zprávy (`subject`, `body`) se ukládají stejně** – zašifruj před INSERT, dešifruj při čtení.
- Uživatele z DB čti přes `getUserById($id)` (vrací už rozšifrovaná data bez hashe hesla),
  jméno pro zobrazení: `userFullName($user)`. Aktuální uživatel: `currentUser()`.
- Unikátnost e-mailu hlídá sloupec `email_hash` (HMAC), proto se v SQL nedá hledat podle e-mailu
  přímo, použij `emailTaken()` / `findUserForLogin()`.
- Session: odhlášení po 20 min nečinnosti, nové ID při přihlášení a každých 5 min,
  odhlášení při změně prohlížeče (User-Agent), cookie `httponly`, `use_strict_mode`.
- Přihlášení: 5 špatných hesel po sobě = účet na 5 minut zablokován; stejná hláška pro
  neexistující účet i špatné heslo.

## Jak psát stránku

```php
<?php
require_once __DIR__ . '/includes/init.php';   // v admin/: '/../includes/init.php'
requireLogin();                                 // jen pro přihlášené (requireAdmin() pro admin)

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verifyCsrf();                               // každý POST formulář
    // ... zpracování, prepared statements ...
}

$pageTitle = 'Název stránky';
require __DIR__ . '/includes/header.php';
?>
<h1>Obsah</h1>
<form method="post"><?= csrfField() ?> ... </form>
<?php require __DIR__ . '/includes/footer.php'; ?>
```

## Pravidla týmu

- **SQL jen přes prepared statements** (`$pdo->prepare()` + `execute()`), nikdy skládání řetězců.
- **Každý výstup přes `e()`** (ochrana proti XSS).
- **Každý POST formulář** má `csrfField()` a na serveru `verifyCsrf()`.
- Hesla jen `password_hash()` / `password_verify()`.
- Role se kontroluje na serveru (`requireAdmin()`), nejen skrytím tlačítek.
- Názvy souborů a proměnných anglicky, komentáře česky, odsazení 4 mezery.
- Sdílené soubory (`functions.php`, `header.php`, `style.css`, `schema.sql`): změnu předem oznam druhé.

## Rozdělení souborů

| Aidai | Ingrid |
|---|---|
| `register.php`, `login.php`, `logout.php` | `castings.php`, `casting.php` |
| `profile.php`, `edit_profile.php` | `apply.php`, `my_applications.php` |
| zpracování fotek | `messages.php`, `message_send.php` |
| | `casting_edit.php` (nový / úprava castingu, jen admin) |
| | `admin/index.php`, `admin/users.php`, `admin/user_edit.php`, `admin/applications.php` |

## Git

- `main` je vždy funkční, nepushujeme do něj rozbitý kód.
- Každá funkce ve vlastní větvi: `feature/auth`, `feature/castings`, `feature/messages`, ...
- Před prací: `git pull`. Commity malé a s popisem (`Add registration form validation`).
- Hotovou větev sloučit přes Pull Request, druhá osoba se podívá.

## Známá omezení

- Zámek účtu po 5 špatných heslech je vázaný na účet, ne na IP adresu. Kdo zná login, může účet
  (i administrátora) na 5 minut zablokovat; odemknout ho pak může jiný administrátor, nebo to počká.
- Výchozí administrátor (`admin` / `Admin123!`) – na ostrém serveru nastav v `config.php` jiné heslo, nebo ho po prvním přihlášení změň.
- Profilová fotka musí mít šířku alespoň 800 px (užší se nepřijme), větší se zmenší na 800 px a uloží jako JPEG (kvalita 90).
- Fotky nejsou přístupné přímo ze složky `uploads/` (zakazuje to `uploads/profile_photos/.htaccess`, funguje na Apache),
  zobrazují se jen přihlášeným přes `user_photo.php`.
- Po změně hesla (vlastní nebo adminem) přestanou platit všechna dřívější přihlášení daného uživatele.
- Ukázkové castingy v `seed.php` mají data relativně k datu spuštění (14 a 21 dní dopředu).
- Systém neuzavírá castingy automaticky po uplynutí data konání, uzavírá je administrátor ručně.

## Zdroje

- PHP Manual: PDO, `password_hash`, `openssl_encrypt` (AES-256-GCM), GD, sessions – https://www.php.net/manual/
- OWASP Cheat Sheet Series: Password Storage, Session Management, CSRF Prevention, File Upload,
  Cryptographic Storage – https://cheatsheetseries.owasp.org/
- MDN Web Docs: HTML5 formulářové prvky, Constraint Validation API, `pattern` – https://developer.mozilla.org/
- TIFF Revision 6.0 Specification (Adobe, 1992) – struktura souboru, LZW, PackBits, prediktor; podle ní je napsaný
  dekodér `includes/tiff.php` – https://www.itu.int/itudoc/itu-t/com16/tiff-fx/docs/tiff6.pdf
- PNG Specification (W3C) – formát, do kterého dekodér TIFF ukládá obrázek pro GD – https://www.w3.org/TR/png/
- Písmo Inter (Google Fonts) – https://fonts.google.com/specimen/Inter
- Podklady a zadání předmětu BVWA2, Univerzita Pardubice
- Použité nástroje a pomoc: AI pro debug codu a design 
