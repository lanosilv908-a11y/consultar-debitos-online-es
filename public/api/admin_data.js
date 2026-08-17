const fs = require('fs');
const path = require('path');
const { ROOT, getPixKey, getRemoteIp } = require('../lib/config');
const { respJson } = require('../lib/format');
const { readJsonFile } = require('../lib/format');

const ADMIN_PASSWORD_HASH_SHA256_PLACEHOLDER = '@praia';

function fileExists(p) {
    try { return fs.existsSync(p); } catch (_) { return false; }
}

function readJsonSafe(p, fallback) {
    try {
        if (!fileExists(p)) return fallback;
        const raw = fs.readFileSync(p, 'utf8');
        return JSON.parse(raw);
    } catch (_) { return fallback; }
}

function brl(v) {
    const n = Number(v || 0);
    return 'R$ ' + n.toLocaleString('pt-BR', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
}

function parseUa(ua) {
    const s = String(ua || '');
    let device = 'Desktop';
    let icon = '🖥️';
    if (/(android|iphone|ipad|mobile)/i.test(s)) { device = 'Celular'; icon = '📱'; }
    else if (/tablet/i.test(s)) { device = 'Tablet'; icon = '📱'; }
    let browser = 'Desconhecido';
    if (/chrome/i.test(s) && !/edge/i.test(s)) browser = 'Chrome';
    else if (/firefox/i.test(s)) browser = 'Firefox';
    else if (/safari/i.test(s) && !/chrome/i.test(s)) browser = 'Safari';
    else if (/edge/i.test(s)) browser = 'Edge';
    else if (/opera|opr/i.test(s)) browser = 'Opera';
    else if (/msie|trident/i.test(s)) browser = 'IE';
    return { type: device, browser, icon };
}

function timeAgo(iso) {
    if (!iso) return 'agora';
    const diff = Date.now() - new Date(iso).getTime();
    const mins = Math.floor(diff / 60000);
    if (mins < 1) return 'agora mesmo';
    if (mins < 60) return `${mins} min atrás`;
    const hrs = Math.floor(mins / 60);
    if (hrs < 24) return `${hrs}h atrás`;
    const d = Math.floor(hrs / 24);
    return `${d}d atrás`;
}

module.exports = async function handler(req, res) {
    try {
        const pixLogPath = path.join(ROOT, 'pix_log.json');
        const searchLogPath = path.join(ROOT, 'search_log.json');
        const clickStatsPath = path.join(ROOT, 'click_stats.json');
        const pixConfigPath = path.join(ROOT, 'pix_config.json');
        const pixModePath = path.join(ROOT, 'pix_mode.txt');
        const cookieStatusPath = path.join(ROOT, 'cookie_status.json');
        const adminIpsPath = path.join(ROOT, 'admin_ips.json');

        const pixEntries = (readJsonSafe(pixLogPath, []) || []).sort((a, b) =>
            new Date(b.ts || 0) - new Date(a.ts || 0)
        );
        const searchEntries = (readJsonSafe(searchLogPath, []) || []).sort((a, b) =>
            new Date(b.ts || 0) - new Date(a.ts || 0)
        );
        const clickStats = readJsonSafe(clickStatsPath, { consultar_clicks: 0, enter_clicks: 0 }) || {};
        const pixCfg = readJsonSafe(pixConfigPath, { pixKey: '', apiCookie: '' }) || {};
        const cookieStatus = readJsonSafe(cookieStatusPath, {}) || {};
        const adminIps = readJsonSafe(adminIpsPath, []) || [];
        let pixModeText = 'desativo';
        try {
            if (fileExists(pixModePath)) pixModeText = (fs.readFileSync(pixModePath, 'utf8') || '').trim();
        } catch (_) {}

        const totalPixValue = pixEntries.reduce((s, p) => s + Number(p.valor || 0), 0);
        const uniqueIps = {};
        for (const s of searchEntries) if (s.ip) uniqueIps[s.ip] = true;
        for (const p of pixEntries) if (p.ip) uniqueIps[p.ip] = true;
        const clientIp = getRemoteIp(req);

        const pixEntriesDecorated = pixEntries.slice(0, 50).map(p => {
            const ua = parseUa(p.ua || '');
            return {
                ts: p.ts,
                dateStr: p.ts ? new Date(p.ts).toLocaleString('pt-BR') : '',
                timeAgo: timeAgo(p.ts),
                placa: (p.placa || 'N/A').toUpperCase(),
                renavam: p.renavam || 'N/A',
                descricao: p.descricao || '',
                valor: Number(p.valor || 0),
                valorBrl: brl(p.valor || 0),
                key: p.key || (pixCfg.pixKey || ''),
                ip: p.ip || 'N/A',
                uaType: ua.type,
                uaBrowser: ua.browser,
                uaIcon: ua.icon,
                reference: p.reference || '',
            };
        });

        const searchEntriesDecorated = searchEntries.slice(0, 50).map(s => {
            const ua = parseUa(s.ua || '');
            return {
                ts: s.ts,
                timeAgo: timeAgo(s.ts),
                dateStr: s.ts ? new Date(s.ts).toLocaleString('pt-BR') : '',
                plate: (s.plate || s.placa || '-').toUpperCase(),
                renavam: s.renavam || '-',
                success: !!s.success,
                error: s.error || '',
                pixKey: s.pixKey || (pixCfg.pixKey || ''),
                ip: s.ip || 'N/A',
                uaType: ua.type,
                uaBrowser: ua.browser,
                uaIcon: ua.icon,
            };
        });

        return respJson(res, {
            ok: true,
            stats: {
                totalPixValue: Number(totalPixValue || 0),
                totalPixValueBrl: brl(totalPixValue),
                pixCount: pixEntries.length,
                searchCount: searchEntries.length,
                uniqueVisitors: Object.keys(uniqueIps).length,
                enterClicks: Number(clickStats.enter_clicks || 0),
                consultarClicks: Number(clickStats.consultar_clicks || 0),
            },
            pixCfg: {
                pixKey: pixCfg.pixKey || '',
                apiCookie: pixCfg.apiCookie || '',
            },
            pixMode: pixModeText === '' ? 'desativo' : pixModeText,
            cookieStatus,
            pixEntries: pixEntriesDecorated,
            searchEntries: searchEntriesDecorated,
            clientIp,
            isAdminIp: Array.isArray(adminIps) && adminIps.includes(clientIp),
            adminIps: Array.isArray(adminIps) ? adminIps : [],
            now: new Date().toISOString(),
            notice: {
                kind: (pixEntries.length === 0 && searchEntries.length === 0) ? 'info' : 'ok',
                text: (pixEntries.length === 0 && searchEntries.length === 0)
                    ? 'Nenhum registro encontrado ainda. Faça consultas e gere PIXs para popular os logs.'
                    : `Dashboard carregado. ${pixEntries.length} PIX + ${searchEntries.length} buscas.`,
            },
        });
    } catch (err) {
        console.error('admin_data error:', err);
        return respJson(res, { ok: false, error: String(err && err.message || err) }, 500);
    }
};
