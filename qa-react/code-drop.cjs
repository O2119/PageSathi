const {chromium}=require('playwright-core'),assert=require('node:assert/strict'),fs=require('node:fs');
(async()=>{
 const browser=await chromium.launch({channel:'chrome'});
 try{
  const page=await browser.newPage();
  const src=fs.readFileSync(require('path').join(__dirname,'../src/pagesathi/assets/js/pagesathi-code-view.js'),'utf8');
  const block=(a,b)=>src.slice(src.indexOf(a),src.indexOf(b,src.indexOf(a)+a.length));
  const setup=block('    function sourceTree(','    function cloneSource(')+block('    const sourceWidgets=', '    function receiveDrop(');
  const tokens=block('    function htmlTokens(', '    function ');
  await page.addScriptTag({content:setup+tokens+`
    let html;
    const state={tab:'html'},session={id:1,docs:{html:{getValue:()=>html,setValue:v=>html=v}}};
    function snapshot(){return {doc:{id:1}};}
    window.testDrop=(source,index,where,kind)=>{
      html=source;
      try{insertWidget(session,{id:1,html,index,where,kind});return html;}catch(e){return 'Blocked: '+e.message;}
    };
  `});
  const sample='<main><h2>Old</h2><p>Text</p></main>';
  const run=(i,w,k)=>page.evaluate(a=>testDrop(...a),[sample,i,w,k]);
  assert.match(await run(1,'before','button'),/<main><a .*<\/a><h2>/);
  assert.match(await run(1,'after','button'),/<\/h2><a .*<\/a><p>/);
  assert.match(await run(0,'inside','heading'),/<\/p><h2>Heading<\/h2><\/main>/);
  assert.match(await run(-1,'append','divider'),/<\/main><hr>$/);
  assert.match(await run(2,'inside','heading'),/^Blocked:/);
  assert.match(await run(1,'after','unknown'),/^Blocked:/);
  for(const kind of ['heading','text-editor','text','paragraph','button','image','divider','spacer','container','grid']){
   for(const [index,where] of [[0,'inside'],[1,'before'],[1,'after'],[-1,'append']]){
    const result=await run(index,where,kind);
    assert.ok(result.includes('<h2>Old</h2>')&&result.includes('<p>Text</p>')&&result.length>sample.length,kind+' '+where);
   }
  }
  const linked=await page.evaluate(async source=>{
    const root={children:[]},doc={id:1,container:root};
    window.pagesathi={documents:{getCurrent:()=>doc},userCan:()=>true};
    let fail=false;
    window.$e={internal:()=>1,run:(cmd,{container,model})=>{
      if(cmd.endsWith('/delete')){root.children.splice(root.children.indexOf(container),1);return;}
      if(fail&&container!==root)throw Error('unavailable');
      const item={id:container===root?'abcde01':'abcde02',view:{},children:[],settings:{get:k=>model.settings?.[k]}};
      container.children.push(item);return item;
    }};
    html=source;
    const job={id:1,html,index:1,where:'after',native:{elType:'widget',widgetType:'counter'}};
    fail=true;
    try{await addNative(session,job);}catch(e){if(e.message!=='unavailable')throw e;}
    if(html!==source||root.children.length||session.nativeBusy)throw Error('failed insert was not rolled back');
    fail=false;await addNative(session,job);
    const result=html;
    try{await addNative(session,job);}catch(e){return [result,root.children.length,html===result];}
    throw Error('stale drop accepted');
  },sample);
  assert.deepEqual(linked,['<main><h2>Old</h2><div data-ps-native-slot="abcde01"></div><p>Text</p></main>',1,true]);
  const clicks=await page.evaluate(code=>{
    let normal=0,cb,inserted;
    const model={get:k=>({elType:'widget',widgetType:'price-table'})[k]};
    const item={model,isEditable:()=>true,addToPage:()=>normal++};
    window.pagesathi={userCan:()=>true,hooks:{addFilter:(name,fn)=>{cb=fn}}};
    window.surface=null;window.pendingDrop=null;
    window.receiveDrop=(target,pos)=>{inserted=[target.drop.native.widgetType,pos.index]};
    (0,eval)(code);cb({},item);item.addToPage();
    window.surface={frame:{isConnected:true},id:1,html:'<p>OK</p>'};
    item.addToPage();item.isEditable=()=>false;item.addToPage();
    return [normal,inserted];
  },block('    function sourceChoice(', '    function startSourceDrag('));
  assert.deepEqual(clicks,[2,['price-table',-1]]);
  console.log('Drop position and validation checks passed');
 }finally{await browser.close()}
})().catch(e=>{console.error(e);process.exitCode=1});
