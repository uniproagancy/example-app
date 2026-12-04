const HEADER = /(barcode|bar code|barcod|sku|ბარკოდ|კოდ|ean|gtin)/i;

export function digitsOf(value) {
    let text = String(value ?? '').trim();

    if (/^\d+(\.\d+)?e\+?\d+$/i.test(text)) {
        text = Number(text).toFixed(0);
    }

    return text.replace(/^zoom-/i, '').replace(/\D+/g, '');
}

export async function readCodes(file) {
    const name = String(file?.name || '').toLowerCase();
    const rows = name.endsWith('.xlsx') ? await xlsxRows(file) : textRows(await file.text());

    return codesFrom(rows);
}

export function codesFrom(rows) {
    const filled = rows.filter(row => row.some(cell => String(cell ?? '').trim() !== ''));

    if (!filled.length) {
        return [];
    }

    const headerIndex = filled[0].findIndex(cell => HEADER.test(String(cell ?? '')));
    const body = headerIndex >= 0 ? filled.slice(1) : filled;
    const column = headerIndex >= 0 ? headerIndex : 0;
    const codes = new Set();

    for (const row of body) {
        const code = digitsOf(row[column]);

        if (code.length >= 4) {
            codes.add(code);
        }
    }

    return [...codes];
}

function textRows(text) {
    return text
        .replace(/^﻿/, '')
        .split(/\r?\n/)
        .map(line => line.split(/[;,\t]/).map(cell => cell.replace(/^"|"$/g, '')));
}

async function xlsxRows(file) {
    const entries = await unzip(await file.arrayBuffer());
    const shared = entries['xl/sharedStrings.xml'] ? sharedStrings(entries['xl/sharedStrings.xml']) : [];
    const sheetName = Object.keys(entries).filter(path => /^xl\/worksheets\/sheet\d+\.xml$/.test(path)).sort()[0];

    if (!sheetName) {
        throw new Error('sheet_missing');
    }

    const xml = new DOMParser().parseFromString(entries[sheetName], 'application/xml');
    const rows = [];

    for (const row of xml.getElementsByTagName('row')) {
        const cells = [];

        for (const cell of row.getElementsByTagName('c')) {
            const reference = cell.getAttribute('r') || '';
            const index = columnIndex(reference.replace(/\d+/g, '')) ?? cells.length;
            const type = cell.getAttribute('t');
            let value = '';

            if (type === 's') {
                value = shared[Number(cell.getElementsByTagName('v')[0]?.textContent)] ?? '';
            } else if (type === 'inlineStr') {
                value = [...cell.getElementsByTagName('t')].map(node => node.textContent).join('');
            } else {
                value = cell.getElementsByTagName('v')[0]?.textContent ?? '';
            }

            cells[index] = value;
        }

        rows.push(cells);
    }

    return rows;
}

function sharedStrings(text) {
    const xml = new DOMParser().parseFromString(text, 'application/xml');

    return [...xml.getElementsByTagName('si')].map(item => [...item.getElementsByTagName('t')].map(node => node.textContent).join(''));
}

function columnIndex(letters) {
    if (!letters) {
        return null;
    }

    let index = 0;

    for (const letter of letters.toUpperCase()) {
        index = index * 26 + (letter.charCodeAt(0) - 64);
    }

    return index - 1;
}

async function unzip(buffer) {
    const view = new DataView(buffer);
    let end = -1;

    for (let offset = buffer.byteLength - 22; offset >= Math.max(0, buffer.byteLength - 65557); offset--) {
        if (view.getUint32(offset, true) === 0x06054b50) {
            end = offset;
            break;
        }
    }

    if (end < 0) {
        throw new Error('not_xlsx');
    }

    const count = view.getUint16(end + 10, true);
    let pointer = view.getUint32(end + 16, true);
    const decoder = new TextDecoder();
    const entries = {};

    for (let i = 0; i < count; i++) {
        if (view.getUint32(pointer, true) !== 0x02014b50) {
            throw new Error('not_xlsx');
        }

        const method = view.getUint16(pointer + 10, true);
        const compressedSize = view.getUint32(pointer + 20, true);
        const nameLength = view.getUint16(pointer + 28, true);
        const extraLength = view.getUint16(pointer + 30, true);
        const commentLength = view.getUint16(pointer + 32, true);
        const localOffset = view.getUint32(pointer + 42, true);
        const name = decoder.decode(new Uint8Array(buffer, pointer + 46, nameLength));
        pointer += 46 + nameLength + extraLength + commentLength;

        if (!name.endsWith('.xml')) {
            continue;
        }

        const localNameLength = view.getUint16(localOffset + 26, true);
        const localExtraLength = view.getUint16(localOffset + 28, true);
        const start = localOffset + 30 + localNameLength + localExtraLength;
        const data = new Uint8Array(buffer, start, compressedSize);

        entries[name] = method === 0 ? decoder.decode(data) : await inflate(data);
    }

    return entries;
}

async function inflate(data) {
    const stream = new Blob([data]).stream().pipeThrough(new DecompressionStream('deflate-raw'));

    return new Response(stream).text();
}
