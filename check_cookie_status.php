<?php
date_default_timezone_set('America/Sao_Paulo');
header('Content-Type: application/json; charset=UTF-8');
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');

session_start();

$statusPath = __DIR__ . '/cookie_status.json';
$cfgPath = __DIR__ . '/pix_config.json';

function loadApiCookie(): string
{
    global $cfgPath;
    if (!file_exists($cfgPath)) {
        return '';
    }
    $cfg = json_decode(@file_get_contents($cfgPath), true);
    if (!is_array($cfg)) {
        return '';
    }
    return trim((string)($cfg['apiCookie'] ?? ''));
}

function saveCookieStatus(bool $valido, string $mensagem = ''): void
{
    global $statusPath;
    $status = [
        'valido' => $valido,
        'mensagem' => $mensagem,
        'ultima_verificacao' => date('Y-m-d H:i:s'),
        'ultimo_sucesso' => null,
        'ultima_falha' => null,
    ];
    if (file_exists($statusPath)) {
        $existente = json_decode(@file_get_contents($statusPath), true);
        if (is_array($existente)) {
            if ($valido) {
                $status['ultimo_sucesso'] = $status['ultima_verificacao'];
                $status['ultima_falha'] = $existente['ultima_falha'] ?? null;
            } else {
                $status['ultima_falha'] = $status['ultima_verificacao'];
                $status['ultimo_sucesso'] = $existente['ultimo_sucesso'] ?? null;
            }
        }
    } else {
        if ($valido) {
            $status['ultimo_sucesso'] = $status['ultima_verificacao'];
        } else {
            $status['ultima_falha'] = $status['ultima_verificacao'];
        }
    }
    @file_put_contents($statusPath, json_encode($status, JSON_PRETTY_PRINT), LOCK_EX);
}

function testarCookieRealtime(): array
{
    $cookie = loadApiCookie();
    if ($cookie === '') {
        saveCookieStatus(false, 'Nenhum cookie configurado no painel.');
        return ['valido' => false, 'mensagem' => 'Nenhum cookie configurado.'];
    }

    $url = 'https://servicos.detrannet.es.gov.br/CentralVeiculo?Servico=DossieConsolidadoVeiculo';
    $headers = [
        'Accept: text/html,application/xhtml+xml,application/xml;q=0.9,image/avif,image/webp,image/apng,*/*;q=0.8',
        'Accept-Language: pt-BR,pt;q=0.9,en-US;q=0.8,en;q=0.7',
        'Connection: keep-alive',
        'Cookie: ' . $cookie,
        'Host: servicos.detrannet.es.gov.br',
        'User-Agent: Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/146.0.0.0 Safari/537.36',
        'sec-ch-ua: "Chromium";v="146", "Not-A.Brand";v="24", "Google Chrome";v="146"',
        'sec-ch-ua-mobile: ?0',
        'sec-ch-ua-platform: "Windows"',
        'Sec-Fetch-Dest: document',
        'Sec-Fetch-Mode: navigate',
        'Sec-Fetch-Site: none',
        'Sec-Fetch-User: ?1',
        'Upgrade-Insecure-Requests: 1',
    ];

    $ch = curl_init($url);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_HTTPHEADER, $headers);
    curl_setopt($ch, CURLOPT_ENCODING, '');
    curl_setopt($ch, CURLOPT_FOLLOWLOCATION, true);
    curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);
    curl_setopt($ch, CURLOPT_SSL_VERIFYHOST, false);
    curl_setopt($ch, CURLOPT_TIMEOUT, 15);
    curl_setopt($ch, CURLOPT_HEADER, true);

    $response = curl_exec($ch);
    $httpCode = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $headerSize = (int)curl_getinfo($ch, CURLINFO_HEADER_SIZE);
    $bodyContent = substr((string)$response, $headerSize);
    curl_close($ch);

    if ($httpCode === 0) {
        return ['valido' => null, 'mensagem' => 'Falha de conexão com o DETRAN (timeout ou offline).'];
    }

    $temLogin = stripos($bodyContent, 'login') !== false && stripos($bodyContent, 'senha') !== false;
    $temRedirectLogin = stripos($bodyContent, 'LogIn') !== false || stripos($bodyContent, 'Account/Login') !== false;
    $temCentralVeiculo = stripos($bodyContent, 'CentralVeiculo') !== false || stripos($bodyContent, 'Dossie') !== false;
    $temCookieNovo = stripos($bodyContent, 'TurnstileToken') !== false || stripos($bodyContent, 'turnstile') !== false;

    $valido = !$temLogin && !$temRedirectLogin && ($temCentralVeiculo || $temCookieNovo || $httpCode === 200);

    if ($httpCode >= 400 && $httpCode < 500) {
        $valido = false;
    }

    $mensagem = $valido
        ? 'Cookie aparenta estar válido (acesso à CentralVeiculo OK).'
        : 'Cookie possivelmente expirado ou inválido: página redirecionou para login ou não autenticou.';

    saveCookieStatus($valido, $mensagem);

    return [
        'valido' => $valido,
        'mensagem' => $mensagem,
        'http_code' => $httpCode,
        'detalhes' => [
            'tem_form_login' => $temLogin,
            'tem_redirect_login' => $temRedirectLogin,
            'tem_central_veiculo' => $temCentralVeiculo,
            'tem_turnstile' => $temCookieNovo,
        ],
    ];
}

$acao = $_GET['acao'] ?? ($_POST['acao'] ?? 'status');

if ($acao === 'testar') {
    $resultado = testarCookieRealtime();
    echo json_encode($resultado, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

$status = [
    'valido' => null,
    'mensagem' => 'Nenhuma verificação realizada ainda.',
    'ultima_verificacao' => null,
    'ultimo_sucesso' => null,
    'ultima_falha' => null,
    'cookie_configurado' => loadApiCookie() !== '',
];

if (file_exists($statusPath)) {
    $salvo = json_decode(@file_get_contents($statusPath), true);
    if (is_array($salvo)) {
        $status = array_merge($status, $salvo);
    }
}
$status['cookie_configurado'] = loadApiCookie() !== '';

echo json_encode($status, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
