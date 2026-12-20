/** Editor-only family choices. Insert the original native model, never a new wrapper. */
(function (env, factory) {
    if (typeof module === 'object' && module.exports) module.exports = factory;
    else env.PageSathiElementChoices = factory(env);
})(typeof window === 'undefined' ? globalThis : window, function (env) {
    'use strict';
    const __ = text => env.wp?.i18n?.__(text, 'pagesathi') || text;
    const families = [
        ['tabs', 'Tabs', [['nested-tabs', 'Layout tabs'], ['tabs', 'Text tabs'], ['e-tabs', 'Flexible tabs']]],
        ['accordion', 'Accordion', [['nested-accordion', 'Layout accordion'], ['accordion', 'Text accordion'], ['e-accordion', 'Flexible accordion']]],
        ['carousel', 'Carousel', [['nested-carousel', 'Cards & elements'], ['image-carousel', 'Images'], ['e-carousel', 'Flexible carousel']]],
        ['form', 'Form', [['form', 'Fields & actions'], ['e-form', 'Custom field layout']]],
        ['collection', 'Collection', [['loop-grid', 'Grid'], ['loop-carousel', 'Carousel'], ['e-collection-loop', 'Custom collection layout']]],
        ['list', 'List', [['icon-list', 'Icon list'], ['e-list', 'Custom list layout']]],
        ['text', 'Text', [['text-editor', 'Rich text'], ['e-paragraph', 'Inline text']]],
    ];
    const groups = new WeakMap();
    const identity = data => data.widgetType || data.name || data.elType;
    const available = data => data.editable !== false;
    const distinct = values => [...new Set(values)];

    function consolidate(collection) {
        if (!collection?.models || typeof collection.remove !== 'function') return;
        const seen = new Map();
        for (const model of [...collection.models]) {
            if (model.get('custom') || model.get('integration')) continue;
            const type = identity(model.attributes), previous = seen.get(type);
            if (!type) continue;
            if (!previous) { seen.set(type, model); continue; }
            const keep = available(previous.attributes) ? previous : available(model.attributes) ? model : previous.get('promotionType') ? previous : model;
            const drop = keep === model ? previous : model;
            if (drop.get('categories')?.includes('favorites')) keep.set({ categories: distinct([...(keep.get('categories') || []), 'favorites']) }, { silent: true });
            collection.remove(drop, { silent: true }); seen.set(type, keep);
        }
        for (const [id, title, variants] of families) {
            const members = [];
            for (const [type, label] of variants) {
                const matches = collection.models.filter(model => identity(model.attributes) === type && !model.get('custom')?.isPreset && !model.get('integration'));
                if (!matches.length) continue;
                const chosen = matches.find(model => available(model.attributes)) || matches[0];
                members.push({ model: chosen, data: { ...chosen.attributes }, label, duplicates: matches });
            }
            if (!members.length) continue;
            // Prefer an available, already-favorited native choice. No favorite is rewritten.
            const anchor = members.find(item => available(item.data) && item.data.categories?.includes('favorites'))
                || members.find(item => available(item.data)) || members[0];
            const favorites = members.some(item => item.data.categories?.includes('favorites')) ? ['favorites'] : [];
            const categories = distinct([...(anchor.data.categories || []), ...favorites]);
            const keywords = distinct([title, ...variants.flat(), ...members.flatMap(item => [item.data.title, ...(item.data.keywords || [])])].filter(value => typeof value === 'string'));
            anchor.model.set({ categories, keywords }, { silent: true });
            groups.set(anchor.model, { id, title, members });
            for (const item of members) {
                for (const model of item.duplicates) if (model !== anchor.model) collection.remove(model, { silent: true });
            }
        }
    }

    function presentation(model) {
        const group = groups.get(model);
        const data = model.toJSON();
        return group ? { ...data, title: __(group.title) } : data;
    }

    function searchCompare(a, b, query) {
        const term = String(query || '').trim().toLowerCase();
        const rank = model => presentation(model).title.toLowerCase() === term ? 0 : groups.has(model) ? 1 : 2;
        return rank(a) - rank(b);
    }

    function decorate(view) {
        const group = groups.get(view.model);
        if (!group || group.members.length < 2) return;
        const button = view.ui.element;
        button.attr('data-ps-family-choice', group.id);
        button.attr('aria-label', `${__(group.title)}: ${__('Choose a type')}`);
        button.attr('title', __('Choose a content or layout type. Drag to insert the default type.'));
    }

    function open(view) {
        const group = groups.get(view.model);
        if (!group || group.members.length < 2) return false;
        const page = env.pagesathi?.getPanelView?.()?.getCurrentPageView?.();
        const region = page?.elements;
        const NativeCard = view.constructor;
        if (!region?.show || !env.Marionette?.CollectionView || !env.Marionette?.LayoutView || !env.Backbone?.Collection) return false;
        const NativeCards = env.Marionette.CollectionView.extend({ childView: NativeCard, id: 'pagesathi-panel-elements', className: 'pagesathi-responsive-panel' });
        const models = group.members.map(item => ({ ...item.data, title: __(item.label), hideOnSearch: false }));
        const Choices = env.Marionette.LayoutView.extend({
            template() {
                // Family labels are static; translations enter through text nodes below.
                return '<div data-ps-choice-header><button type="button" data-ps-choice-back></button><h3></h3></div><div data-ps-choice-items></div>';
            },
            regions: { items: '[data-ps-choice-items]' },
            events: { 'click [data-ps-choice-back]': 'back' },
            initialize() { this.listenTo(env.pagesathi.channels.panelElements, 'filter:change', this.back); },
            onRender() {
                this.$('[data-ps-choice-back]').text(__('Back to elements'));
                this.$('h3').text(__(group.title));
            },
            onShow() {
                // Original card view supplies availability, native drag/drop and Favorites.
                const cards = new NativeCards({ collection: new env.Backbone.Collection(models) });
                this.items.show(cards);
                this.$('[data-ps-choice-back]').trigger('focus');
            },
            back() {
                page.showView(env.pagesathi.channels.panelElements.request('filter:value') ? 'elements' : 'categories');
                page.updateWidgetCreation?.();
            },
        });
        page.widgetCreation?.empty();
        region.show(new Choices());
        return true;
    }

    return Object.freeze({ consolidate, presentation, searchCompare, decorate, open, has: model => (groups.get(model)?.members.length || 0) > 1, families });
});
