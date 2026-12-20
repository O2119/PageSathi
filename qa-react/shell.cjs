const {JSDOM}=require('jsdom');
const fs=require('node:fs'),assert=require('node:assert/strict');
const dom=new JSDOM('<main></main>',{url:'https://example.test/',pretendToBeVisual:true,runScripts:'outside-only'});
const w=dom.window;
Object.assign(global,{window:w,document:w.document,IS_REACT_ACT_ENVIRONMENT:true});
const React=w.React=require('react'), {act,createElement:h}=React, client=require('react-dom/client');
const plain=require('react-dom');
let root,ready,slots,requests;
const wrap={createRoot(...args){requests++;return root=client.createRoot(...args)}};
const pass=({children})=>children;
async function test(min,mode) {
 requests=ready=slots=0;
 w.ReactDOM=mode==='global'?{...plain,...wrap}:plain;
 w.ReactDOMClient=mode==='client'?wrap:undefined;
 w.wp=mode==='wp'?{element:wrap}:{};
 w.pagesathiV2={
  locations:{createLocation(){const id=++slots;return {Slot:()=>h('span',null,'slot'+id),inject(){}}}},
  editorUi:{ThemeProvider:pass,GlobalDialog:()=>null},
  editorV1Adapters:{registerDataHook(){},__privateDispatchReadyEvent(){ready++}},
  query:{createQueryClient:()=>({}),QueryClientProvider:pass},store:{__createStore:()=>({}),__StoreProvider:pass},
  ui:{DirectionProvider:pass},editorCurrentUser:{ensureUser(){}}
 };
 w.eval(fs.readFileSync(__dirname+'/../pagesathi/assets/js/packages/editor/editor'+min+'.js','utf8'));
 const container=document.querySelector('main');
 await act(()=>w.pagesathiV2.editor.start(container));
 assert.equal(ready,1);
 assert.equal(requests,1);
 assert.equal(container.textContent,'slot1slot2');
 await act(()=>root.unmount());
 assert.equal(container.textContent,'');
 console.log('PASS React',React.version,'editor'+min+'.js',mode,'shell render and unmount');
}
(async()=>{for(const min of ['','.min'])for(const mode of ['wp','client','global'])await test(min,mode)})()
.catch(e=>{console.error(e.message,e.stack.split('\n')[1]?.slice(0,152));process.exitCode=1}).finally(()=>w.close());
