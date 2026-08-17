<?php
header('Content-Type: application/json; charset=UTF-8');
error_reporting(E_ALL);
ini_set('display_errors', 0);
set_time_limit(120);

$cfg = json_decode(@file_get_contents(__DIR__ . '/pix_config.json'), true) ?: [];
$apiCookie = trim((string)($cfg['apiCookie'] ?? ''));
$BASE = 'https://servicos.detrannet.es.gov.br';
$UA = 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/146.0.0.0 Safari/537.36';
$idServico = 'b0058a9e68194b8285a8e3fdf3b00e7e';

function go($url, $cookie, $method = 'GET', $post = null, $extraHeaders = []) {
    $headers = array_merge([
        'Accept: */*',
        'Accept-Language: pt-BR,pt;q=0.9,en-US;q=0.8,en;q=0.7',
        'Connection: keep-alive',
        'Cookie: ' . $cookie,
        'Host: servicos.detrannet.es.gov.br',
        'User-Agent: ' . $GLOBALS['UA'],
        'X-Requested-With: XMLHttpRequest',
        'sec-ch-ua: "Chromium";v="146", "Not-A.Brand";v="24", "Google Chrome";v="146"',
        'sec-ch-ua-mobile: ?0',
        'sec-ch-ua-platform: "Windows"',
        'Sec-Fetch-Dest: empty',
        'Sec-Fetch-Mode: cors',
        'Sec-Fetch-Site: same-origin',
    ], $extraHeaders);
    $ch = curl_init($url);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_FOLLOWLOCATION, true);
    curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);
    curl_setopt($ch, CURLOPT_SSL_VERIFYHOST, false);
    curl_setopt($ch, CURLOPT_TIMEOUT, 60);
    curl_setopt($ch, CURLOPT_HTTPHEADER, $headers);
    curl_setopt($ch, CURLOPT_ENCODING, 'gzip,deflate');
    if ($method === 'POST') {
        curl_setopt($ch, CURLOPT_POST, true);
        curl_setopt($ch, CURLOPT_POSTFIELDS, $post);
    }
    $body = curl_exec($ch);
    $http = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $cerr = curl_error($ch);
    curl_close($ch);
    return ['http' => $http, 'body' => $body, 'len' => strlen($body), 'curl_erro' => $cerr];
}

$urlsParaTestar = [
    "{$BASE}/CentralVeiculo/ObterDadosConsolidadosVeiculo?idServico={$idServico}",
    "{$BASE}/CentralVeiculo/ObterDadosVeiculo?idServico={$idServico}",
    "{$BASE}/CentralVeiculo/DadosConsolidados?idServico={$idServico}",
    "{$BASE}/Dossie/ObterDados?idServico={$idServico}",
    "{$BASE}/Dossie/ObterDadosConsolidadosVeiculo?idServico={$idServico}",
    "{$BASE}/Dossie/Dados?idServico={$idServico}",
    "{$BASE}/CentralVeiculo/RetornoPortal?idServico={$idServico}",
    "{$BASE}/Dossie?idServico={$idServico}",
    "{$BASE}/api/CentralVeiculo/ObterDadosConsolidadosVeiculo?idServico={$idServico}",
];
$resultados = [];
foreach ($urlsParaTestar as $u) {
    $isHtmlPage = (strpos($u,'RetornoPortal')!==false || strpos($u,'/Dossie?')!==false);
    $h = $isHtmlPage ? ['Accept: text/html,application/xhtml+xml,application/xml;q=0.9,image/avif,image/webp,image/apng,*/*;q=0.8', 'Sec-Fetch-Dest: document', 'Sec-Fetch-Mode: navigate', 'Sec-Fetch-Site: none'] : ['Accept: application/json, text/plain, */*', 'Referer: ' . $BASE . '/Dossie?idServico=' . $idServico];
    $r = go($u, $apiCookie, 'GET', null, $h);
    $preview = substr($r['body'] ?? '', 0, 400);
    $temJson = json_decode($r['body'] ?? '', true) ? true : false;
    $chaves = [];
    if ($temJson) {
        $jd = json_decode($r['body'], true);
        if (is_array($jd)) $chaves = array_keys($jd);
    }
    $resultados[] = [
        'url' => $u,
        'http' => $r['http'],
        'len' => $r['len'],
        'is_valid_json' => $temJson,
        'keys_json' => $chaves,
        'tem_dadosVeiculo_str' => (bool)strpos(($r['body'] ?? ''), 'dadosVeiculo'),
        'tem_placa_str' => (bool)strpos(($r['body'] ?? ''), 'MSZ4406'),
        'tem_idServico_str' => (bool)strpos(($r['body'] ?? ''), $idServico),
        'curl_erro' => $r['curl_erro'] ?: null,
        'preview' => $preview,
    ];
}
echo json_encode($resultados, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);
