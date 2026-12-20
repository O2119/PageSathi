/* Native content adapter. Enqueue after editor + editor-editing-panel + editor-props.
 * Native child settings remain authoritative. No document migration or picker edits.
 */
(function (global, factory) {
    'use strict';
    if (typeof module === 'object' && module.exports) {
        module.exports = factory;
    } else {
        global.PageSathiUnifiedContent = factory(global);
        // Fail visibly if dependencies were enqueued in the wrong order; parent may retry register().
        try { global.PageSathiUnifiedContent.register(); }
        catch (error) { global.console?.error('unified-content registration:', error); }
    }
})(typeof window === 'undefined' ? globalThis : window, function createUnifiedContent(env) {
    'use strict';
    const FAMILY_CHILD = Object.freeze({
        'ps-heading': 'heading', 'ps-button': 'button',
        'ps-image': 'image', 'ps-container': 'container'
    });
    // Native cache getter is public in editorElements; widgetsCache is its verified backing store.
    function getFamilySpec(type) {
        const cache = env.pagesathiV2?.editorElements?.getWidgetsCache?.() || env.pagesathi?.widgetsCache;
        const config = cache?.[type];
        const native = config?.unified_content_spec;
        if (typeof type !== 'string' || !/^ps-[a-z0-9-]+$/.test(type)) return null;
        if (config?.unified_family && native) {
            if (typeof config.unified_family !== 'string' || !config.unified_family) return null;
            const isContainer = native.elType === 'container' && native.widgetType == null;
            const isWidget = native.elType === 'widget' && typeof native.widgetType === 'string' && !!native.widgetType;
            if ((!isContainer && !isWidget) || config.unified_content_type !== (native.widgetType || native.elType)) return null;
            return { rootType: type, family: config.unified_family, elType: native.elType,
                widgetType: native.widgetType ?? null, contentType: config.unified_content_type,
                clearImplicitGlobals: config.unified_clear_implicit_globals === true,
                navigatorContentVisible: config.unified_navigator_content_visible === true };
        }
        // Preserve the four already-shipped roots if old config is still cached.
        const legacy = FAMILY_CHILD[type];
        if (!legacy) return null;
        return { rootType: type, family: legacy, elType: legacy === 'container' ? 'container' : 'widget',
            widgetType: legacy === 'container' ? null : legacy, contentType: legacy,
            clearImplicitGlobals: true, navigatorContentVisible: legacy === 'container' };
    }
    function getFamilySpecs() {
        const cache = env.pagesathiV2?.editorElements?.getWidgetsCache?.() || env.pagesathi?.widgetsCache || {};
        return [...new Set([...Object.keys(FAMILY_CHILD), ...Object.keys(cache)])].map(getFamilySpec).filter(Boolean);
    }
    const POLL_MS = 250;
    let serial = 0;
    let active = null;
    let registeredComponent = null;
    let styleSlotInstalled = false;

    class BridgeError extends Error {
        constructor(code, message) { super(message); this.name = 'UnifiedContentError'; this.code = code; }
    }
    function fail(code, message) { throw new BridgeError(code, message); }
    function modelType(model) { return model?.get('widgetType') || model?.get('elType'); }
    function nativeTab(tab) {
        if (tab === undefined || tab === 'content' || tab === 'settings' || tab === 'layout') return 'content';
        if (tab === 'style') return 'style';
        if (tab === 'advanced' || tab === 'interactions') return 'advanced';
        return fail('invalid-tab', 'Expected Content, Style or Advanced.');
    }
    function isDestroyed(view) {
        return !view || (typeof view.isDestroyed === 'function' ? view.isDestroyed() : !!view.isDestroyed);
    }
    function getNativeEditorConstructor() {
        // Verified editor.js buildPages/initPages/setPage path. Never infer from currentPageView.
        const panel = env.pagesathi?.getPanelView?.();
        const page = panel?.getPages?.('editor');
        const View = typeof page?.getView === 'function' ? page.getView() : page?.view;
        if (typeof View !== 'function' || typeof View.extend !== 'function') {
            fail('editor-not-ready', 'Native content editor is not ready.');
        }
        return View;
    }
    function resolveChild(rootId) {
        const root = env.pagesathi?.getContainer?.(rootId);
        if (!root?.model) fail('root-not-ready', 'Element is not ready.');
        const family = modelType(root.model);
        const spec = getFamilySpec(family);
        const expected = spec?.contentType;
        if (!expected) fail('unsupported-root', 'This element has no unified content editor.');
        if (typeof root.isEditable === 'function' && !root.isEditable()) {
            fail('not-editable', 'Content editing is unavailable.');
        }
        const children = root.children;
        if (!children || children.length !== 1) {
            fail('invalid-child-count', 'Expected exactly one ' + expected + ' content child.');
        }
        const child = children[0];
        if (modelType(child?.model) !== expected) {
            fail('invalid-child-type', 'Expected a native ' + expected + ' content child.');
        }
        if (spec.elType === 'container' && child.model.get('elType') !== 'container') {
            fail('invalid-child-type', 'Expected a native Container content child.');
        }
        if (spec.elType === 'widget' && (child.model.get('elType') !== 'widget' || child.model.get('widgetType') !== spec.widgetType)) {
            fail('invalid-child-type', 'Expected a native widget content child.');
        }
        if (child.model.get('id') === root.model.get('id')) {
            fail('duplicate-model-id', 'Shell and content child must have different IDs.');
        }
        if (isDestroyed(child.view) || child.view.model !== child.model ||
            typeof child.view.getContainer !== 'function' ||
            child.view.getContainer()?.model !== child.model) {
            fail('child-view-not-ready', 'Content canvas view is not ready.');
        }
        if (!child.model.get('settings') || !child.model.get('editSettings')) {
            fail('child-model-not-ready', 'Content settings are not ready.');
        }
        return { root, child, family };
    }
    function getControls(child) {
        const controls = env.pagesathi.getElementControls(child.model);
        if (!controls || typeof controls !== 'object' || !Object.keys(controls).length) {
            fail('controls-not-ready', 'Native content controls are not ready.');
        }
        // Full map, including common controls, responsive variants, Pro additions and dependencies.
        return controls;
    }
    function tabForChild(child, requested) {
        if (requested !== 'content') return requested;
        const tabs = env.pagesathi.getElementData(child.model)?.tabs_controls || {};
        // Without the shared inspector, native Container uses Layout instead of Content.
        return tabs.content || !tabs.layout ? 'content' : 'layout';
    }

    function mount(host, options) {
        if (!host || typeof host.appendChild !== 'function') fail('missing-host', 'A DOM host is required.');
        const rootId = options?.rootId;
        if (typeof rootId !== 'string' || !rootId) fail('missing-root-id', 'An element ID is required.');
        const requestedTab = nativeTab(options.activeTab);
        if (requestedTab !== 'content' && typeof env.pagesathi?.userCan === 'function' && !env.pagesathi.userCan('design')) {
            fail('design-restricted', 'Only content editing is available.');
        }
        if (active) active.dispose();
        const suffix = rootId.replace(/[^a-zA-Z0-9_-]/g, '_') + '-' + (++serial);
        const controlsId = 'ps-unified-controls-' + suffix;
        const editorId = 'ps-unified-editor-' + suffix;
        let disposed = false;
        let timer = null;
        let view = null;
        let region = null;
        let identity = null; let targetModel = null;
        let lastStatus = '';

        const report = (state, message = '', code = '') => {
            const signature = state + '\n' + code + '\n' + message;
            if (signature === lastStatus || disposed) return;
            lastStatus = signature;
            options.onStatus?.({ state, message, code });
        };
        function destroyView() {
            const oldRegion = region;
            const oldView = view;
            region = null; view = null; identity = null;
            try { if (oldRegion) oldRegion.destroy(); }
            finally { if (oldView && !isDestroyed(oldView)) oldView.destroy(); }
        }
        function dispose() {
            if (disposed) return;
            disposed = true;
            if (timer !== null) env.clearTimeout(timer);
            timer = null;
            destroyView();
            if (active === session) active = null;
        }
        const session = { dispose, rootId, editorId, controlsId, getView: () => view, getChild: () => targetModel };
        active = session;

        function sync() {
            if (disposed) return;
            if (host.isConnected === false) { dispose(); return; }
            try {
                if (typeof env.Marionette?.Region !== 'function') {
                    fail('editor-not-ready', 'Native editor region is not ready.');
                }
                const { child } = resolveChild(rootId);
                const NativeEditorView = getNativeEditorConstructor();
                const tab = tabForChild(child, requestedTab);
                if (identity?.model === child.model && identity?.canvas === child.view &&
                    identity?.constructor === NativeEditorView && !isDestroyed(view)) return;
                const controls = getControls(child);
                destroyView();
                const EmbeddedEditorView = NativeEditorView.extend({
                    // Native lifecycle + change handlers are inherited, only panel chrome is replaced.
                    id: editorId,
                    childViewContainer: '#' + controlsId,
                    childViewOptions: function () {
                        return Object.assign({}, NativeEditorView.prototype.childViewOptions.apply(this, arguments), { unifiedOwnerId: rootId });
                    },
                    template: function () {
                        return '<div id="' + controlsId + '" class="ps-unified-native-controls"></div>';
                    }
                });
                targetModel = child.model;
                view = new EmbeddedEditorView({
                    model: child.model,
                    editedElementView: child.view,
                    unifiedOwnerId: rootId,
                    controls,
                    tab
                });
                // Native initialize restores child editSettings.panel; outer requested tab wins.
                if (view.activeTab !== tab) view.activateTab(tab);
                region = new env.Marionette.Region({ el: host });
                region.show(view); // Native render + attach/show lifecycle, including control widgets.
                identity = { model: child.model, canvas: child.view, constructor: NativeEditorView };
                report('ready');
            } catch (error) {
                try { destroyView(); } catch (cleanupError) { env.console?.error(cleanupError); }
                const known = error instanceof BridgeError;
                if (!known) env.console?.error('unified-content mount:', error);
                report('waiting', known ? error.message : 'Content editor could not be mounted.', known ? error.code : 'mount-failed');
            }
        }
        function tick() {
            sync();
            // Re-resolve actual canvas views after render/undo/redo; no cloned containers or models.
            if (!disposed) timer = env.setTimeout(tick, POLL_MS);
        }
        tick();
        return session;
    }

    function makeComponent() {
        const React = env.React;
        return function UnifiedContentControl({ context, elementId, activeTab = 'content', label, disabled = false }) {
            const rootId = context?.elementId || elementId;
            const host = React.useRef(null);
            const [status, setStatus] = React.useState({ state: 'waiting', message: '' });
            const tab = nativeTab(activeTab);
            React.useLayoutEffect(() => {
                if (!rootId || disabled) return undefined;
                let session;
                try { session = mount(host.current, { rootId, activeTab: tab, onStatus: setStatus }); }
                catch (error) { setStatus({ state: 'waiting', message: error.message, code: error.code }); }
                return () => session?.dispose();
            }, [rootId, tab, disabled]);
            const title = label || (tab === 'style' ? 'Content style' : tab === 'advanced' ? 'Content advanced' : 'Content settings');
            return React.createElement('div', { className: 'ps-unified-content', 'data-ps-content-owner': rootId },
                React.createElement('div', { className: 'ps-unified-content-label' }, title),
                React.createElement('div', { ref: host, className: 'ps-unified-content-host', role: 'group', 'aria-label': title }),
                (!rootId || disabled || status.state !== 'ready') && React.createElement('p', {
                    className: 'ps-unified-content-status', role: 'status'
                }, !rootId ? 'Select an element to edit its content.' : disabled ? 'Content editing is unavailable.' : status.message));
        };
    }
    function register() {
        const registry = env.pagesathiV2?.editorEditingPanel?.controlsRegistry;
        const propTypeUtil = env.pagesathiV2?.editorProps?.stringPropTypeUtil;
        if (!registry?.register || !env.React?.useLayoutEffect || !propTypeUtil) {
            fail('packages-not-ready', 'Load editor-editing-panel, editor-props and React before unified-content.');
        }
        const existing = registry.get('unified-content');
        if (registeredComponent && existing === registeredComponent) {
            installStyleSlot();
            return registeredComponent;
        }
        if (existing) fail('control-already-registered', 'unified-content is already registered by another owner.');
        registeredComponent = makeComponent();
        registry.register('unified-content', registeredComponent, 'custom', propTypeUtil);
        installStyleSlot();
        return registeredComponent;
    }
    function installStyleSlot() {
        if (styleSlotInstalled) return;
        const panel = env.pagesathiV2?.editorEditingPanel;
        if (typeof panel?.injectIntoStyleTab !== 'function' || typeof panel?.useElement !== 'function') {
            fail('packages-not-ready', 'The native Style slot is not ready.');
        }
        if (!registeredComponent) register();
        if (styleSlotInstalled) return;
        function UnifiedContentStyle() {
            const { element } = panel.useElement();
            if (!registeredComponent || !getFamilySpec(element.type)) return null;
            return env.React.createElement(registeredComponent, { context: { elementId: element.id }, activeTab: 'style' });
        }
        panel.injectIntoStyleTab({ id: 'ps-unified-content-style', component: UnifiedContentStyle });
        styleSlotInstalled = true;
    }
    function unregister() {
        if (active) active.dispose();
        const registry = env.pagesathiV2?.editorEditingPanel?.controlsRegistry;
        if (registeredComponent && registry?.get('unified-content') === registeredComponent) registry.unregister('unified-content');
        registeredComponent = null;
        // Installed Style slot becomes a no-op; no unverified remove API is assumed.
    }
    return Object.freeze({ register, installStyleSlot, unregister, mount, resolveChild,
        getNativeEditorConstructor, nativeTab, getFamilySpec, getFamilySpecs,
        get families() { return Object.freeze(Object.fromEntries(getFamilySpecs().map(spec => [spec.rootType, spec.contentType]))); },
        getActiveEditorView: (contentId) => {
            if (!active) return null;
            const root = env.pagesathi?.getContainer?.(active.rootId);
            if (!root || !env.pagesathi.selection.has(root)) return null;
            const child = active.getChild();
            if (contentId && child?.get('id') !== contentId) return null;
            const view = active.getView();
            return isDestroyed(view) ? null : view;
        } });
});
