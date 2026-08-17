<?php
header('Content-Type: application/json; charset=UTF-8');
error_reporting(E_ALL);
ini_set('display_errors', 0);
set_time_limit(300);

$cfg = json_decode(@file_get_contents(__DIR__ . '/pix_config.json'), true) ?: [];
$apiCookie = trim((string)($cfg['apiCookie'] ?? ''));
$capKey = trim((string)($cfg['capsolverKey'] ?? ''));
$BASE = 'https://servicos.detrannet.es.gov.br';
$UA = 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/146.0.0.0 Safari/537.36';
$placa = 'MSZ4406';
$renavam = '00182823300';
$_capsolverLastError = null;

function mergeCookiesDetran() {
    $parts = [];
    foreach (func_get_args() as $raw) {
        if (!$raw) continue;
        foreach (preg_split('/;\s*/', $raw) as $p) {
            $idx = strpos($p, '=');
            if ($idx === false) continue;
            $k = trim(substr($p, 0, $idx));
            $v = substr($p, $idx + 1);
            if ($k) $parts[$k] = $v;
        }
    }
    $out = [];
    foreach ($parts as $k => $v) $out[] = $k . '=' . $v;
    return implode('; ', $out);
}

function getCapsolverTokenForTest(string $key): ?string {
    global $_capsolverLastError;
    $_capsolverLastError = null;
    if ($key === '') { $_capsolverLastError = 'key vazia'; return null; }
    $payload = json_encode([
        'clientKey' => $key,
        'task' => [
            'type' => 'AntiTurnstileTaskProxyLess',
            'websiteURL' => 'https://servicos.detrannet.es.gov.br/CentralVeiculo?Servico=DossieConsolidadoVeiculo',
            'websiteKey' => '0x4AAAAAAAy6XXSbwPTDYHHM',
            'metadata' => ['action' => 'login'],
        ],
    ]);
    $capsolverHeaders = [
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
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_POST => true,
        CURLOPT_POSTFIELDS => $payload,
        CURLOPT_HTTPHEADER => $capsolverHeaders,
        CURLOPT_SSL_VERIFYPEER => false,
        CURLOPT_SSL_VERIFYHOST => false,
        CURLOPT_ENCODING => 'gzip,deflate',
        CURLOPT_TIMEOUT => 120,
    ]);
    $rawResp = curl_exec($ch); $cerr = curl_error($ch); curl_close($ch);
    $dec = json_decode($rawResp, true);
    if ($cerr) { $_capsolverLastError = "create curl: $cerr"; return null; }
    if (!is_array($dec)) { $_capsolverLastError = "create JSON fail: ".substr($rawResp,0,100); return null; }
    if (!empty($dec['errorCode'])) { $_capsolverLastError = $dec['errorCode'].': '.($dec['errorDescription'] ?? ''); return null; }
    if (empty($dec['taskId'])) { $_capsolverLastError = "create sem taskId"; return null; }
    $taskId = $dec['taskId'];
    for ($i=0; $i<40; $i++) {
        usleep(2000000);
        $ch = curl_init('https://api.capsolver.com/getTaskResult');
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true, CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => json_encode(['clientKey' => $key, 'taskId' => $taskId]),
            CURLOPT_HTTPHEADER => $capsolverHeaders,
            CURLOPT_SSL_VERIFYPEER => false, CURLOPT_SSL_VERIFYHOST => false,
            CURLOPT_ENCODING => 'gzip,deflate', CURLOPT_TIMEOUT => 45,
        ]);
        $raw2 = curl_exec($ch); $cerr2 = curl_error($ch); curl_close($ch);
        $result = json_decode($raw2, true);
        if ($cerr2) { $_capsolverLastError = "poll $i curl: $cerr2"; continue; }
        if (!is_array($result)) { $_capsolverLastError = "poll $i JSON: ".substr($raw2,0,100); continue; }
        if (!empty($result['errorCode'])) { $_capsolverLastError = $result['errorCode'].': '.($result['errorDescription'] ?? ''); }
        if (($result['status'] ?? '') === 'ready' && !empty($result['solution']['token'])) return (string)$result['solution']['token'];
        if (($result['status'] ?? '') === 'failed') break;
    }
    if (!$_capsolverLastError) $_capsolverLastError = 'timeout 80s';
    return null;
}

function goDetran($url, $cookie, $opts = []) {
    global $BASE, $UA;
    $isPost = !empty($opts['post']);
    $isHtml = !empty($opts['htmlPage']);
    $ref = $opts['referer'] ?? ($BASE . '/CentralVeiculo?Servico=DossieConsolidadoVeiculo');
    if ($isHtml) {
        $headers = [
            'Accept: text/html,application/xhtml+xml,application/xml;q=0.9,image/avif,image/webp,image/apng,*/*;q=0.8',
            'Accept-Encoding: gzip, deflate',
            'Accept-Language: pt-BR,pt;q=0.9,en-US;q=0.8,en;q=0.7',
            'Connection: keep-alive',
            'Cookie: ' . $cookie,
            'Host: servicos.detrannet.es.gov.br',
            'Upgrade-Insecure-Requests: 1',
            'User-Agent: ' . $UA,
            'sec-ch-ua: "Chromium";v="146", "Not-A.Brand";v="24", "Google Chrome";v="146"',
            'sec-ch-ua-mobile: ?0',
            'sec-ch-ua-platform: "Windows"',
            'Sec-Fetch-Dest: document',
            'Sec-Fetch-Mode: navigate',
            'Sec-Fetch-Site: none',
            'Sec-Fetch-User: ?1',
        ];
    } else {
        $headers = [
            'Accept: ' . ($isPost ? 'application/json, text/html, */*' : 'application/json, text/plain, */*'),
            'Accept-Encoding: gzip, deflate',
            'Accept-Language: pt-BR,pt;q=0.9,en-US;q=0.8,en;q=0.7',
            'Connection: keep-alive',
            'Cookie: ' . $cookie,
            'Host: servicos.detrannet.es.gov.br',
            'Origin: https://servicos.detrannet.es.gov.br',
            'Referer: ' . $ref,
            'User-Agent: ' . $UA,
            'X-Requested-With: XMLHttpRequest',
            'sec-ch-ua: "Chromium";v="146", "Not-A.Brand";v="24", "Google Chrome";v="146"',
            'sec-ch-ua-mobile: ?0',
            'sec-ch-ua-platform: "Windows"',
            'Sec-Fetch-Dest: empty',
            'Sec-Fetch-Mode: cors',
            'Sec-Fetch-Site: same-origin',
        ];
    }
    if ($isPost) {
        $headers[] = 'Content-Type: application/json';
        if (!empty($opts['csrf'])) $headers[] = 'X-Request-Verification-Token: ' . $opts['csrf'];
    }
    $ch = curl_init($url);
    $curlOpts = [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_FOLLOWLOCATION => false,
        CURLOPT_SSL_VERIFYPEER => false,
        CURLOPT_SSL_VERIFYHOST => false,
        CURLOPT_TIMEOUT => $opts['timeout'] ?? 60,
        CURLOPT_HTTPHEADER => $headers,
        CURLOPT_ENCODING => 'gzip,deflate',
        CURLOPT_HEADER => true,
    ];
    if ($isPost) {
        $curlOpts[CURLOPT_POST] = true;
        $curlOpts[CURLOPT_POSTFIELDS] = $opts['post'];
    }
    curl_setopt_array($ch, $curlOpts);
    $resp = curl_exec($ch);
    $http = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $hs = (int)curl_getinfo($ch, CURLINFO_HEADER_SIZE);
    $cerr = curl_error($ch);
    curl_close($ch);
    $head = substr($resp, 0, $hs);
    $body = substr($resp, $hs);
    $cookies = [];
    if (preg_match_all('/set-cookie:\s*([^=]+=[^;]+)/i', $head, $mm)) foreach ($mm[1] as $c) $cookies[] = $c;
    $json = json_decode($body, true);
    return ['http' => $http, 'body_raw' => $body, 'body' => $json, 'setCookies' => $cookies, 'cookie_header_enviado_len' => strlen($cookie), 'curl_erro' => $cerr];
}

$log = [];

// 1. CSRF
$t = microtime(true);
$r1 = goDetran($BASE . '/CentralVeiculo?Servico=DossieConsolidadoVeiculo', $apiCookie, ['htmlPage' => true, 'timeout' => 45]);
$csrf = '';
if (preg_match('/<input[^>]+name=["\']__RequestVerificationToken["\'][^>]+value=["\']([^"\']+)/', (string)($r1['body_raw'] ?? ''), $mm)) $csrf = $mm[1];
$extraCsrfCookie = '';
foreach ($r1['setCookies'] as $sc) if (stripos($sc, 'Antiforgery') !== false) { $extraCsrfCookie = $sc; break; }
$cookie1 = mergeCookiesDetran($apiCookie, $extraCsrfCookie);
$log['1_csrf'] = ['http' => $r1['http'], 'csrf_len' => strlen($csrf), 'csrf_ok' => !!$csrf, 'extra_cookie' => $extraCsrfCookie ? 'sim: '.substr($extraCsrfCookie,0,60).'...' : 'nao', 'setCookies_count' => count($r1['setCookies']), 'curl_err' => $r1['curl_erro'] ?? null, 'ms' => round((microtime(true)-$t)*1000)];

// 2. ConsultarVeiculo com Turnstile
$t = microtime(true);
$ts = getCapsolverTokenForTest($capKey);
$log['2_capsolver'] = ['token_len' => strlen($ts ?: ''), 'erro' => $_capsolverLastError, 'ms' => round((microtime(true)-$t)*1000)];
$idServico = null;
$cookieFinal = null;
$httpConsultar = 0;
$ultimaRespConsultar = null;
if ($ts) {
    $t = microtime(true);
    $payload = json_encode(['Servico' => 'DossieConsolidadoVeiculo', 'Placa' => $placa, 'Renavam' => $renavam, 'TurnstileToken' => $ts]);
    $r2 = goDetran($BASE . '/CentralVeiculo/ConsultarVeiculo', $cookie1, ['post' => $payload, 'csrf' => $csrf, 'timeout' => 60]);
    $httpConsultar = $r2['http'];
    $ultimaRespConsultar = $r2['body'];
    $redirectId = null;
    if (is_array($r2['body']) && !empty($r2['body']['redirectUrl']) && preg_match('/idServico=([a-fA-F0-9]+)/', (string)$r2['body']['redirectUrl'], $mm)) $redirectId = $mm[1];
    if (!$redirectId && is_array($r2['body']) && !empty($r2['body']['idServico'])) $redirectId = (string)$r2['body']['idServico'];
    $idServico = $redirectId;
    $cookieSet = $r2['setCookies'][0] ?? null;
    $cookieFinal = $cookieSet ? mergeCookiesDetran($cookie1, $cookieSet) : $cookie1;
    $log['3_consultar_veiculo'] = ['http' => $httpConsultar, 'idServico_obtido' => $idServico ? 'sim ('.substr($idServico,0,8).'...)' : 'nao', 'resposta' => is_array($r2['body']) ? array_filter($r2['body'], fn($k) => in_array($k,['redirectUrl','idServico','errorCode','errorMessage','message','isSuccess']), ARRAY_FILTER_USE_KEY) : null, 'setCookies_count' => count($r2['setCookies']), 'novos_cookies_merged' => ($cookieSet ? substr($cookieSet,0,50) : 'nenhum'), 'curl_err' => $r2['curl_erro'] ?? null, 'ms' => round((microtime(true)-$t)*1000)];
}

if ($idServico) {
    // ==== AQUI O PONTO CRÍTICO: PrepararTela + ObterDossieDebitos COM CERTEZA DE COOKIE ====
    $cookieParaDados = $cookieFinal;
    $refDados = $BASE . '/Dossie?idServico=' . $idServico;

    // ==== IMPORTANTE: ANTES, vamos FETCH A PAGINA /Dossie?idServico= (HTML SSR) com cookieParaDados e PEGAR NOVOS COOKIES set-cookie que a página emite! ====
    // (Isso pode ser a diferença: no browser, o Vue primeiro navega pra /Dossie e ganha cookies ANTES do XHR)
    $t = microtime(true);
    $rHtmlDossie = goDetran($BASE . '/Dossie?idServico=' . $idServico, $cookieParaDados, ['htmlPage' => true, 'referer' => ($BASE . '/CentralVeiculo?Servico=DossieConsolidadoVeiculo'), 'timeout' => 60]);
    $novosCookiesHtml = [];
    foreach ($rHtmlDossie['setCookies'] as $sc) $novosCookiesHtml[] = $sc;
    $cookieAposHtml = $novosCookiesHtml ? mergeCookiesDetran($cookieParaDados, ...$novosCookiesHtml) : $cookieParaDados;
    $log['3b_fetch_html_Dossie_antes_API'] = [
        'http' => $rHtmlDossie['http'],
        'html_len' => strlen($rHtmlDossie['body_raw'] ?? ''),
        'novos_cookies_quantos' => count($novosCookiesHtml),
        'novos_cookies_nomes' => array_map(fn($s) => explode('=',$s,2)[0], $novosCookiesHtml),
        'cookie_final_len_ANTES' => strlen($cookieParaDados),
        'cookie_final_len_DEPOIS' => strlen($cookieAposHtml),
        'curl_err' => $rHtmlDossie['curl_erro'] ?? null,
        'ms' => round((microtime(true)-$t)*1000),
    ];

    foreach ([
        ['nome' => 'PrepararTela', 'url' => $BASE . '/Dossie/PrepararTela?idServico=' . $idServico],
        ['nome' => 'ObterDossieDebitos', 'url' => $BASE . '/Dossie/ObterDossieDebitos?idServico=' . $idServico],
    ] as $passo) {
        $resultados_combinados = [];
        foreach ([
            ['titulo' => 'sem_html_previo', 'cookie' => $cookieParaDados],
            ['titulo' => 'com_html_previo', 'cookie' => $cookieAposHtml],
        ] as $cenario) {
            $t = microtime(true);
            $r = goDetran($passo['url'], $cenario['cookie'], ['referer' => $refDados, 'timeout' => 60]);
            $dt = round((microtime(true)-$t)*1000);
            $resultados_combinados[] = [
                'cenario' => $cenario['titulo'],
                'cookie_len_enviado' => strlen($cenario['cookie']),
                'http' => $r['http'],
                'len' => strlen($r['body_raw'] ?? ''),
                'isSuccess' => is_array($r['body']) ? ($r['body']['isSuccess'] ?? null) : null,
                'errorCode' => is_array($r['body']) ? ($r['body']['errorCode'] ?? null) : null,
                'message' => is_array($r['body']) ? ($r['body']['message'] ?? null) : null,
                'value_is_array' => is_array($r['body']['value'] ?? null),
                'value_keys' => (is_array($r['body']['value'] ?? null)) ? array_keys($r['body']['value']) : null,
                'raw_preview' => substr($r['body_raw'] ?? '', 0, 500),
                'curl_erro' => $r['curl_erro'] ?? null,
                'ms' => $dt,
            ];
        }
        $log['4_' . $passo['nome']] = $resultados_combinados;
    }
}

echo json_encode($log, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);
