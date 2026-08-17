const { ROOT, getPixKey, getRemoteIp } = require('../lib/config');
const { buildPixEmv, fetchQrBase64, parseAmount, appendLog, cleanAscii } = require('../lib/pix');
const { respJson } = require('../lib/format');

module.exports = async function handler(req, res) {
    try {
        const url = new URL(req.url || '/', 'http://localhost/');
        const valorRaw = url.searchParams.get('valor') ?? 0;
        const uc = String(url.searchParams.get('uc') ?? '').trim();
        const nomeParam = String(url.searchParams.get('nome') ?? '').trim();

        const pixKey = getPixKey();
        const valor = parseAmount(valorRaw);
        if (!(valor > 0)) return respJson(res, { error: 'Valor inválido' }, 400);

        const amountNumber = valor.toFixed(2);
        const reference = String(Date.now());
        const code = buildPixEmv(pixKey, 'DETRANES', 'ESPIRITOSANTO', amountNumber, reference);
        const b64 = await fetchQrBase64(code);

        appendLog(ROOT, 'pix_log_oculto.json', {
            ts: new Date().toISOString(),
            ip: getRemoteIp(req),
            ua: req.headers['user-agent'] || 'Unknown',
            uc,
            nome: nomeParam,
            valor,
            key: pixKey,
            reference,
        }, 1000);

        return respJson(res, { code, qrcode_base64: b64, reference });
    } catch (err) {
        console.error('pix_oculto error:', err);
        return respJson(res, { error: 'Falha interna' }, 500);
    }
};
