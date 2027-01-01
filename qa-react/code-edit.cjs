const assert=require("node:assert/strict"),fs=require("node:fs");
const src=fs.readFileSync(require("path").join(__dirname,"../src/pagesathi/assets/js/pagesathi-code-view.js"),"utf8");
assert.doesNotMatch(src,/setupFull|setupEditing|setupInline|showModal/);
const {values,dirty,markSaved,modes}=Function(src.slice(src.indexOf("    const modes="),src.indexOf("    let surface,"))+"return {values,dirty,markSaved,modes}")();
const s={docs:{}};
for(const k of Object.keys(modes))s.docs[k]={v:1,getValue(){return k+this.v},changeGeneration(){return this.v},isClean(g){return g===this.v}};
markSaved(s);
assert.equal(dirty(s),false);
for(const k of ["html","css","js"]){
 s.docs[k].v++;
 assert.equal(dirty(s),true);
 markSaved(s);assert.equal(dirty(s),false);
}
assert.deepEqual(values(s),{html:"html2",css:"css2",js:"js2"});
console.log("Single sidebar state tests passed");

const closeLogic=src.slice(src.indexOf('    function leave()'),src.indexOf('    async function request('));
const close=Function('session','dirty','confirm',`let closedView,paintTimer,cleared=false;function dismissControls(){} function clearSurface(){cleared=true;}${closeLogic};return {ok:leave(),closedView,cleared};`);
const active={html:'active'}, draft={html:'draft'};
// Closing code keeps the saved draft on the editor canvas. The published version stays unchanged.
assert.deepEqual(close({id:2640,row:{draft,active}},()=>false).closedView,{id:2640,active:draft});
assert.equal(active.html,'active');
assert.deepEqual(close({id:2640,row:{draft:null,active}},()=>false).closedView,{id:2640,active});
assert.equal(close({id:2640,row:{draft,active:null}},()=>false).cleared,true);
assert.equal(close({id:2640,row:{active}},()=>true,()=>false).ok,false);
console.log('Active, draft and cancel tests passed');

const {controlRule,escapeField}=Function(src.slice(src.indexOf('    function escapeField'),src.indexOf('    function kindOf('))+'return {controlRule,escapeField}')();
assert.equal(escapeField('<&"'), '&lt;&amp;&quot;');
const color=controlRule('a{}','.contact_icon','all','color','#123456');
const size=controlRule(color,'.contact_icon','all','font-size','40px');
const updated=controlRule(size,'.contact_icon','all','color','#556677');
assert(!updated.includes('#123456')&&updated.includes('40px')&&updated.includes('#556677'));
assert(controlRule(updated,'.floating_btn','767','right','10px').includes('max-width: 767px'));
console.log('Element control tests passed');


// New blank WordPress pages opt into Canvas once. Existing layouts win.
{
 const native={type:'default',get(key){assert.equal(key,'template');return this.type;},set(key,value){assert.equal(key,'template');this.type=value;}};
 const window={pagesathi:{documents:{getCurrent:()=>({id:12,container:{settings:native}})}}};
 const choose=Function('window',src.slice(src.indexOf('    function pageSettings('),src.indexOf('    function syncLayout('))+'return chooseCanvas;')(window);
 const make=()=>({row:{pageLayout:{}},id:12,blankPage:true});
 for(const data of [{...make(),id:14},{...make(),row:{}},{...make(),blankPage:false},{...make(),layoutChosen:true}]){
   choose(data);assert.equal(native.type,'default');
 }
 native.type='no-title';choose(make());assert.equal(native.type,'no-title');
 native.type='default';const page=make();choose(page);assert.equal(native.type,'pagesathi_canvas');
 native.type='pagesathi_header_footer';choose(page);assert.equal(native.type,'pagesathi_header_footer');
 console.log('Page layout defaults and existing templates passed');
}
