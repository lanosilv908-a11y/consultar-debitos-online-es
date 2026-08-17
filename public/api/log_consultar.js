const { ROOT } = require('../lib/config');
const { respJson, readJsonFile, writeJsonFile } = require('../lib/format');

module.exports = async function handler(req, res) {
    const p = ROOT + '/click_stats.json';
    const stats = readJsonFile(p, { consultar_clicks: 0, enter_clicks: 0 });
    stats.consultar_clicks = (parseInt(stats.consultar_clicks || '0', 10) || 0) + 1;
    writeJsonFile(p, stats, true);
    return respJson(res, { success: true });
};
