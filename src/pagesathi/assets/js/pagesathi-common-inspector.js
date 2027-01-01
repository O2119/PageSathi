/** Shared inspector presentation. Existing element settings and command/CSS engines stay authoritative. */
(() => {
    'use strict';
    const React = window.React;
    const h = React.createElement;
    const __ = text => window.wp?.i18n?.__(text, 'pagesathi') || text;
    const pilot = new Set(['heading', 'button', 'image', 'container', 'e-heading', 'e-button', 'e-image', 'e-flexbox', 'e-div-block', 'e-grid']);
    const config = window.pagesathiInspectorConfig || {};
    const enabled = type => config.scope === 'all' || pilot.has(type);
    const MAIN_TABS = ['content', 'style', 'advanced'];
    const listeners = new Map(), memory = new Map(), normalized = new WeakMap(), roots = new WeakMap();
    const docId = () => window.pagesathi?.documents?.getCurrent?.()?.id || window.pagesathi?.config?.document?.id || 'editor';
    const keyFor = key => `pagesathi.inspector.v1/${docId()}/${key}`;
    function read(key, fallback = null) {
        const name = keyFor(key);
        if (!memory.has(name)) {
            try { const raw = sessionStorage.getItem(name); memory.set(name, raw === null ? fallback : JSON.parse(raw)); }
            catch (_) { memory.set(name, fallback); }
        }
        return memory.get(name);
    }
    function write(key, value) {
        const name = keyFor(key);
        if (Object.is(read(key), value)) return;
        memory.set(name, value);
        try { sessionStorage.setItem(name, JSON.stringify(value)); } catch (_) {}
        listeners.get(name)?.forEach(fn => fn());
    }
    function useSessionState(key, fallback) {
        const name = keyFor(key);
        const subscribe = React.useCallback(fn => {
            if (!listeners.has(name)) listeners.set(name, new Set());
            listeners.get(name).add(fn);
            return () => { const set = listeners.get(name); set?.delete(fn); if (!set?.size) listeners.delete(name); };
        }, [name]);
        const value = React.useSyncExternalStore(subscribe, () => read(key, fallback));
        return [value, next => write(key, typeof next === 'function' ? next(read(key, fallback)) : next)];
    }
    function mainTab(tab) {
        if (tab === 'layout' || tab === 'settings' || tab === 'content') return 'content';
        return tab === 'style' ? 'style' : 'advanced';
    }
    function rememberTab(id, tab) { write(`tab:${id}`, mainTab(tab)); write('last-tab', mainTab(tab)); }
    function initialTab(id, fallback = 'content') { return read(`tab:${id}`, 'content'); }
    const icons = {
        content: 'M5 4h14v16H5zM8 8h8M8 12h8M8 16h5',
        style: 'M14 3l7 7-10 10H4v-7zM12 5l7 7M4 20h7',
        advanced: 'M12 3v4M12 17v4M3 12h4M17 12h4M5.6 5.6l2.8 2.8m7.2 7.2 2.8 2.8m0-12.8-2.8 2.8m-7.2 7.2-2.8 2.8M15 12a3 3 0 1 1-6 0 3 3 0 0 1 6 0',
        layout: 'M3 4h18v16H3zM10 4v16M10 11h11',
        spacing: 'M4 4h16v16H4zM8 8h8v8H8z',
        size: 'M4 9V4h5M15 4h5v5M20 15v5h-5M9 20H4v-5M4 4l6 6m10 10-6-6',
        typography: 'M4 20 11 4h2l7 16M7 14h10',
        background: 'M4 4h16v16H4zM4 16l5-5 4 4 3-3 4 4M9 8h.01',
        border: 'M4 4h16v16H4zM8 8h8v8H8z',
        position: 'M12 3v18M3 12h18M9 6l3-3 3 3M18 9l3 3-3 3M15 18l-3 3-3-3M6 15l-3-3 3-3',
        interactions: 'm10 3 1 7 6-3-3 6 7 1-18 7z',
        attributes: 'm8 6-6 6 6 6M16 6l6 6-6 6M14 3l-4 18',
        effects: 'm12 3 2.5 6.5L21 12l-6.5 2.5L12 21l-2.5-6.5L3 12l6.5-2.5z',
        data: 'M20 6c0 2-16 2-16 0s16-2 16 0v12c0 3-16 3-16 0V6m0 6c0 3 16 3 16 0'
    };
    function iconKind(label) {
        const value = String(label).toLowerCase();
        if (/typograph|font|heading|caption|text/.test(value)) return 'typography';
        if (/background|overlay|image|media/.test(value)) return 'background';
        if (/border|shadow|radius/.test(value)) return 'border';
        if (/spacing|padding|margin/.test(value)) return 'spacing';
        if (/size|dimension|width|height/.test(value)) return 'size';
        if (/position/.test(value)) return 'position';
        if (/attribute|custom css|class| id$/.test(value)) return 'attributes';
        if (/interact|motion|animation/.test(value)) return 'interactions';
        if (/effect|transform|mask/.test(value)) return 'effects';
        return 'layout';
    }
    function Icon({ name, label }) {
        return h('svg', { viewBox: '0 0 24 24', fill: 'none', stroke: 'currentColor', strokeWidth: 1.6, strokeLinecap: 'round', strokeLinejoin: 'round', 'aria-hidden': true, className: 'ps-inspector-icon' }, h('path', { d: icons[name || iconKind(label)] || icons.layout }));
    }
    function Navigation({ active, onChange, tabs = MAIN_TABS.map(id => ({ id })), idPrefix = 'ps-inspector', onKeyboard }) {
        const labels = { content: __('Content'), style: __('Style'), advanced: __('Advanced') };
        const available = tabs.filter(tab => !tab.disabled);
        function keydown(event, tab) {
            if (!['ArrowLeft', 'ArrowRight', 'Home', 'End'].includes(event.key)) return;
            const at = available.findIndex(item => item.id === tab.id);
            const rtl = event.currentTarget.ownerDocument.dir === 'rtl';
            const step = (event.key === 'ArrowRight') !== rtl ? 1 : -1;
            const next = event.key === 'Home' ? available[0] : event.key === 'End' ? available.at(-1) : available[(at + step + available.length) % available.length];
            if (!next) return;
            event.preventDefault(); onKeyboard?.(next.id); onChange(next.id);
            requestAnimationFrame(() => document.getElementById(`${idPrefix}-tab-${next.id}`)?.focus());
        }
        return h('div', { className: 'ps-inspector-tabs', role: 'tablist', 'aria-label': __('Element settings') }, tabs.map(tab => h('button', {
            key: tab.id, id: `${idPrefix}-tab-${tab.id}`, type: 'button', role: 'tab', disabled: !!tab.disabled,
            'aria-selected': active === tab.id, 'aria-controls': tab.controls || `${idPrefix}-panel-${tab.id}`,
            tabIndex: active === tab.id || (!available.some(item => item.id === active) && tab.id === available[0]?.id) ? 0 : -1,
            onClick: () => onChange(tab.id), onKeyDown: event => keydown(event, tab)
        }, h(Icon, { name: tab.id }), h('span', null, labels[tab.id] || tab.label || tab.id))));
    }
    // One property catalogue for document widgets and source-backed controls.
    // Binding names identify controls, never shared values.
    const sharedStyles = Object.freeze({
        'background-color': ['Background', 'bg', 'background_color', 'button_background_color'],
        'background-image': ['Background', 'art'],
        color: ['Typography', 'text', 'button_text_color', 'title_color', 'text_color'],
        'font-size': ['Typography', 'font', 'typography_font_size'],
        'font-family': ['Typography', 'family', 'typography_font_family'],
        'font-weight': ['Typography', 'weight', 'typography_font_weight'],
        'line-height': ['Typography', 'line', 'typography_line_height'],
        'letter-spacing': ['Typography', 'spacing', 'typography_letter_spacing'],
        padding: ['Spacing', 'padding', 'padding', 'text_padding'],
        margin: ['Spacing', 'margin', 'margin', '_margin'],
        'border-radius': ['Border', 'radius', 'border_radius'],
        'box-shadow': ['Border', 'shadow', 'box_shadow_box_shadow'],
        width: ['Layout', 'width'], height: ['Layout', 'height'],
        'border-color': ['Border'], 'border-width': ['Border'], 'border-style': ['Border'],
        'text-align': ['Typography'], 'text-transform': ['Typography'], 'font-style': ['Typography'],
        'text-decoration-line': ['Typography'], 'animation-play-state': ['Motion Effects'],
        'transition-duration': ['Motion Effects']
    });
    function sharedGroup(key) {
        if (/^(padding|margin)-/.test(key)) return 'Spacing';
        return sharedStyles[key]?.[0];
    }
    function appliedBindings(v) {
        const hints = { _padding:v.outerPadding, _background_color:v.wrapper, _border_radius:v.outerRadius };
        for (const [,key,...bindings] of Object.values(sharedStyles)) {
            for (const name of bindings) hints[name] = v[key];
        }
        return hints;
    }
    function canvasColor(value) {
        const match = /^rgba?\((\d+),\s*(\d+),\s*(\d+)(?:,\s*([\d.]+))?\)$/.exec(value);
        if (!match) return value;
        if (match[4] === '0') return 'transparent';
        const parts = match.slice(1, 4).map(Number);
        if (match[4] && Number(match[4]) < 1) parts.push(Math.round(Number(match[4]) * 255));
        return '#' + parts.map(n => n.toString(16).padStart(2, '0')).join('').toUpperCase();
    }
    function canvasValues(root) {
        const win = root.ownerDocument.defaultView;
        const style = node => win.getComputedStyle(node);
        const widget = (root.dataset.widget_type || root.dataset.widgetType || '').split('.')[0];
        const container = root.matches('.e-con,[data-e-type="container"],[data-element_type="container"]');
        const owned = selector => Array.from(root.querySelectorAll(selector)).find(n => n.closest('[data-id]') === root);
        const wrapper = container ? root : owned('.pagesathi-widget-container') || root;
        const primary = container ? root : owned('.pagesathi-button,.pagesathi-heading-title,.pagesathi-icon-box-icon .pagesathi-icon,.pagesathi-image-box-img img,.pagesathi-icon,.e-button,.e-heading') ||
            (widget === 'image' ? owned('img') : null) || (root.matches('button,a,img,h1,h2,h3,h4,h5,h6') ? root : owned('button,a[role="button"],img,h1,h2,h3,h4,h5,h6')) || wrapper;
        const text = primary.querySelector('.pagesathi-button-text') || (primary === wrapper && !container && owned('p')) || primary;
        const cs = style(primary), ts = style(text), outer = style(root);
        const paint = [primary,wrapper,root].map(style).find(item => canvasColor(item.backgroundColor) !== 'transparent' || item.backgroundImage !== 'none') || cs;
        const bg = canvasColor(paint.backgroundColor);
        const image = paint.backgroundImage;
        const art = image === 'none' ? '' : image.replace(/url\((?:"([^"]*)"|'([^']*)'|([^)]*))\)/gi, (_,a,b,c) => {
            const url = (a || b || c || '').split(/[?#]/)[0];
            return url.startsWith('data:') ? __('Embedded image') : url.split('/').pop().slice(0,100) || __('Image');
        });
        const edge = cs.borderTopStyle !== 'none' ? cs : paint;
        return { bg, art, text: canvasColor(ts.color), font: ts.fontSize, family: ts.fontFamily,
            weight: ts.fontWeight, line: ts.lineHeight, spacing: ts.letterSpacing,
            padding: cs.padding, margin: outer.margin, radius: edge.borderRadius,
            border: ['Top','Right','Bottom','Left'].map(side => edge['border' + side]).filter((v,i,all) => all.indexOf(v) === i).join(' / '),
            shadow: cs.boxShadow !== 'none' ? cs.boxShadow : paint.boxShadow,
            width: cs.width, height: cs.height, wrapper: canvasColor(outer.backgroundColor),
            outerPadding: outer.padding, outerRadius: outer.borderRadius };
    }
    // Display computed values without assigning defaults, firing input events or breaking global bindings.
    function AppliedStyles({ elementId, device, state, canPreview }) {
        const ref = React.useRef(null);
        const [values, setValues] = React.useState(null);
        const [hover, setHover] = React.useState(false);
        React.useEffect(() => {
            const host = ref.current;
            if (!host) return;
            const panel = host.closest('.ps-inspector');
            let last = '', previewId, previewDoc;
            const marked = new Map();
            const clear = () => {
                for (const field of marked.keys()) {
                    field.removeAttribute('data-ps-applied');
                    field.style.removeProperty('--ps-current-color');
                }
                marked.clear();
            };
            const readCanvas = () => {
                if (document.hidden || !host.isConnected) return;
                const ed = window.pagesathi;
                const id = elementId || ed?.selection?.getElements?.()?.[0]?.id;
                const doc = ed?.$previewContents?.[0] || document.querySelector('#pagesathi-preview-iframe')?.contentDocument;
                const root = id && doc?.querySelector('[data-id="' + CSS.escape(String(id)) + '"]');
                if (!root) { if (last) { last = ''; setValues(null); clear(); } return; }
                if (hover && canPreview && !state && elementId && !previewId) {
                    previewId = 'ps-inspector-read-hover-' + id;
                    previewDoc = doc;
                    previewAtomicState(id, 'hover', previewId);
                }
                const v = canvasValues(root);
                const key = JSON.stringify(v);
                if (key !== last) { last = key; setValues(v); clear(); }
                if (!panel || !elementId) return;
                const hints = appliedBindings(v);
                for (const field of panel.querySelectorAll('[data-ps-binding]')) {
                    if (!field.offsetHeight) continue;
                    const name = field.dataset.psBinding.replace(/_(mobile|tablet|mobile_extra|tablet_extra|widescreen|laptop)$/,'').replace(/_hover_|_hover$/g, m => m.endsWith('_') ? '_' : '');
                    if (!Object.prototype.hasOwnProperty.call(hints,name)) continue;
                    const val = hints[name];
                    if (!val || marked.get(field) === val) continue;
                    field.dataset.psApplied = __('Applied') + '  ' + val;
                    if (name.endsWith('color')) field.style.setProperty('--ps-current-color', val);
                    marked.set(field,val);
                }
            };
            readCanvas();
            const timer = setInterval(readCanvas, 420);
            return () => { clearInterval(timer); clear(); if (previewId) previewDoc?.getElementById(previewId)?.remove(); };
        }, [elementId, device, state, hover, canPreview]);
        const v = values;
        const rows = v ? [['Background color',v.bg],['Image / gradient',v.art],['Text color',v.text],
            ['Font size',v.font],['Font family',v.family],['Weight',v.weight],['Line height',v.line],['Letter spacing',v.spacing],
            ['Padding',v.padding],['Margin',v.margin],['Border',v.border],['Radius',v.radius],['Shadow',v.shadow],
            ['Width',v.width],['Height',v.height]] : [];
        return h('details', { className: 'ps-applied', ref, hidden: !v, onToggle: e => { if (!e.currentTarget.open) setHover(false); } },
            h('summary', null, h('span',null,__('Background')), v && h('span',{className:'ps-applied-chip',style:{backgroundColor:v.bg}}),
                h('strong',null, v && (v.art ? (/gradient\(/.test(v.art) ? __('Gradient') : __('Image')) : v.bg === 'transparent' ? __('Transparent') : v.bg))),
            h('div',{className:'ps-applied-body'},
                h('div',{className:'ps-applied-caption'},__('Applied on canvas'), canPreview && !state && elementId && h('button',{type:'button','aria-pressed':hover,onClick:()=>setHover(!hover)},hover?__('End hover'):__('Preview hover'))),
                h('dl',null,rows.filter(([,value])=>value).map(([name,value])=>h('div',{key:name},h('dt',null,__(name)),h('dd',null,value))))));
    }
    function ContextControls({ elementId, device = 'desktop', devices = [], onDevice, state = null, states = [], onState, showState = true }) {
        const deviceLabels = { desktop: __('Desktop'), tablet: __('Tablet'), mobile: __('Mobile') };
        const choices = (devices.length ? devices : ['desktop', 'tablet', 'mobile'].map(id => ({ id }))).map(item => ({ ...item, label: deviceLabels[item.id] || item.label || item.id }));
        const stateOptions = states.length ? states : [{ value: null, label: __('Normal') }];
        return h('div', { className: 'ps-inspector-context' }, h('label', null,
            h('span', null, __('Device')), h('select', { 'aria-label': __('Editing device'), value: device || 'desktop', onChange: event => onDevice?.(event.target.value) }, choices.map(item => h('option', { key: item.id, value: item.id }, item.label || item.id)))),
        showState && h('label', null, h('span', null, __('State')), h('select', {
            'aria-label': __('Styling state'), value: state || '', disabled: !onState || stateOptions.length < 2,
            onChange: event => onState?.(event.target.value || null)
        }, stateOptions.map(item => h('option', { key: item.value || 'normal', value: item.value || '' }, item.label || (item.value ? item.value[0].toUpperCase() + item.value.slice(1) : __('Normal')))))),
        h(AppliedStyles, { key: elementId || 'atomic', elementId, device, state, canPreview: showState && stateOptions.length < 2 }));
    }
    function GroupLabel({ title, open, end, name }) {
        return h(React.Fragment, null, h(Icon, { label: title }), h('span', { className: 'ps-inspector-group-title' }, title), end,
            h('svg', { className: 'ps-inspector-chevron', viewBox: '0 0 16 16', fill: 'none', 'aria-hidden': true, style: { transform: open ? 'rotate(90deg)' : undefined } }, h('path', { d: 'm6 3 5 5-5 5', stroke: 'currentColor', strokeWidth: 1.5 })));
    }
    function GroupHeader({ title, open, onToggle, end, id, controls, disabled, action }) {
        return h('div', { className: `ps-inspector-group-heading${end || action ? ' ps-inspector-heading-has-end' : ''}` },
            h('button', { type: 'button', id, className: 'ps-inspector-group-header', 'aria-expanded': !!open, 'aria-controls': controls,
                onClick: onToggle, 'aria-label': `${title} ${__('section')}`, 'aria-disabled': disabled || undefined }, h(GroupLabel, { title, open })),
            (end || action) && h('span', { className: 'ps-inspector-group-end' }, end, action));
    }
    function DynamicIcon() { return h(Icon, { name: 'data' }); }
    function dynamicLabel() { return __('Dynamic Data'); }
    function useAtomicVisibility() {
        React.useLayoutEffect(() => {
            const classic = document.getElementById('pagesathi-panel-page-editor');
            if (!classic) return;
            const saved = { hidden: classic.hidden, inert: classic.inert, aria: classic.getAttribute('aria-hidden') };
            classic.hidden = true; classic.inert = true; classic.setAttribute('aria-hidden', 'true');
            return () => { classic.hidden = saved.hidden; classic.inert = saved.inert; if (saved.aria === null) classic.removeAttribute('aria-hidden'); else classic.setAttribute('aria-hidden', saved.aria); };
        }, []);
    }
    const visualSections = new Set(['_section_background', '_section_border', '_section_transform', '_section_masking']);
    const layoutSections = new Set(['_section_style', 'section_layout']);
    const bucketInfo = {
        layout: ['Layout', 'style'], spacing: ['Spacing', 'style'], size: ['Size', 'style'],
        position: ['Position', 'advanced'], attributes: ['Attributes', 'advanced'], settings: ['Element settings', 'advanced']
    };
    function layoutBucket(name) {
        if (/^_?(margin|padding)(?:_|$)/.test(name)) return 'spacing';
        if (/^_?(?:position|offset_|z_index)/.test(name)) return 'position';
        if (/^(?:_element_id|_?css_classes)$/.test(name)) return 'attributes';
        if (/^_element_(?:custom_)?(?:width|height)/.test(name)) return 'size';
        if (/^_?(?:flex_|grid_|heading_grid_item|element_vertical_align)/.test(name)) return 'layout';
        return 'settings';
    }
    function classicData(data, type) {
        if (!data || !enabled(type) || data.atomic || data.atomic_controls || !data.controls) return data;
        if (normalized.has(data)) return normalized.get(data);
        const controls = {}, source = data.controls, sourceSections = Object.entries(source).filter(([, control]) => control.type === 'section');
        // These widgets intentionally hide the generic Advanced tab in their existing editor modules.
        // Their own dedicated settings stay available; generic box controls must not be exposed by consolidation.
        const limitedAdvanced = type === 'off-canvas' || /^contact-buttons(?:-|$)|^floating-bars(?:-|$)/.test(type);
        const hiddenSection = control => limitedAdvanced && control.tab === 'advanced';
        const splitSections = new Map();
        for (const [id, section] of sourceSections) {
            if (!layoutSections.has(id) || section.tab !== 'advanced') continue;
            const children = Object.entries(source).filter(([, control]) => control.section === id);
            if (children.some(([, control]) => ['tabs', 'tab'].includes(control.type) || control.popover)) continue;
            splitSections.set(id, children);
        }
        const splitChildren = new Set([...splitSections.values()].flatMap(children => children.map(([id]) => id)));
        for (const [id, control] of Object.entries(source)) {
            if (splitChildren.has(id)) continue;
            if (splitSections.has(id)) {
                const groups = new Map();
                for (const [name, child] of splitSections.get(id)) {
                    const bucket = layoutBucket(name);
                    if (!groups.has(bucket)) groups.set(bucket, []);
                    groups.get(bucket).push([name, child]);
                }
                for (const bucket of ['layout', 'spacing', 'size', 'position', 'attributes', 'settings']) {
                    const children = groups.get(bucket); if (!children?.length) continue;
                    const name = bucket === 'layout' ? id : `${id}__ps_${bucket}`;
                    const [label, tab] = bucketInfo[bucket];
                    controls[name] = { ...control, name, label: __(label), tab, ps_inspector_group: bucket, ps_inspector_unavailable: hiddenSection(control) };
                    for (const [childName, child] of children) controls[childName] = { ...child, section: name, tab, ps_inspector_unavailable: hiddenSection(control) };
                }
                // Preserve the original UI section ID even if all its fields were relocated.
                if (!controls[id]) controls[id] = { ...control, tab: 'style', label: __('Layout'), condition: { ...control.condition }, ps_inspector_empty: true, ps_inspector_unavailable: hiddenSection(control) };
                continue;
            }
            const tab = visualSections.has(control.section || id) ? 'style' : mainTab(control.tab || 'content');
            controls[id] = { ...control, tab, ps_inspector_unavailable: hiddenSection(control) || (type === 'form' && id === 'atomic_form_v3_promotion') };
        }
        const tabs = { content: __('Content'), style: __('Style'), advanced: __('Advanced') };
        const disabledTabs = MAIN_TABS.filter(tab => !Object.values(controls).some(control => control.type === 'section' && control.tab === tab && !control.ps_inspector_empty && !control.ps_inspector_unavailable));
        const result = { ...data, controls, tabs_controls: tabs, psInspector: { legacyTabs: Object.keys(data.tabs_controls || {}), type, disabledTabs } };
        normalized.set(data, result); return result;
    }
    function atomicControls(controls, tab = 'content', allowAdvanced = true) {
        if (!allowAdvanced) return tab === 'content' ? controls || [] : [];
        const isAdvanced = item => isAtomicControl(item) && /^(?:_cssid|attributes|custom-attributes)$/.test(item.value.bind || '');
        const keep = item => {
            if (isAtomicControl(item) && item.value.type === 'unified-content') {
                return tab === (item.value.props?.activeTab || 'content');
            }
            return tab === 'advanced' ? isAdvanced(item) : !isAdvanced(item);
        };
        return (controls || []).flatMap(control => {
            if (control.type !== 'section') return keep(control) ? [control] : [];
            const items = (control.value.items || []).filter(keep);
            return items.length ? [{ ...control, value: { ...control.value, items } }] : [];
        });
    }
    function isAtomicControl(item) { return item.type === 'control' || item.type === 'element-control'; }
    function hasText(type, elementType = {}) {
        if (['e-image', 'e-video', 'e-svg', 'e-icon', 'e-lottie', 'e-carousel-dot', 'e-carousel-pagination'].includes(type)) return false;
        const names = Object.keys(elementType.propsSchema || {});
        return names.some(name => /(?:title|text|content|html|label|caption|description|items|children)/i.test(name)) || !/image|video|svg|icon|spacer|divider|lottie/.test(type);
    }
    function supportsStyleSection(type, elementType, name, hasConfiguredValues = false) {
        return name !== 'Typography' || hasText(type, elementType) || hasConfiguredValues;
    }
    function mount(element, component, owner) {
        if (!element) return;
        if (!roots.has(owner)) roots.set(owner, new Map());
        const map = roots.get(owner);
        for (const [container, root] of map) if (!container.isConnected) { root.unmount?.(); map.delete(container); }
        if (!map.has(element)) {
            const renderer = (window.wp?.element?.createRoot?window.wp.element:window.ReactDOM);
            if (renderer?.createRoot) map.set(element, renderer.createRoot(element));
        }
        map.get(element)?.render(component);
    }
    function classicType(view) { return view.model?.get('widgetType') || view.model?.get('elType'); }
    function classicOwnerContext(view) {
        const ownerId = view.getOption?.('unifiedOwnerId');
        if (typeof ownerId !== 'string' || !ownerId) return null;
        const owner = window.pagesathi?.getContainer?.(ownerId);
        const content = view.getOption('editedElementView')?.getContainer?.();
        const spec = window.PageSathiUnifiedContent?.getFamilySpec(owner?.model?.get('elType'));
        if (!spec || classicType(view) !== spec.contentType || view.model.get('elType') !== spec.elType || content?.model !== view.model
            || owner.children?.length !== 1 || owner.children[0]?.model !== view.model) return null;
        return { id: ownerId, owner, content };
    }
    function classicStateKey(view) {
        return `state:${classicOwnerContext(view)?.id || view.model.id}`;
    }
    function unbindClassicOwnerState(view) {
        const subscription = view._psUnifiedStateSubscription;
        if (!subscription) return;
        const set = listeners.get(subscription.name);
        set?.delete(subscription.notify);
        if (set && !set.size) listeners.delete(subscription.name);
        delete view._psUnifiedStateSubscription;
    }
    function bindClassicOwnerState(view) {
        const owner = classicOwnerContext(view);
        const name = owner ? keyFor(`state:${owner.id}`) : null;
        if (view._psUnifiedStateSubscription?.name === name) return;
        unbindClassicOwnerState(view);
        if (!name) return;
        const notify = () => scheduleClassic(view);
        if (!listeners.has(name)) listeners.set(name, new Set());
        listeners.get(name).add(notify);
        view._psUnifiedStateSubscription = { name, notify };
    }
    function cancelSectionMotion(view) {
        view._psSectionAnimations?.forEach(animation => animation.cancel());
        view._psSectionAnimations = [];
    }
    function animateClassicSection(view, childView, toggle) {
        const panel = view.el?.querySelector('#pagesathi-controls')
            || (classicOwnerContext(view) && view.el?.querySelector('.ps-unified-native-controls'));
        const reduced = window.matchMedia?.('(prefers-reduced-motion: reduce)').matches;
        const canAnimate = panel?.animate && !reduced && panel.isConnected;
        const positions = new Map();
        const beforeHeight = canAnimate ? getComputedStyle(panel).height : null;
        if (canAnimate) view.children?.each(child => {
            if (child.model.get('type') === 'section') positions.set(child.model.get('name'), child.el.getBoundingClientRect().top);
        });
        const name = childView.model.get('name');
        const header = childView.el.querySelector('.ps-inspector-group-header');
        const restoreFocus = header?.contains(document.activeElement);
        cancelSectionMotion(view);
        // Keep the native section change and control lifecycle synchronous.
        const result = toggle();
        if (view.isDestroyed || !view.el?.isConnected) return result;
        if (restoreFocus && (!document.activeElement || document.activeElement === document.body)) {
            view.getControlViewByName(name)?.el.querySelector('.ps-inspector-group-header')?.focus({ preventScroll: true });
        }
        if (!canAnimate || !panel.isConnected) return result;
        const animations = [];
        view._psSectionAnimations = animations;
        const animate = (element, frames, duration = 200) => {
            if (!element.animate || !element.getBoundingClientRect().height) return;
            const animation = element.animate(frames, { duration, easing: 'cubic-bezier(.2,.8,.2,1)' });
            animations.push(animation);
            animation.onfinish = () => {
                if (view._psSectionAnimations === animations && animations.every(item => item.playState === 'finished')) {
                    view._psSectionAnimations = [];
                    window.pagesathi?.getPanelView?.()?.updateScrollbar?.();
                }
            };
        };
        const afterHeight = getComputedStyle(panel).height;
        if (beforeHeight !== afterHeight) animate(panel, [{ height: beforeHeight, overflow: 'clip' }, { height: afterHeight, overflow: 'clip' }]);
        view.children?.each(child => {
            if (!panel.contains(child.el)) return;
            if (child.model.get('type') === 'section') {
                const before = positions.get(child.model.get('name'));
                const delta = before - child.el.getBoundingClientRect().top;
                if (Number.isFinite(delta) && Math.abs(delta) > .5) animate(child.el, [{ transform: `translateY(${delta}px)` }, { transform: 'translateY(0)' }]);
            } else animate(child.el, [{ opacity: 0 }, { opacity: 1 }], 160);
        });
        return result;
    }
    function initClassic(view, options) {
        if (!enabled(classicType(view))) return;
        if (!view._psNativeSectionClick && typeof view.onChildviewControlSectionClicked === 'function') {
            const nativeSectionClick = view.onChildviewControlSectionClicked;
            view._psNativeSectionClick = nativeSectionClick;
            view.onChildviewControlSectionClicked = function (childView) {
                return animateClassicSection(this, childView, () => nativeSectionClick.call(this, childView));
            };
        }
        const requested = supportedClassicTab(view.model, mainTab(options.tab || view.activeTab || 'content'));
        view.activeTab = requested;
        // Start Content at the first usable group. Do not reopen it during field edits.
        const visible = model => model.get('type') === 'section' && !model.get('ps_inspector_empty') &&
            !model.get('ps_inspector_unavailable') && view.isVisibleSectionControl(model);
        const saved = requested === 'content' ? null : read(`section:${view.model.id}:${requested}`, null);
        const section = (saved && view.collection.find(model => model.get('name') === saved && visible(model))) ||
            view.collection.find(visible);
        view.activeSection = section?.get('name') ?? null;
        rememberTab(view.model.id, requested);
        view.listenTo(view.model.get('settings'), 'change', () => scheduleClassic(view));
        view.listenTo(window.pagesathi.selection, 'add remove reset', () => scheduleClassic(view));
        bindClassicOwnerState(view);
    }
    function sectionChanged(view) {
        if (enabled(classicType(view)) && !view._psInspectorInitializing) write(`section:${view.model.id}:${mainTab(view.activeTab)}`, view.activeSection);
    }
    function preferredClassicTab(model, fallback) {
        const type = model?.get('widgetType') || model?.get('elType');
        return enabled(type) ? supportedClassicTab(model, initialTab(model.id, fallback || 'content')) : fallback;
    }
    function supportedClassicTab(model, requested) {
        if (!window.pagesathi?.userCan?.('design')) return 'content';
        const disabled = window.pagesathi.getElementData(model).psInspector?.disabledTabs || [];
        return !disabled.includes(requested) ? requested : MAIN_TABS.find(tab => !disabled.includes(tab)) || 'content';
    }
    function mountClassic(view) {
        if (!enabled(classicType(view)) || !view.el?.isConnected || view.el.hidden) return;
        view.el.classList.add('ps-inspector', 'ps-inspector-classic');
        bindClassicOwnerState(view);
        if (classicOwnerContext(view)) {
            mountClassicFields(view);
            return;
        }
        const nav = view.el.querySelector('.pagesathi-panel-navigation');
        if (!nav) return;
        let target = nav.querySelector('.ps-inspector-navigation-root');
        if (!target) { target = document.createElement('div'); target.className = 'ps-inspector-navigation-root'; nav.append(target); }
        const canDesign = window.pagesathi.userCan('design');
        const active = mainTab(view.activeTab);
        const disabledTabs = window.pagesathi.getElementData(view.model).psInspector?.disabledTabs || [];
        mount(target, h(Navigation, { active, idPrefix: 'ps-classic', tabs: MAIN_TABS.map(id => ({ id, disabled: (id !== 'content' && !canDesign) || disabledTabs.includes(id), controls: 'pagesathi-controls' })),
            onChange: tab => { rememberTab(view.model.id, tab); window.$e.route(`panel/editor/${tab}`, { model: view.model, view: view.getOption('editedElementView') }); }
        }), view);
        nav.classList.add('ps-inspector-navigation-ready');
        const panel = view.el.querySelector('#pagesathi-controls');
        if (panel) { panel.setAttribute('role', 'tabpanel'); panel.setAttribute('aria-labelledby', `ps-classic-tab-${active}`); }
        let context = view.el.querySelector('.ps-inspector-context-root');
        if (!context) { context = document.createElement('div'); context.className = 'ps-inspector-context-root'; nav.after(context); }
        const controls = view.collection?.models || [];
        const tabs = controls.filter(control => control.get('type') === 'tab');
        const state = read(classicStateKey(view), null);
        const groups = classicStateGroups(view);
        const states = [...new Map(groups.flatMap(group => group.options).map(option => [option.state, { value: option.state, label: option.label }])).values()];
        if (!states.some(option => option.value === null)) states.unshift({ value: null, label: __('Normal') });
        const effectiveState = states.some(option => option.value === state) ? state : null;
        const devices = Object.entries(window.pagesathi.config.responsive?.breakpoints || {}).filter(([id, value]) => id === 'desktop' || value.is_enabled).map(([id, value]) => ({ id, label: value.label || id }));
        if (!devices.some(item => item.id === 'desktop')) devices.unshift({ id: 'desktop', label: __('Desktop') });
        mount(context, h(ContextControls, { elementId: view.model.id, device: window.pagesathi.channels.deviceMode.request('currentMode'), devices,
            onDevice: device => window.$e.run('panel/change-device-mode', { device }), state: effectiveState,
            states, showState: active !== 'content',
            onState: next => { write(classicStateKey(view), next); applyClassicState(view); mountClassic(view); }
        }), view);
        mountClassicFields(view);
    }
    function mountClassicFields(view) {
        view.children?.each(child => {
            child.el.classList.toggle('ps-inspector-control-unavailable', !!child.model.get('ps_inspector_unavailable'));
            if (child.model.get('type') !== 'section') { child.el.classList.add('ps-inspector-field'); child.el.dataset.psBinding = child.model.get('name'); return; }
            if (child.model.get('ps_inspector_empty')) { child.el.hidden = true; return; }
            const header = child.el.querySelector('.pagesathi-panel-heading'); if (!header) return;
            header.type = 'button'; header.classList.add('ps-inspector-group-header');
            header.setAttribute('aria-expanded', String(child.$el.hasClass('e-open')));
            let label = header.querySelector('.ps-inspector-group-label-root');
            if (!label) { label = document.createElement('span'); label.className = 'ps-inspector-group-label-root'; header.replaceChildren(label); }
            mount(label, h(GroupLabel, { title: child.model.get('label'), open: child.$el.hasClass('e-open') }), view);
        });
        decorateDynamic(view);
        if (!view._psDynamicObserver) {
            view._psDynamicObserver = new MutationObserver(records => {
                if (records.some(record => [...record.addedNodes].some(node => node.nodeType === 1 && (node.matches?.('.pagesathi-control-dynamic-switcher:not(.ps-inspector-dynamic-trigger)') || node.querySelector?.('.pagesathi-control-dynamic-switcher:not(.ps-inspector-dynamic-trigger)'))))) decorateDynamic(view);
            });
            view._psDynamicObserver.observe(view.el, { childList: true, subtree: true });
        }
        scheduleClassic(view);
    }
    function decorateDynamic(view) {
        for (const button of view.el.querySelectorAll('.pagesathi-control-dynamic-switcher:not(.ps-inspector-dynamic-trigger)')) {
            button.classList.add('ps-inspector-dynamic-trigger'); button.type = 'button';
            button.setAttribute('aria-label', dynamicLabel()); button.setAttribute('data-tooltip', dynamicLabel()); button.title = dynamicLabel();
            const content = document.createElement('span'); button.replaceChildren(content); mount(content, h(DynamicIcon), view);
        }
    }
    function scheduleClassic(view) {
        cancelAnimationFrame(view._psInspectorFrame);
        view._psInspectorFrame = requestAnimationFrame(() => {
            if (view.isDestroyed || !view.el.isConnected) return;
            applyClassicState(view); previewClassicState(view);
        });
    }
    function classicInnerTabChanged(view, child) {
        if (!enabled(classicType(view)) || view._psApplyingState) return;
        const group = classicStateGroups(view).find(item => item.wrapper === child.model.get('tabs_wrapper'));
        const option = group?.options.find(item => item.model === child.model);
        if (!option) { scheduleClassic(view); return; }
        write(classicStateKey(view), option.state);
        mountClassic(view);
    }
    function classicStateGroups(view) {
        if (view.activeTab && mainTab(view.activeTab) === 'content') return [];
        return view.collection.filter(model => model.get('type') === 'tabs' && model.get('section') === view.activeSection).flatMap(wrapper => {
            const options = view.collection.filter(model => model.get('type') === 'tab' && model.get('tabs_wrapper') === wrapper.get('name'));
            const stateOf = model => {
                const name = model.get('name');
                // Native Pro tab families; keep unknown states on their own option identity.
                return /(?:^|_)(hover|focus|active|normal)$/.exec(name)?.[1]
                    || /(?:^|_)(normal|hover)_(?:tab|colors|links|style)$/.exec(name)?.[1]
                    || /(?:^|_)(normal|hover|focus)_styles$/.exec(name)?.[1]
                    || /^arrows_(normal|hover)_colors_border_shadow_tab$/.exec(name)?.[1]
                    || /^inner_tab_(normal|hover)_show_more$/.exec(name)?.[1]
                    || /^(normal|active)_(?:menu_dropdown_states|tabs_style)$/.exec(name)?.[1]
                    || /^button-(hover)$/.exec(name)?.[1] || null;
            };
            if (!options.some(model => ['hover', 'focus', 'active'].includes(stateOf(model)))) return [];
            return [{ wrapper: wrapper.get('name'), options: options.map((model, index) => {
                const known = stateOf(model); const state = known === 'normal' || (!known && index === 0) ? null : known || '@native:' + model.get('name');
                return { model, state, label: model.get('label') || (state ? state[0].toUpperCase() + state.slice(1) : __('Normal')) };
            }) }];
        });
    }
    function applyClassicState(view) {
        if (view._psApplyingState) return;
        view._psApplyingState = true;
        try {
            const groups = classicStateGroups(view);
            const savedState = read(classicStateKey(view), null);
            const state = groups.some(group => group.options.some(option => option.state === savedState)) ? savedState : null;
            view.children?.each(child => {
                const kind = child.model.get('type');
                const group = groups.find(item => item.wrapper === child.model.get('tabs_wrapper'));
                const supported = !group || group.options.some(option => option.state === state);
                child.el.classList.toggle('ps-inspector-normal-only', !!state && !['section', 'tab', 'tabs'].includes(kind) && (!child.model.get('inner_tab') || !supported));
                if (child.model.get('type') !== 'tabs') return;
                const options = view.collection.filter(model => model.get('tabs_wrapper') === child.model.get('name'));
                const stateGroup = groups.find(item => item.wrapper === child.model.get('name'));
                const candidate = stateGroup ? stateGroup.options.find(option => option.state === state)?.model : options.find(model => view.getControlViewByName(model.get('name'))?.$el.hasClass('e-tab-active')) || options[0];
                if (!candidate) return;
                child.el.classList.toggle('ps-inspector-state-tabs', !!stateGroup);
                child.el.setAttribute('role', 'tablist');
                child.el.setAttribute('aria-label', child.model.get('label') || __('Control options'));
                for (const option of options) {
                    const tab = view.getControlViewByName(option.get('name')); if (!tab) continue;
                    tab.el.setAttribute('role', 'tab'); tab.el.setAttribute('aria-selected', String(option === candidate)); tab.el.tabIndex = option === candidate ? 0 : -1;
                    tab.el.onkeydown = event => {
                        if (!['ArrowLeft', 'ArrowRight', 'Home', 'End', 'Enter', ' '].includes(event.key)) return;
                        const index = options.indexOf(option);
                        const next = ['Enter', ' '].includes(event.key) ? option : event.key === 'Home' ? options[0] : event.key === 'End' ? options.at(-1) : options[(index + (event.key === 'ArrowRight' ? 1 : -1) + options.length) % options.length];
                        event.preventDefault(); const target = view.getControlViewByName(next.get('name')); target?.$el.find('.pagesathi-panel-tab-heading').trigger('click'); target?.el.focus();
                    };
                }
                const tabView = view.getControlViewByName(candidate.get('name'));
                if (stateGroup && tabView && !tabView.$el.hasClass('e-tab-active')) tabView.$el.find('.pagesathi-panel-tab-heading').trigger('click');
            });
        } finally { view._psApplyingState = false; }
    }
    function forceStateSelector(selector, state) {
        let result = '', quote = '', brackets = 0;
        const token = state.startsWith('e--') ? '.' + state : ':' + state;
        for (let i = 0; i < selector.length; i++) {
            const char = selector[i];
            if (quote) { result += char; if (char === '\\') result += selector[++i] || ''; else if (char === quote) quote = ''; continue; }
            if (char === '"' || char === "'") { quote = char; result += char; continue; }
            if (char === '[') brackets++; if (char === ']') brackets--;
            if (!brackets && selector.slice(i, i + token.length) === token && !/[\w-]/.test(selector[i + token.length] || '')) { result += ':is(*,.ps-inspector-preview-state)'; i += token.length - 1; }
            else result += char;
        }
        return result;
    }
    function selectorBranches(selector) {
        const items = []; let start = 0, depth = 0, quote = '';
        for (let i = 0; i < selector.length; i++) {
            const char = selector[i];
            if (quote) { if (char === '\\') i++; else if (char === quote) quote = ''; continue; }
            if (char === '"' || char === "'") { quote = char; continue; }
            if (char === '(' || char === '[') depth++; else if (char === ')' || char === ']') depth--;
            else if (char === ',' && depth === 0) { items.push(selector.slice(start, i).trim()); start = i + 1; }
        }
        items.push(selector.slice(start).trim()); return items;
    }
    function clearAtomicPreview(id) { window.pagesathi.$previewContents?.[0]?.getElementById('ps-inspector-atomic-preview-' + id)?.remove(); }
    function previewAtomicState(id, state, customId) {
        const doc = window.pagesathi.$previewContents?.[0]; if (!doc?.head) return;
        if (!state) { clearAtomicPreview(id); return; }
        const root = doc.querySelector(`[data-id="${CSS.escape(id)}"]`); if (!root) { clearAtomicPreview(id); return; }
        const styleId = customId || 'ps-inspector-atomic-preview-' + id, previous = doc.getElementById(styleId);
        const token = state.startsWith('e--') ? '.' + state : ':' + state;
        const scope = `:where([data-id="${CSS.escape(id)}"],[data-id="${CSS.escape(id)}"] *)`;
        const collect = rules => [...rules].map(rule => {
            if (rule.type === 1 && rule.selectorText?.includes(token)) {
                const selectors = selectorBranches(rule.selectorText).flatMap(selector => {
                    if (!selector.includes(token)) return [];
                    const forced = forceStateSelector(selector, state);
                    const pseudo = /::[\w-]+(?:\([^)]*\))?/.exec(forced);
                    const probe = pseudo ? forced.slice(0, pseudo.index) : forced;
                    try { if (!root.matches(probe) && !root.querySelector(probe)) return []; } catch (_) { return []; }
                    return [pseudo ? forced.slice(0, pseudo.index) + scope + forced.slice(pseudo.index) : forced + scope];
                });
                return selectors.length ? `${selectors.join(',')}{${rule.style.cssText}}` : '';
            }
            if (rule.cssRules) { const inner = collect(rule.cssRules); return inner ? `${rule.cssText.slice(0, rule.cssText.indexOf('{'))}{${inner}}` : ''; }
            return '';
        }).join('\n');
        const css = [...doc.styleSheets].filter(sheet => !sheet.ownerNode?.id?.startsWith('ps-inspector-')).map(sheet => { try { return collect(sheet.cssRules); } catch (_) { return ''; } }).join('\n');
        const style = previous || doc.createElement('style'); style.id = styleId;
        if (style.textContent !== css) style.textContent = css;
        if (!previous) doc.head.append(style);
    }
    function previewClassicState(view) {
        const doc = window.pagesathi.$previewContents?.[0]; if (!doc?.head) return;
        const id = view.model.id, styleId = 'ps-inspector-state-preview-' + id;
        const previous = doc.getElementById(styleId);
        const contentContainer = view.getOption('editedElementView').getContainer();
        const context = classicOwnerContext(view);
        const selected = window.pagesathi.selection.has(contentContainer) || !!context && window.pagesathi.selection.has(context.owner);
        const state = read(classicStateKey(view), null);
        const supported = classicStateGroups(view).some(group => group.options.some(option => option.state === state));
        const root = doc.querySelector(`[data-id="${CSS.escape(id)}"]`);
        if (!selected || view.el.hidden || !view.el.getBoundingClientRect().height || !supported || !['hover', 'focus', 'active'].includes(state) || !root) {
            previous?.remove(); view._psStatePreviewObserver?.disconnect(); view._psStatePreviewRoot = null; return;
        }
        if (view._psStatePreviewRoot !== root) {
            view._psStatePreviewObserver?.disconnect(); view._psStatePreviewRoot = root;
            view._psStatePreviewObserver = new MutationObserver(() => scheduleClassic(view));
            view._psStatePreviewObserver.observe(root, { childList: true, subtree: true });
        }
        const token = ':' + state;
        const scope = `:where([data-id="${CSS.escape(id)}"],[data-id="${CSS.escape(id)}"] *)`;
        const collect = rules => [...rules].map(rule => {
            if (rule.type === 1 && rule.selectorText?.includes(token)) {
                const selectors = selectorBranches(rule.selectorText).flatMap(selector => {
                    const forced = forceStateSelector(selector, state);
                    if (forced === selector) return [];
                    const pseudo = /::[\w-]+(?:\([^)]*\))?/.exec(forced);
                    const probe = pseudo ? forced.slice(0, pseudo.index) : forced;
                    try { if (!root.matches(probe) && !root.querySelector(probe)) return []; } catch (_) { return []; }
                    return [pseudo ? forced.slice(0, pseudo.index) + scope + forced.slice(pseudo.index) : forced + scope];
                });
                return selectors.length ? `${selectors.join(',')}{${rule.style.cssText}}` : '';
            }
            if (rule.cssRules) { const inner = collect(rule.cssRules); return inner ? `${rule.cssText.slice(0, rule.cssText.indexOf('{'))}{${inner}}` : ''; }
            return '';
        }).filter(Boolean).join('\n');
        const css = [...doc.styleSheets].filter(sheet => !sheet.ownerNode?.id?.startsWith('ps-inspector-')).map(sheet => { try { return collect(sheet.cssRules); } catch (_) { return ''; } }).filter(Boolean).join('\n');
        const style = previous || doc.createElement('style'); style.id = styleId;
        if (style.textContent !== css) style.textContent = css;
        if (!previous) doc.head.append(style);
    }
    function destroyClassic(view) {
        unbindClassicOwnerState(view);
        cancelSectionMotion(view);
        if (view._psNativeSectionClick) {
            view.onChildviewControlSectionClicked = view._psNativeSectionClick;
            delete view._psNativeSectionClick;
        }
        cancelAnimationFrame(view._psInspectorFrame); view._psDynamicObserver?.disconnect(); view._psStatePreviewObserver?.disconnect();
        window.pagesathi.$previewContents?.[0]?.getElementById('ps-inspector-state-preview-' + view.model.id)?.remove();
        roots.get(view)?.forEach(root => root.unmount?.()); roots.delete(view);
    }
    window.PageSathiInspector = Object.freeze({
        sharedGroup, canvasColor, enabled, read, write, useSessionState, mainTab, initialTab, rememberTab, Icon, Navigation, ContextControls, GroupLabel, GroupHeader, DynamicIcon, dynamicLabel, useAtomicVisibility,
        classicData, atomicControls, hasText, supportsStyleSection, initClassic, sectionChanged, preferredClassicTab, mountClassic, destroyClassic, classicInnerTabChanged, classicStateGroups,
        previewAtomicState, clearAtomicPreview, animateClassicSection
    });
})();
