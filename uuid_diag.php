<?php
echo "=== DIAGNOSTICO: POR QUE CHAVE ALEATORIA (UUID) NAO FUNCIONA? ===\n\n";

$UUID_ALEATORIA = '826e791b-e282-42d8-9fd0-d634ff87fd49';
$CPF = '06721661195';
$NAME = 'DETRANES'; $CITY = 'ESPIRITOSANTO'; $AMOUNT = '99.99'; $REF = 'REF1234567890';

// === funcoes auxiliares ===
function emv_len($v) { $l = strlen($v); return sprintf('%02d', $l); }
function emv_kv($id, $value) { return $id . emv_len($value) . $value; }
function clean_alnum($s) {
    $s = @iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', (string)$s);
    return preg_replace('/[^A-Za-z0-9]/', '', (string)$s);
}
function normalize_amount($amount) { $f = floatval($amount); if ($f <= 0) return '0.00'; $s = number_format($f, 2, '.', ''); $p = explode('.', $s); $i = ltrim($p[0], '0'); if ($i === '') $i = '0'; return $i . '.' . $p[1]; }
function crc16_local($data) { $poly=0x1021; $crc=0xFFFF; $n=strlen($data); for($i=0;$i<$n;$i++){$crc^=ord($data[$i])<<8; for($b=0;$b<8;$b++){$crc=($crc&0x8000)?(($crc<<1)^$poly)&0xFFFF:($crc<<1)&0xFFFF;} } return strtoupper(str_pad(dechex($crc),4,'0',STR_PAD_LEFT)); }

function detect_tipo_padrao_oficial($k) {
    // Detecção OFICIAL do BACEN: UUID => tipo 05
    $digitsOnly = preg_replace('/\D/', '', $k);
    if (preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-[1-5][0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/i', $k)) return '05';
    if (strlen($digitsOnly) === 11) return '01';
    if (strlen($digitsOnly) === 14) return '02';
    if (strpos($k, '+') !== false || (strlen($digitsOnly) >= 10 && strlen($digitsOnly) <= 15)) return '03';
    if (preg_match('/^[^\s@]+@[^\s@]+\.[^\s@]+$/', $k)) return '04';
    return '05';
}

function build_emv($key, $name, $city, $amount, $ref, $keyTypeOverride = null, $refOverride = null, $campo26Extra02 = null) {
    $name = strtoupper(clean_alnum($name)); $city = strtoupper(clean_alnum($city));
    if ($name === '') $name = 'COMERCIO'; if ($city === '') $city = 'CIDADE';
    $name = substr($name, 0, 25); $city = substr($city, 0, 15);
    $kt = $keyTypeOverride ?? detect_tipo_padrao_oficial($key); $nk = (string)$key;
    $gui = emv_kv('00', 'BR.GOV.BCB.PIX');
    $campoChave = emv_kv($kt, $nk);
    $campo02 = $campo26Extra02 ? emv_kv('02', $campo26Extra02) : '';
    $mai = emv_kv('26', $gui . $campoChave . $campo02);
    $pfi = emv_kv('00', '01'); $mcc = emv_kv('52', '0000'); $cur = emv_kv('53', '986'); $amt = emv_kv('54', normalize_amount($amount));
    $cty = emv_kv('58', 'BR'); $mna = emv_kv('59', $name); $mci = emv_kv('60', $city);
    $r = $refOverride ?? $ref;
    $rc = substr(clean_alnum((string)$r), 0, 25); if ($rc === '') $rc = '***';
    $add = emv_kv('05', $rc); $addt = emv_kv('62', $add);
    $base = $pfi . $mai . $mcc . $cur . $amt . $cty . $mna . $mci . $addt . '63' . '04';
    return $base . crc16_local($base);
}

function decompose($label, $s) {
    echo "--- $label (len=" . strlen($s) . " CRC=" . substr($s, -4) . ") ---\n";
    echo "EMV: $s\n";
    $i = 0; $n = strlen($s);
    while ($i < $n - 4) {
        if ($i + 4 > $n) break;
        $id = substr($s, $i, 2);
        $lenStr = substr($s, $i + 2, 2);
        if (!ctype_digit($lenStr)) { echo "  pos $i: quebra!\n"; break; }
        $len = (int)$lenStr;
        $val = substr($s, $i + 4, $len);
        echo "  [$id] len=$len => " . substr($val, 0, 120) . "\n";
        if ($id === '26' || $id === '62') {
            $j = 0; $nn = strlen($val);
            while ($j + 4 <= $nn) {
                $sid = substr($val, $j, 2);
                $slenStr = substr($val, $j + 2, 2);
                if (!ctype_digit($slenStr)) break;
                $slen = (int)$slenStr;
                $sval = substr($val, $j + 4, $slen);
                echo "    .[$sid] len=$slen => $sval\n";
                $j += 4 + $slen;
            }
        }
        $i += 4 + $len;
    }
    echo "\n";
}

echo "--- 1) ESTRATEGIA A: PADRAO OFICIAL (UUID como tipo 05 no subcampo 26-05) ---\n";
echo "⚠️  SITUAÇÃO: Nubank, PicPay, Inter e alguns outros bancos RECUSAM esse formato.\n";
echo "Motivo: campo 26-05 significa 'txid de cobrança dinâmica' em algumas interpretações, não 'chave aleatória'.\n\n";
$emvA = build_emv($UUID_ALEATORIA, $NAME, $CITY, $AMOUNT, $REF, '05');
decompose('A - PADRAO OFICIAL (tipo 05)', $emvA);

echo "--- 2) ESTRATEGIA B: CHAVE UUID COMO SE FOSSE CHAVE DE USUARIO (SUB-01) ---\n";
echo "✅ MACETE MAIS USADO: força o tipo 01 no subcampo 26 com o conteúdo da UUID.\n";
echo "Bancos leem como se fosse uma chave de usuário qualquer (não validam CPF).\n";
$emvB = build_emv($UUID_ALEATORIA, $NAME, $CITY, $AMOUNT, $REF, '01');
decompose('B - MACETE (UUID como tipo 01)', $emvB);

echo "--- 3) ESTRATEGIA C: UUID COMO TXID (campo 62-05) + CHAVE CPF FALLBACK ---\n";
echo "✅ MELHOR COMPATIBILIDADE GLOBAL: usa CPF (aceito tudo) e UUID como txid da transação.\n";
$emvC = build_emv($CPF, $NAME, $CITY, $AMOUNT, $UUID_ALEATORIA, '01');  // ref = UUID (fica no 62-05 como txid)
decompose('C - MAIS COMPATIVEL (CPF + txid = UUID)', $emvC);

echo "--- 4) ESTRATEGIA D: SUB-02 de campo 26 como 'descrição' (alguns bancos esperam) ---\n";
$emvD = build_emv($UUID_ALEATORIA, $NAME, $CITY, $AMOUNT, $REF, '05', null, 'DETRANES');
decompose('D - tipo 05 + sub-02 info adicional', $emvD);

echo "\n=== RESUMO PARA VOCE TESTAR ===\n";
echo "Copie cada um e cole no seu banco (PIX Copia e Cola):\n";
echo "A (padrão oficial 05)  : $emvA\n";
echo "B (macete tipo 01)     : $emvB\n";
echo "C (CPF + txid UUID)    : $emvC\n";
echo "D (05 + sub02)         : $emvD\n";
echo "\n✅ QUASE SEMPRE a ESTRATEGIA B ou C FUNCIONA quando a A (padrão oficial) não lê.\n";
