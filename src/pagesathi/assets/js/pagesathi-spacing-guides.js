(() => {
    const utilities = window.pagesathiV2?.editorAppBar?.utilitiesMenu;
    const RulerIcon = window.pagesathiV2?.icons?.RulerIcon;
    if (!utilities || !RulerIcon) return;

    const sides = ['top', 'right', 'bottom', 'left'];
    const layers = ['position', 'margin', 'border', 'padding'];
    const elementSelector = '.pagesathi-element[data-id]';
    const storageKey = 'pagesathi-spacing-panel-position';
    const listeners = new Set();
    let enabled = false;
    let surface, highlights, panel, pinButton, targetLabel, cells, contentSize;
    let frame, frameEvents, frameChanges, canvasChanges, viewportChanges;
    let hoveredId, recentId, displayedId, pinnedId, dragging;
    let redrawRequest = 0;
    let position;

    const readPosition = () => {
        try {
            const value = JSON.parse(sessionStorage.getItem(storageKey));
            if (Number.isFinite(value?.x) && Number.isFinite(value?.y)) return value;
        } catch { /* Storage is optional. */ }
        return { x: 1, y: 1 };
    };
    const clamp = value => Math.max(0, Math.min(1, value));
    const px = value => `${Math.round(value * 100) / 100}px`;

    function panelRange() {
        return {
            x: Math.max(0, surface.clientWidth - panel.offsetWidth - 16),
            y: Math.max(0, surface.clientHeight - panel.offsetHeight - 16),
        };
    }

    function placePanel() {
        const range = panelRange();
        panel.style.left = px(8 + clamp(position.x) * range.x);
        panel.style.top = px(8 + clamp(position.y) * range.y);
    }

    function movePanel(left, top) {
        const range = panelRange();
        if (range.x) position.x = clamp((left - 8) / range.x);
        if (range.y) position.y = clamp((top - 8) / range.y);
        placePanel();
    }

    function rememberPosition() {
        try { sessionStorage.setItem(storageKey, JSON.stringify(position)); } catch { /* Storage is optional. */ }
    }

    function boxModelMarkup() {
        const content = '<div class="ps-box-model__content"><span>Content</span><strong>—</strong></div>';
        return layers.reduceRight((inside, layer) => {
            const name = layer[0].toUpperCase() + layer.slice(1);
            return `<div class="ps-box-model__layer" data-layer="${layer}" role="group" aria-label="${name}">
                <span class="ps-box-model__label" aria-hidden="true">${name}</span>
                ${sides.map(side => `<span class="ps-box-model__value" data-side="${side}">—</span>`).join('')}
                ${inside}
            </div>`;
        }, content);
    }

    function makeInterface() {
        position = readPosition();
        surface = document.createElement('div');
        surface.className = 'ps-spacing-guides';
        surface.hidden = true;
        surface.innerHTML = `
            <div class="ps-spacing-highlights" aria-hidden="true"></div>
            <section class="ps-spacing-panel" aria-label="Spacing Guides">
                <div class="ps-spacing-panel__header">
                    <button type="button" class="ps-spacing-panel__drag" aria-label="Move Spacing Guides panel" title="Drag to move or use the arrow keys">Spacing Guides</button>
                    <button type="button" data-pin aria-pressed="false" disabled>Pin</button>
                    <button type="button" data-close aria-label="Close Spacing Guides">×</button>
                </div>
                <p class="ps-spacing-panel__target">Hover or select a canvas element.</p>
                <div class="ps-box-model" aria-label="Element box model">${boxModelMarkup()}</div>
            </section>`;
        document.body.append(surface);
        highlights = surface.querySelector('.ps-spacing-highlights');
        panel = surface.querySelector('section');
        targetLabel = panel.querySelector('p');
        cells = layers.map(layer => Array.from(panel.querySelectorAll(`[data-layer="${layer}"] > [data-side]`)));
        contentSize = panel.querySelector('.ps-box-model__content strong');
        pinButton = panel.querySelector('[data-pin]');
        pinButton.addEventListener('click', () => {
            pinnedId = pinnedId ? null : displayedId;
            scheduleDraw();
        });
        panel.querySelector('[data-close]').addEventListener('click', () => {
            setEnabled(false);
            document.querySelector('button[aria-label="Spacing Guides"]')?.focus();
        });

        const handle = panel.querySelector('.ps-spacing-panel__drag');
        handle.addEventListener('pointerdown', event => {
            if (event.button !== 0) return;
            dragging = { x: event.clientX, y: event.clientY, left: panel.offsetLeft, top: panel.offsetTop };
            handle.setPointerCapture(event.pointerId);
        });
        handle.addEventListener('pointermove', event => {
            if (dragging) movePanel(dragging.left + event.clientX - dragging.x, dragging.top + event.clientY - dragging.y);
        });
        handle.addEventListener('lostpointercapture', () => {
            dragging = null;
            rememberPosition();
        });
        handle.addEventListener('keydown', event => {
            const steps = { ArrowLeft: [-16, 0], ArrowRight: [16, 0], ArrowUp: [0, -16], ArrowDown: [0, 16] };
            const step = steps[event.key];
            if (!step) return;
            event.preventDefault();
            movePanel(panel.offsetLeft + step[0], panel.offsetTop + step[1]);
            rememberPosition();
        });
    }

    function readBox(element) {
        const style = element.ownerDocument.defaultView.getComputedStyle(element);
        const rect = element.getBoundingClientRect();
        const edge = property => parseFloat(style.getPropertyValue(property)) || 0;
        const border = sides.map(side => edge(`border-${side}-width`));
        const padding = sides.map(side => edge(`padding-${side}`));
        const dimension = (axis, first, second) => {
            const computed = style.getPropertyValue(axis);
            if (computed.endsWith('px') && style.boxSizing !== 'border-box') return parseFloat(computed);
            const outer = computed.endsWith('px') ? parseFloat(computed) : rect[axis];
            return Math.max(0, outer - border[first] - border[second] - padding[first] - padding[second]);
        };
        return { style, edge, border, padding, width: dimension('width', 1, 3), height: dimension('height', 0, 2), rect };
    }

    function readSpacing(element) {
        const outer = readBox(element);
        // Boxed containers apply inline padding to the wrapper and block padding to its inner box.
        const innerElement = element.matches('.e-con-boxed') ? element.querySelector(':scope > .e-con-inner') : null;
        const inner = innerElement ? readBox(innerElement) : null;
        return {
            outer,
            inner,
            margin: sides.map(side => outer.edge(`margin-${side}`)),
            border: outer.border,
            padding: inner ? outer.padding.map((size, index) => size + inner.padding[index]) : outer.padding,
            position: sides.map(side => outer.style.position === 'static' ? '—' : outer.style.getPropertyValue(side)),
            width: (inner || outer).width,
            height: (inner || outer).height,
        };
    }

    function paintBands(values, project, sx, sy) {
        const output = document.createDocumentFragment();
        const band = (type, x, y, w, h, label) => {
            if (w <= 0 || h <= 0) return;
            const item = document.createElement('div');
            item.className = `ps-spacing-band ps-spacing-band--${type}`;
            Object.assign(item.style, { left: px(x), top: px(y), width: px(w), height: px(h) });
            if (w >= 28 && h >= 14) item.textContent = label;
            output.append(item);
        };
        const [mt,mr,mb,ml] = values.margin;
        const { x, y, width, height } = project(values.outer.rect);
        band('margin', x, y - mt * sy, width, mt * sy, px(mt));
        band('margin', x + width, y, mr * sx, height, px(mr));
        band('margin', x, y + height, width, mb * sy, px(mb));
        band('margin', x - ml * sx, y, ml * sx, height, px(ml));
        const paintRing = (type, box, edges, visible = true) => {
            const [t, r, b, l] = edges;
            const innerHeight = box.height - (t + b) * sy;
            if (visible) {
                band(type, box.x, box.y, box.width, t * sy, px(t));
                band(type, box.x + box.width - r * sx, box.y + t * sy, r * sx, innerHeight, px(r));
                band(type, box.x, box.y + box.height - b * sy, box.width, b * sy, px(b));
                band(type, box.x, box.y + t * sy, l * sx, innerHeight, px(l));
            }
            return { x: box.x + l * sx, y: box.y + t * sy, width: box.width - (l + r) * sx, height: innerHeight };
        };
        let box = paintRing('border', { x, y, width, height }, values.outer.border);
        box = paintRing('padding', box, values.outer.padding);
        if (values.inner) {
            box = paintRing('border', project(values.inner.rect), values.inner.border, false);
            box = paintRing('padding', box, values.inner.padding);
        }
        band('content', box.x, box.y, box.width, box.height, '');
        highlights.replaceChildren(output);

        const left = Math.max(0, x);
        const top = Math.max(0, y);
        const visibleWidth = Math.min(surface.clientWidth, x + width) - left;
        const visibleHeight = Math.min(surface.clientHeight, y + height) - top;
        if (visibleWidth <= 0 || visibleHeight <= 0) return;

        const badge = document.createElement('div');
        badge.className = 'ps-spacing-size';
        badge.textContent = `${px(values.width)} × ${px(values.height)}`;
        highlights.append(badge);

        const inset = Math.min(6, visibleWidth / 8, visibleHeight / 8);
        const scale = Math.min(1, (visibleWidth - 2 * inset) / badge.offsetWidth, (visibleHeight - 2 * inset) / badge.offsetHeight);
        badge.style.left = px(left + (visibleWidth - badge.offsetWidth * scale) / 2);
        badge.style.top = px(top + (visibleHeight - badge.offsetHeight * scale) / 2);
        if (scale < 1) badge.style.transform = `scale(${scale})`;
    }

    function draw() {
        if (!enabled) return;
        const doc = frame?.contentDocument;
        const bounds = frame?.getBoundingClientRect();
        if (!doc?.body || !bounds?.width || !bounds.height) {
            surface.hidden = true;
            return;
        }
        const left = Math.max(0, bounds.left);
        const top = Math.max(0, bounds.top);
        const width = Math.min(window.innerWidth, bounds.right) - left;
        const height = Math.min(window.innerHeight, bounds.bottom) - top;
        surface.hidden = width <= 0 || height <= 0;
        if (surface.hidden) return;
        Object.assign(surface.style, { left: px(left), top: px(top), width: px(width), height: px(height) });

        const mobile = !!frame.closest('.pagesathi-device-mobile');
        const selected = doc.querySelector(`${elementSelector}.pagesathi-element-editable`)?.dataset.id;
        const id = pinnedId || (mobile ? selected || hoveredId : hoveredId || selected) || recentId;
        const element = id ? doc.querySelector(`${elementSelector}[data-id="${CSS.escape(id)}"]`) : null;
        displayedId = element ? id : null;
        const values = element ? readSpacing(element) : null;
        const type = element?.dataset.widget_type?.split('.')[0] || element?.dataset.eType || element?.dataset.element_type;
        const name = type?.replace(/(^|[-_])([a-z])/g, (_, before, letter) => (before ? ' ' : '') + letter.toUpperCase());
        targetLabel.textContent = element ? `${name || 'Element'}${pinnedId ? ' · Pinned' : ''}` : 'Hover or select a canvas element.';
        pinButton.disabled = !element && !pinnedId;
        pinButton.setAttribute('aria-pressed', String(!!pinnedId));
        layers.forEach((layer, index) => cells[index].forEach((cell, side) => {
            const value = values?.[layer][side];
            const label = typeof value === 'number' ? value ? px(value) : '0' : value || '—';
            if (cell.textContent !== label) cell.textContent = label;
            cell.setAttribute('aria-label', `${sides[side]}: ${label}`);
        }));
        contentSize.textContent = values ? `${px(values.width)} × ${px(values.height)}` : '—';

        if (element && (pinnedId || hoveredId || selected)) {
            const sx = bounds.width / frame.contentWindow.innerWidth;
            const sy = bounds.height / frame.contentWindow.innerHeight;
            const project = rect => ({
                x: bounds.left - left + rect.left * sx,
                y: bounds.top - top + rect.top * sy,
                width: rect.width * sx,
                height: rect.height * sy,
            });
            paintBands(values, project, sx, sy);
        } else {
            highlights.replaceChildren();
        }
        if (!dragging) placePanel();
    }

    function scheduleDraw() {
        if (redrawRequest || !enabled) return;
        redrawRequest = requestAnimationFrame(() => {
            redrawRequest = 0;
            draw();
        });
    }

    function attachFrameDocument() {
        frameEvents?.abort();
        frameChanges?.disconnect();
        hoveredId = recentId = pinnedId = null;
        const doc = frame?.contentDocument;
        if (!doc?.body) return;
        frameEvents = new AbortController();
        const signal = frameEvents.signal;
        const track = event => {
            const target = event.target.closest?.(elementSelector);
            hoveredId = target?.dataset.id || null;
            if (hoveredId && !pinnedId) recentId = hoveredId;
            scheduleDraw();
        };
        doc.addEventListener('pointermove', track, { passive: true, signal });
        doc.addEventListener('pointerdown', track, { passive: true, signal });
        doc.addEventListener('pointerleave', () => {
            hoveredId = null;
            scheduleDraw();
        }, { passive: true, signal });
        doc.addEventListener('scroll', scheduleDraw, { capture: true, passive: true, signal });
        frameChanges = new MutationObserver(scheduleDraw);
        frameChanges.observe(doc.documentElement, { childList: true, subtree: true, attributes: true, attributeFilter: ['class', 'style'] });
        scheduleDraw();
    }

    function watchFrame() {
        const next = document.getElementById('pagesathi-preview-iframe');
        if (frame === next) return;
        frame?.removeEventListener('load', attachFrameDocument);
        viewportChanges?.disconnect();
        frame = next;
        if (frame) {
            frame.addEventListener('load', attachFrameDocument);
            viewportChanges = new ResizeObserver(scheduleDraw);
            viewportChanges.observe(frame);
        }
        attachFrameDocument();
        scheduleDraw();
    }

    function subscribe(listener) {
        listeners.add(listener);
        return () => listeners.delete(listener);
    }

    function setEnabled(value) {
        enabled = value;
        if (enabled) {
            if (!surface) makeInterface();
            canvasChanges = new MutationObserver(() => {
                watchFrame();
                scheduleDraw();
            });
            const canvas = document.getElementById('pagesathi-preview');
            if (canvas) canvasChanges.observe(canvas, { childList: true, subtree: true, attributes: true, attributeFilter: ['class', 'style'] });
            window.addEventListener('resize', scheduleDraw);
            watchFrame();
            scheduleDraw();
        } else {
            frame?.removeEventListener('load', attachFrameDocument);
            frame = null;
            frameEvents?.abort();
            frameChanges?.disconnect();
            canvasChanges?.disconnect();
            viewportChanges?.disconnect();
            window.removeEventListener('resize', scheduleDraw);
            surface.hidden = true;
        }
        listeners.forEach(listener => listener());
    }

    utilities.registerToggleAction({
        id: 'pagesathi-spacing-guides',
        priority: 23,
        useProps: () => ({
            icon: RulerIcon,
            title: 'Spacing Guides',
            selected: window.React.useSyncExternalStore(subscribe, () => enabled),
            onClick: () => setEnabled(!enabled),
        }),
    });
})();
