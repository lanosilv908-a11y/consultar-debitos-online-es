<?php
$slug = $_GET['slug'] ?? '';
$page = $_GET['page'] ?? 'index.php';

if (!preg_match('/^[a-zA-Z0-9]{4,12}$/', $slug)) {
    http_response_code(404);
    exit('Página não encontrada');
}

$allowedPages = ['index.php', 'debitos.php'];
if (!in_array($page, $allowedPages)) {
    $page = 'index.php';
}

define('VIRTUAL_SLUG', $slug);
define('VIRTUAL_BASE', '/' . basename(__DIR__) . '/' . $slug . '/');
define('ROOT_BASE', '/' . basename(__DIR__) . '/');

chdir(__DIR__);

ob_start();
require $page;
$output = ob_get_clean();

$baseHref = htmlspecialchars(ROOT_BASE);
$baseTag = "<base href=\"{$baseHref}\">";

$output = preg_replace(
    '/<head\b([^>]*)>/i',
    '<head$1>' . "\n    " . $baseTag . "\n    <script>window.__VIRTUAL_SLUG__ = " . json_encode($slug) . "; window.__VIRTUAL_BASE__ = " . json_encode(VIRTUAL_BASE) . "; window.__ROOT_BASE__ = " . json_encode(ROOT_BASE) . ";</script>",
    $output,
    1
);

echo $output;
