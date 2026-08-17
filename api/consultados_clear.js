const { ROOT } = require('../lib/config');
const { respJson, readJsonFile, writeJsonFile } = require('../lib/format');

module.exports = async function handler(req, res) {
    if (req.method && req.method !== 'POST') {
        res.status(405);
        return respJson(res, { error: 'method_not_allowed' }, 405);
    }
    writeJsonFile(ROOT + '/consultados_log.json', [], true);
    return respJson(res, { success: true });
};
