const {JSDOM}=require('jsdom');
const assert=require('node:assert/strict');
const fs=require('node:fs');
const script=fs.readFileSync('pagesathi/assets/js/pagesathi-theme-contact-form.js','utf8');
async function run(mode){
 const dom=new JSDOM('<div class="pagesathi-hts-contacts"><form><input class="contact-name"><input class="contact-email"><textarea class="contact-message"></textarea><input name="contactform_nonce" value="fixture"><input name="form_id" value="9"><input name="post_id" value="7"><input class="privacy-policy-checkbox" type="checkbox"><input type="submit"><p class="validate-message"></p></form></div>',{runScripts:'outside-only'});
 const w=dom.window, form=w.document.querySelector('form'), field=sel=>form.querySelector(sel);
 w.hostingerElementorContactForm={ajax_url:'/fixture',error:'offline'};
 let sent=0, payload;
 w.fetch=async(url,opt)=>{
   sent++;payload=Object.fromEntries(opt.body);
   assert.equal(url,'/fixture');assert.equal(opt.method,'POST');
   if(mode==='offline')throw new Error('offline');
   return {ok:mode!=='http',json:async()=>mode==='invalid'?null:{success:mode!=='rejected',data:{message:'<b>result</b>'}}};
 };
 w.eval(script);
 w.document.dispatchEvent(new w.Event('DOMContentLoaded'));
 field('.contact-name').value='local';
 field('.contact-email').value='a@example.technology';
 field('.contact-email').dispatchEvent(new w.Event('input'));
 assert(!field('.contact-email').classList.contains('not-valid'));
 field('.privacy-policy-checkbox').checked=true;
 for(let i=0;i<2;i++)form.dispatchEvent(new w.Event('submit',{cancelable:true}));
 assert.equal(sent,1);
 assert.equal(field('[type=submit]').disabled,true);
 await new Promise(r=>setImmediate(r));
 assert.deepEqual(payload,{name:'local',email:'a@example.technology',action:'submit_elementor_contactform',privacy_policy:'on',date:'',message:'',post_id:'7',form_id:'9',nonce:'fixture'});
 assert(!field('[type=submit]').disabled && !form.hasAttribute('aria-busy'));
 assert.equal(field('.contact-name').value,mode==='success'?'':'local');
 assert.equal(field('b'),null);
 assert.equal(field('p').textContent,['offline','invalid'].includes(mode)?'offline':'<b>result</b>');
 dom.window.close();
 console.log('PASS contact form '+mode);
}
(async()=>{for(const mode of ['success','rejected','invalid','http','offline'])await run(mode);})().catch(err=>{console.error(err);process.exitCode=1;});
