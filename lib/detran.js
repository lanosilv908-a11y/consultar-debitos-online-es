const fs = require('fs');
const path = require('path');
const { ROOT, getApiCookie, getCapsolverKey } = require('./config');
const { readJsonFile, writeJsonFile, toISODate, respJson } = require('./format');

const UA = 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/146.0.0.0 Safari/537.36';
const BASE = 'https://servicos.detrannet.es.gov.br';

function saveCookieStatus(valido, mensagem = '') {
    const statusPath = path.join(ROOT, 'cookie_status.json');
    const existing = readJsonFile(statusPath) || {};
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

function getCachedTurnstileToken() {
    const p = path.join(ROOT, 'turnstile_cache.json');
    const d = readJsonFile(p);
    if (!d || !d.token || !d.expira_em) return null;
    if (Date.now() / 1000 > Number(d.expira_em || 0)) return null;
    return String(d.token);
}

function cacheTurnstileToken(token, ttlSegundos = 180) {
    const p = path.join(ROOT, 'turnstile_cache.json');
    writeJsonFile(p, {
        token: String(token || ''),
        expira_em: Math.floor(Date.now() / 1000) + Number(ttlSegundos || 180),
        criado_em: toISODate(),
    }, true);
}

let _capsolverLastError = '';
function capsolverLastError() { return _capsolverLastError; }

async function getCapsolverToken(key) {
    _capsolverLastError = '';
    if (!key) {
        _capsolverLastError = 'Chave do Capsolver não configurada (variável CAPSOLVER_KEY ou pix_config.capsolverKey está vazia).';
        return null;
    }
    const url = 'https://api.capsolver.com/createTask';
    const payload = {
        clientKey: key,
        task: {
            type: 'AntiTurnstileTaskProxyLess',
            websiteURL: BASE + '/',
            websiteKey: '0x4AAAAAAAy6XXSbwPTDYHHM',
            metadata: { action: 'login' },
        },
    };
    try {
        const ctl = new AbortController();
        const t = setTimeout(() => ctl.abort(), 120000);
        const res = await fetch(url, {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify(payload),
            signal: ctl.signal,
        });
        clearTimeout(t);
        const r = await res.json().catch(() => null);
        if (!r) {
            _capsolverLastError = 'Capsolver: resposta vazia ao criar task.';
            return null;
        }
        if (r.errorCode || r.errorDescription) {
            _capsolverLastError = 'Capsolver: ' + String(r.errorDescription || r.errorCode || 'Erro ao criar task');
            return null;
        }
        const taskId = r.taskId;
        if (!taskId) {
            _capsolverLastError = 'Capsolver: taskId não retornado no createTask.';
            return null;
        }
        const MAX_POLL_TENTATIVAS = 40;
        const POLL_INTERVALO_MS = 2000;
        for (let tentativas = 0; tentativas < MAX_POLL_TENTATIVAS; tentativas++) {
            await new Promise(r => setTimeout(r, POLL_INTERVALO_MS));
            try {
                const ctl2 = new AbortController();
                const t2 = setTimeout(() => ctl2.abort(), 45000);
                const res2 = await fetch('https://api.capsolver.com/getTaskResult', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json' },
                    body: JSON.stringify({ clientKey: key, taskId }),
                    signal: ctl2.signal,
                });
                clearTimeout(t2);
                const r2 = await res2.json().catch(() => null);
                if (!r2) continue;
                if (r2.errorCode || r2.errorDescription) {
                    _capsolverLastError = 'Capsolver: ' + String(r2.errorDescription || r2.errorCode || 'Erro no getTaskResult');
                    return null;
                }
                if (r2.status === 'ready') {
                    const tok = (r2.solution && r2.solution.token) || null;
                    if (!tok) {
                        _capsolverLastError = 'Capsolver: task pronta mas token não retornado.';
                        return null;
                    }
                    return tok;
                }
                if (r2.status === 'failed') {
                    _capsolverLastError = 'Capsolver: task falhou.';
                    return null;
                }
            } catch (_) {}
        }
        _capsolverLastError = `Capsolver: timeout após ${MAX_POLL_TENTATIVAS} tentativas de polling (${Math.round(MAX_POLL_TENTATIVAS * POLL_INTERVALO_MS / 1000)}s).`;
        return null;
    } catch (e) {
        _capsolverLastError = 'Capsolver: exceção ao obter token: ' + (e.message || String(e));
        return null;
    }
}

function mergeCookies(...cookies) {
    const map = new Map();
    for (const raw of cookies) {
        if (!raw) continue;
        const parts = String(raw).split(/;\s*/);
        for (const p of parts) {
            const idx = p.indexOf('=');
            if (idx < 0) continue;
            const k = p.slice(0, idx).trim();
            const v = p.slice(idx + 1).trim();
            if (k && v) map.set(k, v);
        }
    }
    const out = [];
    for (const [k, v] of map.entries()) out.push(k + '=' + v);
    return out.join('; ');
}

async function fetchCsrfToken(cookie) {
    const url = BASE + '/CentralVeiculo?Servico=DossieConsolidadoVeiculo';
    const headers = {
        'Accept': 'text/html,application/xhtml+xml,application/xml;q=0.9,image/avif,image/webp,image/apng,*/*;q=0.8',
        'Accept-Language': 'pt-BR,pt;q=0.9,en-US;q=0.8,en;q=0.7',
        'Connection': 'keep-alive',
        'Cookie': cookie,
        'Host': 'servicos.detrannet.es.gov.br',
        'User-Agent': UA,
        'Upgrade-Insecure-Requests': '1',
    };
    try {
        const ctl = new AbortController();
        const t = setTimeout(() => ctl.abort(), 30000);
        const res = await fetch(url, { headers, redirect: 'manual', signal: ctl.signal });
        clearTimeout(t);
        const rawSetCookie = res.headers.raw ? res.headers.raw()['set-cookie'] : res.headers.getSetCookie ? res.headers.getSetCookie() : [];
        const extra = rawSetCookie && rawSetCookie.length
            ? rawSetCookie.map(c => { const i = c.indexOf(';'); return (i >= 0 ? c.slice(0, i) : c).trim(); }).join('; ') + ';'
            : '';
        const body = await res.text();
        const m = body.match(/<input[^>]+name=["']__RequestVerificationToken["'][^>]+value=["']([^"']+)/);
        return { csrf: m ? m[1] : '', extraCookie: extra, html: body, status: res.status };
    } catch (e) {
        return { csrf: '', extraCookie: '', html: '', error: e.message || String(e) };
    }
}

async function fetchConsultarVeiculo(placa, renavam, turnstileToken, cookie, csrfToken) {
    const url = BASE + '/CentralVeiculo/ConsultarVeiculo';
    const jsonData = JSON.stringify({
        Servico: 'DossieConsolidadoVeiculo',
        Placa: placa,
        Renavam: renavam,
        TurnstileToken: turnstileToken || '',
    });
    const headers = {
        'Accept': 'application/json, text/html, */*',
        'Accept-Encoding': 'gzip, deflate, br, zstd',
        'Accept-Language': 'pt-BR,pt;q=0.9,en-US;q=0.8,en;q=0.7',
        'Connection': 'keep-alive',
        'Content-Type': 'application/json',
        'Cookie': cookie,
        'Host': 'servicos.detrannet.es.gov.br',
        'Origin': BASE,
        'Referer': BASE + '/CentralVeiculo?Servico=DossieConsolidadoVeiculo',
        'User-Agent': UA,
        'X-Requested-With': 'XMLHttpRequest',
        'sec-ch-ua': '"Chromium";v="146", "Not-A.Brand";v="24", "Google Chrome";v="146"',
        'sec-ch-ua-mobile': '?0',
        'sec-ch-ua-platform': '"Windows"',
        'Sec-Fetch-Dest': 'empty',
        'Sec-Fetch-Mode': 'cors',
        'Sec-Fetch-Site': 'same-origin',
    };
    if (csrfToken) headers['X-Request-Verification-Token'] = csrfToken;
    try {
        const ctl = new AbortController();
        const t = setTimeout(() => ctl.abort(), 60000);
        const res = await fetch(url, { method: 'POST', headers, body: jsonData, redirect: 'manual', signal: ctl.signal });
        clearTimeout(t);
        const rawSetCookie = res.headers.raw ? res.headers.raw()['set-cookie'] : res.headers.getSetCookie ? res.headers.getSetCookie() : [];
        let cookieFinal = '';
        if (rawSetCookie && rawSetCookie.length) {
            const first = rawSetCookie[0];
            const i = first.indexOf(';');
            cookieFinal = (i >= 0 ? first.slice(0, i) : first).trim() + ';';
        }
        const text = await res.text();
        let respostaJson = null;
        try { respostaJson = JSON.parse(text); } catch (_) {}
        let idServico = null;
        if (respostaJson && typeof respostaJson.redirectUrl === 'string') {
            const m = respostaJson.redirectUrl.match(/idServico=([a-fA-F0-9]+)/);
            if (m) idServico = m[1];
        }
        if (!idServico && respostaJson && respostaJson.idServico) idServico = String(respostaJson.idServico);
        return { idServico, cookieFinal, respostaJson, httpCode: res.status, rawBody: text };
    } catch (e) {
        return { idServico: null, cookieFinal: '', respostaJson: null, httpCode: 0, error: e.message || String(e) };
    }
}

async function fetchDossiePageHtml(idServico, cookie) {
    const headers = {
        'Accept': 'text/html,application/xhtml+xml,application/xml;q=0.9,image/avif,image/webp,image/apng,*/*;q=0.8',
        'Accept-Encoding': 'gzip, deflate',
        'Accept-Language': 'pt-BR,pt;q=0.9,en-US;q=0.8,en;q=0.7',
        'Connection': 'keep-alive',
        'Cookie': cookie,
        'Host': 'servicos.detrannet.es.gov.br',
        'User-Agent': UA,
        'Upgrade-Insecure-Requests': '1',
        'sec-ch-ua': '"Chromium";v="146", "Not-A.Brand";v="24", "Google Chrome";v="146"',
        'sec-ch-ua-mobile': '?0',
        'sec-ch-ua-platform': '"Windows"',
        'Sec-Fetch-Dest': 'document',
        'Sec-Fetch-Mode': 'navigate',
        'Sec-Fetch-Site': 'same-origin',
        'Sec-Fetch-User': '?1',
    };
    const cookiesColetados = new Map();
    let currentUrl = BASE + '/Dossie?idServico=' + encodeURIComponent(idServico);
    let body = '';
    let lastStatus = 0;
    for (let step = 0; step < 5; step++) {
        try {
            const ctl = new AbortController();
            const t = setTimeout(() => ctl.abort(), 60000);
            const res = await fetch(currentUrl, { headers, redirect: 'manual', signal: ctl.signal });
            clearTimeout(t);
            lastStatus = res.status;
            const rawSetCookie = res.headers.raw ? res.headers.raw()['set-cookie'] : res.headers.getSetCookie ? res.headers.getSetCookie() : [];
            if (rawSetCookie && rawSetCookie.length) {
                for (const c of rawSetCookie) {
                    const idx = c.indexOf(';');
                    const kv = (idx >= 0 ? c.slice(0, idx) : c).trim();
                    const kidx = kv.indexOf('=');
                    if (kidx >= 0) {
                        const k = kv.slice(0, kidx).trim();
                        const v = kv.slice(kidx + 1).trim();
                        if (k && v) cookiesColetados.set(k, v);
                    }
                }
            }
            const loc = res.headers.get('location');
            if (res.status >= 300 && res.status < 400 && loc) {
                currentUrl = new URL(loc, currentUrl).toString();
                continue;
            }
            body = await res.text();
            break;
        } catch (e) {
            return { html: '', cookiesNovos: '', status: 0, error: e.message || String(e) };
        }
    }
    const cookiesNovosArr = [];
    for (const [k, v] of cookiesColetados.entries()) cookiesNovosArr.push(k + '=' + v);
    return { html: body, cookiesNovos: cookiesNovosArr.join('; '), status: lastStatus };
}

async function fetchJsonFromDetran(url, headers) {
    try {
        const ctl = new AbortController();
        const t = setTimeout(() => ctl.abort(), 30000);
        const res = await fetch(url, { headers, redirect: 'follow', signal: ctl.signal });
        clearTimeout(t);
        const text = await res.text();
        let o = null;
        try { o = JSON.parse(text); } catch (_) {}
        return o;
    } catch (e) {
        return null;
    }
}

function buildCommonHeaders(cookie, idServico) {
    return {
        'Accept': 'application/json, text/html, */*',
        'Accept-Encoding': 'gzip, deflate, br, zstd',
        'Accept-Language': 'pt-BR,pt;q=0.9,en-US;q=0.8,en;q=0.7',
        'Connection': 'keep-alive',
        'Content-Type': 'application/json',
        'Host': 'servicos.detrannet.es.gov.br',
        'Origin': BASE,
        'Referer': BASE + '/Dossie?idServico=' + (idServico || ''),
        'User-Agent': UA,
        'X-Requested-With': 'XMLHttpRequest',
        'sec-ch-ua': '"Chromium";v="146", "Not-A.Brand";v="24", "Google Chrome";v="146"',
        'sec-ch-ua-mobile': '?0',
        'sec-ch-ua-platform': '"Windows"',
        'Sec-Fetch-Dest': 'empty',
        'Sec-Fetch-Mode': 'cors',
        'Sec-Fetch-Site': 'same-origin',
        'Cookie': cookie,
    };
}

module.exports = {
    BASE, UA,
    saveCookieStatus,
    getCachedTurnstileToken,
    cacheTurnstileToken,
    getCapsolverToken,
    capsolverLastError,
    fetchCsrfToken,
    fetchConsultarVeiculo,
    fetchDossiePageHtml,
    fetchJsonFromDetran,
    buildCommonHeaders,
    mergeCookies,
};
