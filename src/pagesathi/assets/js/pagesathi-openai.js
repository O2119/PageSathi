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
    const tools = {
        section: ['Section', 'Describe one section, such as a pricing comparison for a design studio.', 'Insert section'],
        page: ['Full page', 'Describe your business, audience and goal. Include the sections you need.', 'Insert page layout'],
        site: ['Website', 'Describe your business and three pages. Include real contact details only if public.', 'Create 3 drafts'],
        rewrite: ['Rewrite', 'Paste the text and describe the changes you want.', 'Copy text'],
        seo: ['SEO', 'Paste a page summary and your target search phrase.', 'Copy suggestions'],
        css: ['CSS', 'Describe the colors, border, corner radius and spacing for a custom block.', 'Copy CSS'],
        image: ['Image', 'Describe the subject, setting, colors and composition.', 'Download image']
    };
    let dialog, mode, draft, active, request, busy;
    const get = id => dialog.querySelector('[data-' + id + ']');
    const status = text => { get('status').textContent = text; };
    function node(tag, text, parent) {
        const el = document.createElement(tag);
        el.textContent = text;
        parent.append(el);
        return el;
    }
    function reset() {
        draft = null;
        get('preview').replaceChildren();
        get('preview').dataset.empty = 'true';
        get('refine').hidden = true;
        get('apply').disabled = true;
        get('apply').textContent = tools[mode][2];
        get('style').hidden = !['section','page','site'].includes(mode);
        get('prompt').placeholder = tools[mode][1];
        get('sample').hidden = mode !== 'section';
        get('generate').textContent = mode === 'image' ? 'Generate image' : 'Generate preview';
        get('generate').disabled = !config.configured;
        get('note').textContent = mode === 'site' ? 'Creates three new unpublished pages. Preview expires in 15 minutes.' :
            mode === 'image' ? 'Image generation is billed separately. Download the result to use in Media Library.' :
            mode === 'css' ? 'Copy the rule to your CSS and add ps-ai-block to the target container.' :
            mode === 'seo' ? 'Copy the suggestions into your SEO settings.' :
            mode === 'rewrite' ? 'Copy the result to your text widget.' : 'Appends editable widgets. Set button links before publishing.';
        if (mode === 'rewrite' && headings[get('choices').value]) {
            get('apply').textContent = 'Replace heading';
            get('note').textContent = 'Review the result before replacing this heading. Undo is available.';
        }
        status(config.configured ? '' : 'Connect an OpenAI key to generate content.');
    }
    let headings = [];
    function pageHeadings() {
        const list = [];
        const visit = parent => {
            for (const item of parent.children || []) {
                if (item.model?.get('widgetType') === 'heading') {
                    const title = item.settings.get('title');
                    if (typeof title === 'string' && title && title.length < 400 && !/[<>\[\]{}]/.test(title) && !item.settings.get('__dynamic__')?.title) list.push({item,title});
                }
                if (item.children?.length) visit(item);
            }
        };
        visit(pagesathi.documents.getCurrent().container);
        return list;
    }
    function select(tool) {
        mode = tool;
        headings = mode === 'rewrite' ? pageHeadings() : [];
        get('target').hidden = !headings.length;
        const choices = get('choices');
        choices.replaceChildren(new Option('Paste my own text',''));
        headings.forEach(({title},i)=>choices.add(new Option((i+1) + '. ' + title, String(i))));
        choices.onchange = () => {
            const source = headings[choices.value];
            get('prompt').value = source ? 'Rewrite this heading as one short line. Return only the heading.\\n' + source.title : '';
            reset();
        };
        for (const b of get('tools').children) b.setAttribute('aria-pressed', String(b.value === tool));
        get('prompt').value = '';
        reset();
    }
    function create() {
        dialog = document.createElement('dialog');
        dialog.className = 'pagesathi-openai-dialog';
        dialog.setAttribute('aria-labelledby','ps-studio-title');
        dialog.innerHTML = `
          <header><div><small>PAGESATHI</small><h2 id="ps-studio-title">AI Studio</h2></div><button type="button" data-close aria-label="Close">×</button></header>
          <form><fieldset><nav data-tools aria-label="AI tools"></nav>
          <div class="ps-work"><div class="ps-brief">
            <label data-target hidden>Rewrite a plain heading<select data-choices></select></label><label for="ps-brief">Your brief</label>
            <textarea id="ps-brief" data-prompt maxlength="2400" rows="6"></textarea>
            <label data-style>Design<select data-theme><option value="sky">Blue mist</option><option value="warm">Warm sand</option><option value="night">Midnight</option></select></label>
            <p data-note></p>
            <button type="submit" data-generate>Generate preview</button>
            <button type="button" data-sample>Try a sample without AI</button>
            <a data-settings target="_blank" rel="noopener">OpenAI settings ↗</a>
            <small>Your brief and any draft you refine go to OpenAI. Usage charges may apply. Leave out private information.</small>
          </div><div class="ps-result">
          <div data-preview aria-label="Draft preview"></div>
          <div data-refine hidden><label for="ps-edit">Refine this draft</label><div><input id="ps-edit" maxlength="500" placeholder="Make it shorter, translate to Hindi…"><button type="button" data-update>Update</button></div></div>
          <p data-status role="status"></p><button type="button" data-apply disabled></button>
          </div></div></fieldset></form>`;
        document.body.append(dialog);
        for (const [id, [title]] of Object.entries(tools)) {
            const b = node('button', title, get('tools'));
            b.type = 'button'; b.value = id; b.onclick = () => select(id);
        }
        get('settings').href = config.settingsUrl;
        get('close').onclick = () => dialog.close();
        dialog.onclose = () => { request?.abort(); request = null; };
        dialog.oncancel = e => { if (busy === 'saving') e.preventDefault(); };
        dialog.querySelector('form').onsubmit = e => { e.preventDefault(); generate(false); };
        get('update').onclick = () => generate(true);
        dialog.querySelector('#ps-edit').onkeydown = e => { if (e.key === 'Enter' && !e.isComposing) { e.preventDefault(); generate(true); } };
        get('apply').onclick = apply;
        get('theme').onchange = reset;
        get('prompt').oninput = () => { if (draft) reset(); };
        get('sample').onclick = () => {
            get('theme').value = 'sky';
            const title = 'Make room for better ideas';
            const intro = 'A small design studio for growing brands.';
            const heading = widget('heading',{title, header_size:'h2', title_color:'#16243c'});
            const text = widget('text-editor',{editor:'<p>' + intro + '</p>',text_color:'#16243c'});
            const model = container([heading,text]);
            Object.assign(model.settings,{background_background:'classic',background_color:'#edf4ff',padding:{unit:'px',top:'32',bottom:'32',left:'32',right:'32',isLinked:true}});
            show({title,intro,cards:[],model},true);
        };
    }
    function show(data, sample = false) {
        draft = data;
        const preview = get('preview');
        preview.replaceChildren();
        preview.dataset.empty = 'false';
        preview.dataset.theme = get('theme').value;
        if (draft.image) {
            const img = node('img','',preview);
            img.src = draft.image; img.alt = 'Generated image';
        } else if (draft.copy) node('pre',draft.copy,preview);
        else {
            const pages = draft.pages || [{name:'',sections:draft.sections || [draft]}];
            for (const page of pages) {
                if (page.name) node('h4',page.name,preview);
                for (const part of page.sections) {
                    const block = node('section','',preview);
                    node('h3',part.title,block);
                    node('p',part.intro,block);
                    if (part.cards.length) {
                        const row = node('div','',block);
                        for (const card of part.cards) {
                            const item = node('article','',row);
                            node('strong',card.title,item);
                            node('p',card.text,item);
                        }
                    }
                    if (part.button) node('span',part.button,block);
                }
            }
        }
        preview.scrollTop = 0;
        get('apply').disabled = false;
        get('refine').hidden = sample || !config.configured || mode === 'image';
        dialog.querySelector('#ps-edit').value = '';
        status(sample ? 'Local sample. No API request made.' : 'Preview ready. Review before using.');
    }
    function lock(state) {
        busy = state;
        dialog.querySelector('fieldset').disabled = !!state;
        get('close').disabled = state === 'saving';
    }
    async function send(action, prompt) {
        const current = new AbortController();
        request = current;
        const response = await fetch(config.endpoint, {
            method:'POST', headers:{'Content-Type':'application/json','X-WP-Nonce':config.nonce},
            body: JSON.stringify({document_id:Number(active),prompt,mode:action,style:get('theme').value}),
            signal:current.signal
        });
        const data = await response.json();
        if (current.signal.aborted) throw new DOMException('Cancelled','AbortError');
        if (!response.ok) throw new Error(data.message || 'Could not complete your request.');
        return data;
    }
    async function generate(refine) {
        if (busy || !config.configured) return;
        let prompt = get('prompt').value.trim();
        if (refine) {
            const edit = dialog.querySelector('#ps-edit').value.trim();
            if (!edit || !draft) return status('Describe a change first.');
            const text = JSON.stringify(draft,(key,value) => ['model','token'].includes(key) ? undefined : value);
            prompt = 'Revise this draft: ' + text + '\nRequested changes: ' + edit;
        }
        if (prompt.length < 3 || prompt.length > 16000) return status('Use a more concise brief of at least three characters.');
        lock('generating');
        status('Generating a preview…');
        try { show(await send(mode,prompt)); }
        catch (e) { if (dialog.open && e.name !== 'AbortError') status(e.message); }
        finally { lock(false); }
    }
    async function apply() {
        if (busy || !draft) return;
        if (String(pagesathi.documents.getCurrent()?.id) !== String(active)) return status('Reopen AI Studio on the active page.');
        lock('saving');
        try {
            const target = headings[get('choices').value];
            if (mode === 'rewrite' && target && draft.copy) {
                if (!pageHeadings().some(h=>h.item === target.item && h.title === target.title)) throw new Error('Heading changed. Reopen Rewrite and select it again.');
                if (draft.copy.length > 400) throw new Error('Refine this heading to fewer than 400 characters.');
                const text = document.createElement('span');
                text.textContent = draft.copy.replace(/\s+/g,' ').trim();
                status('Updating heading…');
                await $e.run('document/elements/settings',{container:target.item,settings:{title:text.innerHTML},options:{external:true}});
                // Let the native settings transaction commit before Undo is accessible.
                await new Promise(resolve => setTimeout(resolve, Number(pagesathi.config.document?.debounceDelay ?? 800) + 60));
                dialog.close();
            } else if (draft.copy) {
                await navigator.clipboard.writeText(draft.copy);
                status('Copied to clipboard.');
            } else if (draft.image) {
                const a = document.createElement('a');
                a.href = draft.image;
                a.download = 'pagesathi.' + draft.image.split(';')[0].split('/')[1];
                a.click();
            } else if (mode === 'site') {
                const saved = await send('save',draft.token);
                get('preview').replaceChildren();
                for (const link of saved.links) {
                    const a = node('a',link.name + ' ↗',get('preview'));
                    a.href = link.url; a.target = '_blank'; a.rel = 'noopener';
                }
                status(saved.links.length + ' of ' + saved.total + ' drafts created. Check Pages before retrying.');
                get('apply').disabled = true;
                get('refine').hidden = true;
                draft = null;
            } else {
                const result = await $e.run('document/elements/create',{container:pagesathi.getPreviewContainer(),model:draft.model,options:{edit:false}});
                if (!result) throw new Error('This template does not support inserting this layout.');
                dialog.close();
            }
        } catch (e) { status(e.message || 'Could not apply this draft.'); }
        finally { lock(false); }
    }
    function openDialog() {
        if (busy || dialog?.open) return;
        active = window.pagesathi?.documents?.getCurrent()?.id;
        if (!active) return;
        if (!dialog) create();
        select('section');
        dialog.showModal();
        get('prompt').focus();
    }
    document.addEventListener(openEvent,openDialog);
})();
