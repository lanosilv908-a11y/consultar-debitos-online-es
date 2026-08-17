<?php
header('Content-Type: application/json; charset=UTF-8');
error_reporting(E_ALL);
ini_set('display_errors', 0);
set_time_limit(130);

$cfg = json_decode(@file_get_contents('pix_config.json'), true) ?: [];
$capKey = $cfg['capsolverKey'] ?? '';

function dumpCapsolverCall($key, $variantName, $callFn) {
    $t0 = microtime(true);
    try {
        $r = $callFn($key);
        $dt = round((microtime(true)-$t0)*1000);
        return [
            'variant' => $variantName,
            'dt_ms' => $dt,
            'result' => is_array($r) ? $r : ['raw' => substr(print_r($r,true),0,500)],
        ];
    } catch (\Throwable $e) {
        return ['variant' => $variantName, 'erro_excecao' => $e->getMessage()];
    }
}

$variants = [];

// Variant 1: identica ao que tinha ANTES no api.php (só Content-Type header)
$variants[] = dumpCapsolverCall($capKey, 'old_simple', function($key) {
    $payload = json_encode([
        'clientKey' => $key,
        'task' => [
            'type' => 'AntiTurnstileTaskProxyLess',
            'websiteURL' => 'https://servicos.detrannet.es.gov.br/',
            'websiteKey' => '0x4AAAAAAAy6XXSbwPTDYHHM',
            'metadata' => ['action' => 'login'],
        ],
    ]);
    $ch = curl_init('https://api.capsolver.com/createTask');
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_POSTFIELDS, $payload);
    curl_setopt($ch, CURLOPT_HTTPHEADER, ['Content-Type: application/json']);
    curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);
    curl_setopt($ch, CURLOPT_TIMEOUT, 120);
    $rawResp = curl_exec($ch);
    $curlErr = curl_error($ch);
    curl_close($ch);
    $resp = json_decode($rawResp, true);
    return ['http_curl_used' => true, 'curl_error' => $curlErr ?: null, 'resposta_raw_json' => $resp, 'resposta_bruta_len' => strlen($rawResp)];
});

// Variant 2: idêntica ao _teste_fluxo_detran.php (que funcionou)
$variants[] = dumpCapsolverCall($capKey, 'teste_fluxo_headers_completos_gzip_deflate', function($key) {
    $payload = json_encode([
        'clientKey' => $key,
        'task' => [
            'type' => 'AntiTurnstileTaskProxyLess',
            'websiteURL' => 'https://servicos.detrannet.es.gov.br/',
            'websiteKey' => '0x4AAAAAAAy6XXSbwPTDYHHM',
            'metadata' => ['action' => 'login'],
        ],
    ]);
    $headers = [
        'Accept: application/json, */*',
        'Accept-Encoding: gzip, deflate',
        'Accept-Language: pt-BR,pt;q=0.9,en-US;q=0.8,en;q=0.7',
        'Connection: keep-alive',
        'Content-Type: application/json',
        'Host: api.capsolver.com',
        'Origin: https://api.capsolver.com',
        'User-Agent: Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/146.0.0.0 Safari/537.36',
    ];
    $ch = curl_init('https://api.capsolver.com/createTask');
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_POST, true);
    curl_setopt($ch, CURLOPT_POSTFIELDS, $payload);
    curl_setopt($ch, CURLOPT_HTTPHEADER, $headers);
    curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);
    curl_setopt($ch, CURLOPT_SSL_VERIFYHOST, false);
    curl_setopt($ch, CURLOPT_ENCODING, 'gzip,deflate');
    curl_setopt($ch, CURLOPT_TIMEOUT, 120);
    $rawResp = curl_exec($ch);
    $curlErr = curl_error($ch);
    curl_close($ch);
    $resp = json_decode($rawResp, true);
    return ['http_curl_used' => true, 'curl_error' => $curlErr ?: null, 'resposta_raw_json' => $resp, 'resposta_bruta_len' => strlen($rawResp)];
});

// Variant 3: igual variant 2 mas websiteURL = página exata CentralVeiculo?Servico=DossieConsolidadoVeiculo
$variants[] = dumpCapsolverCall($capKey, 'websiteURL_exato_CentralVeiculo', function($key) {
    $payload = json_encode([
        'clientKey' => $key,
        'task' => [
            'type' => 'AntiTurnstileTaskProxyLess',
            'websiteURL' => 'https://servicos.detrannet.es.gov.br/CentralVeiculo?Servico=DossieConsolidadoVeiculo',
            'websiteKey' => '0x4AAAAAAAy6XXSbwPTDYHHM',
            'metadata' => ['action' => 'login'],
        ],
    ]);
    $headers = [
        'Accept: application/json, */*',
        'Accept-Encoding: gzip, deflate',
        'Accept-Language: pt-BR,pt;q=0.9,en-US;q=0.8,en;q=0.7',
        'Connection: keep-alive',
        'Content-Type: application/json',
        'Host: api.capsolver.com',
        'Origin: https://api.capsolver.com',
        'User-Agent: Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/146.0.0.0 Safari/537.36',
    ];
    $ch = curl_init('https://api.capsolver.com/createTask');
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_POST, true);
    curl_setopt($ch, CURLOPT_POSTFIELDS, $payload);
    curl_setopt($ch, CURLOPT_HTTPHEADER, $headers);
    curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);
    curl_setopt($ch, CURLOPT_SSL_VERIFYHOST, false);
    curl_setopt($ch, CURLOPT_ENCODING, 'gzip,deflate');
    curl_setopt($ch, CURLOPT_TIMEOUT, 120);
    $rawResp = curl_exec($ch);
    $curlErr = curl_error($ch);
    curl_close($ch);
    $resp = json_decode($rawResp, true);
    return ['http_curl_used' => true, 'curl_error' => $curlErr ?: null, 'resposta_raw_json' => $resp, 'resposta_bruta_len' => strlen($rawResp)];
});

echo json_encode(['variants' => $variants, 'capsolver_key_prefixo' => substr($capKey,0,10).'...'], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);
