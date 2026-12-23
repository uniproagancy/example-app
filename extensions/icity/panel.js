import {buildRecords, inStock, photoUrls} from './lib/core.js';
import {clearRecords, getMeta, getRecord, putRecord, setMeta, sizes} from './lib/db.js';
import {Blocked, readCatalogue, showSite} from './lib/icity.js';
import {collectPhotos} from './lib/photos.js';
import {T} from './lib/strings.js';

const $ = id => document.getElementById(id);
const sleep = ms => new Promise(resolve => setTimeout(resolve, ms));

let running = false;
let stopping = false;

function setting(id, min, max, fallback) {
    const value = Math.trunc(Number($(id).value));

    return Number.isFinite(value) ? Math.min(max, Math.max(min, value)) : fallback;
}

function warn(message) {
    $('alert').hidden = !message;
    $('alert').textContent = message || '';
}

async function collectList(job) {
    const lists = await readCatalogue({
        pause: job.pause,
        stopped: () => stopping,
        onPage: (key, page, pages) => {
            $('state').textContent = T.state_reading(T.lists[key], page, pages);
        },
    });

    if (!lists) {
        return;
    }

    const {records, counts} = buildRecords(lists, job.minPrice);
    const chosen = job.limit > 0 ? records.slice(0, job.limit) : records;

    await clearRecords();

    for (const record of chosen) {
        await putRecord(record.id, record);
    }

    const available = chosen.filter(inStock);

    Object.assign(job, counts, {
        listed: true,
        order: chosen.map(record => record.id),
        stock: available.length,
        out: chosen.length - available.length,
        queue: job.photos ? available.map(record => record.id) : [],
    });
    job.total = job.queue.length;
    await setMeta('job', job);
}

async function collectOnePhotoSet(job, id) {
    const record = await getRecord(id);
    let photos = [];
    let problem = 'photos_none';

    try {
        photos = await collectPhotos(photoUrls(record));
    } catch (error) {
        if (error instanceof Blocked) {
            throw error;
        }

        problem = error?.message === 'photos_too_large' ? 'photos_too_large' : 'photos_none';
    }

    if (!photos.length) {
        job.problems.push({id, name: record.product.name, why: problem});

        return;
    }

    record.iapiAssets = photos;
    await putRecord(id, record);
    job.pictured++;
}

async function run() {
    if (running) {
        return;
    }

    running = true;
    stopping = false;
    warn(null);

    const job = await getMeta('job');
    await render();

    try {
        if (!job.listed) {
            await collectList(job);
        }

        while (job.listed && job.queue.length && !stopping) {
            $('state').textContent = T.state_photos(job.total - job.queue.length + 1, job.total);
            await collectOnePhotoSet(job, job.queue[0]);
            job.queue.shift();
            await setMeta('job', job);
            renderCounts(job);
            await sleep(job.pause);
        }
    } catch (error) {
        warn(T.errors[error?.code] ?? T.errors.unknown);

        if (error?.code === 'refused') {
            showSite().catch(() => {});
        }
    } finally {
        running = false;
        await setMeta('job', job);
        await render();
    }
}

$('start').addEventListener('click', async () => {
    const previous = await getMeta('job');
    const waiting = previous && !previous.downloaded ? (await sizes()).length : 0;

    if (waiting && !confirm(T.confirm_new(waiting))) {
        return;
    }

    await clearRecords();
    await setMeta('job', {
        createdAt: new Date().toISOString(),
        minPrice: setting('min-price', 0, 1_000_000, 0),
        limit: setting('limit', 0, 100_000, 0),
        pause: setting('pause-ms', 300, 10_000, 700),
        photos: $('photos').checked,
        listed: false,
        order: [],
        queue: [],
        total: 0,
        stock: 0,
        out: 0,
        cheap: 0,
        priceless: 0,
        pictured: 0,
        problems: [],
        downloaded: false,
    });

    run();
});

$('pause').addEventListener('click', () => {
    stopping = true;
    $('pause').disabled = true;
});

$('resume').addEventListener('click', async () => {
    const job = await getMeta('job');
    job.pause = setting('pause-ms', 300, 10_000, job.pause);
    await setMeta('job', job);

    run();
});

function fileName(job) {
    const date = new Date(job.createdAt);
    const pad = value => String(value).padStart(2, '0');

    return `icity-${date.getFullYear()}${pad(date.getMonth() + 1)}${pad(date.getDate())}-${pad(date.getHours())}${pad(date.getMinutes())}.json`;
}

async function write(job, put, button) {
    const ids = job.order;

    await put('[');

    for (const [index, id] of ids.entries()) {
        await put((index ? ',' : '') + JSON.stringify(await getRecord(id)));

        if (index % 20 === 0) {
            button.textContent = T.writing(index + 1, ids.length);
        }
    }

    if (job.limit === 0 && job.minPrice === 0 && ids.length) {
        await put(',' + JSON.stringify({source: 'icity', listing: ids}));
    }

    await put(']');
}

async function download(button) {
    const job = await getMeta('job');
    const name = fileName(job);

    button.disabled = true;

    try {
        if (window.showSaveFilePicker) {
            let handle;

            try {
                handle = await window.showSaveFilePicker({suggestedName: name, types: [{description: 'JSON', accept: {'application/json': ['.json']}}]});
            } catch {
                return;
            }

            const file = await handle.createWritable();

            try {
                await write(job, text => file.write(text), button);
                await file.close();
            } catch (error) {
                await file.abort().catch(() => {});
                throw error;
            }
        } else {
            const pieces = [];
            await write(job, text => pieces.push(text), button);
            const url = URL.createObjectURL(new Blob(pieces, {type: 'application/json'}));
            const link = document.createElement('a');
            link.href = url;
            link.download = name;
            link.click();
            setTimeout(() => URL.revokeObjectURL(url), 60_000);
        }

        job.downloaded = true;
        await setMeta('job', job);
    } catch {
        warn(T.download_failed);
    } finally {
        await renderDownloads(job);
    }
}

function renderCounts(job) {
    $('progress').max = Math.max(1, job?.total ?? 1);
    $('progress').value = job?.listed ? (job.total ? job.total - job.queue.length : 1) : 0;
    $('counts').innerHTML = '';
    $('problems').innerHTML = '';
    $('problem-count').textContent = job?.problems.length ? `(${job.problems.length})` : '';

    if (!job?.listed) {
        return;
    }

    for (const [label, value] of [
        [T.count_stock, job.stock],
        [T.count_out, job.out],
        [T.count_photos, job.pictured],
        [T.count_cheap, job.cheap],
        [T.count_priceless, job.priceless],
        [T.count_left, job.queue.length],
    ]) {
        const li = document.createElement('li');
        const b = document.createElement('b');
        b.textContent = value;
        li.append(b, label);
        $('counts').append(li);
    }

    for (const row of job.problems) {
        const li = document.createElement('li');
        const code = document.createElement('code');
        code.textContent = `ID ${row.id}`;
        li.append(code, ` ${row.name}: `, T.problem[row.why]);
        $('problems').append(li);
    }
}

async function renderDownloads(job) {
    const rows = job?.listed ? await sizes() : [];
    const bytes = rows.reduce((sum, row) => sum + row.size, 0);

    $('downloads').innerHTML = '';
    $('size').textContent = rows.length ? T.size(bytes) : T.nothing;
    $('download-info').textContent = running && rows.length ? T.download_after_pause : '';

    if (!rows.length) {
        return;
    }

    const button = document.createElement('button');
    button.type = 'button';
    button.disabled = running;
    button.className = job.downloaded ? 'secondary' : '';
    button.textContent = T.download(rows.length, bytes) + (job.downloaded ? ` ${T.downloaded}` : '');
    button.addEventListener('click', () => download(button));
    $('downloads').append(button);
}

async function render() {
    const job = await getMeta('job');
    const unfinished = Boolean(job) && (!job.listed || job.queue.length > 0);

    $('start').disabled = running;
    $('options').disabled = running;
    $('pause').hidden = !running;
    $('pause').disabled = false;
    $('resume').hidden = running || !unfinished;

    if (!running) {
        $('state').textContent = !job ? T.state_idle : (unfinished ? T.state_paused : T.state_done);
    }

    renderCounts(job);
    await renderDownloads(job);
}

(async () => {
    const job = await getMeta('job');

    if (job) {
        $('min-price').value = job.minPrice;
        $('limit').value = job.limit;
        $('pause-ms').value = job.pause;
        $('photos').checked = job.photos;
    }

    await render();
})();
