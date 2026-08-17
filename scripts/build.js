const fs = require('fs');
const path = require('path');

const ROOT = path.resolve(__dirname, '..');
const PUBLIC = path.join(ROOT, 'public');

function ensureDir(p) {
    fs.mkdirSync(p, { recursive: true });
}

function fileToStr(p) {
    return fs.readFileSync(p, 'utf8');
}

function replaceOnce(s, needle, replacement) {
    const i = s.indexOf(needle);
    if (i < 0) return s;
    return s.slice(0, i) + replacement + s.slice(i + needle.length);
}

/**
 * Remove o header PHP de cada arquivo (primeiro bloco <?php ... ?>)
 * pois o HTML estático só precisa do resto da página.
 * Mantém o restante do arquivo intacto (CSS/JS inline).
 */
function stripPhpBlocks(content, { stripHeaderOnly = true } = {}) {
    if (stripHeaderOnly) {
        return content.replace(/^<\?php[\s\S]*?\?>\s*/, '');
    }
    return content
        .replace(/<\?php[\s\S]*?\?>/g, '')
        .replace(/<\?=.*?\?>/g, '');
}

/**
 * Substitui referências de endpoints PHP por /api/*.js (Vercel).
 * Mantém os rewrites do vercel.json como fallback, mas é melhor já escrever
 * o caminho certo para evitar redirecionamentos e cache errado.
 */
function rewriteEndpointRefs(content) {
    const maps = [
        ['api.php?', 'api/veiculo?'],
        ['"api.php"', '"api/veiculo"'],
        ["'api.php'", "'api/veiculo'"],
        ['api_pix.php', 'api/pix'],
        ['api_pix_oculto.php', 'api/pix_oculto'],
        ['check_admin.php', 'api/check_admin'],
        ['pix_store.php', 'api/pix_store'],
        ['get_pix_key.php', 'api/pix_key'],
        ['check_cookie_status.php', 'api/cookie_status'],
        ['log_consultar.php', 'api/log_consultar'],
        ['stats_click.php', 'api/stats_click'],
        ['consultados_clear.php', 'api/consultados_clear'],
        ['consultados_log.json', 'consultados_log.json'],
    ];
    let out = content;
    for (const [from, to] of maps) {
        out = out.split(from).join(to);
    }
    return out;
}

function generateSlug(len = 6) {
    const chars = '0123456789abcdefghijklmnopqrstuvwxyz';
    let s = '';
    for (let i = 0; i < len; i++) s += chars[Math.floor(Math.random() * chars.length)];
    return s;
}

/**
 * Remove o script hardcoded inline de __BASE_PATH__ antigo (do tempo de PHP+slug)
 * que estava duplicado e sobrescrevia o valor correto injetado por este build.
 * Sem isto o cleanUrl /debitos definia __BASE_PATH__ = "/debitos/" e quebrava api/*.
 */
function stripLegacyBasePathScript(content) {
    const re = /\s*<script>\s*\(function\(\)\{var p=window\.location\.pathname;var lastSlash=p\.lastIndexOf\('\/'\);var base=\(lastSlash>0\)\?p\.substring\(0,lastSlash\+1\):\(\(p\.length>1&&p\.indexOf\('\.'\)===-1\)\?p\+'\/':'\/'\);if\(!base\.endsWith\('\/'\)\)base\+='\/';window\.__BASE_PATH__=base;(?:try\{var raw=localStorage\.getItem\('veiculoDados'\);if\(raw\)\{var d=JSON\.parse\(raw\);if\(d && d\.success===false\)\{localStorage\.removeItem\('veiculoDados'\);\}\}\}catch\(e\)\{\})?\s*\}\)\(\);\s*<\/script>\s*/gi;
    return content.replace(re, '\n    ');
}

/**
 * Apenas define __VIRTUAL_SLUG__ vazio, __BASE_PATH__ calculado e injeta <base href="/">.
 * NAO faz mais redirect de slug aleatorio (removido por decisao do usuario).
 * Tambem remove eventual cache de veiculoDados com success:false do localStorage
 * para evitar loop de redirect entre index e debitos em caso de erro.
 */
function injectSlugRedirector(html, targetName) {
    const basePathCalc = `<script>(function(){var p=window.location.pathname;var i=p.lastIndexOf('/');window.__BASE_PATH__=i>=0?p.slice(0,i+1):'/';try{var raw=localStorage.getItem('veiculoDados');if(raw){var d=JSON.parse(raw);if(d && d.success===false){localStorage.removeItem('veiculoDados');}}}catch(e){}})();</script>`;
    const injector = `<script>
(function () {
  try {
    if (typeof window.__VIRTUAL_SLUG__ === 'undefined') {
      window.__VIRTUAL_SLUG__ = '';
      window.__VIRTUAL_BASE__ = '/';
      window.__ROOT_BASE__ = '/';
    }
  } catch (e) {}
})();
</script>`;
    let out = stripLegacyBasePathScript(html);
    if (/<head\b[^>]*>/i.test(out)) {
        return out.replace(/(<head\b[^>]*>)/i, '$1\n    ' + basePathCalc + '\n    ' + injector + '\n    <base href="/">\n    ');
    }
    return basePathCalc + injector + out;
}

function stripPhpRedirectHeader(content, { stripToFirstHtml = false } = {}) {
    if (!stripToFirstHtml) return content;
    const idx = content.indexOf('<!DOCTYPE');
    if (idx >= 0) return content.slice(idx);
    const idx2 = content.indexOf('<html');
    if (idx2 >= 0) return content.slice(idx2);
    return content;
}

function processPhpToHtml(srcRel, outRel) {
    const src = path.join(ROOT, srcRel);
    if (!fs.existsSync(src)) {
        console.warn('[build] Arquivo não encontrado (pulando):', src);
        return;
    }
    let html = fileToStr(src);

    html = stripPhpBlocks(html, { stripHeaderOnly: true });
    html = stripPhpRedirectHeader(html, { stripToFirstHtml: true });

    if (outRel === 'index.html') {
        html = injectSlugRedirector(html, '');
    } else if (outRel === 'debitos.html') {
        html = injectSlugRedirector(html, 'debitos.php');
    } else {
        html = stripLegacyBasePathScript(html);
        const basePathCalc = `<script>(function(){var p=window.location.pathname;var i=p.lastIndexOf('/');window.__BASE_PATH__=i>=0?p.slice(0,i+1):'/';try{var raw=localStorage.getItem('veiculoDados');if(raw){var d=JSON.parse(raw);if(d && d.success===false){localStorage.removeItem('veiculoDados');}}}catch(e){}})();</script>`;
        html = html.replace(/<head\b([^>]*)>/i, '<head$1>\n    ' + basePathCalc + '\n    <base href="/">\n    ');
    }

    html = rewriteEndpointRefs(html);

    const out = path.join(PUBLIC, outRel);
    ensureDir(path.dirname(out));
    fs.writeFileSync(out, html, 'utf8');
    console.log('[build] Gravado:', path.relative(ROOT, out));
}

function copyDirRecursive(srcDir, dstDir) {
    if (!fs.existsSync(srcDir)) return;
    ensureDir(dstDir);
    for (const entry of fs.readdirSync(srcDir)) {
        const src = path.join(srcDir, entry);
        const dst = path.join(dstDir, entry);
        const stat = fs.statSync(src);
        if (stat.isDirectory()) {
            copyDirRecursive(src, dst);
        } else {
            fs.copyFileSync(src, dst);
        }
    }
}

function copyStaticAssets() {
    const candidates = ['image', 'pix_config.json', 'pix_config_admin.json',
        'cookie_status.json', 'turnstile_cache.json', 'search_log.json',
        'click_stats.json', 'stats.json', 'pix_log.json', 'pix_last.json',
        'pix_log_oculto.json', 'consultados_log.json', 'pix_mode.txt',
        'admin_ips.json', 'favicon.ico'];
    for (const rel of candidates) {
        const src = path.join(ROOT, rel);
        if (!fs.existsSync(src)) continue;
        const stat = fs.statSync(src);
        if (stat.isDirectory()) {
            const outDir = path.join(PUBLIC, rel);
            ensureDir(outDir);
            for (const f of fs.readdirSync(src)) {
                const s = path.join(src, f);
                if (fs.statSync(s).isFile()) {
                    fs.copyFileSync(s, path.join(outDir, f));
                }
            }
            console.log('[build] Diretório copiado:', rel);
        } else {
            const out = path.join(PUBLIC, rel);
            ensureDir(path.dirname(out));
            fs.copyFileSync(src, out);
            console.log('[build] Arquivo copiado:', rel);
        }
    }
    copyDirRecursive(path.join(ROOT, 'api'), path.join(PUBLIC, 'api'));
    console.log('[build] Diretório copiado: api/ (serverless functions Vercel)');
    copyDirRecursive(path.join(ROOT, 'lib'), path.join(PUBLIC, 'lib'));
    console.log('[build] Diretório copiado: lib/ (dependências das functions)');
}

function writeVercelCompatIndexHtmlFallback() {
    const idx = path.join(PUBLIC, 'index.html');
    if (fs.existsSync(idx)) return;
    ensureDir(PUBLIC);
    fs.writeFileSync(idx, `<!doctype html><meta charset="utf-8"><script>location.replace('/${generateSlug()}/')</script>`, 'utf8');
}

function main() {
    ensureDir(PUBLIC);
    processPhpToHtml('index.php', 'index.html');
    processPhpToHtml('debitos.php', 'debitos.html');
    processPhpToHtml('consultados.php', 'consultados.html');
    copyStaticAssets();
    writeVercelCompatIndexHtmlFallback();
    const fafaSrc = path.join(ROOT, 'fafa908.html');
    const fafaOut = path.join(PUBLIC, 'fafa908.html');
    if (!fs.existsSync(fafaOut) && fs.existsSync(fafaSrc)) {
        fs.copyFileSync(fafaSrc, fafaOut);
        console.log('[build] Arquivo copiado: fafa908.html');
    }
    console.log('[build] Concluído.');
}

main();
