<?php
/** Podmenu administrace. Použití: echo adminNav('users.php');  */
function adminNav(string $current): string
{
    $items = [
        'index.php'        => ['Přehled', url('admin/index.php')],
        'users.php'        => ['Uživatelé', url('admin/users.php')],
        'applications.php' => ['Přihlášky', url('admin/applications.php')],
        'castings'         => ['Castingy', url('castings.php')],
    ];

    $html = '<nav class="filter-tabs" aria-label="Administrace">';
    foreach ($items as $key => [$label, $href]) {
        $aria = $key === $current ? ' aria-current="page"' : '';
        $html .= '<a href="' . e($href) . '"' . $aria . '>' . e($label) . '</a>';
    }
    return $html . '</nav>';
}
