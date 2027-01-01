/** Single-panel template source editor. Uses the active document and its existing CSS compiler. */
(() => {
    'use strict';
    const menu = window.pagesathiV2?.editorAppBar?.utilitiesMenu;
    const React = window.React;
    if (!menu || !React) return;
    const storageKey = 'pagesathi.codeView.v1';
    let saved = {};
    try { saved = JSON.parse(sessionStorage.getItem(storageKey) || '{}') || {}; } catch (_) { /* Storage is optional. */ }
    const state = {
        open: false, tab: saved.tab === 'css' ? 'css' : 'html',
        follow: saved.follow !== false, wrap: saved.wrap !== false,
        width: Math.max(340, Math.min(800, Number(saved.width) || 510)), expanded: false
    };
    // A canvas edit needs a source session, but only the toolbar opens its pane.
    const codeVisible = () => state.open && !state.sidebarOnly && !canvasPreview;
    const listeners = new Set();
    let panel, ui = {}, timer, observer, frameDocument, lastRequest = '', requestVersion = 0;
    let currentId = 0, html = '', rawHTML = '', css = '', lastRendered = '', poll, opener, bound = false;
    let htmlRanges = new Map(), cssRanges = [], cssFocusLine = 0, selectionIds = [], focusId = '', lastFollowKey = '';
    let displayedContext = '';
    const scrollPositions = new Map();
    const persist = () => { try { sessionStorage.setItem(storageKey, JSON.stringify({ ...state, open: false, expanded: false })); } catch (_) {} };
    const subscribe = listener => { listeners.add(listener); return () => listeners.delete(listener); };
    let canvasPreview=false;
    // On return to desktop, lay out the iframe once instead of crossing every breakpoint.
    let desktopReveal;
    function stopReveal(){
        desktopReveal?.cancel();
        desktopReveal=null;
    }
    window.addEventListener('pagesathi/device-mode/change',event=>{
        stopReveal();
        if(!canvasPreview || event.detail?.activeMode!=='desktop' ||
            window.matchMedia('(prefers-reduced-motion: reduce)').matches)return;
        const wrapper=document.getElementById('pagesathi-preview-responsive-wrapper');
        if(!wrapper?.getAnimations || !wrapper.animate || wrapper.classList.contains('ui-resizable-resizing'))return;
        const before=wrapper.getBoundingClientRect();
        const properties=['width','min-width','height','max-height','margin-top','margin-bottom','transform'];
        for(const transition of wrapper.getAnimations()){
            if(properties.includes(transition.transitionProperty))transition.finish();
        }
        const after=wrapper.getBoundingClientRect();
        if(!before.width || after.width<=before.width+1)return;
        const inset=Math.max(0,(after.width-before.width)/2);
        const top=Math.max(0,before.top-after.top);
        const bottom=Math.max(0,after.bottom-before.bottom);
        desktopReveal=wrapper.animate([
            {clipPath:'inset('+top+'px '+inset+'px '+bottom+'px)',opacity:0.65},
            {clipPath:'inset(0px 0px 0px)',opacity:1}
        ],{duration:380,easing:'cubic-bezier(.25,.65,.25,1)'});
    });
    window.addEventListener('pagesathi/edit-mode/change',stopReveal);


    function previewIcon(){
        const h=React.createElement;
        return h('span',{className:'ps-code-toolbar-label'},
            h('svg',{viewBox:'0 0 24 24',width:19,height:19,fill:'none',stroke:'currentColor',strokeWidth:1.8,'aria-hidden':true},
                h('path',{d:'M2 12Q12 -4 22 12Q12 28 2 12ZM15 12a3 3 0 1 1-6 0a3 3 0 1 1 6 0'})),
            canvasPreview?'Edit':'Preview');
    }
    function toggleCanvas(){
        const editor=window.pagesathi;
        if(!editor?.changeEditMode)return;
        const mode=editor.channels?.dataEditMode?.request('activeMode');
        if(mode&&mode!=='edit'&&mode!=='preview')return;
        editor.changeEditMode(canvasPreview?'edit':'preview');
    }
    function exitOnEscape(e){
        if(canvasPreview&&e.key==='Escape'&&!e.defaultPrevented&&!e.isComposing)toggleCanvas();
    }
    function bindCanvasEscape(){
        const doc=document.querySelector('#pagesathi-preview-iframe')?.contentDocument;
        doc?.addEventListener('keydown',exitOnEscape);
    }
    window.addEventListener('keydown',exitOnEscape);
    document.addEventListener('load',e=>{
        if(canvasPreview&&e.target.id==='pagesathi-preview-iframe')bindCanvasEscape();
    },true);
    window.addEventListener('pagesathi/edit-mode/change',e=>{
        const next=e.detail?.activeMode==='preview';
        if(next===canvasPreview)return;
        canvasPreview=next;
        document.body.classList.toggle('ps-canvas-preview',next);
        document.body.classList.toggle('ps-code-open',codeVisible());
        if(panel)panel.hidden=!codeVisible();
        if(next)bindCanvasEscape();
        surface?.port.postMessage({previewMode:next||!!session?.interact});
        listeners.forEach(listener=>listener());
        requestAnimationFrame(()=>{fitSurface();if(codeVisible())cm?.refresh();});
    });
    menu.registerToggleAction({
        id:'pagesathi-canvas-preview', priority:4,
        useProps:()=>{
            const selected=React.useSyncExternalStore(subscribe,()=>canvasPreview);
            return {icon:previewIcon,title:selected?'Back to editing':'Canvas Preview',selected,
                onClick:toggleCanvas,'aria-pressed':selected};
        }
    });

    function codeIcon() {
        return React.createElement('span', { className: 'ps-code-toolbar-label' },
            React.createElement('svg', { viewBox: '0 0 24 24', fill: 'none', 'aria-hidden': true },
                React.createElement('path', { d: 'm8 6-6 6 6 6M16 6l6 6-6 6M14 3l-4 18', stroke: 'currentColor', strokeWidth: 1.7, strokeLinecap: 'round', strokeLinejoin: 'round' })),
            React.createElement('span', null, 'Code'));
    }
    menu.registerToggleAction({
        id: 'pagesathi-code-view', priority: 12,
        useProps: () => ({ icon: codeIcon, title: 'Code View',
            selected: React.useSyncExternalStore(subscribe, codeVisible),
            onClick: event => { if(canvasPreview){toggleCanvas();if(codeVisible())return;} opener = event?.currentTarget || document.activeElement; setOpen(!codeVisible()); },
            'aria-controls': 'ps-code-view', 'aria-expanded': codeVisible()
        })
    });

    function button(label, text, action, className = '') {
        const el = document.createElement('button');
        el.type = 'button'; el.className = className; el.title = label; el.setAttribute('aria-label', label); el.textContent = text;
        el.addEventListener('click', action); return el;
    }


    const config=window.psSourceConfig;
    const modes={html:'htmlmixed',css:'css',js:'javascript'};
    let session, cm;
    function values(s){
        return Object.fromEntries(Object.keys(modes).map(k=>[k,s.docs[k].getValue()]));
    }
    function dirty(s){
        if(s?.timeline)return Object.keys(s.docs).some(k=>s.docs[k].getValue()!==s.saved[k]);
        return !!s?.docs && Object.keys(modes).some(k=>!s.docs[k].isClean(s.clean[k]));
    }
    function markSaved(s){
        if(s.timeline){s.saved=values(s);s.timeline.origin=null;}
        s.clean=Object.fromEntries(Object.keys(modes).map(k=>[k,s.docs[k].changeGeneration(true)]));
    }

    // A separate origin inside the current device viewport keeps draft code out of wp-admin.
    let surface, paintTimer;
    function fitSurface(){
        if(!surface)return;
        const host=document.querySelector('#pagesathi-preview-iframe');
        if(!host)return;
        if(!state.open||canvasPreview){
            const style=surface.frame.style;
            if(style.width!=='100%')style.setProperty('width','100%','important');
            if(style.height!=='100%')style.setProperty('height','100%','important');
            return;
        }
        const rect=host.getBoundingClientRect();
        if(!rect.width||!rect.height)return;
        const available=codeVisible()&&panel?panel.getBoundingClientRect().left-rect.left:rect.width;
        const limit=session?.viewport==='767'?390:session?.viewport==='1024'?820:Infinity;
        const width=Math.min(limit,rect.width,available>0?available:rect.width);
        const height=Math.min(rect.height,window.innerHeight-rect.top);
        const style=surface.frame.style;
        style.setProperty('width',Math.max(1,Math.floor(width*host.clientWidth/rect.width))+'px','important');
        style.setProperty('height',Math.max(1,Math.floor(height*host.clientHeight/rect.height))+'px','important');
    }
    function clearSurface(){
        clearTimeout(paintTimer);paintTimer=0;
        if(!surface)return;
        dragLayer?.finish?.();
        stopSlots(surface);surface.port.close();
        surface.mask.remove();
        surface.frame.remove();
        surface=null;
    }

    let inspector, pendingPick, writingControl=false;
    function dismissControls(){
        if(inspector&&session&&(session.forced||session.viewport&&session.viewport!=='all')){
            session.forced='';session.viewport='all';
            if(typeof fitSurface==='function'){fitSurface();queuePreview(session);}
        }
        const old=inspector;inspector=null;pendingPick=null;old?.release?.();old?.remove();
    }
    function alignControls(){
        if(!inspector||inspector.release)return;
        const canvas=document.querySelector('#pagesathi-preview-iframe')?.getBoundingClientRect();
        inspector.style.top=(parseFloat(panel.style.top)||canvas?.top||0)+'px';
        inspector.style.width=Math.min(350,Math.max(250,canvas?.left||300))+'px';
    }
    function onPick(info){
        if(canvasPreview||!Number.isInteger(info.index)||info.index<0||session?.busy)return;
        if(state.open&&ui.layers)ui.layers.value=String(info.index);
        const pick={id:surface.id,html:surface.html,index:info.index,layout:info.layout||{},styles:info.styles||{},menu:info.menu};
        if(!state.open){pendingPick=pick;setOpen(true,true);return;}
        if(session?.docs)inspect(pick);else pendingPick=pick;
    }
    function escapeField(value){
        return value.replaceAll('&','&amp;').replaceAll('<','&lt;').replaceAll('>','&gt;').replaceAll('"','&quot;');
    }
    function controlRule(css,selector,device,key,value){
        const marker='/* PageSathi '+selector+' '+device+' */';
        const end='/* end PageSathi */';
        const start=css.indexOf(marker),stop=css.indexOf(end,start);
        const has=start>=0&&stop>start;
        const fields=new Map();
        if(has){
            const owned=css.slice(start+marker.length,stop);
            for(const m of owned.matchAll(/^\s*([a-z-]+): ([^;{}]+?) !important;/gm))fields.set(m[1],m[2]);
        }
        if(value)fields.set(key,value);else fields.delete(key);
        const rules=[...fields].map(([name,v])=>'  '+name+': '+v+' !important;').join('\n');
        let block=selector+' {\n'+rules+'\n}';
        if(device!=='all')block='@media (max-width: '+device+'px) {\n'+block+'\n}';
        block=fields.size?marker+'\n'+block+'\n'+end:'';
        if(has)return css.slice(0,start)+block+css.slice(stop+end.length);
        if(!block)return css;
        const later=device==='all'?['1024','767']:device==='1024'?['767']:[];
        const at=later.reduce((n,d)=>{
            const pos=css.indexOf('/* PageSathi '+selector+' '+d+' */');
            return pos<0?n:Math.min(n,pos);
        },css.length);
        return at<css.length?css.slice(0,at)+block+'\n'+css.slice(at):css+'\n'+block;
    }

    function kindOf(node,layout={}){
        const tag=node.localName;
        const role=(node.getAttribute('role')||'').trim().toLowerCase().split(/\s/)[0];
        const roles={navigation:'Navigation Menu',banner:'Header',contentinfo:'Footer',main:'Main Container',complementary:'Sidebar',article:'Article',list:'List',listitem:'List Item',form:'Form',search:'Search',searchbox:'Search Field',textbox:'Input Field',combobox:'Dropdown',checkbox:'Checkbox',radio:'Radio Button',switch:'Switch',slider:'Range Slider',progressbar:'Progress Bar',dialog:'Popup',alertdialog:'Popup',table:'Table',tablist:'Tabs',tab:'Tab',menu:'Menu',menuitem:'Menu Item',heading:'Heading',button:'Button',link:'Link',img:'Image',alert:'Alert',toolbar:'Toolbar'};
        if(Object.hasOwn(roles,role))return roles[role];
        if(/^h[1-6]$/.test(tag))return 'Heading';
        if(tag==='input'){
            const types={range:'Range Slider',checkbox:'Checkbox',radio:'Radio Button',submit:'Button',button:'Button',reset:'Button',search:'Search Field',email:'Email Field',number:'Number Field',password:'Password Field',file:'File Upload',date:'Date Field',tel:'Phone Field',color:'Color Picker'};
            return Object.hasOwn(types,node.type)?types[node.type]:'Input Field';
        }
        const tags={header:'Header',footer:'Footer',nav:'Navigation Menu',main:'Main Container',article:'Article',aside:'Sidebar',ul:'List',ol:'Numbered List',li:'List Item',dl:'Description List',dt:'Term',dd:'Description',form:'Form',label:'Label',fieldset:'Field Group',legend:'Legend',textarea:'Textarea',select:'Dropdown',option:'Option',video:'Video Player',audio:'Audio Player',iframe:'Embed',table:'Table',caption:'Caption',thead:'Table Head',tbody:'Table Body',tfoot:'Table Footer',tr:'Table Row',td:'Table Cell',th:'Table Heading',blockquote:'Quote',q:'Quote',hr:'Divider',details:'Accordion',summary:'Accordion Title',figure:'Media',figcaption:'Caption',picture:'Picture',progress:'Progress Bar',meter:'Meter',strong:'Rich Text',em:'Rich Text',b:'Rich Text',mark:'Rich Text',code:'Code Block',pre:'Code Block',dialog:'Popup',img:'Image',svg:'Icon',button:'Button',p:'Text Editor',address:'Address',time:'Time'};
        if(Object.hasOwn(tags,tag))return tags[tag];
        const names=(node.id+' '+(node.getAttribute('class')||'')).toLowerCase().split(/[^a-z0-9]+/);
        const has=(...keys)=>keys.some(k=>names.includes(k));
        if(tag==='a'){
            if(node.querySelector('img'))return 'Image Link';
            if(!node.textContent.trim()&&node.querySelector('i.fa,svg'))return 'Icon Link';
            if(has('btn','button','cta')||layout.button)return 'Button';
            return node.closest('nav,[role="navigation"]')?'Menu Link':'Link';
        }
        if(tag==='i')return has('icon','fa','fas','fab')||!node.textContent.trim()?'Icon':'Rich Text';
        if(has('icon')&&!node.textContent.trim())return 'Icon';
        if(tag==='span')return 'Text Editor';
        if(has('header','masthead'))return 'Header';
        if(has('footer'))return 'Footer';
        if(has('sidebar'))return 'Sidebar';
        if(has('navbar','nav','menu')&&node.querySelector('a'))return 'Navigation Menu';
        if(has('popup','modal'))return 'Popup';
        if(has('carousel','swiper','slider')&&node.children.length)return 'Carousel';
        if(has('accordion')&&node.children.length)return 'Accordion';
        if(has('card')&&node.querySelector('img,h1,h2,h3,h4,h5,h6,p'))return 'Card';
        if(layout.fixed&&node.querySelector('button,a'))return 'Floating Controls';
        if(layout.grid)return 'Grid Container';
        if(layout.flex)return 'Flex Container';
        if(['div','section','search'].includes(tag))return 'Container';
        return 'Custom HTML';
    }
    const wanted=/^#ps-widget-([a-f0-9]{7})$/.exec(location.hash)?.[1];
    if(wanted){
        let tries=0;
        const timer=window.setInterval(()=>{
            if(++tries>120)clearInterval(timer);
            const find=item=>item?.id===wanted?item:Array.from(item?.children||[]).map(find).find(Boolean);
            const item=find(window.pagesathi?.documents?.getCurrent()?.container);
            if(!item?.view||!window.$e?.run)return;
            clearInterval(timer);
            window.$e.run('document/elements/select',{container:item,append:false});
            item.view.el?.scrollIntoView({block:'center'});
        },300);
    }
    // A single history spans all three documents, including edits that create a CSS target.
    function remember(s,origin){
        if(!s.timeline||s.replaying)return;
        const after=values(s),t=s.timeline,now=Date.now();
        if(Object.keys(after).every(k=>after[k]===t.current[k]))return;
        if(!origin||origin!==t.origin||now-t.time>700||!t.back.length)t.back.push(t.current);
        t.current=after;t.time=now;t.origin=origin;t.forward=[];
        if(t.back.length>40)t.back.shift();
    }
    function replay(redo){
        if(session?.live)return liveHistory(redo);
        const s=session,t=s?.timeline;
        if(!t||s.busy||s.loading||s.visual)return;
        const next=(redo?t.forward:t.back).pop();
        if(!next)return;
        (redo?t.back:t.forward).push(t.current);
        t.current=next;t.origin=null;s.interact=false;
        dismissControls();
        s.replaying=true;
        try{
            for(const [key,v] of Object.entries(next)){
                const doc=s.docs[key];
                if(doc.getValue()!==v){doc.setValue(v);doc.clearHistory();}
            }
        }finally{s.replaying=false;}
        if(dirty(s)||s.sending)sourceModified();
        showSource(true);queuePreview(s);
    }
    function sourceTree(html){
        const tpl=document.createElement('template'),tokens=htmlTokens(html);
        tpl.innerHTML=tokens.map((t,i)=>t.tag&&!t.closing?t.text.replace(/^<[\w:.-]+/,name=>name+' data-ps-offset="'+i+'"'):t.text).join('');
        const root=tpl.content,nodes=Array.from(root.querySelectorAll('*'));
        return {root,nodes,tokens};
    }
    function spanOf(tokens,node){
        const start=Number(node?.dataset.psOffset);
        const stack=[];
        if(!node||!tokens[start]||tokens[start].tag!==node.localName||node.namespaceURI!=='http://www.w3.org/1999/xhtml')throw Error('Select the containing HTML element.');
        for(let i=start;i<tokens.length;i++){
            const t=tokens[i];
            if(!t.tag)continue;
            if(t.unbalanced)break;
            if(t.closing){
                if(stack.pop()!==t.tag)break;
            }else if(!t.contained&&!/^(area|base|br|col|embed|hr|img|input|link|meta|param|source|track|wbr)$/.test(t.tag))stack.push(t.tag);
            if(!stack.length)return [start,i+1];
        }
        throw Error('This section needs explicit matching HTML tags before moving it.');
    }
    function cloneSource(fragment,css){
        const tpl=document.createElement('template');
        tpl.innerHTML=fragment;
        const ids=new Map(), styles=new Map();
        const uid=()=>Array.from(crypto.getRandomValues(new Uint8Array(8)),x=>x.toString(16).padStart(2,'0')).join('');
        for(const n of tpl.content.querySelectorAll('[id],[data-ps-style]')){
            if(n.id)ids.set(n.id,'copy-'+uid());
            if(n.dataset.psStyle)styles.set(n.dataset.psStyle,'ps'+uid());
        }
        const tokens=htmlTokens(fragment);
        for(const t of tokens){
            if(!t.opening||t.closing)continue;
            const opening=t.opening.replace(/(\s+)([^\s"'<>\/=]+)(\s*=\s*)(?:"([^"]*)"|'([^']*)'|([^\s>]+))/g,(all,space,key,eq,a,b,c)=>{
                const value=a??b??c,k=key.toLowerCase();
                let next=value;
                if(k==='id')next=ids.get(value)||value;
                if(k==='data-ps-style')next=styles.get(value)||value;
                if(/^(for|list|form|headers|aria-labelledby|aria-describedby|aria-controls|aria-owns|aria-activedescendant)$/.test(k))next=value.replace(/\S+/g,id=>ids.get(id)||id);
                if(/^(href|xlink:href|data-target|data-bs-target)$/.test(k)&&value.startsWith('#')&&ids.has(value.slice(1)))next='#'+ids.get(value.slice(1));
                if(/^(fill|stroke|filter|clip-path|mask|style)$/.test(k))next=value.replace(/url\(#([^)]+)\)/g,(m,id)=>ids.has(id)?'url(#'+ids.get(id)+')':m);
                return next===value?all:space+key+eq+'"'+next.replaceAll('"','&quot;')+'"';
            });
            t.text=opening+t.text.slice(t.opening.length);
        }
        let extra='';
        for(const m of css.matchAll(/\/\* PageSathi \[data-ps-style="(ps[a-f0-9]{16})"\][\s\S]*?\/\* end PageSathi \*\//g)){
            if(styles.has(m[1]))extra+='\n'+m[0].replaceAll(m[1],styles.get(m[1]));
        }
        return {html:tokens.map(t=>t.text).join(''),extra};
    }
    // Only the editor creates markup. Never import dropped HTML, URLs or files.
    const sourceWidgets=new Map([
        ['heading','<h2>Heading</h2>'],['text-editor','<p>Add your text here.</p>'],
        ['text','<p>Add your text here.</p>'],['paragraph','<p>Add your text here.</p>'],
        ['button','<a class="ps-button" href="#" style="display:inline-block;padding:12px 24px;border-radius:6px;background:#214cb8;color:#fff;text-decoration:none">Click here</a>'],
        ['image','<img src="data:image/svg+xml,%3Csvg xmlns=%22http://www.w3.org/2000/svg%22 viewBox=%220 0 320 180%22%3E%3Crect width=%22320%22 height=%22180%22 fill=%22%23e8eff8%22/%3E%3Cpath fill=%22%2394a7c0%22 d=%22M40 145l75-82 43 46 32-31 90 67Z%22/%3E%3Ccircle cx=%22220%22 cy=%2248%22 r=%2217%22 fill=%22%2394a7c0%22/%3E%3C/svg%3E" alt="" style="max-width:100%;width:320px;height:auto">'],
        ['divider','<hr>'],['spacer','<div aria-hidden="true" style="height:40px"></div>'],
        ['container','<div style="display:flex;flex-direction:column;gap:12px;min-height:80px;padding:16px"></div>'],
        ['grid','<div style="display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:12px;min-height:80px;padding:16px"></div>']
    ]);
    // Keep complex widgets in the current document so their normal editor, assets,
    // form handlers and dynamic tags use a real, stable PageSathi element ID.
    const slotPattern=/<div data-ps-native-slot="([a-f0-9]{7,12})"><\/div>/g;
    const slotMarkup=id=>'<div data-ps-native-slot="'+id+'"></div>';
    const slotRoot=id=>Array.from(window.pagesathi?.documents?.getCurrent()?.container?.children||[])
        .find(item=>item.id===id&&item.settings?.get('css_classes')==='ps-code-slot');
    function selectSlot(id){
        const slot=slotRoot(id),widget=slot?.children?.[0];
        if(!widget?.view)return message('Widget missing. Undo its removal in History or remove this slot.');
        window.$e.run('document/elements/select',{container:widget,append:false});
    }
    function syncSlotPreview(cur){
        if(cur!==surface||cur.id!==window.pagesathi?.documents?.getCurrent()?.id)return;
        const output={};
        for(const [,id] of cur.html.matchAll(slotPattern)){
            const el=slotRoot(id)?.children?.[0]?.view?.el;
            if(!el||output[id])continue;
            const prior=cur.slotCache?.get(id);
            if(prior?.el===el&&!prior.dirty){output[id]=prior.html;continue;}
            prior?.watch.disconnect();
            const clone=el.cloneNode(true);
            clone.querySelectorAll('.ui-resizable-handle,.pagesathi-editor-widget-settings,.pagesathi-editor-element-overlay,.pagesathi-element-overlay,.pagesathi-editor-element-settings,.pagesathi-overlay,script,style,link,meta,object,iframe,embed,template,input[type=hidden],input[type=password]').forEach(n=>n.remove());
            for(const n of [clone,...clone.querySelectorAll('*')]){
                for(const attr of n.getAttributeNames())if(!['class','style','alt','width','height','type','placeholder','role','viewBox','viewbox','d','fill','stroke','points','cx','cy','r','x','y'].includes(attr)){
                    if(attr==='src'&&n.localName==='img'&&n.src.startsWith(location.origin+'/')&&!n.src.includes('?'))continue;
                    n.removeAttribute(attr);
                }
                n.classList.remove('pagesathi-element-edit-mode','pagesathi-element-editable','pagesathi-element--editable');
            }
            // The isolated preview has no widget stylesheet to size font icons.
            for(const svg of clone.querySelectorAll('svg.e-font-icon-svg,.pagesathi-price-table__features-list svg,.pagesathi-icon svg')){
                for(const dim of ['width','height']){
                    if(!svg.hasAttribute(dim)&&!svg.style[dim])svg.style[dim]='1em';
                }
            }
            const kind=slotRoot(id)?.children?.[0]?.model?.get?.('widgetType');
            if((kind==='woocommerce-products'||clone.classList.contains('pagesathi-widget-woocommerce-products'))&&
                !clone.textContent.trim()&&!clone.querySelector('.product, .wc-block-product, .wc-block-grid__product, .products > li, img')){
                const hint=document.createElement('div');
                hint.style.cssText='padding:12px 16px;background:#eef5ff;color:#17355c;font:500 14px/1.5 system-ui;border-radius:6px';
                hint.textContent='No products to preview. Click to edit Products, or check catalog visibility in WooCommerce.';
                output[id]=hint.outerHTML;
            }else output[id]=clone.outerHTML;
            if(cur.slotCache){
                const record={html:output[id],el,dirty:false};
                record.watch=new MutationObserver(()=>{record.dirty=true;});
                record.watch.observe(el,{subtree:true,childList:true,characterData:true,attributes:true});
                cur.slotCache.set(id,record);
            }
        }
        const key=JSON.stringify(output);
        if(key!==cur.slotKey){cur.slotKey=key;cur.port.postMessage({slotPreview:output});}
    }
    async function addNative(s,job){
        if(!job.native)return insertWidget(s,job);
        const doc=window.pagesathi.documents.getCurrent();
        if(doc?.id!==job.id||s!==session||s.nativeBusy||!window.pagesathi.userCan('design'))throw Error('Select the current document first.');
        // Validate placement before creating any document elements.
        const simulate=insertWidget(s,job,'0000000');
        const create=(container,model)=>window.$e.run('document/elements/create',{container,model,options:{edit:false}});
        let slot,log;
        s.nativeBusy=true;
        try{
            log=window.$e.internal('document/history/start-log',{type:'add',title:'Insert widget in code'});
            slot=await create(doc.container,{elType:'container',settings:{css_classes:'ps-code-slot',content_width:'full'}});
            if(!slot?.id||!/^[a-f0-9]{7,12}$/.test(slot.id))throw Error('Unable to create the widget container.');
            const child=await create(slot,job.native);
            if(!child?.id||!slotRoot(slot.id)||s!==session||s.docs.html.getValue()!==job.html||s.busy)
                throw Error('Widget unavailable or the source changed. Drop again.');
            commitInsert(s,simulate.html.replace(slotMarkup('0000000'),slotMarkup(slot.id)),simulate.index);
        }catch(e){
            if(slot?.view)await window.$e.run('document/elements/delete',{container:slot});
            throw e;
        }finally{
            if(log)window.$e.internal('document/history/end-log',{id:log});
            s.nativeBusy=false;
        }
    }
    function dropInto(s,job){
        addNative(s,job).catch(error=>message(error.message));
    }
    let pendingDrop,dragLayer;
    function insertWidget(s,job,slotId){
        if(!s?.docs||s.nativeBusy||s!==session||snapshot()?.doc.id!==job.id||s.id!==job.id||s.busy||s.loading||s.visual||s.live||s.interact||job.html!==s.docs.html.getValue())
            throw Error('The draft has changed. Drop again in the current preview.');
        const markup=slotId?slotMarkup(slotId):sourceWidgets.get(job.kind);
        if(!markup)throw Error('This widget requires the visual canvas.');
        const {nodes,tokens,root}=sourceTree(job.html),dest=nodes[job.index];
        let at=tokens.length,parent=root;
        if(job.index!==-1){
            const [a,b]=spanOf(tokens,dest);
            parent=job.where==='inside'?dest:dest.parentNode;
            if(parent?.closest?.('[data-ps-native-slot]'))throw Error('Drop before or after the native widget.');
            if(parent!==root&&(!parent.matches('div,section,header,footer,main,article,aside,nav,li,td,th,figure,blockquote')||parent.closest('a,button,svg,template,form,select,script,style,[contenteditable]')))
                throw Error('Choose another container or drop on empty canvas.');
            at=job.where==='inside'?b-1:job.where==='before'?a:b;
        }
        tokens.splice(at,0,{text:markup});
        const html=tokens.map(t=>t.text).join(''),check=sourceTree(html);
        const index=check.nodes.findIndex(n=>n.dataset.psOffset===String(at)),created=check.nodes[index];
        if(!created||check.nodes.length!==nodes.length+1||
            (parent===root?created.parentNode!==check.root:created.parentElement?.dataset.psOffset!==parent.dataset.psOffset))
            throw Error('This location would change the surrounding HTML.');
        if(slotId){
            if(job.html.includes(markup))throw Error('Reserved widget slot already in use.');
            return {html,index};
        }
        commitInsert(s,html,index);
    }
    function commitInsert(s,html,index){
        if(state.tab!=='html'){state.tab='html';syncControls();showSource();}
        s.dropSelection={html,index};
        s.docs.html.setValue(html);
    }
    function receiveDrop(current,position){
        const job=current.drop;current.drop=null;
        if(!job||job.html!==current.html||current!==surface)return;
        job.index=position.index;job.where=position.where;
        if(!state.open){pendingDrop=job;setOpen(true,true);return;}
        dropInto(session,job);
    }
    function sourceChoice(item){
        const elType=item.model.get('elType'),widgetType=item.model.get('widgetType');
        const key=(widgetType||elType||'').replace(/^(ps-|e-)/,'');
        const kind=['div-block','flexbox','div'].includes(key)?'container':key;
        const native=sourceWidgets.has(kind)?null:elType==='widget'&&widgetType?{elType,widgetType}:
            typeof elType==='string'&&/^(ps|e)-[a-z0-9-]+$/.test(elType)?{elType}:null;
        return {kind,native};
    }
    // A click normally targets the hidden visual document. Route it through the
    // same insertion checks as a drop while the code surface owns the canvas.
    // Capture the release across the nested preview frames. A fast gesture
    // may reach the iframe before Chrome delivers the first HTML dragover.
    const tileViews=new WeakMap();
    function trackCodeTile(e){
        if(!e.isTrusted||!e.isPrimary||e.button!==0||e.pointerType!=='mouse'||!surface?.frame.isConnected||
            session?.interact||dragLayer||!window.pagesathi?.userCan?.('design'))return;
        const tile=e.composedPath().find(n=>tileViews.has(n)),item=tileViews.get(tile);
        if(!item?.isEditable?.()||!tile.closest('#pagesathi-panel')||e.target.closest('input,button:not(.pagesathi-element):not([draggable]),a,textarea,select'))return;
        const current=surface,id=e.pointerId,target=e.target;
        if(!target.setPointerCapture)return;
        try{target.setPointerCapture(id);}catch{return;}
        const abort=new AbortController(),opts={capture:true,signal:abort.signal};
        let layer,moved=false;
        function finish(){
            abort.abort();
            layer?.finish();
            if(target.hasPointerCapture(id))target.releasePointerCapture(id);
        }
        function move(ev){
            if(ev.pointerId!==id)return;
            if(current!==surface||!current.frame.isConnected||session?.interact){finish();return;}
            if(!moved&&Math.hypot(ev.clientX-e.clientX,ev.clientY-e.clientY)>=5){
                moved=true;
                layer=startSourceDrag(e,item);
                // Suppress only the synthetic click following this drag.
                const block=click=>{
                    if(click.detail&&tile.contains(click.target)){click.stopImmediatePropagation();click.preventDefault();}
                };
                document.addEventListener('click',block,true);
                const clear=()=>document.removeEventListener('click',block,true);
                document.addEventListener('pointerdown',clear,{capture:true,once:true});
                abort.signal.addEventListener('abort',()=>setTimeout(clear,250),{once:true});
            }
            if(layer&&layer===dragLayer){
                const r=layer.getBoundingClientRect(),x=ev.clientX,y=ev.clientY;
                if(x>=r.left&&x<r.right&&y>=r.top&&y<r.bottom&&document.elementFromPoint(x,y)===layer)
                    layer.place(ev.type==='pointerup'?'drop':'dragover',x,y);
                else current.port.postMessage({panelDrag:'end'});
            }
            if(ev.type==='pointerup')finish();
        }
        document.addEventListener('dragstart',ev=>{
            if(tile.contains(ev.target)){ev.preventDefault();ev.stopImmediatePropagation();}
        },opts);
        document.addEventListener('pointermove',move,opts);
        document.addEventListener('pointerup',move,opts);
        document.addEventListener('pointercancel',ev=>{if(ev.pointerId===id)finish();},opts);
        target.addEventListener('lostpointercapture',finish,opts);
        window.addEventListener('blur',finish,opts);
        document.addEventListener('keydown',ev=>{if(ev.key==='Escape')finish();},opts);
    }
    document.addEventListener('pointerdown',trackCodeTile,true);
    const hookedPanels=new WeakSet();
    function bindCodeTiles(){
        const hooks=window.pagesathi?.hooks;
        if(!hooks?.addFilter||hookedPanels.has(hooks))return;
        hookedPanels.add(hooks);
        hooks.addFilter('panel/element/behaviors',(behaviors,item)=>{
            if(!item?.addToPage||item.psCodeBound)return behaviors;
            const original=item.addToPage;
            item.psCodeBound=true;
            const remember=()=>{if(item.el)tileViews.set(item.el,item);};
            remember();
            item.on?.('render',remember);
            item.addToPage=function(...args){
                const current=surface;
                if(!current?.frame.isConnected||!this.isEditable?.()||!window.pagesathi.userCan('design'))
                    return original.apply(this,args);
                if(session?.interact||dragLayer||current.drop||pendingDrop)return;
                const choice=sourceChoice(this);
                if(!choice.native&&!sourceWidgets.has(choice.kind))return message('This widget needs the visual canvas.');
                current.drop={id:current.id,html:current.html,...choice};
                receiveDrop(current,{index:-1,where:'append'});
            };
            return behaviors;
        });
    }
    bindCodeTiles();
    window.jQuery?.(window).on('pagesathi:loaded pagesathi:init-components',bindCodeTiles);
    function startSourceDrag(event,pointerItem){
        const current=surface,ed=window.pagesathi;
        if(!current?.frame.isConnected||!event.isTrusted||!event.target.closest?.('#pagesathi-panel')||!ed?.userCan?.('design'))return;
        const item=pointerItem||ed.channels.panelElements.request('element:selected');
        if(!item?.model||!item.el?.contains(event.target)||!item.isEditable?.())return;
        const {kind,native}=sourceChoice(item);
        const host=document.querySelector('#pagesathi-preview-iframe');
        const rect=host.getBoundingClientRect(),inner=current.frame.getBoundingClientRect();
        const sx=rect.width/host.clientWidth,sy=rect.height/host.clientHeight;
        const left=rect.left+inner.left*sx,top=rect.top+inner.top*sy;
        const layer=document.createElement('div');
        dragLayer?.finish?.();dragLayer=layer;
        layer.style.cssText='position:fixed;z-index:2147483646;outline:2px dashed #2463eb;outline-offset:-3px;left:'+left+'px;top:'+top+'px;width:'+inner.width*sx+'px;height:'+inner.height*sy+'px';
        const allowed=(sourceWidgets.has(kind)||native)&&!session?.interact;
        const msg=document.createElement('span');
        msg.style.cssText='position:absolute;top:8px;left:8px;background:#152a43;color:white;padding:8px 12px;border-radius:6px;pointer-events:none;font:13px system-ui';
        msg.textContent=allowed?'Drop '+item.model.get('title')+' into the layout':session?.interact?'Exit Test interactions first':'This widget needs the visual canvas';
        layer.append(msg);document.body.append(layer);
        const done=()=>{
            layer.remove();if(dragLayer===layer)dragLayer=null;
            document.removeEventListener('dragend',done,true);
            current.port.postMessage({panelDrag:'end'});
        };
        layer.finish=done;
        document.addEventListener('dragend',done,true);
        const handle=e=>{
            e.preventDefault();e.stopPropagation();
            if(!allowed||surface!==current){e.dataTransfer.dropEffect='none';return;}
            e.dataTransfer.dropEffect='copy';
            layer.place(e.type,e.clientX,e.clientY);
        };
        layer.place=(type,x,y)=>{
            if(!allowed||surface!==current||dragLayer!==layer||session?.interact||current.drop)return;
            if(type==='drop')current.drop={id:current.id,html:current.html,kind,native};
            current.port.postMessage({panelDrag:type,x:(x-left)/sx,y:(y-top)/sy});
            if(type==='drop'&&!pointerItem)done();
        };
        layer.addEventListener('dragover',handle);
        layer.addEventListener('drop',handle);
        layer.addEventListener('dragleave',()=>current.port.postMessage({panelDrag:'end'}));
        return layer;
    }
    document.addEventListener('dragstart',startSourceDrag);
    function arrange(s,index,action,destination){
        if(s!==session||s.busy||s.loading||s.visual)return;
        const doc=s.docs.html,html=doc.getValue();
        const {nodes,tokens}=sourceTree(html),node=nodes[index];
        const [a,b]=spanOf(tokens,node);
        const raw=tokens.slice(a,b).map(t=>t.text).join('');
        const blocked='script,style,base,link,meta,template,object,embed';
        if(node.matches(blocked)||node.querySelector(blocked))throw Error('Move embedded scripts or styles to their own tab first.');
        if((action==='copy'||action==='duplicate')&&raw.includes('data-ps-native-slot='))throw Error('Duplicate linked widgets in the visual editor.');
        if(action==='copy'||action==='duplicate'){
            if(node.matches('iframe,[srcdoc]')||node.querySelector('iframe,[srcdoc]'))throw Error('Copy embeds in the HTML tab.');
            const clip={html:raw,css:s.docs.css.getValue(),tag:node.localName};
            if(action==='copy'){s.clip=clip;return;}
            destination=clip;
        }
        let at=b,insert=raw,extra='',remove=false;
        if(action==='delete'){
            if(!window.confirm('Remove this '+kindOf(node)+' from the code preview? You can undo this.'))return;
            remove=true;insert='';
        }else if(action==='duplicate'||action==='paste'){
            const clip=action==='paste'?s.clip:destination;
            if(!clip)throw Error('Copy an element first.');
            const restricted=/^(li|dt|dd|tr|thead|tbody|tfoot|th|td|option|optgroup|col|source|summary|legend|caption|figcaption)$/;
            if(node.localName!==clip.tag&&(restricted.test(node.localName)||restricted.test(clip.tag)))throw Error('Paste beside an element of the same type.');
            const copy=cloneSource(clip.html,clip.css);
            insert=copy.html;extra=copy.extra;
        }else{
            const dest=action==='up'?node.previousElementSibling:action==='down'?node.nextElementSibling:nodes[destination?.index];
            if(!dest||dest===node||node.contains(dest)||dest.matches(blocked))throw Error('Choose another drop position.');
            if(dest.parentNode!==node.parentNode&&(!dest.parentElement?.matches('div,section,main,header,footer,aside,article,nav')||node.matches('li,tr,td,th,option,summary,legend,caption,source,thead,tbody,tfoot,dt,dd,col,figcaption,form')))throw Error('Move this item within its own group.');
            at=spanOf(tokens,dest)[action==='down'||destination?.after?1:0];
            remove=true;
        }
        if(remove)for(let i=a;i<b;i++)tokens[i].text='';
        tokens.splice(at,0,{text:insert});
        const next=tokens.map(t=>t.text).join('');
        if(next===html)return;
        if(!next.trim())throw Error('Keep at least one element in the template.');
        const check=sourceTree(next);
        const count=node.querySelectorAll('*').length+1;
        const added=remove?0:sourceTree(insert).nodes.length;
        if(check.nodes.length!==nodes.length+added-(action==='delete'?count:0))throw Error('This position would change the HTML structure.');
        if(state.tab!=='html'){state.tab='html';syncControls();showSource();}
        if(extra)s.docs.css.setValue(s.docs.css.getValue()+extra);
        doc.setValue(next);
        dismissControls();
    }
    // Bridge source-backed fields into the editor's own ControlsStack. The
    // detached settings model must never enter the document's element tree.
    function attachSourcePanel(host,pages,scope,variant,first,kind){
        const ed=window.pagesathi,pane=ed?.getPanelView?.(),kit=window.PageSathiInspector;
        const Editor=pane?.getPages?.('editor')?.view,Stack=window.pagesathiModules?.editor?.views?.ControlsStack;
        const renderer=window.wp?.element?.createRoot?window.wp.element:window.ReactDOM;
        if(!Editor||!Stack||!kit||!renderer?.createRoot)return false;
        const bindings={},controls={},settings={},extras={},h=React.createElement;
        const widget=({Button:'button',Heading:'heading',Image:'image','Text Editor':'text-editor',
            'Menu Link':'button','Navigation Menu':'nav-menu',Menu:'nav-menu',Icon:'icon',
            'Icon Link':'icon','Image Link':'image',Divider:'divider','Video Player':'video',Link:'button'})[kind];
        const id='pscode'+Date.now().toString(36);
        const model=new Backbone.Model({id,elType:widget?'widget':'container',widgetType:widget,editSettings:new Backbone.Model()});
        // Reuse compatible controls without letting widget defaults or selectors rewrite the source.
        const catalog=ed.getElementControls?.(model)||{};
        const keys={'Title':'title','HTML Tag':'header_size','CSS ID':'_element_id','CSS classes':'_css_classes',
            'Text':widget==='button'?'text':'editor','Button text':'text','Accessible label':'aria_label'};
        const cssKeys={'color':widget==='heading'?'title_color':widget==='button'?'button_text_color':widget==='icon'?'primary_color':'text_color',
            'background-color':'background_color','text-align':'align','font-family':'typography_font_family',
            'font-weight':'typography_font_weight','text-transform':'typography_text_transform','font-style':'typography_font_style',
            'text-decoration-line':'typography_text_decoration','border-color':'border_color','border-style':'border_border',
            'align-items':'flex_align_items','flex-wrap':'flex_wrap','object-fit':'object-fit','position':'_position',
            'flex-direction':'flex_direction','justify-content':'flex_justify_content','z-index':'_z_index'};
        let i=0;
        for(const [tabName,page] of Object.entries(pages)){
            const tab=tabName.toLowerCase(),groups=new Map();
            if(!page.children.length&&page.textContent){
                const help=document.createElement('p');help.textContent=page.textContent;
                page.replaceChildren(help);
            }
            for(const row of [...page.children]){
                const input=row.querySelector('input,select,textarea'),label=input?.getAttribute('aria-label')||'';
                let title=tab==='content'?kind:tab==='advanced'?'Advanced':'Layout';
                if(tab==='advanced'){
                    if(/padding|margin/i.test(label))title='Spacing';
                    else if(/Position|Stack order|left|top|Right|Bottom|Display|Overflow|width|height/.test(label))title='Layout';
                    else if(/Effect|Animation|Transition/.test(label))title='Motion Effects';
                    else title='Attributes';
                }
                if(tab==='style'){
                    if(/Gradient|Background/.test(label)||row.getAttribute('aria-label')==='Background gradient')title='Background';
                    else if(/^(Text color|Icon color|Font|Weight|Align|Line height|Letter|Text |Decoration|Transform)/.test(label))title='Typography';
                    else if(/Radius|Border|Shadow/.test(label))title='Border';
                    else if(/CSS/.test(label)||row.matches('button'))title='Custom CSS';
                }
                const shared=kit.sharedGroup?.(input?.dataset.cssProperty);
                if(shared)title=shared;
                if(!groups.has(title))groups.set(title,[]);
                groups.get(title).push([row,input,label]);
            }
            const ordered=[...groups].sort(([a],[b])=>Number(b==='Background')-Number(a==='Background'));
            for(const [title,rows] of ordered){
                const section='ps_group_'+i++;
                controls[section]={name:section,type:'section',tab,label:title};
                for(const [row,input,label] of rows){
                    const property=input?.dataset.cssProperty;
                    const alpha=input?.type==='color'&&!!property;
                    const key=property?cssKeys[property]:keys[label];
                    const spec=key&&Object.hasOwn(catalog,key)?catalog[key]:null;
                    const compatible=spec&&(spec.type===input.type||spec.type==='select'&&input.type==='select-one');
                    const name=compatible&&!Object.hasOwn(controls,key)?key:'ps_source_'+i++;
                    if(!input||!['text','textarea','number','select-one','color'].includes(input.type)){
                        extras[name]=row;
                        controls[name]={name,type:'raw_html',tab,section,raw:''};continue;
                    }
                    const type=input.type==='select-one'?'select':input.type;
                    bindings[name]=input;settings[name]=input.psPaint??input.value;
                    const field=controls[name]={name,label,type,alpha,tab,section,default:'',global:{active:false},dynamic:{active:false},label_block:type==='text',placeholder:input.placeholder||''};
                    if(name===key){
                        field.type=spec.type;
                        if(typeof spec.label==='string'&&spec.label&&label!=='Title')field.label=spec.label;
                        field.label_block=spec.label_block??field.label_block;
                        field.placeholder=spec.placeholder||field.placeholder;
                    }
                    if(type==='textarea'){field.rows=3;field.label_block=true;}
                    if(type==='color')field.default=settings[name];
                    if(type==='number')field.label=label.replace(/^[a-z]/,c=>c.toUpperCase()).replaceAll('-',' ');
                    if(type==='select')field.options=Object.fromEntries([...input.options].map(o=>{
                        const text=compatible&&spec.options?.[o.value];
                        return [o.value,typeof text==='string'?text:o.text];
                    }));
                    if(type==='number')Object.assign(field,{min:-10000,max:10000,step:0.1});
                }
            }
        }
        const Settings=pagesathiModules.editor.elements.models.BaseSettings;
        const values=new Settings(settings,{controls});
        model.set('settings',values);
        const container=new pagesathiModules.editor.Container({type:'bc-container',id,model,settings:values,label:kind,view:false,parent:false,renderer:false,controls});
        const proxy={model,getEditModel:()=>model,getContainer:()=>container};
        const pageName='pagesathi-source-element';
        if(!pane.getPages(pageName)){
            const SourceEditor=Editor.extend({
                initialize(options){Stack.prototype.initialize.call(this,options);},
                onShow(){this.options.bridge.show(this);},
                onDestroy(){this.options.bridge.destroy();Stack.prototype.onDestroy.call(this);},
                onDeviceModeChange(){Stack.prototype.onDeviceModeChange.call(this);},
                activateSection:Stack.prototype.activateSection,
                isVisibleSectionControl:Stack.prototype.isVisibleSectionControl,
                onRenderCollection(){
                    Stack.prototype.onRenderCollection.call(this);
                    this.children.each(child=>{
                        const heading=child.el.querySelector('.pagesathi-panel-heading');
                        if(!heading){child.el.classList.add('ps-inspector-field');return;}
                        const open=child.$el.hasClass('e-open');
                        heading.classList.add('ps-inspector-group-header');
                        heading.setAttribute('aria-expanded',String(open));
                        const label=document.createElement('span');
                        label.className='ps-inspector-group-label-root';heading.replaceChildren(label);
                        const groupRoot=renderer.createRoot(label);
                        groupRoot.render(h(kit.GroupLabel,{title:child.model.get('label'),open}));
                        child.once('before:destroy',()=>groupRoot.unmount());
                    });
                },
                onChildviewSettingsChange(){},
                getChildView(item){
                    const bridge=this.options.bridge,key=item.get('name');
                    if(bridge.extras[key])return Marionette.ItemView.extend({template:false,onRender(){this.el.append(bridge.extras[key]);}});
                    const Base=Stack.prototype.getChildView.call(this,item);
                    if(!bridge.bindings[key])return Base;
                    return Base.extend({
                        reRoute(){},
                        addEyedropper(){},
                        onPickerClear(){
                            const original=this.model.get('default');
                            if(original)this.colorPicker.picker.setColor(original);
                        },
                        setSettingsModel(value){
                            if(!bridge.active())return;
                            const input=bridge.bindings[key];
                            if(input.type==='color'){
                                if(!value||!CSS.supports('color',value))return;
                                const ctx=document.createElement('canvas').getContext('2d');
                                ctx.fillStyle=value;value=ctx.fillStyle;
                                value=kit.canvasColor(value);
                                if(value==='transparent')value='#00000000';
                                if(!/^#[a-f0-9]{6}([a-f0-9]{2})?$/i.test(value))return;
                                if(input.dataset.cssProperty)input.psPaint=value;
                                value=value.slice(0,7);
                            }
                            input.value=value??'';input.oninput();
                            this.container.settings.set(key,input.psPaint??input.value,{silent:true});
                        }
                    });
                }
            });
            pane.addPage(pageName,{view:SourceEditor});
        }
        let root,current;
        const bridge={bindings,extras,active:()=>inspector===host&&current===pane.getCurrentPageView(),
            show(view){
                current=view;
                view.el.classList.add('ps-inspector','ps-inspector-classic','ps-source-panel');
                view.el.addEventListener('keydown',event=>{
                    if(event.target.matches('input,textarea,select'))event.stopPropagation();
                });
                const nav=view.el.querySelector('.pagesathi-panel-navigation');
                const mount=document.createElement('div');
                nav.replaceWith(mount);
                root=renderer.createRoot(mount);
                const draw=()=>root.render(h(React.Fragment,null,
                    h(kit.Navigation,{active:view.activeTab,idPrefix:'ps-source',onChange:tab=>{view.activateTab(tab);draw();}}),
                    h(kit.ContextControls,{elementId:id,device:scope.value,devices:[...scope.options].map(o=>({id:o.value,label:o.text})),state:variant.value,
                        states:[...variant.options].map(o=>({value:o.value,label:o.text})),showState:view.activeTab!=='content',
                        onDevice:v=>sync(scope,v),onState:v=>sync(variant,v||'')})
                ));
                const sync=(input,v)=>{
                    input.value=v;input.oninput();
                    for(const [name,field] of Object.entries(bindings))values.set(name,field.psPaint??field.value,{silent:true});
                    view._renderChildren();draw();
                };
                host.syncMedia=input=>{
                    if(!bridge.active())return;
                    const key=Object.keys(bindings).find(k=>bindings[k]===input);
                    if(key){values.set(key,input.value,{silent:true});view._renderChildren();}
                };
                draw();
                const tools=document.createElement('div');tools.className='ps-source-tools';
                const close=host.querySelector('header button:last-child');
                close.textContent='Back to elements';
                const actions=host.querySelector('footer');
                const toggle=button('Element actions','Actions ⋯',()=>openMenu());
                const openMenu=point=>{
                    if(actions.matches(':popover-open')){actions.hidePopover();return;}
                    const anchor=toggle.getBoundingClientRect();
                    const frame=document.querySelector('#pagesathi-preview-iframe')?.getBoundingClientRect();
                    const x=point&&frame?frame.left+frame.width*point.x:anchor.left;
                    const y=point&&frame?frame.top+frame.height*point.y:anchor.bottom+4;
                    actions.showPopover();
                    actions.style.left=Math.max(6,Math.min(x,innerWidth-actions.offsetWidth-8))+'px';
                    actions.style.top=Math.max(6,Math.min(y,innerHeight-actions.offsetHeight-8))+'px';
                    actions.querySelector('button:enabled')?.focus();
                };
                if(typeof actions.showPopover==='function'){
                    actions.setAttribute('popover','auto');
                    actions.setAttribute('aria-label','Element actions');
                    actions.className='ps-code-actions';
                    actions.firstChild.removeAttribute('style');
                    for(const child of actions.querySelectorAll('button'))child.removeAttribute('style');
                    toggle.setAttribute('aria-expanded','false');
                    actions.addEventListener('toggle',()=>toggle.setAttribute('aria-expanded',String(actions.matches(':popover-open'))));
                    actions.addEventListener('click',e=>{if(e.target.closest('button')&&actions.isConnected)actions.hidePopover();});
                    tools.append(...host.querySelectorAll('header button'),toggle,actions);
                    if(host.menu)requestAnimationFrame(()=>{if(bridge.active()&&actions.isConnected)openMenu(host.menu);});
                }else tools.append(...host.querySelectorAll('header button'),actions);
                view.el.querySelector('#pagesathi-controls').after(tools);
            },
            destroy(){
                root?.unmount();
                if(inspector===host){host.release=null;dismissControls();}
            }
        };
        host.release=()=>{if(current&&pane.getCurrentPageView()===current)window.$e.route('panel/elements/categories',{refresh:true,autoFocusSearch:false});};
        pane.setPage(pageName,host.querySelector('header b').textContent,{model,controls,tab:first,editedElementView:proxy,bridge});
        return true;
    }
    function inspect(pick){
        dismissControls();
        const s=session;
        if(!s?.docs||s.id!==pick.id||s.visual)return;
        const htmlDoc=s.docs.html, cssDoc=s.docs.css;
        if(htmlDoc.getValue()!==pick.html){message('The draft differs from the active code. Select the element again.');return;}
        const {root,tokens,nodes}=sourceTree(pick.html);
        const chosen=nodes[pick.index];
        if(!chosen?.hasAttribute('data-ps-offset'))return;
        if(chosen.dataset.psNativeSlot)return selectSlot(chosen.dataset.psNativeSlot);
        const group=chosen.closest('.floating_btn');
        const link=chosen.closest('a')||group?.querySelector('a');
        const icon=group?.querySelector('i.fa')||chosen.closest('i.fa')||link?.querySelector('i.fa');
        const label=group?.querySelector('.text_icon')||chosen;
        const box=group?.querySelector('.contact_icon')||chosen;
        const target=group||chosen;
        const host=inspector=document.createElement('aside');
        host.id='ps-element-controls';
        host.menu=pick.menu;
        host.setAttribute('aria-label','Edit code element');
        host.innerHTML='<header><b></b></header><nav></nav><main></main><footer></footer>';
        const get=k=>host.querySelector(k);
        get('header b').textContent=group?'Edit floating button':'Edit '+kindOf(chosen,pick.layout);
        const parent=chosen.parentElement?.closest('[data-ps-offset]');
        if(parent){
            const parentIndex=Array.prototype.indexOf.call(root.querySelectorAll('*'),parent);
            get('header').append(button('Edit parent '+kindOf(parent),'Parent',()=>{
                if(surface?.id===s.id&&surface.html===htmlDoc.getValue())surface.port.postMessage({selectIndex:parentIndex});
                else message('Wait for the canvas to refresh and try again.');
            }));
        }
        get('header').append(button('Close element controls','\u00d7',dismissControls));
        host.addEventListener('keydown',e=>{e.stopPropagation();if(e.key==='Escape')dismissControls();});

        const pages={};
        function tab(name){
            const page=pages[name]=document.createElement('section');
            const btn=button(name,name,()=>{
                scope.parentElement.hidden=variant.parentElement.hidden=name==='Content';
                for(const [n,el] of Object.entries(pages))el.hidden=n!==name;
                for(const b of get('nav').children)b.setAttribute('aria-pressed',String(b===btn));
            });
            get('nav').append(btn);get('main').append(page);return page;
        }
        const content=tab('Content'),style=tab('Style'),advanced=tab('Advanced');
        function field(page,name,value,type,edit){
            const tag=document.createElement('label');
            const title=document.createElement('span');title.textContent=name;
            const el=document.createElement(Array.isArray(type)?'select':type==='textarea'?'textarea':'input');
            if(Array.isArray(type))for(const [v,label] of type)el.add(new Option(label,v));
            else if(type!=='textarea')el.type=type;
            el.setAttribute('aria-label',name);el.value=value??'';
            el.oninput=()=>{
                if(s!==session||s.busy||s.loading)return;
                el.setCustomValidity('');
                s.controlOrigin=pick.index+":"+name;
                try{edit(el.value,el);}catch(e){el.setCustomValidity(e.message);el.reportValidity();}
                finally{s.controlOrigin=null;}
            };
            tag.append(title,el);page.append(tag);return el;
        }
        function change(doc,text){
            const prev=doc.getValue();
            if(text===prev)return;
            let a=0,b=0;
            while(a<prev.length&&prev[a]===text[a])a++;
            while(b<Math.min(prev.length,text.length)-a&&prev[prev.length-1-b]===text[text.length-1-b])b++;
            writingControl=true;
            try{
                const language=doc===htmlDoc?'html':'css';
                if(state.tab!==language){state.tab=language;syncControls();showSource();}
                doc.replaceRange(text.slice(a,text.length-b),doc.posFromIndex(a),doc.posFromIndex(prev.length-b),'+input');
                cm.scrollIntoView(doc.posFromIndex(a),40);
            }finally{writingControl=false;}
        }
        const tags=new Map();
        function patch(node,fn){
            const offset=Number(node.dataset.psOffset),list=htmlTokens(htmlDoc.getValue());
            if(list[offset]?.tag!==(tags.get(node)||node.localName))throw Error('Select the element again.');
            fn(list,offset);
            change(htmlDoc,list.map(t=>t.text).join(''));
        }
        function attr(node,key,v){
            patch(node,(list,i)=>{
                const text=list[i].opening,tail=list[i].text.slice(text.length);
                const quoted='"'+escapeField(v??'')+'"';
                const attrs=/\s+([^\s"'<>\/=]+)(?:\s*=\s*(?:"[^"]*"|'[^']*'|[^\s>]+))?/g;
                const found=Array.from(text.matchAll(attrs)).find(m=>m[1].toLowerCase()===key);
                if(v===null){
                    if(found)list[i].text=text.slice(0,found.index)+text.slice(found.index+found[0].length)+tail;
                    return;
                }
                const edit=' '+key+'='+quoted;
                list[i].text=(found?text.slice(0,found.index)+edit+text.slice(found.index+found[0].length):text.replace(/^<[\w:.-]+/,m=>m+edit))+tail;
            });
        }
        // Keep markup and nested icons intact. Change only the selected text runs.
        const simple=!label.matches('input,textarea,option,select,iframe,svg,audio,video,script,style,template,object,embed')&&
            (group||label.matches('p,li,summary,button,a,h1,h2,h3,h4,h5,h6,blockquote,td,th,label,figcaption,[role="button"]')||!label.children.length);
        const offsets=new Set((simple?[label,...label.querySelectorAll('span,strong,em,b,small')]:[]).map(n=>Number(n.dataset.psOffset)));
        const runs=[];
        for(const start of offsets){
            if(!tokens[start]?.tag||/^(img|input|br|hr)$/.test(tokens[start].tag))continue;
            if(/^(li|p|td|th)$/.test(tokens[start].tag)){
                const next=tokens.findIndex((t,i)=>i>start&&t.tag===tokens[start].tag);
                if(next<0||!tokens[next].closing)continue;
            }
            let depth=0;
            for(let i=start+1;i<tokens.length;i++){
                const t=tokens[i];
                if(t.closing){if(!depth)break;depth--;continue;}
                if(t.tag){if(!t.contained&&!/^(area|base|br|col|embed|hr|img|input|link|meta|param|source|track|wbr)$/.test(t.tag))depth++;continue;}
                if(!depth&&t.text.trim()&&!t.text.startsWith('<'))runs.push(i);
            }
        }
        if(!/^(img|svg|i|input|hr|br|video|audio|iframe|path)$/.test(label.localName)&&simple){
            runs.sort((a,b)=>a-b).forEach((index,n)=>{
                const temp=document.createElement('textarea');
                temp.innerHTML=tokens[index].text.trim();
                const heading=kindOf(label)==='Heading';
                const name=heading?(n===0?'Title':'Title part '+(n+1)):runs.length>1?'Text '+(n+1):'Text';
                field(content,name,temp.value,heading||label.localName==='p'?'textarea':'text',v=>patch(label,list=>{
                    if(!list[index]||list[index].tag)throw Error('Select this text again.');
                    list[index].text=tokens[index].text.replace(/\S[\s\S]*?(?=\s*$)/,()=>escapeField(v)||' ');
                }));
            });
        }
        if(/^h[1-6]$/.test(chosen.localName)){
            field(content,'HTML Tag',chosen.localName,['h1','h2','h3','h4','h5','h6'].map(t=>[t,t.toUpperCase()]),v=>{
                patch(chosen,(list,i)=>{
                    const end=list.findIndex((t,j)=>j>i&&t.closing&&t.tag===list[i].tag);
                    if(end<0)throw Error('Missing closing tag.');
                    for(const j of [i,end])list[j].text=list[j].text.replace(/^(<\/?)h[1-6]/i,'$1'+v);
                });
                tags.set(chosen,v);
            });
        }
        const tag=chosen.localName;
        function attribute(node,key,name,type='text'){
            field(content,name,node.getAttribute(key)||'',type,v=>attr(node,key,v));
        }
        function flag(node,key,name){
            field(content,name,node.hasAttribute(key)?'yes':'no',[['no','No'],['yes','Yes']],v=>attr(node,key,v==='yes'?'':null));
        }
        function url(node,key,name){
            field(content,name,node.getAttribute(key)||'','text',v=>{
                v=v.trim();
                if(v&&!/^(https?:\/\/|\/(?!\/)|\.{1,2}\/)/i.test(v))throw Error('Use an HTTPS URL or a local path starting with /.');
                attr(node,key,v||null);
            });
        }
        if(chosen.matches('input,textarea,select')){
            if(tag==='textarea'||/^(text|email|password|number|search|tel|url)$/.test(chosen.type))attribute(chosen,'placeholder','Placeholder');
            attribute(chosen,'name','Field name');
            flag(chosen,'required','Required');
            flag(chosen,'disabled','Disabled');
            if(tag==='input'&&/^(button|reset|submit)$/.test(chosen.type))attribute(chosen,'value','Button text');
            if(tag==='input'&&/^(checkbox|radio)$/.test(chosen.type))flag(chosen,'checked','Checked');
            if(tag==='select'){
                flag(chosen,'multiple','Multiple selection');
                Array.from(chosen.options).forEach((opt,n)=>{
                    field(content,'Option '+(n+1),opt.textContent,'text',v=>patch(opt,(list,i)=>{
                        if(list[i+1]?.tag||list[i+2]?.tag!=='option'||!list[i+2].closing)throw Error('Edit this option in HTML.');
                        list[i+1].text=escapeField(v)||' ';
                    }));
                });
            }
        }
        if(tag==='textarea'){
            field(content,'Default text',chosen.textContent,'text',v=>patch(chosen,(list,i)=>{
                const t=list[i],end=t.text.toLowerCase().lastIndexOf('</textarea');
                if(end<t.opening.length)throw Error('Edit this text in HTML.');
                t.text=t.opening+escapeField(v)+t.text.slice(end);
            }));
        }
        if(tag==='label')attribute(chosen,'for','Field ID');
        if(tag==='form')attribute(chosen,'name','Form name');
        if(tag==='ol')attribute(chosen,'start','Start number','number');
        if(tag==='details'||tag==='dialog')flag(chosen,'open','Open by default');
        if(tag==='blockquote'||tag==='q')url(chosen,'cite','Source URL');
        if(tag==='progress'||tag==='meter'||(tag==='input'&&/^(range|number)$/.test(chosen.type))){
            if(tag!=='progress')attribute(chosen,'min','Minimum','number');
            attribute(chosen,'max','Maximum','number');
            attribute(chosen,'value','Value','number');
        }
        if(tag==='video'||tag==='audio'){
            const media=chosen.hasAttribute('src')?chosen:chosen.querySelector('source')||chosen;
            url(media,'src','Media URL');
            if(tag==='video')url(chosen,'poster','Poster URL');
            flag(chosen,'controls','Show controls');
            flag(chosen,'loop','Loop');
            flag(chosen,'muted','Muted');
        }
        if(chosen.matches('nav,[role="navigation"],[role="menu"]')){
            // Jump to the original link instead of rebuilding the menu or replacing its event handlers.
            for(const item of chosen.querySelectorAll('a[href]')){
                const index=nodes.indexOf(item);
                const title=(item.textContent.trim()||item.getAttribute('aria-label')||item.getAttribute('href')||'Link').slice(0,55);
                content.append(button('Edit link '+title,title+'  ›',()=>{
                    if(surface?.id===s.id&&surface.html===htmlDoc.getValue())surface.port.postMessage({selectIndex:index});
                },'ps-edit-nav-link'));
            }
        }
        if(tag==='iframe'){
            attribute(chosen,'title','Embed title');
            if(!chosen.hasAttribute('srcdoc'))url(chosen,'src','Embed URL');
        }
        if(chosen.matches('td,th')){
            attribute(chosen,'colspan','Column span','number');
            attribute(chosen,'rowspan','Row span','number');
        }
        if(chosen.matches('button,a,header,footer,main,nav,aside,article,section,form,input,select,textarea,ul,ol,table,progress,dialog,[role]')||chosen.hasAttribute('aria-label')){
            field(content,'Accessible label',chosen.getAttribute('aria-label')||'','text',v=>attr(chosen,'aria-label',v));
        }
        if(link||chosen.localName==='img'){
            const node=link||chosen;
            const key=link?'href':'src';
            const src=node.getAttribute(key)||'';
            const input=field(content,link?'Link':'Image URL',!link&&src.startsWith('data:image/svg+xml,')?'':src,'text',()=>{});
            if(!link)input.placeholder='Choose media or enter an image URL';
            input.oninput=()=>{
                if(s!==session||s.busy)return;
                const v=input.value.trim();
                if(!/^(https?:|mailto:|tel:|\/|#|\.|$)/i.test(v))return message('Use https:// or a relative path for the link.');
                attr(node,key,v);
            };
        }
        if(chosen.localName==='img'){
            field(content,'Alt text',chosen.getAttribute('alt')||'','text',v=>attr(chosen,'alt',v));
            if(link)field(content,'Image URL',chosen.getAttribute('src')||'','text',v=>{if(/^(https?:|\/|\.)/i.test(v))attr(chosen,'src',v);});
        }
        if(icon){
            const current=[...icon.classList].find(c=>/^fa-(whatsapp|phone|envelope|comment|comments|telegram)$/.test(c));
            if(current)field(content,'Icon',current,[['fa-whatsapp','WhatsApp'],['fa-phone','Phone'],['fa-envelope','Email'],['fa-comment','Message'],['fa-comments','Chat']],v=>attr(icon,'class',[...icon.classList].map(c=>c===current?v:c).join(' ')));
        }
        if(chosen.matches('ul,ol')){
            field(content,'List markers',pick.styles.target?.['list-style-type']||'',[['','Default'],['disc','Disc'],['circle','Circle'],['square','Square'],['decimal','Number'],['none','None']],v=>change(cssDoc,controlRule(cssDoc.getValue(),selector(chosen),'all','list-style-type',v)));
        }
        if(!content.children.length)content.textContent='Select a child element to edit its content, or use Style and Advanced for this element.';
        let device='all',pseudo='';
        const props=[];
        function refreshFields(){
            const sourceCSS=cssDoc.getValue();
            const blocks=new Map();
            for(const p of props){
                const id=p.node.getAttribute('data-ps-style');
                const marker='/* PageSathi [data-ps-style="'+id+'"]'+pseudo+' '+device+' */';
                if(!blocks.has(marker)){
                    const start=id?sourceCSS.indexOf(marker):-1;
                    const end=start<0?-1:sourceCSS.indexOf('/* end PageSathi */',start);
                    blocks.set(marker,end<0?'':sourceCSS.slice(start,end));
                }
                const owned=blocks.get(marker);
                const raw=owned.match(new RegExp('^\\s*'+p.key+': (.*?) !important;','m'))?.[1];
                if(p.paintGradient){
                    p.el.value=raw?.match(/#[a-f0-9]{6}/gi)?.[p.stop]||p.initial;
                    p.paintGradient();continue;
                }
                if(p.paint){
                    p.el.psPaint=raw||p.paint;
                    p.el.value=p.el.psPaint.slice(0,7);continue;
                }
                p.el.value=raw===undefined?p.initial:p.type==='number'?parseFloat(raw):raw;
            }
            s.forced=pseudo;s.viewport=device;
            if(typeof fitSurface==='function'){fitSurface();queuePreview(s);}
        }
        const scope=field(get('main'),'Style device','all',[['all','All devices'],['1024','Tablet and mobile'],['767','Mobile']],v=>{device=v;refreshFields();});
        const variant=field(get('main'),'State','',[['','Normal'],[':hover','Hover'],[':active','Active']],v=>{pseudo=v;refreshFields();});
        get('main').prepend(scope.parentElement,variant.parentElement);
        function selector(node){
            let id=node.getAttribute('data-ps-style');
            if(!/^ps[a-f0-9]{16}$/.test(id||'')||root.querySelectorAll('[data-ps-style="'+id+'"]').length!==1){
                id='ps'+Array.from(crypto.getRandomValues(new Uint8Array(8)),v=>v.toString(16).padStart(2,'0')).join('');
                attr(node,'data-ps-style',id);
                node.setAttribute('data-ps-style',id);
            }
            return '[data-ps-style="'+id+'"]';
        }
        const options=(...keys)=>keys.map(k=>[k,k||'Default']);
        function prop(page,name,node,role,key,type='number'){

            const computed=pick.styles[role]?.[key]||'';
            let initial=computed,paint;
            if(type==='color'){
                const normalized=window.PageSathiInspector?.canvasColor?.(computed);
                const parts=computed.match(/\d+/g);
                initial=/^#[a-f0-9]{6}$/i.test(normalized)?normalized:parts?'#'+parts.slice(0,3).map(n=>Number(n).toString(16).padStart(2,'0')).join(''):'#000000';
                paint=normalized==='transparent'?'#00000000':/^#[a-f0-9]{8}$/i.test(normalized)?normalized:initial;
            }else if(type==='number'){
                initial=computed.endsWith('px')||key==='z-index'&&/^-?\d+$/.test(computed)?parseFloat(computed):'';
                if(key==='transition-duration'&&/^\d*\.?\d+(ms|s)$/.test(computed))initial=parseFloat(computed)*(computed.endsWith('ms')?1:1000);
            }
            const el=field(page,name,initial,type,v=>{
                if(type==='number'&&v!==''&&(!Number.isFinite(+v)||Math.abs(+v)>10000))return;
                if(key==='box-shadow'&&v&&(/[;{}<>]/.test(v)||!CSS.supports(key,v)))return;
                if(type==='color'&&el.psPaint?.slice(0,7).toLowerCase()===v.toLowerCase())v=el.psPaint;
                const value=type==='number'&&v!==''?Number(v)+(key==='z-index'?'':key==='transition-duration'?'ms':'px'):v;
                change(cssDoc,controlRule(cssDoc.getValue(),selector(node)+pseudo,device,key,value));
            });
            el.dataset.cssProperty=key;
            if(paint)el.psPaint=paint;
            props.push({el,node,key,type,initial,paint});
        }
        if(pick.layout?.grid||pick.layout?.flex){
            prop(style,'Gap (px)',target,'target','gap');
            prop(style,'Justify',target,'target','justify-content',options('','start','center','end','space-between','space-around','space-evenly'));
            prop(style,'Align items',target,'target','align-items',options('','normal','start','center','end','stretch','baseline','flex-start','flex-end'));
            if(pick.layout.flex)prop(style,'Wrap',target,'target','flex-wrap',options('','wrap','nowrap','wrap-reverse'));
            if(pick.layout.flex)prop(style,'Direction',target,'target','flex-direction',options('','row','column','row-reverse','column-reverse'));
        }
        // A gradient paints over a solid fill. Edit the stops without flattening it.
        const image=pick.styles.box?.['background-image']||'';
        const rgbStop=/rgb\(\d+, \d+, \d+\)/g;
        const stops=image.match(rgbStop)||[];
        const simpleGradient=/^linear-gradient\([-0-9.,% ()a-z]+\)$/.test(image)&&
            !/[a-z]/.test(image.slice(16).replace(rgbStop,'').replace(/deg|px/g,''))&&
            CSS.supports('background-image',image)&&stops.length>=2&&stops.length<=12;
        if(simpleGradient){
            const strip=document.createElement('div');
            strip.style.cssText='height:16px;border-radius:6px;margin:8px 0';
            strip.setAttribute('aria-label','Background gradient');
            style.append(strip);
            const colors=stops.map(stop=>'#'+stop.match(/\d+/g).map(n=>Number(n).toString(16).padStart(2,'0')).join(''));
            const inputs=colors.map((hex,i)=>field(style,'Gradient '+(i+1),hex,'color',()=>{
                let n=0;
                const gradient=image.replace(rgbStop,()=>inputs[n++].value);
                change(cssDoc,controlRule(cssDoc.getValue(),selector(box)+pseudo,device,'background-image',gradient));
                paintGradient();
            }));
            function paintGradient(){
                let n=0;
                strip.style.backgroundImage=image.replace(rgbStop,()=>inputs[n++].value);
                inputs.forEach((input,index)=>{
                    input.parentElement.firstChild.textContent='Stop '+(index+1)+' '+input.value.toUpperCase();
                });
            }
            for(const [i,el] of inputs.entries())props.push({el,node:box,key:'background-image',initial:colors[i],stop:i,paintGradient});
            paintGradient();
        }else prop(style,'Background',box,'box','background-color','color');
        prop(style,tag==='svg'?'Icon color':'Text color',label,'label','color','color');
        if(tag==='svg'){
            attribute(chosen,'aria-label','Icon label');
            for(const key of ['fill','stroke']){
                const paint=pick.styles.box?.[key]||'';
                if(paint.startsWith('rgb'))prop(style,key==='fill'?'Fill':'Stroke',box,'box',key,'color');
            }
        }
        prop(style,'Font size (px)',label,'label','font-size');
        if(group){
            prop(style,'Icon color',box,'box','color','color');
            prop(style,'Icon size (px)',box,'box','font-size');
        }
        prop(style,'Weight',label,'label','font-weight',options('','300','400','500','600','700','800','900'));
        prop(style,'Align',label,'label','text-align',options('','start','left','center','right','justify'));
        prop(style,'Line height (px)',label,'label','line-height');
        prop(style,'Letter spacing (px)',label,'label','letter-spacing');
        prop(style,'Width (px)',box,'box','width');
        prop(style,'Height (px)',box,'box','height');
        prop(style,'Radius (px)',box,'box','border-radius');
        prop(style,'Box shadow',box,'box','box-shadow','text');
        const advancedField=(key,name)=>{
            field(advanced,name,chosen.getAttribute(key)||'','text',v=>{
                if(key==='id'&&v&&(/[\s"'<>]/.test(v)||Array.from(root.querySelectorAll('[id]')).some(n=>n!==chosen&&n.id===v)))throw Error('Enter a unique ID without spaces.');
                attr(chosen,key,v||null);
            });
        };
        advancedField('id','CSS ID');
        advancedField('class','CSS classes');
        advancedField('title','Tooltip');
        for(const key of chosen.getAttributeNames()){
            if(!/^data-[a-z0-9_-]+$/.test(key)||key.startsWith('data-ps-')||/token|nonce|secret|password|key|html|script|src|url|href/.test(key))continue;
            const v=chosen.getAttribute(key);
            if(v.length<=180&&!/[<>{}]/.test(v))advancedField(key,key);
        }
        if(s.docs.js?.getValue().trim()){
            const scriptButton=button('Find behavior in JavaScript','Find in JavaScript',()=>{
                const js=s.docs.js,src=js.getValue();
                const terms=[chosen.id,...chosen.classList,...chosen.getAttributeNames().filter(k=>k.startsWith('data-')&&!k.startsWith('data-ps-'))].filter(Boolean);
                const pos=terms.find(term=>src.includes(term));
                state.tab='js';syncControls();showSource();
                if(!pos){message('No direct JS reference found. Inspect delegated events in the JS tab.');return;}
                const index=src.indexOf(pos);
                js.setSelection(js.posFromIndex(index),js.posFromIndex(index+pos.length));
                cm.scrollIntoView(js.posFromIndex(index),50);cm.focus();
            });
            scriptButton.hidden=!codeVisible();
            scriptButton.dataset.psFindJs='';
            advanced.append(scriptButton);
        }
        if(link){
            field(content,'Open link',link.getAttribute('target')||'',[['','Same tab'],['_self','Current frame'],['_blank','New tab']],v=>attr(link,'target',v||null));
        }
        prop(style,'Border style',box,'box','border-style',options('','none','solid','dashed','dotted','double'));
        prop(style,'Border width (px)',box,'box','border-width');
        prop(style,'Border color',box,'box','border-color','color');
        prop(style,'Font family',label,'label','font-family',options('','inherit','system-ui','Arial','Georgia','Verdana','monospace','serif','sans-serif'));
        prop(style,'Font style',label,'label','font-style',options('','normal','italic'));
        prop(style,'Decoration',label,'label','text-decoration-line',options('','none','underline','overline','line-through'));
        prop(style,'Text case',label,'label','text-transform',options('','none','uppercase','lowercase','capitalize'));
        if(chosen.matches('img,video'))prop(style,'Fit',chosen,'box','object-fit',options('','contain','cover','fill','scale-down','none'));
        prop(advanced,'Display',target,'target','display',options('','block','inline','inline-block','flex','grid','none'));
        prop(advanced,'Overflow',target,'target','overflow',options('','visible','hidden','auto','scroll'));
        for(const k of ['left','top','max-width','min-height','max-height','min-width','padding-top','padding-right','padding-bottom','padding-left','margin-top','margin-right','margin-bottom','margin-left'])prop(advanced,k+' (px)',target,'target',k);
        prop(advanced,'Stack order',target,'target','z-index');
        prop(advanced,'Transition (ms)',target,'target','transition-duration');
        prop(advanced,'Position',target,'target','position',['static','relative','absolute','fixed','sticky'].map(v=>[v,v]));
        for(const k of ['right','bottom','padding','margin'])prop(advanced,k[0].toUpperCase()+k.slice(1)+' (px)',target,'target',k);
        prop(advanced,'Animation',box,'box','animation-play-state',[['running','Running'],['paused','Paused']]);
        field(advanced,'Effect','',options('','Pulse','Float','None'),v=>{
            const effects={Pulse:'psPulse 1.8s ease-in-out infinite',Float:'psFloat 2.4s ease-in-out infinite',None:'none'};
            let css=cssDoc.getValue();
            if(v&&v!=='None'&&!css.includes('@keyframes ps'+v+' ')){
                css+='\n@keyframes ps'+v+' {50% {'+(v==='Pulse'?'scale:1.06':'translate:0 -6px')+'}}';
            }
            const sel=selector(box);
            change(cssDoc,controlRule(css,sel+pseudo,device,'animation',effects[v]||''));
        });
        if(chosen.matches('img,video')&&typeof window.wp?.media==='function'){
            content.append(button('Choose from Media Library','Choose media',()=>{
                const chooser=window.wp.media({title:'Select media',library:{type:tag==='img'?'image':'video'},multiple:false});
                chooser.once('select',()=>{
                    if(inspector!==host||s!==session||s.busy)return;
                    const item=chooser.state().get('selection').first()?.toJSON();
                    if(!/^https?:\/\//i.test(item?.url||''))return;
                    const input=content.querySelector(tag==='img'?'[aria-label="Image URL"]':'[aria-label="Media URL"]');
                    input.value=item.url;input.oninput();host.syncMedia?.(input);
                });
                chooser.open();
            }));
        }
        // Allow additional CSS declarations while keeping them scoped to the selected node.
        const property=field(style,'Other CSS property','','text',()=>{});
        const setting=field(style,'CSS value','','text',()=>{});
        property.placeholder='e.g. box-shadow';setting.placeholder='e.g. 0 4px 12px #0002';
        const applyProperty=button('Set CSS property','Set property',()=>{
            if(s!==session||s.busy||s.loading)return;
            const key=property.value.trim().toLowerCase(),value=setting.value.trim();
            if(!/^[a-z][a-z-]*$/.test(key)||!CSS.supports(key,'initial')||/[;{}<>]|\/\*|\*\//.test(value)||(value&&!CSS.supports(key,value))){
                setting.setCustomValidity('Use a single valid CSS property and value.');setting.reportValidity();return;
            }
            s.controlOrigin='property'+pick.index+key+device+pseudo;
            try{change(cssDoc,controlRule(cssDoc.getValue(),selector(chosen)+pseudo,device,key,value));}
            finally{s.controlOrigin=null;}
            setting.setCustomValidity('');refreshFields();
        });
        style.append(applyProperty);
        const tools=document.createElement('div');
        tools.style.cssText='display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:5px;margin-bottom:8px';
        const note=document.createElement('div');
        note.setAttribute('role','status');
        note.textContent='Edits autosave as a draft.';
        get('footer').append(tools,note);
        for(const [op,title] of Object.entries({up:'Move up',down:'Move down',duplicate:'Duplicate',copy:'Copy',paste:'Paste after',delete:'Delete'})){
            const b=button(title,title,()=>{
                try{
                    arrange(s,pick.index,op);
                    if(op==='copy'){note.textContent='Copied. Select a destination and choose Paste after.';paste.disabled=false;}
                }catch(e){note.textContent=e.message;message(e.message);}
            });
            b.style.cssText='font-size:12px;padding:7px 2px;border-color:#cad6e2';
            if(op==='delete')b.style.color='#ab2719';
            if(op==='paste')b.disabled=!s.clip;
            if(op==='up')b.disabled=!chosen.previousElementSibling;
            if(op==='down')b.disabled=!chosen.nextElementSibling;
            tools.append(b);
        }
        const paste=tools.children[4];
        const editCode=button('Edit in Code','Edit in Code',()=>{
            if(!codeVisible())setOpen(true,false);
            cm.focus();
        });
        tools.prepend(editCode);

        const offset=Number(chosen.dataset.psOffset);
        const start=tokens.slice(0,offset).reduce((n,t)=>n+t.text.length,0);
        if(state.tab!=='html'){state.tab='html';syncControls();showSource();}
        const from=htmlDoc.posFromIndex(start),to=htmlDoc.posFromIndex(start+tokens[offset].text.length);
        htmlDoc.setSelection(from,to);cm.scrollIntoView({from,to},40);
        const first=content.querySelector('input,select,textarea')?'content':'style';
        if(attachSourcePanel(host,pages,scope,variant,first,group?'Button':kindOf(chosen,pick.layout)))return;
        document.body.append(host);alignControls();
        get('nav').children[first==='content'?0:1].click();
    }
    function previewBoot(){
        const nonce=document.currentScript.nonce;
        const style=document.querySelector('#draft-css');
        const root=document.querySelector('#draft-root');
        document.addEventListener('click',e=>{if(e.target.closest?.('a'))e.preventDefault();},true);
        document.addEventListener('submit',e=>e.preventDefault(),true);
        window.addEventListener('message',function receive(e){
            if(e.source!==top||!e.ports[0])return;
            window.removeEventListener('message',receive);
            const port=e.ports[0];
            let nodes=[],interactive=false;
            const badge=document.createElement('span');
            badge.style.cssText='position:fixed;display:none;pointer-events:none;background:#15304c;color:white;padding:4px 9px;border-radius:5px;font:600 12px system-ui;z-index:2147483647';
            const edge=document.createElement('div');
            edge.style.cssText='position:fixed;pointer-events:none;display:none;border:2px solid #ee7024;box-sizing:border-box;z-index:2147483646';
            document.body.append(edge,badge);

            const hide=()=>{badge.style.display=edge.style.display='none';};
            const layoutOf=el=>{
                const cs=getComputedStyle(el);
                return {fixed:cs.position==='fixed',flex:cs.display.includes('flex'),grid:cs.display.includes('grid'),
                    button:cs.display!=='inline'&&parseFloat(cs.paddingLeft)>0&&(parseFloat(cs.borderTopWidth)>0||cs.backgroundColor!=='rgba(0, 0, 0, 0)')};
            };
            const pickNode=node=>node.closest('[data-ps-native-slot]')||node.closest('img,select,button,a,h1,h2,h3,h4,h5,h6,summary,[role="button"]')||node.closest('svg,p,li,blockquote,figcaption')||node;
            let drag,ignoreClick=0;
            root.addEventListener('pointerdown',e=>{
                drag=null;
                if(interactive||!e.isTrusted||!e.isPrimary||e.button!==0||e.pointerType==='touch'||e.altKey||!previous)return;
                const el=pickNode(e.target),index=nodes.indexOf(el);
                if(index<0)return;
                drag={el,index,x:e.clientX,y:e.clientY,id:e.pointerId};
            },true);
            root.addEventListener('dragstart',e=>{if(drag)e.preventDefault();},true);
            document.addEventListener('pointermove',e=>{
                if(!drag||e.pointerId!==drag.id||!e.isTrusted)return;
                if(!drag.active&&Math.hypot(e.clientX-drag.x,e.clientY-drag.y)<7)return;
                if(!drag.active){
                    drag.active=true;root.setPointerCapture(e.pointerId);
                    getSelection()?.removeAllRanges();
                }
                drag.drop=null;
                let dest=document.elementFromPoint(e.clientX,e.clientY);
                if(!dest||!root.contains(dest)||drag.el.contains(dest))return hide();
                dest=pickNode(dest);
                while(dest.parentElement!==drag.el.parentElement&&dest.parentElement&&drag.el.parentElement?.contains(dest))dest=dest.parentElement;
                if(!nodes.includes(dest)||dest.contains(drag.el))return hide();
                const r=dest.getBoundingClientRect(),cs=getComputedStyle(dest.parentElement);
                const row=cs.display.includes('flex')&&cs.flexDirection.startsWith('row')||cs.display.includes('grid');
                const after=row?e.clientX>r.left+r.width/2:e.clientY>r.top+r.height/2;
                drag.drop={index:nodes.indexOf(dest),after};
                Object.assign(edge.style,{display:'block',left:(row&&after?r.right:r.left)+'px',top:(!row&&after?r.bottom:r.top)+'px',width:row?'3px':r.width+'px',height:row?r.height+'px':'3px'});
                badge.textContent=after?'Move after':'Move before';
                Object.assign(badge.style,{display:'block',left:Math.max(0,e.clientX-38)+'px',top:Math.max(0,e.clientY-32)+'px'});
            },true);
            document.addEventListener('pointerup',e=>{
                if(!drag||drag.id!==e.pointerId||!e.isTrusted)return;
                const move=drag;drag=null;
                if(!move.active)return;
                hide();ignoreClick=performance.now()+250;
                if(move.drop)port.postMessage({type:'move',index:move.index,drop:move.drop});
            },true);
            document.addEventListener('pointercancel',()=>{drag=null;hide();});
            document.addEventListener('keydown',e=>{if(e.key==='Escape'){drag=null;hide();if(interactive&&e.isTrusted)port.postMessage({type:'exitPreview'});}});
            root.addEventListener('pointerover',e=>{
                if(interactive||drag?.active)return;
                const el=pickNode(e.target);
                if(!nodes.includes(el))return hide();

                const r=el.getBoundingClientRect();
                badge.textContent=el.closest('.floating_btn')?'Floating button':el.matches('[data-ps-embed]')?'Embed':kindOf(el,layoutOf(el));
                Object.assign(edge.style,{display:'block',left:r.left+'px',top:r.top+'px',width:r.width+'px',height:r.height+'px'});
                Object.assign(badge.style,{display:'block',left:Math.max(0,Math.min(r.left,innerWidth-120))+'px',top:Math.max(0,r.top-26)+'px'});
            },true);
            root.addEventListener('pointerout',hide,true);
            window.addEventListener('scroll',hide,true);
            window.addEventListener('resize',hide);

            root.addEventListener('click',e=>{
                if(interactive||!e.isTrusted)return;
                if(performance.now()<ignoreClick){e.preventDefault();e.stopImmediatePropagation();return;}
                const el=pickNode(e.target);
                const index=nodes.indexOf(el);
                if(index<0){
                    e.preventDefault();e.stopImmediatePropagation();
                    let owner=el.parentElement;
                    while(owner&&owner!==root&&!nodes.includes(owner))owner=owner.parentElement;
                    if(nodes.includes(owner))sendPick(nodes.indexOf(owner));
                    port.postMessage('Generated by JavaScript. Edit its source container or the JS tab.');
                    return;
                }
                e.preventDefault();e.stopImmediatePropagation();
                sendPick(index);
            },true);
            root.addEventListener('contextmenu',e=>{
                if(interactive||!e.isTrusted)return;
                const el=pickNode(e.target),index=nodes.indexOf(el);
                if(index<0||el.matches('[data-ps-native-slot]'))return;
                e.preventDefault();e.stopImmediatePropagation();
                sendPick(index,{x:e.clientX/innerWidth,y:e.clientY/innerHeight});
            },true);
            function sendPick(index,menu){
                const el=nodes[index];
                if(!el||!root.contains(el))return;
                const group=el.closest('.floating_btn');
                const styles={},read=new Map();
                for(const [role,node] of Object.entries({box:group?.querySelector('.contact_icon')||el,label:group?.querySelector('.text_icon')||el,target:group||el})){
                    if(read.has(node)){styles[role]=read.get(node);continue;}
                    const cs=getComputedStyle(node);
                    styles[role]={};read.set(node,styles[role]);
                    for(const key of ['fill','stroke','color','font-size','font-weight','line-height','letter-spacing','text-align','background-color','background-image','width','height','border-radius','position','bottom','right','margin','padding','animation-play-state','list-style-type','gap','justify-content','align-items','flex-wrap','flex-direction','font-family','border-style','border-width','border-color','box-shadow','font-style','text-decoration-line','text-transform','object-fit','display','overflow','left','top','max-width','min-height','max-height','min-width','padding-top','padding-right','padding-bottom','padding-left','margin-top','margin-right','margin-bottom','margin-left','z-index','transition-duration'])styles[role][key]=cs.getPropertyValue(key);
                }
                port.postMessage({type:'pick',index,styles,layout:layoutOf(el),menu});
            }
            let previous;
            window.addEventListener('error',e=>{if(e.message)port.postMessage('JS: '+e.message.slice(0,180));});
            port.onmessage=({data})=>{
                if(typeof data.previewMode==='boolean'){
                    interactive=data.previewMode;drag=null;hide();return;
                }
                if(data.slotPreview){
                    for(const n of nodes){
                        const id=n.dataset?.psNativeSlot;
                        if(!id||!root.contains(n))continue;
                        const html=data.slotPreview[id];
                        if(html){
                            const temp=document.createElement('template');temp.innerHTML=html;
                            n.replaceChildren(temp.content);
                            n.firstElementChild?.style.setProperty('pointer-events','none','important');
                        }else n.textContent='Widget unavailable';
                    }
                    return;
                }
                if(data.panelDrag){
                    hide();
                    if(data.panelDrag==='end'||interactive)return;
                    const {x,y}=data;
                    let dest=document.elementFromPoint(x,y);
                    const boxes='div,section,header,footer,main,article,aside,nav,li,td,th,figure,blockquote';
                    while(dest&&dest!==root&&root.contains(dest)&&(!nodes.includes(dest)||dest.parentNode!==root&&!dest.parentElement.matches(boxes)))dest=dest.parentElement;
                    const index=nodes.indexOf(dest),r=index<0?null:dest.getBoundingClientRect();
                    const inside=r&&!dest.hasAttribute('data-ps-native-slot')&&dest.matches(boxes)&&y>r.top+Math.min(12,r.height/4)&&y<r.bottom-Math.min(12,r.height/4);
                    const where=index<0?'append':inside?'inside':y<r.top+r.height/2?'before':'after';
                    if(data.panelDrag==='drop'){port.postMessage({type:'insert',index,where});return;}
                    badge.textContent=r?where+' '+dest.localName:'Add to canvas';
                    Object.assign(badge.style,{display:'block',left:Math.max(0,Math.min(x+10,innerWidth-130))+'px',top:Math.max(0,y-35)+'px'});
                    if(r)Object.assign(edge.style,{display:'block',left:r.left+'px',width:r.width+'px',top:(where==='after'?r.bottom:r.top)+'px',height:inside?r.height+'px':'3px'});
                    return;
                }
                if(Number.isInteger(data.selectIndex))return sendPick(data.selectIndex);
                interactive=!!data.interact;
                if(interactive)hide();
                style.textContent=data.css;
                if(previous===data.html)return;
                previous=data.html;
                const y=scrollY;
                const tpl=document.createElement('template');
                tpl.innerHTML=data.html;
                nodes=Array.from(tpl.content.querySelectorAll('*'));
                tpl.content.querySelectorAll('iframe').forEach(frame=>{
                    const placeholder=document.createElement('div');
                    placeholder.dataset.psEmbed='';
                    placeholder.textContent='Embed - click to edit';
                    placeholder.style.cssText='padding:24px;background:#edf3fa;color:#15304c;text-align:center;cursor:pointer';
                    nodes[nodes.indexOf(frame)]=placeholder;
                    frame.replaceWith(placeholder);
                });
                tpl.content.querySelectorAll('base,meta,script,iframe,object,embed,link:not([rel="stylesheet"])').forEach(n=>n.remove());
                root.replaceChildren(tpl.content);
                for(const n of nodes)if(n.dataset?.psNativeSlot){
                    n.style.cssText='display:block;min-height:48px;outline:1px dashed #4674a8;padding:6px;cursor:pointer';
                    n.textContent='Loading widget?';
                }
                if(data.js.trim()){
                    const script=document.createElement('script');
                    script.nonce=nonce;script.textContent=data.js;document.body.append(script);
                }
                scrollTo(0,y);
                if(Number.isInteger(data.inserted)){
                    nodes[data.inserted]?.scrollIntoView({block:'nearest'});
                    sendPick(data.inserted);
                }
            };
        });
    }
    function canvasStyles(doc){
        const styles=['body{margin:0;font:16px/1.5 system-ui}*{box-sizing:border-box}.pagesathi-button svg{height:1em;width:1em;fill:currentColor}'];
        for(const sheet of doc.styleSheets){
            if(!/^pagesathi-(frontend|widget-|icons|global)/.test(sheet.ownerNode?.id||'') &&
               !/\/pagesathi\/assets\/css\/(frontend|widget-)/.test(sheet.href||''))continue;
            try{for(const rule of sheet.cssRules)if(rule.type!==3)styles.push(rule.cssText);}catch(_){}
        }
        return styles.join('\n').replace(/<\/style/gi,'<\\/style');
    }
    function updateElements(s,html){
        if(s!==session||!ui.layers||!codeVisible()||ui.layers.html===html)return;
        const choices=document.createDocumentFragment();
        choices.append(new Option('Select an element (including hidden)',''));
        const {nodes}=sourceTree(html);
        const depth=new WeakMap();
        nodes.forEach((n,index)=>{
            depth.set(n,1+(depth.get(n.parentElement)||0));
            if(!n.hasAttribute('data-ps-offset')||n.matches('base,link,script,style,meta,template,source,track,object,embed,option')||n.closest('svg')&&n.localName!=='svg')return;
            const text=n.id?'#'+n.id:n.getAttribute('aria-label')||n.getAttribute('alt')||n.firstChild?.nodeValue?.trim()||n.classList[0]||'';
            const prefix='\u00a0\u00a0'.repeat(Math.min(8,depth.get(n)-1));
            choices.append(new Option(prefix+kindOf(n)+(text?' - '+text.slice(0,40):'')+' ('+n.localName+')',String(index)));
        });
        ui.layers.replaceChildren(choices);ui.layers.html=html;
    }
    function queuePreview(s){
        if(s?.live)return;
        clearTimeout(paintTimer);paintTimer=0;
        if(!s?.docs||s!==session||!state.open||s.visual||(!s.row.draft&&!s.row.active&&!dirty(s))){
            clearSurface();return;
        }
        paintTimer=setTimeout(()=>{
            paintTimer=0;
            if(s!==session||!state.open||window.pagesathi.documents.getCurrent()?.id!==s.id)return clearSurface();
            bindPreview();
            const doc=frameDocument;
            if(!doc?.body)return;
            const data=values(s);updateElements(s,data.html);data.interact=!!s.interact;
            // Preview managed state rules without persisting simulated hover/press.
            if(s.forced){
                const rules=Array.from(data.css.matchAll(/\/\* PageSathi \[data-ps-style="ps[a-f0-9]{16}"\]:(hover|active) (all|1024|767) \*\/[\s\S]*?\/\* end PageSathi \*\//g));
                for(const [block,pseudo] of rules)if(':'+pseudo===s.forced)data.css+='\n'+block.replaceAll(']:'+pseudo+' {','][data-ps-style] {');
            }
            if(s.dropSelection?.html===data.html)data.inserted=s.dropSelection.index;
            s.dropSelection=null;
            paintSource(doc,data,s.id);
        },180);
    }
    function stopSlots(current){
        clearInterval(current.slotTimer);
        current.slotCache?.forEach(record=>record.watch.disconnect());
        current.slotCache=null;
    }
    function updateSlots(current){
        stopSlots(current);
        current.slotKey=null;
        if(!current.html.includes('data-ps-native-slot='))return;
        current.slotCache=new Map();
        syncSlotPreview(current);
        current.slotTimer=setInterval(()=>syncSlotPreview(current),500);
    }
    function paintSource(doc,data,id){
        if(canvasPreview)data={...data,interact:true};
        if(surface?.id===id && surface.frame.isConnected && surface.frame.ownerDocument===doc && surface.js===data.js &&
            (!data.js.trim()||surface.html===data.html)){
            surface.html=data.html;surface.port.postMessage(data);updateSlots(surface);return;
        }
        clearSurface();
        const frame=doc.createElement('iframe');
        frame.title='Live code preview';
        frame.setAttribute('sandbox','allow-scripts');
        frame.referrerPolicy='no-referrer';
        frame.style.cssText='position:fixed!important;inset:0!important;width:100%!important;height:100%!important;max-width:none!important;max-height:none!important;border:0!important;background:white!important;z-index:2147483646!important;display:block!important;margin:0!important';
        const nonce=Array.from(crypto.getRandomValues(new Uint32Array(4)),n=>n.toString(16).padStart(8,'0')).join('');
        const cdn='https://maxcdn.bootstrapcdn.com/font-awesome/';
        const policy="default-src 'none'; base-uri 'none'; form-action 'none'; script-src 'nonce-"+nonce+"'; style-src 'unsafe-inline' "+cdn+"; font-src data: "+cdn+"; img-src data: blob: "+location.origin;
        const channel=new MessageChannel();
        const mask=doc.createElement('style');
        frame.setAttribute('data-ps-live-source','');
        mask.textContent='body:has(>iframe[data-ps-live-source]) > :not(iframe[data-ps-live-source]){visibility:hidden!important}body:has(>iframe[data-ps-live-source]){overflow:hidden!important}';
        doc.head.append(mask);
        const current=surface={id,frame,mask,port:channel.port1,js:data.js,html:data.html};
        current.port.onmessage=({data:err})=>{
            if(current===surface&&err?.type==='exitPreview'&&canvasPreview){toggleCanvas();return;}
            if(canvasPreview&&['pick','insert','move'].includes(err?.type))return;
            if(current===surface&&err?.type==='insert'){receiveDrop(current,err);return;}
            if(current===surface&&err?.type==='move'){
                if(!state.open){onPick({index:err.index});return;}
                if(session?.docs?.html.getValue()!==current.html)return;
                try{arrange(session,err.index,'move',err.drop);}catch(e){message(e.message);}
                return;
            }
            if(current===surface&&err?.type==='pick'){onPick(err);return;}if(state.open&&current===surface&&typeof err==='string')message(err);};
        frame.addEventListener('load',()=>{
            if(surface===current)frame.contentWindow.postMessage('init','*',[channel.port2]);
        },{once:true});
        frame.srcdoc='<meta charset="utf-8"><meta http-equiv="Content-Security-Policy" content="'+policy+'"><style>'+canvasStyles(doc)+'</style><style id="draft-css"></style><body><div id="draft-root" style="display:contents"></div><script nonce="'+nonce+'">'+kindOf.toString()+';('+previewBoot.toString()+')();</script>';
        doc.body.append(frame);fitSurface();
        current.port.postMessage(data);updateSlots(current);
    }

    // The panel controls editing. Closing it must not switch the document's output mode.
    let closedView;
    async function syncClosed(){
        if(state.open||!config)return;
        const id=window.pagesathi?.documents?.getCurrent?.()?.id;
        if(!id)return;
        if(closedView?.id!==id||closedView.retryAt<Date.now()){
            clearSurface();
            const view=closedView={id,retried:closedView?.id===id};
            try{
                const result=await request(view,'read');
                if(state.open||closedView!==view||window.pagesathi.documents.getCurrent()?.id!==id)return;
                view.active=result.active&&(result.draft||result.active);
            }catch(_){if(!view.retried){view.retried=true;view.retryAt=Date.now()+30000;}return;}
        }
        if(!closedView?.active||state.open)return;
        const doc=document.querySelector('#pagesathi-preview-iframe')?.contentDocument;
        if(!doc?.body||doc.readyState==='loading')return;
        if(surface?.frame.isConnected&&surface.frame.ownerDocument===doc&&surface.id===id)fitSurface();
        else paintSource(doc,closedView.active,id);
    }
    if(config){
        window.setInterval(syncClosed,800);
        window.addEventListener('resize',fitSurface);
    }
    function leave(){
        if(session?.sending||session?.nativeBusy||session?.busy || dirty(session)&&!confirm('Discard unsaved code changes?'))return false;
        clearTimeout(paintTimer);paintTimer=0;
        dismissControls();
        closedView=session?.row?{id:session.id,active:session.row.active&&(session.row.draft||session.row.active)}:null;
        session=null;
        if(!closedView?.active)clearSurface();
        return true;
    }
    async function request(s,op,data){
        const body=new URLSearchParams({action:'ps_source',nonce:config.nonce,id:s.id,op,revision:s.row?.revision||''});
        if(data)body.set('source',JSON.stringify(data));
        const result=await (await fetch(config.url,{method:'POST',body,credentials:'same-origin'})).json();
        if(!result.success)throw Error(typeof result.data==='string'?result.data:'Reload the editor to check access.');
        return result.data;
    }
    // The native document saver owns the template, including revisions.
    function pageSettings(s){
        const doc=window.pagesathi?.documents?.getCurrent();
        return doc?.id===s.id && s.row?.pageLayout ? doc.container?.settings : null;
    }
    function chooseCanvas(s){
        const settings=pageSettings(s);
        if(!settings||!s.blankPage||s.layoutChosen)return;
        s.layoutChosen=true;
        if((settings.get('template')||'default')==='default'){
            settings.set('template','pagesathi_canvas',{silent:true});
        }
    }
    function syncLayout(s){
        const settings=pageSettings(s);
        ui.layout.hidden=!settings||!!s.visual;
        if(ui.layout.hidden)return;
        const current=settings.get('template')||'default';
        const options=ui.layoutSelect;
        options.disabled=!!(s.busy||s.loading);
        const html=s.live?'':s.docs.html.getValue();
        if(s.lastLayoutHTML===html&&options.value===current)return;
        s.lastLayoutHTML=html;
        if(options.options.length>3)options.remove(3);
        if(!Array.from(options.options).some(o=>o.value===current))options.add(new Option('Current theme template',current));
        options.value=current;
        const hasChrome=/<(?:header|footer)(?=[\s>])/i.test(html.replace(/<!--[\s\S]*?-->/g,''));
        ui.layoutHint.textContent=hasChrome?'Canvas avoids duplicate headers or footers.':html.trim()?'Full Width keeps the site header and footer.':'Canvas shows only your design.';
    }
    function setupLayout(q){
        ui.layout=document.createElement('div');
        ui.layout.hidden=true;
        ui.layout.style.cssText='margin-top:8px;font-size:12px';
        const label=document.createElement('label');
        label.textContent='Page layout ';
        const select=ui.layoutSelect=document.createElement('select');
        for(const [name,key] of [['Default','default'],['Full Width','pagesathi_header_footer'],['Canvas','pagesathi_canvas']])select.add(new Option(name,key));
        select.style.cssText='width:auto;min-width:124px;max-width:100%;padding:4px 8px;border:1px solid #bcc8da;border-radius:5px';
        select.onchange=()=>{
            const s=session,settings=s&&pageSettings(s);
            if(!settings||s.busy)return;
            s.layoutChosen=true;
            // Include the default value when the editor strips default settings.
            const config=window.pagesathi.config;
            if(select.value==='default'&&config){
                config.persistent_keys=Array.from(new Set([...(config.persistent_keys||[]),'template']));
            }
            settings.set('template',select.value,{silent:true});
            window.$e.internal('document/save/set-is-modified',{status:true});
            syncLayout(s);
            message('Use Save draft or Publish / Update to save the page layout.');
        };
        label.append(select);
        ui.layoutHint=document.createElement('div');
        ui.layoutHint.style.cssText='margin-top:5px;line-height:1.4;color:inherit';
        ui.layout.append(label,ui.layoutHint);
        q('.ps-code-context').append(ui.layout);
    }

    function updateBar(){
        const s=session;
        if(!s?.docs)return;
        const changed=dirty(s);
        syncLayout(s);
        const native=!!s.live;
        ui.apply.hidden=ui.save.hidden=native||!!ui.saver;
        ui.custom.hidden=!native;
        ui.custom.disabled=!!s.pending;
        const jsTab=ui.tabs.querySelector('[data-value="js"]');
        if(jsTab)jsTab.hidden=native;
        if(native){
            ui.restorePaste.hidden=!originalSource(s.id);
            ui.restorePaste.disabled=!!s.pending;
            ui.layers.hidden=ui.interact.hidden=ui.visual.hidden=true;
            ui.live.textContent='Live widgets';
            ui.status.textContent=s.pending?'Waiting for valid code':'Synced with widgets';
            ui.selection.textContent='Edit HTML or CSS. Keep data-ps-id. Save with Publish / Update.';
            ui.count.textContent=cm.lineCount()+' lines';
            ui.reset.hidden=!s.pending;ui.reset.disabled=false;
            ui.redo.disabled=ui.undo.disabled=false;
            ui.follow.disabled=false;
            return;
        }
        ui.restorePaste.hidden=!originalSource(s.id);
        ui.restorePaste.disabled=s.busy||s.loading;
        ui.interact.hidden=!!s.visual||(!s.row.draft&&!s.row.active&&!changed);
        ui.layers.hidden=ui.interact.hidden||!!s.interact;
        ui.layers.disabled=!!s.busy;
        ui.interact.disabled=!!s.busy;
        ui.interact.textContent=s.interact?'Back to editing':'Test interactions';
        ui.interact.setAttribute('aria-pressed',String(!!s.interact));
        ui.undo.disabled=s.busy||s.visual||!s.timeline?.back.length;
        ui.redo.disabled=s.busy||s.visual||!s.timeline?.forward.length;
        ui.status.textContent=s.busy||s.sending?'Saving...':changed?'Unsaved':s.row.draft&&JSON.stringify(s.row.active)!==JSON.stringify(s.row.draft)?'Draft saved':s.row.active?'Code active':'Synced with canvas';
        ui.save.disabled=!!s.sending||s.busy||!changed;
        ui.apply.hidden=!!ui.saver||s.docs.html.getValue().includes('data-ps-native-slot=');
        ui.apply.disabled=s.loading||s.busy||(!changed&&s.row.active&&JSON.stringify(s.row.active)===JSON.stringify(s.row.draft));
        ui.visual.hidden=!s.row.active;
        ui.visual.disabled=!!s.sending||s.busy||changed;
        ui.reset.hidden=!changed;
        ui.reset.disabled=!!s.sending||s.busy;
        ui.count.textContent=cm.lineCount()+(cm.lineCount()===1?' line':' lines');
        ui.copy.disabled=false;
        ui.live.textContent=changed||s.row.draft&&JSON.stringify(s.row.draft)!==JSON.stringify(s.row.active)?'Code draft':s.row.active?'Code active':'Live';
        ui.follow.disabled=changed||!!s.row.draft;
        const label=ui.follow.disabled?(s.visual?'Visual widgets':(s.row.active?'Click a canvas element to edit it':'Draft preview - Apply to activate')):s.label;
        const hint=s.docs.html.getValue().includes('data-ps-native-slot=')?'Save widgets and code together from the top toolbar.':ui.saver&&changed?'Draft autosaves. Publish / Update activates code, including scripts.':!s.row.active&&!s.row.draft&&!changed&&state.tab==='html'?'Paste full HTML to append supported widgets. Existing widgets stay.':label;
        if(hint&&ui.selection.textContent!==hint)ui.selection.textContent=hint;
    }
    function populate(s,data){
        s.docs={};
        for(const k of Object.keys(modes))s.docs[k]=new s.lib.Doc(data[k],modes[k]);
        s.interact=false;
        s.timeline={back:[],forward:[],current:values(s)};
        markSaved(s);s.last='';showSource(true);queuePreview(s);
        if(pendingPick)inspect(pendingPick);else dismissControls();
        if(pendingDrop){
            const job=pendingDrop;pendingDrop=null;
            dropInto(s,job);
        }
    }
    function showSource(force=false){
        const s=session;
        if(!s?.docs)return;
        const doc=s.docs[state.tab];
        if(cm.getDoc()!==doc){
            cm.swapDoc(doc);cm.setOption('screenReaderLabel',state.tab.toUpperCase()+' source');
            cm.refresh();force=true;
        }
        updateBar();
        const query=ui.search.value.toLowerCase();
        let ranges=ui.follow.disabled?[]:state.tab==='html'?selectionIds.flatMap(id=>htmlRanges.get(id)||[]):state.tab==='css'?cssRanges:[];
        if(s.live){
            ranges=[];
            if(state.follow&&selectionIds.length)doc.eachLine(line=>{
                const id=/data-ps-id="([\w-]+)"/.exec(line.text)?.[1];
                if(id&&selectionIds.includes(id)){const n=doc.getLineNumber(line)+1;ranges.push([n,n]);}
            });
        }
        const key=JSON.stringify([state.tab,query,ranges,state.follow]);
        if(!force&&key===s.last)return;
        s.last=key;
        cm.operation(()=>{
            for(const m of s.marks||[])m.clear();
            s.marks=[];
            let first=null;
            if(query){
                doc.eachLine(line=>{
                    const start=line.text.toLowerCase().indexOf(query);
                    if(start<0)return;
                    const pos={line:doc.getLineNumber(line),ch:start};
                    first=first||pos;
                    if(s.marks.length<500)s.marks.push(doc.markText(pos,{...pos,ch:start+query.length},{className:'ps-find'}));
                });
            }else for(const [a,b] of ranges){
                if(a<1||b>doc.lineCount())continue;
                const pos={line:a-1,ch:0};
                first=first||pos;
                s.marks.push(doc.markText(pos,{line:b-1,ch:doc.getLine(b-1).length},{className:'ps-picked'}));
            }
            if(first&&(query||state.follow&&!cm.hasFocus()))cm.scrollIntoView(first,30);
        });
    }
    async function write(op){
        const s=session;
        if(!s?.docs||s.busy||s.loading)return;
        if(s.sending){
            try{await s.sending;}catch{return;}
            if(session!==s||s.busy)return;
        }
        if(snapshot()?.doc.id!==s.id)return message('Document changed. Copy your edits before reopening.');
        const data=values(s);
        if(op==='apply'){
            if(data.html.includes('data-ps-native-slot='))return message('Use Save Draft or Update in the top toolbar to save widgets and code together.');
            if(!data.html.trim()||/<\/style/i.test(data.css)||/<\/script/i.test(data.js))return message('Provide HTML and remove closing style or script tags from CSS and JS.');
            try{if(data.js.trim())new Function(data.js);}catch(e){return message('JavaScript: '+e.message);}
            if(!confirm('Apply static code to #'+s.id+'? Published output changes immediately. Scripts run for visitors. Check for private data and dynamic content first. Visual widgets are retained.'))return;
        }
        if(op==='visual'&&!confirm('Use visual widgets again for #'+s.id+'? Published output changes immediately. Your code draft is kept.'))return;
        s.busy=true;cm.setOption('readOnly',true);updateBar();message('');
        try{
            s.row=await request(s,op,op==='visual'?null:data);
            if(op!=='visual')markSaved(s);
            s.autoDraft=false;
            s.interact=false;s.visual=op==='visual';if(s.visual)dismissControls();queuePreview(s);
            message(op==='visual'?'Visual output restored. Code saved as draft.':op==='draft'?'Draft saved. Output unchanged.':'Code applied.');
        }catch(e){message(e.message);}
        finally{s.busy=false;cm.setOption('readOnly',false);updateBar();}
    }
    // Convert only source we can represent with native controls. Parse inertly and
    // validate the entire fragment before asking the document to add anything.
    function nativeLayout(source){
        const reject=reason=>{throw Error(reason+' Original source kept in Code.');};
        if(source.js?.trim())reject('JavaScript requires Code mode.');
        if(source.html.length+(source.css||'').length>250000)reject('Large fragment.');
        if(/<\s*\/?\s*(?:html|body|head|script|link|template|iframe|object|embed|meta|base)\b|<!--|\[[a-zA-Z][^\]]*\]/i.test(source.html.replace(/<style\b[^>]*>[\s\S]*?<\/style>/gi,'')))reject('Custom markup requires Code mode.');
        const tpl=document.createElement('template');
        tpl.innerHTML=source.html;
        const root=tpl.content,embedded=[];
        for(const stylesheet of root.querySelectorAll('style')){
            if(stylesheet.attributes.length)reject('Custom stylesheet.');
            embedded.push(stylesheet.textContent);stylesheet.remove();
        }
        const css=embedded.concat(source.css||'').join('\n').trim();
        if(/@import|url\s*\(|expression\s*\(|[<>\\]|!important/i.test(css))reject('Complex styles.');
        const styles=new Map(),ids=new Set();
        function assign(n,style,device){
            if(!styles.has(n))styles.set(n,new Map());
            const set=styles.get(n);
            if(!set.has(device))set.set(device,{});
            const out=set.get(device);
            for(const key of style){
                let v=style.getPropertyValue(key).trim();
                if(!v||style.getPropertyPriority(key)||/[<>{};\\]|url\(|var\(|calc\(/i.test(v))reject('Unsupported CSS value.');
                if(key.startsWith('background-')&&key!=='background-color'&&['none','initial','repeat','scroll','padding-box','border-box','auto','0%'].includes(v))continue;
                out[key]=v;
            }
        }
        function rules(sheet,device=''){
            for(const r of sheet.cssRules){
                if(r.type===4&&!device){
                    const m=/^\(max-width:\s*(767|1024)px\)$/.exec(r.conditionText);
                    if(!m)reject('Custom breakpoint.');
                    rules(r,m[1]==='767'?'_mobile':'_tablet');continue;
                }
                if(r.type!==1||r.cssRules?.length||!/^([.#]?[\w-]+)(\s*,\s*[.#]?[\w-]+)*$/.test(r.selectorText))reject('Custom selector.');
                const matched=root.querySelectorAll(r.selectorText);
                if(!matched.length)reject('Unmatched CSS selector.');
                matched.forEach(n=>assign(n,r.style,device));
            }
        }
        if(css){
            const sheet=new CSSStyleSheet();sheet.replaceSync(css);
            if(!sheet.cssRules.length||!css.endsWith('}'))reject('Incomplete CSS.');
            rules(sheet);
        }
        const uid=()=>crypto.getRandomValues(new Uint32Array(1))[0].toString(16).padStart(8,'0').slice(0,7);
        const plain=v=>escapeField(v.trim()).replaceAll('[','&#91;').replaceAll(']','&#93;');
        function address(v,image=false){
            const value=(v||'').trim();
            if(!value||/[\x00-\x20<>"'\\]/.test(value)||/^\/\//.test(value))reject('Invalid URL.');
            const parsed=new URL(value,location.origin+'/');
            if(!(image?['http:','https:']:['http:','https:','mailto:','tel:']).includes(parsed.protocol))reject('Unsupported URL.');
            return value;
        }
        function measure(v,signed=false){
            const m=/^(-?\d+(?:\.\d+)?)(px|%|em|rem|vw|vh)?$/.exec(v);
            if(!m||!m[2]&&+m[1]||!signed&&+m[1]<0||Math.abs(+m[1])>5000)reject('Unsupported dimension.');
            return {size:+m[1],unit:m[2]||'px',sizes:[]};
        }
        function color(v){
            const m=/^rgb\((\d+),\s*(\d+),\s*(\d+)\)$/.exec(v);
            if(m)return '#'+m.slice(1).map(x=>(+x).toString(16).padStart(2,'0')).join('');
            if(/^#[a-f0-9]{3,8}$/i.test(v)||/^[a-z]+$/i.test(v)&&CSS.supports('color',v))return v;
            reject('Unsupported color.');
        }
        function design(n,type,settings){
            const box=type==='container',btn=type==='button',prefix=box?'':'_';
            if(n.style.length)assign(n,n.style,'');
            for(const [device,props] of styles.get(n)||[]){
                const set=(k,v)=>{settings[k+device]=v;};
                for(const [k,v] of Object.entries(props)){
                    if(/^(padding|margin)-|^border-.*-radius$/.test(k))continue;
                    if(k==='display'&&box&&['block','flex'].includes(v)){if(v==='flex'&&!props['flex-direction'])set('flex_direction','row');}
                    else if(k==='flex-direction'&&box)set('flex_direction',v);
                    else if(k==='justify-content'&&box)set('flex_justify_content',v);
                    else if(k==='align-items'&&box)set('flex_align_items',v);
                    else if(k==='flex-wrap'&&box)set('flex_wrap',v);
                    else if(box&&['row-gap','column-gap'].includes(k)){
                        const row=measure(props['row-gap']||'0'),col=measure(props['column-gap']||'0');
                        if(col.unit!==row.unit)reject('Mixed gap units.');
                        set('flex_gap',{...row,row:String(row.size),column:String(col.size),isLinked:row.size===col.size});
                    }
                    else if(k==='color'&&!device&&['heading','button','text-editor'].includes(type))settings[btn?'button_text_color':type==='heading'?'title_color':'text_color']=color(v);
                    else if(k==='background-color'&&!device){
                        const bg=box||btn?'background_':'_background_';
                        settings[bg+'background']='classic';settings[bg+'color']=color(v);
                    }
                    else if(k==='font-size'&&!box&&type!=='image'){
                        settings.typography_typography='custom';set('typography_font_size',measure(v));
                    }
                    else if(k==='font-weight'&&!device&&!box&&type!=='image'){
                        settings.typography_typography='custom';settings.typography_font_weight=v;
                    }
                    else if(k==='text-align'&&!box)set('align',v);
                    else if(k==='width'&&(box||type==='image'))set('width',measure(v));
                    else reject('CSS '+k+' needs Code mode.');
                }
                for(const key of ['padding','margin','radius']){
                    const sides=['top','right','bottom','left'];
                    const names=key==='radius'?['top-left','top-right','bottom-right','bottom-left'].map(x=>'border-'+x+'-radius'):sides.map(x=>key+'-'+x);
                    if(!names.some(x=>props[x]))continue;
                    const values=names.map(x=>props[x]?measure(props[x],key==='margin'):null);
                    const unit=values.find(Boolean).unit;
                    if(values.some(x=>x&&x.unit!==unit))reject('Mixed spacing units.');
                    const dims={unit,isLinked:values.every(x=>x?.size===values[0]?.size)};
                    sides.forEach((x,i)=>dims[x]=values[i]?String(values[i].size):'');
                    set(key==='radius'?(box||btn||type==='image'?'border_radius':'_border_radius'):key==='padding'&&btn?'text_padding':prefix+key,dims);
                }
            }
        }
        let count=0;
        function convert(node,depth){
            if(++count>160||depth>12)reject('Large layout.');
            const tag=node.localName;
            const box=['div','section','article','header','footer','main','nav','aside'].includes(tag);
            const kind=box?'container':/^h[1-6]$/.test(tag)?'heading':tag==='p'?'text-editor':['button','a'].includes(tag)?'button':tag==='img'?'image':'';
            if(!kind||node.namespaceURI!=='http://www.w3.org/1999/xhtml')reject('Custom '+tag+' element.');
            const allowed={a:['href','target'],img:['src','alt'],button:['type']};
            for(const attr of node.getAttributeNames())if(!['class','id','style',...(allowed[tag]||[])].includes(attr))reject('Custom attribute '+attr+'.');
            const settings={},elements=[];
            if(node.hasAttribute('style')&&(!node.style.length||/[<>\\]|url\s*\(/i.test(node.getAttribute('style'))))reject('Custom inline style.');
            if(node.id){
                if(!/^[a-zA-Z][\w-]*$/.test(node.id)||ids.has(node.id))reject('Invalid or duplicate ID.');
                ids.add(node.id);settings._element_id=node.id;
            }
            if(node.className){
                if(!/^[\w\s-]+$/.test(node.className)||[...node.classList].some(c=>/^(pagesathi-|e-con)/.test(c)))reject('Builder-specific classes.');
                settings[box?'css_classes':'_css_classes']=node.className;
            }
            if(box){
                Object.assign(settings,{content_width:'full',flex_direction:'column',html_tag:tag});
                if(!node.children.length||Array.from(node.childNodes).some(el=>el.nodeType===3&&el.textContent.trim()))reject('Mixed container text.');
                for(const child of node.children)elements.push(convert(child,depth+1));
            }else{
                if(node.children.length)reject('Nested widget markup.');
                const text=plain(node.textContent);
                if(!text&&kind!=='image')reject('Empty widget.');
                if(kind==='heading')Object.assign(settings,{title:text,header_size:tag});
                if(kind==='text-editor')settings.editor='<p>'+text+'</p>';
                if(kind==='button'){
                    if(tag==='button'&&node.getAttribute('type')&&!['button'].includes(node.type))reject('Form action.');
                    if(node.target&&!['_self','_blank'].includes(node.target))reject('Custom link target.');
                    settings.text=text;
                    settings.link={url:tag==='a'?address(node.getAttribute('href')):'',is_external:node.target==='_blank'?'on':''};
                }
                if(kind==='image'){
                    settings.image={url:address(node.getAttribute('src'),true),id:'',alt:plain(node.alt)};
                    settings.image_size='full';
                }
            }
            design(node,kind,settings);
            return {id:uid(),elType:box?'container':'widget',...(!box?{widgetType:kind}:{}),settings,elements};
        }
        if(!root.children.length||Array.from(root.childNodes).some(el=>el.nodeType===3&&el.textContent.trim()))reject('Expected a section or widget.');
        const children=Array.from(root.children,n=>convert(n,1));
        return children.length===1&&children[0].elType==='container'?children[0]:
            {id:uid(),elType:'container',settings:{content_width:'full',flex_direction:'column'},elements:children};
    }
    // Native documents stay in the builder. Only explicitly represented fields
    // participate in a diff. Everything else (including dynamic settings) stays put.
    function visualSource(data){
        const lines=[],rules=[],map=new Map();
        function walk(m,parent,depth){
            const s=m.settings||{},id=m.id,type=m.elType==='container'?'container':m.widgetType;
            const pad='  '.repeat(depth),attr=v=>escapeField(String(v||''));
            const token='data-ps-id="'+id+'"';
            const item={id,parent,type,settings:s,line:lines.length};
            map.set(id,item);
            const text=String(type==='heading'?s.title??'':type==='button'?s.text??'':s.editor??'');
            const active=!!(s.__dynamic__&&Object.keys(s.__dynamic__).length);
            const tag=/^h[1-6]$/.test(s.header_size)?s.header_size:'h2';
            const label=v=>v.replace(/</g,'&lt;').replace(/>/g,'&gt;');
            let html;
            if(type==='container'){
                const box=/^(section|article|header|footer|main|nav|aside)$/.test(s.html_tag)?s.html_tag:'div';
                lines.push(pad+'<'+box+' '+token+'>');
                for(const child of m.elements||[])walk(child,id,depth+1);
                lines.push(pad+'</'+box+'>');
            }else{
                if(!active){
                    if(type==='heading'&&!text.includes('<'))html='<'+tag+' '+token+'>'+label(text)+'</'+tag+'>';
                    if(type==='text-editor'&&/^(?:<p>[^<>]*<\/p>|[^<>]*)$/.test(text.trim()))html='<p '+token+'>'+text.trim().replace(/^<p>|<\/p>$/g,'')+'</p>';
                    if(type==='button'&&!text.includes('<'))html='<a '+token+' href="'+attr(s.link?.url)+'">'+label(text)+'</a>';
                    if(type==='image')html='<img '+token+' src="'+attr(s.image?.url)+'" alt="'+attr(s.image?.alt)+'">';
                }
                item.locked=!html;
                lines.push(pad+(html||'<ps-widget '+token+' type="'+attr(type||m.elType)+'"></ps-widget>'));
            }
            if(item.locked)return;
            const prefix=type==='container'?'':'_',btn=type==='button';
            for(const [suffix,bp] of [['',0],['_tablet',1024],['_mobile',767]]){
                const props=[];
                const put=(k,v)=>{if(v!==''&&v!=null&&/^[\w#%.,() -]+$/.test(String(v)))props.push('  '+k+': '+v+';');};
                if(!bp){
                    put('color',s[btn?'button_text_color':type==='heading'?'title_color':'text_color']);
                    put('background-color',s[type==='container'||btn?'background_color':'_background_color']);
                    put('font-weight',s.typography_font_weight);
                }
                const size=s['typography_font_size'+suffix];
                if(size?.size!==''&&size?.size!=null)put('font-size',size.size+size.unit);
                if(type==='container'){
                    put('flex-direction',s['flex_direction'+suffix]);
                    put('align-items',s['flex_align_items'+suffix]);
                    put('justify-content',s['flex_justify_content'+suffix]);
                }else put('text-align',s['align'+suffix]);
                for(const k of ['padding','margin','border-radius']){
                    const field=k==='border-radius'?(btn||type==='container'||type==='image'?'border_radius':'_border_radius'):btn&&k==='padding'?'text_padding':prefix+k;
                    const dim=s[field+suffix];
                    if(dim&&['top','right','bottom','left'].every(side=>dim[side]!==''&&dim[side]!=null))put(k,['top','right','bottom','left'].map(side=>dim[side]+dim.unit).join(' '));
                }
                if(!bp||props.length){
                    const rule='[data-ps-id="'+id+'"] {\n'+props.join('\n')+'\n}';
                    rules.push(bp?'@media (max-width: '+bp+'px) {\n'+rule+'\n}':rule);
                }
            }
        }
        for(const m of data)walk(m,'',0);
        return {map,html:lines.join('\n'),css:rules.join('\n\n'),js:'',key:JSON.stringify(data)};
    }
    function liveSettings(css,live){
        const out=new Map(),sheet=new CSSStyleSheet();
        if(!css.trim())return out;
        for(const block of css.matchAll(/\{([^{}]*)\}/g)){
            for(const entry of block[1].split(';').map(x=>x.trim()).filter(Boolean)){
                const i=entry.indexOf(':');
                if(i<1||!CSS.supports(entry.slice(0,i).trim(),entry.slice(i+1).trim()))throw Error('Finish the CSS value before syncing.');
            }
        }
        if(!css.trim().endsWith('}')||/[{}]/.test(css.replace(/\{[^{}]*\}/g,'').replace(/\{[^{}]*\}/g,'')))throw Error('Finish the CSS rule.');
        sheet.replaceSync(css);
        let count=0;
        function visit(rules,bp){
            for(const rule of rules){
                if(rule.type===4&&!bp&&/^\(max-width: (767|1024)px\)$/.test(rule.conditionText)){visit(rule.cssRules,rule.conditionText);continue;}
                const id=/^\[data-ps-id="([\w-]+)"\]$/.exec(rule.selectorText)?.[1],m=live.map.get(id);
                if(!m||m.locked||!rule.style||rule.cssRules?.length)throw Error('Use the widget selectors shown in CSS.');
                count++;if(!rule.style.length)continue;
                const tag=({heading:'h2','text-editor':'p',container:'div',button:'button',image:'img'})[m.type];
                const html=tag==='div'?'<div><p>x</p></div>':tag==='img'?'<img src="/image">':'<'+tag+'>x</'+tag+'>';
                const body=tag+'{'+rule.style.cssText+'}';
                const box=nativeLayout({html,css:bp?'@media '+bp+'{'+body+'}':body});
                const settings=m.type==='container'?box.settings:box.elements[0].settings;
                const target=out.get(id)||{};
                for(const [key,v] of Object.entries(settings)){
                    if(['editor','header_size','html_tag','title','link','image','image_size','text','content_width'].includes(key))continue;
                    if(key==='flex_direction'&&(!rule.style.flexDirection||bp))continue;
                    target[key]=v;
                }
                out.set(id,target);
            }
        }
        visit(sheet.cssRules,'');
        if(!count)throw Error('Finish the CSS rule.');
        return out;
    }
    function livePlan(live,draft){
        const invalid=()=>{throw Error('Finish the HTML and keep existing data-ps-id values.');};
        if(draft.js.trim())throw Error('JavaScript requires custom code mode.');
        const changes=new Map(),seen=new Set(),add=[],remove=[];
        const put=(id,k,v)=>{const fields=changes.get(id)||{};fields[k]=v;changes.set(id,fields);};
        if(draft.css!==live.css){
            const was=liveSettings(live.css,live),next=liveSettings(draft.css,live);
            for(const id of live.map.keys()){
                const a=was.get(id)||{},b=next.get(id)||{};
                for(const key of new Set([...Object.keys(a),...Object.keys(b)])){
                    if(JSON.stringify(a[key])!==JSON.stringify(b[key]))put(id,key,b[key]??'');
                }
            }
        }
        if(draft.html===live.html)return {changes,add,remove};
        if(/<!--|<\s*(script|style|iframe|link|meta|template|object)\b/i.test(draft.html))invalid();
        const tokens=htmlTokens(draft.html),stack=[];
        for(const t of tokens){
            if(!t.tag)continue;
            if(t.closing){if(stack.pop()!==t.tag)invalid();}
            else if(t.tag!=='img')stack.push(t.tag);
        }
        if(stack.length)invalid();
        const parse=html=>{const t=document.createElement('template');t.innerHTML=html;return t.content;};
        const prev=parse(live.html),root=parse(draft.html);
        function walk(parent,pid){
            if(Array.from(parent.childNodes).some(n=>n.nodeType===3&&n.textContent.trim()))invalid();
            for(const [at,node] of Array.from(parent.children).entries()){
                const id=node.getAttribute('data-ps-id'),tag=node.localName;
                if(id===null){
                    if(node.querySelector('[data-ps-id]'))invalid();
                    const box=nativeLayout({html:node.outerHTML});
                    add.push({pid,at,model:pid&&tag!=='div'&&box.elements.length===1&&box.elements[0].elType==='widget'&&!['section','main','nav','header','footer','article','aside'].includes(tag)?box.elements[0]:box});
                    continue;
                }
                const m=live.map.get(id);
                if(!m||seen.has(id)||m.parent!==pid)invalid();
                seen.add(id);
                const old=prev.querySelector('[data-ps-id="'+id+'"]');
                if(m.locked){if(node.outerHTML!==old.outerHTML)invalid();continue;}
                if(node.getAttributeNames().some(k=>!old.hasAttribute(k)))invalid();
                if(m.type==='container'){
                    if(!/^(div|article|section|header|footer|main|nav|aside)$/.test(tag))invalid();
                    if(tag!==old.localName)put(id,'html_tag',tag);
                    walk(node,id);continue;
                }
                if(node.children.length)invalid();
                if(tag!==old.localName){
                    if(m.type!=='heading'||!/^h[1-6]$/.test(tag))invalid();
                    put(id,'header_size',tag);
                }
                if(node.textContent!==old.textContent){
                    const value=escapeField(node.textContent).replaceAll('[','&#91;').replaceAll(']','&#93;');
                    if(m.type==='heading')put(id,'title',value);
                    if(m.type==='button')put(id,'text',value);
                    if(m.type==='text-editor')put(id,'editor','<p>'+value+'</p>');
                }
                if(m.type==='button'||m.type==='image'){
                    const image=m.type==='image',attr=image?'src':'href',key=image?'image':'link';
                    const url=node.getAttribute(attr)||'',v={...m.settings[key]};
                    if(url!==old.getAttribute(attr)){
                        if(url&&(!/^(https?:\/\/|\/(?!\/)|#|mailto:|tel:|\.{1,2}\/)/i.test(url)||/[\s<>"'\\]/.test(url)))throw Error('Check the URL.');
                        v.url=url;if(image)v.id='';
                        put(id,key,v);
                    }
                    if(image&&old.getAttribute('alt')!==node.getAttribute('alt')){v.alt=escapeField(node.getAttribute('alt')||'');put(id,key,v);}
                }
            }
        }
        walk(root,'');
        if([...live.map.keys()].filter(id=>seen.has(id)).join()!==[...seen].join())throw Error('Use the canvas to reorder widgets.');
        for(const [id,m] of live.map)if(!seen.has(id)&&(!m.parent||seen.has(m.parent)))remove.push(id);
        if(remove.length&&add.length)throw Error('Keep widget IDs. Add and delete in separate edits.');
        if(remove.length&&draft.html.trim()===''&&live.map.size>1)throw Error('Use the Navigator to clear the whole layout.');
        return {changes,add,remove};
    }
    function renderLive(s,snap,force=false){
        if(!snap||snap.doc.id!==s.id||s.nativeBusy||s.pending&&!force)return;
        const key=JSON.stringify(snap.data);
        if(!force&&s.live?.key===key){showSource();return;}
        const layout=visualSource(snap.data);
        const cursor=s.docs?cm.getCursor():null,scroll=s.docs?cm.getScrollInfo():null;
        s.live=layout;s.pending=false;s.visual=false;
        if(state.tab==='js')state.tab='html';
        syncControls();clearSurface();
        if(!s.docs)populate(s,layout);
        else{
            s.replaying=true;
            try{
                for(const k of Object.keys(modes))if(s.docs[k].getValue()!==layout[k])s.docs[k].setValue(layout[k]);
                markSaved(s);s.last='';showSource(true);
                if(cursor){cm.setCursor(cursor);cm.scrollTo(scroll.left,scroll.top);}
            }finally{s.replaying=false;}
        }
        cm.setOption('readOnly',false);message('');
    }
    async function flushNative(s){
        clearTimeout(s.wait);
        if(session!==s||!s.live||!s.pending||s.nativeBusy)return;
        const snap=snapshot();
        if(snap?.doc.id!==s.id||JSON.stringify(snap.data)!==s.live.key){
            message('Widgets changed elsewhere. Reset to reload the canvas before editing.');return;
        }
        let group;
        try{
            const draft=values(s),{changes,add,remove}=livePlan(s.live,draft);
            const targets=new Map([['',snap.doc.container]]);
            function visit(item){for(const child of item.children||[]){targets.set(child.id,child);visit(child);}}
            visit(snap.doc.container);
            if([...changes.keys(),...remove,...add.map(a=>a.pid)].some(id=>!targets.has(id)))throw Error('Wait for the canvas to load.');
            s.nativeBusy=true;
            if(add.length+remove.length+(changes.size?1:0)>1)group=$e.internal('document/history/start-log',{type:'change',title:'Edit code'});
            if(changes.size)await $e.run('document/elements/settings',{containers:Array.from(changes.keys(),id=>targets.get(id)),settings:Object.fromEntries(changes),isMultiSettings:true,options:{external:true}});
            for(const id of remove)await $e.run('document/elements/delete',{container:targets.get(id)});
            for(const {pid,model,at} of add){
                const result=await $e.run('document/elements/create',{container:targets.get(pid),model,options:{edit:false,at}});
                if(!result)throw Error('The destination cannot accept this widget.');
            }
            if(session!==s)return;
            const next=snapshot();
            if(next?.doc.id!==s.id)return;
            if(!add.length&&!remove.length&&draft.html===s.docs.html.getValue()&&draft.css===s.docs.css.getValue()){
                s.live={...visualSource(next.data),...draft};
                s.pending=false;markSaved(s);message('');updateBar();
            }else if(draft.html===s.docs.html.getValue()&&draft.css===s.docs.css.getValue()){
                s.nativeBusy=false;renderLive(s,next,true);
            }else{
                s.live={...visualSource(next.data),...draft};
                s.wait=setTimeout(()=>flushNative(s),180);
            }
        }catch(e){if(session===s)message(e.message||'Incomplete code.');}
        finally{
            if(group)$e.internal('document/history/end-log',{id:group});
            s.nativeBusy=false;
        }
    }
    function liveHistory(redo){
        const s=session;
        if(!s?.live||s.nativeBusy)return;
        clearTimeout(s.wait);
        if(s.pending){renderLive(s,snapshot(),true);return;}
        window.$e.run('document/history/'+(redo?'redo':'undo'));
        schedule();
    }
    function backupKey(id){return 'pagesathi.paste.v1:'+location.pathname+':'+id;}
    function originalSource(id){
        try{
            const source=JSON.parse(sessionStorage.getItem(backupKey(id))||'null');
            if(!source||!Object.keys(modes).every(k=>typeof source[k]==='string'))return null;
            return {html:source.html,css:source.css,js:source.js};
        }catch(_){return null;}
    }
    function restoreSource(){
        const s=session,source=originalSource(s?.id);
        if(!source||!s?.docs||s.busy||s.loading)return;
        if(!confirm('Load the original paste into Code? Unsaved code edits will be replaced. Native widgets remain in the document.'))return;
        if(s.live){s.live=null;s.custom=true;s.pending=false;clearTimeout(s.wait);}
        const t=s.timeline;
        t.back.push(t.current);t.current=source;t.forward=[];t.origin=null;
        s.replaying=true;
        try{for(const k of Object.keys(modes))s.docs[k].setValue(source[k]);}
        finally{s.replaying=false;}
        s.visual=false;s.interact=false;dismissControls();
        state.tab='html';syncControls();showSource(true);queuePreview(s);
        sourceModified();
        message('Original paste restored in Code. Use Reset to return to the saved source.');
    }
    async function importWidgets(s,source,model){
        const doc=window.pagesathi?.documents?.getCurrent();
        if(s!==session||s.busy||s.loading||doc?.id!==s.id||!doc.container||!window.$e?.run)return;
        if(s.row.active){message('Active code overrides widgets. Use visual first to switch output.');return;}
        const old=originalSource(s.id);
        const canvas=document.querySelector('#pagesathi-preview-iframe')?.contentDocument;
        const repeatsId=item=>(item.settings?._element_id&&canvas?.getElementById(item.settings._element_id))||item.elements?.some(repeatsId);
        if(repeatsId(model)){
            s.docs.html.setValue(source.html);
            message('An ID already exists on this page. Original HTML kept in Code.');return;
        }
        try{
            sessionStorage.setItem(backupKey(s.id),JSON.stringify(source));
        }catch(_){message('Unable to back up this paste. Keep a copy before importing.');return;}
        s.busy=true;cm.setOption('readOnly',true);updateBar();
        try{
            const created=await window.$e.run('document/elements/create',{container:doc.container,model,options:{edit:false}});
            if(!created)throw Error('Could not add native widgets.');
            if(session!==s||window.pagesathi.documents.getCurrent()?.id!==s.id)return;
            s.busy=false;
            chooseCanvas(s);
            // The insertion is one native history action. Never publish here.
            markSaved(s);
            if(s.live){
                const current=snapshot();
                if(current?.doc.id===s.id)renderLive(s,current,true);
            }else setOpen(false);
            const item=Array.from(doc.container.children||[]).find(c=>c.id===model.id)||created;
            const first=item.children?.[0]||item;
            try{
                if(first?.model)window.$e.run('document/elements/select',{container:first,append:false});
                first?.view?.el?.scrollIntoView({block:'center'});
            }catch(_){/* The native editor may still be mounting. */}
        }catch(e){
            if(session!==s)return;
            if(old)sessionStorage.setItem(backupKey(s.id),JSON.stringify(old));
            if(s.docs.html.getValue()!==source.html)s.docs.html.setValue(source.html);
            message('Native insertion unavailable. Your HTML is in Code.');
        }finally{
            s.busy=false;
            if(session===s){cm.setOption('readOnly',false);updateBar();}
        }
    }
    function nativePaste(e){
        const s=session;
        if(!e.isTrusted||!codeVisible()||!s?.docs||s.busy||s.loading||state.tab!=='html'||s.row.active||
            !window.pagesathi?.documents?.getCurrent()?.container||!window.$e?.run)return;
        const doc=s.docs.html,text=e.clipboardData?.getData('text/plain')||'';
        if(!/^\s*</.test(text)||!text.trim().endsWith('>')||doc.listSelections().length!==1)return;
        if(doc.getValue().trim()&&doc.getSelection()!==doc.getValue())return;
        if(s.docs.js.getValue().trim()||s.interact||s.pending||text.includes('data-ps-id='))return;
        const source={html:text,css:s.docs.css.getValue(),js:s.docs.js.getValue()};
        // Renderer CSS belongs to the existing page, not to the pasted fragment.
        if(s.live||!s.row.draft&&s.base?.css===source.css)source.css='';
        if(s.row.draft&&s.row.draft.html===text&&s.row.draft.js)return;
        let model;
        try{model=nativeLayout(source);}
        catch(error){
            if(s.live){
                s.live=null;s.custom=true;s.pending=false;
                s.docs.css.setValue('');s.base={html:'',css:'',js:''};
            }
            setTimeout(()=>{if(session===s)message(error.message);},60);return;
        }
        e.stopImmediatePropagation();e.preventDefault();
        void importWidgets(s,source,model);
    }
    function scheduleDraft(s){
        if(!s?.timeline||s.live||s.visual)return;
        clearTimeout(s.draftTimer);
        s.draftTimer=setTimeout(()=>saveCodeDraft(s),1500);
    }
    async function saveCodeDraft(s){
        if(session!==s||s.live||s.visual||s.loading||!dirty(s)||snapshot()?.doc.id!==s.id)return;
        if(s.sending||s.busy){scheduleDraft(s);return;}
        const data=values(s);
        s.sending=request(s,'draft',data);
        updateBar();
        try{
            const row=await s.sending;
            if(session!==s)return;
            s.row=row;
            s.saved=data;
            s.autoDraft=true;
            if(dirty(s))scheduleDraft(s);
        }catch(e){
            if(session===s)message('Autosave failed. Keep this tab open. '+e.message);
        }finally{
            s.sending=null;
            if(session===s)updateBar();
        }
    }
    function sourceModified(){
        if(session?.docs&&!session.live&&session.docs.html.getValue().trim()&&dirty(session))chooseCanvas(session);
        scheduleDraft(session);
        window.$e?.internal?.('document/save/set-is-modified',{status:true});
    }
    // If the previous request took longer than the debounce, the native timer
    // may have fired while saves were locked. Schedule the newer edits again.
    let observedSaver;
    function watchNativeSaves(){
        const saver=window.pagesathi?.saver;
        if(!saver?.on||observedSaver===saver)return;
        observedSaver=saver;
        saver.on('after:save',()=>{
            const doc=window.pagesathi.documents.getCurrent();
            if(doc?.editor?.isChangedDuringSave&&doc.editor.isChanged){
                window.$e?.components?.get?.('document/save')?.startAutoSave?.(doc);
            }
        });
    }
    window.addEventListener('load',watchNativeSaves,{once:true});
    watchNativeSaves();
    function bindSourceSave(){
        watchNativeSaves();
        const saver=window.pagesathi?.saver;
        if(!saver?.on||!window.$e?.internal||ui.saver===saver)return;
        ui.saver=saver;
        let saving=null;
        saver.on('before:save',args=>{
            saving=null;
            const s=session,doc=window.pagesathi.documents.getCurrent();
            if(!s?.docs||s.id!==doc?.id||args?.document&&args.document!==doc||s.busy||(!dirty(s)&&!s.autoDraft&&!s.sending))return;
            if(s.live){
                if(s.pending||s.nativeBusy)message('Changes still pending. Finish code edits and save again.');
                return;
            }
            if(!['publish','draft','private','pending'].includes(args?.status))return;
            saving={s,data:values(s),status:args.status};
        });
        saver.on('after:saveError',()=>{saving=null;});
        const finish=async status=>{
            const job=saving;saving=null;
            if(!job||job.status!==status)return;
            const {s,data}=job;
            if(s.sending){
                try{await s.sending;}catch{return;}
            }
            if(session!==s||s.id!==window.pagesathi.documents.getCurrent()?.id||s.busy||s.live)return;
            if(JSON.stringify(values(s))!==JSON.stringify(data)){sourceModified();message('Newer code edits still need saving.');return;}
            const op=status==='publish'||!s.row.published&&status==='draft'?'apply':'draft';
            if(op==='apply'){
                if(!data.html.trim()||/<\/style/i.test(data.css)||/<\/script/i.test(data.js)){
                    sourceModified();message('Page saved, but code was not saved. Check HTML, CSS and JS.');return;
                }
                try{if(data.js.trim())new Function(data.js);}
                catch(e){sourceModified();message('Page saved, but JavaScript needs correction: '+e.message);return;}
            }
            s.busy=true;cm.setOption('readOnly',true);updateBar();
            try{
                s.row=await request(s,op,data);markSaved(s);s.autoDraft=false;
                message(op==='apply'?'Page and code saved.':'Code draft saved. Published code unchanged.');
            }catch(e){sourceModified();message('Page saved, but code save failed: '+e.message);}
            finally{s.busy=false;cm.setOption('readOnly',false);updateBar();}
        };
        for(const status of ['draft','publish','private','pending'])saver.on('after:save:'+status,()=>void finish(status));
    }
    function setupSource(q){
        bindSourceSave();
        if(!config)return;
        ui.live=q('.ps-code-live');
        ui.interact=button('Toggle interaction test','Test interactions',()=>{
            const s=session;
            if(!s?.docs||s.busy||s.visual)return;
            dismissControls();s.interact=!s.interact;
            clearSurface();queuePreview(s);updateBar();
            message(s.interact?'Interaction test in sandbox. Links and form submissions stay blocked.':'');
        });
        ui.interact.hidden=true;
        q('.ps-code-scope-label').replaceWith(ui.interact);
        ui.layers=document.createElement('select');
        ui.layers.setAttribute('aria-label','Select a code element');
        ui.layers.style.cssText='width:100%;margin-top:8px;border:1px solid #cad6e2;border-radius:6px;padding:6px 10px;font-size:13px;background:white;color:#15304c';
        ui.layers.hidden=true;
        q('.ps-code-context').append(ui.layers);
        setupLayout(q);
        ui.layers.onchange=()=>{
            const s=session,index=Number(ui.layers.value);
            if(!ui.layers.value||!s?.docs||s.busy||s.visual||s.interact)return;
            const html=s.docs.html.getValue();
            if(ui.layers.html!==html){message('Updating element list. Please select again.');return;}
            if(surface?.id===s.id&&surface.html===html)surface.port.postMessage({selectIndex:index});
            else inspect({id:s.id,html,index,styles:{}});
        };

        q('.ps-code-badge').remove();ui.status.nextElementSibling.remove();
        ui.lines.remove();
        const lib=window.wp?.CodeMirror||window.CodeMirror;
        if(!lib){message('WordPress CodeMirror unavailable. Reload the editor.');return;}
        cm=lib(ui.source,{lineNumbers:true,lineWrapping:state.wrap,readOnly:true,indentUnit:2,matchBrackets:true});
        cm.getWrapperElement().addEventListener('paste',nativePaste,true);
        cm.on('blur',()=>{
            if(session?.live&&session.pending&&!session.nativeBusy)void flushNative(session);
        });
        ui.custom=button('Open static code preview','Custom code',()=>{
            const s=session;
            if(!s?.live||s.pending)return;
            s.live=null;s.custom=true;s.key=null;s.docs=null;
            refresh();
        });
        ui.custom.hidden=true;q('.ps-code-footer').append(ui.custom);
        ui.restorePaste=button('Restore last paste from this browser tab','Original paste',restoreSource);
        ui.restorePaste.hidden=true;
        q('.ps-code-footer').append(ui.restorePaste);
        cm.on('change',(_,event)=>{
            if(session?.replaying)return;
            if(!session?.docs)return;
            if(session.live){
                const s=session;
                s.pending=true;clearTimeout(s.wait);message('');updateBar();
                s.wait=setTimeout(()=>flushNative(s),260);return;
            }
            remember(session,writingControl?session.controlOrigin:event.origin==='+input'?'typing-'+state.tab:null);
            if(!writingControl){dismissControls();session.interact=false;}
            session.visual=false;sourceModified();message('');showSource();queuePreview(session);
        });
        cm.getWrapperElement().addEventListener('keydown',e=>{
            if(e.key!=='Escape')e.stopPropagation();
            if((e.ctrlKey||e.metaKey)&&e.key.toLowerCase()==='s'){e.preventDefault();if(session?.live){
                const s=session;
                void flushNative(s).then(()=>{if(session===s&&!s.pending&&!s.nativeBusy)window.$e.run('document/save/draft');});
            }else if(ui.saver)window.$e.run('document/save/draft');else write('draft');}
        });
        new ResizeObserver(()=>{if(state.open){cm.refresh();fitSurface();}}).observe(ui.source);
        q('.ps-code-footer').append(
            ui.undo=button('Undo code edit','Undo',()=>replay(false)),
            ui.redo=button('Redo code edit','Redo',()=>replay(true)),
            ui.reset=button('Discard changes','Reset',()=>{if(session?.live){renderLive(session,snapshot(),true);return;}if(!session.sending&&!session.busy&&confirm('Discard unsaved edits?')){populate(session,session.row.draft||session.row.active||session.base);message('');}}),
            ui.visual=button('Restore visual widgets','Use visual',()=>write('visual')),
            ui.save=button('Save code draft','Save draft',()=>{
                if(ui.saver&&session?.docs?.html.getValue().includes('data-ps-native-slot='))window.$e.run('document/save/draft');
                else write('draft');
            }),
            ui.apply=button('Apply code','Apply',()=>write('apply'),'ps-apply'));
        ui.undo.disabled=ui.redo.disabled=true;
        panel.addEventListener('keydown',e=>{
            if(!e.target.closest('.CodeMirror')||!(e.ctrlKey||e.metaKey)||!['z','y'].includes(e.key.toLowerCase()))return;
            e.preventDefault();e.stopPropagation();replay(e.shiftKey||e.key.toLowerCase()==='y');
        },true);
        ui.reset.hidden=ui.visual.hidden=true;ui.save.disabled=ui.apply.disabled=true;
        window.addEventListener('beforeunload',e=>{if(session?.sending||session?.busy||dirty(session)){e.preventDefault();e.returnValue='';}});
    }
    async function syncSource(snap){
        const id=snap.doc.id;
        if(!session||session.id!==id){
            if(session?.sending||session?.busy||dirty(session)){message('Document changed. Copy or reset edits for #'+session.id+' first.');return;}
            if(surface?.id!==id){clearSurface();dismissControls();}
            const s=session={id,lib:window.wp?.CodeMirror||window.CodeMirror};
            cm.setOption('readOnly',true);cm.swapDoc(new s.lib.Doc(''));
            ui.save.disabled=ui.apply.disabled=true;ui.visual.hidden=ui.reset.hidden=true;
            ui.layout.hidden=true;ui.status.textContent='Loading...';message('');
            try{
                s.row=await request(s,'read');
                s.blankPage=!!s.row.pageLayout?.blank;
                if(session!==s||snapshot()?.doc.id!==id)return;
                refresh();
            }catch(e){if(session===s)message(e.message,true);}
            return;
        }
        const s=session;
        if(!s.row)return;
        bindSourceSave();
        if(!s.custom&&!s.row.draft&&!s.row.active&&window.$e?.run){
            renderLive(s,snap);return;
        }
        if(!s.row.draft&&!s.row.active&&!dirty(s)&&surface)clearSurface();
        if(s.docs && (s.row.draft || dirty(s)) && !s.busy){showSource();return;}
        if(s.row.draft||s.row.active){
            if(!s.docs){
                populate(s,s.row.draft||s.row.active);
                if(s.row.draft?.html.includes('data-ps-native-slot=')&&JSON.stringify(s.row.draft)!==JSON.stringify(s.row.active))s.autoDraft=true;
                cm.setOption('readOnly',false);}
            else showSource();
            return;
        }
        if(s.busy||dirty(s)){showSource();return;}
        const payload={document_id:id,scope:'full',elements:JSON.stringify(snap.data)};
        const key=JSON.stringify(payload);
        if(key===s.key){showSource();return;}
        s.key=key;s.loading=true;ui.apply.disabled=true;cm.setOption('readOnly',true);ui.status.textContent='Syncing...';
        const fail=()=>{if(session===s&&s.key===key){ui.status.textContent='Sync failed';message('Unable to load canvas source.',true);}};
        const ajax=window.pagesathiCommon?.ajax;
        if(!ajax)return fail();
        ajax.addRequest('pagesathi_code_view_render',{data:payload,error:fail,success:result=>{
            if(session!==s||s.key!==key||snapshot()?.doc.id!==id)return;
            const formatted=formatHTML(result.html||'',id);
            htmlRanges=formatted.ranges;
            s.base={html:formatted.source,css:compiledCSS(snap).source,js:''};
            s.loading=false;populate(s,s.base);cm.setOption('readOnly',false);message('');
        }});
    }
    function createPanel() {
        if (panel) return;
        panel = document.createElement('aside'); panel.id = 'ps-code-view';
        panel.setAttribute('aria-labelledby', 'ps-code-title'); panel.hidden = true;
        panel.innerHTML = `<div class="ps-code-resize" role="separator" tabindex="0" aria-label="Resize Code panel" aria-orientation="vertical" aria-valuemin="340" aria-valuemax="800"></div>
            <header class="ps-code-header"><h2 id="ps-code-title"><span aria-hidden="true">&lt;/&gt;</span> Code</h2><span class="ps-code-badge">Read-only</span><span class="ps-code-live">Live</span><div class="ps-code-actions"></div></header>
            <div class="ps-code-context"><div class="ps-code-follow-row"><span class="ps-code-scope-label">Full template</span></div><p class="ps-code-selection" aria-live="polite"></p></div>
            <div class="ps-code-tabs" role="tablist" aria-label="Code language"></div>
            <div class="ps-code-tools"><label class="ps-code-search"><span aria-hidden="true">⌕</span><input type="search" aria-label="Search code" placeholder="Search code…" autocomplete="off" spellcheck="false"></label><span class="ps-code-count"></span></div>
            <p class="ps-code-message" role="status" aria-live="polite"></p>
            <div class="ps-code-source" role="tabpanel" id="ps-code-source" tabindex="0" aria-label="HTML source"><ol class="ps-code-lines"></ol></div>
            <footer class="ps-code-footer"><span class="ps-code-status" role="status">Synced with canvas</span><span>Read-only</span></footer>`;
        document.body.append(panel);
        const q = selector => panel.querySelector(selector);
        ui = { selection: q('.ps-code-selection'), tabs: q('.ps-code-tabs'),
            source: q('.ps-code-source'), lines: q('.ps-code-lines'), search: q('input'), count: q('.ps-code-count'),
            status: q('.ps-code-status'), message: q('.ps-code-message'), resize: q('.ps-code-resize') };
        q('.ps-code-actions').append(
            ui.expand = button('Expand Code panel', '⤢', () => { state.expanded = !state.expanded; layout(); }),
            button('Close Code panel', '×', () => setOpen(false)));
        ui.follow = button('Follow selection', 'Follow selection', () => {
            state.follow = !state.follow; lastFollowKey = ''; syncControls(); render(); persist();
        }, 'ps-code-follow');
        ui.follow.title = 'Automatically scroll to selected code. Turn off to browse freely; highlighting stays visible.';
        q('.ps-code-follow-row').append(ui.follow);
        for (const value of (config?['html','css','js']:['html','css'])) {
            const el = button(value.toUpperCase(), value.toUpperCase(), () => { state.tab = value; syncControls(); render(); persist(); });
            el.id = 'ps-code-tab-' + value; el.dataset.value = value; el.setAttribute('role', 'tab'); el.setAttribute('aria-controls', 'ps-code-source'); ui.tabs.append(el);
        }
        q('.ps-code-tools').append(
            ui.wrap = button('Wrap lines', '↵ Wrap', () => { state.wrap = !state.wrap; syncControls(); persist(); }),
            ui.copy = button('Copy code', '⧉ Copy', copy));
        ui.retry = button('Retry source rendering', 'Retry', () => { if(!leave())return;lastRequest = ''; refresh(); });
        ui.retry.hidden = true; q('.ps-code-footer').append(ui.retry);
        setupSource(q);
        ui.search.addEventListener('input', () => render(true));
        ui.tabs.addEventListener('keydown', event => {
            if (!['ArrowLeft', 'ArrowRight', 'Home', 'End'].includes(event.key)) return;
            const items = [...ui.tabs.querySelectorAll('[role="tab"]')], index = items.indexOf(document.activeElement);
            const next = event.key === 'Home' ? 0 : event.key === 'End' ? items.length - 1 : (index + (event.key === 'ArrowRight' ? 1 : -1) + items.length) % items.length;
            event.preventDefault(); items[next].focus(); items[next].click();
        });
        panel.addEventListener('keydown', event => { if (event.key === 'Escape') { event.stopPropagation(); setOpen(false); } });
        ui.resize.addEventListener('keydown', event => {
            if (!['ArrowLeft', 'ArrowRight', 'Home', 'End'].includes(event.key)) return;
            event.preventDefault(); state.expanded = false;
            state.width = event.key === 'Home' ? 340 : event.key === 'End' ? maxWidth() : state.width + (event.key === 'ArrowLeft' ? 20 : -20);
            layout(); persist();
        });
        ui.resize.addEventListener('pointerdown', event => {
            if (event.button !== 0) return;
            event.preventDefault(); state.expanded = false; ui.resize.setPointerCapture(event.pointerId);
            const startX = event.clientX, startWidth = panel.getBoundingClientRect().width;
            document.body.classList.add('ps-code-resizing');
            const move = e => { state.width = startWidth + startX - e.clientX; layout(); };
            const end = () => { document.body.classList.remove('ps-code-resizing'); ui.resize.removeEventListener('pointermove', move); ui.resize.removeEventListener('pointerup', end); ui.resize.removeEventListener('lostpointercapture', end); persist(); };
            ui.resize.addEventListener('pointermove', move); ui.resize.addEventListener('pointerup', end); ui.resize.addEventListener('lostpointercapture', end);
        });
        window.addEventListener('resize', layout);
        document.addEventListener('pointerup', schedule, true);
        document.addEventListener('keyup', schedule, true);
        syncControls();
    }
    function maxWidth() { return Math.max(340, Math.min(1000, window.innerWidth - 420)); }
    function layout() {
        if (!panel) return;
        state.width = Math.max(340, Math.min(maxWidth(), state.width));
        alignControls();
        const width = state.expanded ? maxWidth() : state.width;
        document.body.style.setProperty('--ps-code-width', width + 'px');
        const rect = document.querySelector('#pagesathi-editor-wrapper')?.getBoundingClientRect();
        panel.style.top = Math.max(0, rect?.top || 0) + 'px';
        ui.resize.setAttribute('aria-valuenow', Math.round(width));
        ui.resize.setAttribute('aria-valuemax', maxWidth());
        ui.expand.setAttribute('aria-label', state.expanded ? 'Restore Code panel size' : 'Expand Code panel');
        ui.expand.title = state.expanded ? 'Restore Code panel size' : 'Expand Code panel';
        ui.expand.setAttribute('aria-pressed', String(state.expanded));
    }
    function syncControls() {
        for (const tab of ui.tabs.children) { const selected = tab.dataset.value === state.tab; tab.setAttribute('aria-selected', String(selected)); tab.tabIndex = selected ? 0 : -1; }
        ui.follow.setAttribute('aria-pressed', String(state.follow));
        ui.source.setAttribute('aria-labelledby', 'ps-code-tab-' + state.tab);
        ui.source.setAttribute('aria-label', 'Editable values in ' + state.tab.toUpperCase() + ' code');
        ui.source.classList.toggle('ps-code-nowrap', !state.wrap);
        ui.wrap.setAttribute('aria-pressed', String(state.wrap));
        if(cm)cm.setOption('lineWrapping',state.wrap);
    }
    function setOpen(value,sidebarOnly=false) {
        const running=state.open;
        if (!value && !leave()) return;
        if(!value)pendingDrop=null;
        createPanel(); state.open = value; state.sidebarOnly = value && sidebarOnly; panel.hidden = !codeVisible();
        document.body.classList.toggle('ps-code-open', codeVisible());
        inspector?.querySelectorAll?.('[data-ps-find-js]').forEach(button=>button.hidden=!codeVisible());
        listeners.forEach(listener => listener());
        if (value) {
            if (!bound && window.pagesathi?.channels?.editor) { pagesathi.channels.editor.on('change', schedule); pagesathi.on('document:loaded preview:loaded', schedule); bound = true; }
            closedView=null;lastFollowKey = ''; layout();fitSurface();bindPreview(); refresh();
            if(!running)poll = window.setInterval(refresh, 700);
            if(sidebarOnly)return;
            if(session?.docs&&!session.live)updateElements(session,session.docs.html.getValue());
            cm?.refresh();
            ui.tabs.querySelector('[aria-selected="true"]').focus();
        }
        else { clearInterval(poll); clearTimeout(timer); unbindPreview();
            if(closedView?.active&&surface?.id===closedView.id&&surface.frame.isConnected)
                paintSource(surface.frame.ownerDocument,closedView.active,closedView.id);
            syncClosed();requestVersion++; lastRequest = ''; opener?.focus?.(); }
    }
    function unbindPreview() {
        observer?.disconnect();
        frameDocument?.removeEventListener('pointerup', schedule, true);
        frameDocument?.removeEventListener('keyup', schedule, true);
        frameDocument = null;
    }
    function bindPreview() {
        const doc = document.querySelector('#pagesathi-preview-iframe')?.contentDocument;
        if (!doc || doc === frameDocument) return;
        unbindPreview(); frameDocument = doc;
        doc.addEventListener('pointerup', schedule, true);
        doc.addEventListener('keyup', schedule, true);
        observer = new MutationObserver(records => {
            if (records.some(record => record.type === 'characterData' || record.type === 'childList' || (record.type === 'attributes' && !['class', 'style'].includes(record.attributeName)))) schedule();
        });
        observer.observe(doc.documentElement, { subtree: true, childList: true, characterData: true, attributes: true, attributeFilter: ['src', 'href', 'title', 'data-id'] });
    }
    function schedule() { if (state.open) { clearTimeout(timer); timer = setTimeout(refresh, 220); } }
    function snapshot() {
        const ed = window.pagesathi, doc = ed?.documents?.getCurrent();
        if (!doc?.container?.model) return null;
        const data = doc.container.model.get('elements')?.toJSON({ remove: ['default', 'editSettings', 'defaultEditSettings'] });
        if (!Array.isArray(data)) return null;
        const byId = new Map();
        function index(nodes) { for (const item of nodes) { byId.set(item.id, item); index(item.elements || []); } }
        index(data);
        const view = ed.getPanelView()?.getCurrentPageView()?.getOption?.('editedElementView');
        const viewContainer = view?.getContainer?.();
        const viewId = !view?.isDestroyed && (!viewContainer?.document?.id || Number(viewContainer.document.id) === Number(doc.id)) ? view?.getEditModel?.()?.get('id') : '';
        const containers = ed.selection?.getElements?.() || [];
        let ids = containers.filter(container => !container.document?.id || Number(container.document.id) === Number(doc.id))
            .map(container => container.id || container.model?.get?.('id')).filter(id => byId.has(id));
        if (!ids.length && byId.has(viewId)) ids = [viewId];
        ids = [...new Set(ids)];
        const selected = ids.includes(viewId) ? viewId : (ids[ids.length - 1] || '');
        return { doc, data, selected, selectedIds: ids, node: byId.get(selected) || null, nodes: ids.map(id => byId.get(id)) };
    }
    function nodeIds(nodes) {
        const ids = new Set();
        function add(items) { for (const item of items) { ids.add(item.id); add(item.elements || []); } }
        add(nodes); return ids;
    }
    function compiledCSS(snap) {
        const doc = frameDocument;
        if (!doc) return { source: '', ranges: [], focusLine: 0 };
        const ids = nodeIds(snap.data), selected = nodeIds(snap.nodes), primary = nodeIds(snap.node ? [snap.node] : []);
        const pieces = new Map();
        function addPiece(text, highlighted = false, focused = false) {
            if (!text?.trim()) return;
            text = text.trim();
            const previous = pieces.get(text);
            pieces.set(text, { selected: highlighted || previous?.selected, focused: focused || previous?.focused });
        }
        const pageStyle = doc.getElementById('pagesathi-style-page-' + snap.doc.id)?.textContent;
        addPiece(pageStyle);
        // These style nodes are produced by ControlsCSSParser, including all devices and states.
        for (const id of ids) {
            addPiece(doc.getElementById('pagesathi-style-' + id)?.textContent, selected.has(id), primary.has(id));
        }
        // Atomic CSS is compiled into stylesheet rules rather than individual classic style nodes.
        const documentRoot = doc.querySelector('[data-pagesathi-id="' + snap.doc.id + '"]');
        function classesFor(roots) {
            const names = new Set();
            for (const root of roots) if (root) for (const el of [root, ...root.querySelectorAll('[class]')]) for (const name of el.classList) {
                if (/^e-[a-zA-Z0-9_-]+$/.test(name) && !/^e-(con(?:-|$)|flex$|grid$|child$|parent$|font-icon-)/.test(name)) names.add(name);
            }
            return names.size ? new RegExp('\\.(?:' + [...names].join('|') + ')(?![a-zA-Z0-9_-])') : null;
        }
        const allClasses = classesFor([documentRoot]);
        if (allClasses) {
            const rootsFor = values => [...values].flatMap(id => [...(documentRoot?.querySelectorAll('[data-id="' + CSS.escape(id) + '"]') || [])]
                .filter(element => element.closest('[data-pagesathi-id]')?.getAttribute('data-pagesathi-id') === String(snap.doc.id)));
            const selectedClasses = classesFor(rootsFor(snap.selectedIds)), primaryClasses = classesFor(rootsFor(snap.selected ? [snap.selected] : []));
            function filterRules(rules, headers = []) {
                for (const rule of rules) {
                    if (rule.selectorText && allClasses.test(rule.selectorText) && !rule.selectorText.includes('.pagesathi-edit-mode')) {
                        const text = headers.reduceRight((inner, header) => header + '{' + inner + '}', rule.cssText);
                        addPiece(text, selectedClasses?.test(rule.selectorText), primaryClasses?.test(rule.selectorText));
                    } else if (rule.cssRules?.length) {
                        const header = rule.cssText.match(/^(?:[^"'{}]|"(?:\\.|[^"\\])*"|'(?:\\.|[^'\\])*')*/)?.[0]?.trim();
                        if (header) filterRules(rule.cssRules, [...headers, header]);
                    }
                }
            }
            for (const sheet of doc.styleSheets) {
                if (/editor-preview/.test(sheet.ownerNode?.id || '') || /\/editor-preview[^/]*\.css/.test(sheet.href || '')) continue;
                try { filterRules(sheet.cssRules); } catch (_) { /* Cross-origin theme sheets are outside this document's generated CSS. */ }
            }
        }
        const lines = [], ranges = []; let focusLine = 0;
        for (const [text, owner] of pieces) {
            const formatted = formatCSS(text); if (!formatted) continue;
            if (lines.length) lines.push('');
            const start = lines.length + 1; lines.push(...formatted.split('\n'));
            if (owner.selected) ranges.push([start, lines.length]);
            if (owner.focused && !focusLine) focusLine = start;
        }
        return { source: lines.join('\n'), ranges, focusLine };
    }
    function message(text, error = false) { ui.message.textContent = text; ui.message.hidden = !text; ui.message.classList.toggle('ps-code-error', error); ui.retry.hidden = !error; }
    function refresh() {
        if (!state.open) return;
        if(session?.live&&session.id===window.pagesathi?.documents?.getCurrent()?.id&&
            (session.pending||session.nativeBusy||session.busy))return;
        if(cm && session?.docs && (session.busy || dirty(session) || session.row.draft) &&
            window.pagesathi?.documents?.getCurrent()?.id===session.id){
            bindPreview();fitSurface();
            if(!session.visual&&(!surface?.frame.isConnected||surface.frame.ownerDocument!==frameDocument)&&!paintTimer)queuePreview(session);
            return;
        }
        if(surface&&surface.id!==window.pagesathi?.documents?.getCurrent()?.id)clearSurface();
        bindPreview(); const snap = snapshot();
        if (!snap) { requestVersion++; lastRequest = ''; html = ''; css = ''; htmlRanges.clear(); cssRanges = []; selectionIds = []; focusId = ''; render(); message('Waiting for the active document…'); return; }
        if (currentId !== snap.doc.id) { currentId = snap.doc.id; html = ''; css = ''; htmlRanges.clear(); cssRanges = []; lastRequest = ''; lastFollowKey = ''; }
        selectionIds = snap.selectedIds; focusId = snap.selected;
        const name = (snap.node?.settings?._title || snap.node?.widgetType || snap.node?.elType || '').replace(/[-_]/g, ' ');
        const label = snap.selectedIds.length > 1 ? snap.selectedIds.length + ' elements selected' : snap.node ? name.charAt(0).toUpperCase() + name.slice(1) + ' · ' + snap.node.id : 'Select an element to highlight its code';
        if(session)session.label=label;
        if (!cm && ui.selection.textContent !== label) ui.selection.textContent = label;
        const compiled = compiledCSS(snap); css = compiled.source; cssRanges = compiled.ranges; cssFocusLine = compiled.focusLine; if(cm){syncSource(snap);return;} render();
        const payload = { document_id: snap.doc.id, scope: 'full', elements: JSON.stringify(snap.data) };
        const key = JSON.stringify(payload);
        if (key === lastRequest) return;
        lastRequest = key; const version = ++requestVersion;
        ui.status.textContent = 'Syncing…'; ui.source.setAttribute('aria-busy', 'true'); message('');
        const ajax = window.pagesathiCommon?.ajax;
        if (!ajax) { message('Code rendering is unavailable. Reload the editor.', true); return; }
        ajax.addRequest('pagesathi_code_view_render', { data: payload,
            success: result => {
                if (!state.open || version !== requestVersion) return;
                rawHTML = result.html || '';
                const formatted = formatHTML(rawHTML, snap.doc.id); html = formatted.source; htmlRanges = formatted.ranges;
                ui.source.setAttribute('aria-busy', 'false'); ui.status.textContent = 'Synced with canvas'; render();
            }, error: () => {
                if (!state.open || version !== requestVersion) return;
                html = ''; htmlRanges.clear(); ui.source.setAttribute('aria-busy', 'false'); ui.status.textContent = 'Sync failed';
                message('Could not render this source. Check your session and try again.', true); render();
            }
        }, true);
    }
    function htmlTokens(source) {
        const tokens = []; let from = 0;
        while (from < source.length) {
            if (source[from] !== '<') {
                const next = source.indexOf('<', from), end = next < 0 ? source.length : next;
                tokens.push({ text: source.slice(from, end) }); from = end; continue;
            }
            if (source.startsWith('<!--', from)) {
                const next = source.indexOf('-->', from + 4), end = next < 0 ? source.length : next + 3;
                tokens.push({ text: source.slice(from, end) }); from = end; continue;
            }
            if (source.startsWith('<![CDATA[', from)) {
                const next = source.indexOf(']]>', from + 9), end = next < 0 ? source.length : next + 3;
                tokens.push({ text: source.slice(from, end) }); from = end; continue;
            }
            if (!/^<(?:\/?[a-zA-Z]|[!?])/.test(source.slice(from, from + 3))) { tokens.push({ text: '<' }); from++; continue; }
            let end = from + 1, quote = '';
            for (; end < source.length; end++) {
                const ch = source[end];
                if (quote) { if (ch === quote) quote = ''; }
                else if (ch === '"' || ch === "'") quote = ch;
                else if (ch === '>') { end++; break; }
            }
            const opening = source.slice(from, end), match = /^<(\/?)([\w:.-]+)/.exec(opening);
            const token = { opening, text: opening, tag: match?.[2]?.toLowerCase(), closing: match?.[1] === '/', attrs: new Map(), contained: /\/\s*>$/.test(opening) };
            if (match && !token.closing) {
                const attributes = opening.slice(match[0].length);
                for (const attribute of attributes.matchAll(/([^\s"'<>\/=]+)(?:\s*=\s*(?:"([^"]*)"|'([^']*)'|([^\s"'`=<>]+)))?/g)) {
                    token.attrs.set(attribute[1].toLowerCase(), attribute[2] ?? attribute[3] ?? attribute[4] ?? '');
                }
                if (/^(script|style|textarea|iframe|title)$/.test(token.tag) && !token.contained) {
                    const closing = new RegExp('</' + token.tag + '(?=[\\s>])', 'ig'); closing.lastIndex = end;
                    const close = closing.exec(source)?.index ?? -1;
                    if (close >= 0) {
                        const closeEnd = source.indexOf('>', close);
                        if (closeEnd >= 0) { end = closeEnd + 1; token.text = source.slice(from, end); token.contained = true; }
                    } else { end = source.length; token.text = source.slice(from); token.unbalanced = true; token.contained = true; }
                }
            }
            tokens.push(token); from = end;
        }
        return tokens;
    }
    function formatHTML(source, documentId) {
        // Track ranges in the formatted display; Copy keeps the untouched renderer output.
        const lines = [], stack = [], ranges = new Map();
        const activeDocument = String(documentId);
        function complete(frame, end) {
            if (!frame.id || frame.document !== activeDocument || frame.unbalanced) return;
            if (!ranges.has(frame.id)) ranges.set(frame.id, []);
            ranges.get(frame.id).push([frame.start, end]);
        }
        for (const token of htmlTokens(source.replace(/\r\n/g, '\n'))) {
            const preserving = stack.some(frame => frame.pre);
            if (!preserving && !token.text.trim()) continue;
            let closingIndex = -1;
            if (token.closing) for (let i = stack.length - 1; i >= 0; i--) if (stack[i].tag === token.tag) { closingIndex = i; break; }
            const depth = token.closing ? (closingIndex < 0 ? Math.max(0, stack.length - 1) : closingIndex) : stack.length;
            const start = preserving ? lines.length : lines.length + 1;
            if (preserving) {
                const parts = token.text.split('\n'); lines[lines.length - 1] += parts.shift(); lines.push(...parts);
            } else lines.push(...('  '.repeat(Math.min(depth, 40)) + token.text.trim()).split('\n'));
            if (token.closing) {
                if (closingIndex >= 0) {
                    // An unbalanced child must not manufacture a selected block boundary.
                    const frame = stack[closingIndex];
                    if (closingIndex === stack.length - 1) complete(frame, lines.length);
                    else frame.unbalanced = true;
                    stack.splice(closingIndex);
                }
            } else if (token.tag) {
                const frame = { tag: token.tag, start, id: token.attrs.get('data-id'), document: token.attrs.get('data-pagesathi-id') || stack[stack.length - 1]?.document || activeDocument, unbalanced: token.unbalanced, pre: token.tag === 'pre' };
                if (token.contained || /^(area|base|br|col|embed|hr|img|input|link|meta|param|source|track|wbr)$/.test(token.tag)) complete(frame, lines.length);
                else stack.push(frame);
            }
        }
        return { source: lines.join('\n'), ranges };
    }
    function formatCSS(source) {
        let out = '', depth = 0, quote = '', comment = false, parens = 0;
        const newline = () => { out = out.trimEnd() + '\n' + '  '.repeat(Math.min(depth, 40)); };
        for (let i = 0; i < source.length; i++) {
            const ch = source[i], next = source[i + 1];
            if (comment) { out += ch; if (ch === '*' && next === '/') { out += '/'; i++; comment = false; } continue; }
            if (quote) { out += ch; if (ch === '\\') { out += source[++i] || ''; } else if (ch === quote) quote = ''; continue; }
            if (ch === '/' && next === '*') { out += '/*'; i++; comment = true; continue; }
            if (ch === '"' || ch === "'") { quote = ch; out += ch; continue; }
            if (ch === '(') parens++; if (ch === ')') parens--;
            if (!parens && ch === '{') { out = out.trimEnd() + ' {'; depth++; newline(); }
            else if (!parens && ch === '}') { depth = Math.max(0, depth - 1); newline(); out += '}'; newline(); }
            else if (!parens && ch === ';') { out += ';'; newline(); }
            else if (/\s/.test(ch)) { if (out && !/\s$/.test(out)) out += ' '; }
            else out += ch;
        }
        return out.trim();
    }
    function appendHighlighted(target, text) {
        const pattern = state.tab === 'html' ? /(<!--[\s\S]*?-->|<\/?[\w:-]+|"[^"\n]*"|'[^'\n]*'|\b[\w:-]+(?==)|\/?>)/g : /(\/\*.*?\*\/|"(?:\\.|[^"\\])*"|'(?:\\.|[^'\\])*'|#[\da-fA-F]{3,8}\b|@[\w-]+|--[\w-]+|[\w-]+(?=\s*:))/g;
        let from = 0;
        for (const match of text.matchAll(pattern)) {
            target.append(document.createTextNode(text.slice(from, match.index)));
            const span = document.createElement('span'), token = match[0];
            span.className = /^['"]/.test(token) ? 'ps-code-string' : /^<!--|^\/\*/.test(token) ? 'ps-code-comment' : /^#|^@/.test(token) ? 'ps-code-value' : 'ps-code-token';
            span.textContent = token; target.append(span); from = match.index + token.length;
        }
        target.append(document.createTextNode(text.slice(from)));
    }
    function render(force = false) {
        if(cm)return showSource(force);
        const source = state.tab === 'html' ? html : css, query = ui.search.value.toLocaleLowerCase();
        const lines = source ? source.split('\n') : [];
        const ranges = mergeRanges(state.tab === 'html' ? selectionIds.flatMap(id => htmlRanges.get(id) || []) : cssRanges, lines.length);
        const key = currentId + '\0' + state.tab + '\0' + source + '\0' + query + '\0' + JSON.stringify(ranges) + '\0' + focusId;
        if (!force && key === lastRendered) { followSelection(query); return; }
        const context = currentId + ':' + state.tab;
        const position = { top: ui.source.scrollTop, left: ui.source.scrollLeft };
        if (displayedContext) scrollPositions.set(displayedContext, position);
        const restore = displayedContext === context ? position : (scrollPositions.get(context) || { top: 0, left: 0 });
        lastRendered = key; const fragment = document.createDocumentFragment(); let matches = 0;
        const selectedLines = new Set(), starts = new Set(), ends = new Set();
        for (const [start, end] of ranges) {
            starts.add(start); ends.add(end);
            for (let line = start; line <= end; line++) selectedLines.add(line);
        }
        for (let index = 0; index < lines.length; index++) {
            const line = document.createElement('li'), code = document.createElement('code');
            line.dataset.line = index + 1;
            const selected = selectedLines.has(index + 1);
            if (selected) { line.classList.add('ps-code-selected'); line.dataset.selected = 'true'; }
            if (starts.has(index + 1)) line.classList.add('ps-code-selected-start');
            if (ends.has(index + 1)) line.classList.add('ps-code-selected-end');
            line.setAttribute('aria-label', (selected ? 'Selected code. ' : '') + 'Line ' + (index + 1) + ': ' + lines[index]);
            code.setAttribute('aria-hidden', 'true');
            if (query && lines[index].toLocaleLowerCase().includes(query)) { line.classList.add('ps-code-match'); matches++; }
            appendHighlighted(code,lines[index] || ' ');
            line.append(code);fragment.append(line);
        }
        ui.lines.replaceChildren(fragment); ui.copy.disabled = !source;
        displayedContext = context; ui.source.scrollTop = restore.top; ui.source.scrollLeft = restore.left;
        const count = query ? matches : lines.length;
        ui.count.textContent = count + (count === 1 ? ' line' : ' lines');
        if (query && matches && force) scrollToLine(ui.lines.querySelector('.ps-code-match'));
        else followSelection(query);
    }
    function mergeRanges(values, lastLine) {
        const result = [];
        for (const [from, to] of values.map(([a, b]) => [Math.max(1, a), Math.min(lastLine, b)]).sort((a, b) => a[0] - b[0] || b[1] - a[1])) {
            if (to < from) continue;
            const previous = result[result.length - 1];
            if (previous && from <= previous[1] + 1) previous[1] = Math.max(previous[1], to);
            else result.push([from, to]);
        }
        return result;
    }
    function scrollToLine(line) {
        if (!line) return;
        const top = line.getBoundingClientRect().top - ui.source.getBoundingClientRect().top;
        ui.source.scrollTop += top - 12;
    }
    function followSelection(query) {
        if (!focusId) { lastFollowKey = ''; return; }
        if (!state.follow || query) return;
        const lineNumber = state.tab === 'html' ? htmlRanges.get(focusId)?.[0]?.[0] : cssFocusLine;
        if (!lineNumber) { lastFollowKey = ''; return; }
        const key = currentId + ':' + state.tab + ':' + focusId + ':' + lineNumber;
        if (lastFollowKey === key) return;
        const line = ui.lines.querySelector('[data-line="' + lineNumber + '"]');
        if (line) { scrollToLine(line); lastFollowKey = key; }
    }
    async function copy() {
        const source = cm ? cm.getValue() : state.tab === 'html' ? (html ? rawHTML : '') : css;
        if (!source) return;
        try {
            if (navigator.clipboard?.writeText) await navigator.clipboard.writeText(source);
            else {
                const input = document.createElement('textarea'); input.value = source; input.style.cssText = 'position:fixed;left:-9999px;top:0'; panel.append(input); input.select();
                const copied = document.execCommand('copy'); input.remove(); if (!copied) throw new Error('Clipboard unavailable'); ui.copy.focus();
            }
            ui.status.textContent = 'Copied ' + state.tab.toUpperCase();
        } catch (_) { message('Clipboard unavailable. Select and copy the code directly.', true); }
    }
})();
