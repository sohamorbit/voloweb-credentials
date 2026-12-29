const $ = (s) => document.querySelector(s),
    form = $('#designer'),
    f = (k) => form.elements.namedItem(k),
    board = $('#canvas'),
    list = $('#selected'),
    props = [...document.querySelectorAll('[data-prop]')];
let data = JSON.parse(form.dataset.item),
    selected = data.elements.findIndex((e) => e.kind === 'name'),
    history = [],
    future = [],
    drag = null;
const branded = ['builtin:founder-v1', 'builtin:founder-v2'].includes(data.background);
const layer = () => data.elements[selected],
    round = (n) => Math.round(n * 100) / 100,
    clamp = (n, a, b) => round(Math.max(a, Math.min(n, b)));
const save = () => {
    history.push(JSON.stringify(data));
    if (history.length > 70) history.shift();
    future = [];
};
const titles = {
    website: location.hostname,
    issuer: 'Organization',
    message: 'Personal message',
    name: 'Recipient name',
    logo: 'Organization logo',
    qr: 'QR code',
    id: 'Credential ID',
    title: 'Certificate of completion',
    body: 'Description and achievements',
    position: 'Signature designation',
    url: location.hostname,
    designation: 'Recipient designation',
    duration: 'Start – end',
    date: 'Issue date',
    signer: 'Authorized signatory',
    signature: 'Signature',
};
function normalize(e) {
    const min = e.kind === 'qr' ? 25 : 0.1;
    e.w = clamp(e.w, min, data.width);
    e.h = clamp(e.h, min, data.height);
    e.x = clamp(e.x, 0, data.width - e.w);
    e.y = clamp(e.y, 0, data.height - e.h);
}
function draw(refresh = true) {
    selected = Math.min(data.elements.length - 1, Math.max(0, selected));
    const W = data.width,
        H = data.height;
    board.style.aspectRatio = W + '/' + H;
    board.style.backgroundColor = data.paper;
    board.style.maxWidth = Math.min(1100, (650 * W) / H) + 'px';
    board.replaceChildren();
    if (refresh) {
        $('#paperSize').value = ['297,210', '210,297'].includes(W + ',' + H) ? W + ',' + H : '';
        for (const key of ['width', 'height', 'paper']) f(key).value = data[key];
        list.replaceChildren();
        data.elements.forEach((e, i) =>
            list.add(
                new Option(i + 1 + ' · ' + (e.kind === 'text' ? e.text.slice(0, 22) : e.kind), i),
            ),
        );
        list.value = selected;
        for (const p of props) {
            p.value = layer()?.[p.dataset.prop] ?? '';
            if (p.dataset.prop === 'text') p.closest('label').hidden = layer()?.kind !== 'text';
        }
    }
    data.elements.forEach((e, i) => {
        const el = document.createElement('div');
        el.dataset.idx = i;
        el.className = 'layer ' + e.kind + (selected === i ? ' chosen' : '');
        const size = (((board.clientWidth / W) * 25.4) / 72) * e.size;
        Object.assign(el.style, {
            left: (e.x / W) * 100 + '%',
            top: (e.y / H) * 100 + '%',
            width: (e.w / W) * 100 + '%',
            height: (e.h / H) * 100 + '%',
            color: e.color,
            fontSize: size + 'px',
            fontFamily: ['Serif', 'Formal'].includes(e.font)
                ? 'Georgia,serif'
                : ['Medium', 'Display', 'Strong'].includes(e.font)
                  ? 'Jakarta,Arial,sans-serif'
                  : 'Arial,sans-serif',
            fontWeight:
                { Formal: 700, Bold: 700, Display: 800, Strong: 700, Medium: 500 }[e.font] || 400,
            textAlign: e.align,
        });
        if (e.kind === 'block') el.style.background = e.color;
        else if (e.kind === 'border') el.style.border = Math.max(0.5, size) + 'px solid ' + e.color;
        else if (e.kind === 'logo') {
            const img = document.createElement('img');
            img.src =
                document.documentElement.dataset.portalPath +
                (data.background === 'builtin:founder-v1' ? '/brand/dark_logo' : '/brand/logo');
            img.draggable = false;
            img.alt = 'Logo';
            el.append(img);
        } else {
            const t = document.createElement('span');
            t.textContent = e.kind === 'text' ? e.text : titles[e.kind];
            if (data.background === 'builtin:voloweb-wave-v1') {
                if (['title', 'name'].includes(e.kind)) t.textContent = t.textContent.toUpperCase();
                el.style.display = 'flex';
                el.style.alignItems = 'center';
                t.style.width = '100%';
                t.style.height = 'auto';
                t.style.maxHeight = '100%';
            }
            if (branded) {
                if (e.kind === 'title') {
                    t.textContent = 'I N T E R N S H I P   C O M P L E T I O N';
                }
                if (['name', 'signer'].includes(e.kind))
                    t.textContent = t.textContent.toUpperCase();
                el.style.display = 'flex';
                el.style.alignItems = 'center';
                t.style.width = '100%';
                t.style.height = 'auto';
                t.style.maxHeight = '100%';
            }
            el.append(t);
        }
        if (selected === i) {
            const grip = document.createElement('b');
            grip.className = 'grip';
            el.append(grip);
        }
        board.append(el);
    });
    $('#undo').disabled = !history.length;
    $('#redo').disabled = !future.length;
    f('layers').value = JSON.stringify(data.elements);
}
list.onchange = () => {
    selected = +list.value;
    draw();
};
$('#undo').onclick = () => {
    if (!history.length) return;
    future.push(JSON.stringify(data));
    data = JSON.parse(history.pop());
    draw();
};
$('#redo').onclick = () => {
    if (!future.length) return;
    history.push(JSON.stringify(data));
    data = JSON.parse(future.pop());
    draw();
};
$('#addLayer').onclick = () => {
    save();
    const kind = $('#kind').value;
    const e = {
        kind,
        x: 10,
        y: 10,
        w: kind === 'qr' ? 33 : 80,
        h: kind === 'qr' ? 33 : 13,
        size: kind === 'border' ? 1 : 14,
        color: '#362562',
        font: 'Sans',
        align: 'center',
        text: kind === 'text' ? 'New text' : '',
    };
    if (['border', 'block'].includes(kind)) {
        data.elements.unshift(e);
        selected = 0;
    } else selected = data.elements.push(e) - 1;
    draw();
};
$('#deleteLayer').onclick = () => {
    if (data.elements.length < 2) return;
    save();
    data.elements.splice(selected, 1);
    draw();
};
board.onpointerdown = (ev) => {
    const box = ev.target.closest('.layer');
    if (!box) return;
    ev.preventDefault();
    selected = +box.dataset.idx;
    save();
    drag = {
        start: { ...layer() },
        x: ev.clientX,
        y: ev.clientY,
        resize: ev.target.matches('.grip'),
    };
    board.setPointerCapture(ev.pointerId);
    draw();
};
board.onpointermove = (ev) => {
    if (!drag) return;
    const dx = ((ev.clientX - drag.x) / board.clientWidth) * data.width,
        dy = ((ev.clientY - drag.y) / board.clientHeight) * data.height;
    const [a, b] = drag.resize ? ['w', 'h'] : ['x', 'y'];
    layer()[a] = drag.start[a] + dx;
    layer()[b] = drag.start[b] + dy;
    normalize(layer());
    draw();
};
board.onpointerup = board.onpointercancel = () => (drag = null);
props.forEach((p) => {
    p.oninput = () => {
        save();
        layer()[p.dataset.prop] = p.type === 'number' ? +p.value : p.value;
        normalize(layer());
        draw(false);
    };
    p.onchange = () => draw();
});
function resize(w, h) {
    if (Math.min(w, h) < 100 || Math.max(w, h) > 500) return;
    save();
    const sx = w / data.width,
        sy = h / data.height;
    data.width = w;
    data.height = h;
    data.elements.forEach((e) => {
        e.x *= sx;
        e.y *= sy;
        e.w *= sx;
        e.h *= sy;
        normalize(e);
    });
    draw();
}
$('#paperSize').onchange = (e) => {
    if (e.target.value) resize(...e.target.value.split(',').map(Number));
};
f('width').onchange = f('height').onchange = () => {
    $('#paperSize').value = '';
    resize(+f('width').value, +f('height').value);
};
f('paper').oninput = (e) => {
    save();
    data.paper = e.target.value;
    draw(false);
};
f('background').onchange = (e) => {
    if (e.target.files[0])
        board.style.backgroundImage = 'url(' + URL.createObjectURL(e.target.files[0]) + ')';
};
if (f('clear'))
    f('clear').onchange = (e) =>
        (board.style.backgroundImage = e.target.checked
            ? 'none'
            : 'url(' + location.pathname + '/background)');
new ResizeObserver(() => draw(false)).observe(board);
draw();
