import {ICITY, LISTS, listUrl} from './core.js';

const TAB_KEY = 'icityTab';

export class Blocked extends Error {
    constructor(code) {
        super(code);
        this.code = code;
    }
}

const sleep = ms => new Promise(resolve => setTimeout(resolve, ms));

function pageFetch(url) {
    return fetch(url, {credentials: 'include', headers: {Accept: 'application/json'}}).then(async response => ({
        status: response.status,
        type: response.headers.get('content-type') || '',
        total: Number(response.headers.get('x-wp-total')) || 0,
        pages: Number(response.headers.get('x-wp-totalpages')) || 0,
        text: await response.text(),
    })).catch(error => ({status: 0, type: '', total: 0, pages: 0, text: String(error)}));
}

async function waitLoaded(tabId) {
    for (let i = 0; i < 120; i++) {
        const tab = await chrome.tabs.get(tabId);

        if (tab.status === 'complete') {
            return tab;
        }

        await sleep(250);
    }

    throw new Blocked('tab_timeout');
}

async function findTab() {
    const {[TAB_KEY]: saved} = await chrome.storage.session.get(TAB_KEY);

    if (Number.isInteger(saved)) {
        try {
            const current = await chrome.tabs.get(saved);

            if (current.url && new URL(current.url).origin === ICITY && !current.discarded) {
                return current.status === 'complete' ? current : waitLoaded(current.id);
            }
        } catch {
        }
    }

    const created = await chrome.tabs.create({url: `${ICITY}/`, active: false});
    await chrome.tabs.update(created.id, {autoDiscardable: false});
    await chrome.storage.session.set({[TAB_KEY]: created.id});

    return waitLoaded(created.id);
}

async function readPage(url) {
    const tab = await findTab();
    let result;

    try {
        [{result}] = await chrome.scripting.executeScript({target: {tabId: tab.id}, func: pageFetch, args: [url]});
    } catch {
        throw new Blocked('tab_unavailable');
    }

    if (result.status === 0) {
        throw new Blocked('offline');
    }

    if (result.status === 429) {
        throw new Blocked('rate_limited');
    }

    if ([401, 403, 503].includes(result.status) || /text\/html/i.test(result.type)) {
        throw new Blocked('refused');
    }

    try {
        const rows = JSON.parse(result.text);

        if (result.status === 200 && Array.isArray(rows)) {
            return {rows, total: result.total, pages: result.pages};
        }
    } catch {
    }

    throw new Blocked('bad_answer');
}

export async function readCatalogue({pause, onPage, stopped}) {
    const lists = {};

    for (const list of LISTS) {
        const found = new Map();
        let pages = 1;
        let total = 0;

        for (let page = 1; page <= pages; page++) {
            if (stopped()) {
                return null;
            }

            const answer = await readPage(listUrl(list, page));
            pages = Math.max(1, answer.pages);
            total = answer.total;
            answer.rows.forEach(row => found.set(row.id, row));
            onPage(list.key, page, pages);
            await sleep(pause);
        }

        if (found.size < total || (list.key === 'products' && !found.size)) {
            throw new Blocked('incomplete');
        }

        lists[list.key] = [...found.values()];
    }

    return lists;
}

export async function showSite() {
    const tab = await findTab();
    await chrome.tabs.update(tab.id, {active: true});
    await chrome.windows.update(tab.windowId, {focused: true});
}
