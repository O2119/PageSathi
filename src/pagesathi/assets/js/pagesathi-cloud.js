(() => {
    'use strict';
    const cfg = window.PageSathiCloud;
    if (!cfg || window.parent !== window) return;
    const current = () => window.pagesathi?.documents?.getCurrent();
    let modal, entries, busy = false, documentId, loading = false;
    const node = (tag, text, cls) => {
        const el = document.createElement(tag);
        if (text) el.textContent = text;
        if (cls) el.className = cls;
        return el;
    };
    const button = (label, action, cls) => {
        const el = node('button',label,cls);
        el.type = 'button';
        el.onclick = action;
        return el;
    };
    const request = async fields => {
        const response = await fetch(cfg.endpoint, {
            method:'POST', credentials:'same-origin',
            body:new URLSearchParams({action:'pagesathi_cloud',nonce:cfg.nonce,document:documentId,...fields}),
            signal:AbortSignal.timeout(30000)
        });
        const reply = await response.json();
        if (!reply.success) throw Error(typeof reply.data === 'string' ? reply.data : 'Refresh the editor to reconnect.');
        return reply.data;
    };
    const get = cls => modal.querySelector('.psc-'+cls);
    function status(text) {
        get('status').replaceChildren(document.createTextNode(text));
    }
    async function load() {
        if (busy) return;
        loading = true;
        busy = true;
        status('Loading the AppSathi catalog…');
        try {
            const data = await request({});
            if (!Array.isArray(data)) throw Error('Invalid catalog.');
            entries = data.filter(d => d && Number.isInteger(d.id) && d.id>0 && typeof d.title==='string')
                .map(d=>['Header','Footer'].includes(d.group)?{...d,tier:'Pro'}:d);
            get('intro').hidden = true;
            get('filters').hidden = false;
            status('');
            show();
        } catch (e) {status(e.message);}
        finally { loading = busy = false; }
    }
    async function insert(d) {
        if (busy) return;
        if (String(current()?.id)!==documentId) return status('Reopen the library on your current page.');
        const session = generation;
        const kit = d.group==='Website Kit';
        if(d.group==='Floating Buttons' && !window.confirm('Insert one fixed button? Edit its link before publishing. Use only one button in each corner.'))return;
        if (kit && !cfg.canKit) return status('Only an administrator can import a website kit.');
        if (d.tier==='Pro' && !cfg.hasPro) return status('Activate PageSathi Pro on this website, then reload the editor.');
        if (kit && !window.confirm('Create '+d.count+' draft pages or reopen the existing kit? Nothing will be published.')) return;
        busy=true;
        status(kit?'Preparing draft pages…':'Preparing editable widgets…');
        try {
            const result=await request({design:d.id,kit:kit?'1':'',pro:d.tier==='Pro'?'1':''});
            if (kit) {
                status('Kit pages ready. Check links, then publish when ready. ');
                for (const link of result.links) {
                    const a=node('a',link.title);
                    a.href=link.url;a.target='_blank';a.rel='noopener';
                    get('status').append(a);
                }
            } else {
                if (!modal.getClientRects().length || session !== generation || String(current()?.id)!==documentId) return;
                const added=await window.$e.run('document/elements/create',{container:current().container,model:result.model,options:{edit:false}});
                if (!added) throw Error('This document cannot accept the layout.');
                root.querySelector('.pagesathi-templates-modal__header__close')?.click();
            }
        } catch(e) {status(e.message);}
        finally {busy=false;}
    }
    const names=['Cloud Templates','Website Kits','My Templates','Favorites'];
    const groups={'Floating Buttons':'Floating Buttons',Homepage:'Pages',Page:'Pages',Header:'Headers',Footer:'Footers',Section:'Sections',Product:'Products',Blog:'Blog',Popup:'Popups','404':'404 Pages'};
    let root, tabs, view, saving=false, favorites=new Set(cfg.favorites || []);
    let generation=0, pending=false, active=false;
    // Draw a compact first-section image using only plain text and known palettes.
    function thumbnail(d) {
        const image=node('canvas',null,'psc-art');
        image.width=720;
        image.height=360;
        const c=image.getContext('2d');
        if (!c) return image;
        c.scale(2,2);
        c.direction='ltr';
        let [paper,ink,accent]=Object.hasOwn(cfg.palette,d.theme)?cfg.palette[d.theme]:cfg.palette.Paper;
        const bg=d.preview?.background;
        if (typeof bg==='string' && /^#[a-f0-9]{6}$/i.test(bg)) {
            paper=bg;
            const rgb=bg.slice(1).match(/../g).map(v=>parseInt(v,16));
            ink=accent=rgb[0]*.299+rgb[1]*.587+rgb[2]*.114>145?'#172238':'#ffffff';
        }
        const {label,summary,button}=d.preview || {};
        const compact=['Header','Footer'].includes(d.group);
        const text=(value,x,y,size,color,weight,width)=>{
            c.fillStyle=color;
            c.font=weight+' '+size+'px system-ui';
            c.fillText(String(value||'').slice(0,90),x,y,width);
        };
        if(d.group==='Floating Buttons'){
            c.fillStyle='#f0f3f8';c.fillRect(0,0,360,180);
            c.fillStyle='#d7dfe9';for(const y of [26,48,70])c.fillRect(22,y,y===70?145:262,10);
            c.fillStyle=paper;c.beginPath();c.roundRect(173,110,167,48,24);c.fill();
            text(button||d.headline,193,139,15,ink,700,134);
            return image;
        }
        c.fillStyle=compact?'#f1efec':paper;
        c.fillRect(0,0,360,180);
        if (compact) {
            c.fillStyle=paper;
            c.fillRect(0,57,360,66);
            text(d.headline,15,94,14,ink,750,104);
            text(summary,128,94,10,ink,500,126);
            text(d.group.toUpperCase(),15,31,10,'#63554a',700,200);
        } else {
            text(String(label||d.group).toUpperCase(),22,32,10,accent,750,255);
            text(d.headline,22,69,22,ink,750,305);
            const excerpt=String(summary||'');
            const split=excerpt.length>49?Math.max(30,excerpt.lastIndexOf(' ',49)):excerpt.length;
            text(excerpt.slice(0,split),22,94,11,ink,400,312);
            text(excerpt.slice(split).trim(),22,109,11,ink,400,312);
        }
        if (button) {
            const [x,y,w]=compact?[266,77,78]:[22,128,104];
            c.fillStyle=ink;
            c.fillRect(x,y,w,26);
            c.textAlign='center';
            text(button,x+w/2,y+17,10,paper,700,w-14);
        }
        return image;
    }
    function show() {
        for (const option of get('category').options) {
            option.hidden=!!option.value && !entries.some(d=>(view==='Favorites'?favorites.has(d.id):d.group!=='Website Kit') && (groups[d.group]||d.group)===option.value);
        }
        if (get('category').selectedOptions[0]?.hidden) get('category').value='';

        const grid=get('grid');
        grid.replaceChildren();
        const term=get('search').value.toLowerCase().trim();
        for (const d of entries || []) {
            if (view==='Favorites' ? !favorites.has(d.id) : (view==='Website Kits') !== (d.group==='Website Kit')) continue;
            const category=groups[d.group] || d.group;
            if (get('category').value && category!==get('category').value) continue;
            if (get('tier').value && d.tier!==get('tier').value) continue;
            if (![d.title,d.group,category,d.headline].join(' ').toLowerCase().includes(term)) continue;
            const card=node('article'), art=thumbnail(d);
            const saved = favorites.has(d.id);
            const star = button(saved ? '★' : '☆', async () => {
                if (saving) return;
                saving=true;
                try {
                    favorites = new Set(await request({design:d.id,favorite:saved?'0':'1'}));
                    show();
                    (grid.querySelector('[data-design="'+d.id+'"]') || grid.querySelector('button') || get('search')).focus();
                } catch(e) {status(e.message);}
                finally {saving=false;}
            },'psc-star');
            star.dataset.design=d.id;
            star.setAttribute('aria-pressed',String(saved));
            star.title=(saved?'Remove from favorites — ':'Add to favorites — ')+d.title;
            star.setAttribute('aria-label',star.title);
            const caption=node('div',null,'psc-caption');
            caption.append(node('b',d.title),node('span',d.tier,d.tier==='Pro'?'psc-pro':''));
            const actions=node('div',null,'psc-actions');
            const preview=node('a','Live preview ↗');
            preview.href='https://appsathi.com/?as_design_preview='+d.id;
            preview.target='_blank';preview.rel='noopener noreferrer';
            const label=d.group==='Website Kit'?'Import '+d.count+' pages':'Insert design';
            art.setAttribute('aria-hidden','true');
            actions.append(preview);
            if (d.tier==='Pro' && !cfg.hasPro) {
                const upgrade=node('a','Upgrade to Pro','psc-upgrade');
                upgrade.href=cfg.plans;
                upgrade.target='_blank';
                upgrade.rel='noopener noreferrer';
                actions.append(upgrade);
            } else {
                actions.append(button(label,()=>insert(d),'psc-primary'));
            }
            card.append(art,star,caption,actions);grid.append(card);
        }
        if (!grid.children.length) grid.append(node('p',view==='Favorites' && !favorites.size?'Select the star on a cloud template or kit to save it here.':'No matching designs. Try another category or search.'));
    }
    function switchView(name) {
        view=name;
        generation++;
        const local=name==='My Templates';
        root.classList.toggle('psc-cloud',!local);
        modal.hidden=local;
        for (const tab of tabs.children) tab.setAttribute('aria-pressed',String(tab.textContent===name));
        get('category').hidden=name==='Website Kits';
        get('category').value=get('tier').value=get('search').value='';
        modal.scrollTop=0;
        if (!busy) status('');
        if (entries && !local) show();
    }
    function select(cls,label,options) {
        const el=node('select',null,'psc-'+cls);
        el.setAttribute('aria-label',label);
        el.add(new Option(label,''));
        for (const option of options) el.add(new Option(option,option));
        el.onchange=show;
        return el;
    }
    function mount() {
        tabs=node('nav',null,'psc-tabs');
        tabs.setAttribute('aria-label','Template collections');
        for (const name of names) tabs.append(button(name,()=>switchView(name)));
        modal=node('section',null,'psc-dialog');
        const intro=node('section',null,'psc-intro');
        intro.append(node('h3','Start with a ready-made layout'), node('p','Browse Free and Pro designs from AppSathi. Inserts are editable. Website kits create drafts and leave published pages alone.'),node('p','Loading contacts appsathi.com. Pro requests also send your existing license key, site ID and URL for verification. Saved templates stay on your site.'),button('Browse cloud designs',load,'psc-primary'));
        const filters=node('div',null,'psc-filters');filters.hidden=true;
        const search=node('input',null,'psc-search');search.type='search';search.placeholder='Search designs';search.setAttribute('aria-label','Search designs');search.oninput=show;
        filters.append(search,select('category','All categories',new Set([...Object.values(groups),'Website Kit'])),select('tier','All plans',['Free','Pro']),button('Refresh',load));
        const message=node('div',null,'psc-status');message.setAttribute('role','status');
        modal.append(intro,filters,message,node('div',null,'psc-grid'));
    }
    function sync() {
        const library=document.getElementById('pagesathi-template-library-modal');
        const menu=library?.querySelector('#pagesathi-template-library-header-menu');
        const body=library?.querySelector('.dialog-message');
        if (!menu || !body || !library.getClientRects().length || !body.querySelector('#pagesathi-template-library-filter-toolbar-local')) {
            if (active) {
                active=false;
                generation++;
                root.classList.remove('psc-library','psc-cloud');
                tabs.remove();
                modal.remove();
            }
            return;
        }
        if (!modal) mount();
        if (tabs.parentNode!==menu.parentNode) menu.after(tabs);
        if (modal.parentNode!==body) body.append(modal);
        if (!active || root!==library || pending) {
            root=library;
            root.classList.add('psc-library');
            documentId=String(current()?.id);
            active=true;
            switchView(pending?'Cloud Templates':'My Templates');
            pending=false;
        }
    }
    let queued=false;
    function schedule() {
        if (queued) return;
        queued=true;
        requestAnimationFrame(()=>{queued=false;sync();});
    }
    // Observe only the library's contents while the native editor manages its views.
    const inside=new MutationObserver(schedule);
    let watched;
    function observe() {
        const library=document.getElementById('pagesathi-template-library-modal');
        if (watched===library) return;
        inside.disconnect();
        watched=library;
        if (library) inside.observe(library,{childList:true,subtree:true,attributes:true,attributeFilter:['style']});
        schedule();
    }
    new MutationObserver(observe).observe(document.body,{childList:true});
    observe();
    async function open() {
        if (!current()?.container || busy) return;
        pending=true;
        try {
            await window.$e.run('library/open');
            window.$e.route('library/templates/my-templates');
            schedule();
        } catch(e) {pending=false;throw e;}
    }
    const bar=window.pagesathiV2?.editorAppBar?.utilitiesMenu;
    const icons=window.pagesathiV2?.icons;
    const icon=icons?.CloudIcon||icons?.FolderIcon||icons?.PencilSparklesIcon;
    if (bar && icon) bar.registerAction({id:'pagesathi-cloud-library',priority:13,useProps:()=>({title:'Cloud Library',icon,onClick:open})});
})();
