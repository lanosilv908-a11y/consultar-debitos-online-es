const fs = require('fs');
const path = require('path');

function e(value) {
    const s = String(value ?? '');
    return s
        .replace(/&/g, '&amp;')
        .replace(/</g, '&lt;')
        .replace(/>/g, '&gt;')
        .replace(/"/g, '&quot;')
        .replace(/'/g, '&#039;');
}

function normalizeText(value, fallback = '-') {
    if (Array.isArray(value)) {
        value = value
            .map(v => String(v ?? '').trim())
            .filter(v => v !== '')
            .join(' / ');
    }
    const s = String(value ?? '').trim();
    return s !== '' ? s : fallback;
}

function normalizeHtmlText(value, fallback = '-') {
    return normalizeText(value, fallback).replace(/\n/g, '<br>');
}

function joinCodeAndDescription(code, description, fallback = '-') {
    code = String(code ?? '').trim();
    description = String(description ?? '').trim();
    if (code !== '' && description !== '') return code + ' - ' + description;
    if (code !== '') return code;
    if (description !== '') return description;
    return fallback;
}

function formatDateBr(value, fallback = '-') {
    const s = String(value ?? '').trim();
    if (s === '') return fallback;
    const t = Date.parse(s);
    if (isNaN(t)) return s;
    const d = new Date(t);
    const dd = String(d.getDate()).padStart(2, '0');
    const mm = String(d.getMonth() + 1).padStart(2, '0');
    return dd + '/' + mm + '/' + d.getFullYear();
}

function formatMoneyBr(value) {
    const n = Number(value ?? 0);
    return n.toLocaleString('pt-BR', { style: 'decimal', minimumFractionDigits: 2, maximumFractionDigits: 2 });
}

function boolToText(value, fallback = 'Não') {
    if (typeof value === 'boolean') return value ? 'Sim' : 'Não';
    if (value === null || value === undefined) return fallback;
    const s = String(value).trim().toLowerCase();
    if (s === '') return fallback;
    if (['sim', 'true', '1'].includes(s)) return 'Sim';
    if (['nao', 'não', 'false', '0'].includes(s)) return 'Não';
    return String(value);
}

function renderListItem(label, valueHtml, valueClass = 'lh-1') {
    return '<li class="list-group-item ps-0">'
        + '<div class="small text-muted">' + e(label) + '</div>'
        + '<div class="' + e(valueClass) + '">' + valueHtml + '</div>'
        + '</li>';
}

function respJson(res, payload, statusCode = 200) {
    res.setHeader('Content-Type', 'application/json; charset=UTF-8');
    res.setHeader('Cache-Control', 'no-store, no-cache, must-revalidate, max-age=0');
    res.status(statusCode).json(payload);
}

function readJsonFile(p, fallback = null) {
    try {
        if (!fs.existsSync(p)) return fallback;
        const raw = fs.readFileSync(p, 'utf8');
        return JSON.parse(raw);
    } catch (_) {
        return fallback;
    }
}

function writeJsonFile(p, data, pretty = false) {
    try {
        const content = pretty
            ? JSON.stringify(data, null, 2)
            : JSON.stringify(data);
        fs.mkdirSync(path.dirname(p), { recursive: true });
        fs.writeFileSync(p, content, 'utf8');
        return true;
    } catch (_) {
        return false;
    }
}

function toISODate() {
    const d = new Date();
    const offset = d.getTimezoneOffset();
    const local = new Date(d.getTime() - offset * 60 * 1000 + -3 * 60 * 60 * 1000);
    return local.toISOString().replace('T', ' ').replace(/\.\d+Z$/, '');
}

module.exports = {
    e,
    normalizeText,
    normalizeHtmlText,
    joinCodeAndDescription,
    formatDateBr,
    formatMoneyBr,
    boolToText,
    renderListItem,
    respJson,
    readJsonFile,
    writeJsonFile,
    toISODate,
};
