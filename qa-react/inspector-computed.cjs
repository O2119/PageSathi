const {chromium}=require('playwright-core'),fs=require('fs'),assert=require('node:assert/strict'),path=require('path');
(async()=>{
 const b=await chromium.launch({channel:'chrome'});
 try{
 const p=await b.newPage();
 const file=fs.readFileSync(path.join(__dirname,'../src/pagesathi/assets/js/pagesathi-common-inspector.js'),'utf8');
 await p.setContent('<style>:root{--brand:#123456}button{background:var(--brand);border:none;padding:8px 16px;border-radius:12px}button:hover{background:#aaa}@media(max-width:767px){button{background:#1234ab}}</style><section class="e-con" data-id="1" style="background:linear-gradient(red, blue)"><div data-id="2"><button class="pagesathi-button">Go</button></div></section>');
 await p.addScriptTag({content:'const __=t=>t;'+file.slice(file.indexOf('    function canvasColor('),file.indexOf('    function AppliedStyles('))});
 const read=()=>p.evaluate(()=>canvasValues(document.querySelector('div')));
 const v=await read();assert.equal(v.bg,'#123456');assert.equal(v.padding,'8px 16px');assert.equal(v.radius,'12px');
 assert.match(await p.evaluate(()=>canvasValues(document.querySelector('section')).art),/linear-gradient/);
 await p.locator('button').hover();assert.equal((await read()).bg,'#AAAAAA');
 await p.mouse.move(240,200);await p.setViewportSize({width:390,height:720});assert.equal((await read()).bg,'#1234AB');
 await p.locator('button').evaluate(n=>n.style.backgroundColor='rgba(255,0,0,0.5)');assert.equal((await read()).bg,'#FF000080');
 console.log('Computed styles passed');
 }finally{await b.close()}
})().catch(e=>{console.error(e);process.exitCode=1});
