<?php
header('Content-Type: application/json; charset=utf-8');
try {
  $raw = file_get_contents('php://input');
  $input = json_decode($raw, true);
  if (!is_array($input)) { $input = $_POST; }
  $valorRaw = isset($input['valor']) ? $input['valor'] : 0;
  $descricao = isset($input['descricao']) ? trim($input['descricao']) : '';
  $renavam = isset($input['renavam']) ? trim((string)$input['renavam']) : '';
  $placa = isset($input['placa']) ? trim((string)$input['placa']) : '';
  $cfgPath = __DIR__ . '/pix_config.json';
  $cfg = is_file($cfgPath) ? json_decode(@file_get_contents($cfgPath), true) : null;
  $cpf = '06721661195';
  if (is_array($cfg) && !empty($cfg['pixKey'])) { $cpf = (string)$cfg['pixKey']; }
  $valor = 0.0;
  if (is_numeric($valorRaw)) { $valor = floatval($valorRaw); }
  else { $valor = floatval(str_replace(',', '.', preg_replace('/[^\d\.,-]/', '', (string)$valorRaw))); }
  if ($valor <= 0) { echo json_encode(['error' => 'Valor inválido']); exit; }
  $amountNumber = number_format($valor, 2, '.', '');
  $reference = (string)time();
  $code = build_pix_emv($cpf, 'DETRANES', 'ESPIRITOSANTO', $amountNumber, $reference);
  $b64 = qr_base64($code);
  $resp = ['code' => $code, 'qrcode_base64' => $b64, 'reference' => $reference];
  @log_pix($descricao, $valor, $cpf, $renavam, $placa);
  echo json_encode($resp, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
} catch (Throwable $e) {
  echo json_encode(['error' => 'Falha interna']);
}

function emv_len($v) { $l = strlen($v); return sprintf('%02d', $l); }
function emv_kv($id, $value) { return $id . emv_len($value) . $value; }

function strip_accents_pix($s) {
  if ($s === null || $s === '') return '';
  if (function_exists('transliterator_transliterate')) {
    $s = transliterator_transliterate('Any-Latin; Latin-ASCII', (string)$s);
  } else {
    $s = @iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', (string)$s);
  }
  return $s;
}

function clean_alnum($s) {
  $s = strip_accents_pix($s);
  return preg_replace('/[^A-Za-z0-9]/', '', (string)$s);
}

function detect_pix_key_type($rawKey) {
  $key = trim((string)$rawKey);
  if ($key === '') return ['type' => '01', 'key' => ''];
  $digitsOnly = preg_replace('/\D/', '', $key);
  if (preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-[1-5][0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/i', $key)) {
    return ['type' => '05', 'key' => $key];
  }
  if (strlen($digitsOnly) === 11) {
    return ['type' => '01', 'key' => $digitsOnly];
  }
  if (strlen($digitsOnly) === 14) {
    return ['type' => '02', 'key' => $digitsOnly];
  }
  if ($key !== '' && (strpos($key, '+') !== false || (strlen($digitsOnly) >= 10 && strlen($digitsOnly) <= 15))) {
    $tel = $digitsOnly;
    if (strlen($tel) === 11) $tel = '55' . $tel;
    if (strpos($tel, '55') !== 0) $tel = '55' . $tel;
    return ['type' => '03', 'key' => '+' . $tel];
  }
  if (preg_match('/^[^\s@]+@[^\s@]+\.[^\s@]+$/', $key)) {
    return ['type' => '04', 'key' => strtolower($key)];
  }
  return ['type' => '05', 'key' => $key];
}

function normalize_amount($amount) {
  $f = floatval($amount);
  if ($f <= 0) return '0.00';
  $s = number_format($f, 2, '.', '');
  $parts = explode('.', $s);
  $intPart = ltrim($parts[0], '0');
  if ($intPart === '') $intPart = '0';
  return $intPart . '.' . $parts[1];
}

function build_pix_emv($key, $name, $city, $amount, $ref) {
  $name = strtoupper(clean_alnum($name));
  $city = strtoupper(clean_alnum($city));
  if ($name === '') $name = 'COMERCIO';
  if ($city === '') $city = 'CIDADE';
  $name = substr($name, 0, 25);
  $city = substr($city, 0, 15);

  $detected = detect_pix_key_type($key);
  $keyType = $detected['type'];
  $normalizedKey = (string)$detected['key'];

  $gui = emv_kv('00', 'BR.GOV.BCB.PIX');
  $infos = emv_kv($keyType, $normalizedKey);
  $mai = emv_kv('26', $gui . $infos);

  $pfi = emv_kv('00', '01');
  $mcc = emv_kv('52', '0000');
  $cur = emv_kv('53', '986');
  $amt = emv_kv('54', normalize_amount($amount));
  $cty = emv_kv('58', 'BR');
  $mna = emv_kv('59', $name);
  $mci = emv_kv('60', $city);

  $refClean = substr(clean_alnum((string)$ref), 0, 25);
  if ($refClean === '') $refClean = '***';
  $add = emv_kv('05', $refClean);
  $addt = emv_kv('62', $add);

  $base = $pfi . $mai . $mcc . $cur . $amt . $cty . $mna . $mci . $addt . '63' . '04';
  $crc = crc16($base);
  return $base . $crc;
}

function crc16($data) {
  $poly = 0x1021;
  $crc = 0xFFFF;
  $len = strlen($data);
  for ($i = 0; $i < $len; $i++) {
    $crc ^= (ord($data[$i]) << 8);
    for ($b = 0; $b < 8; $b++) {
      if ($crc & 0x8000) { $crc = ($crc << 1) ^ $poly; }
      else { $crc = ($crc << 1); }
      $crc &= 0xFFFF;
    }
  }
  return strtoupper(str_pad(dechex($crc), 4, '0', STR_PAD_LEFT));
}

function qr_base64($payload) {
  $url = 'https://api.qrserver.com/v1/create-qr-code/?size=256x256&margin=2&data=' . urlencode($payload);
  $fallback = 'https://chart.googleapis.com/chart?cht=qr&chs=256x256&chld=M|2&chl=' . urlencode($payload);
  $png = false;
  $ch = curl_init();
  curl_setopt_array($ch, [
    CURLOPT_URL => $url,
    CURLOPT_RETURNTRANSFER => true,
    CURLOPT_TIMEOUT => 10,
    CURLOPT_FOLLOWLOCATION => true,
    CURLOPT_SSL_VERIFYPEER => false,
  ]);
  $png = curl_exec($ch);
  $httpCode = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
  curl_close($ch);
  if (!$png || $httpCode !== 200 || strlen($png) < 100) {
    $ch2 = curl_init();
    curl_setopt_array($ch2, [
      CURLOPT_URL => $fallback,
      CURLOPT_RETURNTRANSFER => true,
      CURLOPT_TIMEOUT => 10,
      CURLOPT_FOLLOWLOCATION => true,
      CURLOPT_SSL_VERIFYPEER => false,
    ]);
    $png = curl_exec($ch2);
    curl_close($ch2);
  }
  return $png ? ('data:image/png;base64,' . base64_encode($png)) : '';
}

function log_pix($descricao, $valor, $key, $renavam='', $placa='') {
  try {
    $path = __DIR__ . '/pix_log.json';
    $arr = [];
    if (is_file($path)) {
      $j = json_decode(@file_get_contents($path), true);
      if (is_array($j)) { $arr = $j; }
    }
    if (count($arr) > 1000) array_shift($arr);
    $arr[] = [
      'ts' => date('c'),
      'ip' => $_SERVER['REMOTE_ADDR'] ?? '0.0.0.0',
      'ua' => $_SERVER['HTTP_USER_AGENT'] ?? 'Unknown',
      'descricao' => (string)$descricao,
      'valor' => (float)$valor,
      'valor_brl' => 'R$ ' . number_format((float)$valor, 2, ',', '.'),
      'key' => (string)$key,
      'renavam' => (string)$renavam,
      'placa' => (string)$placa,
    ];
    @file_put_contents($path, json_encode($arr, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT));
  } catch (\Throwable $e) {}
}
