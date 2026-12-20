const {JSDOM}=require('jsdom');
const fs=require('node:fs');
const assert=require('node:assert/strict');
const dom=new JSDOM('<main></main>',{url:'https://example.test/',pretendToBeVisual:true,runScripts:'outside-only'});
const w=dom.window;
Object.assign(global,{window:w,document:w.document,IS_REACT_ACT_ENVIRONMENT:true});
const React=w.React=require('react'), {act,createElement:h}=React, client=require('react-dom/client');
assert.match(React.version,/^19\./);
const warnings=[];
const original=console.error;
console.error=(...args)=>warnings.push(args.join(' '));
console.warn=console.error;
w.console.error=console.error;
w.console.warn=console.error;
async function check(file,wp) {
 let routes=[],devices=[],created=0;
 const renderer={createRoot(node){created++;return client.createRoot(node)}};
 w.wp=wp?{element:renderer}:{};
 w.ReactDOM=wp?{}:renderer;
 w.pagesathi={userCan:()=>true,getElementData:()=>({psInspector:{disabledTabs:['style']}}),
   config:{responsive:{breakpoints:{mobile:{is_enabled:true}}}},channels:{deviceMode:{request:()=>'desktop'}}};
 w.$e={route:r=>routes.push(r),run:(cmd,data)=>devices.push([cmd,data.device])};
 w.eval(fs.readFileSync(__dirname+'/../pagesathi/assets/js/'+file,'utf8'));
 const ui=w.PageSathiInspector;
 const el=document.querySelector('main');
 el.innerHTML='<nav class="pagesathi-panel-navigation"></nav><div id="pagesathi-controls"></div>';
 const view={el,model:{id:'qa',get:key=>key==='widgetType'?'heading':'widget'},activeTab:'content',getOption(){},collection:{models:[],filter:()=>[]},children:{each(){}}};
 await act(()=>ui.mountClassic(view));
 assert.equal(created,2);
 const tabs=el.querySelectorAll('[role=tab]');
 assert.equal(tabs.length,3);
 assert.equal(tabs[1].disabled,true);
 assert.equal(tabs[0].getAttribute('aria-selected'),'true');
 await act(()=>tabs[0].dispatchEvent(new w.KeyboardEvent('keydown',{key:'ArrowRight',bubbles:true})));
 assert.deepEqual(routes,['panel/editor/advanced']);
 const select=el.querySelector('select');
 await act(()=>{select.value='mobile';select.dispatchEvent(new w.Event('change',{bubbles:true}))});
 assert.deepEqual(devices,[['panel/change-device-mode','mobile']]);
 view.activeTab='advanced';
 await act(()=>ui.mountClassic(view));
 assert.equal(created,2);
 assert.equal(tabs[2].getAttribute('aria-selected'),'true');
 await act(()=>ui.destroyClassic(view));
 assert.equal(el.querySelectorAll('[role=tab],select').length,0);
 const node=document.createElement('aside');
 const root=client.createRoot(node);
 function Example(){const [value]=ui.useSessionState('qa-counter',1);return h('span',null,value)}
 await act(()=>root.render(h(React.StrictMode,null,h(Example))));
 assert.equal(node.textContent,'1');
 await act(()=>ui.write('qa-counter',2));
 assert.equal(node.textContent,'2');
 await act(()=>root.unmount());
 w.sessionStorage.clear();
 assert.deepEqual(warnings,[]);
 console.log('PASS',React.version,file,wp?'wp.element':'ReactDOM','mount, keyboard, mobile, reuse, unmount, StrictMode store');
}
(async()=>{
 for(const file of ['pagesathi-common-inspector.js','pagesathi-common-inspector.min.js'])for(const wp of [true,false])await check(file,wp);
})().catch(e=>{original(e.message.slice(0,320),e.stack.split('\n').slice(1,4).join('\n').slice(0,310));process.exitCode=1}).finally(()=>w.close());
