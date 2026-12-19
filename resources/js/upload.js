// The add/edit record form: sends everything in one request with a progress bar.
// Only an enhancement: without this script the form posts normally and the server checks every rule.

const form = document.querySelector('[data-upload-form]');

if (form) {
    const progressBox = document.querySelector('[data-upload-progress]');
    const progressBar = progressBox?.querySelector('progress');
    const percentLabel = progressBox?.querySelector('[data-upload-percent]');
    const errorBox = document.querySelector('[data-upload-errors]');
    let busy = false;
    let loadingButton = null;

    const setLoading = (on, button) => {
        form.setAttribute('aria-busy', on ? 'true' : 'false');
        form.querySelectorAll('button[type="submit"]').forEach((b) => { b.disabled = on; });
        if (progressBox) progressBox.hidden = !on;
        // Motion loading state from app.js (window.extrack); ended again when the upload fails.
        if (!window.extrack?.loading) return;
        if (on && button) {
            loadingButton = button;
            window.extrack.loading(button);
        } else if (!on && loadingButton) {
            window.extrack.loading(loadingButton, false);
            loadingButton = null;
        }
    };

    const showErrors = (message, errors = {}) => {
        if (!errorBox) return;
        errorBox.replaceChildren();
        const texts = [...new Set(Object.values(errors ?? {}).flat())];
        const intro = document.createElement('p');
        // One problem is a sentence; several are a list. The server's own message would only repeat the first one.
        intro.textContent = texts.length > 1 ? 'Please fix the following:' : (texts[0] ?? message);
        errorBox.append(intro);
        if (texts.length > 1) {
            const list = document.createElement('ul');
            texts.forEach((text) => {
                const item = document.createElement('li');
                item.textContent = text;
                list.append(item);
            });
            errorBox.append(list);
        }
        errorBox.hidden = false;
        errorBox.scrollIntoView({ behavior: 'smooth', block: 'start' });
    };

    form.addEventListener('submit', (event) => {
        if (typeof FormData === 'undefined' || typeof XMLHttpRequest === 'undefined') return; // plain post
        event.preventDefault();
        if (busy) return; // one save at a time

        // PHP drops files beyond max_file_uploads without a word, so stop before sending too many.
        const limit = Number(form.dataset.maxFiles || 0);
        const chosen = [...form.querySelectorAll('input[type="file"]')].reduce((sum, input) => sum + input.files.length, 0);
        if (limit > 0 && chosen >= limit) {
            event.preventDefault();
            showErrors(`Too many files in one save (${chosen}). Save up to ${limit - 1} at a time, then add the rest by editing the record.`);
            return;
        }

        // PHP drops the whole form when it is larger than post_max_size, so stop before a long upload is wasted.
        const total = Number(form.dataset.maxTotal || 0);
        const bytes = [...form.querySelectorAll('input[type="file"]')].reduce((sum, input) => sum + [...input.files].reduce((s, f) => s + f.size, 0), 0);
        if (total > 0 && bytes > total - 200000) {
            showErrors(`These files are ${Math.ceil(bytes / 1048576)} MB together. One save can hold ${Math.floor(total / 1048576)} MB. Save with fewer files, then add the rest by editing the record.`);
            return;
        }

        const button = event.submitter;
        const data = new FormData(form, button);
        // Older browsers ignore FormData's submitter argument; the server needs to know which button.
        if (button?.name && !data.has(button.name)) data.append(button.name, button.value);
        const xhr = new XMLHttpRequest();

        xhr.open('POST', form.action); // _method in the form carries PUT on edit
        xhr.setRequestHeader('Accept', 'application/json');
        xhr.setRequestHeader('X-Requested-With', 'XMLHttpRequest');
        xhr.responseType = 'json';

        xhr.upload.addEventListener('progress', (e) => {
            if (!e.lengthComputable || !progressBar) return;
            const pct = Math.round((e.loaded / e.total) * 100);
            progressBar.value = pct;
            if (percentLabel) percentLabel.textContent = `${pct}%`;
        });

        xhr.addEventListener('load', () => {
            busy = false;
            const body = xhr.response || {};
            if (xhr.status >= 200 && xhr.status < 300 && body.data?.redirect) {
                window.location.assign(body.data.redirect);
                return;
            }
            setLoading(false);
            if (xhr.status === 419) {
                showErrors('You were signed out, so nothing was saved. Before you reload this page, copy any long text you typed: reloading clears the form.');
            } else {
                showErrors(body.message || 'Something went wrong. Please try again.', body.errors);
            }
        });

        xhr.addEventListener('error', () => {
            busy = false;
            setLoading(false);
            showErrors('The upload did not reach the server. Check your connection and try again.');
        });

        busy = true;
        setLoading(true, button);
        xhr.send(data);
    });

    // Stay signed in while the form is open and in use: a ping every 10 minutes, until 8 hours after the last input.
    let lastInput = Date.now();
    form.addEventListener('input', () => { lastInput = Date.now(); });
    setInterval(() => {
        if (Date.now() - lastInput < 8 * 3600 * 1000) fetch(form.dataset.keepAlive, { credentials: 'same-origin', headers: { Accept: 'application/json' } }).catch(() => {});
    }, 10 * 60 * 1000);

    // A file dropped beside the drop zone would make the browser open it and lose the form.
    ['dragover', 'drop'].forEach((type) => window.addEventListener(type, (event) => {
        if (event.dataTransfer?.types.includes('Files') && !event.target.closest?.('.dropzone, input[type="file"]')) event.preventDefault();
    }));

    // Warn about an oversized file as soon as it is picked (the server still checks).
    const maxBytes = Number(form.dataset.maxMb || 0) * 1024 * 1024;
    form.addEventListener('change', (event) => {
        const input = event.target;
        if (input.type !== 'file' || !maxBytes) return;
        const tooBig = [...input.files].some((f) => f.size > maxBytes);
        input.setCustomValidity(tooBig ? `This file is larger than the ${form.dataset.maxMb} MB limit` : '');
        input.reportValidity();
    });

    // "Please check" marks disappear once the field is edited.
    form.addEventListener('input', (event) => {
        const name = (event.target.name || '').replace('[]', '');
        form.querySelectorAll(`[data-please-check="${CSS.escape(name)}"]`).forEach((mark) => mark.remove());
    });

    // The barangay checklist is an Alpine component in app.js; its checkboxes post as barangay_ids[].

    // Repeatable supporting-file rows.
    const rows = form.querySelector('[data-attachment-rows]');
    const addButton = form.querySelector('[data-add-attachment]');
    const template = form.querySelector('[data-attachment-template]');
    if (rows && addButton && template) {
        addButton.hidden = false;
        addButton.addEventListener('click', () => {
            const row = template.content.firstElementChild.cloneNode(true);
            const index = rows.querySelectorAll('[data-attachment-row]').length;
            row.querySelectorAll('[name], [id], label[for]').forEach((el) => {
                ['name', 'id', 'for'].forEach((attr) => {
                    const value = el.getAttribute(attr);
                    if (value) el.setAttribute(attr, value.replace('__row__', index));
                });
            });
            rows.append(row); // Alpine starts the row's scan panel by itself
        });
    }
}
