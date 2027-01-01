const fs=require('fs'),path=require('path'),os=require('os'),cp=require('child_process');
const src=fs.readFileSync(path.join(__dirname,'../src/pagesathi/assets/js/pagesathi-code-view.js'),'utf8');
const chunk=(a,b)=>src.slice(src.indexOf(a),src.indexOf(b,src.indexOf(a)));
const dir=fs.mkdtempSync(path.join(os.tmpdir(),'ps-qa-'));
const html=path.join(dir,'test.html');
fs.writeFileSync(html,`<body><output></output><script>
try{
const panel=document.body,state={tab:'html'},cm={scrollIntoView(){}},syncControls=()=>{},showSource=()=>{};
${chunk('    function button(', '    const config=')}
${chunk('    let inspector','    const wanted')}
${chunk('    function remember(', '    function previewBoot(')}
${chunk('    function htmlTokens(', '        return tokens;')} return tokens;}
const doc=t=>({getValue:()=>t,posFromIndex:x=>x,setSelection(){},replaceRange(v,a,b){t=t.slice(0,a)+v+t.slice(b)}});
const h=doc('<section><h2>Share, then get out of the way</h2><p class="same">First</p><p class="same">Second</p><a href="/"><svg><path/></svg><span>Buy</span></a><img src="old"></section>'),css=doc('');
const session={docs:{html:h,css},id:1};
const pick=index=>inspect({id:1,html:h.getValue(),index,styles:{}});
const set=(name,v)=>{let el=inspector.querySelector('[aria-label="'+name+'"]');if(!el)throw Error(name);el.value=v;el.oninput();if(!el.validity.valid)throw Error(el.validationMessage)};
const ok=(x)=>{if(!x)throw Error(h.getValue()+css.getValue())};
pick(1);set('HTML Tag','h3');set('Title','A & B');ok(h.getValue().includes('<h3>A &amp; B</h3>'));
pick(3);set('Text color','#aa0033');set('Font size (px)','17');set('Text','New');ok(h.getValue().includes('<p class="same">First</p>')&&h.getValue().includes('>New</p>')&&css.getValue().includes('17px')&&h.getValue().split('data-ps-style').length===2);
pick(4);set('Text','Go');set('Link','/plans/');set('Effect','Pulse');ok(h.getValue().includes('href="/plans/"><svg><path/></svg><span>Go</span>')&&css.getValue().includes('psPulse'));
pick(8);set('Alt text','Demo');set('Image URL','/new.png');ok(h.getValue().includes('alt="Demo" src="/new.png"')&&!document.body.innerText.includes('Create widget draft'));
const fixture='<header><nav><a href="/go">Home</a></nav></header><form><input type="checkbox" required><textarea></textarea><select><option value="1">Red</option><option value="2">Blue</option></select></form><details><summary>More</summary></details><progress value="3"></progress><video><source src="/old.mp4"></video><iframe src="/old"></iframe><table><tr><td>Cell</td></tr></table><div role="dialog"></div><div class="product-card"><h2>Product</h2></div><div class="navbar"><a>Go</a></div><ul><li>Item</li></ul>';
const load=text=>h.replaceRange(text,0,h.getValue().length);
load(fixture);
function select(sel,name,layout={}){
 const t=document.createElement('template');t.innerHTML=h.getValue();
 const index=Array.from(t.content.querySelectorAll('*')).indexOf(t.content.querySelector(sel));
 inspect({id:1,index,html:h.getValue(),styles:{},layout});
 if(inspector?.querySelector('header b').textContent!=='Edit '+name)throw Error('Wrong type '+sel+' '+inspector?.innerText);
}
select('header','Header');select('nav','Navigation Menu');select('nav a','Menu Link');
ok(inspector.querySelector('button[title="Edit parent Navigation Menu"]'));
select('input','Checkbox');set('Required','no');set('Checked','yes');ok(!h.getValue().includes('required')&&h.getValue().includes('checked=""'));
select('textarea','Textarea');set('Default text','<Hello>');set('Default text','<Updated>');ok(h.getValue().includes('&lt;Updated&gt;</textarea>'));
select('select','Dropdown');set('Option 2','Green');ok(h.getValue().includes('value="2">Green</option>'));
select('details','Accordion');set('Open by default','yes');ok(h.getValue().includes('<details open="">'));
select('progress','Progress Bar');set('Value','8');ok(h.getValue().includes('value="8"'));
select('video','Video Player');set('Media URL','/new.mp4');ok(h.getValue().includes('src="/new.mp4"'));
select('iframe','Embed');set('Embed title','Map');ok(h.getValue().includes('title="Map"'));
select('td','Table Cell');set('Text','Updated');ok(h.getValue().includes('>Updated</td>'));
select('[role]','Popup');select('.product-card','Card');select('.navbar','Navigation Menu');select('ul','List');set('List markers','circle');ok(css.getValue().includes('list-style-type: circle'));
load('<div><a>Go</a></div>');select('div','Flex Container',{flex:true});set('Gap (px)','12');ok(css.getValue().includes('gap: 12px'));select('a','Button',{button:true});

load('<h1 class="hero">Build better <span class="tone">today</span></h1>');
select('h1','Heading');set('Title','Build faster');set('Title part 2','tomorrow');
ok(h.getValue()==='<h1 class="hero">Build faster <span class="tone">tomorrow</span></h1>');
load('<nav><a href="/one">One</a><a href="/two">Two</a></nav>');select('nav','Navigation Menu');
ok(inspector.querySelectorAll('.ps-edit-nav-link').length===2);
load('<div style="display:flex"></div>');select('div','Flex Container',{flex:true});
set('Align items','center');set('Wrap','wrap');ok(css.getValue().includes('align-items: center')&&css.getValue().includes('flex-wrap: wrap'));
const types={header:'Header',footer:'Footer',nav:'Navigation Menu',main:'Main Container',article:'Article',aside:'Sidebar',ul:'List',ol:'Numbered List',li:'List Item',form:'Form',input:'Input Field',textarea:'Textarea',select:'Dropdown',video:'Video Player',audio:'Audio Player',iframe:'Embed',table:'Table',blockquote:'Quote',hr:'Divider',details:'Accordion',summary:'Accordion Title',figure:'Media',figcaption:'Caption',progress:'Progress Bar',strong:'Rich Text',em:'Rich Text',code:'Code Block',pre:'Code Block',dialog:'Popup',img:'Image',button:'Button',a:'Link',h1:'Heading',h6:'Heading',span:'Text Editor',section:'Container',label:'Label',meter:'Meter',address:'Address',picture:'Picture',svg:'Icon'};
for(const [tag,type] of Object.entries(types)){
 load('<'+tag+'></'+tag+'>');select(tag,type);
}
const pair=cloneSource('<div id="demo"><label for="email">Email</label><input id="email" aria-labelledby="demo"><a href="#email">Go</a></div>','');
const copy=sourceTree(pair.html).root;
ok(copy.querySelector('input').id===copy.querySelector('label').htmlFor&&copy.querySelector('input').id!=='email');
ok(copy.querySelector('a').getAttribute('href')==='#'+copy.querySelector('input').id);
ok(copy.querySelector('input').getAttribute('aria-labelledby')===copy.querySelector('div').id);
load('<div><h2>Broken</div>');let rejected=false;
try{arrange(session,1,'duplicate')}catch(e){rejected=e.message.includes('matching HTML')}
ok(rejected);

document.querySelector('output').textContent='PASSED';
}catch(e){document.querySelector('output').textContent=e.stack}
</script></body>`);
const result=cp.execFileSync(process.env.CHROME_BIN||'C:/Program Files/Google/Chrome/Application/chrome.exe',['--headless','--disable-background-networking','--no-first-run','--user-data-dir='+path.join(dir,'profile'),'--dump-dom',require('url').pathToFileURL(html).href],{encoding:'utf8',timeout:16000,stdio:['ignore','pipe','ignore']});
console.log(result.match(/<output>([\s\S]*?)<\/output>/)?.[1]||result.slice(0,130));

if(!result.includes('<output>PASSED</output>'))process.exitCode=1;
fs.rmSync(dir,{recursive:true,force:true,maxRetries:3});
