const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');
const assert = require('node:assert/strict');
const source = fs.readFileSync(path.join(__dirname,'../assets/admin-ui.js'),'utf8');
const markup=fs.readFileSync(path.join(__dirname,'../src/class-gamb-admin.php'),'utf8');
assert.match(markup, /'1\. Preparar e validar'.*'validation'=>'Validar'/);
assert.match(markup, /'3\. Operação e manutenção'.*'updates'=>'Atualizações do plugin'/);
assert.equal((markup.match(/data-validate-all/g)||[]).length,1);
for(const name of ['origin-audit','publication-audit','diagnostics','destination-audit']){
  assert.match(markup, new RegExp('<details[^>]+id="panel-'+name+'"'));
}
assert.match(markup, /id="panel-publication-audit" data-delivered-section hidden/);
assert.match(markup, /class="gamb-convert-dock"/);
assert.match(markup, /id="panel-activity"/, 'Preservar o painel e seu identificador');
assert.match(markup, /class="gamb-sidebox gamb-plugin-control" tabindex="0"[^>]+aria-describedby="gamb-plugin-state-help"/);
const css=fs.readFileSync(path.join(__dirname,'../assets/admin-ui.css'),'utf8');
assert.match(markup, /data-process-cancel.*Cancelar.*data-process-clear.*Limpar processamento/);
assert.match(markup, /data-activate-static/);
assert.match(markup, /data-restore-settings/);
assert.match(css, /\.gamb-plugin-control:not\(:hover\):not\(:focus-within\) \[data-plugin-message\]/);
assert.match(css, /\.gamb-scope-content \.gamb-field-heading\s*\{\s*display: flex;\s*position: absolute;/);
assert.match(markup, /'2\. Segurança e desempenho'.*'guard'=>'Exposição e acesso'/);
assert.match(markup, /data-static-problem data-open-panel="analysis"/);
const clock={window:{gambGuardData:{timezone:'America/Sao_Paulo'}},Intl,Date};
vm.runInNewContext(fs.readFileSync(path.join(__dirname,'../assets/admin-insights.js'),'utf8'),clock);
assert.equal(clock.window.gambAdminTime('2026-11-24T01:47:22+00:00'),'23/11/2026, 22:47:22 · America/Sao_Paulo');
assert.equal(clock.window.gambAdminTime('2026-11-23 22:47:22'),'23/11/2026 22:47:22 · America/Sao_Paulo');

// Failures of the response or the progress request must not keep the form locked.
(async () => {
  const failures = [];
  const progress = {
    AbortController, busy:false, last:null, detachedId:'', settingsUI:{markPublicationError(){}},
    local:(label,status,message,percent)=>({label,status,message,percent}),
    render(state){progress.last=state;},
    terminal:state=>['success','error','warning','cancelled'].includes(state.status),
    lock(value){progress.busy=value;},
    fail(error){failures.push(error.message);},
    stopWatching(){}, watch(){},
    publication:async()=>{},
    operationStatus:async()=>{throw new Error('Sem resposta de progresso');},
  };
  vm.createContext(progress);
  vm.runInContext(source.slice(source.indexOf('    async function task('),source.indexOf('    function load(')),progress);
  for (const percent of [33,66]) {
    progress.request=async route=>{
      if(route==='operations')return {id:'test-'+percent,status:'running',percent};
      throw new Error('Resposta interrompida em '+percent+'%');
    };
    await progress.task('settings','settings',{});
    assert.equal(progress.busy,false);
    assert.match(failures.at(-1),new RegExp(String(percent)));
  }
  progress.request=async route=>route==='operations'?{id:'retry',status:'queued'}:{success:true};
  let saved=false;
  await progress.task('settings','settings',{},()=>{saved=true;});
  assert.equal(saved,true,'Uma resposta de gravação bem-sucedida independe da consulta de progresso.');
  assert.equal(progress.busy,false);

  let expire, signal;
  const transport = vm.createContext({
    AbortController, config:{nonce:'test'}, routeUrl:x=>x,
    setTimeout(callback){expire=callback;return 1;}, clearTimeout(){},
    fetch(url,options){signal=options.signal;return new Promise((resolve,reject)=>signal.addEventListener('abort',()=>reject(new Error('abort'))));},
  });
  vm.runInContext(source.slice(source.indexOf('    async function request('),source.indexOf('    function lock(')),transport);
  const timedOut=transport.request('settings',{},20);
  expire();
  await assert.rejects(timedOut,/Tempo de resposta/);
  assert.equal(signal.aborted,true);

  const reloaded = vm.createContext({
    busy:false, observing:false, detachedId:'', last:null,
    operationStatus:async()=>({id:'ongoing',status:'running',percent:66}),
    terminal:state=>state.status==='error',
    render(state){reloaded.last=state;},
    lock(value){reloaded.busy=value;},
    watch(id){reloaded.watched=id;},
  });
  vm.runInContext(source.slice(source.indexOf('    function observe('),source.indexOf('    observe();')),reloaded);
  reloaded.observe();
  await new Promise(resolve=>setImmediate(resolve));
  assert.equal(reloaded.watched,'ongoing','Recarregar durante a operação retoma a consulta pelo identificador existente.');
  assert.equal(reloaded.last.percent,66);
  console.log('Falhas aos 33% e 66%, nova tentativa, reabertura e limite HTTP do painel aprovados.');
})().catch(error=>{console.error(error);process.exitCode=1;});
// Pequena fixture DOM: verifica contratos dos controles sem acessar servidor ou backups reais.
function element(tag) {
  return {tag,children:[],dataset:{},attributes:{},listeners:{},textContent:'',title:'',
    appendChild(child){this.children.push(child);return child;},replaceChildren(){this.children=[];},
    setAttribute(name,value){this.attributes[name]=value;},addEventListener(name,callback){this.listeners[name]=callback;}};
}
const nodes={};
for(const selector of ['[data-publication-badge]','[data-publication-message]','[data-section-badge="static"]','[data-section-badge="guard"]','[data-backup-list]','[data-update-status]','[data-installed-version]','[data-github-version]','[data-token-badge]','#gamb-github-token','[data-remove-github-token]'])nodes[selector]=element('div');
const publication={label:'Atualizado',tone:'success',message:'Entrega registrada.',sections:{static:{label:'Atenção',tone:'warning',message:'Diagnóstico com alerta.'},guard:{label:'Impedimento',tone:'error',message:'Auditoria reprovada.',target:'publication-audit'}}};
const rows=[{filename:'fixture.sql',created_at:'23/11/2026',size_formatted:'1 MB',download_url:'https://example.test/download?file=fixture.sql'}];
let confirmations=0,deletions=0,tokenRemovals=0,confirmToken=false;
const publicationWindow={};vm.runInNewContext(source,{window:publicationWindow,document:{addEventListener(){}}});
const context=vm.createContext({
  window:publicationWindow,publicationData:null,publicationFields:[],activationIssue:null,
  root:{querySelector:selector=>nodes[selector],querySelectorAll:()=>[]},document:{createElement:element},busy:false,
  request:async route=>{assert(['publication-status','backups','github-token/remove'].includes(route));if(route==='github-token/remove'){tokenRemovals++;return {token_configured:false,token_locked:false};}return route==='backups'?rows:publication;},
  confirm:()=>{confirmations++;return confirmToken;},task:()=>{deletions++;},
  locked:new Map(), render:()=>{}, local:()=>{}, fail:error=>{throw error;},
  lock:value=>{const remove=nodes['[data-remove-github-token]'];if(value){context.locked.set(remove,remove.disabled);remove.disabled=true;}else{remove.disabled=context.locked.get(remove);context.locked.clear();}context.busy=value;},
});
for(const name of ['sectionBadges','renderPublicationBadge','publication','backups','githubTokenState','removeGithubToken','security']){
  const start=source.indexOf('    function '+name+'(');
  const line=start<0?'':source.slice(start).split(/\r?\n    (?:function |var |root\.|window\.)/)[0];
  assert(line,'Função ausente: '+name);vm.runInContext(line,context);
}
(async()=>{
  for (const [installed,latest,version_order,installedTone,githubTone,pulse] of [
    ['5.6.8-rc.2','5.6.7',1,'success','error','false'],
    ['5.6.8-rc.2','5.6.8',-1,'error','success','true'],
    ['5.6.8','5.6.8',0,'success','success','false'],
    ['5.6.8',null,null,'neutral','neutral','false'],
  ]) {
    context.security({installed,latest,version_order,update_available:version_order===-1});
    const local=nodes['[data-installed-version]'], remote=nodes['[data-github-version]'];
    assert.equal(local.textContent,installed);
    assert.equal(local.dataset.tone,installedTone);
    assert.equal(remote.dataset.tone,githubTone);
    assert.equal(remote.dataset.pulse,pulse);
    assert.equal(nodes['[data-update-status]'].hidden,version_order!==-1);
  }
  await context.publication();
  assert.equal(nodes['[data-section-badge="static"]'].dataset.tone,'warning');
  assert.equal(nodes['[data-section-badge="guard"]'].textContent,'Impedimento');
  assert.equal(nodes['[data-section-badge="guard"]'].title,'Auditoria reprovada.');
  assert.equal(nodes['[data-section-badge="guard"]'].dataset.target,'publication-audit');
  assert.equal(nodes['[data-publication-badge]'].textContent,'Impedimento');
  context.sectionBadges(undefined);
  publication.sections.guard={label:'Verificado',tone:'success',message:'Auditoria aprovada.'};
  await context.publication();assert.equal(nodes['[data-section-badge="guard"]'].dataset.tone,'success');
  await context.backups();
  const table=nodes['[data-backup-list]'].children[0],row=table.children[1].children[0];
  const cell=row.children[3],controls=cell.children[0],[download,remove]=controls.children;
  assert.equal(cell.tag,'td');assert.equal(controls.className,'gamb-backup-actions');
  assert.equal(row.children[0].className,'gamb-backup-sql');
  assert.equal(download.className,'button button-primary');assert.equal(remove.className,'button gamb-button-danger');
  assert.equal(download.href,rows[0].download_url);
  assert.equal(download.attributes['aria-label'],'Baixar fixture.sql');
  assert.equal(remove.attributes['aria-label'],'Excluir fixture.sql');
  remove.listeners.click();assert.equal(confirmations,1);assert.equal(deletions,0,'Não excluir após cancelamento.');
  context.busy=true;remove.listeners.click();assert.equal(confirmations,1,'Não iniciar exclusão durante outra operação.');
  rows.length=0;await context.backups();assert.equal(nodes['[data-backup-list]'].children.length,0);assert.equal(nodes['[data-backup-list]'].textContent,'Nenhuma cópia de segurança registrada.');
  context.busy=false;
  const field=nodes['#gamb-github-token'], tokenButton=nodes['[data-remove-github-token]'], badge=nodes['[data-token-badge]'];
  field.closest=()=>({hidden:false});field.focus=()=>{field.focused=true;};
  field.value='typed-but-unsaved';
  context.security({installed:'5.5.5',latest:'5.5.5',token_configured:true,token_locked:false});
  assert.equal(badge.dataset.tone,'success');assert.equal(field.disabled,true);assert.equal(field.value,'');
  assert.equal(field.placeholder,'****************');assert.equal(tokenButton.disabled,false);
  await context.removeGithubToken();assert.equal(tokenRemovals,0,'Cancelar conserva a credencial.');
  context.githubTokenState({token_configured:true,token_locked:true});
  confirmToken=true;await context.removeGithubToken();assert.equal(tokenRemovals,0,'Token do servidor é protegido.');
  context.githubTokenState({token_configured:true,token_locked:false});
  await context.removeGithubToken();assert.equal(tokenRemovals,1);assert.equal(field.placeholder,'');
  assert.equal(field.disabled,false);assert.equal(tokenButton.disabled,true);assert.equal(badge.dataset.tone,'neutral');assert.equal(field.focused,true);
  field.value='still-editing';context.githubTokenState({token_configured:false,token_locked:false});assert.equal(field.value,'still-editing');
  console.log('Regressões de badges, backups, estados do token e remoção confirmada aprovadas.');
})().catch(error=>{console.error(error);process.exitCode=1;});

// Folder validation uses the shared severity badge and an independent success marker.
const folderMarkup=markup.slice(markup.indexOf('<div data-delivery-local'),markup.indexOf('<p class="gamb-callout" data-delivery-zip'));
assert.match(folderMarkup, /<label[^>]+for="gamb-local_dir"[\s\S]+id="gamb-delivery-path-help"[\s\S]+<input[^>]+id="gamb-local_dir"[\s\S]+data-destination-valid[^>]+hidden[\s\S]+data-destination-suggest[\s\S]+data-destination-check[\s\S]+data-destination-create[\s\S]+role="status"[\s\S]+class="gamb-badge" data-destination-result data-tone="neutral"/);
const insightSource=fs.readFileSync(path.join(__dirname,'../assets/admin-insights.js'),'utf8');
const statusCode=insightSource.slice(insightSource.indexOf('    var pathRevision='),insightSource.indexOf('    var publicInput='));
const taskCode=insightSource.slice(insightSource.indexOf('    function destination(make)'),insightSource.indexOf("    root.querySelector('[data-destination-check]').addEventListener"));
const folder={result:{dataset:{tone:'neutral'},textContent:''},icon:{hidden:true},create:{disabled:false},path:{value:'/public'},proposed(){},explainDelivery(){}};
folder.root={querySelector:key=>key==='[data-destination-result]'?folder.result:folder.icon};
folder.api={task(kind,route,body,success,failure){folder.response={body,success,failure};}};
vm.runInNewContext(statusCode+taskCode,folder);
folder.destination(false);
folder.response.success({path:'/public',exists:true,writable:true,can_create:false,message:'Valid'});
assert.equal(folder.result.dataset.tone,'success');
assert.equal(folder.icon.hidden,false);
assert.equal(folder.create.disabled,true);
folder.invalidate();
assert.equal(folder.icon.hidden,true);
folder.destination(false);
folder.response.success({path:'/public',exists:false,writable:true,can_create:true,message:'Missing'});
assert.equal(folder.result.dataset.tone,'warning');
assert.equal(folder.create.disabled,false);
folder.destination(true);
assert.equal(folder.response.body.create,true);
folder.response.success({path:'/public',exists:true,writable:true,can_create:false,created:true,message:'Created'});
assert.equal(folder.icon.hidden,false);
folder.destination(false);
folder.response.failure({message:'Rejected'});
assert.equal(folder.result.dataset.tone,'error');
assert.equal(folder.icon.hidden,true);
folder.destination(false);
const earlier=folder.response;
folder.path.value='/other';folder.invalidate();folder.path.value='/public';folder.invalidate();
earlier.success({path:'/public',exists:true,writable:true,can_create:false,message:'Stale'});
assert.equal(folder.result.dataset.tone,'neutral');
assert.equal(folder.icon.hidden,true);
folder.destination(false);
folder.response.success({path:'/public',exists:true,writable:false,can_create:false,message:'No write permission'});
assert.equal(folder.result.dataset.tone,'error');
assert.equal(folder.icon.hidden,true);

require('./coming-soon.cjs');

const badgeContext={window:{},document:{addEventListener(){}}};
vm.runInNewContext(source,badgeContext);
const badge=badgeContext.window.gambPublicationBadgeState;
const published={label:'Atualizado',tone:'success',message:'OK'};
assert.equal(badge(published,[],null).target,'');
assert.equal(badge(published,[{dataset:{blockingActive:'true'}}],null).target,'fields');
assert.equal(badge(published,[{dataset:{blockingActive:'false'}}],null).tone,'warning');
const diagnostics={...published,sections:{static:{tone:'warning',target:'diagnostics'},guard:{tone:'error',target:'publication-audit'}}};
assert.equal(badge(diagnostics,[],null).target,'publication-audit');
assert.equal(badge(diagnostics,[],{target:'url',message:'Destino incorreto'}).target,'url');
assert.equal(badge({...published,tone:'warning'},[],null).target,'convert');
assert.match(markup, /button[^>]*data-publication-badge/);
console.log('Tag de publicação: prioridade de impedimentos, alertas e navegação sequencial aprovada.');
