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
    'Referer: ' . $BASE . '/CentralVeiculo?Servico=DossieConsolidadoVeiculo',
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
$http = curl_getinfo($ch, CURLINFO_HTTP_CODE);
curl_close($ch);

$dadosEncontrados = [];

// Padrão 1: window.VAR = {...JSON...};
$padroes = [
    'window\.dadosVeiculo\s*=\s*(\{.*?\});',
    'window\.dados\s*=\s*(\{.*?\});',
    'window\.veiculo\s*=\s*(\{.*?\});',
    'dadosVeiculo["\']?\s*:\s*(\{.*?\})\s*,',
    '["\']dadosVeiculo["\']\s*:\s*(\{.*?\})\s*,',
    'model\s*=\s*(\{.*?\})\s*;',
    'initialData\s*=\s*(\{.*?\})\s*;',
    '__INITIAL_STATE__\s*=\s*(\{.*?\})\s*;',
];
foreach ($padroes as $p) {
    if (preg_match_all('#' . $p . '#si', $html, $mm, PREG_SET_ORDER)) {
        foreach ($mm as $i => $m) {
            $json = trim($m[1]);
            $dec = json_decode($json, true);
            $dadosEncontrados[] = [
                'padrao' => $p,
                'ocorrencia' => $i+1,
                'json_len' => strlen($json),
                'decode_ok' => is_array($dec),
                'chaves' => is_array($dec) ? array_keys($dec) : null,
                'preview_chars' => substr($json,0,250),
            ];
        }
    }
}

// Padrão 2: script JSON-LD ou tag <script type="application/json">...
$scriptsJson = [];
if (preg_match_all('#<script[^>]+type=["\']application/json["\'][^>]*>(.*?)</script>#si', $html, $mm, PREG_SET_ORDER)) {
    foreach ($mm as $m) {
        $dec = json_decode(trim($m[1]), true);
        $scriptsJson[] = [
            'len' => strlen($m[1]),
            'decode_ok' => is_array($dec),
            'chaves' => is_array($dec) ? array_keys($dec) : null,
            'preview' => substr(trim($m[1]),0,250),
        ];
    }
}

// Padrão 3: variáveis em script inline que contem placa renavam (MSZ4406, 00182823300)
$placaMatch = stripos($html, 'MSZ4406') !== false;
$renavamMatch = strpos($html, '00182823300') !== false;
$scriptInlineComDados = [];
if (preg_match_all('#<script(?!\s+type=["\']application/json["\'])[^>]*>(.*?)</script>#si', $html, $mm, PREG_SET_ORDER)) {
    foreach ($mm as $i => $m) {
        $cont = $m[1];
        if (stripos($cont,'MSZ4406') !== false || strpos($cont,'00182823300') !== false || strpos($cont,'dadosVeiculo') !== false || strpos($cont,'gruposDebito') !== false) {
            $scriptInlineComDados[] = [
                'ocorrencia' => $i+1,
                'len' => strlen($cont),
                'ocorrencias_msz' => substr_count(strtolower($cont),'msz4406'),
                'ocorrencias_dadosVeiculo' => substr_count($cont,'dadosVeiculo'),
                'ocorrencias_gruposDebito' => substr_count($cont,'gruposDebito'),
                'preview' => substr(trim($cont),0,600),
            ];
        }
    }
}

// Padrão 4: atributo data-* ou hidden input com valor json
$hidden = [];
if (preg_match_all('#<input[^>]+(?:id|name|data-key)=["\']([^"\']*(?:dados|veiculo|model|json)[^"\']*)["\'][^>]*value=["\']([^"\']+)["\']#i', $html, $mm, PREG_SET_ORDER)) {
    foreach ($mm as $m) $hidden[] = ['key' => $m[1], 'value_len' => strlen($m[2]), 'preview' => substr($m[2],0,200)];
}

echo json_encode([
    'http' => $http,
    'html_len' => strlen($html),
    'tambem_contem_placa' => $placaMatch,
    'tambem_contem_renavam' => $renavamMatch,
    'padroes_variaveis_json_encontrados' => $dadosEncontrados,
    'scripts_application_json' => $scriptsJson,
    'scripts_inline_com_dados_sensiveis' => $scriptInlineComDados,
    'hidden_inputs_json_suspeitos' => $hidden,
    'html_preview_primeiros_1500_chars' => substr($html,0,1500),
    'html_snippet_onde_contem_dadosVeiculo' => ($pos=strpos($html,'dadosVeiculo'))!==false ? substr($html, max(0,$pos-200), 1000) : null,
], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);
