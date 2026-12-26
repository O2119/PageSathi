(() => {
    'use strict';
    const cfg = window.PageSathiCloud;
    if (!cfg || window.parent !== window) return;
    const current = () => window.pagesathi?.documents?.getCurrent();
    let modal, entries, selected = 'All', busy = false, documentId, loading = false;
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
            entries = data.filter(d => d && Number.isInteger(d.id) && d.id>0 && typeof d.title==='string');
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
        const kit = d.group==='Website Kit';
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
                if (!modal.open || String(current()?.id)!==documentId) return;
                const added=await window.$e.run('document/elements/create',{container:current().container,model:result.model,options:{edit:false}});
                if (!added) throw Error('This document cannot accept the layout.');
                modal.close();
            }
        } catch(e) {status(e.message);}
        finally {busy=false;}
    }
    function show() {
        const grid=get('grid');
        grid.replaceChildren();
        const term=get('search').value.toLowerCase().trim();
        for (const d of entries || []) {
            if (selected!=='All' && selected!==d.tier && selected!==d.group) continue;
            if (![d.title,d.group,d.headline].join(' ').toLowerCase().includes(term)) continue;
            const card=node('article'), art=node('div',null,'psc-art');
            const colors=Object.hasOwn(cfg.palette,d.theme)?cfg.palette[d.theme]:cfg.palette.Paper;
            art.style.backgroundColor=colors[0];art.style.color=colors[1];
            const tag=node('small',d.group);tag.style.color=colors[2];
            art.append(tag,node('strong',d.headline),node('i'));
            const caption=node('div',null,'psc-caption');
            caption.append(node('b',d.title),node('span',d.tier,d.tier==='Pro'?'psc-pro':''));
            const actions=node('div',null,'psc-actions');
            const preview=node('a','Live preview ↗');
            preview.href='https://appsathi.com/?as_design_preview='+d.id;
            preview.target='_blank';preview.rel='noopener noreferrer';
            const label=d.tier==='Pro'&&!cfg.hasPro?'Pro required':d.group==='Website Kit'?'Import '+d.count+' pages':'Insert design';
            actions.append(preview,button(label,()=>insert(d),'psc-primary'));
            card.append(art,caption,actions);grid.append(card);
        }
        if (!grid.children.length) grid.append(node('p','No matching designs. Try another category or search.'));
    }
    function mount() {
        modal=node('dialog',null,'psc-dialog');
        modal.setAttribute('aria-label','PageSathi Cloud Library');
        modal.oncancel=e=>{if(busy && !loading)e.preventDefault();};
        const header=node('header');
        const title=node('div');title.append(node('small','PAGESATHI'),node('h2','Cloud Library'));
        const local=button('My Templates',async()=>{
            if (busy && !loading) return;
            modal.close();
            await window.$e.run('library/open');
            window.$e.route('library/templates/my-templates');
        });
        const close=button('×',()=>{if(!busy || loading)modal.close();},'psc-close');close.setAttribute('aria-label','Close');
        header.append(title,local,close);
        const intro=node('section',null,'psc-intro');
        intro.append(node('h3','Start with a ready-made layout'), node('p','Browse Free and Pro designs from AppSathi. Inserts are editable. Website kits create drafts and leave published pages alone.'),node('p','Loading contacts appsathi.com. Pro requests also send your existing license key, site ID and URL for verification. Saved templates stay on your site.'),button('Browse cloud designs',load,'psc-primary'));
        const filters=node('div',null,'psc-filters');filters.hidden=true;
        const search=node('input',null,'psc-search');search.type='search';search.placeholder='Search designs';search.setAttribute('aria-label','Search designs');search.oninput=show;
        filters.append(search);
        for (const name of ['All','Free','Pro','Website Kit','Homepage','Header','Footer','Product','Blog']) {
            const tab=button(name,()=>{
                selected=name;
                filters.querySelectorAll('[aria-pressed]').forEach(el=>el.setAttribute('aria-pressed',String(el===tab)));
                show();
            });
            tab.setAttribute('aria-pressed',String(name===selected));filters.append(tab);
        }
        filters.append(button('Refresh',load));
        const message=node('div',null,'psc-status');message.setAttribute('role','status');
        modal.append(header,intro,filters,message,node('div',null,'psc-grid'));
        document.body.append(modal);
    }
    function open() {
        if (!current()?.container || busy) return;
        if (!modal) mount();
        documentId=String(current().id);
        status('');
        modal.showModal();
        if (entries) show();
    }
    const bar=window.pagesathiV2?.editorAppBar?.utilitiesMenu;
    const icons=window.pagesathiV2?.icons;
    const icon=icons?.CloudIcon||icons?.FolderIcon||icons?.PencilSparklesIcon;
    if (bar && icon) bar.registerAction({id:'pagesathi-cloud-library',priority:13,useProps:()=>({title:'Cloud Library',icon,onClick:open})});
})();
