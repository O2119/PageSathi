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
    let dialog, active, targets, pending, controller;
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
        visit(scope ? {children:[scope]} : current().container);
        return changes;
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
        if (!/dark|night|warm|light|blue|serif|stack|compact|airy|modern|premium|प्रीमियम|डार्क|गहरा|हल्का/i.test(prompt)) throw new Error('Try a local style like “dark and airy”, or connect OpenAI.');
        return {design:{
            palette:/dark|night|डार्क|गहरा/i.test(prompt)?'night':/warm/i.test(prompt)?'warm':'sky',
            type:/serif|premium|प्रीमियम/i.test(prompt)?'editorial':'modern',layout:/stack/i.test(prompt)?'stack':'grid',
            density:/compact/i.test(prompt)?'compact':/airy|premium|प्रीमियम/i.test(prompt)?'airy':'regular'
        }};
    }
    const labels = {page:'Create page',section:'Add section',redesign:'Redesign',style:'Change style',mobile:'Fix mobile',edit:'Edit text',image:'Change image'};
    const kind = item => item?.model?.get('widgetType') || item?.model?.get('elType');
    const frame = () => document.getElementById('pagesathi-preview-iframe')?.contentDocument;
    const history = () => current().history.getItems();
    const position = () => history().find(m=>m.get('status')==='not_applied');
    const selection = () => pagesathi.selection?.getElements?.() || [];
    let whole=false, scope, chosen, forced, interval, overlay, checkpoint, lastAction, applying = false;
    const trigger = document.querySelector.bind(document);
    const btn = (el,text,fn) => {
        const b = add(el,'button',text);
        b.type = 'button'; b.onclick = fn;
        return b;
    };
    function reset() {
        overlay?.remove(); overlay = null;
        pending = null;
        get('review').hidden = true;
        get('preview').replaceChildren();
        get('compare').hidden = true;
        status('');
    }
    function hide() {
        controller?.abort();
        reset();
        clearInterval(interval);
        dialog.hidden = true;
        document.body.classList.remove('ps-assistant-open');
        document.removeEventListener('keydown',escape);
    }
    function escape(e) {
        if (e.key === 'Escape' && !applying && !trigger('.media-modal')) {
            if (pending) reset(); else hide();
        }
    }
    function setScope(item) {
        controller?.abort(); reset();
        whole=false; scope = item;
        forced = '';
        const all = item ? [item,...collect(item)] : collect(current().container);
        targets = all.map(editable).filter(Boolean);
        get('context').textContent = item ? 'Selected · ' + kind(item) : current().container.children.length ? 'Current page' : 'Blank page';
        get('whole').hidden = !item && selection().length<2;
        get('pick').hidden = true;
        get('actions').replaceChildren();
        const list = !all.length ? ['page','section'] : ['redesign','style','mobile','edit','section','image'];
        for (const id of list) {
            const b = btn(get('actions'),labels[id],()=>choose(id));
            b.value = id;
        }
        get('prompt').placeholder = !all.length ? 'Describe the page you want…' :
            item ? 'What should change here?' : 'Try “Make all buttons orange”';
        get('intro').textContent = !all.length ? 'What would you like to build?' : item ? 'What would you like to change?' : 'Edit the page or select a widget on the canvas.';
        get('prompt').value = '';
    }
    function scopeItems() {
        return scope ? [scope,...collect(scope)] : collect(current().container);
    }
    function sync() {
        if (applying || dialog.hidden) return;
        if (current()?.id !== active) { hide(); return; }
        const items = selection();
        const next = items.map(i=>i.id).join(',');
        if (next !== chosen) {
            chosen = next;
            controller?.abort();
            const target = items.length===1 ? collect(current().container).find(i=>i.id===next) : null;
            setScope(target);
            if (items.length && !target) status('Select one widget, or use the current page.');
        }
        const pos = history().indexOf(position());
        get('undo').disabled = pos<0 || pos>=history().length-1;
        get('redo').disabled = pos<=0;
        get('restore').hidden = !checkpoint || position()!==lastAction || history().indexOf(checkpoint)<=pos;
        if (pending && pending.marker!==position()) {
            reset(); status('The page changed. Preview again.');
        }
    }
    function choose(id) {
        controller?.abort(); reset(); forced = id;
        for (const b of get('actions').children) b.setAttribute('aria-pressed',String(b.value===id));
        get('pick').hidden = true;
        const input = get('prompt');
        input.value = '';
        input.placeholder = ({
            page:'Describe your new page…', section:'Describe a new section…', style:'Try “Orange buttons” or “Heading size 36px”',
            edit:config.configured?'How should this text change?':'Type the replacement text…',
            redesign:'Try “Dark, serif headings and more space”', mobile:'Stack columns and reduce mobile spacing'
        })[id] || 'Describe your change…';
        if (id==='edit' || id==='image') {
            targets = id==='edit' ? scopeItems().map(editable).filter(Boolean) :
                scopeItems().filter(i=>kind(i)==='image' && !i.settings.get('__dynamic__')?.image).map(item=>({item,text:item.settings.get('image')?.url?.split('/').pop() || 'Image'}));
            if (!targets.length) return status(id==='edit'?'Select a plain heading, paragraph or button.':'Select a standard image widget first.');
            get('pick').replaceChildren(...targets.map((t,i)=>new Option((i+1)+'. '+t.text.slice(0,64),String(i))));
            get('pick').hidden = targets.length===1;
            if (id==='image') {
                if (targets.length===1) return pickImage();
                return status('Choose an image above, then click Preview to open Media Library.');
            }
            status('Editing “'+targets[0].text.slice(0,90)+'”');
        }
        if (id==='mobile') return generate();
        if (!config.configured && (id==='page'||id==='section')) {
            input.placeholder = 'Enter a title for a starter layout…';
            status('Local template · enter a title or preview the sample.');
        }
        input.focus();
    }
    function detect(q) {
        if (forced) return forced;
        if (/add.*section|new section|section.*(add|banao)|सेक्शन.*जोड़/i.test(q)) return 'section';
        if (!current().container.children.length || /(?:create|new|add|नया)\s+(?:a\s+)?(?:page|पेज)/i.test(q)) return 'page';
        if (/mobile|responsive|मोबाइल/i.test(q)) return 'mobile';
        if (/image|photo|तस्वीर|फोटो/i.test(q)) return 'image';
        if (/redesign|new design|नया डिजाइन|premium|प्रीमियम/i.test(q)) return 'redesign';
        if (/colou?r|orange|blue|green|red\b|#[a-f0-9]{6}|size|height|padding|spacing|रंग|ऊंचाई|हाइट/i.test(q)) return 'style';
        if (/rewrite|translate|text|copy|shorten|heading|लिख|टेक्स्ट/i.test(q) || (scope && editable(scope))) return 'edit';
        return 'redesign';
    }
    function change(item,settings) {
        const fields = {};
        for (const [k,v] of Object.entries(settings)) {
            if (!item.settings.get('__dynamic__')?.[k] && !item.settings.get('__globals__')?.[k] && JSON.stringify(item.settings.get(k))!==JSON.stringify(v)) fields[k]=v;
        }
        return Object.keys(fields).length ? {item,fields} : null;
    }
    function mobile() {
        return scopeItems().map(i=>{
            if (kind(i)!=='container') return;
            const settings = {padding_mobile:{unit:'px',top:'16',bottom:'16',left:'16',right:'16',isLinked:true}};
            if (i.settings.get('flex_direction')==='row') settings.flex_direction_mobile='column';
            return change(i,settings);
        }).filter(Boolean);
    }
    function style(q) {
        const colors={orange:'#ff873f',blue:'#194fb5',green:'#13754b',red:'#b42318',black:'#121826',white:'#ffffff',purple:'#6c39c4','नारंगी':'#ff873f','नीला':'#194fb5','लाल':'#b42318'};
        const color=q.match(/#[a-f0-9]{6}\b/i)?.[0] || colors[Object.keys(colors).find(n=>q.toLowerCase().includes(n))];
        const size=Number(q.replace(/#[a-f0-9]{6}/ig,'').match(/\d{1,4}/)?.[0]);
        let list=scopeItems();
        if (/hero|हीरो/i.test(q) && !scope) {
            const first=list.find(i=>kind(i)==='container' && i.children?.some(c=>kind(c)==='heading')) || list.find(i=>kind(i)==='container');
            list=first?[first,...collect(first)]:[];
        }
        const only=/button|btn|बटन/i.test(q)?'button':/heading|title|हेडिंग/i.test(q)?'heading':/background|bg\b|height|padding|spacing|हाइट|ऊंचाई/i.test(q)?'container':null;
        if (!only && (!scope || kind(scope)==='container') && color) throw new Error('Specify buttons, headings or background, or select one widget.');
        return list.map(i=>{
            const k=kind(i);
            if (only && only!==k) return;
            if (/height|हाइट|ऊंचाई/i.test(q) && k==='container') {
                if (list[0]!==i && !/all|सभी/i.test(q)) return;
                const existing=i.settings.get('min_height');
                const h=size || (existing?.unit==='px' && existing.size ? Number(existing.size)*(/increase|badha|बढ़/i.test(q)?1.2:0.8) : 0);
                if (!h) throw new Error('Enter a minimum height, for example 360px.');
                return change(i,{min_height:{unit:'px',size:Math.min(1600,Math.round(h)),sizes:[]}});
            }
            if (size && /padding|spacing/i.test(q) && k==='container') {
                const v=String(Math.min(160,size));
                return change(i,{padding:{unit:'px',top:v,right:v,bottom:v,left:v,isLinked:true}});
            }
            if (size && !color && ['heading','button','text-editor'].includes(k)) return change(i,{typography_typography:'custom',typography_font_size:{unit:'px',size:Math.max(12,Math.min(120,size)),sizes:[]}});
            if (!color) return;
            if (k==='heading') return change(i,{title_color:color});
            if (k==='text-editor') return change(i,{text_color:color});
            if (k==='button') {
                const l=[1,3,5].map(n=>parseInt(color.slice(n,n+2),16)/255).map(v=>v<=.04045?v/12.92:((v+.055)/1.055)**2.4);
                return change(i,{background_color:color,button_text_color:l[0]*.2126+l[1]*.7152+l[2]*.0722>.179?'#000000':'#ffffff'});
            }
            if (k==='container' && !i.settings.get('background_image')?.url) return change(i,{background_background:'classic',background_color:color});
        }).filter(Boolean);
    }
    function pickImage() {
        if (!window.wp?.media) return status('Media Library is unavailable. Open the image widget to choose an image.');
        const target=targets[Number(get('pick').value)];
        if (!target) return status('Select an image widget.');
        const media=wp.media({title:'Choose a replacement',library:{type:'image'},multiple:false});
        media.on('select',()=>{
            const file=media.state().get('selection').first().toJSON();
            if (dialog.hidden || !scopeItems().includes(target.item) || !file.id || !/^https?:\/\//i.test(file.url)) return;
            const result=change(target.item,{image:{...target.item.settings.get('image'),id:file.id,url:file.url,source:'library'}});
            if (!result) return status('Choose a different image.');
            review({changes:[result],image:file.url,oldImage:target.item.settings.get('image')?.url},'Replace image');
        });
        media.open();
    }

    function paint(after) {
        overlay?.remove(); overlay=null;
        const doc=frame();
        if (!after || !doc) return;
        const css=[];
        for (const {item,fields:f} of pending.changes) {
            const base='.pagesathi-element[data-id="'+CSS.escape(item.id)+'"]';
            const selector=base+({heading:' .pagesathi-heading-title',button:' .pagesathi-button','text-editor':' .pagesathi-widget-container'}[kind(item)] || '');
            const rules=[];
            const put=(prop,v)=>{if(v) rules.push(prop+':'+v+'!important')};
            put('background-color',f.background_color);
            put('color',f.title_color||f.text_color||f.button_text_color);
            put('font-family',f.typography_font_family);
            put('flex-direction',f.flex_direction);
            if (f.typography_font_size) put('font-size',f.typography_font_size.size+'px');
            if (f.min_height) put('min-height',f.min_height.size+'px');
            if (f.padding) put('padding',f.padding.top+'px');
            if (rules.length) css.push(selector+'{'+rules.join(';')+'}');
        }
        overlay=doc.createElement('style');
        overlay.textContent=css.join('\n'); doc.head.append(overlay);
    }
    function review(plan,description) {
        reset();
        pending={...plan,marker:position()};
        const box=get('preview');
        if (plan.changes) {
            for (const c of plan.changes) c.before=JSON.stringify(Object.keys(c.fields).map(k=>c.item.settings.get(k)));
            add(box,'strong',description+' · '+plan.changes.length+' element'+(plan.changes.length===1?'':'s'));
            if (plan.text) {
                add(box,'del',plan.oldText);
                add(box,'ins',plan.text);
            } else if (plan.image) {
                for (const url of [plan.oldImage,plan.image]) if (url) add(box,'img','').src=url;
            } else if (plan.mobile) {
                add(box,'p','Mobile only · 16px container padding and stacked rows. Check the phone view after applying.');
            } else {
                get('compare').hidden=false;
                get('compare').textContent='Show before';
                paint(true);
                const first=plan.changes[0].item.view?.el;
                if(first && first.ownerDocument===frame()) first.scrollIntoView({block:'nearest'});
                const fields=plan.changes[0].fields;
                const values=Object.entries(fields).filter(([k])=>!k.endsWith('_typography') && k!=='background_background').map(([k,v])=>k.replaceAll('_',' ')+' '+(v?.size!=null?v.size+'px':v?.top?v.top+'px':v));
                add(box,'p',values.join(' · '));
                add(box,'small','Style preview on canvas. Check the final result before publishing.');
            }
        } else {
            add(box,'strong',description);
            for (const s of plan.sections) {
                const block=add(box,'section','');
                add(block,'b',s.title);add(block,'p',s.intro);
                for(const c of s.cards||[]) add(block,'p',c.title+' — '+c.text);
                if (s.button) add(block,'span',s.button);
            }
            add(box,'small','Adds below existing content. Set button links before publishing.');
        }
        get('review').hidden=false;
        get('review').scrollIntoView({block:'nearest'});
    }
    async function ask(mode,prompt) {
        const req=controller=new AbortController();
        try {
            const res=await fetch(config.endpoint,{method:'POST',headers:{'Content-Type':'application/json','X-WP-Nonce':config.nonce},
                body:JSON.stringify({document_id:Number(active),mode,prompt}),signal:req.signal});
            const data=await res.json();
            if (req.signal.aborted) throw new DOMException('Cancelled','AbortError');
            if (!res.ok) throw new Error(data.message||'Could not prepare a preview.');
            return data;
        } finally {controller=null;}
    }
    async function generate(event) {
        event?.preventDefault();
        if (applying||controller) return;
        reset();
        const input=get('prompt').value.trim();
        if (selection().length>1 && !whole) return status('Select one widget or click Use whole page.');
        const id=detect(input);
        if (id==='image') {
            if (forced==='image') return pickImage();
            return choose(id);
        }
        if (id==='edit' && !forced) {
            choose('edit');
            if (!config.configured && /rewrite|translate|shorten|बदल|करो|karo|kr do/i.test(input)) return status('Local mode: type the exact new text or connect OpenAI to rewrite it.');
            get('prompt').value=input;
            if (targets.length!==1) return;
        }
        if (id!=='mobile' && !input && (config.configured || !['page','section'].includes(id))) return status('Enter a request or choose an action.');
        const marker=position();
        const originalScope=scope;
        get('send').disabled=true;
        status('Preparing preview…');
        try {
            let plan;
            if (id==='page'||id==='section') {
                let data;
                if (config.configured) data=await ask(id,input);
                else {
                    data=sample();
                    if (input) {
                        if (/[\[\]{}]/.test(input)) throw new Error('Use plain text for the title.');
                        data.sections[0].title=input;
                        data.model.elements[0].elements[0].settings.title=escapeText(input);
                    }
                    if (id==='section') data={...data.sections[0],model:data.model.elements[0]};
                }
                plan={model:data.model,sections:data.sections||[data]};
            } else if (id==='edit') {
                const t=targets[Number(get('pick').value)];
                if (!t?.key) throw new Error('Select a plain heading, paragraph or button.');
                const text=config.configured?(await ask('rewrite','Return only revised '+t.kind+' text. Instructions: '+input+'\nOriginal: '+t.text)).copy:input;
                if (!text||/[\[\]{}]/.test(text)) throw new Error('Use plain text without template tags.');
                const value=escapeText(text);
                plan={text,oldText:t.text,changes:[change(t.item,{[t.key]:t.key==='editor'?'<p>'+value+'</p>':value})].filter(Boolean)};
            } else if (id==='mobile') plan={mobile:true,changes:mobile()};
            else if (id==='style') plan={changes:style(input)};
            else {
                const design=config.configured?(await ask('redesign',input)).design:offline(input).design;
                plan={changes:designChanges(design)};
            }
            if (dialog.hidden || active!==current()?.id || position()!==marker || scope!==originalScope) return status('Page changed. Preview again.');
            if (plan.changes && !plan.changes.length) throw new Error('No matching changes. Select a supported widget or try a different request.');
            review(plan,labels[id]);
        } catch (e) { if(e.name!=='AbortError') status(e.message); }
        finally {get('send').disabled=false;}
    }
    async function apply() {
        if (!pending||applying||controller) return;
        const plan=pending;
        const all=new Set(collect(current().container));
        if(current().id!==active || position()!==plan.marker || plan.changes?.some(c=>!all.has(c.item)||c.before!==JSON.stringify(Object.keys(c.fields).map(k=>c.item.settings.get(k))))) {
            reset();return status('Page changed. Preview again.');
        }
        applying=true;
        dialog.inert=true;
        reset();
        try {
            if (plan.model) {
                const result=await $e.run('document/elements/create',{container:current().container,model:plan.model,options:{edit:false}});
                if (!result) throw new Error('This template cannot accept the layout.');
            } else {
                const settings=Object.fromEntries(plan.changes.map(c=>[c.item.id,c.fields]));
                await $e.run('document/elements/settings',{containers:plan.changes.map(c=>c.item),settings,isMultiSettings:true,options:{external:true}});
                await new Promise(resolve=>setTimeout(resolve,Number(pagesathi.config.document?.debounceDelay??800)+60));
            }
            const top=position();
            if (!checkpoint || lastAction!==plan.marker) checkpoint=plan.marker || history().last();
            lastAction=top;
            const items=selection();
            setScope(items.length===1?collect(current().container).find(c=>c.id===items[0].id):null);
            status('Applied in the editor. Review before publishing.');
        } catch(e){status(e.message);}
        finally {applying=false;dialog.inert=false;sync();}
    }
    function navigate(action) {
        if (controller||applying||current().id!==active) return;
        reset();
        if (action==='restore') {
            const index=history().indexOf(checkpoint);
            if (!checkpoint || lastAction!==position() || index<1) return status('Use History to review newer edits.');
            if (!window.confirm('Undo all consecutive assistant changes in this session?')) return;
            $e.run('document/history/do',{index});
        } else $e.run('document/history/'+action);
        chosen=null;
        sync();
    }
    function mount() {
        dialog=document.createElement('aside');
        dialog.className='ps-assistant';dialog.setAttribute('aria-label','PageSathi AI');
        dialog.innerHTML='<header><strong>✦ &nbsp;PageSathi AI</strong><button data-close aria-label="Close assistant">×</button></header>'+
            '<div class="ps-chat"><div class="ps-scope"><b data-context></b><button data-whole>Use whole page</button></div>'+
            '<h3 data-intro></h3><div data-actions></div><select data-pick aria-label="Choose widget" hidden></select>'+
            '<form><textarea maxlength="2400" data-prompt rows="4" aria-label="Describe your change"></textarea><button data-send>Preview →</button></form>'+
            '<small data-info></small><a data-connect target="_blank" rel="noopener">Connect OpenAI ↗</a>'+
            '<p data-status role="status"></p><div data-review hidden><div data-preview></div><button data-compare hidden>Show before</button>'+
            '<div class="ps-decide"><button data-cancel>Cancel</button><button data-apply>Apply</button></div></div></div>'+
            '<footer><button data-undo>↶ Undo</button><button data-redo>↷ Redo</button><button data-restore hidden>Restore original</button></footer>';
        document.body.append(dialog);
        get('info').textContent=config.configured?'OpenAI receives your prompt and text chosen for rewriting. Usage charges may apply.':'Local mode · Starter layouts, direct text edits and basic styles. ';
        get('connect').hidden=config.configured; get('connect').href=config.settingsUrl;
        get('close').onclick=hide;
        get('whole').onclick=()=>{setScope(null);whole=true;get('whole').hidden=true;};
        get('cancel').onclick=reset;
        get('apply').onclick=apply;
        get('compare').onclick=()=>{
            paint(!overlay);
            get('compare').textContent=overlay?'Show before':'Show after';
        };
        get('pick').onchange=()=>{controller?.abort();reset();if(forced==='image')pickImage();else status(targets[get('pick').value].text.slice(0,90));};
        get('prompt').oninput=()=>{if(pending)reset();controller?.abort();};
        get('prompt').onkeydown=e=>{e.stopPropagation();if(e.key==='Enter'&&!e.shiftKey&&!e.isComposing)generate(e);if(e.key==='Escape')escape(e);};
        dialog.querySelector('form').onsubmit=generate;
        for (const action of ['undo','redo','restore']) get(action).onclick=()=>navigate(action);
    }
    function open() {
        if (!current()?.container||applying) return;
        if (!dialog) mount();
        if (active!==current().id) checkpoint=lastAction=null;
        active=current().id;
        dialog.hidden=false;
        chosen=null;
        document.body.classList.add('ps-assistant-open');
        document.addEventListener('keydown',escape);
        clearInterval(interval);sync();interval=setInterval(sync,350);
        get('prompt').focus();
    }
    document.addEventListener(openEvent,open);
    const bar=window.pagesathiV2?.editorAppBar?.utilitiesMenu;
    const icon=window.pagesathiV2?.icons?.PencilSparklesIcon;
    if(bar&&icon) bar.registerAction({id:'pagesathi-assistant',priority:12,useProps:()=>({title:'PageSathi AI',icon,onClick:()=>dialog&&!dialog.hidden?hide():open()})});
})();
