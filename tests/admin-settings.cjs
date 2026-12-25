const fs=require('node:fs'),vm=require('node:vm'),assert=require('node:assert/strict');
const source=fs.readFileSync(require('node:path').join(__dirname,'../assets/admin-settings.js'),'utf8');
const flush=()=>new Promise(resolve=>setImmediate(resolve));
function fixture(review=false,pluginState={paused:false,can_toggle:true,message:"Ativo"},shortcodeData=null){
  const nodes={},calls=[],responses=[],events={},all=[];let busy=false,confirmed=false,reloads=0,ui;
  function element(props={}){const e=Object.assign({dataset:{},listeners:{},attributes:{},children:[],value:'',type:'text',disabled:false,hidden:false,textContent:'',readOnly:false,classList:{contains:()=>false},
    appendChild(child){this.children.push(child);return child;},
    addEventListener(k,f){(this.listeners[k]??=[]).push(f);},setAttribute(k,v){this.attributes[k]=v;},setCustomValidity(v){this.validityMessage=v;},reportValidity(){return !this.validityMessage;},focus(){this.focused=true;},
    dispatchEvent(event){for(const f of this.listeners[event.type]||[])f(event);if(event.bubbles)root.dispatchEvent(event);}},props);return e;}
  const field=element({dataset:{opt:'use_search'},type:'checkbox',checked:true});
  const path=element({dataset:{opt:'local_dir',blockingOption:'local_dir'},value:'/published'});
  const required=element({dataset:{opt:'generate_404'},type:'checkbox',checked:false});
  const blockingLabel=()=>element({children:[],querySelector(){return this.children.find(x=>x.className==='gamb-blocking-reason');},appendChild(x){this.children.push(x);}});
  const pathLabel=blockingLabel(),requiredLabel=blockingLabel();
  const token=element({dataset:{opt:'github_update_token'},disabled:true});
  const pt=element({type:'checkbox',checked:true,value:'post'});
  const url=element({value:'https://example.test/site/',defaultValue:'https://example.test/site/'});
  all.push(field,path,token,pt,url,required);
  const shortcodeField=shortcodeData?element({dataset:{opt:'audit_unresolved_shortcodes'},value:shortcodeData.selected}):null;
  const picker=shortcodeData?element({dataset:{shortcodePicker:JSON.stringify(shortcodeData.registered)},hidden:true}):null;
  if(shortcodeField)all.push(shortcodeField);
  const save=element(),exportButton=element(),panel=element(),mode=element(),plugin=element({dataset:{canActivate:"true"}});
  Object.assign(nodes,{'[data-public-url]':url,'[data-use-project-url]':mode,'[data-plugin-toggle]':plugin,'#panel-settings':panel,'[data-opt=github_update_token]':token,'[data-tab=settings]':element(),'[data-blocking-label="local_dir"]':pathLabel,'[data-blocking-label="generate_404"]':requiredLabel});
  for(const s of ['[data-settings-status]','[data-settings-footer]','[data-destination-review]','[data-plugin-label]','[data-public-url-mode]','[data-public-url-message]','[data-plugin-message]','[data-activate-static]','[data-restore-settings]','[data-public-site-status]'])nodes[s]=element();
  const root={dataset:{},listeners:{},querySelector(s){if(s==='[data-shortcode-picker]')return picker;if(s==='[data-opt="audit_unresolved_shortcodes"]')return shortcodeField;if(s==='.gamb-panel:not([hidden])[data-settings-panel]')return panel.hidden?null:panel;assert(nodes[s],'Seletor ausente: '+s);return nodes[s];},
    querySelectorAll(s){if(s==='[data-opt],.gamb-pt-checkbox,[data-public-url]')return all;if(s==='.gamb-save-settings-btn')return [save];if(s==='.gamb-run-export-btn')return [exportButton];if(s==='[data-blocking-option]')return [path];if(s==='.gamb-pt-checkbox:checked')return pt.checked?[pt]:[];throw Error(s);},
    addEventListener(k,f){(this.listeners[k]??=[]).push(f);},dispatchEvent(event){for(const f of this.listeners[event.type]||[])f(event);}};
  const context={document:{createElement:()=>element()},window:{confirm:()=>confirmed,addEventListener:(k,f)=>events[k]=f},Map,Array,Promise,Event:class{constructor(type,options={}){this.type=type;Object.assign(this,options);}}};vm.runInNewContext(source,context);
  const api={root,config:{publicUrl:{url:url.value,custom:false,default_url:url.value,destination_review_required:review},pluginState,destinationReviewRequired:review},isBusy:()=>busy,select:()=>{panel.hidden=false;},reload:()=>reloads++,onSaved:()=>{},
    async task(kind,route,payload,done,onError){calls.push({kind,route,payload});busy=true;ui.sync();try{const response=await responses.shift();if(response instanceof Error)throw response;return await done(response);}catch(e){if(onError)onError(e);}finally{busy=false;ui.sync();}}};
  ui=context.window.gambSettingsUI(api);
  const click=async e=>{for(const f of e.listeners.click||[])f({});await flush();};
  return {ui,nodes,field,path,required,pathLabel,requiredLabel,token,pt,url,save,mode,plugin,exportButton,events,calls,responses,click,picker,shortcodeField,confirm:v=>confirmed=v,change:target=>root.dispatchEvent({type:'input',target}),reloads:()=>reloads};
}
(async()=>{
  const sc=fixture(false,undefined,{registered:['gallery','video'],selected:'legacy, gallery'});
  assert.equal(sc.picker.hidden,false);assert.equal(sc.shortcodeField.hidden,true);
  assert.equal(sc.ui.isDirty(),false,'A seleção salva não fica pendente ao iniciar.');
  const tags=sc.picker.children.find(n=>n.className==='gamb-shortcode-tags').children;
  assert.equal(tags.find(n=>n.textContent.includes('legacy')).attributes['aria-pressed'],'true','Preservar shortcode salvo que não está registrado.');
  await sc.click(tags.find(n=>n.textContent==='[video]'));
  assert.equal(sc.shortcodeField.value,'gallery, video, legacy');assert.equal(sc.ui.isDirty(),true);
  sc.responses.push({destination_review_required:false});await sc.click(sc.save);
  assert.equal(sc.calls[0].payload.audit_unresolved_shortcodes,'gallery, video, legacy');assert.equal(sc.ui.isDirty(),false);
  const selectAll=sc.picker.children.find(n=>n.className==='gamb-shortcode-controls').children[0];
  await sc.click(selectAll);assert.equal(sc.shortcodeField.value,'');assert.equal(sc.ui.isDirty(),true);
  await sc.click(selectAll);assert.equal(sc.shortcodeField.value,'gallery, video, legacy');assert.equal(sc.ui.isDirty(),false);
  const empty=fixture(false,undefined,{registered:[],selected:''});assert.equal(empty.picker.hidden,false);assert.equal(empty.shortcodeField.value,'');
  const f=fixture();assert.equal(f.save.disabled,true);assert.equal(f.ui.canExport(),true);
  f.ui.setPublicationBlockers({generate_404:'A rota retornou HTTP 200.'});
  assert.equal(f.required.attributes['aria-invalid'],undefined,'Não sinalizar um controle de conteúdo opcional.');
  f.required.checked=true;f.change(f.required);assert.equal(f.required.attributes['aria-invalid'],undefined);
  f.required.checked=false;f.change(f.required);assert.equal(f.ui.canExport(),true);
  f.ui.setPublicationBlockers({local_dir:'Destino inválido.'});
  assert.equal(f.path.attributes['aria-invalid'],'true');assert.equal(f.ui.canExport(),false);
  f.ui.setPublicationBlockers({});assert.equal(f.ui.canExport(),true);
  f.ui.markPublicationError({code:'invalid_local',message:'Pasta inválida.'});assert.equal(f.path.attributes['aria-invalid'],'true');
  f.path.value='/corrigido';f.change(f.path);assert.equal(f.path.attributes['aria-invalid'],'false');f.path.value='/published';f.change(f.path);
  f.field.checked=false;f.change();assert.equal(f.ui.isDirty(),true);assert.equal(f.save.disabled,false);assert.match(f.nodes['[data-settings-status]'].textContent,/não salvas/);assert.equal(f.exportButton.disabled,true);
  const unload={preventDefault(){this.prevented=true;}};f.events.beforeunload(unload);assert.equal(unload.prevented,true);
  let resolve;f.responses.push(new Promise(r=>resolve=r));await f.click(f.save);f.path.value='/another';f.change();resolve({destination_review_required:false});await flush();assert.equal(f.ui.isDirty(),true,'Edição durante gravação não é apagada.');
  f.responses.push({destination_review_required:false});await f.click(f.save);assert.equal(f.ui.isDirty(),false);assert.equal(f.save.disabled,true);assert.equal(f.calls[1].payload.local_dir,'/another');assert(!('public_url' in f.calls[1].payload));
  const count=f.calls.length;await f.click(f.mode);assert.equal(f.calls.length,count,'Cancelar switch não grava.');
  f.confirm(true);f.responses.push({url:f.url.value,custom:true,default_url:f.url.value,destination_review_required:false});await f.click(f.mode);assert.equal(f.url.readOnly,false);assert.equal(f.mode.attributes['aria-checked'],'true');
  f.field.checked=true;f.change();f.url.value='https://other.example.org/';f.responses.push({url:f.url.value,custom:true,default_url:'https://example.test/site/',destination_review_required:true});f.url.dispatchEvent({type:'change',bubbles:true});await flush();assert.equal(f.ui.isDirty(),true,'Autosave da URL preserva outras edições pendentes.');assert.equal(f.calls.at(-1).route,'public-url');assert(!('use_search' in f.calls.at(-1).payload));
  f.responses.push({destination_review_required:false});await f.click(f.save);assert.equal(f.ui.isDirty(),false);
  f.url.value='https://failure.example.org/';f.responses.push(new Error('Falha controlada'));f.url.dispatchEvent({type:'change',bubbles:true});await flush();assert.equal(f.ui.isDirty(),true);assert.match(f.nodes['[data-public-url-message]'].textContent,/Falha controlada/);assert.equal(f.save.disabled,true);
  f.path.value='/recovery';f.change(f.path);f.responses.push({destination_review_required:true});await f.click(f.save);
  assert.equal(f.calls.at(-1).payload.local_dir,'/recovery');assert.equal(f.calls.at(-1).payload._destination_reviewed,false);assert(!('public_url' in f.calls.at(-1).payload));assert.equal(f.ui.isDirty(),true);
  f.confirm(false);f.url.dispatchEvent({type:'change',bubbles:true});await flush();assert.equal(f.url.value,'https://other.example.org/');assert.equal(f.ui.isDirty(),false);
  const previous=f.calls.length;await f.click(f.plugin);assert.equal(f.calls.length,previous,'Cancelar pausa preserva estado.');f.confirm(true);f.responses.push({paused:true,can_toggle:true,message:'Pausado'});await f.click(f.plugin);assert.equal(f.calls.at(-1).payload.confirmed,true);assert.equal(f.calls.at(-1).payload.paused,true);assert.equal(f.plugin.attributes['aria-checked'],'false');assert.equal(f.reloads(),1);
  const pending=fixture(false,{paused:false,can_toggle:false,message:'Aguardando primeira publicação'});pending.confirm(true);
  assert.equal(pending.plugin.disabled,true);assert.equal(pending.plugin.attributes['aria-checked'],'true');assert.equal(pending.exportButton.disabled,false);
  await pending.click(pending.plugin);assert.equal(pending.calls.length,0,'Switch bloqueado não dispara pausa.');
  pending.ui.setPluginState({paused:false,can_toggle:true,message:'Ativo'});assert.equal(pending.plugin.disabled,false,'Uma publicação concluída libera imediatamente o switch.');
  const legacy=fixture(false,{paused:true,can_toggle:true,message:'Pausado'});legacy.confirm(true);
  assert.equal(legacy.plugin.disabled,false);assert.equal(legacy.exportButton.disabled,true);
  legacy.responses.push({paused:false,can_toggle:false,message:'Aguardando primeira publicação'});await legacy.click(legacy.plugin);
  assert.equal(legacy.calls.at(-1).payload.paused,false);assert.equal(legacy.plugin.disabled,true);assert.equal(legacy.exportButton.disabled,false);
  const first=fixture(true);assert.equal(first.ui.canExport(),false);assert.equal(first.save.disabled,false);assert.match(first.save.textContent,/Confirmar destino/);first.responses.push({destination_review_required:false});await first.click(first.save);assert.equal(first.calls[0].payload._destination_reviewed,true);assert.equal(first.ui.canExport(),true);
  first.confirm(true);first.responses.push(new Error('Entrega ainda indisponível'));await first.click(first.nodes['[data-activate-static]']);assert.equal(first.calls.at(-1).payload.public_site_mode,'static');assert.match(first.nodes['[data-public-site-status]'].textContent,/indisponível/);
  first.responses.push({success:true});await first.click(first.nodes['[data-restore-settings]']);assert.equal(first.calls.at(-1).route,'settings/restore');assert.equal(first.reloads(),1);
  console.log('Alterações pendentes, autosave isolado, cancelamento, falha, edição concorrente, confirmação de destino e pausa aprovados.');
})().catch(e=>{console.error(e);process.exitCode=1;});
