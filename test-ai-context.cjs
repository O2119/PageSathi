const assert = require('node:assert/strict');
const fs = require('node:fs');
const vm = require('node:vm');
const src = fs.readFileSync('src/pagesathi/assets/js/pagesathi-openai.js','utf8');
const sandbox = {
    document: {addEventListener() {}, querySelector() {}},
    window: {PageSathiOpenAI:{}},
    pagesathi:{documents:{getCurrent:()=>doc},selection:{getElements:()=>selected}}
};
let selected=[];
const item=(type,settings={},children=[])=>({
    model:{get:key=>key==='elType'? type : undefined},
    settings:{get:key=>settings[key]},children
});
const heading = item('heading');
const header = item('container',{html_tag:'header'},[heading]);
const hero = item('container',{_title:'Main Hero'});
const footer = item('container',{_element_id:'site-footer'});
const doc={config:{type:'wp-page'},container:{children:[header,hero,footer]}};
vm.runInNewContext(src.replace('    function setScope(item)', '    globalThis.detect=detect; globalThis.resolve=contextFor; function setScope(item)'),sandbox);
const resolve=q=>sandbox.resolve(q,'redesign',selected[0]);
assert.equal(resolve('header').target,header);
assert.equal(resolve('footer').target,footer);
assert.equal(resolve('hero').target,hero);
assert.throws(()=>resolve('Header and Footer'));
assert.throws(()=>resolve('Sidebar'));
selected=[heading];
assert.equal(resolve('rewrite').label,'Page › Header › heading');
assert.throws(()=>resolve('Footer'));
selected=[];
doc.container.children.push(item('container',{html_tag:'footer'}));
assert.throws(()=>resolve('footer'),/Multiple/);
doc.container.children=[];
assert.throws(()=>resolve('footer'),/Theme Builder/);
for(const role of ['header','footer']){
    doc.config.type=role;
    assert.equal(resolve('redesign').summary.document.toLowerCase(),role);
    assert.equal(resolve(role).label.toLowerCase(),role);
}
console.log('PASS region matching and template guards');

doc.config.type='product';
assert.equal(sandbox.detect('Gallery and price'),'product');
assert.equal(resolve('redesign').label,'Single Product');
doc.container.children=[hero];
assert.equal(sandbox.detect('product page banao'),'product');
assert.equal(sandbox.detect('redesign'),'redesign');
doc.config.type='wp-page';
assert.equal(sandbox.detect('Create a product page with images'),'product');
assert.equal(sandbox.detect('add section'),'section');
console.log('PASS Single Product routing');
