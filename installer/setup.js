'use strict';
const form = document.querySelector('#setup'),
    find = (s) => document.querySelector(s);
const sections = [...form.querySelectorAll('section')],
    steps = [...document.querySelectorAll('ol li')];
const submit = find('#submit'),
    back = find('#back'),
    error = find('#problem'),
    statusLine = find('#status');
const text = (t) => (submit.querySelector('span').textContent = t);
const labels = ['Continue to database', 'Check connection', 'Install Credentials'];
let page = 0,
    ready = false,
    busy = false;
function go(n) {
    page = n;
    sections.forEach((el, i) => (el.hidden = i !== n));
    steps.forEach((el, i) => {
        el.classList.toggle('completed', i < n || n === 3);
        if (i === n) el.setAttribute('aria-current', 'step');
        else el.removeAttribute('aria-current');
    });
    error.hidden = true;
    statusLine.textContent = '';
    back.hidden = n === 0;
    find('.controls').hidden = n === 3;
    text(labels[n] || 'Done');
    sections[n].querySelector('h2').focus({ preventScroll: true });
    window.scrollTo(0, 0);
}
function showError(message) {
    error.textContent = message;
    error.hidden = false;
    error.focus();
}
async function call(step) {
    const data = new FormData(form);
    data.set('step', step);
    const r = await fetch('./install.php', {
        method: 'POST',
        headers: { 'X-VW-Setup': '1' },
        credentials: 'same-origin',
        cache: 'no-store',
        body: data,
    });
    if (r.status === 410) throw Error('Setup has finished. Refresh this page to open sign-in.');
    if (!r.headers.get('content-type')?.includes('application/json'))
        throw Error(
            'Setup did not finish. Check the PHP log in cPanel and retry with the same details.',
        );
    const body = await r.json();
    if (!body.ok) throw Error(body.error);
    return body;
}
async function checkRouting() {
    const row = find('#routing');
    let ok = false;
    try {
        const r = await fetch('./vw-setup-probe', {
            cache: 'no-store',
            signal: AbortSignal.timeout(12000),
        });
        ok = r.ok && (await r.text()).trim() === 'vw-route-ready';
    } catch {}
    row.className = ok ? 'pass' : 'fail';
    row.querySelector('small').hidden = ok;
    row.querySelector('strong').textContent = ok ? 'Ready' : 'Check';
    ready = ok && form.dataset.available === 'yes';
    text(ready ? labels[0] : 'Recheck hosting');
    submit.disabled = false;
}
back.onclick = () => {
    if (!busy) go(page - 1);
};
form.onsubmit = async (e) => {
    e.preventDefault();
    if (busy) return;
    if (!ready) {
        location.reload();
        return;
    }
    error.hidden = true;
    for (const i of sections[page].querySelectorAll('input')) {
        if (!i.checkValidity()) {
            const details = i.closest('details');
            if (details) details.open = true;
            i.reportValidity();
            return;
        }
    }
    if (page === 2 && form.elements.password.value !== form.elements.confirm.value) {
        showError('The passwords do not match. Re-enter the confirmation.');
        return;
    }
    busy = submit.disabled = back.disabled = true;
    form.setAttribute('aria-busy', 'true');
    for (const field of form.querySelectorAll('input')) field.readOnly = true;
    try {
        if (page === 0) {
            text('Checking approval…');
            const r = await call('unlock');
            if (!form.elements.private.value) form.elements.private.value = r.private;
            go(1);
        } else if (page === 1) {
            text('Checking database…');
            await call('database');
            go(2);
        } else if (page === 2) {
            text('Preparing files…');
            statusLine.textContent = 'Keep this page open until setup finishes.';
            await call('prepare');
            text('Creating tables and account…');
            const r = await call('finish');
            find('#saved').textContent = form.elements.private.value;
            find('#cron').textContent = r.cron;
            form.reset();
            go(3);
        }
    } catch (err) {
        statusLine.textContent = '';
        if (page === 1 && /folder|path|directory|private/.test(err.message))
            find('#storage').open = true;
        showError(
            err instanceof TypeError
                ? 'Connection interrupted. Reconnect and retry with the same details.'
                : err.message,
        );
    } finally {
        for (const field of form.querySelectorAll('input')) field.readOnly = false;
        busy = submit.disabled = back.disabled = false;
        form.removeAttribute('aria-busy');
        text(labels[page] || 'Done');
    }
};
find('#copy').onclick = async () => {
    try {
        await navigator.clipboard.writeText(find('#cron').textContent);
        find('#copy').textContent = 'Copied';
    } catch {
        const r = document.createRange();
        r.selectNodeContents(find('#cron'));
        getSelection().removeAllRanges();
        getSelection().addRange(r);
        find('#copy').textContent = 'Command selected';
    }
};
checkRouting();
