const ui=window.PageSathiThemeBuilderUI;
if(!ui||!ui.headerButtons)return;
const old=ui.headerButtons;
const fresh=data.items.filter(n=>!data.seen.includes(n.id));
const style=document.createElement('style');
style.textContent=`
#eps-app-header-btn-ps-news{display:inline-flex;align-items:center;gap:7px;font:600 14px/1.4 system-ui;padding:9px 12px;color:#17243c;background:#fff6ee;border-radius:10px;white-space:nowrap}
#eps-app-header-btn-ps-news .eps-icon{color:#b44508}
html.ps-news-new #eps-app-header-btn-ps-news:after{content:"";width:8px;height:8px;border-radius:50%;background:#d74808}
#ps-news-panel{box-sizing:border-box;border:none;border-radius:22px;padding:0;width:min(460px,94vw);max-height:88vh;background:white;color:#18263e;box-shadow:0 20px 80px #11203844;margin:auto;font:15px/1.55 system-ui;text-align:left;overflow:auto}
#ps-news-panel::backdrop{background:#101d35a8}
#ps-news-panel header{position:sticky;top:0;background:linear-gradient(115deg,#15223a,#304461);color:white;padding:23px 26px}
#ps-news-panel button{float:right;background:#ffffff1a;color:white;border:1px solid #ffffff33;border-radius:12px;width:40px;height:40px;cursor:pointer;font-size:24px;line-height:1;padding:0}
#ps-news-panel h2,#ps-news-panel h3{margin:4px 0;color:inherit;font:700 26px/1.25 system-ui;letter-spacing:-.03em}
#ps-news-panel h3{font-size:19px;margin:8px 0}
#ps-news-panel article{margin:0 26px;padding:21px 0;border-bottom:1px solid #dfe5ee}
#ps-news-panel p{font:15px/1.55 system-ui;color:#485972;margin:8px 0 12px}
#ps-news-panel small{font:700 12px/1.6 system-ui;letter-spacing:.05em;text-transform:uppercase;color:#9e3b06}
#ps-news-panel header small{color:#ffbb8c}
#ps-news-panel a{color:#a33900;text-decoration:underline;font-weight:600}
@media(max-width:720px){#eps-app-header-btn-ps-news{font-size:12px;padding:8px;gap:3px}}
`;
document.head.append(style);
document.documentElement.classList.toggle('ps-news-new',!!fresh.length);
function openNews(){
 const d=document.createElement('dialog');d.id='ps-news-panel';d.setAttribute('aria-labelledby','ps-news-heading');
 const el=(parent,tag,text)=>{const n=document.createElement(tag);n.textContent=text;parent.append(n);return n};
 const header=el(d,'header','');
 const close=el(header,'button','×');close.setAttribute('aria-label','Close');close.onclick=()=>d.close();
 el(header,'small','PageSathi');el(header,'h2','What’s New').id='ps-news-heading';
 if(!data.items.length)el(el(d,'article',''),'p','No announcements available right now.');
 for(const item of data.items){
 const card=el(d,'article','');
 el(card,'small',(fresh.includes(item)?'New · ':'')+item.topic+' · '+item.date);
 el(card,'h3',item.title);el(card,'p',item.description);
 const a=el(card,'a','Learn more ↗');a.href=item.link;a.target='_blank';a.rel='noopener noreferrer';
 }
 document.body.append(d);d.onclose=()=>d.remove();d.onclick=e=>{if(e.target===d)d.close()};d.showModal();
 if(!fresh.length)return;
 const body=new URLSearchParams({action:'ps_news_seen',_ajax_nonce:data.nonce});
 fresh.forEach(i=>body.append('ids[]',i.id));
 fetch(data.url,{method:'POST',body}).then(r=>r.json()).then(r=>{if(r.success){fresh.length=0;document.documentElement.classList.remove('ps-news-new')}}).catch(()=>{});
}
ui.headerButtons=buttons=>old.call(ui,[{id:'ps-news',icon:'eicon-notification',text:'What’s New',hideText:false,onClick:openNews},...buttons]);
