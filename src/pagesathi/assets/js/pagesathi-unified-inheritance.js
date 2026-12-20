(function () {
    'use strict';
    function configured(value) {
        if (value && typeof value === 'object') {
            if (Object.prototype.hasOwnProperty.call(value, 'size')) { return value.size !== '' && value.size !== null; }
            return Object.values(value).some(configured);
        }
        return value !== undefined && value !== null && value !== '' && value !== false;
    }
    function flags(settings, family) {
        if (!['heading', 'button'].includes(family)) { return [false, false]; }
        if (['custom_css', '_custom_css', '_css_classes', 'css_classes', '_attributes', 'custom_attributes'].some(name => configured(settings[name]))) { return [false, false]; }
        var colors = family === 'heading' ? ['title_color', 'title_hover_color'] : ['button_text_color', 'hover_color'];
        var color = true, typography = true;
        if (settings.size && settings.size !== (family === 'button' ? 'sm' : 'default')) { typography = false; }
        [settings, settings.__globals__ || {}, settings.__dynamic__ || {}].forEach(values => {
            Object.entries(values).forEach(([name, value]) => {
                if (!configured(value)) { return; }
                if (colors.includes(name)) { color = false; }
                if (name.startsWith('typography_')) { typography = false; }
            });
        });
        return [color, typography];
    }
    window.PageSathiUnifiedInheritance = Object.freeze({ flags, refresh: schedule, resolveTarget });
    var observer = null, headObserver = null, observedDocument = null, frame = 0;
    var cascadeRevision = 0, cascadeCache = null;
    var cascadeId = 'ps-unified-target-cascade';
    function selectorBranches(selector) {
        var parts = [], start = 0, depth = 0, quote = '';
        for (var i = 0; i < selector.length; i++) {
            var char = selector[i];
            if (quote) { if (char === '\\') { i++; } else if (char === quote) { quote = ''; } continue; }
            if (char === '"' || char === "'") { quote = char; }
            else if (char === '(' || char === '[') { depth++; }
            else if (char === ')' || char === ']') { depth--; }
            else if (char === ',' && depth === 0) { parts.push(selector.slice(start, i).trim()); start = i + 1; }
        }
        parts.push(selector.slice(start).trim()); return parts;
    }
    function textCascade(doc) {
        var names = new Set();
        doc.querySelectorAll('[data-e-type="ps-heading"], [data-e-type="ps-button"]').forEach(root => {
            (root.getAttribute('data-ps-target-content-classes') || '').split(/\s+/).forEach(name => {
                if (/^[a-z][a-z0-9_-]*$/i.test(name)) { names.add(name); }
            });
            root.querySelectorAll('style[data-ps-unified-text-style]').forEach(style => style.remove());
        });
        var key = [...names].sort().join(' ');
        if (cascadeCache?.doc === doc && cascadeCache.key === key && cascadeCache.revision === cascadeRevision) { return; }
        var prefix = '.pagesathi :is([data-e-type="ps-heading"],[data-e-type="ps-button"])[data-ps-target-content-classes]';
        function collect(rules) {
            return [...rules].map(rule => {
                if (rule.selectorText?.startsWith('.pagesathi .')) {
                    var selectors = selectorBranches(rule.selectorText).flatMap(selector => {
                        var match = /^\.pagesathi \.([a-z][a-z0-9_-]*)(?=$|[\s:.#\[>+~])/i.exec(selector);
                        return match && names.has(match[1]) ? [prefix + selector.slice('.pagesathi'.length)] : [];
                    });
                    return selectors.length ? selectors.join(',') + rule.cssText.slice(rule.cssText.indexOf('{')) : '';
                }
                if (rule.cssRules) {
                    var inner = collect(rule.cssRules);
                    return inner ? rule.cssText.slice(0, rule.cssText.indexOf('{') + 1) + inner + '}' : '';
                }
                return '';
            }).join('');
        }
        var css = key ? [...doc.styleSheets].filter(sheet => sheet.ownerNode?.id !== cascadeId).map(sheet => {
            try { return collect(sheet.cssRules); } catch (_) { return ''; }
        }).join('') : '';
        var style = doc.getElementById(cascadeId);
        if (css) {
            if (!style) { style = doc.createElement('style'); style.id = cascadeId; doc.head.append(style); }
            if (style.textContent !== css) { style.textContent = css; }
        } else { style?.remove(); }
        cascadeCache = { doc, key, revision: cascadeRevision };
    }
    var applied = new WeakMap();
    function resolveTarget(node, family) {
        var selectors = {
            divider: '.pagesathi-divider > span.pagesathi-divider-separator',
            icon: '.pagesathi-icon-wrapper > a.pagesathi-icon, .pagesathi-icon-wrapper > div.pagesathi-icon',
            video: 'div.pagesathi-wrapper'
        };
        if (!node || !selectors[family]) { return null; }
        var matches = [...node.querySelectorAll(selectors[family])].filter(element => !element.closest('template, noscript, svg, math'));
        if (!matches.length) { return null; }
        var depth = element => { var value = 0; while (element && element !== node) { value++; element = element.parentElement; } return value; };
        var minimum = Math.min(...matches.map(depth));
        matches = matches.filter(element => depth(element) === minimum);
        return matches.length === 1 ? matches[0] : null;
    }
    function stamp(root, container, family) {
        var child = container.children?.[0];
        var node = child?.view?.el;
        if (!node || !root.contains(node)) { return; }
        var target;
        if (family === 'container') {
            var outer = node.matches('.e-con') ? node : node.querySelector('.e-con');
            target = outer?.querySelector(':scope > .e-con-inner') || outer;
        } else if (family === 'heading') { target = node.querySelector('.pagesathi-heading-title'); }
        else if (family === 'button') { target = node.querySelector('a.pagesathi-button, button.pagesathi-button'); }
        else if (family === 'image') { target = [...node.querySelectorAll('img')].find(img => !img.closest('figcaption, template, noscript')); }
        else if (family === 'map') { target = window.PageSathiUnifiedMapParity?.resolveTarget(root, container); }
        else { target = resolveTarget(node, family); }
        if (family === 'map') { root.classList.toggle('ps-unified-map-empty', !target); }
        if (family === 'icon' || family === 'video') {
            root.classList.toggle('ps-unified-content-empty', !target);
            var label = window.pagesathi?.widgetsCache?.['ps-' + family]?.title || family;
            root.setAttribute('data-ps-empty-label', label);
        }
        function applyClasses(element, property) {
            if (!element) { return; }
            var desired = (root.getAttribute('data-ps-target-' + property) || '').split(/\s+/).filter(token => /^[a-z][a-z0-9_-]*$/i.test(token));
            var previous = applied.get(element) || [];
            previous.forEach(token => { if (!desired.includes(token)) { element.classList.remove(token); } });
            var owned = desired.filter(token => previous.includes(token) || !element.classList.contains(token));
            desired.forEach(token => element.classList.add(token));
            applied.set(element, owned);
        }
        applyClasses(target, 'content-classes');
        if (family === 'image') {
            applyClasses(target?.closest('figure')?.querySelector(':scope > figcaption'), 'caption-classes');
        }
    }
    function apply() {
        frame = 0;
        var editor = window.pagesathi, doc = editor?.$previewContents?.[0];
        if (!doc || !editor.getPreviewContainer) { return; }
        if (!doc.querySelector('[data-ps-target-content-classes]')) { return; }
        if (doc !== observedDocument) { attach(); }
        function visit(container) {
            var type = container?.model?.get('elType');
            if (['ps-heading', 'ps-button', 'ps-image', 'ps-container', 'ps-map', 'ps-divider', 'ps-icon', 'ps-video'].includes(type)) {
                var child = container.children?.[0];
                var settings = child?.settings?.toJSON() || {};
                var inherited = flags(settings, type.slice(3));
                var root = doc.querySelector('[data-id="' + CSS.escape(container.id) + '"][data-e-type="' + type + '"]');
                if (root) {
                    stamp(root, container, type.slice(3));
                    ['color', 'typography'].forEach((name, index) => {
                        var attr = 'data-ps-inherit-' + name;
                        if (inherited[index]) { if (root.getAttribute(attr) !== 'true') { root.setAttribute(attr, 'true'); } }
                        else if (root.hasAttribute(attr)) { root.removeAttribute(attr); }
                    });
                }
            }
            (container?.children || []).forEach(visit);
        }
        visit(editor.getPreviewContainer());
        textCascade(doc);
    }
    function schedule() { if (!frame) { frame = requestAnimationFrame(apply); } }
    function attach() {
        var doc = window.pagesathi?.$previewContents?.[0];
        if (!doc?.body) { return; }
        if (!doc.querySelector('[data-ps-target-content-classes]')) {
            observer?.disconnect(); headObserver?.disconnect(); observer = null; headObserver = null; observedDocument = null; return;
        }
        if (doc !== observedDocument) {
            observer?.disconnect();
            headObserver?.disconnect();
            observedDocument = doc;
            observer = new MutationObserver(schedule);
            observer.observe(doc.body, { childList: true, subtree: true, attributes: true, attributeFilter: ['data-ps-target-content-classes', 'data-ps-target-caption-classes'] });
            headObserver = new MutationObserver(records => {
                var relevant = records.some(record => {
                    if (record.target.id === cascadeId || record.target.parentElement?.id === cascadeId) { return false; }
                    var nodes = [...record.addedNodes, ...record.removedNodes];
                    return !nodes.length || nodes.some(node => node.id !== cascadeId);
                });
                if (relevant) { cascadeRevision++; schedule(); }
            });
            headObserver.observe(doc.head, { childList: true, subtree: true, characterData: true });
            doc.addEventListener('load', event => { if (event.target.tagName === 'LINK') { cascadeRevision++; schedule(); } }, true);
            cascadeRevision++;
        }
        schedule();
    }
    if (window.pagesathi) {
        window.pagesathi.on('document:loaded preview:loaded', attach);
        window.pagesathi.channels.editor.on('change', schedule);
        attach();
    }
    window.addEventListener('pagesathi/editor-v2/editor-elements/style', () => { cascadeRevision++; schedule(); });
}());
