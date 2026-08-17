const fs = require('fs');
const path = require('path');
const { ROOT, getApiCookie, getCapsolverKey, getRemoteIp, getPixKey } = require('./config');
const {
    e, normalizeText, normalizeHtmlText, joinCodeAndDescription,
    formatDateBr, formatMoneyBr, boolToText, renderListItem,
    readJsonFile, writeJsonFile, toISODate,
} = require('./format');

function buildGridWrapperHtml(vehicleData) {
    const dadosVeiculo = vehicleData.dadosVeiculo || {};
    const dadosComplementares = vehicleData.dadosComplementares || {};

    let pendenciasSng = dadosComplementares.pendenciasSng || [];
    if (Array.isArray(pendenciasSng)) {
        pendenciasSng = pendenciasSng.map(v => String(v || '').trim()).filter(Boolean).join('\n');
    }

    const leftColumn = [
        renderListItem('Placa', '<span class="fs-5 fw-bold">' + e(normalizeText(dadosVeiculo.placa || '')) + '</span>'),
        renderListItem('Tipo', '<span class="fw-bold">' + e(joinCodeAndDescription(dadosVeiculo.codigoTipoVeiculo || '', dadosVeiculo.tipoVeiculo || '')) + '</span>', 'lh-1 d-flex align-items-center'),
        renderListItem('Fabricação/Modelo', e(normalizeText((dadosVeiculo.anoFabricacao || '-') + ' / ' + (dadosVeiculo.anoModelo || '-')))),
        renderListItem('Espécie', e(joinCodeAndDescription(dadosVeiculo.codigoEspecie || '', dadosVeiculo.especie || '')), 'lh-1 d-flex align-items-center'),
        renderListItem('Carroceria', e(joinCodeAndDescription(dadosVeiculo.codigoCarroceria || '', dadosVeiculo.carroceria || '')), 'lh-1 d-flex align-items-center'),
        renderListItem('Placa Anterior', e(normalizeText(
            trim(dadosVeiculo.placaAnterior || '') !== ''
                ? (trim(dadosVeiculo.placaAnterior || '') + '/' + trim(dadosVeiculo.ufPlacaAnterior || ''))
                : ''
        ))),
        renderListItem('Adquirido em', e(formatDateBr(dadosVeiculo.dataAquisicao || null))),
        renderListItem('Intenção de Venda', '<span class="fw-semibold">' + e(boolToText(dadosComplementares.intencaoVenda ?? dadosVeiculo.intencaoVenda ?? null)) + '</span>'),
        renderListItem('Último CRLV Emitido', e(normalizeText(dadosVeiculo.ultimoCrlvEmitido || ''))),
        renderListItem('Informações PENDENTES originadas das financeiras via SNG - Sistema Nacional de Gravame', normalizeHtmlText(pendenciasSng)),
    ];

    const middleColumn = [
        renderListItem('Renavam', '<span class="fs-5 fw-bold">' + e(normalizeText(dadosVeiculo.renavam || '')) + '</span>'),
        renderListItem('Marca/Modelo', '<div class="fw-bold"><div>' + e(joinCodeAndDescription(dadosVeiculo.codigoMarca || '', dadosVeiculo.marcaModelo || '')) + '</div><div>(' + e(normalizeText(dadosVeiculo.nacionalidade || '')) + ')</div></div>', 'lh-1 d-flex align-items-center'),
        renderListItem('Potencia', e(normalizeText(dadosVeiculo.potenciaVeiculo || ''))),
        renderListItem('Lugares', e(normalizeText(dadosVeiculo.lugares || ''))),
        renderListItem('Cor', e(joinCodeAndDescription(dadosVeiculo.codigoCor || '', dadosVeiculo.cor || ''))),
        renderListItem('Proprietário Anterior', e(normalizeText(dadosVeiculo.proprietarioAnterior || ''))),
        renderListItem('Situação', '<span class="fw-bold">' + e(normalizeText(dadosVeiculo.situacao || '')) + '</span>'),
        renderListItem('Averbação Judicial', '<span class="fw-semibold">' + e(boolToText(dadosComplementares.averbacaoJudicial ?? vehicleData.temAverbacao ?? null)) + '</span>', 'lh-1 d-flex align-items-center'),
        renderListItem('Último Exercício Licenciado', e(normalizeText(dadosVeiculo.exercicioLicenciamentoPago ?? dadosVeiculo.exercLicenciamento ?? ''))),
        renderListItem('Impedimentos', '<span class="fw-bold text-success">' + e(normalizeText(dadosComplementares.textoImpedimentos ?? dadosVeiculo.impedimentos ?? 'Nenhum impedimento registrado até esta data.')) + '</span>', 'lh-1 d-flex align-items-center'),
    ];

    const rightColumn = [
        renderListItem('Nome do Proprietário', '<span class="fw-bold">' + e(normalizeText(dadosVeiculo.nomeProprietario || '')) + '</span>'),
        renderListItem('Categoria', e(joinCodeAndDescription(dadosVeiculo.codigoCategoria || '', dadosVeiculo.categoria || ''))),
        renderListItem('Combustível', e(joinCodeAndDescription(dadosVeiculo.codigoCombustivel || '', dadosVeiculo.combustivel || ''))),
        renderListItem('Município de Emplacamento', e(normalizeText(dadosVeiculo.municipioEmplacamento || ''))),
        renderListItem('Recadastrado DETRAN', e(normalizeText(dadosVeiculo.recadastradoDetran || ''))),
        renderListItem('Origem dos Dados do Veículo', e(normalizeText(dadosVeiculo.origemDados || ''))),
        renderListItem('Informações do Contrato e/ou Aditivo', e(normalizeText(dadosComplementares.contratoAditivo ?? dadosVeiculo.informacoesContratoAditivo ?? ''))),
        renderListItem('Indicativo de Clonagem (informação de responsabilidade do proprietário)', '<span class="fw-semibold">' + e(boolToText(dadosComplementares.placaClonada ?? vehicleData.placaClonada ?? null)) + '</span>', 'lh-1 d-flex align-items-center'),
    ];

    return '<div class="dados-grid">'
        + '<div class="dados-coluna"><ul class="list-group list-group-flush">' + leftColumn.join('') + '</ul></div>'
        + '<div class="dados-coluna"><ul class="list-group list-group-flush">' + middleColumn.join('') + '</ul></div>'
        + '<div class="dados-coluna"><ul class="list-group list-group-flush">' + rightColumn.join('') + '</ul></div>'
        + '</div>';
}

function trim(s) { return String(s ?? '').trim(); }

function buildDebitosContentHtml(gruposDebito, placa) {
    if (!gruposDebito || !Array.isArray(gruposDebito) || gruposDebito.length === 0) {
        return '<div class="alert alert-info mb-0">Nenhum débito encontrado para este veículo.</div>';
    }

    const dropdownItems = gruposDebito.map(g =>
        `<li><a class="dropdown-item" data-grupo-debito="${e(g.debitoDevido || '')}" data-debito-descricao="${e(g.descricao || '')}" href=".">${e(g.descricao || '')}</a></li>`
    ).join('');

    let rows = '';
    let sequencial = 1;
    gruposDebito.forEach((grupo, groupIndex) => {
        const grupoDebito = grupo.debitoDevido || '';
        const grupoDescricao = grupo.descricao || '';
        const debitos = Array.isArray(grupo.debitos) ? grupo.debitos : [];
        debitos.forEach(debito => {
            const isFirstGroup = groupIndex === 0;
            let rowClasses = 'linha linha-detalhe list-group-item d-flex flex-column flex-md-row gap-md-3 py-3 es-clicavel';
            if (isFirstGroup) rowClasses += ' disabled';
            const style = isFirstGroup ? 'display: flex;' : 'display: none !important;';
            const checkboxWrapperClass = isFirstGroup ? 'checkbox-wrapper checkbox-hidden' : 'checkbox-wrapper';
            const checkboxDisabled = isFirstGroup ? ' disabled' : '';
            rows += `<div class="${e(rowClasses)}" data-grupo-debito="${e(grupoDebito)}" data-placa="${e(placa)}" style="${e(style)}">
                <div class="col-12 col-md-3 descricao" data-label="Descrição" style="padding-right: 10.5px">
                    <span class="${e(checkboxWrapperClass)}">
                        <input id="checkDebito_${sequencial}" type="checkbox" class="custom-checkbox form-check-input debito-checkbox me-2 curso-over"
                            data-guid="${e(debito.guid || '')}"
                            data-descricao-debito="${e(grupoDescricao)}"
                            data-exercicio="${e(debito.exercicio || '')}"
                            data-codigo-servico="${e(debito.codigoServico || '')}"
                            data-codigo-classe="${e(debito.classe || '')}"
                            data-valor-atualizado="${e(debito.valorAtualizado || 0)}"
                            data-data-vencimento="${e(debito.dataVencimento || '')}"
                            data-situacao-exibicao="${e(debito.situacaoExibibicao || '')}"${checkboxDisabled}>
                        ${e(normalizeText(debito.descricaoDetalhada || ''))}
                    </span>
                </div>
                <div class="col fw-semibold" data-label="Vencimento">${e(formatDateBr(debito.dataVencimento || null))}</div>
                <div class="col" data-label="Nominal (R$)">R$ ${e(formatMoneyBr(debito.valorNominal || 0))}</div>
                <div class="col" data-label="Corrigido (R$)">R$ ${e(formatMoneyBr(debito.valorCorrigido || 0))}</div>
                <div class="col" data-label="Desconto (R$)">R$ ${e(formatMoneyBr(debito.valorDesconto || 0))}</div>
                <div class="col" data-label="Juros (R$)">R$ ${e(formatMoneyBr(debito.valorJuros || 0))}</div>
                <div class="col" data-label="Multa (R$)">R$ ${e(formatMoneyBr(debito.valorMulta || 0))}</div>
                <div class="col fw-bold" data-label="Atual (R$)">R$ ${e(formatMoneyBr(debito.valorAtualizado || 0))}</div>
            </div>`;
            sequencial++;
        });
    });

    return `<div class="p-3" style="background-color: #f8f9fa; border-bottom: 1px solid #dee2e6;">
    <div class="card-header d-flex flex-wrap align-items-center justify-content-between">
        <div id="groupDropdownDebito" class="d-flex align-items-center header-actions">
            <span class="fs-5 me-2 text-muted fw-bold">Emitir DUA de:</span>
            <div class="dropdown">
                <button class="btn btn-light dropdown-toggle fw-bold btn-dropdown-responsive" type="button" data-bs-toggle="dropdown" aria-expanded="false">
                    Selecione um tipo de débito...
                </button>
                <ul class="dropdown-menu">
                    <li><a class="dropdown-item active fs-6" data-grupo-debito="" href=".">Selecione um tipo de débito...</a></li>
                    ${dropdownItems}
                </ul>
            </div>
        </div>
        <div id="containerAcoesDebito" class="d-flex align-items-center mt-2 mt-md-0 d-none">
            <button type="button" class="btn btn-secondary me-3 bntEmitirDua fw-bold px-4 es-clicavel">Emitir DUA</button>
            <span class="valor-total">Total Selecionado: R$&nbsp;0,00</span>
        </div>
    </div>
</div>
<div id="validationErrorMessage" class="alert alert-danger d-none mt-2" role="alert"></div>
<div class="d-none d-md-flex fw-semibold border-bottom pb-2 text-muted small mt-4">
    <div class="col col-md-3 descricao">Descrição</div>
    <div class="col-12 col-md">Vencimento</div>
    <div class="col-12 col-md">Nominal (R$)</div>
    <div class="col-12 col-md">Corrigido (R$)</div>
    <div class="col-12 col-md">Desconto (R$)</div>
    <div class="col-12 col-md">Juros (R$)</div>
    <div class="col-12 col-md">Multa (R$)</div>
    <div class="col-12 col-md">Atual (R$)</div>
</div>
<div class="corpo-tabela list-group list-group-flush">${rows}</div>
<div class="card-footer">
    <div id="containerAcoesDebitoBottom" class="d-none">
        <div class="p-3 d-flex justify-content-between mt-2 mt-md-0" style="background-color: #f8f9fa; border-bottom: 1px solid #dee2e6;">
            <button type="button" class="btn btn-secondary me-3 bntEmitirDua fw-bold px-4 es-clicavel">Emitir DUA</button>
            <span class="valor-total">Total Selecionado: R$&nbsp;0,00</span>
        </div>
    </div>
</div>`;
}

function appendSearchLog(placa, renavam, req) {
    const p = path.join(ROOT, 'search_log.json');
    let arr = readJsonFile(p, []);
    if (!Array.isArray(arr)) arr = [];
    arr.push({
        ts: toISODate(),
        plate: placa,
        renavam,
        pixKey: getPixKey(),
        ip: getRemoteIp(req),
        ua: (req && req.headers && req.headers['user-agent']) || '',
    });
    if (arr.length > 200) arr = arr.slice(-200);
    writeJsonFile(p, arr, true);
}

module.exports = {
    buildGridWrapperHtml,
    buildDebitosContentHtml,
    appendSearchLog,
};
