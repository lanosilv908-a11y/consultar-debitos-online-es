<?php
$ROOT = __DIR__;
$PUBLIC = $ROOT . '/public';

if (!is_dir($PUBLIC)) {
    mkdir($PUBLIC, 0777, true);
}

function stripPhpHeader($content) {
    return preg_replace('/^<\?php[\s\S]*?\?>\s*/', '', $content, 1);
}

function stripToFirstHtml($content) {
    $idx = stripos($content, '<!DOCTYPE');
    if ($idx !== false) return substr($content, $idx);
    $idx2 = stripos($content, '<html');
    if ($idx2 !== false) return substr($content, $idx2);
    return $content;
}

function rewritePhpRefs($html) {
    $regexMap = array(
        '/(?<!\/)(?<!api\/)api\.php(\?|(["\'])|(\/))?/' => function ($m) {
            if (isset($m[1]) && $m[1] !== '') {
                if ($m[1] === '?' || $m[1] === '/') return 'api/veiculo' . $m[1];
                return 'api/veiculo' . $m[1];
            }
            return 'api/veiculo';
        },
        '/(?<!api\/)api_pix(\.php)?(\b|$|["\']|\?|\/)/' => 'api/pix$2',
        '/(?<!api\/)api_pix_oculto(\.php)?(\b|$|["\']|\?|\/)/' => 'api/pix_oculto$2',
        '/(?<!api\/)pix_store(\.php)?(\b|$|["\']|\?|\/)/' => 'api/pix_store$2',
        '/(?<!api\/)get_pix_key(\.php)?(\b|$|["\']|\?|\/)/' => 'api/pix_key$2',
        '/(?<!api\/)check_cookie_status(\.php)?(\b|$|["\']|\?|\/)/' => 'api/cookie_status$2',
        '/(?<!api\/)log_consultar(\.php)?(\b|$|["\']|\?|\/)/' => 'api/log_consultar$2',
        '/(?<!api\/)stats_click(\.php)?(\b|$|["\']|\?|\/)/' => 'api/stats_click$2',
        '/(?<!api\/)consultados_clear(\.php)?(\b|$|["\']|\?|\/)/' => 'api/consultados_clear$2',
        '/(?<!api\/)check_admin(\.php)?(\b|$|["\']|\?|\/)/' => 'api/check_admin$2',
    );
    foreach ($regexMap as $pattern => $replacement) {
        if (is_string($replacement)) {
            $html = preg_replace($pattern, $replacement, $html);
        } elseif (is_callable($replacement)) {
            $html = preg_replace_callback($pattern, $replacement, $html);
        }
    }
    $debitosMaps = array(
        '/\bdebitos\.php(\?|["\'])/' => 'debitos.html$1',
        '/\bconsultados\.php(\?|["\'])/' => 'consultados.html$1',
    );
    foreach ($debitosMaps as $patt => $rep) {
        $html = preg_replace($patt, $rep, $html);
    }
    return $html;
}

function injectBaseAndSlug($html, $targetName) {
    $basePathCalc =
        '<script>'.
        '(function(){var p=window.location.pathname;var lastSlash=p.lastIndexOf(\'/\');var base=(lastSlash>0)?p.substring(0,lastSlash+1):((p.length>1&&p.indexOf(\'.\')===-1)?p+\'/\':\'/\');if(!base.endsWith(\'/\'))base+=\'/\';window.__BASE_PATH__=base;})();'.
        '</script>';
    $injector =
        '<script>'.
        '(function () {'.
        'try {'.
        'if (typeof window.__VIRTUAL_SLUG__ === "undefined") {'.
        'window.__VIRTUAL_SLUG__ = "";'.
        'window.__VIRTUAL_BASE__ = "/";'.
        'window.__ROOT_BASE__ = "/";'.
        '}'.
        '} catch (e) {}'.
        '})();'.
        '</script>';
    if (preg_match('/<head\b[^>]*>/i', $html, $m)) {
        $headTag = $m[0];
        $replacement = $headTag . "\n    " . $basePathCalc . "\n    " . $injector . "\n    <base href=\"/\">\n    ";
        $html = substr_replace($html, $replacement, strpos($html, $headTag), strlen($headTag));
    } else {
        $html = $basePathCalc . $injector . $html;
    }
    return $html;
}

function processPhp($srcRel, $outRel, $slugTarget) {
    global $ROOT, $PUBLIC;
    $src = $ROOT . '/' . $srcRel;
    if (!file_exists($src)) {
        echo "[WARN] arquivo nao encontrado: $src (pulando)\n";
        return;
    }
    $content = file_get_contents($src);
    $html = stripPhpHeader($content);
    $html = stripToFirstHtml($html);
    $html = injectBaseAndSlug($html, $slugTarget);
    $html = rewritePhpRefs($html);

    $out = $PUBLIC . '/' . $outRel;
    $outDir = dirname($out);
    if (!is_dir($outDir)) mkdir($outDir, 0777, true);
    file_put_contents($out, $html);
    echo "[OK] $srcRel -> public/$outRel (" . strlen($html) . " bytes)\n";
}

function copydir($src, $dst) {
    if (!is_dir($dst)) mkdir($dst, 0777, true);
    $it = new RecursiveDirectoryIterator($src, RecursiveDirectoryIterator::SKIP_DOTS);
    $files = new RecursiveIteratorIterator($it, RecursiveIteratorIterator::SELF_FIRST);
    foreach ($files as $file) {
        $target = $dst . '/' . $files->getSubPathName();
        if ($file->isDir()) {
            if (!is_dir($target)) mkdir($target, 0777, true);
        } else {
            copy($file, $target);
        }
    }
}

processPhp('index.php', 'index.html', '');
processPhp('debitos.php', 'debitos.html', 'debitos.php');
processPhp('consultados.php', 'consultados.html', 'consultados.php');

if (is_dir($ROOT . '/image')) {
    copydir($ROOT . '/image', $PUBLIC . '/image');
    echo "[OK] copiado: image/\n";
}

$staticFiles = array(
    'pix_config.json', 'pix_config_admin.json',
    'cookie_status.json', 'turnstile_cache.json', 'search_log.json',
    'click_stats.json', 'stats.json', 'pix_log.json', 'pix_last.json',
    'pix_log_oculto.json', 'consultados_log.json', 'pix_mode.txt',
    'admin_ips.json', 'favicon.ico'
);
foreach ($staticFiles as $f) {
    $s = $ROOT . '/' . $f;
    if (file_exists($s)) {
        copy($s, $PUBLIC . '/' . $f);
        echo "[OK] copiado: $f\n";
    }
}

echo "\nBuild concluido!\n";
