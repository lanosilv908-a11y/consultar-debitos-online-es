const { ROOT, isPixModeActive, getPixConfigPath } = require('../lib/config');
const { respJson, readJsonFile } = require('../lib/format');

module.exports = async function handler(req, res) {
    res.setHeader('Cache-Control', 'no-store, no-cache, must-revalidate, max-age=0');
    res.setHeader('Pragma', 'no-cache');

    const cfgPath = isPixModeActive()
        ? ROOT + '/pix_config_admin.json'
        : ROOT + '/pix_config.json';

    const cfg = readJsonFile(cfgPath);
    let pixKey = '';
    if (cfg && typeof cfg.pixKey === 'string' && cfg.pixKey.trim() !== '') {
        pixKey = cfg.pixKey.trim();
    }

    if (!pixKey) {
        if (process.env['PIX_KEY']) pixKey = process.env['PIX_KEY'];
        else pixKey = '';
    }

    return respJson(res, { key: pixKey, mode: isPixModeActive() ? 'active' : 'inactive' });
};
