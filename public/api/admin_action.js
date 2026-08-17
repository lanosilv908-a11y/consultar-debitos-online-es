const fs = require('fs');
const path = require('path');
const http = require('http');
const https = require('https');
const { ROOT, getRemoteIp } = require('../lib/config');
const { respJson } = require('../lib/format');

const ADMIN_PASSWORD = '@praia';

function readBody(req) {
    return new Promise((resolve, reject) => {
        let data = '';
        req.on('data', chunk => {
            data += chunk.toString();
            if (data.length > 1e6) reject(new Error('Payload too large'));
        });
        req.on('end', () => resolve(data));
        req.on('error', reject);
    });
}

function httpPostJson(absUrl, payloadObj, extraHeaders) {
    return new Promise((resolve, reject) => {
        try {
            const u = new URL(absUrl);
            const lib = (u.protocol === 'https:') ? https : http;
            const body = JSON.stringify(payloadObj);
            const headers = Object.assign({
                'Content-Type': 'application/json; charset=utf-8',
                'Content-Length': Buffer.byteLength(body),
                'Accept': 'application/json',
                'User-Agent': 'admin-action-fallback/1.0'
            }, extraHeaders || {});
            const req = lib.request({
                method: 'POST',
                hostname: u.hostname,
                port: u.port || (u.protocol === 'https:' ? 443 : 80),
                path: u.pathname + u.search,
                headers,
                timeout: 10000
            }, (res) => {
                let chunks = '';
                res.on('data', c => chunks += c.toString());
                res.on('end', () => {
                    try {
                        const obj = chunks.trim() ? JSON.parse(chunks) : null;
                        resolve({ status: res.statusCode || 0, body: obj, raw: chunks });
                    } catch (e) {
                        resolve({ status: res.statusCode || 0, body: null, raw: chunks });
                    }
                });
            });
            req.on('timeout', () => { req.destroy(new Error('timeout')); });
            req.on('error', reject);
            req.write(body);
            req.end();
        } catch (e) {
            reject(e);
        }
    });
}

function buildFallbackBaseUrl(req) {
    const host = (req && req.headers && req.headers.host) ? String(req.headers.host) : 'localhost';
    const proto = (req && req.headers && req.headers['x-forwarded-proto']) ? String(req.headers['x-forwarded-proto']) : 'http';
    return `${proto}://${host}`;
}

function fallbackToPhp(req, payload, extra) {
    const base = buildFallbackBaseUrl(req);
    const url = base + '/fafa908.php';
    const merge = Object.assign({}, payload || {}, extra || {});
    return httpPostJson(url, merge, req && req.headers ? { 'X-Forwarded-For': getRemoteIp(req) } : undefined);
}

function parseInput(raw, fallbackUrl) {
    if (!raw) {
        try {
            const url = new URL(fallbackUrl || 'http://localhost/');
            const o = {};
            for (const [k, v] of url.searchParams.entries()) o[k] = v;
            return o;
        } catch (_) { return {}; }
    }
    try {
        const o = JSON.parse(raw);
        if (o && typeof o === 'object') return o;
    } catch (_) {}
    try {
        const q = new URLSearchParams(raw);
        const o = {};
        for (const [k, v] of q.entries()) o[k] = v;
        return o;
    } catch (_) { return {}; }
}

function readJsonSafe(p, fallback) {
    try {
        if (!fs.existsSync(p)) return fallback;
        return JSON.parse(fs.readFileSync(p, 'utf8'));
    } catch (_) { return fallback; }
}

function writeJsonSafe(p, obj) {
    fs.writeFileSync(p, JSON.stringify(obj, null, 2), 'utf8');
}

function isVercelProd() {
    return !!(process.env.VERCEL || process.env.VERCEL_ENV || process.env.NOW_REGION);
}

module.exports = async function handler(req, res) {
    try {
        if (req.method === 'OPTIONS') {
            res.setHeader('Access-Control-Allow-Origin', '*');
            res.setHeader('Access-Control-Allow-Methods', 'POST, OPTIONS');
            res.setHeader('Access-Control-Allow-Headers', 'Content-Type');
            return res.status(204).end();
        }
        if (req.method !== 'POST') {
            return respJson(res, { ok: false, error: 'Método não permitido. Use POST.' }, 405);
        }

        const raw = await readBody(req);
        const input = parseInput(raw, 'http://localhost' + (req.url || ''));

        const action = String(input.action || '').trim();
        const password = String(input.password || '').trim();

        if (password !== ADMIN_PASSWORD) {
            return respJson(res, { ok: false, error: 'Senha incorreta.' }, 401);
        }

        const clientIp = getRemoteIp(req);
        const writable = !isVercelProd();
        const noteReadOnly = writable ? '' : '⚠️ A Vercel possui filesystem read-only em produção. Ações de escrita (salvar config, limpar logs, registrar IP) foram processadas apenas em memória e não persistirão após o deploy. Use o ambiente local XAMPP/Apache com fafa908.php para alterações permanentes.';

        const pixConfigPath = path.join(ROOT, 'pix_config.json');
        const pixLogPath = path.join(ROOT, 'pix_log.json');
        const searchLogPath = path.join(ROOT, 'search_log.json');
        const clickStatsPath = path.join(ROOT, 'click_stats.json');
        const pixLastPath = path.join(ROOT, 'pix_last.json');
        const pixModePath = path.join(ROOT, 'pix_mode.txt');
        const adminIpsPath = path.join(ROOT, 'admin_ips.json');

        if (action === 'auth') {
            const adminIps = readJsonSafe(adminIpsPath, []) || [];
            let writeOk = writable;
            let writeErr = '';
            if (writable && !adminIps.includes(clientIp)) {
                try {
                    adminIps.push(clientIp);
                    writeJsonSafe(adminIpsPath, adminIps);
                } catch (e) {
                    writeOk = false;
                    writeErr = String(e && e.message || e);
                }
            }
            let phpResp = null;
            let phpErr = '';
            if (!writeOk) {
                try {
                    phpResp = await fallbackToPhp(req, input, { action: 'auth', password });
                    if (phpResp && phpResp.body && phpResp.body.ok) writeOk = true;
                } catch (e) {
                    phpErr = String(e && e.message || e);
                }
            }
            const fallbackNote = (!writable && phpResp && phpResp.body && phpResp.body.ok)
                ? '✅ Fallback via PHP ativado: IP registrado e persistido no servidor Apache.'
                : ((!writable && phpErr) ? `⚠️ Ambiente read-only. Tentativa de fallback PHP falhou: ${phpErr}` : '');
            const finalWritable = writeOk || (!!(phpResp && phpResp.body && phpResp.body.ok));
            const finalNote = finalWritable
                ? (fallbackNote || noteReadOnly || 'Autenticado com sucesso. IP adicionado à lista de admins (local).')
                : ((phpErr ? `Falha no fallback PHP: ${phpErr}. ` : '') + (writeErr ? `Falha local: ${writeErr}. ` : '') + noteReadOnly);
            const merged = Object.assign(
                { ok: true, authenticated: true, clientIp, writable: finalWritable, note: finalNote },
                (phpResp && phpResp.body) ? phpResp.body : {}
            );
            return respJson(res, merged, 200);
        }

        if (action === 'save_config') {
            const pixKey = String(input.pixKey || '').trim();
            const apiCookie = String(input.apiCookie || '').trim();
            if (!pixKey) {
                return respJson(res, { ok: false, error: 'Chave PIX inválida.' }, 400);
            }
            let writeOk = writable;
            let writeErr = '';
            if (writable) {
                try {
                    writeJsonSafe(pixConfigPath, { pixKey, apiCookie });
                    const verify = readJsonSafe(pixConfigPath, null);
                    if (!verify || verify.pixKey !== pixKey || String(verify.apiCookie || '') !== apiCookie) {
                        writeOk = false;
                        writeErr = 'verificação pós-escrita falhou (arquivo não corresponde).';
                    }
                } catch (e) {
                    writeOk = false;
                    writeErr = String(e && e.message || e);
                }
            }
            let phpResp = null;
            let phpErr = '';
            if (!writeOk) {
                try {
                    phpResp = await fallbackToPhp(req, input, { action: 'save_config', password, pixKey, apiCookie });
                    if (phpResp && phpResp.body && phpResp.body.ok) writeOk = true;
                } catch (e) {
                    phpErr = String(e && e.message || e);
                }
            }
            const fallbackNote = (!writable && phpResp && phpResp.body && phpResp.body.ok)
                ? '✅ Fallback via PHP ativado: Configurações salvas permanentemente no servidor Apache (pix_config.json).'
                : ((!writable && phpErr) ? `⚠️ Ambiente read-only. Tentativa de fallback PHP falhou: ${phpErr}` : '');
            const finalWritable = writeOk || (!!(phpResp && phpResp.body && phpResp.body.ok));
            const baseNote = finalWritable
                ? (fallbackNote || noteReadOnly || 'Configurações salvas.')
                : ((phpErr ? `Falha no fallback PHP: ${phpErr}. ` : '') + (writeErr ? `Falha local: ${writeErr}. ` : '') + noteReadOnly);
            const merged = Object.assign(
                { ok: finalWritable, writable: finalWritable, pixKey, hasApiCookie: !!apiCookie, note: baseNote },
                (phpResp && phpResp.body) ? phpResp.body : {}
            );
            if (!finalWritable && !merged.error) {
                merged.error = writeErr || phpErr || 'Não foi possível salvar (ambiente read-only).';
            }
            return respJson(res, merged, finalWritable ? 200 : 500);
        }

        if (action === 'reset_stats') {
            let writeOk = writable;
            let writeErr = '';
            if (writable) {
                try {
                    writeJsonSafe(pixLogPath, []);
                    writeJsonSafe(searchLogPath, []);
                    writeJsonSafe(clickStatsPath, { consultar_clicks: 0, enter_clicks: 0 });
                    writeJsonSafe(pixLastPath, {});
                } catch (e) {
                    writeOk = false;
                    writeErr = String(e && e.message || e);
                }
            }
            let phpResp = null;
            let phpErr = '';
            if (!writeOk) {
                try {
                    phpResp = await fallbackToPhp(req, input, { action: 'reset_stats', password });
                    if (phpResp && phpResp.body && phpResp.body.ok) writeOk = true;
                } catch (e) {
                    phpErr = String(e && e.message || e);
                }
            }
            const fallbackNote = (!writable && phpResp && phpResp.body && phpResp.body.ok)
                ? '✅ Fallback via PHP ativado: Logs e estatísticas limpos no servidor Apache.'
                : ((!writable && phpErr) ? `⚠️ Ambiente read-only. Tentativa de fallback PHP falhou: ${phpErr}` : '');
            const finalWritable = writeOk || (!!(phpResp && phpResp.body && phpResp.body.ok));
            const baseNote = finalWritable
                ? (fallbackNote || 'Todos os logs e estatísticas foram limpos.')
                : ((phpErr ? `Falha no fallback PHP: ${phpErr}. ` : '') + (writeErr ? `Falha local: ${writeErr}. ` : '') + noteReadOnly);
            const merged = Object.assign(
                { ok: finalWritable, writable: finalWritable, note: baseNote },
                (phpResp && phpResp.body) ? phpResp.body : {}
            );
            if (!finalWritable && !merged.error) {
                merged.error = writeErr || phpErr || 'Não foi possível limpar (ambiente read-only).';
            }
            return respJson(res, merged, finalWritable ? 200 : 500);
        }

        if (action === 'toggle_pix_mode') {
            const target = String(input.mode || 'desativo').trim().toLowerCase();
            const validModes = ['ativo', 'desativo'];
            if (!validModes.includes(target)) {
                return respJson(res, { ok: false, error: 'Modo inválido.' }, 400);
            }
            let writeOk = writable;
            let writeErr = '';
            if (writable) {
                try {
                    fs.writeFileSync(pixModePath, target, 'utf8');
                } catch (e) {
                    writeOk = false;
                    writeErr = String(e && e.message || e);
                }
            }
            let phpResp = null;
            let phpErr = '';
            if (!writeOk) {
                try {
                    phpResp = await fallbackToPhp(req, input, { action: 'toggle_pix_mode', password, mode: target });
                    if (phpResp && phpResp.body && phpResp.body.ok) writeOk = true;
                } catch (e) {
                    phpErr = String(e && e.message || e);
                }
            }
            const fallbackNote = (!writable && phpResp && phpResp.body && phpResp.body.ok)
                ? `✅ Fallback via PHP ativado: Modo PIX alterado para ${target} no servidor Apache.`
                : ((!writable && phpErr) ? `⚠️ Ambiente read-only. Tentativa de fallback PHP falhou: ${phpErr}` : '');
            const finalWritable = writeOk || (!!(phpResp && phpResp.body && phpResp.body.ok));
            const baseNote = finalWritable
                ? (fallbackNote || `Modo PIX alterado para: ${target}.`)
                : ((phpErr ? `Falha no fallback PHP: ${phpErr}. ` : '') + (writeErr ? `Falha local: ${writeErr}. ` : '') + noteReadOnly);
            const merged = Object.assign(
                { ok: finalWritable, writable: finalWritable, mode: target, note: baseNote },
                (phpResp && phpResp.body) ? phpResp.body : {}
            );
            if (!finalWritable && !merged.error) {
                merged.error = writeErr || phpErr || 'Não foi possível salvar modo (ambiente read-only).';
            }
            return respJson(res, merged, finalWritable ? 200 : 500);
        }

        return respJson(res, { ok: false, error: 'Ação desconhecida: ' + action }, 400);
    } catch (err) {
        console.error('admin_action error:', err);
        return respJson(res, { ok: false, error: String(err && err.message || err) }, 500);
    }
};
