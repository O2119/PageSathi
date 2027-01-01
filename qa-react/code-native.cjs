const fs=require('fs'),assert=require('node:assert/strict'),{chromium}=require('playwright-core');
(async()=>{
 const b=await chromium.launch({channel:'chrome'});
 try{
 const page=await b.newPage();
 const src=fs.readFileSync('assets/js/pagesathi-code-view.js','utf8');
 const part=(a,b)=>src.slice(src.indexOf('    function '+a+'('),src.indexOf('    function '+b+'('));
 await page.route('https://qa.invalid/**',r=>r.fulfill({body:'<body></body>',contentType:'text/html'}));
 await page.goto('https://qa.invalid/');
 await page.addScriptTag({content:part('escapeField','controlRule')+part('nativeLayout','backupKey')+part('htmlTokens','formatHTML')});
 const plan=await page.evaluate(html=>nativeLayout({html}),"<style>.hero{display:flex;flex-direction:column;background-color:#f0f4fa;padding:24px}.welcome{color:#123456;font-size:36px}@media(max-width:767px){.welcome{font-size:22px}}</style><section class=\"hero\"><h2 class=\"welcome\">Welcome to AppSathi</h2><p>Build your website easily.</p><a href=\"/plans/\">Get Started</a><img src=\"/logo.jpg\" alt=\"logo\"></section>");
 assert.equal(plan.elType,'container');assert.equal(plan.settings.padding.left,'24');
 assert.equal(plan.settings.background_color,'#f0f4fa');
 assert.deepEqual(plan.elements.map(c=>c.widgetType),['heading','text-editor','button','image']);
 assert.equal(plan.elements[0].settings.typography_font_size_mobile.size,22);
 assert.equal(plan.elements[0].settings.title_color,'#123456');
 assert.equal(plan.elements[2].settings.link.url,'/plans/');
 const fallback=['<script>alert(0)</script>','<div onclick="fn()">X</div>','<p>Hello <b>there</b></p>','<p>[test]</p>','<a href="javascript:void(0)">x</a>','<svg></svg>','<form></form>','<div><div></div></div>','<style>.foo:hover{color:red}</style><p class="foo">Link</p>'];
 for(const html of fallback)await assert.rejects(()=>page.evaluate(html=>nativeLayout({html}),html));
 await assert.rejects(()=>page.evaluate(()=>nativeLayout({html:'<p>OK</p>',js:'x()'})));
 const checks=await page.evaluate(()=>{
 const m=nativeLayout({html:'<section><h2>Hello</h2><p>Welcome</p></section>'});
 const live=visualSource([m]),id=m.elements[0].id;
 const update=livePlan(live,{...live,html:live.html.replace('Hello','Updated'),css:live.css.replace('{','{ color: #123456;')});
 const add=livePlan(live,{...live,html:live.html.replace('</section>','<a href="/demo/">Button</a></section>')});
 const remove=livePlan(live,{...live,html:live.html.replace(/<h2[^>]*>Hello<\/h2>/,'')});
 let refused=0;
 for(const draft of [{...live,html:live.html.replace('</h2>','')},{...live,css:live.css.replace('{','{color:#;')},{...live,html:live.html.replace('Hello','<script>alert(0)</script>')}])try{livePlan(live,draft)}catch(_){refused++}
 return [update.changes.get(id),add.add[0].model.widgetType,remove.remove[0]===id,refused];
 });
 assert.deepEqual(checks,[{title:'Updated',title_color:'#123456'},'button',true,3]);
 console.log('Passed native conversion and fallback tests');
 }finally{await b.close()}
})().catch(e=>{console.error(e.stack.slice(0,400));process.exitCode=1});
