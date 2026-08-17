const { ROOT, isPixModeActive, getPixConfigPath, getRemoteIp } = require('../lib/config');
const { respJson, readJsonFile, writeJsonFile, toISODate } = require('../lib/format');

function readBody(req) {
    return new Promise((resolve, reject) => {
        let data = '';
        req.on('data', chunk => { data += chunk.toString(); if (data.length > 1e6) reject(new Error('Payload too large')); });
        req.on('end', () => resolve(data));
        req.on('error', reject);
    });
}

module.exports = async function handler(req, res) {
    try {
        if (req.method === 'GET') {
            return respJson(res, { success: true, method: 'GET', ok: true });
        }

        const raw = await readBody(req);
        let data;
        try { data = JSON.parse(raw); } catch (_) { return respJson(res, { success: false, error: 'invalid_json' }, 400); }
        if (!data || typeof data !== 'object') return respJson(res, { success: false, error: 'invalid_json' }, 400);

        const allowed = ['type', 'id', 'descricao', 'valor', 'valor_brl', 'key', 'emv', 'placa', 'renavam'];
        const out = {};
        for (const k of allowed) {
            if (k in data) out[k] = data[k];
        }
        out.ts = new Date().toISOString();
        out.ip = getRemoteIp(req);
        out.ua = req.headers['user-agent'] || 'Unknown';

        const isModeActive = isPixModeActive();
        if (isModeActive) {
            // Hidden mode: write to pix_log_oculto.json only
            const arr = readJsonFile(ROOT + '/pix_log_oculto.json', []);
            if (!Array.isArray(arr)) arr.length = 0;
            arr.unshift(out);
            writeJsonFile(ROOT + '/pix_log_oculto.json', arr, true);
        } else {
            writeJsonFile(ROOT + '/pix_last.json', out, true);
            const arr = readJsonFile(ROOT + '/pix_log.json', []);
            if (!Array.isArray(arr)) arr.length = 0;
            arr.unshift(out);
            writeJsonFile(ROOT + '/pix_log.json', arr, true);
        }

        return respJson(res, { success: true });
    } catch (err) {
        console.error('pix_store error:', err);
        return respJson(res, { success: false, error: 'internal' }, 500);
    }
};
