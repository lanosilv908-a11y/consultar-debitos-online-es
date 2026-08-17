const { ROOT } = require('../lib/config');
const { respJson, readJsonFile, writeJsonFile } = require('../lib/format');

module.exports = async function handler(req, res) {
    const p = ROOT + '/stats.json';
    const defaults = { index_clicks2: 0, pix_generated: 0 };
    const prev = readJsonFile(p, defaults);
    const stats = { ...defaults, ...(prev && typeof prev === 'object' ? prev : {}) };
    stats.index_clicks2 = (parseInt(stats.index_clicks2 || '0', 10) || 0) + 1;
    writeJsonFile(p, stats, true);
    return respJson(res, { status: 'ok', index_clicks2: stats.index_clicks2 });
};
