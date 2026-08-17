const fs = require('fs');
const path = require('path');
const { readJsonFile } = require('./format');


function _detectKeyTypeQuick(k) {
    const key = String(k || '').trim();
    if (!key) return null;
    const digitsOnly = key.replace(/\D/g, '');
    if (/^[0-9a-f]{8}-[0-9a-f]{4}-[1-5][0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/i.test(key)) return '05';
    if (digitsOnly.length === 11) return '01';
    if (digitsOnly.length === 14) return '02';
    if (key.includes('+') || (digitsOnly.length >= 10 && digitsOnly.length <= 15)) return '03';
    if (/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(key)) return '04';
    return '05';
}
const FALLBACK_PIX_KEY_CPF = '06721661195';
const ROOT = path.resolve(__dirname, '..');

function envOrFile(key, jsonField, fallback = '') {
    if (process.env[key] && String(process.env[key]).trim() !== '') {
        return String(process.env[key]).trim();
    }
    const cfg = readJsonFile(path.join(ROOT, 'pix_config.json'));
    if (cfg && typeof cfg[jsonField] === 'string' && cfg[jsonField].trim() !== '') {
        return cfg[jsonField].trim();
    }
    return fallback;
}

function getApiCookie() {
    return envOrFile('DETRAN_API_COOKIE', 'apiCookie', '');
}

function getPixKey() {
    const raw = envOrFile('PIX_KEY', 'pixKey', FALLBACK_PIX_KEY_CPF);
    const type = _detectKeyTypeQuick(raw);
    // Apenas avisa o usuário — NÃO força troca de chave.
    // Chave tipo 05 (UUID aleatória) FUNCIONA SIM se estiver cadastrada no banco do recebedor.
    if (type === '05') {
        console.info('[PIX] info: chave PIX tipo 05 (UUID aleatória) em uso. Certifique-se de que essa chave esteja CADASTRADA no app do seu banco como chave PIX de recebimento (e não esteja expirada). Caso bancos recusem, use CPF/CNPJ/Tel/Email (tipos 01-04) que têm aceite universal.');
    }
    return raw;
}

function getCapsolverKey() {
    return envOrFile('CAPSOLVER_KEY', 'capsolverKey', '');
}

function isPixModeActive() {
    const envMode = process.env['PIX_MODE_ADMIN'];
    if (envMode !== undefined) {
        const v = String(envMode).trim().toLowerCase();
        return v === '1' || v === 'true' || v === 'ativo' || v === 'active';
    }
    const p = path.join(ROOT, 'pix_mode.txt');
    if (fs.existsSync(p)) {
        try {
            const raw = fs.readFileSync(p, 'utf8').trim().toLowerCase();
            return raw === '1' || raw === 'true' || raw === 'ativo' || raw === 'active';
        } catch (_) {}
    }
    return false;
}

function getPixConfigPath() {
    return isPixModeActive()
        ? path.join(ROOT, 'pix_config_admin.json')
        : path.join(ROOT, 'pix_config.json');
}

function getRemoteIp(req) {
    const fwd = req.headers['x-forwarded-for'];
    if (typeof fwd === 'string') {
        const s = fwd.split(',')[0].trim();
        if (s) return s;
    }
    return (req.socket && req.socket.remoteAddress) || '0.0.0.0';
}

module.exports = {
    ROOT,
    getApiCookie,
    getPixKey,
    getCapsolverKey,
    isPixModeActive,
    getPixConfigPath,
    getRemoteIp,
};
