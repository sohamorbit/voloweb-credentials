const $ = (s) => document.querySelector(s),
    all = (s) => [...document.querySelectorAll(s)];
const form = $('#wizard'),
    f = (k) => form.elements.namedItem(k),
    steps = all('.step'),
    pages = all('[data-page]'),
    prev = $('#prev'),
    next = $('#next'),
    projects = $('#projects'),
    img = $('#live'),
    msg = $('#previewState'),
    issue = $('#issue');
let step = +form.dataset.start,
    seq = Date.now(),
    timer,
    abort,
    url;
f('unit').setAttribute('list', 'units');
function summary() {
    const el = $('#reviewFields');
    el.replaceChildren();
    for (const k of [
        'name',
        'email',
        'designation',
        'status',
        'issue_date',
        'expires',
        'signature_id',
        'template_id',
        'number',
    ]) {
        const c = f(k),
            line = document.createElement('p');
        line.textContent =
            c.closest('label').firstChild.textContent.trim() +
            ' · ' +
            (c.value ? c.selectedOptions?.[0].text || c.value : k === 'number' ? 'Automatic' : '—');
        el.append(line);
    }
    for (const p of projects.children) {
        const line = document.createElement('p');
        line.textContent =
            p.querySelector('input').value +
            ' · ' +
            p.querySelector('select:last-of-type[name$="[visibility]"]').value;
        el.append(line);
    }
}
function show(n) {
    step = n;
    steps.forEach((s, i) => {
        s.setAttribute('aria-current', n === i ? 'step' : 'false');
        pages[i].hidden = i !== n;
    });
    prev.hidden = n === 0;
    next.hidden = n === 4;
    if (issue) issue.hidden = n !== 4;
    if ($('#approval')) $('#approval').hidden = n !== 4;
    if (n === 4) summary();
}
steps.forEach((s, i) => (s.onclick = () => show(i)));
prev.onclick = () => show(step - 1);
next.onclick = () => show(step + 1);
form.addEventListener(
    'invalid',
    (e) => {
        const n = pages.findIndex((p) => p.contains(e.target));
        if (n >= 0) show(n);
    },
    true,
);
form.addEventListener('click', (e) => {
    const b = e.target.closest('[data-add]');
    if (b) {
        const html = $('#newproject').innerHTML.replaceAll('INDEX', seq++);
        projects.insertAdjacentHTML('beforeend', html);
        const input = projects.lastElementChild.querySelector('input');
        input.value = b.dataset.add;
        input.focus();
        changed();
    }
    if (e.target.matches('[data-remove]')) {
        e.target.closest('.project').remove();
        changed();
    }
});
f('recipient_id').onchange = () => {
    const p = JSON.parse(f('recipient_id').selectedOptions[0].dataset.person || '{}');
    for (const k of ['name', 'email', 'department', 'college', 'reference', 'designation'])
        f(k).value = p[k] || '';
    changed();
};
f('type_id').onchange = () => {
    if (f('type_id').value) f('title').value = f('type_id').selectedOptions[0].text;
    changed();
};
f('signature_id').onchange = () => {
    f('signature_title').value = JSON.parse(form.dataset.signers)[f('signature_id').value] || '';
    changed();
};
async function preview() {
    if (!f('name').value.trim() || !f('title').value.trim()) {
        img.hidden = true;
        msg.hidden = false;
        msg.textContent = 'Enter a name and title to see the preview.';
        return;
    }
    abort = new AbortController();
    const data = new FormData(form);
    data.delete('photo');
    try {
        const res = await fetch(document.documentElement.dataset.portalPath + '/admin/preview', {
            method: 'POST',
            headers: { Accept: 'application/json' },
            body: data,
            signal: abort.signal,
        });
        if (!res.ok)
            throw new Error(
                res.status === 422
                    ? (await res.json()).message
                    : 'Preview unavailable. Check your session and try again.',
            );
        if (url) URL.revokeObjectURL(url);
        url = URL.createObjectURL(await res.blob());
        img.src = url;
        img.hidden = false;
        msg.hidden = true;
    } catch (e) {
        if (e.name === 'AbortError') return;
        img.hidden = true;
        msg.hidden = false;
        msg.textContent = e.message;
    }
}
function dates() {
    const start = f('start').valueAsDate,
        end = f('end').valueAsDate,
        out = $('#duration');
    out.textContent = '';
    if (!start || !end || end < start) return;
    const d = start.getUTCDate(),
        monthsBetween = (a, b) =>
            (b.getUTCFullYear() - a.getUTCFullYear()) * 12 + b.getUTCMonth() - a.getUTCMonth();
    const mark = (n) =>
        new Date(
            Date.UTC(
                start.getUTCFullYear(),
                start.getUTCMonth() + n,
                Math.min(
                    d,
                    new Date(
                        Date.UTC(start.getUTCFullYear(), start.getUTCMonth() + n + 1, 0),
                    ).getUTCDate(),
                ),
            ),
        );
    const next = new Date(+end + 86400000);
    const until = d === 1 && next.getUTCDate() === 1 ? next : end;
    let n = monthsBetween(start, until);
    if (mark(n) > until) n--;
    const days = Math.round((until - mark(n)) / 86400000),
        parts = [];
    if (n) parts.push(n + (n === 1 ? ' month' : ' months'));
    if (days || !n) parts.push(Math.max(1, days) + (days > 1 ? ' days' : ' day'));
    out.textContent = parts.join(' ');
}
function changed() {
    dates();
    abort?.abort();
    clearTimeout(timer);
    timer = setTimeout(preview, 480);
    if (issue) {
        issue.querySelectorAll('button,input').forEach((el) => (el.disabled = true));
        $('#dirty').hidden = false;
    }
}
form.addEventListener('input', changed);
show(step);
dates();
preview();
