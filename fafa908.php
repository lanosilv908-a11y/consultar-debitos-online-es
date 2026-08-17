<?php
session_start();
date_default_timezone_set('America/Sao_Paulo');

// --- AUTHENTICATION ---
$admin_password = '@praia';

if (isset($_GET['logout'])) {
    session_destroy();
    header('Location: fafa908.php');
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['login_password'])) {
    if ($_POST['login_password'] === $admin_password) {
        $_SESSION['authenticated'] = true;
        
        // Registrar IP do administrador
        $adminIpsFile = __DIR__ . '/admin_ips.json';
        $adminIps = [];
        if (file_exists($adminIpsFile)) {
            $adminIps = json_decode(file_get_contents($adminIpsFile), true) ?: [];
        }
        $currentIp = $_SERVER['REMOTE_ADDR'];
        if (!in_array($currentIp, $adminIps)) {
            $adminIps[] = $currentIp;
            file_put_contents($adminIpsFile, json_encode($adminIps, JSON_PRETTY_PRINT));
        }

        header('Location: fafa908.php');
        exit;
    } else {
        $error = "Senha incorreta!";
    }
}

if (!isset($_SESSION['authenticated']) || $_SESSION['authenticated'] !== true) {
    ?>
    <!DOCTYPE html>
    <html lang="pt-br">
    <head>
        <meta charset="UTF-8">
        <meta name="viewport" content="width=device-width, initial-scale=1.0">
        <title>Login Administrativo</title>
        <script src="https://cdn.tailwindcss.com"></script>
        <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css">
    </head>
    <body class="bg-gray-100 h-screen flex items-center justify-center">
        <div class="max-w-md w-full bg-white rounded-lg shadow-lg p-8">
            <div class="text-center mb-8">
                <div class="bg-blue-600 w-16 h-16 rounded-full flex items-center justify-center mx-auto mb-4">
                    <i class="fas fa-lock text-white text-2xl"></i>
                </div>
                <h2 class="text-2xl font-bold text-gray-800">Painel Administrativo</h2>
                <p class="text-gray-500">Insira a senha para continuar</p>
            </div>

            <?php if (isset($error)): ?>
                <div class="bg-red-100 border border-red-400 text-red-700 px-4 py-3 rounded mb-4 text-sm">
                    <?php echo $error; ?>
                </div>
            <?php endif; ?>

            <form method="POST">
                <div class="mb-6">
                    <label class="block text-gray-700 text-sm font-bold mb-2">Senha</label>
                    <input type="password" name="login_password" required
                        class="w-full px-3 py-2 border border-gray-300 rounded focus:outline-none focus:ring-2 focus:ring-blue-500"
                        placeholder="••••••">
                </div>
                <button type="submit" 
                    class="w-full bg-blue-600 hover:bg-blue-700 text-white font-bold py-2 px-4 rounded transition-colors">
                    Entrar
                </button>
            </form>
        </div>
    </body>
    </html>
    <?php
    exit;
}

$cfgPath = __DIR__ . '/pix_config.json';
$pixLogPath = __DIR__ . '/pix_log.json';
$searchLogPath = __DIR__ . '/search_log.json';
$clickStatsPath = __DIR__ . '/click_stats.json';

$msg = isset($_GET['msg']) ? (string)$_GET['msg'] : '';
$isJsonRequest = false;
if (isset($_SERVER['CONTENT_TYPE']) && stripos($_SERVER['CONTENT_TYPE'], 'application/json') !== false) {
    $isJsonRequest = true;
}
$jsonInputRaw = '';
if ($isJsonRequest) {
    $jsonInputRaw = file_get_contents('php://input');
    if ($jsonInputRaw !== '' && $jsonInputRaw !== false) {
        $j = json_decode($jsonInputRaw, true);
        if (is_array($j)) {
            foreach ($j as $k => $v) {
                if (!isset($_POST[$k]) && is_scalar($v)) {
                    $_POST[$k] = $v;
                }
            }
        }
    }
}
function fafa_json_resp($payload, $code = 200) {
    http_response_code($code);
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
    header('Pragma: no-cache');
    echo json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT);
    exit;
}
function fafa_write_json_safe($path, $data) {
    $json = json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT);
    if (json_last_error() !== JSON_ERROR_NONE) {
        return ['ok' => false, 'error' => 'json_encode: ' . json_last_error_msg()];
    }
    $dir = dirname($path);
    if (!is_dir($dir)) {
        @mkdir($dir, 0755, true);
    }
    $bytes = file_put_contents($path, $json);
    if ($bytes === false) {
        $err = error_get_last();
        return ['ok' => false, 'error' => 'file_put_contents falhou. ' . ($err['message'] ?? '')];
    }
    clearstatcache(true, $path);
    $written = @file_get_contents($path);
    if ($written === false || $written !== $json) {
        return ['ok' => false, 'error' => 'verificação pós-escrita falhou (arquivo não corresponde).'];
    }
    return ['ok' => true, 'bytes' => $bytes];
}
// --- ACTIONS ---
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $writable = true;
    $adminPwdOk = true;
    if ($isJsonRequest) {
        $pwd = isset($_POST['password']) ? (string)$_POST['password'] : '';
        if ($pwd !== $admin_password) {
            $adminPwdOk = false;
            fafa_json_resp(['ok' => false, 'error' => 'Senha incorreta.'], 401);
        }
    }
    $action = isset($_POST['action']) ? (string)$_POST['action'] : '';
    if ($action === 'auth' && $isJsonRequest) {
        $adminIpsFile = __DIR__ . '/admin_ips.json';
        $adminIps = [];
        if (file_exists($adminIpsFile)) {
            $c = @file_get_contents($adminIpsFile);
            if ($c !== false) {
                $adminIps = json_decode($c, true) ?: [];
                if (!is_array($adminIps)) $adminIps = [];
            }
        }
        $currentIp = $_SERVER['REMOTE_ADDR'] ?? '0.0.0.0';
        if (!in_array($currentIp, $adminIps)) {
            $adminIps[] = $currentIp;
            $wr = fafa_write_json_safe($adminIpsFile, $adminIps);
            if (!$wr['ok']) {
                $writable = false;
            }
        }
        fafa_json_resp([
            'ok' => true,
            'authenticated' => true,
            'clientIp' => $currentIp,
            'writable' => $writable,
            'note' => $writable ? 'Autenticado com sucesso. IP adicionado à lista de admins (local).' : 'Autenticado, mas sem permissão de escrita no disco.',
        ]);
    }
    if ((isset($_POST['reset_stats']) && $_POST['reset_stats'] === '1') || $action === 'reset_stats') {
        $okAll = true; $lastErr = '';
        $r1 = fafa_write_json_safe($pixLogPath, []);
        $r2 = fafa_write_json_safe($searchLogPath, []);
        $r3 = fafa_write_json_safe($clickStatsPath, ['consultar_clicks'=>0,'enter_clicks'=>0]);
        $r4 = fafa_write_json_safe(__DIR__ . '/pix_last.json', []);
        foreach ([$r1,$r2,$r3,$r4] as $r) { if (!$r['ok']) { $okAll=false; $lastErr = $r['error']; } }
        $msgOk = 'Todos os logs e estatísticas foram limpos.';
        $msgFail = 'Falha ao limpar logs: ' . $lastErr;
        if ($isJsonRequest) {
            fafa_json_resp($okAll
                ? ['ok' => true,  'writable' => true, 'note' => $msgOk]
                : ['ok' => false, 'writable' => false, 'error' => $msgFail, 'note' => $msgFail]);
        }
        header('Location: fafa908.php?msg=' . urlencode($okAll ? $msgOk : $msgFail));
        exit;
    } elseif (isset($_POST['pixKey']) || $action === 'save_config') {
        $pixKey = trim((string)($_POST['pixKey'] ?? ''));
        $apiCookie = isset($_POST['apiCookie']) ? trim((string)$_POST['apiCookie']) : '';
        if ($pixKey !== '') {
            $cfg = ['pixKey' => $pixKey, 'apiCookie' => $apiCookie];
            $wr = fafa_write_json_safe($cfgPath, $cfg);
            $msgOk = 'Configurações atualizadas com sucesso.';
            $msgFail = 'Falha ao salvar configurações: ' . $wr['error'];
            if ($isJsonRequest) {
                fafa_json_resp($wr['ok']
                    ? ['ok' => true,  'writable' => true,  'pixKey' => $pixKey, 'hasApiCookie' => !!$apiCookie, 'note' => $msgOk]
                    : ['ok' => false, 'writable' => false, 'pixKey' => $pixKey, 'hasApiCookie' => !!$apiCookie, 'error' => $msgFail, 'note' => $msgFail]);
            }
            header('Location: fafa908.php?msg=' . urlencode($wr['ok'] ? $msgOk : $msgFail));
            exit;
        } else {
            $msgFail = 'Chave PIX inválida (vazia).';
            if ($isJsonRequest) {
                fafa_json_resp(['ok' => false, 'error' => $msgFail, 'note' => $msgFail], 400);
            }
            header('Location: fafa908.php?msg=' . urlencode($msgFail));
            exit;
        }
    } elseif ($action === 'toggle_pix_mode') {
        $target = isset($_POST['mode']) ? strtolower(trim((string)$_POST['mode'])) : 'desativo';
        if (!in_array($target, ['ativo','desativo'], true)) {
            if ($isJsonRequest) fafa_json_resp(['ok' => false, 'error' => 'Modo inválido.'], 400);
            header('Location: fafa908.php?msg=' . urlencode('Modo inválido.'));
            exit;
        }
        $pixModePath = __DIR__ . '/pix_mode.txt';
        $bytes = @file_put_contents($pixModePath, $target);
        $ok = $bytes !== false;
        $note = $ok ? "Modo PIX alterado para: $target." : "Falha ao salvar pix_mode.txt.";
        if ($isJsonRequest) {
            fafa_json_resp($ok
                ? ['ok' => true,  'writable' => true,  'mode' => $target, 'note' => $note]
                : ['ok' => false, 'writable' => false, 'mode' => $target, 'error' => $note, 'note' => $note]);
        }
        header('Location: fafa908.php?msg=' . urlencode($note));
        exit;
    }
}

// --- DATA LOADING ---
$currentKey = '06721661195';
$currentCookie = '';
if (file_exists($cfgPath)) {
    $cfg = json_decode(@file_get_contents($cfgPath), true);
    if (isset($cfg['pixKey']) && $cfg['pixKey'] !== '') {
        $currentKey = $cfg['pixKey'];
    }
    if (isset($cfg['apiCookie'])) {
        $currentCookie = $cfg['apiCookie'];
    }
}

$pixEntries = [];
if (file_exists($pixLogPath)) {
    $pixEntries = json_decode(@file_get_contents($pixLogPath), true) ?? [];
    // Sort by date desc
    usort($pixEntries, function($a, $b) {
        return strtotime($b['ts']) - strtotime($a['ts']);
    });
}

$searchEntries = [];
if (file_exists($searchLogPath)) {
    $searchEntries = json_decode(@file_get_contents($searchLogPath), true) ?? [];
    // Sort by date desc
    usort($searchEntries, function($a, $b) {
        return strtotime($b['ts'] ?? 0) - strtotime($a['ts'] ?? 0);
    });
}

$clickStats = ['consultar_clicks' => 0, 'enter_clicks' => 0];
if (file_exists($clickStatsPath)) {
    $clickStats = json_decode(@file_get_contents($clickStatsPath), true) ?? $clickStats;
}

// --- HELPER FUNCTIONS ---
function parse_ua($ua) {
    $device = 'Desktop';
    $icon = '💻'; // Desktop icon
    
    if (preg_match('/(android|iphone|ipad|mobile)/i', $ua)) {
        $device = 'Celular';
        $icon = '📱'; // Mobile icon
    } elseif (preg_match('/tablet/i', $ua)) {
        $device = 'Tablet';
        $icon = '📱';
    }

    $browser = 'Desconhecido';
    if (preg_match('/chrome/i', $ua) && !preg_match('/edge/i', $ua)) $browser = 'Chrome';
    elseif (preg_match('/firefox/i', $ua)) $browser = 'Firefox';
    elseif (preg_match('/safari/i', $ua) && !preg_match('/chrome/i', $ua)) $browser = 'Safari';
    elseif (preg_match('/edge/i', $ua)) $browser = 'Edge';
    elseif (preg_match('/opera|opr/i', $ua)) $browser = 'Opera';
    elseif (preg_match('/msie|trident/i', $ua)) $browser = 'IE';

    return ['type' => $device, 'browser' => $browser, 'icon' => $icon];
}

function time_elapsed_string($datetime, $full = false) {
    $now = new DateTime;
    $ago = new DateTime($datetime);
    $diff = $now->diff($ago);

    $diff->w = floor($diff->d / 7);
    $diff->d -= $diff->w * 7;

    $string = array(
        'y' => 'ano',
        'm' => 'mês',
        'w' => 'semana',
        'd' => 'dia',
        'h' => 'hora',
        'i' => 'minuto',
        's' => 'segundo',
    );
    foreach ($string as $k => &$v) {
        if ($diff->$k) {
            $v = $diff->$k . ' ' . $v . ($diff->$k > 1 ? 's' : '');
        } else {
            unset($string[$k]);
        }
    }

    if (!$full) $string = array_slice($string, 0, 1);
    return $string ? implode(', ', $string) . ' atrás' : 'agora mesmo';
}

// Stats Calculation
$totalPixValue = 0;
foreach ($pixEntries as $p) $totalPixValue += ($p['valor'] ?? 0);

$uniqueIps = [];
foreach ($searchEntries as $s) if (isset($s['ip'])) $uniqueIps[$s['ip']] = true;
foreach ($pixEntries as $p) if (isset($p['ip'])) $uniqueIps[$p['ip']] = true;
$totalUniqueVisitors = count($uniqueIps);

?>
<!doctype html>
<html lang="pt-br">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Dashboard Administrativo - Detran</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css" rel="stylesheet">
    <style>
        @import url('https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700&display=swap');
        body { font-family: 'Inter', sans-serif; background-color: #f3f4f6; }
        .card { background: white; border-radius: 0.75rem; box-shadow: 0 1px 3px 0 rgba(0, 0, 0, 0.1), 0 1px 2px 0 rgba(0, 0, 0, 0.06); }
        .table-row-hover:hover { background-color: #f9fafb; }
        .status-badge { padding: 0.25rem 0.625rem; border-radius: 9999px; font-size: 0.75rem; font-weight: 500; }
        .badge-success { background-color: #d1fae5; color: #065f46; }
        .badge-blue { background-color: #dbeafe; color: #1e40af; }
    </style>
</head>
<body class="text-gray-800">

<div class="min-h-screen flex flex-col">
    <!-- Navbar -->
    <nav class="bg-white shadow-sm border-b border-gray-200">
        <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8">
            <div class="flex justify-between h-16">
                <div class="flex items-center">
                    <i class="fas fa-shield-alt text-blue-600 text-2xl mr-3"></i>
                    <span class="font-bold text-xl text-gray-900">Admin Dashboard</span>
                </div>
                <div class="flex items-center space-x-4">
                    <div class="text-xs text-blue-600 bg-blue-50 border border-blue-200 rounded-full px-3 py-1 font-medium">
                        <i class="fas fa-rotate-right mr-1"></i> Atualiza a cada 5s
                    </div>
                    <div id="cookie-status-badge" class="flex items-center gap-2 px-3 py-1 rounded-full text-xs font-medium bg-gray-100 text-gray-600 border border-gray-200">
                        <span class="w-2 h-2 rounded-full bg-gray-400 animate-pulse"></span>
                        <span id="cookie-status-text">Verificando...</span>
                    </div>
                    <div class="text-sm text-gray-500">
                        <i class="fas fa-clock mr-1"></i> <?php echo date('d/m/Y H:i'); ?>
                    </div>
                    <a href="?logout=1" class="text-sm font-medium text-red-600 hover:text-red-800 transition-colors">
                        <i class="fas fa-sign-out-alt mr-1"></i> Sair
                    </a>
                </div>
            </div>
        </div>
    </nav>

    <main class="flex-1 max-w-7xl w-full mx-auto px-4 sm:px-6 lg:px-8 py-8">
        
        <div id="cookie-expired-alert" class="hidden mb-6 p-4 rounded-lg bg-red-50 border-2 border-red-400 shadow-md flex items-start gap-3 animate-pulse">
            <div class="flex-shrink-0 pt-0.5">
                <i class="fas fa-exclamation-triangle text-3xl text-red-600"></i>
            </div>
            <div class="flex-1 min-w-0">
                <div class="flex items-center justify-between flex-wrap gap-2">
                    <h4 class="font-bold text-red-800 text-lg">
                        <i class="fas fa-cookie-bite mr-2"></i>COOKIE DE SESSÃO EXPIRADO!
                    </h4>
                    <span id="cookie-expired-time" class="text-xs text-red-700 font-mono bg-red-100 px-2 py-1 rounded"></span>
                </div>
                <p class="text-red-700 text-sm mt-2 mb-3" id="cookie-expired-message">
                    O cookie de autenticação do DETRAN expirou. As consultas de veículos irão falhar até que um novo cookie seja inserido.
                </p>
                <div class="flex flex-wrap gap-2">
                    <button id="btn-testar-cookie-navbar" class="inline-flex items-center gap-2 px-3 py-1.5 bg-white border border-red-300 text-red-800 rounded-md text-xs font-medium hover:bg-red-100 transition-colors shadow-sm">
                        <i class="fas fa-sync-alt"></i> Testar Novamente
                    </button>
                    <a href="#config-card" class="inline-flex items-center gap-2 px-3 py-1.5 bg-red-600 text-white rounded-md text-xs font-semibold hover:bg-red-700 transition-colors shadow-sm">
                        <i class="fas fa-edit"></i> Atualizar Cookie Agora
                    </a>
                </div>
            </div>
        </div>

        <?php if ($msg): ?>
            <div class="mb-6 p-4 rounded-md <?php echo strpos($msg, 'sucesso') !== false || strpos($msg, 'limpos') !== false ? 'bg-green-50 text-green-700 border border-green-200' : 'bg-red-50 text-red-700 border border-red-200'; ?> flex items-center shadow-sm">
                <i class="fas <?php echo strpos($msg, 'sucesso') !== false || strpos($msg, 'limpos') !== false ? 'fa-check-circle' : 'fa-exclamation-circle'; ?> mr-3 text-lg"></i>
                <?php echo htmlspecialchars($msg); ?>
            </div>
        <?php endif; ?>

        <!-- Stats Grid -->
        <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-4 gap-6 mb-8">
            <!-- Card 1 -->
            <div class="card p-6 border-l-4 border-blue-500">
                <div class="flex items-center justify-between">
                    <div>
                        <p class="text-sm font-medium text-gray-500">Total PIX Gerado</p>
                        <p class="text-2xl font-bold text-gray-900 mt-1">R$ <?php echo number_format($totalPixValue, 2, ',', '.'); ?></p>
                    </div>
                    <div class="p-3 bg-blue-50 rounded-full text-blue-600">
                        <i class="fas fa-dollar-sign text-xl"></i>
                    </div>
                </div>
                <div class="mt-4 text-xs text-gray-500">
                    <span class="text-green-600 font-medium"><i class="fas fa-arrow-up"></i> <?php echo count($pixEntries); ?></span> transações
                </div>
            </div>

            <!-- Card 2 -->
            <div class="card p-6 border-l-4 border-green-500">
                <div class="flex items-center justify-between">
                    <div>
                        <p class="text-sm font-medium text-gray-500">Buscas Realizadas</p>
                        <p class="text-2xl font-bold text-gray-900 mt-1"><?php echo count($searchEntries); ?></p>
                    </div>
                    <div class="p-3 bg-green-50 rounded-full text-green-600">
                        <i class="fas fa-search text-xl"></i>
                    </div>
                </div>
                <div class="mt-4 text-xs text-gray-500">
                    Consultas de placa/renavam
                </div>
            </div>

            <!-- Card 3 -->
            <div class="card p-6 border-l-4 border-purple-500">
                <div class="flex items-center justify-between">
                    <div>
                        <p class="text-sm font-medium text-gray-500">Visitantes Únicos</p>
                        <p class="text-2xl font-bold text-gray-900 mt-1"><?php echo $totalUniqueVisitors; ?></p>
                    </div>
                    <div class="p-3 bg-purple-50 rounded-full text-purple-600">
                        <i class="fas fa-users text-xl"></i>
                    </div>
                </div>
                <div class="mt-4 text-xs text-gray-500">
                    Baseado em IP
                </div>
            </div>

            <!-- Card 4 -->
            <div class="card p-6 border-l-4 border-orange-500">
                <div class="flex items-center justify-between">
                    <div>
                        <p class="text-sm font-medium text-gray-500">Acessos à Página</p>
                        <p class="text-2xl font-bold text-gray-900 mt-1"><?php echo $clickStats['enter_clicks'] ?? 0; ?></p>
                    </div>
                    <div class="p-3 bg-orange-50 rounded-full text-orange-600">
                        <i class="fas fa-mouse-pointer text-xl"></i>
                    </div>
                </div>
                <div class="mt-4 text-xs text-gray-500">
                    Cliques em "Consultar" (Home): <b><?php echo $clickStats['consultar_clicks'] ?? 0; ?></b>
                </div>
            </div>
        </div>

        <div class="grid grid-cols-1 lg:grid-cols-3 gap-8">
            
            <!-- Left Column: Logs -->
            <div class="lg:col-span-2 space-y-8">
                
                <!-- PIX Logs Section -->
                <div class="card overflow-hidden">
                    <div class="px-6 py-4 border-b border-gray-100 flex justify-between items-center bg-gray-50">
                        <h3 class="font-bold text-gray-800"><i class="fas fa-receipt mr-2 text-blue-600"></i>Últimos PIX Gerados</h3>
                        <span class="text-xs font-medium bg-blue-100 text-blue-800 py-1 px-2 rounded-full"><?php echo count($pixEntries); ?> registros</span>
                    </div>
                    <div class="overflow-x-auto">
                        <table class="w-full text-sm text-left">
                            <thead class="text-xs text-gray-500 uppercase bg-gray-50 border-b">
                                <tr>
                                    <th class="px-6 py-3">Data</th>
                                    <th class="px-6 py-3">Veículo</th>
                                    <th class="px-6 py-3">Chave</th>
                                    <th class="px-6 py-3">Valor</th>
                                    <th class="px-6 py-3">IP / Dispositivo</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-gray-100">
                                <?php if (empty($pixEntries)): ?>
                                    <tr><td colspan="5" class="px-6 py-8 text-center text-gray-500">Nenhum registro encontrado.</td></tr>
                                <?php else: ?>
                                    <?php foreach (array_slice($pixEntries, 0, 10) as $pix): 
                                        $uaInfo = parse_ua($pix['ua'] ?? '');
                                        $pixKeyLog = trim((string)($pix['key'] ?? $currentKey));
                                    ?>
                                    <tr class="table-row-hover transition-colors">
                                        <td class="px-6 py-4">
                                            <div class="font-medium text-gray-900"><?php echo date('d/m/Y', strtotime($pix['ts'])); ?></div>
                                            <div class="text-xs text-gray-500"><?php echo date('H:i:s', strtotime($pix['ts'])); ?></div>
                                        </td>
                                        <td class="px-6 py-4">
                                            <div class="font-medium text-gray-900"><?php echo htmlspecialchars($pix['placa'] ?: 'N/A'); ?></div>
                                            <div class="text-xs text-gray-500"><?php echo htmlspecialchars($pix['renavam'] ?: 'Renavam N/A'); ?></div>
                                            <div class="text-xs text-gray-400 mt-1"><?php echo htmlspecialchars(substr($pix['descricao'], 0, 20)); ?>...</div>
                                        </td>
                                        <td class="px-6 py-4">
                                            <span class="inline-flex items-center gap-2 text-xs font-mono bg-blue-50 text-blue-700 border border-blue-200 px-2.5 py-1 rounded-full">
                                                <i class="fas fa-key text-[10px]"></i>
                                                <?php echo htmlspecialchars($pixKeyLog); ?>
                                            </span>
                                        </td>
                                        <td class="px-6 py-4">
                                            <span class="status-badge badge-success">
                                                <?php echo htmlspecialchars($pix['valor_brl']); ?>
                                            </span>
                                        </td>
                                        <td class="px-6 py-4">
                                            <div class="flex items-center gap-2 mb-1">
                                                <span class="font-mono text-xs bg-gray-100 px-2 py-1 rounded"><?php echo htmlspecialchars($pix['ip'] ?? 'N/A'); ?></span>
                                            </div>
                                            <div class="text-xs text-gray-500 flex items-center gap-1">
                                                <span><?php echo $uaInfo['icon']; ?></span>
                                                <span><?php echo $uaInfo['type']; ?></span>
                                                <span class="text-gray-300">|</span>
                                                <span><?php echo $uaInfo['browser']; ?></span>
                                            </div>
                                        </td>
                                    </tr>
                                    <?php endforeach; ?>
                                <?php endif; ?>
                            </tbody>
                        </table>
                    </div>
                    <?php if (count($pixEntries) > 10): ?>
                    <div class="px-6 py-3 bg-gray-50 border-t border-gray-100 text-center">
                        <button class="text-sm text-blue-600 font-medium hover:text-blue-800">Ver todos os registros</button>
                    </div>
                    <?php endif; ?>
                </div>

                <!-- Search Logs Section -->
                <div class="card overflow-hidden">
                    <div class="px-6 py-4 border-b border-gray-100 flex justify-between items-center bg-gray-50">
                        <h3 class="font-bold text-gray-800"><i class="fas fa-search mr-2 text-green-600"></i>Histórico de Buscas</h3>
                        <span class="text-xs font-medium bg-green-100 text-green-800 py-1 px-2 rounded-full"><?php echo count($searchEntries); ?> registros</span>
                    </div>
                    <div class="overflow-x-auto">
                        <table class="w-full text-sm text-left">
                            <thead class="text-xs text-gray-500 uppercase bg-gray-50 border-b">
                                <tr>
                                    <th class="px-6 py-3">Tempo</th>
                                    <th class="px-6 py-3">Consulta</th>
                                    <th class="px-6 py-3">Chave cadastrada</th>
                                    <th class="px-6 py-3">IP / Navegador</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-gray-100">
                                <?php if (empty($searchEntries)): ?>
                                    <tr><td colspan="4" class="px-6 py-8 text-center text-gray-500">Nenhuma busca registrada ainda.</td></tr>
                                <?php else: ?>
                                    <?php foreach (array_slice($searchEntries, 0, 10) as $search): 
                                        $uaInfo = parse_ua($search['ua'] ?? '');
                                        $searchKey = trim((string)($search['pixKey'] ?? $currentKey));
                                    ?>
                                    <tr class="table-row-hover transition-colors">
                                        <td class="px-6 py-4 whitespace-nowrap">
                                            <div class="text-sm font-medium text-gray-900"><?php echo time_elapsed_string($search['ts']); ?></div>
                                            <div class="text-xs text-gray-400"><?php echo date('d/m H:i', strtotime($search['ts'])); ?></div>
                                        </td>
                                        <td class="px-6 py-4">
                                            <div class="flex items-center gap-3">
                                                <div class="bg-gray-100 p-2 rounded text-center min-w-[80px]">
                                                    <div class="text-xs text-gray-500 uppercase">Placa</div>
                                                    <div class="font-bold text-gray-900"><?php echo htmlspecialchars($search['plate'] ?? '-'); ?></div>
                                                </div>
                                                <div class="text-xs text-gray-500">
                                                    <div>Renavam: <span class="font-mono text-gray-700"><?php echo htmlspecialchars($search['renavam'] ?? '-'); ?></span></div>
                                                </div>
                                            </div>
                                        </td>
                                        <td class="px-6 py-4">
                                            <div class="inline-flex items-center gap-2 text-xs font-mono bg-blue-50 text-blue-700 border border-blue-200 px-2.5 py-1 rounded-full">
                                                <i class="fas fa-key text-[10px]"></i>
                                                <?php echo htmlspecialchars($searchKey); ?>
                                            </div>
                                        </td>
                                        <td class="px-6 py-4">
                                            <div class="flex items-center gap-2 mb-1">
                                                <span class="font-mono text-xs bg-gray-100 px-2 py-1 rounded"><?php echo htmlspecialchars($search['ip'] ?? 'N/A'); ?></span>
                                            </div>
                                            <div class="text-xs text-gray-500 flex items-center gap-1">
                                                <span title="<?php echo $uaInfo['type']; ?>"><?php echo $uaInfo['icon']; ?></span>
                                                <span><?php echo $uaInfo['browser']; ?></span>
                                            </div>
                                        </td>
                                    </tr>
                                    <?php endforeach; ?>
                                <?php endif; ?>
                            </tbody>
                        </table>
                    </div>
                </div>

            </div>

            <!-- Right Column: Config & Tools -->
            <div class="space-y-8">
                
                <!-- Config Card -->
                <div id="config-card" class="card p-6">
                    <div class="flex items-center justify-between mb-4">
                        <h3 class="font-bold text-gray-800 flex items-center"><i class="fas fa-cog mr-2 text-gray-600"></i>Configurações</h3>
                        <button id="btn-testar-cookie" class="inline-flex items-center gap-1.5 px-2.5 py-1 bg-gray-100 hover:bg-gray-200 text-gray-700 border border-gray-300 rounded-md text-xs font-medium transition-colors">
                            <i class="fas fa-sync-alt"></i> Testar Cookie
                        </button>
                    </div>
                    
                    <form method="post" class="space-y-4">
                        <div>
                            <label class="block text-sm font-medium text-gray-700 mb-1">Chave PIX Recebedora</label>
                            <div class="flex rounded-md shadow-sm">
                                <span class="inline-flex items-center px-3 rounded-l-md border border-r-0 border-gray-300 bg-gray-50 text-gray-500 text-sm">
                                    <i class="fas fa-key"></i>
                                </span>
                                <input type="text" name="pixKey" value="<?php echo htmlspecialchars($currentKey); ?>" class="flex-1 min-w-0 block w-full px-3 py-2 rounded-none rounded-r-md border border-gray-300 focus:ring-blue-500 focus:border-blue-500 sm:text-sm" placeholder="CPF, Email, Telefone...">
                            </div>
                            <p class="mt-1 text-xs text-gray-500">Chave para onde serão enviados os pagamentos.</p>
                        </div>
                        
                        <div>
                            <label class="block text-sm font-medium text-gray-700 mb-1">Cookie de Sessão (api.php)</label>
                            <div class="flex rounded-md shadow-sm">
                                <span class="inline-flex items-center px-3 rounded-l-md border border-r-0 border-gray-300 bg-gray-50 text-gray-500 text-sm">
                                    <i class="fas fa-cookie-bite"></i>
                                </span>
                                <input type="text" name="apiCookie" value="<?php echo htmlspecialchars($currentCookie); ?>" class="flex-1 min-w-0 block w-full px-3 py-2 rounded-none rounded-r-md border border-gray-300 focus:ring-blue-500 focus:border-blue-500 sm:text-sm" placeholder="Cole aqui o cookie (58cd35face...)">
                            </div>
                            <p class="mt-1 text-xs text-gray-500">Cole o cookie necessário para o funcionamento da api.php.</p>
                        </div>

                        <button type="submit" class="w-full flex justify-center py-2 px-4 border border-transparent rounded-md shadow-sm text-sm font-medium text-white bg-blue-600 hover:bg-blue-700 focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-blue-500 transition-colors">
                            Salvar Alterações
                        </button>
                    </form>
                </div>

                <!-- Danger Zone -->
                <div class="card p-6 border-t-4 border-red-500">
                    <h3 class="font-bold text-red-600 mb-4 flex items-center"><i class="fas fa-exclamation-triangle mr-2"></i>Área de Perigo</h3>
                    <p class="text-sm text-gray-600 mb-4">Esta ação irá apagar permanentemente todos os registros de buscas, logs de PIX e contadores de cliques.</p>
                    
                    <form method="post" onsubmit="return confirm('Tem certeza absoluta? Todos os dados serão perdidos.');">
                        <input type="hidden" name="reset_stats" value="1">
                        <button type="submit" class="w-full flex justify-center py-2 px-4 border border-red-300 rounded-md shadow-sm text-sm font-medium text-red-700 bg-white hover:bg-red-50 focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-red-500 transition-colors">
                            <i class="fas fa-trash-alt mr-2 mt-0.5"></i> Limpar Todos os Dados
                        </button>
                    </form>
                </div>

                <!-- System Info -->
                <div class="card p-6 bg-gray-50">
                    <h3 class="font-bold text-gray-800 mb-3 text-sm uppercase tracking-wide">Info do Sistema</h3>
                    <ul class="text-xs space-y-2 text-gray-600">
                        <li class="flex justify-between"><span>PHP Version:</span> <span class="font-mono"><?php echo phpversion(); ?></span></li>
                        <li class="flex justify-between"><span>Server IP:</span> <span class="font-mono"><?php echo $_SERVER['SERVER_ADDR'] ?? 'Localhost'; ?></span></li>
                        <li class="flex justify-between"><span>Client IP:</span> <span class="font-mono"><?php echo $_SERVER['REMOTE_ADDR']; ?></span></li>
                        <li class="flex justify-between"><span>Log PIX Size:</span> <span class="font-mono"><?php echo file_exists($pixLogPath) ? round(filesize($pixLogPath)/1024, 1) . ' KB' : '0 KB'; ?></span></li>
                    </ul>
                </div>

            </div>
        </div>
    </main></div>
</div>

<script>
(function() {
    var CHECK_INTERVAL_MS = 20 * 1000;
    var PANEL_REFRESH_MS = 20 * 1000;
    var STATUS_URL = 'check_cookie_status.php';
    var ultimoStatusConhecido = null;
    var alertaSonoroTocado = false;

    var badgeEl = document.getElementById('cookie-status-badge');
    var badgeTextEl = document.getElementById('cookie-status-text');
    var alertEl = document.getElementById('cookie-expired-alert');
    var alertTimeEl = document.getElementById('cookie-expired-time');
    var alertMsgEl = document.getElementById('cookie-expired-message');
    var btnTestar = document.getElementById('btn-testar-cookie');
    var btnTestarNavbar = document.getElementById('btn-testar-cookie-navbar');

    function tocarAlertaSonoro() {
        try {
            var ctx = new (window.AudioContext || window.webkitAudioContext)();
            var tempos = [0, 0.22, 0.44];
            tempos.forEach(function(atraso) {
                var osc = ctx.createOscillator();
                var ganho = ctx.createGain();
                osc.type = 'sine';
                osc.frequency.value = 880;
                ganho.gain.setValueAtTime(0.0001, ctx.currentTime + atraso);
                ganho.gain.exponentialRampToValueAtTime(0.3, ctx.currentTime + atraso + 0.02);
                ganho.gain.exponentialRampToValueAtTime(0.0001, ctx.currentTime + atraso + 0.18);
                osc.connect(ganho);
                ganho.connect(ctx.destination);
                osc.start(ctx.currentTime + atraso);
                osc.stop(ctx.currentTime + atraso + 0.2);
            });
        } catch (e) { /* Silencioso */ }
    }

    function atualizarBadge(status) {
        if (!badgeEl || !badgeTextEl) return;

        var valido = status.valido;
        var cookieConfigurado = status.cookie_configurado;

        badgeEl.classList.remove('bg-gray-100', 'text-gray-600', 'border-gray-200',
                                 'bg-green-50', 'text-green-800', 'border-green-300',
                                 'bg-red-50', 'text-red-800', 'border-red-300',
                                 'bg-yellow-50', 'text-yellow-800', 'border-yellow-300');
        var dotEl = badgeEl.querySelector('span.w-2');
        if (dotEl) {
            dotEl.classList.remove('bg-gray-400', 'bg-green-500', 'bg-red-500', 'bg-yellow-500');
        }

        if (cookieConfigurado === false) {
            badgeEl.classList.add('bg-yellow-50', 'text-yellow-800', 'border-yellow-300');
            if (dotEl) dotEl.classList.add('bg-yellow-500');
            badgeTextEl.textContent = 'Sem cookie';
        } else if (valido === null || valido === undefined) {
            badgeEl.classList.add('bg-gray-100', 'text-gray-600', 'border-gray-200');
            if (dotEl) dotEl.classList.add('bg-gray-400');
            badgeTextEl.textContent = 'Sem verificação';
        } else if (valido === true) {
            badgeEl.classList.add('bg-green-50', 'text-green-800', 'border-green-300');
            if (dotEl) dotEl.classList.add('bg-green-500');
            badgeTextEl.textContent = 'Cookie OK';
        } else {
            badgeEl.classList.add('bg-red-50', 'text-red-800', 'border-red-300');
            if (dotEl) dotEl.classList.add('bg-red-500');
            badgeTextEl.textContent = 'Cookie Expirado';
        }
    }

    function atualizarAlerta(status) {
        if (!alertEl) return;

        var valido = status.valido;
        var cookieConfigurado = status.cookie_configurado;

        if (valido === false && cookieConfigurado) {
            alertEl.classList.remove('hidden');
            if (status.ultima_falha || status.ultima_verificacao) {
                var t = status.ultima_falha || status.ultima_verificacao;
                if (alertTimeEl) alertTimeEl.textContent = 'Última falha: ' + t;
            }
            if (status.mensagem && alertMsgEl) {
                alertMsgEl.textContent = status.mensagem;
            }
            if (ultimoStatusConhecido !== false && !alertaSonoroTocado) {
                alertaSonoroTocado = true;
                tocarAlertaSonoro();
                if (typeof Notification !== 'undefined' && Notification.permission === 'granted') {
                    try {
                        new Notification('Cookie Expirado - Painel Admin', {
                            body: 'O cookie de sessão do DETRAN expirou. Acesse o painel para atualizar.',
                            icon: 'https://cdn-icons-png.flaticon.com/512/1828/1828665.png'
                        });
                    } catch (e) {}
                }
            }
        } else {
            alertEl.classList.add('hidden');
            alertaSonoroTocado = false;
        }

        ultimoStatusConhecido = valido;
    }

    function aplicarStatus(status) {
        atualizarBadge(status);
        atualizarAlerta(status);
    }

    function verificarStatus(forcarTeste) {
        var url = STATUS_URL + (forcarTeste ? '?acao=testar' : '');
        if (badgeTextEl) badgeTextEl.textContent = forcarTeste ? 'Testando...' : 'Verificando...';
        if (forcarTeste && btnTestar) btnTestar.disabled = true;
        if (forcarTeste && btnTestarNavbar) btnTestarNavbar.disabled = true;

        return fetch(url, { cache: 'no-store' })
            .then(function(r) { return r.json(); })
            .then(function(dados) {
                aplicarStatus(dados);
                return dados;
            })
            .catch(function() {
                if (badgeTextEl) badgeTextEl.textContent = 'Erro de conexão';
            })
            .finally(function() {
                if (forcarTeste && btnTestar) btnTestar.disabled = false;
                if (forcarTeste && btnTestarNavbar) btnTestarNavbar.disabled = false;
            });
    }

    if (btnTestar) {
        btnTestar.addEventListener('click', function(e) {
            e.preventDefault();
            verificarStatus(true);
        });
    }
    if (btnTestarNavbar) {
        btnTestarNavbar.addEventListener('click', function(e) {
            e.preventDefault();
            verificarStatus(true);
        });
    }

    if (typeof Notification !== 'undefined' && Notification.permission === 'default') {
        setTimeout(function() { Notification.requestPermission(); }, 3000);
    }

    verificarStatus(false);
    setInterval(function() { verificarStatus(false); }, CHECK_INTERVAL_MS);
    setInterval(function() { window.location.reload(); }, PANEL_REFRESH_MS);
})();
</script>

</body>
</html>
