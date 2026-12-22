(() => {
    const config = window.PageSathiOpenAI;
    const triggerSelector = '.pagesathi-openai-trigger';
    const openEvent = 'pagesathi:open-ai-section';
    if (!config) {
        if (window.parent === window) return;
        document.addEventListener('click', event => {
            if (!event.target.closest?.(triggerSelector)) return;
            event.preventDefault();
            window.parent.document.dispatchEvent(new window.parent.Event(openEvent));
        }, true);
        return;
    }
    const makeId = () => pagesathiCommon.helpers.getUniqueId();
    const widget = (widgetType, settings) => ({ id: makeId(), elType: 'widget', widgetType, settings, elements: [] });
    const container = elements => ({
        id: makeId(), elType: 'container', settings: { content_width: 'full', flex_direction: 'column' }, elements,
    });
    const modes = {
        page: ['Create page','What should the page include?', 'A homepage for a Jaipur cafe with a short menu and a booking button.', 'Add to page'],
        redesign: ['Redesign','How should it look?', 'Use a dark background, serif headings and more space.', 'Apply design'],
        edit: ['Edit','What should change?', 'Shorten this text and make it friendlier.', 'Apply edit']
    };
    const current = () => pagesathi.documents.getCurrent();
    const escapeText = text => {
        const span = document.createElement('span');
        span.textContent = text;
        return span.innerHTML;
    };
    const add = (parent,tag,text) => {
        const el = document.createElement(tag);
        el.textContent = text;
        parent.append(el);
        return el;
    };
    let dialog, active, mode, targets, pending, controller, saving;
    const get = key => dialog.querySelector('[data-' + key + ']');
    const status = text => { get('status').textContent = text; };
    function collect(root) {
        const all = [];
        function visit(parent) {
            for (const item of parent.children || []) {
                all.push(item);
                if (item.children?.length) visit(item);
            }
        }
        visit(root);
        return all;
    }
    function editable(item) {
        const kind = item.model?.get('widgetType');
        const key = {heading:'title',button:'text','text-editor':'editor'}[kind];
        if (!key || item.settings.get('__dynamic__')?.[key]) return null;
        const raw = item.settings.get(key);
        if (typeof raw !== 'string') return null;
        const plain = key === 'editor' ? raw.trim().replace(/^<p>([^<>]*)<\/p>$/i,'$1') : raw;
        if (!plain.trim() || /[<>\[\]{}]/.test(plain) || plain.length > 3000) return null;
        const box = document.createElement('textarea');
        box.innerHTML = plain;
        return {item,kind,key,raw,text:box.value};
    }
    function designChanges(design) {
        const dark = design.palette === 'night', warm = design.palette === 'warm';
        const ink = dark ? '#f8fafc' : '#16243c';
        const bg = dark ? '#142238' : warm ? '#fff4e8' : '#edf4ff';
        const amount = design.density === 'airy' ? '48' : design.density === 'compact' ? '20' : '32';
        const font = design.type === 'editorial' ? 'Georgia' : 'Arial';
        const changes = [];
        function visit(parent) {
            for (const item of parent.children || []) {
                const kind = item.model?.get('widgetType');
                const val = key => item.settings.get(key);
                const addChange = settings => {
                    const fields = {};
                    for (const [key,value] of Object.entries(settings)) {
                        if (val('__dynamic__')?.[key] || val('__globals__')?.[key]) continue;
                        if (JSON.stringify(val(key)) !== JSON.stringify(value)) fields[key] = value;
                    }
                    if (Object.keys(fields).length) changes.push({item,fields});
                };
                if (item.model?.get('elType') === 'container') {
                    if (val('background_image')?.url || val('__dynamic__')?.background_image ||
                        val('__globals__')?.background_color || val('__dynamic__')?.background_color ||
                        !['','classic',undefined,null].includes(val('background_background'))) continue;
                    const children = item.children || [];
                    const group = children.length > 1 && children.every(c => c.model.get('elType') === 'container');
                    const settings = {background_background:'classic', background_color:bg};
                    if (children.some(c=>c.model.get('widgetType') === 'heading')) {
                        settings.padding = {unit:'px',top:amount,right:amount,bottom:amount,left:amount,isLinked:true};
                    }
                    if (group && val('flex_direction') === 'row' && design.layout === 'stack') settings.flex_direction = 'column';
                    addChange(settings);
                    visit(item);
                } else if (kind === 'heading') {
                    const settings = {title_color:ink};
                    if (!val('__globals__')?.typography_typography) Object.assign(settings,{typography_typography:'custom',typography_font_family:font});
                    addChange(settings);
                } else if (kind === 'text-editor') addChange({text_color:ink});
                else if (kind === 'button') addChange({background_color:warm ? '#a43912' : '#194fb5',button_text_color:'#ffffff'});
            }
        }
        visit(current().container);
        return changes;
    }
    function clear() {
        pending = null;
        get('preview').hidden = true;
        get('preview').replaceChildren();
        get('apply').hidden = true;
        status('');
    }
    function select(id) {
        clear();
        mode = id;
        const [name,label,placeholder,action] = modes[id];
        for (const b of get('modes').children) b.setAttribute('aria-pressed', String(b.value === id));
        get('apply').textContent = action;
        const local = !config.configured;
        const edit = id === 'edit';
        get('target').hidden = !edit || !targets.length;
        get('original').hidden = !edit || !targets.length;
        get('original').textContent = targets[get('pick').value]?.text || '';
        get('prompt').value = '';
        get('label').textContent = edit && local ? 'New text' : label;
        get('prompt').placeholder = edit && local ? 'Type the replacement text.' : placeholder;
        const empty = !current().container.children.length;
        const issue = edit && !targets.length ? 'No plain headings, paragraphs or button labels to edit.' :
            id === 'redesign' && empty ? 'Add some content first, then redesign it.' : '';
        get('brief').hidden = !!issue || (local && id === 'page');
        get('generate').hidden = !!issue;
        get('generate').textContent = local && id === 'page' ? 'Preview sample page' : 'Preview';
        get('hint').textContent = issue || (edit ? 'Only the selected text changes.' : id === 'page' ?
            (local ? 'Try a sample layout without AI. ' : '') + (empty ? 'Add an editable layout to this page.' : 'The new layout will be added below your content.') :
            (local ? 'Local styles recognize dark, warm, serif, stacked, compact and airy.' : 'Restyle supported containers and text. Keep existing content and links.'));
        get('privacy').textContent = local ? 'Local mode' : 'OpenAI receives your prompt' + (edit ? ' and selected text' : '') + '. Usage charges may apply.';
        get('settings').hidden = !local;
    }
    function makeDialog() {
        dialog = document.createElement('dialog');
        dialog.className = 'pagesathi-openai-dialog';
        dialog.setAttribute('aria-labelledby','ps-ai-title');
        dialog.innerHTML = `<header><h2 id="ps-ai-title">PageSathi AI</h2><button type="button" data-close aria-label="Close">×</button></header>
        <form><fieldset><nav data-modes aria-label="Page actions"></nav>
        <label data-target>Choose text<select data-pick></select></label><blockquote data-original></blockquote>
        <label data-brief><span data-label></span><textarea rows="4" data-prompt maxlength="2400"></textarea></label>
        <p data-hint></p><div data-preview hidden></div><p data-status role="status"></p>
        <footer><small><span data-privacy></span> <a data-settings target="_blank" rel="noopener">Connect OpenAI ↗</a></small>
        <button type="submit" data-generate>Preview</button><button type="button" data-apply hidden></button></footer></fieldset></form>`;
        document.body.append(dialog);
        for (const id of Object.keys(modes)) {
            const button = add(get('modes'),'button',modes[id][0]);
            button.value = id; button.type = 'button'; button.onclick = () => select(id);
        }
        get('settings').href = config.settingsUrl;
        get('pick').onchange = () => select('edit');
        get('prompt').oninput = clear;
        get('close').onclick = () => dialog.close();
        dialog.oncancel = e => { if (saving) e.preventDefault(); };
        dialog.onclose = () => { controller?.abort(); clear(); targets = []; };
        dialog.querySelector('form').onsubmit = preview;
        get('apply').onclick = apply;
    }
    function sample() {
        const sections = [
            {title:'Design for growing businesses',intro:'We turn your ideas into clear, useful websites.',button:'Get in touch'},
            {title:'Our services',intro:'Brand strategy, web design and development.'},
            {title:'Start a project',intro:'Tell us what you want to build.',button:'Contact us'}
        ];
        const model = container(sections.map(s=>container([
            widget('heading',{title:s.title,header_size:s===sections[0]?'h1':'h2'}),
            widget('text-editor',{editor:'<p>'+s.intro+'</p>'}),
            ...(s.button?[widget('button',{text:s.button,link:{url:'#'}})]:[])
        ])));
        return {sections,model};
    }
    function offline(prompt) {
        if (mode === 'page') return sample();
        if (mode === 'edit') return {copy:prompt};
        if (!/dark|night|warm|light|blue|serif|stack|compact|airy|modern|डार्क|गहरा|हल्का/i.test(prompt)) throw new Error('Try a local style like “dark and airy”, or connect OpenAI.');
        return {design:{
            palette:/dark|night|डार्क|गहरा/i.test(prompt)?'night':/warm/i.test(prompt)?'warm':'sky',
            type:/serif/i.test(prompt)?'editorial':'modern',layout:/stack/i.test(prompt)?'stack':'grid',
            density:/compact/i.test(prompt)?'compact':/airy/i.test(prompt)?'airy':'regular'
        }};
    }
    async function preview(event) {
        event.preventDefault();
        if (controller || saving) return;
        clear();
        const input = get('prompt').value.trim();
        const target = targets[get('pick').value];
        if (!get('brief').hidden && (!input || (config.configured && input.length < 3))) return status('Describe what you want first.');
        if (mode === 'edit' && !target) return;
        const req = controller = new AbortController();
        dialog.querySelector('fieldset').disabled = true;
        status('Preparing preview…');
        try {
            let data;
            if (!config.configured) data = offline(input);
            else {
                const prompt = mode === 'edit' ? 'Return only the revised ' + target.kind + ' text. Instructions: ' + input + '\nOriginal text: ' + target.text : input;
                const res = await fetch(config.endpoint,{method:'POST',headers:{'Content-Type':'application/json','X-WP-Nonce':config.nonce},
                    body:JSON.stringify({document_id:Number(active),mode:mode==='edit'?'rewrite':mode,prompt}),signal:req.signal});
                data = await res.json();
                if (req.signal.aborted) return;
                if (!res.ok) throw new Error(data.message || 'Unable to generate a preview.');
            }
            const panel = get('preview');
            panel.dataset.theme = data.design?.palette || 'sky';
            panel.dataset.font = data.design?.type || 'modern';
            panel.dataset.layout = data.design?.layout || 'grid';
            if (mode === 'page') {
                for (const section of data.sections) {
                    const block = add(panel,'section','');
                    add(block,'h3',section.title);
                    add(block,'p',section.intro);
                    if (section.cards?.length) {
                        const row = add(block,'div','');
                        for (const card of section.cards) {
                            const item = add(row,'article','');
                            add(item,'strong',card.title);
                            add(item,'p',card.text);
                        }
                    }
                    if (section.button) add(block,'span',section.button);
                }
                pending = {model:data.model};
                status('Check button links before publishing.');
            } else if (mode === 'edit') {
                if (!data.copy || /[\[\]{}]/.test(data.copy)) throw new Error('Use plain text without shortcodes or template tags.');
                const encoded = escapeText(data.copy);
                pending = {target,changes:[{item:target.item,fields:{[target.key]:target.key==='editor'?'<p>'+encoded+'</p>':encoded}}]};
                add(panel,'strong','New text');
                add(panel,'p',data.copy);
                status('');
            } else {
                const changes = designChanges(data.design);
                if (!changes.length) throw new Error('No matching style changes. Try another style.');
                const block = add(panel,'section','');
                add(block,'h3',targets.find(t=>t.kind==='heading')?.text || 'Heading preview');
                add(block,'p',targets.find(t=>t.kind==='text-editor')?.text || 'This is a sample of your new page style.');
                add(block,'span',targets.find(t=>t.kind==='button')?.text || 'Sample button');
                pending = {changes};
                status('Style sample · ' + changes.length + ' elements will change. Review the page before publishing.');
            }
            panel.hidden = get('apply').hidden = false;
            panel.scrollTop = 0;
            get('apply').scrollIntoView({block:'nearest'});
        } catch (err) { if (!req.signal.aborted) status(err.message); }
        finally { controller = null; dialog.querySelector('fieldset').disabled = false; }
    }
    async function apply() {
        if (!pending || saving || controller) return;
        if (current()?.id !== active) return status('Reopen PageSathi AI on this page.');
        saving = true;
        get('close').disabled = dialog.querySelector('fieldset').disabled = true;
        try {
            if (pending.model) {
                const result = await $e.run('document/elements/create',{container:current().container,model:pending.model,options:{edit:false}});
                if (!result) throw new Error('This template cannot accept the layout.');
            } else {
                const {target,changes} = pending;
                const items = new Set(collect(current().container));
                if (changes.some(c=>!items.has(c.item)) || (target && editable(target.item)?.raw !== target.raw)) throw new Error('Page changed. Preview again.');
                const settings = Object.fromEntries(changes.map(c=>[c.item.id,c.fields]));
                status('Applying changes…');
                await $e.run('document/elements/settings',{containers:changes.map(c=>c.item),settings,isMultiSettings:true,options:{external:true}});
                await new Promise(resolve=>setTimeout(resolve,Number(pagesathi.config.document?.debounceDelay ?? 800)+60));
            }
            dialog.close();
        } catch (err) { status(err.message); }
        finally { saving = false; get('close').disabled = dialog.querySelector('fieldset').disabled = false; }
    }
    document.addEventListener(openEvent, () => {
        if (controller || saving || dialog?.open || !current()?.container) return;
        if (!dialog) makeDialog();
        active = current().id;
        targets = collect(current().container).map(editable).filter(Boolean);
        get('pick').replaceChildren(...targets.map((t,i)=>new Option((i+1)+'. '+t.text.slice(0,80), String(i))));
        select(current().container.children.length ? 'redesign' : 'page');
        dialog.showModal();
        if (!get('brief').hidden) get('prompt').focus();
    });
})();
