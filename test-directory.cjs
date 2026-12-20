// Run after assembly. Exercise the onboarding switch without a remote provider.
const fs = require('node:fs');
const vm = require('node:vm');
const assert = require('node:assert/strict');
const acorn = require('acorn');
const files = Object.keys(require('./methods.json'));
const names = /\/(?:modules\/(?:pro-install|pro-setup-promotion)|packages\/pro-setup-promotion)\/|\/(?:install-pro|pro-install-screen)\.php$/;
const actions = /pagesathi_do_pro_install|pagesathi_upload_and_install_pro|uploadAndInstallPro|install-pro-logo\.png|ProInstall\\Plugin_Installer/;
for (const name of files) {
 assert(!names.test(name),name);
 if (/\.(?:php|js)$/.test(name)) assert(!actions.test(fs.readFileSync(name,'utf8')),name);
}
console.log('PASS no inherited installer modules, upload actions or install routes in generated assets');
(async()=>{
 for (const suffix of ['.js','.min.js']) {
  const code=fs.readFileSync('pagesathi/assets/js/packages/onboarding/onboarding'+suffix,'utf8');
  const start=code.indexOf('function useCheckProInstallScreen(');
  assert(start>=0);
  const end=acorn.parseExpressionAt(code,start,{ecmaVersion:'latest'}).end;
  const hook=vm.runInNewContext('('+code.slice(start,end)+')',{react:{useCallback:f=>f}});
  assert.equal((await hook()()).shouldShowProInstallScreen,false);
 }
 console.log('PASS onboarding skips the premium screen in both scripts without a network request');
})().catch(error=>{console.error(error);process.exitCode=1;});
