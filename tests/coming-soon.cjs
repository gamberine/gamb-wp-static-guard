const vm = require('node:vm');
const assert = require('node:assert/strict');
const fs = require('node:fs');
let submit, confirms = 0, yes = false;
vm.runInNewContext(fs.readFileSync(require('node:path').join(__dirname,'../assets/coming-soon.js'),'utf8'),{
 document:{addEventListener:(name,callback)=>{assert.equal(name,'submit');submit=callback;}},
 window:{confirm:()=>{confirms++;return yes;}}
});
function attempt(previous,next,checkbox=false){
 const elements={coming_soon_previous:{value:previous?'1':'0'},coming_soon_enabled:checkbox?{type:'checkbox',checked:next}:{type:'hidden',value:next?'1':'0'},coming_soon_confirmed:{value:'0'}};
 let prevented=false;submit({target:{matches:()=>true,elements},preventDefault:()=>prevented=true});
 return {prevented,confirmed:elements.coming_soon_confirmed.value,checked:elements.coming_soon_enabled.checked};
}
assert.equal(attempt(false,true).prevented,true);assert.equal(attempt(true,false).confirmed,'0');
assert.deepEqual(attempt(false,true,true),{prevented:true,confirmed:'0',checked:false});
yes=true;assert.equal(attempt(false,true).confirmed,'1');assert.equal(attempt(true,false).confirmed,'1');
const before=confirms;assert.equal(attempt(true,true).confirmed,'0');assert.equal(confirms,before);
console.log('Coming Soon: confirmação de ativação e desativação, cancelamento e edição sem troca aprovados.');
