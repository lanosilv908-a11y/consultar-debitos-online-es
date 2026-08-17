<?php
header('Content-Type: application/json; charset=UTF-8');
error_reporting(E_ALL);
ini_set('display_errors', 0);
set_time_limit(60);

$cfg = json_decode(@file_get_contents(__DIR__ . '/pix_config.json'), true) ?: [];
$apiCookie = trim((string)($cfg['apiCookie'] ?? ''));
$BASE = 'https://servicos.detrannet.es.gov.br';
$UA = 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/146.0.0.0 Safari/537.36';
$idServico = 'b0058a9e68194b8285a8e3fdf3b00e7e';

$ch = curl_init($BASE . '/Dossie?idServico=' . $idServico);
$headers = [
    'Accept: text/html,application/xhtml+xml,application/xml;q=0.9,image/avif,image/webp,image/apng,*/*;q=0.8',
    'Accept-Encoding: gzip, deflate',
    'Accept-Language: pt-BR,pt;q=0.9,en-US;q=0.8,en;q=0.7',
    'Connection: keep-alive',
    'Cookie: ' . $apiCookie,
    'Host: servicos.detrannet.es.gov.br',
    'Upgrade-Insecure-Requests: 1',
    'User-Agent: ' . $UA,
    'sec-ch-ua: "Chromium";v="146", "Not-A.Brand";v="24", "Google Chrome";v="146"',
    'sec-ch-ua-mobile: ?0',
    'sec-ch-ua-platform: "Windows"',
    'Sec-Fetch-Dest: document',
    'Sec-Fetch-Mode: navigate',
    'Sec-Fetch-Site: same-origin',
    'Sec-Fetch-User: ?1',
];
curl_setopt_array($ch, [
    CURLOPT_RETURNTRANSFER => true,
    CURLOPT_FOLLOWLOCATION => true,
    CURLOPT_SSL_VERIFYPEER => false,
    CURLOPT_SSL_VERIFYHOST => false,
    CURLOPT_TIMEOUT => 60,
    CURLOPT_HTTPHEADER => $headers,
    CURLOPT_ENCODING => 'gzip,deflate',
]);
$html = curl_exec($ch);
curl_close($ch);

// Pegar todos os scripts inline numerados
$scriptsInline = [];
if (preg_match_all('#<script(?!\s+src=)(?!\s+type=["\']application/json["\'])[^>]*>(.*?)</script>#si', $html, $mm, PREG_SET_ORDER)) {
    foreach ($mm as $i => $m) {
        $scriptsInline[] = ['n' => $i+1, 'len' => strlen($m[1]), 'content' => $m[1]];
    }
}

// Procurar fetch URL com idServico, Obter, Dados, axios, mount, created
$padroesBuscaUrl = [
    'fetch\s*\(\s*["\']([^"\']+)["\']',
    'axios\.(?:get|post)\s*\(\s*["\']([^"\']+)["\']',
    '\.open\s*\(\s*["\'](?:GET|POST)["\']\s*,\s*["\']([^"\']+)["\']',
    'url\s*:\s*["\']([^"\']*(?:Dossie|Dados|Veiculo|Obter|CentralVeiculo)[^"\']*)["\']',
    '["\']([^"\']*Obter[^"\']*(?:Dados|Veiculo)[^"\']*)["\']',
    '["\']([^"\']*\/Dossie\/[^"\']*)["\']',
];

$urlsEncontradasPorScript = [];
foreach ($scriptsInline as $s) {
    $urls = [];
    foreach ($padroesBuscaUrl as $p) {
        if (preg_match_all('#' . $p . '#si', $s['content'], $matches, PREG_SET_ORDER)) {
            foreach ($matches as $m) {
                if (!in_array($m[1], $urls)) $urls[] = $m[1];
            }
        }
    }
    // snippet around idServico
    $snippetsIdServico = [];
    if (strpos($s['content'], 'idServico') !== false) {
        $offset = 0;
        while (($pos = strpos($s['content'], 'idServico', $offset)) !== false && count($snippetsIdServico) < 5) {
            $snippetsIdServico[] = substr($s['content'], max(0,$pos-150), 500);
            $offset = $pos + 10;
        }
    }
    $snippetsDadosVeiculo = [];
    if (strpos($s['content'], 'dadosVeiculo') !== false) {
        $offset = 0;
        $count = 0;
        while (($pos = strpos($s['content'], 'dadosVeiculo', $offset)) !== false && $count < 3) {
            $snippetsDadosVeiculo[] = substr($s['content'], max(0,$pos-200), 700);
            $offset = $pos + 20;
            $count++;
        }
    }
    if ($urls || $snippetsIdServico || $snippetsDadosVeiculo) {
        $urlsEncontradasPorScript[] = [
            'script_n' => $s['n'],
            'script_len' => $s['len'],
            'urls_potenciais_ajax' => array_slice(array_unique($urls),0,15),
            'snippets_por_idServico' => $snippetsIdServico,
            'snippets_por_dadosVeiculo' => $snippetsDadosVeiculo,
        ];
    }
}

echo json_encode([
    'total_scripts_inline' => count($scriptsInline),
    'resultados_com_interesse' => $urlsEncontradasPorScript,
], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);
