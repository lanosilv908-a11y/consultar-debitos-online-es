const { respJson } = require('../lib/format');
const {
    ROOT, getApiCookie, getCapsolverKey,
} = require('../lib/config');
const {
    saveCookieStatus,
    getCachedTurnstileToken, cacheTurnstileToken, getCapsolverToken,
    fetchCsrfToken, fetchConsultarVeiculo, fetchDossiePageHtml, fetchJsonFromDetran,
    buildCommonHeaders, mergeCookies, capsolverLastError, BASE,
} = require('../lib/detran');
const {
    buildGridWrapperHtml, buildDebitosContentHtml, appendSearchLog,
} = require('../lib/render');

function normalizePlaca(v) {
    return String(v || '').trim().toUpperCase().replace(/\s+/g, '');
}

function normalizeRenavam(v) {
    const digits = String(v || '').replace(/\D/g, '');
    return digits.replace(/^0+/, '') || digits;
}

function readBody(req) {
    return new Promise((resolve, reject) => {
        let data = '';
        req.on('data', chunk => {
            data += chunk.toString();
            if (data.length > 1e6) reject(new Error('Payload too large'));
        });
        req.on('end', () => resolve(data));
        req.on('error', reject);
    });
}

module.exports = async function handler(req, res) {
    try {
        const url = new URL(req.url || '/', 'http://localhost/');
        let requestData = null;
        if (req.method === 'POST' || req.method === 'PUT' || req.method === 'PATCH') {
            const raw = await readBody(req);
            if (raw) {
                try { requestData = JSON.parse(raw); } catch (_) {
                    const q = new URLSearchParams(raw);
                    requestData = {};
                    for (const [k, v] of q.entries()) requestData[k] = v;
                }
            }
        }
        if (!requestData || typeof requestData !== 'object') {
            requestData = {};
            for (const [k, v] of url.searchParams.entries()) requestData[k] = v;
        }

        const placa = normalizePlaca(requestData.placa || '');
        const renavam = normalizeRenavam(requestData.renavam || '');

        if (!placa || !renavam) {
            return respJson(res, {
                success: false,
                message: 'Dados inválidos. Envie placa e renavam via POST JSON ou URL GET.',
            }, 400);
        }

        const capsolverKey = getCapsolverKey() || (process.env['CAPSOLVER_KEY'] || '');
        const apiCookie = getApiCookie();

        const csrfData = await fetchCsrfToken(apiCookie);
        const csrfToken = csrfData.csrf || '';
        const csrfExtraCookie = csrfData.extraCookie || '';
        const apiCookieForFlow = mergeCookies(apiCookie, csrfExtraCookie);

        let turnstileToken = '';
        let idServico = null;
        let cookieFinal = '';
        let ultimaResposta = null;
        let ultimoHttpCode = 0;
        let ultimaMensagemErro = '';
        const etapasTurnstile = [];

        const r1 = await fetchConsultarVeiculo(placa, renavam, '', apiCookieForFlow, csrfToken);
        idServico = r1.idServico; cookieFinal = r1.cookieFinal; ultimaResposta = r1.respostaJson; ultimoHttpCode = r1.httpCode;
        if (!idServico && ultimaResposta && typeof ultimaResposta.errorMessage === 'string') ultimaMensagemErro = ultimaResposta.errorMessage;
        etapasTurnstile.push({
            etapa: 't1_sem_turnstile',
            idServico: !!idServico,
            http_code: r1.httpCode,
            errorMessage: (r1.respostaJson && r1.respostaJson.errorMessage) || null,
            redirectUrl: (r1.respostaJson && r1.respostaJson.redirectUrl) || null,
        });

        let cacheTurnstileExiste = false;
        let capsolverFoiTentado = false;
        let capsolverOk = false;

        if (!idServico) {
            const cachedToken = getCachedTurnstileToken();
            cacheTurnstileExiste = !!cachedToken;
            if (cachedToken) {
                turnstileToken = cachedToken;
                const r2 = await fetchConsultarVeiculo(placa, renavam, turnstileToken, apiCookieForFlow, csrfToken);
                const prevIdServico = !!idServico;
                idServico = r2.idServico; cookieFinal = r2.cookieFinal; ultimaResposta = r2.respostaJson; ultimoHttpCode = r2.httpCode;
                if (!idServico && ultimaResposta && typeof ultimaResposta.errorMessage === 'string') ultimaMensagemErro = ultimaResposta.errorMessage;
                etapasTurnstile.push({
                    etapa: 't2_cache_turnstile',
                    cache_existia: true,
                    idServico: !!idServico,
                    usou_cache_e_deu_certo: !prevIdServico && !!idServico,
                    http_code: r2.httpCode,
                    errorMessage: (r2.respostaJson && r2.respostaJson.errorMessage) || null,
                });
            } else {
                etapasTurnstile.push({
                    etapa: 't2_cache_turnstile',
                    cache_existia: false,
                    tentou: false,
                    motivo: 'nenhum token cacheado em turnstile_cache.json',
                });
            }
        }

        if (!idServico && capsolverKey && String(capsolverKey).trim() !== '') {
            capsolverFoiTentado = true;
            const t = await getCapsolverToken(capsolverKey);
            const erroCapsolverAposPedido = capsolverLastError() || null;
            if (t) {
                capsolverOk = true;
                turnstileToken = t;
                cacheTurnstileToken(turnstileToken, 180);
                const r3 = await fetchConsultarVeiculo(placa, renavam, turnstileToken, apiCookieForFlow, csrfToken);
                const prevIdServico = !!idServico;
                idServico = r3.idServico; cookieFinal = r3.cookieFinal; ultimaResposta = r3.respostaJson; ultimoHttpCode = r3.httpCode;
                if (!idServico && ultimaResposta && typeof ultimaResposta.errorMessage === 'string') ultimaMensagemErro = ultimaMensagemErro || ultimaResposta.errorMessage;
                etapasTurnstile.push({
                    etapa: 't3_capsolver',
                    token_obtido: true,
                    idServico: !!idServico,
                    resolveu: !prevIdServico && !!idServico,
                    http_code: r3.httpCode,
                    errorMessage: (r3.respostaJson && r3.respostaJson.errorMessage) || null,
                    capsolver_erro: erroCapsolverAposPedido,
                });
            } else {
                const capErr = capsolverLastError();
                if (capErr) ultimaMensagemErro = ultimaMensagemErro || ('Serviço de segurança temporariamente indisponível: ' + capErr);
                else if (!ultimaMensagemErro) ultimaMensagemErro = 'Não foi possível obter o token de segurança (Turnstile). Verifique a chave do Capsolver.';
                etapasTurnstile.push({
                    etapa: 't3_capsolver',
                    token_obtido: false,
                    capsolver_erro: capErr,
                });
            }
        } else if (!idServico) {
            etapasTurnstile.push({
                etapa: 't3_capsolver',
                tentou: false,
                motivo: capsolverKey ? 'outra etapa ja resolveu' : 'capsolverKey nao configurada',
            });
        }

        if (!idServico) {
            let mensagem = 'Não foi possível iniciar a consulta do veículo.';
            if (!csrfToken) mensagem = 'Cookie inválido ou expirado: a sessão do portal não foi reconhecida. Atualize os cookies nas variáveis de ambiente (DETRAN_API_COOKIE) ou no pix_config.json.';
            else if (ultimaMensagemErro) mensagem = ultimaMensagemErro;
            else if ((ultimaMensagemErro + ' ' + JSON.stringify(ultimaResposta || {})).toLowerCase().includes('turnstile'))
                mensagem = 'Falha na verificação de segurança (Turnstile). Verifique a chave do Capsolver ou atualize os cookies.';
            const capsolverErrForDebug = capsolverLastError() || null;
            saveCookieStatus(false, mensagem);
            return respJson(res, {
                success: false,
                message: mensagem,
                debug: {
                    placa_pedida: placa,
                    renavam_pedido: renavam,
                    csrf_encontrado: !!csrfToken,
                    cookie_detalhe: csrfData ? {
                        cookie_salvo_tem_conteudo: !!apiCookie,
                        cookie_salvo_tamanho: String(apiCookie || '').length,
                        csrf_token_tamanho: String(csrfToken || '').length,
                        cookie_extra_do_detran: !!csrfExtraCookie,
                    } : null,
                    turnstile_usado: !!turnstileToken,
                    cache_turnstile_existia: cacheTurnstileExiste,
                    capsolver_tentado: capsolverFoiTentado,
                    capsolver_resolveu: capsolverOk,
                    capsolver_chave_configurada: !!(capsolverKey && String(capsolverKey).trim() !== ''),
                    capsolver_chave_prefixo: capsolverKey ? String(capsolverKey).trim().substring(0, 10) + '...' : '',
                    http_code: ultimoHttpCode,
                    resposta_backend: ultimaResposta,
                    capsolver_erro: capsolverErrForDebug,
                    etapas_turnstile: etapasTurnstile,
                },
            }, 502);
        }

        const cookieFull = mergeCookies(apiCookieForFlow, cookieFinal);

        const dossieHtmlResult = await fetchDossiePageHtml(idServico, cookieFull);
        const cookieParaDados = mergeCookies(cookieFull, dossieHtmlResult.cookiesNovos || '');
        const commonHeaders = buildCommonHeaders(cookieParaDados, idServico);

        const [prepararTela, obterDebitos] = await Promise.all([
            fetchJsonFromDetran(BASE + '/Dossie/PrepararTela?idServico=' + encodeURIComponent(idServico), commonHeaders),
            fetchJsonFromDetran(BASE + '/Dossie/ObterDossieDebitos?idServico=' + encodeURIComponent(idServico), commonHeaders),
        ]);

        if (!prepararTela || prepararTela.isSuccess !== true || !prepararTela.value || !prepararTela.value.dadosVeiculo) {
            const msg = (prepararTela && typeof prepararTela.message === 'string') ? prepararTela.message : 'Não foi possível obter os dados do veículo.';
            saveCookieStatus(false, 'Sessão inválida ou expirada: falha ao obter dados do veículo.');
            return respJson(res, { success: false, message: msg }, 502);
        }

        if (!obterDebitos || obterDebitos.isSuccess !== true) {
            const msg = (obterDebitos && typeof obterDebitos.message === 'string') ? obterDebitos.message : 'Não foi possível obter os débitos do veículo.';
            saveCookieStatus(false, 'Sessão inválida ou expirada: falha ao obter débitos.');
            return respJson(res, { success: false, message: msg }, 502);
        }

        const vehicleData = prepararTela.value;
        const debitosData = Array.isArray(obterDebitos.value) ? obterDebitos.value : [];

        const gridWrapperHtml = buildGridWrapperHtml(vehicleData);
        const contentDebitosHtml = buildDebitosContentHtml(debitosData, (vehicleData.dadosVeiculo && vehicleData.dadosVeiculo.placa) || placa);

        appendSearchLog(placa, renavam, req);
        saveCookieStatus(true, 'Cookie válido e funcionando.');

        return respJson(res, {
            success: true,
            placa: (vehicleData.dadosVeiculo && vehicleData.dadosVeiculo.placa) || placa,
            renavam: (vehicleData.dadosVeiculo && vehicleData.dadosVeiculo.renavam) || renavam,
            idServico,
            targets: [
                { selector: '.grid-wrapper', html: gridWrapperHtml },
                { selector: '#content-debitos', html: contentDebitosHtml },
            ],
            inputs: {
                hdId: idServico,
                hdServico: null,
                hdDebitos: null,
                __RequestVerificationToken: null,
            },
            raw: {
                veiculo: vehicleData,
                debitos: debitosData,
            },
        });
    } catch (err) {
        console.error('api veiculo error:', err);
        const errMsg = (err && err.message) ? err.message : String(err || 'erro desconhecido');
        const errStack = (err && err.stack) ? String(err.stack).substring(0, 500) : null;
        try { saveCookieStatus(false, 'Exceção interna: ' + errMsg); } catch (_) {}
        return respJson(res, {
            success: false,
            message: 'Falha interna ao consultar veículo.',
            debug: {
                erro: errMsg,
                stack: errStack,
                hora: (new Date()).toISOString(),
            },
        }, 500);
    }
};
