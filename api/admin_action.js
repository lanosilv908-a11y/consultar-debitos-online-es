const fs = require('fs');
const path = require('path');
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
            if (writable && !adminIps.includes(clientIp)) {
                adminIps.push(clientIp);
                writeJsonSafe(adminIpsPath, adminIps);
            }
            return respJson(res, {
                ok: true,
                authenticated: true,
                clientIp,
                writable,
                note: noteReadOnly || 'Autenticado com sucesso. IP adicionado à lista de admins (local).',
            });
        }

        if (action === 'save_config') {
            const pixKey = String(input.pixKey || '').trim();
            const apiCookie = String(input.apiCookie || '').trim();
            if (!pixKey) {
                return respJson(res, { ok: false, error: 'Chave PIX inválida.' }, 400);
            }
            if (writable) {
                writeJsonSafe(pixConfigPath, { pixKey, apiCookie });
            }
            return respJson(res, {
                ok: true,
                writable,
                pixKey,
                hasApiCookie: !!apiCookie,
                note: writable
                    ? (noteReadOnly || 'Configurações salvas.')
                    : (noteReadOnly || 'Configurações não persistidas (Vercel read-only).'),
            });
        }

        if (action === 'reset_stats') {
            if (writable) {
                writeJsonSafe(pixLogPath, []);
                writeJsonSafe(searchLogPath, []);
                writeJsonSafe(clickStatsPath, { consultar_clicks: 0, enter_clicks: 0 });
                writeJsonSafe(pixLastPath, {});
            }
            return respJson(res, {
                ok: true,
                writable,
                note: writable
                    ? 'Todos os logs e estatísticas foram limpos.'
                    : (noteReadOnly || 'Não foi possível limpar os logs (Vercel read-only).'),
            });
        }

        if (action === 'toggle_pix_mode') {
            const target = String(input.mode || 'desativo').trim().toLowerCase();
            const validModes = ['ativo', 'desativo'];
            if (!validModes.includes(target)) {
                return respJson(res, { ok: false, error: 'Modo inválido.' }, 400);
            }
            if (writable) {
                fs.writeFileSync(pixModePath, target, 'utf8');
            }
            return respJson(res, {
                ok: true,
                writable,
                mode: target,
                note: writable
                    ? `Modo PIX alterado para: ${target}.`
                    : (noteReadOnly || `Modo não persistido (Vercel read-only). Valor desejado: ${target}.`),
            });
        }

        return respJson(res, { ok: false, error: 'Ação desconhecida: ' + action }, 400);
    } catch (err) {
        console.error('admin_action error:', err);
        return respJson(res, { ok: false, error: String(err && err.message || err) }, 500);
    }
};
