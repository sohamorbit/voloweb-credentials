/* Admin-only UI. Navigation destinations and chart data are rendered by the authorized Blade views. */
(() => {
    const one = (selector) => document.querySelector(selector);
    const all = (selector) => document.querySelectorAll(selector);
    const apps = one('#vw-apps'),
        find = one('#vw-find'),
        menu = one('#vw-menu');
    if (!apps || !find || !menu) return;
    const field = find.querySelector('input'),
        scope = find.querySelector('select');
    const results = find.querySelector('.vw-results');
    const searchLinks = [...apps.querySelectorAll('a'), ...all('.work nav[aria-label] a')].filter(
        (a, i, list) => list.findIndex((other) => other.href === a.href) === i,
    );
    const sync = () => {
        const q = field.value.trim().toLocaleLowerCase();
        results.replaceChildren();
        field.placeholder = scope.value
            ? 'Search ' + scope.selectedOptions[0].text.toLowerCase()
            : 'Find a page or action';
        if (scope.value || !q) return;
        for (const link of searchLinks) {
            const name = link.classList.contains('vw-user')
                ? 'My account'
                : link.textContent.trim();
            if (!name.toLocaleLowerCase().includes(q)) continue;
            const a = document.createElement('a');
            a.textContent = name;
            a.href = link.href;
            results.append(a);
        }
        if (!results.firstChild) {
            const hint = document.createElement('p');
            hint.textContent = 'No pages match. Choose a record type to search its contents.';
            results.append(hint);
        }
    };
    const showSearch = () => {
        if (apps.open) apps.close();
        find.showModal();
        field.focus();
        field.select();
        sync();
    };
    all('[data-vw-search]').forEach((b) => b.addEventListener('click', showSearch));
    all('[data-vw-apps]').forEach((b) => b.addEventListener('click', () => apps.showModal()));
    all('[data-close-dialog]').forEach((b) =>
        b.addEventListener('click', () => b.closest('dialog').close()),
    );
    for (const dialog of [apps, find])
        dialog.addEventListener('click', (event) => {
            const r = dialog.getBoundingClientRect();
            if (
                event.target === dialog &&
                (event.clientX < r.left ||
                    event.clientX > r.right ||
                    event.clientY < r.top ||
                    event.clientY > r.bottom)
            )
                dialog.close();
        });
    field.addEventListener('input', sync);
    scope.addEventListener('change', () => {
        sync();
        field.focus();
    });
    field.addEventListener('keydown', (e) => {
        if (e.key === 'ArrowDown' && results.querySelector('a')) {
            e.preventDefault();
            results.querySelector('a').focus();
        }
    });
    find.querySelector('form').addEventListener('submit', (e) => {
        e.preventDefault();
        if (!scope.value) {
            const first = results.querySelector('a');
            if (first) first.click();
            else field.focus();
            return;
        }
        const target = new URL(scope.value, location.origin);
        target.searchParams.set('q', field.value.trim());
        location.assign(target);
    });
    document.addEventListener('keydown', (event) => {
        if (
            (event.ctrlKey || event.metaKey) &&
            event.key.toLowerCase() === 'k' &&
            !event.target.isContentEditable
        ) {
            event.preventDefault();
            showSearch();
        }
        if (event.key === 'Escape') all('.vw-options[open]').forEach((d) => (d.open = false));
    });
    document.addEventListener('click', (e) =>
        all('.vw-options[open]').forEach((d) => {
            if (!d.contains(e.target)) d.open = false;
        }),
    );
    const current = menu.querySelector('nav [aria-current]');
    if (current) current.scrollIntoView({ block: 'nearest' });
    const mobile = matchMedia('(max-width:1000px)');
    const trigger = one('[aria-controls="vw-menu"]');
    const menuState = () => {
        menu.inert = mobile.matches && !menu.classList.contains('expanded');
        const active = mobile.matches && !menu.inert;
        one('main.work').inert = active;
        one('.vw-mobile').inert = active;
        if (active) menu.querySelector('.mobile').focus();
        else if (mobile.matches && menu.contains(document.activeElement)) trigger.focus();
    };
    new MutationObserver(menuState).observe(menu, { attributeFilter: ['class'] });
    mobile.addEventListener('change', menuState);
    menuState();
    for (const bar of all('.hr-tabs, .mailTabs, .vw-tabs, .vw-settingslinks, .com nav.smallgrid')) {
        const active = bar.querySelector('[aria-current]');
        if (active && bar.scrollWidth > bar.clientWidth)
            bar.scrollLeft = active.offsetLeft - bar.offsetLeft - 12;
    }
    for (const anchor of all('.vw-settingslinks a')) {
        anchor.addEventListener('click', () => {
            all('.vw-settingslinks a').forEach((a) => a.removeAttribute('aria-current'));
            anchor.setAttribute('aria-current', 'location');
        });
    }
    document.body.classList.add('vw-live');
    one('.vw-scope select')?.addEventListener('change', (e) => location.assign(e.target.value));
    one('.vw-show-filters')?.addEventListener('click', (e) => {
        const toggle = e.currentTarget;
        toggle.setAttribute(
            'aria-expanded',
            String(toggle.getAttribute('aria-expanded') !== 'true'),
        );
    });
    const steps = one('.work .steps');
    if (steps) {
        const reveal = () => {
            const step = steps.querySelector('[aria-current=step]');
            if (step && steps.scrollWidth > steps.clientWidth)
                steps.scrollLeft = step.offsetLeft - steps.offsetLeft - 12;
        };
        new MutationObserver(reveal).observe(steps, {
            attributeFilter: ['aria-current'],
            subtree: true,
        });
        reveal();
    }
    const creator = one('#add-person');
    if (creator) {
        const dialog = document.createElement('dialog');
        dialog.id = 'vw-create';
        dialog.setAttribute('aria-labelledby', 'person-title');
        creator.before(dialog);
        dialog.append(creator);
        const errors = one('main.work > .note.error');
        if (errors) creator.querySelector('form').before(errors);
        const openForm = one('.hr-tools a[href*="add=person"]');
        if (openForm)
            openForm.addEventListener('click', (ev) => {
                ev.preventDefault();
                dialog.showModal();
            });
        const closer = creator.querySelector('a');
        closer.addEventListener('click', (ev) => {
            ev.preventDefault();
            dialog.close();
        });
        dialog.addEventListener('close', () => openForm?.focus());
        dialog.showModal();
        if (!errors && !mobile.matches) creator.querySelector('input[name=name]')?.focus();
    }
    // One date range for both charts, with independent display modes.
    for (const panel of all('.vw-plot')) {
        const plot = panel.querySelector('.vw-graph'),
            table = panel.querySelector('.vw-data');
        const values = JSON.parse(panel.dataset.values),
            dates = JSON.parse(panel.dataset.days);
        const peak = Math.max(...values);
        const step = Math.max(1, Math.ceil(peak / 5));
        let mode = 'line';
        const svgEl = (type, props, text) => {
            const el = document.createElementNS('http://www.w3.org/2000/svg', type);
            for (const [k, v] of Object.entries(props)) el.setAttribute(k, v);
            if (text !== undefined) el.textContent = text;
            return el;
        };
        function draw() {
            const W = plot.clientWidth,
                H = plot.clientHeight;
            if (!W || !H || mode === 'table') return;
            const left = 18 + String(step * 5).length * 7,
                wide = W - left - 18,
                bottom = H - 33;
            const x = (i) => left + ((i + 0.5) * wide) / values.length;
            const y = (v) => bottom - ((bottom - 16) * v) / (step * 5);
            const graph = svgEl('svg', {
                width: W,
                height: H,
                viewBox: [0, 0, W, H],
                'aria-hidden': 'true',
            });
            for (let j = 0; j <= 5; j++) {
                const y0 = y(step * j);
                graph.append(
                    svgEl('line', { x1: left, x2: W - 10, y1: y0, y2: y0, stroke: 'var(--line)' }),
                );
                graph.append(
                    svgEl(
                        'text',
                        { x: left - 9, y: y0 + 4, 'text-anchor': 'end' },
                        (step * j).toLocaleString(),
                    ),
                );
            }
            const ticks = Math.min(dates.length, Math.max(2, Math.floor(wide / 62)));
            for (let i = 0; i < ticks; i++) {
                const k = Math.round(((values.length - 1) * i) / (ticks - 1));
                graph.append(
                    svgEl(
                        'text',
                        {
                            x: Math.max(25, Math.min(W - 25, x(k))),
                            y: H - 8,
                            'text-anchor': 'middle',
                        },
                        dates[k],
                    ),
                );
            }
            if (mode === 'line') {
                let d = 'M' + x(0) + ' ' + y(values[0]);
                for (let i = 1; i < values.length; i++) {
                    const mid = (x(i - 1) + x(i)) / 2;
                    d +=
                        ' C' +
                        mid +
                        ' ' +
                        y(values[i - 1]) +
                        ' ' +
                        mid +
                        ' ' +
                        y(values[i]) +
                        ' ' +
                        x(i) +
                        ' ' +
                        y(values[i]);
                }
                graph.append(
                    svgEl('path', {
                        d,
                        stroke: 'var(--series)',
                        'stroke-width': 2.6,
                        'stroke-linecap': 'round',
                        fill: 'none',
                    }),
                );
            } else {
                const w = Math.min((wide / values.length) * 0.64, 25);
                values.forEach((v, i) =>
                    graph.append(
                        svgEl('rect', {
                            x: x(i) - w / 2,
                            y: y(v),
                            width: w,
                            height: bottom - y(v),
                            fill: 'var(--series)',
                            rx: Math.min(3, w * 0.25),
                        }),
                    ),
                );
            }
            const marker = svgEl('circle', {
                r: 4,
                stroke: 'var(--card)',
                fill: 'var(--series)',
                'stroke-width': 2,
                visibility: 'hidden',
            });
            graph.append(marker);
            const tip = document.createElement('span');
            tip.className = 'vw-tip';
            tip.hidden = true;
            plot.replaceChildren(graph, tip);
            if (!peak) {
                const label = document.createElement('span');
                label.className = 'vw-empty';
                label.textContent =
                    panel.dataset.name === 'Verification activity'
                        ? 'No verification requests in this period'
                        : 'No credentials issued in this period';
                plot.append(label);
            }
            function point(e) {
                const i = Math.min(
                    values.length - 1,
                    Math.max(
                        0,
                        Math.floor(
                            ((e.clientX - graph.getBoundingClientRect().left - left) *
                                values.length) /
                                wide,
                        ),
                    ),
                );
                marker.setAttribute('cx', x(i));
                marker.setAttribute('cy', y(values[i]));
                marker.setAttribute('visibility', 'visible');
                tip.textContent = dates[i] + ' · ' + values[i].toLocaleString();
                tip.hidden = false;
                tip.style.left =
                    Math.max(8, Math.min(W - tip.offsetWidth - 8, x(i) - tip.offsetWidth / 2)) +
                    'px';
                tip.style.top = Math.max(0, y(values[i]) - 42) + 'px';
            }
            graph.addEventListener('pointermove', point);
            graph.addEventListener('pointerdown', point);
            graph.addEventListener('pointerleave', () => {
                tip.hidden = true;
                marker.setAttribute('visibility', 'hidden');
            });
        }
        const buttons = panel.querySelectorAll('[data-vw-mode]');
        const options = panel.querySelector('.vw-options');
        const dismiss = () => {
            options.open = false;
            options.querySelector('summary').focus();
        };
        buttons.forEach((b) =>
            b.addEventListener('click', () => {
                mode = b.dataset.vwMode;
                buttons.forEach((el) => el.setAttribute('aria-pressed', String(el === b)));
                dismiss();
                plot.hidden = mode === 'table';
                table.hidden = !plot.hidden;
                draw();
            }),
        );
        const expand = panel.querySelector('[data-vw-expand]');
        expand.addEventListener('click', () => {
            dismiss();
            const dialog = document.createElement('dialog');
            dialog.className = 'vw-expanded';
            dialog.setAttribute('aria-label', panel.dataset.name);
            const closeButton = document.createElement('button');
            closeButton.type = 'button';
            closeButton.className = 'icon';
            closeButton.textContent = '×';
            closeButton.setAttribute('aria-label', 'Close expanded chart');
            closeButton.addEventListener('click', () => dialog.close());
            panel.before(dialog);
            dialog.append(closeButton, panel);
            expand.hidden = true;
            dialog.addEventListener(
                'close',
                () => {
                    dialog.replaceWith(panel);
                    expand.hidden = false;
                    dismiss();
                    draw();
                },
                { once: true },
            );
            dialog.showModal();
            draw();
        });
        panel.querySelector('[data-vw-export]')?.addEventListener('click', () => {
            dismiss();
            const rows = [
                'Date,' + panel.dataset.name,
                ...values.map((value, i) => dates[i] + ',' + value),
            ];
            const link = document.createElement('a');
            link.href = URL.createObjectURL(
                new Blob([rows.join('\r\n')], { type: 'text/csv;charset=utf-8' }),
            );
            link.download = panel.dataset.name.toLowerCase().replaceAll(' ', '-') + '.csv';
            link.click();
            setTimeout(() => URL.revokeObjectURL(link.href), 1000);
        });
        new ResizeObserver(draw).observe(plot);
        draw();
    }
})();
