// In-browser viewer for Word and Excel files. The bytes come from /documents/{id}/content; nothing is downloaded.
import { renderAsync } from 'docx-preview';
import readExcelFile from 'read-excel-file/browser';

const stage = document.querySelector('[data-viewer]');

function fail() {
    stage.replaceChildren();
    const box = document.createElement('div');
    box.className = 'empty-state';
    const message = document.createElement('p');
    message.textContent = "This file can't be shown in the browser.";
    const link = document.createElement('a');
    link.className = 'btn btn-secondary';
    link.href = stage.dataset.recordUrl;
    link.textContent = 'Back to the record';
    box.append(message, link);
    stage.append(box);
}

function cellText(value) {
    if (value === null || value === undefined) return '';
    if (value instanceof Date) return value.toLocaleDateString();
    return String(value);
}

function sheetTable(rows) {
    const wrap = document.createElement('div');
    wrap.className = 'viewer-sheet';
    const table = document.createElement('table');
    table.className = 'table';
    const body = document.createElement('tbody');
    for (const row of rows) {
        const tr = document.createElement('tr');
        for (const value of row) {
            const td = document.createElement('td');
            td.textContent = cellText(value);
            tr.append(td);
        }
        body.append(tr);
    }
    table.append(body);
    wrap.append(table);
    return wrap;
}

function showSheets(sheets) {
    stage.replaceChildren();
    const tabs = document.createElement('div');
    tabs.className = 'viewer-tabs';
    tabs.setAttribute('role', 'tablist');
    const panels = [];
    const buttons = [];

    const select = (index) => {
        panels.forEach((panel, i) => { panel.hidden = i !== index; });
        buttons.forEach((button, i) => {
            button.setAttribute('aria-selected', String(i === index));
            button.tabIndex = i === index ? 0 : -1;
        });
    };

    sheets.forEach((sheet, index) => {
        const button = document.createElement('button');
        button.type = 'button';
        button.setAttribute('role', 'tab');
        button.className = 'viewer-tab';
        button.textContent = sheet.sheet || `Sheet ${index + 1}`;
        button.addEventListener('click', () => select(index));
        buttons.push(button);
        tabs.append(button);

        const panel = sheet.data.length
            ? sheetTable(sheet.data)
            : Object.assign(document.createElement('p'), { className: 'empty', textContent: 'This sheet is empty.' });
        panel.setAttribute('role', 'tabpanel');
        panels.push(panel);
    });

    if (sheets.length > 1) stage.append(tabs);
    stage.append(...panels);
    select(0);
}

const SAFE_PROTOCOLS = ['http:', 'https:', 'mailto:'];

// Keep web and mail links (opened safely) and in-document anchors; strip every other href, such as javascript:.
function sanitizeLinks(root) {
    for (const link of root.querySelectorAll('a')) {
        const href = link.getAttribute('href');
        if (href === null || href.startsWith('#')) continue;
        let safe = false;
        try {
            safe = SAFE_PROTOCOLS.includes(new URL(href, window.location.href).protocol);
        } catch {
            safe = false;
        }
        if (!safe) {
            link.removeAttribute('href');
            continue;
        }
        link.target = '_blank';
        link.rel = 'noopener noreferrer nofollow';
    }
}

// The file is rendered in the page's sandboxed iframe (no allow-scripts), so nothing inside it can run script.
async function showDocx(blob) {
    const frame = stage.querySelector('iframe');
    frame.hidden = false;
    stage.querySelector('.viewer-status')?.remove();

    const doc = frame.contentDocument;
    doc.open();
    doc.write('<!doctype html><meta charset="utf-8"><body style="margin:0;background:#f3f4f6">');
    doc.close();

    await renderAsync(blob, doc.body, doc.head, { className: 'docx', inWrapper: true, renderAltChunks: false });
    sanitizeLinks(doc.body);

    // The parent page's CSS does not reach into the frame, so the wrapper look is set here.
    const style = doc.createElement('style');
    style.textContent = '.docx-wrapper { background: transparent !important; padding: 16px !important; }';
    doc.head.append(style);

    // Reset first so the frame can shrink; the observer watches the body (not the frame), so the loop is safe.
    // No vertical scrollbar inside the frame, so the width (and the text flow) is the same at any frame height.
    // Horizontal scrolling stays on: a page (about 800px) is wider than a phone screen.
    const root = doc.documentElement;
    root.style.overflowY = 'hidden';
    root.style.overflowX = 'auto';
    const fit = () => {
        const saved = window.scrollY;
        frame.style.height = '0';
        frame.style.height = `${root.scrollHeight}px`;
        // A horizontal scrollbar takes room from the bottom; add its height so it doesn't cover the last lines.
        // The body's size does not depend on this, so the observer is not triggered again.
        if (root.scrollWidth > root.clientWidth) {
            frame.style.height = `${root.scrollHeight + frame.contentWindow.innerHeight - root.clientHeight}px`;
        }
        // Collapsing the frame can clamp the parent's scroll position; put it back.
        if (window.scrollY !== saved) window.scrollTo(0, saved);
    };
    fit();
    window.addEventListener('resize', fit);
    new ResizeObserver(fit).observe(doc.body);
}

async function run() {
    window.extrack?.loading(stage.querySelector('.viewer-status'));
    const response = await fetch(stage.dataset.src, { credentials: 'same-origin' });
    if (!response.ok) throw new Error(`HTTP ${response.status}`);
    const blob = await response.blob();

    if (stage.dataset.kind === 'docx') {
        await showDocx(blob);
    } else {
        showSheets(await readExcelFile(blob));
    }
}

if (stage) run().catch(fail);
