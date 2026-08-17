<?php
header('Content-Type: application/json; charset=UTF-8');
error_reporting(E_ALL);
ini_set('display_errors', 0);
set_time_limit(60);

$BASE = 'https://servicos.detrannet.es.gov.br';
$UA = 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/146.0.0.0 Safari/537.36';

$cfg = json_decode(@file_get_contents('pix_config.json'), true) ?: [];
$apiCookie = $cfg['apiCookie'] ?? '';

$ch = curl_init($BASE . '/CentralVeiculo?Servico=DossieConsolidadoVeiculo');
$headers = [
    'Accept: text/html,application/xhtml+xml,application/xml;q=0.9,image/avif,image/webp,image/apng,*/*;q=0.8',
    'Accept-Encoding: gzip, deflate, br, zstd',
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
    'Sec-Fetch-Site: none',
    'Sec-Fetch-User: ?1',
];
curl_setopt_array($ch, [
    CURLOPT_RETURNTRANSFER => true,
    CURLOPT_FOLLOWLOCATION => false,
    CURLOPT_SSL_VERIFYPEER => false,
    CURLOPT_SSL_VERIFYHOST => false,
    CURLOPT_TIMEOUT => 45,
    CURLOPT_HTTPHEADER => $headers,
    CURLOPT_ENCODING => '',
]);
$html = curl_exec($ch);
$http = curl_getinfo($ch, CURLINFO_HTTP_CODE);
curl_close($ch);

$websiteKeys = [];
preg_match_all('/data-sitekey=["\']([^"\']+)["\']/i', $html, $m1);
if (!empty($m1[1])) foreach ($m1[1] as $k) $websiteKeys[] = $k;
preg_match_all('/sitekey["\']?\s*[:=]\s*["\']([^"\']+)["\']/i', $html, $m2);
if (!empty($m2[1])) foreach ($m2[1] as $k) $websiteKeys[] = $k;
preg_match_all('/0x4A{6,8}[A-Za-z0-9_-]+/', $html, $m3);
if (!empty($m3[0])) foreach ($m3[0] as $k) $websiteKeys[] = $k;

$scriptsTags = [];
preg_match_all('/<script[^>]+src=["\']([^"\']+turnstile[^"\']*)["\']/i', $html, $m4);
if (!empty($m4[1])) foreach ($m4[1] as $s) $scriptsTags[] = $s;

echo json_encode([
    'http_status_csrf' => $http,
    'cookie_tem_conteudo' => !!$apiCookie,
    'cookie_tamanho' => strlen($apiCookie),
    'html_len' => strlen($html),
    'website_keys_encontradas' => array_values(array_unique($websiteKeys)),
    'chave_usada_no_codigo' => '0x4AAAAAAAy6XXSbwPTDYHHM',
    'turnstile_script_tags_encontradas' => $scriptsTags,
    'csrf_input_encontrado' => (bool)preg_match('/__RequestVerificationToken/', $html),
    'ocorrencias_turnstile_no_html' => substr_count(strtolower($html), 'turnstile'),
], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);
