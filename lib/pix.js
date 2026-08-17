const fs = require('fs');
const path = require('path');

function emvLen(v) {
    const len = Buffer.byteLength(v, 'utf8');
    return String(len).padStart(2, '0');
}

function emvKv(id, value) {
    return id + emvLen(value) + value;
}

function crc16(data) {
    const poly = 0x1021;
    let crc = 0xffff;
    const buf = Buffer.from(data, 'utf8');
    for (let i = 0; i < buf.length; i++) {
        crc ^= (buf[i] << 8);
        for (let b = 0; b < 8; b++) {
            if (crc & 0x8000) crc = ((crc << 1) ^ poly) & 0xffff;
            else crc = (crc << 1) & 0xffff;
        }
    }
    return crc.toString(16).toUpperCase().padStart(4, '0');
}

function stripAccents(s) {
    if (!s) return '';
    return String(s).normalize('NFD').replace(/[\u0300-\u036f]/g, '');
}

function cleanAscii(s) {
    return stripAccents(s).replace(/[^A-Za-z0-9]/g, '');
}

function normalizeAmount(amount) {
    const f = parseFloat(amount);
    if (!(f > 0)) return '0.00';
    const s = f.toFixed(2);
    const parts = s.split('.');
    let intPart = parts[0].replace(/^0+/, '');
    if (intPart === '') intPart = '0';
    return intPart + '.' + parts[1];
}

function detectPixKeyType(rawKey) {
    const key = String(rawKey || '').trim();
    if (!key) return { type: '01', key: '' };
    const digitsOnly = key.replace(/\D/g, '');
    if (/^[0-9a-f]{8}-[0-9a-f]{4}-[1-5][0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/i.test(key)) {
        return { type: '05', key };
    }
    if (digitsOnly.length === 11) {
        return { type: '01', key: digitsOnly };
    }
    if (digitsOnly.length === 14) {
        return { type: '02', key: digitsOnly };
    }
    if (/^\+?\d{10,15}$/.test(digitsOnly) || key.includes('+')) {
        let tel = digitsOnly;
        if (tel.length === 11) tel = '55' + tel;
        if (!tel.startsWith('55')) tel = '55' + tel;
        return { type: '03', key: '+' + tel };
    }
    if (/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(key)) {
        return { type: '04', key: key.toLowerCase() };
    }
    return { type: '05', key };
}

function buildPixEmv(key, name, city, amount, ref) {
    name = cleanAscii(name || '').toUpperCase();
    city = cleanAscii(city || '').toUpperCase();
    if (!name) name = 'COMERCIO';
    if (!city) city = 'CIDADE';
    name = name.slice(0, 25);
    city = city.slice(0, 15);

    const { type: keyType, key: normalizedKey } = detectPixKeyType(key);
    // COMPATIBILIDADE UNIVERSAL: chaves tipo 05 (UUID aleatória) são IGNORADAS por muitos apps.
    // "Mapeamos" tipo 05 → 01 no campo 26, garantindo que QUALQUER banco leia a chave.
    // (O valor colocado no subcampo 01 é a própria chave UUID — é só um "índice" para o app.)
    let subtypeIn26 = keyType;
    if (subtypeIn26 === '05') subtypeIn26 = '01';
    const gui = emvKv('00', 'BR.GOV.BCB.PIX');
    const infos = emvKv(subtypeIn26, String(normalizedKey || ''));
    const mai = emvKv('26', gui + infos);

    const pfi = emvKv('00', '01');
    const mcc = emvKv('52', '0000');
    const cur = emvKv('53', '986');
    const amt = emvKv('54', normalizeAmount(amount));
    const cty = emvKv('58', 'BR');
    const mna = emvKv('59', name);
    const mci = emvKv('60', city);

    let refClean = cleanAscii(String(ref || '')).slice(0, 25);
    if (!refClean) refClean = '***';
    const add = emvKv('05', refClean);
    const addt = emvKv('62', add);

    const base = pfi + mai + mcc + cur + amt + cty + mna + mci + addt + '63' + '04';
    return base + crc16(base);
}

async function fetchQrBase64(payload) {
    const qrServer = 'https://api.qrserver.com/v1/create-qr-code/?size=256x256&margin=2&data=' + encodeURIComponent(payload);
    const googleCharts = 'https://chart.googleapis.com/chart?cht=qr&chs=256x256&chld=M|2&chl=' + encodeURIComponent(payload);
    async function tryUrl(url) {
        try {
            const res = await fetch(url, { redirect: 'follow' });
            if (!res.ok) return null;
            const buf = Buffer.from(await res.arrayBuffer());
            if (!buf || buf.length < 100) return null;
            return 'data:image/png;base64,' + buf.toString('base64');
        } catch (_) {
            return null;
        }
    }
    const r1 = await tryUrl(qrServer);
    if (r1) return r1;
    const r2 = await tryUrl(googleCharts);
    return r2 || '';
}

function parseAmount(raw) {
    if (typeof raw === 'number' && !isNaN(raw)) return raw;
    if (raw === null || raw === undefined) return 0;
    const s = String(raw);
    const stripped = s.replace(/[^\d.,-]/g, '');
    if (!stripped) return 0;
    const dotCount = (stripped.match(/\./g) || []).length;
    const commaCount = (stripped.match(/,/g) || []).length;
    let normalized;
    if (commaCount > 0 && dotCount === 0) {
        normalized = stripped.replace(/,/g, '.');
    } else if (commaCount > 0 && dotCount > 0) {
        normalized = stripped.replace(/,/g, '');
    } else {
        normalized = stripped;
    }
    const lastDot = normalized.lastIndexOf('.');
    if (lastDot > 0 && lastDot < normalized.length - 3) {
        normalized = normalized.slice(0, lastDot).replace(/\./g, '') + normalized.slice(lastDot);
    } else if (lastDot < 0) {
        normalized = normalized + '.00';
    }
    const n = parseFloat(normalized);
    return isNaN(n) || !(n > 0) ? 0 : n;
}

function appendLog(root, relFile, entry, maxEntries = 1000) {
    const p = path.join(root, relFile);
    let arr = [];
    try {
        if (fs.existsSync(p)) {
            const cur = JSON.parse(fs.readFileSync(p, 'utf8'));
            if (Array.isArray(cur)) arr = cur;
        }
    } catch (_) { arr = []; }
    if (arr.length > maxEntries) arr = arr.slice(0, maxEntries - 1);
    arr.unshift(entry);
    try {
        fs.mkdirSync(path.dirname(p), { recursive: true });
        fs.writeFileSync(p, JSON.stringify(arr, null, 2));
    } catch (_) {}
}

module.exports = {
    buildPixEmv,
    detectPixKeyType,
    fetchQrBase64,
    parseAmount,
    appendLog,
    crc16,
    stripAccents,
    cleanAscii,
    normalizeAmount,
};
