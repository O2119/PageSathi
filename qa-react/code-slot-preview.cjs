const {chromium}=require('playwright-core'),assert=require('node:assert/strict'),fs=require('node:fs');
(async()=>{
 const browser=await chromium.launch({channel:'chrome'});
 try{
  const page=await browser.newPage();
  const src=fs.readFileSync(require('path').join(__dirname,'../src/pagesathi/assets/js/pagesathi-code-view.js'),'utf8');
  await page.addScriptTag({content:src.slice(src.indexOf('    const slotPattern='),src.indexOf('    async function addNative('))});
  const test=await page.evaluate(()=>{
    const el=document.createElement('div'),widget={view:{el},model:{get:()=> 'woocommerce-products'}};
    window.pagesathi={documents:{getCurrent:()=>({id:2,container:{children:[{id:'1234567',settings:{get:()=> 'ps-code-slot'},children:[widget]}]}})}};
    const out=document.createElement('div');
    window.surface={id:2,html:'<div data-ps-native-slot="1234567"></div>',port:{postMessage:v=>out.innerHTML=v.slotPreview['1234567']}};
    syncSlotPreview(surface);
    const empty=out.textContent;
    el.innerHTML='<li class="product">Test product</li><svg class="e-font-icon-svg"></svg><svg class="e-font-icon-svg" width="32"></svg><svg></svg><script>invalid()</script>';
    syncSlotPreview(surface);
    return [empty.includes('No products'),out.textContent,...Array.from(out.querySelectorAll('svg'),n=>n.style.width),el.firstElementChild.nextElementSibling.style.width];
  });
  assert.deepEqual(test,[true,'Test product','1em','','','']);
  console.log('PASS empty, populated, isolated SVG sizing, original widget unchanged');
 }finally{await browser.close();}
})().catch(e=>{console.error(e);process.exitCode=1;});
