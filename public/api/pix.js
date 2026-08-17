const { ROOT, getPixKey, getRemoteIp } = require('../lib/config');
const { buildPixEmv, fetchQrBase64, parseAmount, appendLog } = require('../lib/pix');
const { respJson } = require('../lib/format');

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
    if (!raw || raw === '') {
        const url = new URL(fallbackUrl || 'http://localhost/');
        const o = {};
        for (const [k, v] of url.searchParams.entries()) o[k] = v;
        return o;
    }
    try {
        const o = JSON.parse(raw);
        if (o && typeof o === 'object') return o;
    } catch (_) { }
    const q = new URLSearchParams(raw);
    const o = {};
    for (const [k, v] of q.entries()) o[k] = v;
    return o;
}

module.exports = async function handler(req, res) {
    try {
        const raw = await readBody(req);
        const input = parseInput(raw, 'http://localhost' + (req.url || ''));

        const valorRaw = input.valor ?? 0;
        const descricao = String(input.descricao ?? '').trim();
        const renavam = String(input.renavam ?? '').trim();
        const placa = String(input.placa ?? '').trim();

        const pixKey = getPixKey();
        const valor = parseAmount(valorRaw);
        if (!(valor > 0)) return respJson(res, { error: 'Valor inválido' }, 400);

        const amountNumber = valor.toFixed(2);
        const reference = String(Date.now());
        const code = buildPixEmv(pixKey, 'DETRANES', 'ESPIRITOSANTO', amountNumber, reference);
        const b64 = await fetchQrBase64(code);

        appendLog(ROOT, 'pix_log.json', {
            ts: new Date().toISOString(),
            ip: getRemoteIp(req),
            ua: req.headers['user-agent'] || 'Unknown',
            descricao,
            valor,
            key: pixKey,
            renavam,
            placa,
            reference,
        }, 1000);

        return respJson(res, { code, qrcode_base64: b64, reference });
    } catch (err) {
        console.error('pix error:', err);
        return respJson(res, { error: 'Falha interna' }, 500);
    }
};
