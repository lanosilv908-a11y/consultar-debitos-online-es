const { ROOT, getRemoteIp } = require('../lib/config');
const { respJson, readJsonFile } = require('../lib/format');

module.exports = async function handler(req, res) {
    try {
        const ip = getRemoteIp(req);
        const adminList = readJsonFile(ROOT + '/admin_ips.json', []);
        const isAdmin = Array.isArray(adminList) && adminList.includes(ip);
        return respJson(res, { isAdmin, ip });
    } catch (err) {
        console.error('check_admin error:', err);
        return respJson(res, { isAdmin: false, error: 'internal' }, 500);
    }
};
