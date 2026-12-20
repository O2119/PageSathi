/** Read-only source inspector. Uses the active document and its existing CSS compiler. */
(() => {
    'use strict';
    const menu = window.pagesathiV2?.editorAppBar?.utilitiesMenu;
    const React = window.React;
    if (!menu || !React) return;
    const storageKey = 'pagesathi.codeView.v1';
    let saved = {};
    try { saved = JSON.parse(sessionStorage.getItem(storageKey) || '{}') || {}; } catch (_) { /* Storage is optional. */ }
    const state = {
        open: false, tab: saved.tab === 'css' ? 'css' : 'html',
        follow: saved.follow !== false, wrap: saved.wrap !== false,
        width: Math.max(340, Math.min(800, Number(saved.width) || 510)), expanded: false
    };
    const listeners = new Set();
    let panel, ui = {}, timer, observer, frameDocument, lastRequest = '', requestVersion = 0;
    let currentId = 0, html = '', rawHTML = '', css = '', lastRendered = '', poll, opener, bound = false;
    let htmlRanges = new Map(), cssRanges = [], cssFocusLine = 0, selectionIds = [], focusId = '', lastFollowKey = '';
    let displayedContext = '';
    const scrollPositions = new Map();
    const persist = () => { try { sessionStorage.setItem(storageKey, JSON.stringify({ ...state, open: false, expanded: false })); } catch (_) {} };
    const subscribe = listener => { listeners.add(listener); return () => listeners.delete(listener); };
    function codeIcon() {
        return React.createElement('span', { className: 'ps-code-toolbar-label' },
            React.createElement('svg', { viewBox: '0 0 24 24', fill: 'none', 'aria-hidden': true },
                React.createElement('path', { d: 'm8 6-6 6 6 6M16 6l6 6-6 6M14 3l-4 18', stroke: 'currentColor', strokeWidth: 1.7, strokeLinecap: 'round', strokeLinejoin: 'round' })),
            React.createElement('span', null, 'Code'));
    }
    menu.registerToggleAction({
        id: 'pagesathi-code-view', priority: 22,
        useProps: () => ({ icon: codeIcon, title: 'Code View',
            selected: React.useSyncExternalStore(subscribe, () => state.open),
            onClick: event => { opener = event?.currentTarget || document.activeElement; setOpen(!state.open); },
            'aria-controls': 'ps-code-view', 'aria-expanded': state.open
        })
    });

    function button(label, text, action, className = '') {
        const el = document.createElement('button');
        el.type = 'button'; el.className = className; el.title = label; el.setAttribute('aria-label', label); el.textContent = text;
        el.addEventListener('click', action); return el;
    }
    function createPanel() {
        if (panel) return;
        panel = document.createElement('aside'); panel.id = 'ps-code-view';
        panel.setAttribute('aria-labelledby', 'ps-code-title'); panel.hidden = true;
        panel.innerHTML = `<div class="ps-code-resize" role="separator" tabindex="0" aria-label="Resize Code panel" aria-orientation="vertical" aria-valuemin="340" aria-valuemax="800"></div>
            <header class="ps-code-header"><h2 id="ps-code-title"><span aria-hidden="true">&lt;/&gt;</span> Code</h2><span class="ps-code-badge">Read-only</span><span class="ps-code-live">Live</span><div class="ps-code-actions"></div></header>
            <div class="ps-code-context"><div class="ps-code-follow-row"><span class="ps-code-scope-label">Full template</span></div><p class="ps-code-selection" aria-live="polite"></p></div>
            <div class="ps-code-tabs" role="tablist" aria-label="Code language"></div>
            <div class="ps-code-tools"><label class="ps-code-search"><span aria-hidden="true">⌕</span><input type="search" aria-label="Search code" placeholder="Search code…" autocomplete="off" spellcheck="false"></label><span class="ps-code-count"></span></div>
            <p class="ps-code-message" role="status" aria-live="polite"></p>
            <div class="ps-code-source" role="tabpanel" id="ps-code-source" tabindex="0" aria-label="Read-only HTML code"><ol class="ps-code-lines"></ol></div>
            <footer class="ps-code-footer"><span class="ps-code-status" role="status">Synced with canvas</span><span>Read-only</span></footer>`;
        document.body.append(panel);
        const q = selector => panel.querySelector(selector);
        ui = { selection: q('.ps-code-selection'), tabs: q('.ps-code-tabs'),
            source: q('.ps-code-source'), lines: q('.ps-code-lines'), search: q('input'), count: q('.ps-code-count'),
            status: q('.ps-code-status'), message: q('.ps-code-message'), resize: q('.ps-code-resize') };
        q('.ps-code-actions').append(
            ui.expand = button('Expand Code panel', '⤢', () => { state.expanded = !state.expanded; layout(); }),
            button('Close Code panel', '×', () => setOpen(false)));
        ui.follow = button('Follow selection', 'Follow selection', () => {
            state.follow = !state.follow; lastFollowKey = ''; syncControls(); render(); persist();
        }, 'ps-code-follow');
        ui.follow.title = 'Automatically scroll to selected code. Turn off to browse freely; highlighting stays visible.';
        q('.ps-code-follow-row').append(ui.follow);
        for (const value of ['html', 'css']) {
            const el = button(value.toUpperCase(), value.toUpperCase(), () => { state.tab = value; syncControls(); render(); persist(); });
            el.id = 'ps-code-tab-' + value; el.dataset.value = value; el.setAttribute('role', 'tab'); el.setAttribute('aria-controls', 'ps-code-source'); ui.tabs.append(el);
        }
        q('.ps-code-tools').append(
            ui.wrap = button('Wrap lines', '↵ Wrap', () => { state.wrap = !state.wrap; syncControls(); persist(); }),
            ui.copy = button('Copy code', '⧉ Copy', copy));
        ui.retry = button('Retry source rendering', 'Retry', () => { lastRequest = ''; refresh(); });
        ui.retry.hidden = true; q('.ps-code-footer').append(ui.retry);
        ui.search.addEventListener('input', () => render(true));
        ui.tabs.addEventListener('keydown', event => {
            if (!['ArrowLeft', 'ArrowRight', 'Home', 'End'].includes(event.key)) return;
            const items = [...ui.tabs.querySelectorAll('[role="tab"]')], index = items.indexOf(document.activeElement);
            const next = event.key === 'Home' ? 0 : event.key === 'End' ? items.length - 1 : (index + (event.key === 'ArrowRight' ? 1 : -1) + items.length) % items.length;
            event.preventDefault(); items[next].focus(); items[next].click();
        });
        panel.addEventListener('keydown', event => { if (event.key === 'Escape') { event.stopPropagation(); setOpen(false); } });
        ui.resize.addEventListener('keydown', event => {
            if (!['ArrowLeft', 'ArrowRight', 'Home', 'End'].includes(event.key)) return;
            event.preventDefault(); state.expanded = false;
            state.width = event.key === 'Home' ? 340 : event.key === 'End' ? maxWidth() : state.width + (event.key === 'ArrowLeft' ? 20 : -20);
            layout(); persist();
        });
        ui.resize.addEventListener('pointerdown', event => {
            if (event.button !== 0) return;
            event.preventDefault(); state.expanded = false; ui.resize.setPointerCapture(event.pointerId);
            const startX = event.clientX, startWidth = panel.getBoundingClientRect().width;
            document.body.classList.add('ps-code-resizing');
            const move = e => { state.width = startWidth + startX - e.clientX; layout(); };
            const end = () => { document.body.classList.remove('ps-code-resizing'); ui.resize.removeEventListener('pointermove', move); ui.resize.removeEventListener('pointerup', end); ui.resize.removeEventListener('lostpointercapture', end); persist(); };
            ui.resize.addEventListener('pointermove', move); ui.resize.addEventListener('pointerup', end); ui.resize.addEventListener('lostpointercapture', end);
        });
        window.addEventListener('resize', layout);
        document.addEventListener('pointerup', schedule, true);
        document.addEventListener('keyup', schedule, true);
        syncControls();
    }
    function maxWidth() { return Math.max(340, Math.min(1000, window.innerWidth - 420)); }
    function layout() {
        if (!panel) return;
        state.width = Math.max(340, Math.min(maxWidth(), state.width));
        const width = state.expanded ? maxWidth() : state.width;
        document.body.style.setProperty('--ps-code-width', width + 'px');
        const rect = document.querySelector('#pagesathi-editor-wrapper')?.getBoundingClientRect();
        panel.style.top = Math.max(0, rect?.top || 0) + 'px';
        ui.resize.setAttribute('aria-valuenow', Math.round(width));
        ui.resize.setAttribute('aria-valuemax', maxWidth());
        ui.expand.setAttribute('aria-label', state.expanded ? 'Restore Code panel size' : 'Expand Code panel');
        ui.expand.title = state.expanded ? 'Restore Code panel size' : 'Expand Code panel';
        ui.expand.setAttribute('aria-pressed', String(state.expanded));
    }
    function syncControls() {
        for (const tab of ui.tabs.children) { const selected = tab.dataset.value === state.tab; tab.setAttribute('aria-selected', String(selected)); tab.tabIndex = selected ? 0 : -1; }
        ui.follow.setAttribute('aria-pressed', String(state.follow));
        ui.source.setAttribute('aria-labelledby', 'ps-code-tab-' + state.tab);
        ui.source.setAttribute('aria-label', 'Read-only ' + state.tab.toUpperCase() + ' code');
        ui.source.classList.toggle('ps-code-nowrap', !state.wrap);
        ui.wrap.setAttribute('aria-pressed', String(state.wrap));
    }
    function setOpen(value) {
        createPanel(); state.open = value; panel.hidden = !value;
        document.body.classList.toggle('ps-code-open', value);
        listeners.forEach(listener => listener());
        if (value) {
            if (!bound && window.pagesathi?.channels?.editor) { pagesathi.channels.editor.on('change', schedule); pagesathi.on('document:loaded preview:loaded', schedule); bound = true; }
            lastFollowKey = ''; layout(); bindPreview(); refresh(); poll = window.setInterval(refresh, 700); ui.tabs.querySelector('[aria-selected="true"]').focus();
        }
        else { clearInterval(poll); clearTimeout(timer); unbindPreview(); requestVersion++; lastRequest = ''; opener?.focus?.(); }
    }
    function unbindPreview() {
        observer?.disconnect();
        frameDocument?.removeEventListener('pointerup', schedule, true);
        frameDocument?.removeEventListener('keyup', schedule, true);
        frameDocument = null;
    }
    function bindPreview() {
        const doc = document.querySelector('#pagesathi-preview-iframe')?.contentDocument;
        if (!doc || doc === frameDocument) return;
        unbindPreview(); frameDocument = doc;
        doc.addEventListener('pointerup', schedule, true);
        doc.addEventListener('keyup', schedule, true);
        observer = new MutationObserver(records => {
            if (records.some(record => record.type === 'characterData' || record.type === 'childList' || (record.type === 'attributes' && !['class', 'style'].includes(record.attributeName)))) schedule();
        });
        observer.observe(doc.documentElement, { subtree: true, childList: true, characterData: true, attributes: true, attributeFilter: ['src', 'href', 'title', 'data-id'] });
    }
    function schedule() { if (state.open) { clearTimeout(timer); timer = setTimeout(refresh, 220); } }
    function snapshot() {
        const ed = window.pagesathi, doc = ed?.documents?.getCurrent();
        if (!doc?.container?.model) return null;
        const data = doc.container.model.get('elements')?.toJSON({ remove: ['default', 'editSettings', 'defaultEditSettings'] });
        if (!Array.isArray(data)) return null;
        const byId = new Map();
        function index(nodes) { for (const item of nodes) { byId.set(item.id, item); index(item.elements || []); } }
        index(data);
        const view = ed.getPanelView()?.getCurrentPageView()?.getOption?.('editedElementView');
        const viewContainer = view?.getContainer?.();
        const viewId = !view?.isDestroyed && (!viewContainer?.document?.id || Number(viewContainer.document.id) === Number(doc.id)) ? view?.getEditModel?.()?.get('id') : '';
        const containers = ed.selection?.getElements?.() || [];
        let ids = containers.filter(container => !container.document?.id || Number(container.document.id) === Number(doc.id))
            .map(container => container.id || container.model?.get?.('id')).filter(id => byId.has(id));
        if (!ids.length && byId.has(viewId)) ids = [viewId];
        ids = [...new Set(ids)];
        const selected = ids.includes(viewId) ? viewId : (ids[ids.length - 1] || '');
        return { doc, data, selected, selectedIds: ids, node: byId.get(selected) || null, nodes: ids.map(id => byId.get(id)) };
    }
    function nodeIds(nodes) {
        const ids = new Set();
        function add(items) { for (const item of items) { ids.add(item.id); add(item.elements || []); } }
        add(nodes); return ids;
    }
    function compiledCSS(snap) {
        const doc = frameDocument;
        if (!doc) return { source: '', ranges: [], focusLine: 0 };
        const ids = nodeIds(snap.data), selected = nodeIds(snap.nodes), primary = nodeIds(snap.node ? [snap.node] : []);
        const pieces = new Map();
        function addPiece(text, highlighted = false, focused = false) {
            if (!text?.trim()) return;
            text = text.trim();
            const previous = pieces.get(text);
            pieces.set(text, { selected: highlighted || previous?.selected, focused: focused || previous?.focused });
        }
        const pageStyle = doc.getElementById('pagesathi-style-page-' + snap.doc.id)?.textContent;
        addPiece(pageStyle);
        // These style nodes are produced by ControlsCSSParser, including all devices and states.
        for (const id of ids) {
            addPiece(doc.getElementById('pagesathi-style-' + id)?.textContent, selected.has(id), primary.has(id));
        }
        // Atomic CSS is compiled into stylesheet rules rather than individual classic style nodes.
        const documentRoot = doc.querySelector('[data-pagesathi-id="' + snap.doc.id + '"]');
        function classesFor(roots) {
            const names = new Set();
            for (const root of roots) if (root) for (const el of [root, ...root.querySelectorAll('[class]')]) for (const name of el.classList) {
                if (/^e-[a-zA-Z0-9_-]+$/.test(name) && !/^e-(con(?:-|$)|flex$|grid$|child$|parent$|font-icon-)/.test(name)) names.add(name);
            }
            return names.size ? new RegExp('\\.(?:' + [...names].join('|') + ')(?![a-zA-Z0-9_-])') : null;
        }
        const allClasses = classesFor([documentRoot]);
        if (allClasses) {
            const rootsFor = values => [...values].flatMap(id => [...(documentRoot?.querySelectorAll('[data-id="' + CSS.escape(id) + '"]') || [])]
                .filter(element => element.closest('[data-pagesathi-id]')?.getAttribute('data-pagesathi-id') === String(snap.doc.id)));
            const selectedClasses = classesFor(rootsFor(snap.selectedIds)), primaryClasses = classesFor(rootsFor(snap.selected ? [snap.selected] : []));
            function filterRules(rules, headers = []) {
                for (const rule of rules) {
                    if (rule.selectorText && allClasses.test(rule.selectorText) && !rule.selectorText.includes('.pagesathi-edit-mode')) {
                        const text = headers.reduceRight((inner, header) => header + '{' + inner + '}', rule.cssText);
                        addPiece(text, selectedClasses?.test(rule.selectorText), primaryClasses?.test(rule.selectorText));
                    } else if (rule.cssRules?.length) {
                        const header = rule.cssText.match(/^(?:[^"'{}]|"(?:\\.|[^"\\])*"|'(?:\\.|[^'\\])*')*/)?.[0]?.trim();
                        if (header) filterRules(rule.cssRules, [...headers, header]);
                    }
                }
            }
            for (const sheet of doc.styleSheets) {
                if (/editor-preview/.test(sheet.ownerNode?.id || '') || /\/editor-preview[^/]*\.css/.test(sheet.href || '')) continue;
                try { filterRules(sheet.cssRules); } catch (_) { /* Cross-origin theme sheets are outside this document's generated CSS. */ }
            }
        }
        const lines = [], ranges = []; let focusLine = 0;
        for (const [text, owner] of pieces) {
            const formatted = formatCSS(text); if (!formatted) continue;
            if (lines.length) lines.push('');
            const start = lines.length + 1; lines.push(...formatted.split('\n'));
            if (owner.selected) ranges.push([start, lines.length]);
            if (owner.focused && !focusLine) focusLine = start;
        }
        return { source: lines.join('\n'), ranges, focusLine };
    }
    function message(text, error = false) { ui.message.textContent = text; ui.message.hidden = !text; ui.message.classList.toggle('ps-code-error', error); ui.retry.hidden = !error; }
    function refresh() {
        if (!state.open) return;
        bindPreview(); const snap = snapshot();
        if (!snap) { requestVersion++; lastRequest = ''; html = ''; css = ''; htmlRanges.clear(); cssRanges = []; selectionIds = []; focusId = ''; render(); message('Waiting for the active document…'); return; }
        if (currentId !== snap.doc.id) { currentId = snap.doc.id; html = ''; css = ''; htmlRanges.clear(); cssRanges = []; lastRequest = ''; lastFollowKey = ''; }
        selectionIds = snap.selectedIds; focusId = snap.selected;
        const name = (snap.node?.settings?._title || snap.node?.widgetType || snap.node?.elType || '').replace(/[-_]/g, ' ');
        const label = snap.selectedIds.length > 1 ? snap.selectedIds.length + ' elements selected' : snap.node ? name.charAt(0).toUpperCase() + name.slice(1) + ' · ' + snap.node.id : 'Select an element to highlight its code';
        if (ui.selection.textContent !== label) ui.selection.textContent = label;
        const compiled = compiledCSS(snap); css = compiled.source; cssRanges = compiled.ranges; cssFocusLine = compiled.focusLine; render();
        const payload = { document_id: snap.doc.id, scope: 'full', elements: JSON.stringify(snap.data) };
        const key = JSON.stringify(payload);
        if (key === lastRequest) return;
        lastRequest = key; const version = ++requestVersion;
        ui.status.textContent = 'Syncing…'; ui.source.setAttribute('aria-busy', 'true'); message('');
        const ajax = window.pagesathiCommon?.ajax;
        if (!ajax) { message('Code rendering is unavailable. Reload the editor.', true); return; }
        ajax.addRequest('pagesathi_code_view_render', { data: payload,
            success: result => {
                if (!state.open || version !== requestVersion) return;
                rawHTML = result.html || '';
                const formatted = formatHTML(rawHTML, snap.doc.id); html = formatted.source; htmlRanges = formatted.ranges;
                ui.source.setAttribute('aria-busy', 'false'); ui.status.textContent = 'Synced with canvas'; render();
            }, error: () => {
                if (!state.open || version !== requestVersion) return;
                html = ''; htmlRanges.clear(); ui.source.setAttribute('aria-busy', 'false'); ui.status.textContent = 'Sync failed';
                message('Could not render this source. Check your session and try again.', true); render();
            }
        }, true);
    }
    function htmlTokens(source) {
        const tokens = []; let from = 0;
        while (from < source.length) {
            if (source[from] !== '<') {
                const next = source.indexOf('<', from), end = next < 0 ? source.length : next;
                tokens.push({ text: source.slice(from, end) }); from = end; continue;
            }
            if (source.startsWith('<!--', from)) {
                const next = source.indexOf('-->', from + 4), end = next < 0 ? source.length : next + 3;
                tokens.push({ text: source.slice(from, end) }); from = end; continue;
            }
            if (source.startsWith('<![CDATA[', from)) {
                const next = source.indexOf(']]>', from + 9), end = next < 0 ? source.length : next + 3;
                tokens.push({ text: source.slice(from, end) }); from = end; continue;
            }
            if (!/^<(?:\/?[a-zA-Z]|[!?])/.test(source.slice(from, from + 3))) { tokens.push({ text: '<' }); from++; continue; }
            let end = from + 1, quote = '';
            for (; end < source.length; end++) {
                const ch = source[end];
                if (quote) { if (ch === quote) quote = ''; }
                else if (ch === '"' || ch === "'") quote = ch;
                else if (ch === '>') { end++; break; }
            }
            const opening = source.slice(from, end), match = /^<(\/?)([\w:.-]+)/.exec(opening);
            const token = { text: opening, tag: match?.[2]?.toLowerCase(), closing: match?.[1] === '/', attrs: new Map(), contained: /\/\s*>$/.test(opening) };
            if (match && !token.closing) {
                const attributes = opening.slice(match[0].length);
                for (const attribute of attributes.matchAll(/([^\s"'<>\/=]+)(?:\s*=\s*(?:"([^"]*)"|'([^']*)'|([^\s"'`=<>]+)))?/g)) {
                    token.attrs.set(attribute[1].toLowerCase(), attribute[2] ?? attribute[3] ?? attribute[4] ?? '');
                }
                if (/^(script|style|textarea)$/.test(token.tag) && !token.contained) {
                    const closing = new RegExp('</' + token.tag + '(?=[\\s>])', 'ig'); closing.lastIndex = end;
                    const close = closing.exec(source)?.index ?? -1;
                    if (close >= 0) {
                        const closeEnd = source.indexOf('>', close);
                        if (closeEnd >= 0) { end = closeEnd + 1; token.text = source.slice(from, end); token.contained = true; }
                    } else { end = source.length; token.text = source.slice(from); token.unbalanced = true; token.contained = true; }
                }
            }
            tokens.push(token); from = end;
        }
        return tokens;
    }
    function formatHTML(source, documentId) {
        // Track ranges in the formatted display; Copy keeps the untouched renderer output.
        const lines = [], stack = [], ranges = new Map();
        const activeDocument = String(documentId);
        function complete(frame, end) {
            if (!frame.id || frame.document !== activeDocument || frame.unbalanced) return;
            if (!ranges.has(frame.id)) ranges.set(frame.id, []);
            ranges.get(frame.id).push([frame.start, end]);
        }
        for (const token of htmlTokens(source.replace(/\r\n/g, '\n'))) {
            const preserving = stack.some(frame => frame.pre);
            if (!preserving && !token.text.trim()) continue;
            let closingIndex = -1;
            if (token.closing) for (let i = stack.length - 1; i >= 0; i--) if (stack[i].tag === token.tag) { closingIndex = i; break; }
            const depth = token.closing ? (closingIndex < 0 ? Math.max(0, stack.length - 1) : closingIndex) : stack.length;
            const start = preserving ? lines.length : lines.length + 1;
            if (preserving) {
                const parts = token.text.split('\n'); lines[lines.length - 1] += parts.shift(); lines.push(...parts);
            } else lines.push(...('  '.repeat(Math.min(depth, 40)) + token.text.trim()).split('\n'));
            if (token.closing) {
                if (closingIndex >= 0) {
                    // An unbalanced child must not manufacture a selected block boundary.
                    const frame = stack[closingIndex];
                    if (closingIndex === stack.length - 1) complete(frame, lines.length);
                    else frame.unbalanced = true;
                    stack.splice(closingIndex);
                }
            } else if (token.tag) {
                const frame = { tag: token.tag, start, id: token.attrs.get('data-id'), document: token.attrs.get('data-pagesathi-id') || stack[stack.length - 1]?.document || activeDocument, unbalanced: token.unbalanced, pre: token.tag === 'pre' };
                if (token.contained || /^(area|base|br|col|embed|hr|img|input|link|meta|param|source|track|wbr)$/.test(token.tag)) complete(frame, lines.length);
                else stack.push(frame);
            }
        }
        return { source: lines.join('\n'), ranges };
    }
    function formatCSS(source) {
        let out = '', depth = 0, quote = '', comment = false, parens = 0;
        const newline = () => { out = out.trimEnd() + '\n' + '  '.repeat(Math.min(depth, 40)); };
        for (let i = 0; i < source.length; i++) {
            const ch = source[i], next = source[i + 1];
            if (comment) { out += ch; if (ch === '*' && next === '/') { out += '/'; i++; comment = false; } continue; }
            if (quote) { out += ch; if (ch === '\\') { out += source[++i] || ''; } else if (ch === quote) quote = ''; continue; }
            if (ch === '/' && next === '*') { out += '/*'; i++; comment = true; continue; }
            if (ch === '"' || ch === "'") { quote = ch; out += ch; continue; }
            if (ch === '(') parens++; if (ch === ')') parens--;
            if (!parens && ch === '{') { out = out.trimEnd() + ' {'; depth++; newline(); }
            else if (!parens && ch === '}') { depth = Math.max(0, depth - 1); newline(); out += '}'; newline(); }
            else if (!parens && ch === ';') { out += ';'; newline(); }
            else if (/\s/.test(ch)) { if (out && !/\s$/.test(out)) out += ' '; }
            else out += ch;
        }
        return out.trim();
    }
    function appendHighlighted(target, text) {
        const pattern = state.tab === 'html' ? /(<!--[\s\S]*?-->|<\/?[\w:-]+|"[^"\n]*"|'[^'\n]*'|\b[\w:-]+(?==)|\/?>)/g : /(\/\*.*?\*\/|"(?:\\.|[^"\\])*"|'(?:\\.|[^'\\])*'|#[\da-fA-F]{3,8}\b|@[\w-]+|--[\w-]+|[\w-]+(?=\s*:))/g;
        let from = 0;
        for (const match of text.matchAll(pattern)) {
            target.append(document.createTextNode(text.slice(from, match.index)));
            const span = document.createElement('span'), token = match[0];
            span.className = /^['"]/.test(token) ? 'ps-code-string' : /^<!--|^\/\*/.test(token) ? 'ps-code-comment' : /^#|^@/.test(token) ? 'ps-code-value' : 'ps-code-token';
            span.textContent = token; target.append(span); from = match.index + token.length;
        }
        target.append(document.createTextNode(text.slice(from)));
    }
    function render(force = false) {
        const source = state.tab === 'html' ? html : css, query = ui.search.value.toLocaleLowerCase();
        const lines = source ? source.split('\n') : [];
        const ranges = mergeRanges(state.tab === 'html' ? selectionIds.flatMap(id => htmlRanges.get(id) || []) : cssRanges, lines.length);
        const key = currentId + '\0' + state.tab + '\0' + source + '\0' + query + '\0' + JSON.stringify(ranges) + '\0' + focusId;
        if (!force && key === lastRendered) { followSelection(query); return; }
        const context = currentId + ':' + state.tab;
        const position = { top: ui.source.scrollTop, left: ui.source.scrollLeft };
        if (displayedContext) scrollPositions.set(displayedContext, position);
        const restore = displayedContext === context ? position : (scrollPositions.get(context) || { top: 0, left: 0 });
        lastRendered = key; const fragment = document.createDocumentFragment(); let matches = 0;
        const selectedLines = new Set(), starts = new Set(), ends = new Set();
        for (const [start, end] of ranges) {
            starts.add(start); ends.add(end);
            for (let line = start; line <= end; line++) selectedLines.add(line);
        }
        for (let index = 0; index < lines.length; index++) {
            const line = document.createElement('li'), code = document.createElement('code');
            line.dataset.line = index + 1;
            const selected = selectedLines.has(index + 1);
            if (selected) { line.classList.add('ps-code-selected'); line.dataset.selected = 'true'; }
            if (starts.has(index + 1)) line.classList.add('ps-code-selected-start');
            if (ends.has(index + 1)) line.classList.add('ps-code-selected-end');
            line.setAttribute('aria-label', (selected ? 'Selected code. ' : '') + 'Line ' + (index + 1) + ': ' + lines[index]);
            code.setAttribute('aria-hidden', 'true');
            if (query && lines[index].toLocaleLowerCase().includes(query)) { line.classList.add('ps-code-match'); matches++; }
            appendHighlighted(code, lines[index] || ' '); line.append(code); fragment.append(line);
        }
        ui.lines.replaceChildren(fragment); ui.copy.disabled = !source;
        displayedContext = context; ui.source.scrollTop = restore.top; ui.source.scrollLeft = restore.left;
        const count = query ? matches : lines.length;
        ui.count.textContent = count + (count === 1 ? ' line' : ' lines');
        if (query && matches && force) scrollToLine(ui.lines.querySelector('.ps-code-match'));
        else followSelection(query);
    }
    function mergeRanges(values, lastLine) {
        const result = [];
        for (const [from, to] of values.map(([a, b]) => [Math.max(1, a), Math.min(lastLine, b)]).sort((a, b) => a[0] - b[0] || b[1] - a[1])) {
            if (to < from) continue;
            const previous = result[result.length - 1];
            if (previous && from <= previous[1] + 1) previous[1] = Math.max(previous[1], to);
            else result.push([from, to]);
        }
        return result;
    }
    function scrollToLine(line) {
        if (!line) return;
        const top = line.getBoundingClientRect().top - ui.source.getBoundingClientRect().top;
        ui.source.scrollTop += top - 12;
    }
    function followSelection(query) {
        if (!focusId) { lastFollowKey = ''; return; }
        if (!state.follow || query) return;
        const lineNumber = state.tab === 'html' ? htmlRanges.get(focusId)?.[0]?.[0] : cssFocusLine;
        if (!lineNumber) { lastFollowKey = ''; return; }
        const key = currentId + ':' + state.tab + ':' + focusId + ':' + lineNumber;
        if (lastFollowKey === key) return;
        const line = ui.lines.querySelector('[data-line="' + lineNumber + '"]');
        if (line) { scrollToLine(line); lastFollowKey = key; }
    }
    async function copy() {
        const source = state.tab === 'html' ? (html ? rawHTML : '') : css;
        if (!source) return;
        try {
            if (navigator.clipboard?.writeText) await navigator.clipboard.writeText(source);
            else {
                const input = document.createElement('textarea'); input.value = source; input.style.cssText = 'position:fixed;left:-9999px;top:0'; panel.append(input); input.select();
                const copied = document.execCommand('copy'); input.remove(); if (!copied) throw new Error('Clipboard unavailable'); ui.copy.focus();
            }
            ui.status.textContent = 'Copied ' + state.tab.toUpperCase();
        } catch (_) { message('Clipboard unavailable. Select and copy the code directly.', true); }
    }
})();
