(function () {
    'use strict';
    function familySpec(type) { return window.PageSathiUnifiedContent?.getFamilySpec(type) || null; }
    function familySpecs() { return window.PageSathiUnifiedContent?.getFamilySpecs() || []; }
    var hooksRegistered = false;
    var modelFactories = Object.create(null);
    var modelFilterRegistered = false;
    var controlsAdapterRegistered = false;
    var contentOwners = new WeakMap();
    window.PageSathiUnifiedTypes = Object.freeze({
        renderContextFor(model) {
            var owner = model && contentOwners.get(model);
            var spec = familySpec(owner?.get('elType'));
            var children = owner?.get('elements')?.models || [];
            if (!spec || children.length !== 1 || children[0] !== model || owner.id === model.id ||
                model.get('elType') !== spec.elType || (spec.widgetType && model.get('widgetType') !== spec.widgetType)) { return null; }
            return { rootType: spec.rootType, rootId: owner.id, contentId: model.id };
        }
    });
    function rememberContent(model) {
        var spec = familySpec(model?.get('elType'));
        if (!spec) { return; }
        var children = model && model.get && model.get('elements');
        var models = children && (children.models || children);
        if (models && models.length === 1 && models[0] && models[0].get) {
            contentOwners.set(models[0], model);
            // BaseSettings caches controls before the owning root is hydrated.
            // Clone only this compatibility instance, retaining explicit saved
            // global references while removing implicit kit fallback bindings.
            var settings = models[0].get('settings');
            if (spec.family === 'map' && settings?.controls && window.PageSathiUnifiedMapParity) {
                settings.controls = window.PageSathiUnifiedMapParity.projectControls(settings.controls);
            }
            if (spec.clearImplicitGlobals && settings?.controls) {
                var controls = structuredClone(settings.controls);
                Object.values(controls).forEach(control => {
                    if (control.global && Object.prototype.hasOwnProperty.call(control.global, 'default')) { control.global.default = ''; }
                });
                settings.controls = controls;
            }
        }
    }
    function ownerOf(container) {
        var parent = container && container.parent;
        var type = parent && parent.model && parent.model.get('elType');
        var spec = familySpec(type);
        var nativeType = container?.model?.get('widgetType') || container?.model?.get('elType');
        return spec && nativeType === spec.contentType && container.model.get('elType') === spec.elType &&
            parent.children.length === 1 && parent.children[0].id === container.id ? parent : null;
    }
    function register() {
        var editor = window.pagesathi;
        var modules = editor && editor.modules && editor.modules.elements;
        if (!modules || !modules.types.AtomicElementBase || !modules.views.createAtomicElementBase) { return false; }
        familySpecs().forEach(function (spec) {
            var family = spec.family;
            var type = spec.rootType;
            // getElementTypeClass falls back to the generic widget type for
            // include_in_widgets_config entries; test actual registration.
            var existing = editor.elementsManager.elementTypes[type];
            if (existing && existing.unifiedFamily === family) { return; }
            var View = modules.views.createAtomicElementBase(type);
            var BaseModel = modules.models.AtomicElementBase;
            class UnifiedModel extends BaseModel {
                initialize(attributes, options) {
                    // Every unified element requires its compatibility slot,
                    // including insertions through the public native API whose
                    // command trace may not include the picker creation route.
                    if (!this.get('elements')?.length) { this.set('hydrateDefaultChildren', true, { silent: true }); }
                    super.initialize(attributes, options);
                    rememberContent(this);
                    var children = this.get('elements');
                    (children.models || []).forEach(child => {
                        var settings = child.get('settings');
                        if (settings && settings.on) { this.listenTo(settings, 'change', function () { window.PageSathiUnifiedInheritance?.refresh(); }); }
                    });
                    if (children && children.on) { this.listenTo(children, 'add remove reset', function () { rememberContent(this); }); }
                }
                isValidChild(child) {
                    var expected = child.get('elType') === spec.elType && (spec.elType === 'container'
                        ? !child.get('widgetType') : child.get('widgetType') === spec.widgetType);
                    if (!expected) { return false; }
                    var children = this.get('elements');
                    var first = children && (children.at ? children.at(0) : children[0]);
                    return !first || first.get('id') === child.get('id');
                }
            }
            modelFactories[type] = UnifiedModel;
            if (existing) {
                // The native loader may have already registered a generic
                // Atomic view for this owned ID. Preserve its view and replace
                // only the model factory before document hydration.
                existing.modelClass = UnifiedModel;
                if (existing.getModel() !== UnifiedModel) {
                    existing.getModel = function () { return UnifiedModel; };
                }
                existing.unifiedFamily = family;
            } else {
                var registered = new modules.types.AtomicElementBase(type, View, UnifiedModel);
                registered.unifiedFamily = family;
                editor.elementsManager.registerElementType(registered);
            }
        });
        if (!modelFilterRegistered) {
            editor.hooks.addFilter('element/model', function (Model, attributes) {
                return modelFactories[attributes.elType] || Model;
            }, 99);
            modelFilterRegistered = true;
        }
        if (!controlsAdapterRegistered) {
            var nativeData = editor.getElementData;
            function headingControls(controls) {
                var projected = Object.assign({}, controls);
                ['title_color', 'typography_typography'].forEach(function (name) {
                    if (projected[name] && projected[name].global) {
                        projected[name] = Object.assign({}, projected[name], { global: Object.assign({}, projected[name].global, { default: '' }) });
                    }
                });
                return projected;
            }
            function mapControls(controls, model) {
                var owner = model && contentOwners.get(model);
                return owner?.get('elType') === 'ps-map' && window.PageSathiUnifiedMapParity
                    ? window.PageSathiUnifiedMapParity.projectControls(controls) : controls;
            }
            function isUnifiedHeadingContent(model) {
                var owner = model && contentOwners.get(model);
                return owner && owner.get('elType') === 'ps-heading';
            }
            editor.getElementData = function (model) {
                var data = nativeData.apply(this, arguments);
                if (data?.controls) { data = Object.assign({}, data, { controls: mapControls(data.controls, model) }); }
                return data && data.controls && isUnifiedHeadingContent(model)
                    ? Object.assign({}, data, { controls: headingControls(data.controls) }) : data;
            };
            var nativeControls = editor.getElementControls;
            editor.getElementControls = function (model) {
                var controls = mapControls(nativeControls.apply(this, arguments), model);
                if (isUnifiedHeadingContent(model)) { controls = headingControls(controls); }
                return controls;
            };
            controlsAdapterRegistered = true;
        }
        if (!hooksRegistered && window.$e && window.$e.modules.hookUI.After) {
            class SelectUnifiedOwner extends window.$e.modules.hookUI.After {
                getCommand() { return 'document/elements/select'; }
                getId() { return 'pagesathi-unified-content-owner'; }
                getConditions(args) { return !!ownerOf(args.container); }
                apply(args) {
                    var owner = ownerOf(args.container);
                    if (owner) { return window.$e.run('document/elements/select', { container: owner, append: false }); }
                }
            }
            new SelectUnifiedOwner().register();
            editor.hooks.addFilter('navigator/element/show-children', function (show, model) {
                var type = model && model.get('elType');
                var spec = familySpec(type);
                return spec && !spec.navigatorContentVisible ? false : show;
            });
            hooksRegistered = true;
        }
        return true;
    }
    function rememberDocumentContent() {
        register();
        var documentContainer = window.pagesathi.getPreviewContainer();
        function visit(container) {
            if (!container) { return; }
            var type = container.model && container.model.get('elType');
            if (familySpec(type)) { rememberContent(container.model); }
            (container.children || []).forEach(visit);
        }
        visit(documentContainer);
    }
    if (!register() && window.pagesathi) {
        window.pagesathi.on('init', register);
    }
    if (window.pagesathi) { window.pagesathi.on('document:loaded', rememberDocumentContent); }
}());
