(() => {
    const form = document.querySelector('#composer');
    if (!form) return;
    const el = (name) => form.elements.namedItem(name);
    const editor = document.querySelector('#rich'),
        body = el('body'),
        cat = el('category'),
        tpl = el('template'),
        sender = el('sender'),
        target = el('target'),
        sig = el('signature'),
        doc = el('document_id');
    function fill(text) {
        // Only server-sanitized formatting is admitted. Treat unknown markup as plain text.
        const safe = text.replace(/<\/?(?:strong|b|em|i|u|ol|ul|li|br|div|p|s|blockquote)>/gi, '');
        if (safe.includes('<')) editor.textContent = text;
        else editor.innerHTML = text.replace(/\r?\n/g, '<br>');
    }
    fill(body.value);
    body.hidden = true;
    editor.hidden = false;
    function sync() {
        body.value = editor.innerHTML;
    }
    editor.addEventListener('input', sync);
    editor.addEventListener('paste', (e) => {
        e.preventDefault();
        document.execCommand('insertText', false, e.clipboardData.getData('text/plain'));
        sync();
    });
    editor.addEventListener('drop', (e) => e.preventDefault());
    form.addEventListener('submit', sync);
    for (const b of form.querySelectorAll('[data-command]')) {
        b.addEventListener('mousedown', (e) => e.preventDefault());
        b.onclick = () => {
            editor.focus();
            document.execCommand(b.dataset.command, false, null);
            sync();
        };
    }
    let caret = null;
    document.addEventListener('selectionchange', () => {
        let s = getSelection();
        if (s.rangeCount && editor.contains(s.anchorNode)) caret = s.getRangeAt(0).cloneRange();
    });
    document.querySelector('#variable').onchange = (e) => {
        const v = e.target.value;
        if (!v) return;
        editor.focus();
        if (caret && editor.contains(caret.startContainer)) {
            const sel = getSelection();
            sel.removeAllRanges();
            sel.addRange(caret);
        }
        document.execCommand('insertText', false, v);
        sync();
        e.target.value = '';
    };
    function filter(select, key, value) {
        for (const option of select.options) {
            if (option.value) {
                option.hidden = option.dataset[key] !== value;
                option.disabled = option.hidden;
            }
        }
        if (select.selectedOptions[0]?.disabled) select.value = '';
    }
    function refresh() {
        const senderInfo = sender.selectedOptions[0]?.dataset;
        document.querySelector('#sender-help').textContent = senderInfo
            ? senderInfo.address + ' · ' + senderInfo.state
            : 'Select an identity';
        const general = !['Credentials', 'Verification'].includes(cat.value);
        for (const box of form.querySelectorAll('[data-kind]')) {
            const kind = box.dataset.kind;
            const on =
                kind === 'profile'
                    ? general
                    : kind === 'manual'
                      ? general && !target.value
                      : kind === 'general'
                        ? general
                        : kind === cat.value;
            box.hidden = !on;
            for (const f of box.querySelectorAll('input,select,textarea'))
                f.disabled = !on || f.dataset.allowed === '0';
        }
        document.querySelector('#address-note').hidden = general && !target.value;
        filter(tpl, 'cat', cat.value);
        if (!['intern_offer', 'employment_offer', 'experience_letter'].includes(tpl.value))
            doc.value = '';
        doc.disabled =
            !general ||
            !['intern_offer', 'employment_offer', 'experience_letter'].includes(tpl.value);
        filter(sig, 'sender', sender.value);
        filter(doc, 'target', target.value);
    }
    function route(code) {
        sender.value = code;
        if (sender.selectedIndex < 0) sender.selectedIndex = 0;
        sig.value = '';
    }
    cat.onchange = () => {
        tpl.value = '';
        route(cat.selectedOptions[0].dataset.sender);
        el('attach').checked = false;
        refresh();
    };
    tpl.onchange = () => {
        const o = tpl.selectedOptions[0];
        if (!o.value) {
            refresh();
            return;
        }
        route(o.dataset.sender);
        el('subject').value = o.dataset.subject;
        fill(o.dataset.body);
        caret = null;
        sync();
        el('attach').checked = o.dataset.attach === '1';
        document.querySelector('#extra').open =
            /{{(instructions|interview_time|task_name|interview_location)}}/.test(
                o.dataset.body + o.dataset.subject,
            );
        refresh();
    };
    target.onchange = refresh;
    sender.onchange = () => {
        sig.value = '';
        refresh();
    };
    refresh();
})();
