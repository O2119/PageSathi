(function (env, factory) {
    'use strict';
    if (typeof module === 'object' && module.exports) module.exports = factory;
    else env.PageSathiUnifiedMapParity = factory(env);
})(typeof window === 'undefined' ? globalThis : window, function (env) {
    'use strict';
    function projectControls(controls) {
        if (!controls?.zoom?.range?.px) return controls;
        return { ...controls, zoom: { ...controls.zoom, range: { ...controls.zoom.range,
            px: { ...controls.zoom.range.px, max: 21 } } } };
    }
    function resolveTarget(root, owner) {
        if (owner?.model?.get('elType') !== 'ps-map' || owner.children?.length !== 1) return null;
        const child = owner.children[0];
        if (child?.model?.get('elType') !== 'widget' || child.model.get('widgetType') !== 'google_maps'
            || child.id === owner.id) return null;
        const node = child.view?.el;
        if (!node || !root.contains(node)) return null;
        const frames = [...node.querySelectorAll('.pagesathi-custom-embed > iframe')].filter(frame =>
            frame.closest('[data-id]') === node && !frame.closest('template, noscript, svg, math'));
        return frames.length === 1 ? frames[0] : null;
    }
    // This API never creates/replaces iframe nodes or writes src/srcdoc/innerHTML.
    return Object.freeze({ projectControls, resolveTarget });
});
