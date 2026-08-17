<?php
header('Content-Type: application/json; charset=UTF-8');
error_reporting(E_ALL);
ini_set('display_errors', 0);
set_time_limit(180);

$cfg = json_decode(@file_get_contents('pix_config.json'), true) ?: [];
$capKey = $cfg['capsolverKey'] ?? '';

function callCapsolver($method, $payloadRaw, $timeout = 45) {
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
    $ch = curl_init('https://api.capsolver.com/' . $method);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_POST, true);
    curl_setopt($ch, CURLOPT_POSTFIELDS, $payloadRaw);
    curl_setopt($ch, CURLOPT_HTTPHEADER, $headers);
    curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);
    curl_setopt($ch, CURLOPT_SSL_VERIFYHOST, false);
    curl_setopt($ch, CURLOPT_ENCODING, 'gzip,deflate');
    curl_setopt($ch, CURLOPT_TIMEOUT, $timeout);
    $raw = curl_exec($ch);
    $cerr = curl_error($ch);
    curl_close($ch);
    return ['raw' => $raw, 'json' => json_decode($raw,true), 'curl_error' => $cerr];
}

function createAndPoll($capKey, $variantName, $websiteURL) {
    $t0 = microtime(true);
    $create = callCapsolver('createTask', json_encode([
        'clientKey' => $capKey,
        'task' => [
            'type' => 'AntiTurnstileTaskProxyLess',
            'websiteURL' => $websiteURL,
            'websiteKey' => '0x4AAAAAAAy6XXSbwPTDYHHM',
            'metadata' => ['action' => 'login'],
        ],
    ]), 120);
    $taskId = $create['json']['taskId'] ?? null;
    $logs = ['create_http' => $create];
    if (!$taskId) {
        return ['variant' => $variantName, 'taskId' => null, 'error' => 'no_taskid', 'logs' => $logs];
    }
    $getTaskResult = null;
    $status = '';
    $tentativas = 0;
    $tentativa_logs = [];
    $token = null;
    $lastErrorCode = null;
    $lastErrorDescription = null;
    for ($i=0; $i<40; $i++) {
        usleep(2000000);
        $tentativas++;
        $getTaskResult = callCapsolver('getTaskResult', json_encode([
            'clientKey' => $capKey,
            'taskId' => $taskId,
        ]), 45);
        $status = $getTaskResult['json']['status'] ?? $status;
        $lastErrorCode = $getTaskResult['json']['errorCode'] ?? $lastErrorCode;
        $lastErrorDescription = $getTaskResult['json']['errorDescription'] ?? $lastErrorDescription;
        $tentativa_logs[] = ['t' => $i+1, 'status' => $status, 'errCode' => $lastErrorCode];
        if ($status === 'ready') {
            $token = $getTaskResult['json']['solution']['token'] ?? null;
            break;
        }
        if ($status === 'failed' || $lastErrorCode) {
            break;
        }
    }
    $dtTotal = round((microtime(true)-$t0)*1000);
    return [
        'variant' => $variantName,
        'websiteURL' => $websiteURL,
        'taskId' => $taskId,
        'tentativas' => $tentativas,
        'total_ms' => $dtTotal,
        'status_final' => $status,
        'token_obtido_len' => strlen($token ?? ''),
        'token_primeiros_40_chars' => $token ? substr($token,0,40).'...' : null,
        'ultimo_erro_capsolver' => $lastErrorCode ? ['code' => $lastErrorCode, 'description' => $lastErrorDescription] : null,
        'tentativas_resumo' => array_slice($tentativa_logs, -3),
        'logs' => $logs,
        'ultimo_getTaskResult_json' => $getTaskResult['json'],
    ];
}

$r1 = createAndPoll($capKey, 'v1_raiz', 'https://servicos.detrannet.es.gov.br/');
$r2 = createAndPoll($capKey, 'v2_CentralVeiculo', 'https://servicos.detrannet.es.gov.br/CentralVeiculo?Servico=DossieConsolidadoVeiculo');
$r3 = createAndPoll($capKey, 'v3_somente_host', 'https://servicos.detrannet.es.gov.br');

echo json_encode([
    'resultados' => [$r1, $r2, $r3],
], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);
