(() => {
    'use strict';
    const entry = document.querySelector('#entry');
    if (entry) {
        const key = location.hash.slice(1);
        history.replaceState(null, '', location.pathname);
        if (/^[0-9a-f]{64}$/.test(key)) {
            entry.elements.invitation.value = key;
            entry.submit();
        } else {
            document.querySelector('#entry-status').textContent =
                'Open the full invitation link from your email. If the link has been removed, ask for a new invitation.';
        }
        return;
    }
    const c = document.querySelector('#pad');
    if (!c) return;
    const ctx = c.getContext('2d');
    const form = document.querySelector('#accept');
    const status = document.querySelector('#pad-state');
    const method = () => form.elements.signature_method.value;
    const typed = form.elements.typed_name;
    const file = form.elements.signature_image;
    const preview = document.querySelector('#type-preview');
    const photo = document.querySelector('#image-preview');
    const photoStatus = document.querySelector('#image-status');
    const remove = document.querySelector('#remove-image');
    const approved = document.querySelector('#approved-name').textContent;
    const submit = form.querySelector('[type=submit]');
    const normalize = (value) => value.trim().replace(/\s+/gu, ' ');
    const resetConsent = () => {
        form.elements.consent.checked = false;
    };
    let imageUrl = '',
        busy = false,
        submitted = false;
    function synchronize() {
        resetConsent();
        for (const panel of form.querySelectorAll('[data-method]')) {
            panel.hidden = panel.dataset.method !== method();
            panel.querySelector('input').disabled = panel.hidden;
        }
        submit.disabled = submitted || (method() === 'upload' && busy);
    }
    for (const radio of form.querySelectorAll('[name=signature_method]')) {
        radio.addEventListener('change', synchronize);
    }
    synchronize();
    function updateName() {
        const name = normalize(typed.value);
        preview.textContent = name || 'Your signature';
        preview.classList.toggle('entered', Boolean(name));
        typed.setCustomValidity(
            name && name.toLowerCase() !== normalize(approved).toLowerCase()
                ? 'Use the full name shown on your offer.'
                : '',
        );
    }
    typed.addEventListener('input', () => {
        resetConsent();
        updateName();
    });
    updateName();
    function imageMessage(message, invalid = false) {
        file.setCustomValidity(invalid ? message : '');
        photoStatus.textContent = message;
        photoStatus.classList.toggle('invalid', invalid);
        busy = false;
        submit.disabled = submitted;
    }
    function clearImage() {
        resetConsent();
        photo.hidden = remove.hidden = true;
        photo.removeAttribute('src');
        if (imageUrl) URL.revokeObjectURL(imageUrl);
        imageUrl = '';
        imageMessage('Upload a cropped image of your signature.');
    }
    remove.onclick = () => {
        file.value = '';
        clearImage();
        file.focus();
    };
    file.addEventListener('change', () => {
        clearImage();
        const chosen = file.files[0];
        if (!chosen) return;
        remove.hidden = false;
        if (
            !/\.(png|jpe?g)$/i.test(chosen.name) ||
            (chosen.type && !['image/png', 'image/jpeg'].includes(chosen.type))
        )
            return imageMessage('Choose a PNG or JPG image.', true);
        if (chosen.size > 2097152)
            return imageMessage('This image exceeds 2 MB. Crop it and try again.', true);
        busy = true;
        submit.disabled = true;
        photoStatus.textContent = 'Checking the image…';
        const url = (imageUrl = URL.createObjectURL(chosen));
        const reader = new Image();
        reader.onload = () => {
            if (url !== imageUrl) return;
            const w = reader.naturalWidth,
                h = reader.naturalHeight;
            if (Math.max(w, h) > 4096 || w * h > 6000000 || w < 24 || h < 8)
                return imageMessage(
                    'Crop the signature to 6 megapixels or less, up to 4096 pixels per side.',
                    true,
                );
            photo.src = url;
            photo.hidden = false;
            imageMessage('Check that your signature is clear and upright.');
        };
        reader.onerror = () => {
            if (url === imageUrl)
                imageMessage('We could not read this image. Try a different PNG or JPG.', true);
        };
        reader.src = url;
    });
    let lines = [],
        current = null,
        count = 0,
        pointer = null;
    function draw() {
        ctx.clearRect(0, 0, c.width, c.height);
        ctx.strokeStyle = '#241c53';
        ctx.lineWidth = 4;
        ctx.lineCap = ctx.lineJoin = 'round';
        for (const line of lines) {
            ctx.beginPath();
            for (const [x, y] of line) ctx.lineTo(x, y);
            ctx.stroke();
        }
    }
    const point = (e) => {
        const rect = c.getBoundingClientRect();
        return [
            Math.round(1000 * Math.min(1, Math.max(0, (e.clientX - rect.left) / rect.width))),
            Math.round(350 * Math.min(1, Math.max(0, (e.clientY - rect.top) / rect.height))),
        ];
    };
    c.addEventListener('pointerdown', (e) => {
        if (pointer !== null || e.button !== 0 || lines.length >= 100 || count >= 6500) return;
        e.preventDefault();
        pointer = e.pointerId;
        c.setPointerCapture(pointer);
        current = [point(e)];
        lines.push(current);
        count++;
        form.elements.consent.checked = false;
    });
    c.addEventListener('pointermove', (e) => {
        if (e.pointerId !== pointer || !current) return;
        if (count >= 6500) {
            status.textContent = 'Drawing limit reached. Clear or undo a stroke.';
            return;
        }
        const p = point(e),
            prev = current.at(-1);
        if (prev[0] === p[0] && prev[1] === p[1]) return;
        current.push(p);
        count++;
        draw();
    });
    function finish(e) {
        if (pointer !== e.pointerId) return;
        if (current?.length === 1) {
            lines.pop();
            count--;
        }
        pointer = null;
        current = null;
        status.textContent = lines.length
            ? 'Review your signature before accepting.'
            : 'Draw inside the box.';
    }
    for (const event of ['pointerup', 'pointercancel', 'lostpointercapture'])
        c.addEventListener(event, finish);
    for (const b of form.querySelectorAll('[data-edit]'))
        b.onclick = () => {
            if (pointer !== null) return;
            if (b.dataset.edit === 'undo') lines.pop();
            else lines = [];
            count = lines.reduce((n, l) => n + l.length, 0);
            form.elements.consent.checked = false;
            draw();
            status.textContent = lines.length ? 'Last stroke removed.' : 'Draw inside the box.';
            if (b.dataset.edit === 'redraw') c.focus();
        };
    form.onsubmit = (e) => {
        if (submitted || (method() === 'upload' && busy)) {
            e.preventDefault();
            return;
        }
        if (method() === 'draw') {
            if (count < 5 || pointer !== null) {
                e.preventDefault();
                status.textContent = 'Please draw your signature before signing.';
                c.focus();
                return;
            }
            form.elements.drawing.value = JSON.stringify(lines);
        }
        submitted = true;
        submit.disabled = true;
        submit.textContent = 'Submitting…';
    };
    window.addEventListener('pageshow', (event) => {
        if (event.persisted) location.reload();
    });
})();
