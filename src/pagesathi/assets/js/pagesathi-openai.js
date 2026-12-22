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
    function designChanges(design, scope) {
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
    const labels = {template:'Create template',product:'Build product layout',page:'Create page',section:'Add section',redesign:'Redesign',style:'Change style',mobile:'Fix mobile',edit:'Edit text',image:'Change image'};
    const kind = item => item?.model?.get('widgetType') || item?.model?.get('elType');
    const frame = () => document.getElementById('pagesathi-preview-iframe')?.contentDocument;
    const history = () => current().history.getItems();
    const position = () => history().find(m=>m.get('status')==='not_applied');
    const selection = () => pagesathi.selection?.getElements?.() || [];
    let scope, chosen, interval, overlay, checkpoint, lastAction, applying = false;
    const trigger = document.querySelector.bind(document);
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
        document.removeEventListener('pointerdown',outside);
        document.removeEventListener('keydown',escape);
    }
    function escape(e) {
        if (e.key === 'Escape' && !applying && !trigger('.media-modal')) {
            if (pending) reset(); else hide();
        }
    }
    // Only the active editable document is a valid target. The theme may
    // render other documents around it in the preview iframe.
    const areas = {
        Header: /\b(?:header|masthead|top[ -]?bar)\b|हेडर/i,
        Footer: /\b(?:footer|footr|bottom[ -]?bar)\b|फ[ु़ू]टर|फ़ुटर/i,
        Navigation: /\b(?:nav|navbar|navigation|menu)\b|मेन्यू|मेनू/i,
        Hero: /\bhero\b|हीरो/i,
        Sidebar: /\b(?:sidebar|aside)\b|साइडबार/i,
        Pricing: /\bpricing\b|प्राइसिंग/i,
        FAQ: /\bfaqs?\b|सवाल जवाब/i,
        Contact: /\bcontact\b|संपर्क/i,
        CTA: /\b(?:cta|call to action)\b/i
    };
    const templates = {home:'Homepage',shop:'Shop',cart:'Cart',checkout:'Checkout',myaccount:'My Account','search-results':'Search results',product:'Single Product','product-post':'Product description','product-archive':'Product archive',header:'Header',footer:'Footer','wp-page':'Page','wp-post':'Post',single:'Single',archive:'Archive','single-post':'Single Post','single-page':'Single Page',popup:'Popup','loop-item':'Loop item','error-404':'404',section:'Section',container:'Container'};
    const templateTypes=['header','footer','single','single-post','single-page','archive','search-results','product-archive','error-404','loop-item','popup','cart','checkout','myaccount'];
    function documentType() {
        const doc=current();
        const type=doc.config?.type;
        return type==='wp-page' && config.pageRoles?.[doc.id] || type;
    }
    function docLabel() {
        const type=documentType();
        if (Object.hasOwn(templates,type)) return templates[type];
        const el=current().container?.view?.el;
        const wrap=el?.closest?.('[data-pagesathi-id]');
        if (wrap?.dataset.pagesathiId===String(current().id)) {
            const name=wrap.dataset.pagesathiType;
            if (name==='header' || name==='footer') return templates[name];
        }
        return 'Document';
    }
    function region(item) {
        const k=kind(item);
        if (['nav-menu','wp-menu','menu','nested-menu','wordpress-menu'].includes(k)) return 'Navigation';
        if (!['container','section','column'].includes(k)) return '';
        const tag = item.settings.get('html_tag') || item.settings.get('container_html_tag') || item.view?.el?.localName;
        const semantic = {header:'Header',footer:'Footer',nav:'Navigation',aside:'Sidebar'};
        if (Object.hasOwn(semantic,tag)) return semantic[tag];
        const names = [item.settings.get('_title'),item.model.get('_title'),item.settings.get('_element_id'),item.settings.get('css_classes'),item.settings.get('_css_classes')];
        for (const name of names) {
            if (typeof name!=='string') continue;
            const normalized=name.replace(/[_-]/g,' ');
            const match=Object.keys(areas).find(key=>areas[key].test(normalized));
            if (match) return match;
        }
        return '';
    }
    function itemLabel(item) {
        const k=kind(item);
        return ['button','image','heading','text-editor','container','section','column','icon','form','site-logo','video','divider','spacer','icon-list','social-icons'].includes(k) ? k : 'widget';
    }
    function contextFor(input, action, selected) {
        const doc=docLabel();
        const root=current().container;
        const nodes=collect(root);
        if (selection().length && !nodes.includes(selected)) throw new Error('Select an editable item in the current document.');
        const parents=new Map();
        for (const n of nodes) for (const child of n.children || []) parents.set(child,n);
        const path=item=>{
            const chain=[];
            for(let n=item;n;n=parents.get(n)) chain.unshift(n);
            return chain;
        };
        const nested=(node,ancestor)=>path(node).includes(ancestor);
        const hierarchy=item=>path(item).map(region).filter((v,i,a)=>v && v!==a[i-1] && v!==doc);
        const template=doc==='Header'||doc==='Footer';
        const creating=action==='template' || action==='product' || action==='page' && !template;
        const wanted=creating ? [] : Object.keys(areas).filter(key=>areas[key].test(input));
        // Only interpret common copy words as targets when they name a section.
        const named=wanted.filter(key=>!['Contact','CTA','FAQ','Pricing'].includes(key) ||
            /section|block|area|सेक्शन/i.test(input) || nodes.some(n=>region(n)===key));
        if (named.includes('Header') && named.includes('Footer')) throw new Error('Choose Header or Footer, one at a time.');
        let target=selected;
        let parent=null;
        for(const name of named) {
            if(name===doc) continue;
            let matches=nodes.filter(n=>region(n)===name && (!parent||nested(n,parent)));
            matches=matches.filter(n=>!path(n).slice(0,-1).some(p=>matches.includes(p)));
            if(selected) matches=matches.filter(n=>nested(selected,n)||nested(n,selected));
            if(!matches.length) {
                if(selected) throw new Error('The selection does not match '+name+'. Select the intended part first.');
                if(name==='Header'||name==='Footer') throw new Error(name+' is not editable on this page. Open its template in Theme Builder or select a tagged '+name+' container.');
                throw new Error('No editable '+name+' found. Select or name its container first.');
            }
            if(matches.length!==1) throw new Error('Multiple '+name+' areas found. Select one on the canvas.');
            parent=matches[0];
            if (!selected || !nested(selected,parent)) target=parent;
        }
        const list=target?[target,...collect(target)]:nodes;
        const parts=[...new Set([doc,...hierarchy(target),...(target && !region(target)?[itemLabel(target)]:[])])];
        const counts={};
        for (const item of list) {
            const key=itemLabel(item);
            counts[key]=(counts[key]||0)+1;
        }
        const summary={document:doc,target:parts,widgets:counts,regions:[...new Set(list.map(region).filter(Boolean))]};
        return {target,template,label:parts.join(' › '),summary};
    }


    const headerPrompts = [
        ['AppSathi','AppSathi style header with the site logo on the left, centered WordPress menu, account links and orange Get started button. Use a compact mobile menu.'],
        ['Minimal','Minimal white header with brand on the left, navigation on the right and a mobile menu. No extra buttons.'],
        ['Shop','Sticky shop header with logo, menu, product search, account and shopping cart. Keep the mobile menu compact.']
    ];
    function showHeaderPrompts() {
        const box=get('presets');
        box.hidden=!config.configured || documentType()!=='header' || !!current().container.children.length || !!get('prompt').value.trim();
    }
    function setScope(item) {
        controller?.abort(); reset();
        scope = item;
        const field = get('prompt');
        let context=docLabel();
        if(item) {
            try { context=contextFor('', 'selection', item).label; }
            catch { context='Select an editable widget'; }
        } else if (context==='Page' && !current().container.children.length) context='New page';
        showHeaderPrompts();
        field.readOnly = !config.configured;
        if (field.readOnly) {
            field.placeholder = context + ' · Connect OpenAI to use PageSathi AI.\nPress Enter to open settings.';
            field.setAttribute('aria-label', field.placeholder);
            return;
        }
        const hint = !current().container.children.length && templateTypes.includes(documentType()) ? 'Describe your layout' : 'Describe your change';
        field.placeholder = context + ' · ' + hint + '\nEnter to preview · Shift+Enter for a new line';
        field.setAttribute('aria-label', context + '. ' + hint);
    }
    function scopeItems(scope) {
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
            if (config.configured && items.length && !target) status('Select one widget, or use the current page.');
        }
        showHeaderPrompts();
        if (pending && pending.marker!==position()) {
            reset(); status('The page changed. Preview again.');
        }
    }
    function detect(q,scope) {
        const empty=!current().container.children.length;
        const single=docLabel()==='Single Product';
        const product=/\b(?:single[ -]+product|product[ -]+(?:detail[s]?[ -]+)?(?:page|template|layout))\b|(?:प्रोडक्ट|उत्पाद)\s*(?:पेज|टेम्पलेट)/i.test(q);
        const build=/\b(?:create|generate|build|make|new|banao|bana|banaye|bnao)\b|बना|नया/i.test(q);
        if (empty && templateTypes.includes(documentType())) return 'template';
        if ((single && empty) || (product && (empty || build || !single))) return 'product';
        if (/add.*section|new section|section.*(add|banao)|सेक्शन.*जोड़/i.test(q)) return 'section';
        if (!current().container.children.length || /(?:create|new|add|नया)\s+(?:a\s+)?(?:page|पेज)/i.test(q)) return 'page';
        if (/mobile|responsive|मोबाइल/i.test(q)) return 'mobile';
        if (/image|photo|तस्वीर|फोटो/i.test(q)) return 'image';
        if (/redesign|new design|नया डिजाइन|premium|प्रीमियम/i.test(q)) return 'redesign';
        if (/colou?r|orange|blue|green|black|white|purple|red\b|#[a-f0-9]{6}|size|height|padding|spacing|रंग|ऊंचाई|हाइट/i.test(q)) return 'style';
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
    function mobileHeader(scope) {
        const rows=scopeItems(scope).filter(i=>kind(i)==='container' && (
            (i.settings.get('css_classes')||'').split(/\s+/).includes('ps-ai-header-row') ||
            (i.settings.get('_title')==='Header columns' && i.children?.[0]?.settings.get('_title')==='Brand')
        ));
        if(rows.length!==1) throw new Error('Select the row of a generated header. Existing custom navigation is preserved.');
        const row=rows[0], changes=[];
        const classes=new Set((row.settings.get('css_classes')||'').split(/\s+/).filter(Boolean));
        classes.add('ps-ai-header-row');
        changes.push(change(row,{css_classes:[...classes].join(' '),flex_direction_mobile:'row',flex_wrap_mobile:'wrap'}));
        for(const child of row.children||[]) {
            if(kind(child)!=='container')continue;
            changes.push(change(child,{flex_direction_mobile:'row',padding_mobile:{unit:'px',top:'0',bottom:'0',left:'0',right:'0',isLinked:true}}));
        }
        for(const child of collect(row)) if(kind(child)==='nav-menu') changes.push(change(child,{dropdown:'tablet',toggle:'burger',toggle_align:'right'}));
        return changes.filter(Boolean);
    }
    function mobile(scope) {
        return scopeItems(scope).map(i=>{
            if (kind(i)!=='container') return;
            const settings = {padding_mobile:{unit:'px',top:'16',bottom:'16',left:'16',right:'16',isLinked:true}};
            if (i.settings.get('flex_direction')==='row') settings.flex_direction_mobile='column';
            return change(i,settings);
        }).filter(Boolean);
    }
    function style(q,scope,area) {
        const colors={orange:'#ff873f',blue:'#194fb5',green:'#13754b',red:'#b42318',black:'#121826',white:'#ffffff',purple:'#6c39c4','नारंगी':'#ff873f','नीला':'#194fb5','लाल':'#b42318'};
        const color=q.match(/#[a-f0-9]{6}\b/i)?.[0] || colors[Object.keys(colors).find(n=>q.toLowerCase().includes(n))];
        const size=Number(q.replace(/#[a-f0-9]{6}/ig,'').match(/\d{1,4}/)?.[0]);
        const list=scopeItems(scope);
        const only=/button|btn|बटन/i.test(q)?'button':/heading|title|हेडिंग/i.test(q)?'heading':/background|bg\b|height|padding|spacing|हाइट|ऊंचाई/i.test(q)?'container':color && area && (!scope || kind(scope)==='container')?'container':null;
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
    function pickImage(ctx) {
        if (!window.wp?.media) return status('Media Library is unavailable. Open the image widget to choose an image.');
        const target=targets[0];
        if (!target) return status('Select an image widget.');
        const media=wp.media({title:'Choose a replacement',library:{type:'image'},multiple:false});
        media.on('select',()=>{
            const file=media.state().get('selection').first().toJSON();
            if (dialog.hidden || !scopeItems(scope).includes(target.item) || current().id!==active || !file.id || !/^https?:\/\//i.test(file.url)) return;
            const result=change(target.item,{image:{...target.item.settings.get('image'),id:file.id,url:file.url,source:'library'}});
            if (!result) return status('Choose a different image.');
            review({changes:[result],image:file.url,oldImage:target.item.settings.get('image')?.url},ctx.label+' · Replace image');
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
                add(box,'p',plan.header?'Keep the brand and menu together, with controls below when space is limited.':'Mobile only · 16px container padding and stacked rows. Check the phone view after applying.');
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
                if (s.format==='icon-list'||s.format==='divider') add(block,'small',s.format==='icon-list'?'Icon list':'Divider');
                for(const c of s.cards||[]) add(block,'p',c.title+' — '+c.text);
                if (s.button) add(block,'span',s.button);
            }
            add(box,'small',plan.note || (plan.product?'Uses WooCommerce data. Choose a preview product and check display conditions before publishing.':'Adds below existing content. Set button links before publishing.'));
        }
        get('review').hidden=false;
        get('review').scrollIntoView({block:'nearest'});
    }
    function templateWidgets() {
        const allowed=['image','theme-site-logo','theme-site-title','nav-menu','search','woocommerce-menu-cart','button','text-editor','icon-list','social-icons','theme-post-title','theme-post-content','theme-post-excerpt','theme-post-featured-image','author-box','post-info','theme-archive-title','archive-posts','wc-archive-products','woocommerce-breadcrumb','heading','form','woocommerce-cart','woocommerce-checkout-page','woocommerce-my-account'];
        return allowed.filter(k=>Object.hasOwn(pagesathi.widgetsCache||{},k));
    }
    function productWidgets() {
        return Object.keys(pagesathi.widgetsCache || {}).filter(k=>/^woocommerce-(?:product-[a-z-]+|breadcrumb)$/.test(k));
    }
    async function ask(mode,prompt,ctx) {
        // Send only fixed role names and counts, never raw HTML or widget settings.
        prompt='Editor context: '+JSON.stringify(ctx.summary)+'\nWork only on the indicated target. User request: '+prompt;
        const req=controller=new AbortController();
        try {
            const res=await fetch(config.endpoint,{method:'POST',headers:{'Content-Type':'application/json','X-WP-Nonce':config.nonce},
                body:JSON.stringify({document_id:Number(active),mode,prompt,widgets:mode==='product'?productWidgets():mode==='template'?templateWidgets():undefined,template:mode==='template'?documentType():undefined}),signal:req.signal});
            const data=await res.json();
            if (req.signal.aborted) throw new DOMException('Cancelled','AbortError');
            if (!res.ok) throw new Error(data.message||'Could not prepare a preview.');
            return data;
        } finally {controller=null;}
    }
    async function generate(event) {
        event?.preventDefault();
        if (applying||controller || !config.configured) return;
        reset();
        const input=get('prompt').value.trim();
        if (!input) return;
        const command = input.toLowerCase();
        if (['undo','redo','restore original'].includes(command)) {
            get('prompt').value='';
            return navigate(command==='restore original'?'restore':command);
        }
        if (selection().length>1) return status('Select one widget or clear the selection to edit the page.');
        const selected=selection();
        if ((selected[0]?.id || '')!==chosen) {
            sync();
            return status('Selection changed. Check the target and preview again.');
        }
        let id=detect(input,scope);
        const type=documentType();
        if (type==='header' && current().container.children.length && /appsathi/i.test(input)) return status('This header has content. Open a new empty Header template to try the AppSathi preset.');
        if (id==='template') {
            if (scope || current().container.children.length) return status('Open an empty template to build a layout.');
            if ((type==='header' && areas.Footer.test(input)) || (type==='footer' && areas.Header.test(input))) return status('Open the matching Header or Footer template first.');
            if (!templateWidgets().length) return status('Wait for editor widgets to load and try again.');
        }
        if (id==='page' && type==='shop') return status('Open Theme Builder → Product Archive to build your WooCommerce shop.');
        if (id==='page' && templateTypes.includes(type)) return status('This template already has content. Select a section to edit it or start with an empty template.');
        if (id==='page' && type==='wp-page' && /\b(?:checkout|cart|my account|shop)\s+(?:page|template)\b/i.test(input)) return status('Open the assigned WooCommerce page or Product Archive template first.');
        if (id==='product') {
            if (docLabel()!=='Single Product') return status('Open PageSathi Pro → Theme Builder → Single Product with WooCommerce enabled.');
            const available=productWidgets();
            if (!['images','price','title','add-to-cart'].every(k=>available.includes('woocommerce-product-'+k))) return status('Product widgets are unavailable. Check WooCommerce and PageSathi Pro, then reopen Single Product.');
            if (scope || current().container.children.length) return status('Use an empty Single Product template to build a layout. Select an existing section to edit it.');
        }
        const template=['Header','Footer'].includes(docLabel());
        if (template && id==='page') id='section';
        const explicitPage=/(?:create|new|add|नया)\s+(?:a\s+)?(?:page|पेज)/i.test(input);
        if (id==='page' && !explicitPage && (areas.Header.test(input)||areas.Footer.test(input))) id='section';
        let ctx;
        try { ctx=contextFor(input,id,scope); }
        catch(error) {return status(error.message);}
        const target=ctx.target;
        const group=ctx.template || !!target && ['container','section','column'].includes(kind(target));
        if (id==='page' && target) return status('Clear the selection to create a page layout.');
        if (id==='section' && target && kind(target)!=='container') return status('Choose an editable container for the new section.');
        const items=scopeItems(target);
        if (id==='image') {
            targets=items.filter(i=>kind(i)==='image' && !i.settings.get('__dynamic__')?.image).map(item=>({item}));
            if (targets.length!==1) return status('Select one image widget on the canvas, then press Enter.');
            return pickImage(ctx);
        }
        if (id==='edit') {
            targets=items.map(editable).filter(Boolean);
            const match=/button|btn|बटन/i.test(input)?'button':/heading|title|हेडिंग/i.test(input)?'heading':/paragraph|पैराग्राफ/i.test(input)?'text-editor':null;
            if (match) targets=targets.filter(t=>t.kind===match);
            if (targets.length!==1) return status('Select one heading, paragraph or button on the canvas, then press Enter.');
        }
        const marker=position();
        const originalScope=scope;
        get('prompt').setAttribute('aria-busy','true');
        status('Preparing preview…');
        try {
            let plan;
            if (id==='template'||id==='product'||id==='page'||id==='section') {
                const data=await ask(id,input,ctx);
                if (id==='template' && documentType()!==type) throw new Error('Template changed. Preview again.');
                plan={template:id==='template'?type:null,note:data.note,product:id==='product',destination:target||current().container,model:data.model,sections:data.sections||[data]};
            } else if (id==='edit') {
                const t=targets[0];
                if (!t?.key) throw new Error('Select a plain heading, paragraph or button.');
                const text=(await ask('rewrite','Return only revised '+t.kind+' text. Instructions: '+input+'\nOriginal: '+t.text,ctx)).copy;
                if (!text||/[\[\]{}]/.test(text)) throw new Error('Use plain text without template tags.');
                const value=escapeText(text);
                plan={text,oldText:t.text,changes:[change(t.item,{[t.key]:t.key==='editor'?'<p>'+value+'</p>':value})].filter(Boolean)};
            } else if (id==='mobile') {
                const header=type==='header' || ctx.summary.target.includes('Header');
                const changes=header ? mobileHeader(target) : mobile(target);
                if(header && !changes.length) return status('Responsive header layout is already active. Check the tablet and phone previews.');
                plan={mobile:true,header,changes};
            }
            else if (id==='style') plan={changes:style(input,target,group)};
            else {
                const design=(await ask('redesign',input,ctx)).design;
                plan={changes:designChanges(design,target)};
            }
            if (dialog.hidden || active!==current()?.id || position()!==marker || scope!==originalScope) return status('Page changed. Preview again.');
            if (plan.changes && !plan.changes.length) throw new Error('No matching changes. Select a supported widget or try a different request.');
            review(plan,ctx.label+' · '+labels[id]);
        } catch (e) { if(e.name!=='AbortError') status(e.message); }
        finally {get('prompt').removeAttribute('aria-busy');}
    }
    async function apply() {
        if (!pending||applying||controller) return;
        const plan=pending;
        const all=new Set(collect(current().container));
        if((plan.template && (documentType()!==plan.template || all.size)) || (plan.product && (docLabel()!=='Single Product'||all.size)) || current().id!==active || selection().map(i=>i.id).join(',')!==chosen ||
            (plan.destination && plan.destination!==current().container && !all.has(plan.destination)) || position()!==plan.marker || plan.changes?.some(c=>!all.has(c.item)||c.before!==JSON.stringify(Object.keys(c.fields).map(k=>c.item.settings.get(k))))) {
            reset();return status('Page changed. Preview again.');
        }
        applying=true;
        dialog.inert=true;
        reset();
        try {
            if (plan.model) {
                const result=await $e.run('document/elements/create',{container:plan.destination,model:plan.model,options:{edit:false}});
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
            get('prompt').value='';
            showHeaderPrompts();
            get('notice').hidden=true;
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
    function outside(event) {
        if (applying || pending || controller || dialog.contains(event.target) ||
            event.target.closest?.('[aria-label="PageSathi AI"],.media-modal,.media-modal-backdrop')) return;
        if (!get('prompt').value.trim()) hide();
    }
    function mount() {
        dialog=document.createElement('aside');
        dialog.className='ps-assistant';
        dialog.setAttribute('aria-label','PageSathi AI');
        dialog.innerHTML='<textarea data-prompt rows="3" maxlength="2400" enterkeyhint="send" aria-keyshortcuts="Enter Shift+Enter Escape"></textarea>'+
            '<div data-presets hidden aria-label="Header examples" role="group"></div>'+
            '<small data-notice hidden>AI previews send your prompt, layout types, widget types, counts and any text for rewriting to OpenAI. Usage charges may apply.</small>'+
            '<p data-status role="status"></p><div data-review hidden><div data-preview></div><button data-compare hidden>Show before</button>'+
            '<div class="ps-decide"><button data-cancel>Cancel</button><button data-apply>Apply</button></div></div>';
        document.body.append(dialog);
        const field=get('prompt');
        for (const [name,prompt] of headerPrompts) {
            const button=add(get('presets'),'button',name);
            button.type='button';
            button.title=prompt;
            button.onclick=()=>{
                if(controller||applying||field.value.trim()) return;
                field.value=prompt;
                field.dispatchEvent(new Event('input'));
                field.focus();
                field.setSelectionRange(prompt.length,prompt.length);
            };
        }
        get('cancel').onclick=()=>{reset();field.focus();};
        get('apply').onclick=apply;
        get('compare').onclick=()=>{
            paint(!overlay);
            get('compare').textContent=overlay?'Show before':'Show after';
        };
        field.oninput=()=>{
            showHeaderPrompts();
            reset();
            controller?.abort();
            get('notice').hidden=!config.configured || !field.value.trim();
        };
        field.onkeydown=e=>{
            e.stopPropagation();
            if (e.isComposing || e.keyCode===229) return;
            if (e.key==='Escape') escape(e);
            if (e.key==='Enter' && !e.shiftKey) {
                e.preventDefault();
                if (e.repeat || pending) return;
                if (!config.configured) {
                    window.open(config.settingsUrl, '_blank', 'noopener,noreferrer');
                    return;
                }
                generate();
            }
        };
    }
    function open() {
        if (!current()?.container||applying) return;
        if (!dialog) mount();
        if (active!==current().id) checkpoint=lastAction=null;
        active=current().id;
        dialog.hidden=false;
        chosen=null;
        get('prompt').value='';
        get('notice').hidden=true;
        document.addEventListener('keydown',escape);
        document.addEventListener('pointerdown',outside);
        clearInterval(interval);sync();interval=setInterval(sync,350);
        get('prompt').focus();
    }
    document.addEventListener(openEvent,open);
    const bar=window.pagesathiV2?.editorAppBar?.utilitiesMenu;
    const icon=window.pagesathiV2?.icons?.PencilSparklesIcon;
    if(bar&&icon) bar.registerAction({id:'pagesathi-assistant',priority:12,useProps:()=>({title:'PageSathi AI',icon,onClick:()=>dialog&&!dialog.hidden?hide():open()})});
})();
