const {chromium}=require('playwright-core'),assert=require('node:assert/strict'),fs=require('node:fs');
(async()=>{
 const browser=await chromium.launch({channel:'chrome'});
 try{
  const page=await browser.newPage();
  const src=fs.readFileSync(require('path').join(__dirname,'../src/pagesathi/assets/js/pagesathi-code-view.js'),'utf8');
  await page.setContent('<div id="pagesathi-panel"><div id="tile"><button class="pagesathi-element" style="width:100px;height:80px"><div class="icon">Widget</div></button></div></div><iframe id="pagesathi-preview-iframe" style="position:absolute;left:200px;top:100px;width:700px;height:420px;border:none"></iframe>');
  await page.addScriptTag({content:`
    let cb,dragLayer,pendingDrop,session={},sourceWidgets=new Map([['heading','<h2>']]);
    const tile=document.querySelector('#tile'),host=document.querySelector('iframe');
    host.contentDocument.body.innerHTML='<iframe style="position:absolute;inset:0;border:0;width:100%;height:100%"></iframe>';
    window.result=[];window.keyName='price-table';
    const surface={id:2,html:'<main></main>',frame:host.contentDocument.querySelector('iframe'),port:{postMessage(data){if(data.panelDrag==='drop'){result.push([surface.drop.kind,Math.round(data.x),Math.round(data.y)]);surface.drop=null;}}}};
    window.pagesathi={userCan:()=>true,hooks:{addFilter:(name,fn)=>{cb=fn}},channels:{panelElements:{request:()=>item}}};
    function receiveDrop(){result.push('click');surface.drop=null;}
    const item={model:{get:k=>k==='widgetType'?keyName:'widget'},el:tile,isEditable:()=>true,addToPage:()=>result.push('visual')};
    `+src.slice(src.indexOf('    function sourceChoice('),src.indexOf('    function arrange('))+`
    cb({},item);tile.addEventListener('click',()=>item.addToPage());
  `});
  const drag=async(x,y,steps,escape=false)=>{
   await page.mouse.move(32,17);await page.mouse.down();await page.mouse.move(x,y,{steps});
   if(escape)await page.keyboard.press('Escape');
   await page.mouse.up();
  };
  for(const name of ['heading','price-table','woocommerce-products']){
   await page.evaluate(n=>window.keyName=n,name);
   for(const steps of [1,2,15])await drag(622,345,steps);
   await drag(125,210,2);await drag(622,345,3,true);
   await page.mouse.click(32,17);
   const output=await page.evaluate(()=>result.splice(0));
   assert.deepEqual(output,[[name,422,245],[name,422,245],[name,422,245],'click']);
  }
  if(process.env.PS_WIDGETS){
   const keys=JSON.parse(fs.readFileSync(process.env.PS_WIDGETS,'utf8'));
   assert.ok(keys.length);
   for(const key of keys){
    await page.evaluate(n=>window.keyName=n,key);
    await drag(622,345,2);
    const name=key.replace(/^(ps-|e-)/,'');
    const expected=['div-block','flexbox','div'].includes(name)?'container':name;
    assert.deepEqual(await page.evaluate(()=>result.splice(0)),[[expected,422,245]],key);
   }
   console.log('Chrome drag routing passed for',keys.length,'registered types');
  }
  console.log('Fast drops, normal drops, outside releases, Escape and clicks passed');
 }finally{await browser.close()}
})().catch(e=>{console.error(e);process.exitCode=1});
