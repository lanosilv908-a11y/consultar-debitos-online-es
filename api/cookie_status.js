const fs = require('fs');
const path = require('path');
const { ROOT, getApiCookie, getRemoteIp } = require('../lib/config');
const { respJson, readJsonFile, writeJsonFile, toISODate } = require('../lib/format');

function saveCookieStatus(valido, mensagem = '') {
    const statusPath = path.join(ROOT, 'cookie_status.json');
    const existing = readJsonFile(statusPath);
    const now = toISODate();
    const status = {
        valido: !!valido,
        mensagem: mensagem || '',
        ultima_verificacao: now,
        ultimo_sucesso: null,
        ultima_falha: null,
    };
    if (existing && typeof existing === 'object') {
        if (valido) {
            status.ultimo_sucesso = now;
            status.ultima_falha = existing.ultima_falha ?? null;
        } else {
            status.ultima_falha = now;
            status.ultimo_sucesso = existing.ultimo_sucesso ?? null;
        }
    } else {
        if (valido) status.ultimo_sucesso = now;
        else status.ultima_falha = now;
    }
    writeJsonFile(statusPath, status, true);
    return status;
}

async function testarCookieRealtime() {
    const cookie = getApiCookie();
    if (!cookie) {
        saveCookieStatus(false, 'Nenhum cookie configurado no painel.');
        return { valido: false, mensagem: 'Nenhum cookie configurado.' };
    }
    const url = 'https://servicos.detrannet.es.gov.br/CentralVeiculo?Servico=DossieConsolidadoVeiculo';
    const headers = {
        'Accept': 'text/html,application/xhtml+xml,application/xml;q=0.9,image/avif,image/webp,image/apng,*/*;q=0.8',
        'Accept-Language': 'pt-BR,pt;q=0.9,en-US;q=0.8,en;q=0.7',
        'Connection': 'keep-alive',
        'Cookie': cookie,
        'Host': 'servicos.detrannet.es.gov.br',
        'User-Agent': 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/146.0.0.0 Safari/537.36',
    };
    try {
        const controller = new AbortController();
        const t = setTimeout(() => controller.abort(), 30000);
        const res = await fetch(url, { headers, redirect: 'manual', signal: controller.signal });
        clearTimeout(t);
        const body = await res.text();
        const hasLogin = /(login|logon|sair|sessão|session|expir|autentic|401|403|unauthor)/i.test(body) || res.status === 401 || res.status === 403 || res.status === 302 || res.status === 301;
        const hasToken = /__RequestVerificationToken/.test(body);
        const valido = !hasLogin || hasToken;
        saveCookieStatus(valido, valido ? 'Cookie válido e sessão ativa.' : 'Cookie inválido ou sessão expirada.');
        return {
            valido,
            status_http: res.status,
            tem_token: hasToken,
            redirecionou: res.status >= 300 && res.status < 400,
            mensagem: valido ? 'Cookie válido.' : 'Cookie inválido.',
        };
    } catch (err) {
        saveCookieStatus(false, 'Falha ao contactar DETRAN: ' + (err.message || String(err)));
        return { valido: false, mensagem: 'Erro de rede ao validar cookie.' };
    }
}

module.exports = async function handler(req, res) {
    try {
        const url = new URL(req.url || '/', 'http://localhost/');
        const force = (url.searchParams.get('force') || '').toLowerCase() === '1';
        const now = Date.now();
        const statusPath = path.join(ROOT, 'cookie_status.json');
        let status = readJsonFile(statusPath);
        const fresh = status && typeof status.ultima_verificacao === 'string'
            ? ((now - new Date(status.ultima_verificacao.replace(' ', 'T') + '-03:00').getTime()) < 5 * 60 * 1000)
            : false;
        if (force || !status || !fresh) {
            status = await testarCookieRealtime();
        } else {
            status.cached = true;
        }
        return respJson(res, {
            success: true,
            ...(typeof status === 'object' ? status : {}),
            testado_em: new Date().toISOString(),
        });
    } catch (err) {
        console.error('cookie_status error:', err);
        return respJson(res, { success: false, error: 'internal' }, 500);
    }
};
