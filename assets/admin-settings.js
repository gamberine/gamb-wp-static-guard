(function () {
  'use strict';
  window.gambSettingsUI = function (api) {
    var root=api.root, baseline=new Map(), dirty=false, urlSaving=false;
    var urlState=api.config.publicUrl, pluginState=api.config.pluginState, paused=pluginState.paused;
    var reviewRequired=api.config.destinationReviewRequired;
    var publicInput=root.querySelector('[data-public-url]'), mode=root.querySelector('[data-use-project-url]');
    var pluginButton=root.querySelector('[data-plugin-toggle]'), pluginAllowed=pluginButton.dataset.canActivate==='true';
    var urlKeys=['destination_host','destination_scheme','relative_path'];
    function fields(){return Array.from(root.querySelectorAll('[data-opt],.gamb-pt-checkbox,[data-public-url]')).filter(function(f){return urlKeys.indexOf(f.dataset.opt)===-1;});}
    function value(f){return f.type==='checkbox'?f.checked:(f.dataset.opt==='github_update_token'&&f.disabled?'':f.value);}
    fields().forEach(function(f){baseline.set(f,value(f));});
    function changed(){dirty=fields().some(function(f){return baseline.get(f)!==value(f);});sync();}
    function sync(){
      var busy=api.isBusy()||urlSaving, settingsOpen=!root.querySelector('#panel-settings').hidden;
      root.dataset.unsaved=String(dirty);
      root.querySelectorAll('.gamb-save-settings-btn').forEach(function(b){b.disabled=busy||(!dirty&&!(reviewRequired&&settingsOpen));b.textContent=dirty?'Salvar configuração · alterações pendentes':reviewRequired&&settingsOpen?'Confirmar destino e salvar':'Salvar configuração';});
      var status=root.querySelector('[data-settings-status]');
      status.textContent=urlSaving?'Confirmando e salvando a URL…':dirty?'Há alterações não salvas. Clique em Salvar configuração.':reviewRequired?'Confira e confirme Destino e endereços antes de converter.':'Configuração salva. Nenhuma alteração pendente.';
      root.querySelector('[data-settings-footer]').hidden=!dirty&&!root.querySelector('.gamb-panel:not([hidden])[data-settings-panel]');
      root.querySelector('[data-destination-review]').hidden=!reviewRequired;
      root.querySelectorAll('.gamb-run-export-btn').forEach(function(b){b.disabled=busy||dirty||reviewRequired||paused;});
      pluginButton.disabled=busy||!pluginAllowed||!pluginState.can_toggle;
      root.querySelector('[data-plugin-message]').textContent=pluginState.message;
      pluginButton.setAttribute('aria-checked',String(!paused));
      root.querySelector('[data-plugin-label]').textContent=paused?'pausado':'ativo';
      mode.disabled=busy;publicInput.readOnly=busy||!urlState.custom;
    }
    function setPluginState(state){if(!state)return;pluginState=state;paused=state.paused;sync();}
    function renderUrl(state){
      urlState=state;reviewRequired=state.destination_review_required;setPluginState(state.plugin_state);
      publicInput.value=state.url;publicInput.defaultValue=state.url;publicInput.setCustomValidity('');
      mode.setAttribute('aria-checked',String(state.custom));
      root.querySelector('[data-public-url-mode]').textContent=state.custom?'ativada':'desativada';
      publicInput.dispatchEvent(new Event('input',{bubbles:true}));
      baseline.set(publicInput,publicInput.value);changed();
    }
    function saveUrl(custom){
      if(api.isBusy()||urlSaving)return Promise.resolve();
      var desired=custom?publicInput.value:urlState.default_url;
      if(!custom)publicInput.setCustomValidity('');
      if(custom&&!publicInput.reportValidity())return Promise.resolve();
      var prompt=custom&&!urlState.custom?'Ativar URL personalizada? O campo será liberado; alterações exigirão confirmação e serão salvas automaticamente.':'Alterar a URL pública de '+urlState.url+' para '+desired+'? A alteração será salva agora e exigirá conferir o destino antes da próxima conversão.';
      if(!window.confirm(prompt)){renderUrl(urlState);return Promise.resolve();}
      var persisted=false;urlSaving=true;sync();
      return api.task('settings','public-url',{custom:custom,public_url:desired,confirmed:true},function(state){
        persisted=true;renderUrl(state);root.querySelector('[data-public-url-message]').textContent='URL salva automaticamente: '+state.url+' Confira o destino antes de converter.';
      },function(error){
        mode.setAttribute('aria-checked',String(urlState.custom));
        root.querySelector('[data-public-url-message]').textContent=(persisted?'URL salva; não foi possível atualizar o diagnóstico: ':'Não foi possível confirmar o salvamento da URL: ')+error.message;
      }).finally(function(){urlSaving=false;changed();});
    }
    mode.addEventListener('click',function(){saveUrl(!urlState.custom);});
    publicInput.addEventListener('change',function(){if(urlState.custom&&publicInput.value!==urlState.url)saveUrl(true);});
    function save(){
      if(api.isBusy()||urlSaving)return;
      if(publicInput.value!==urlState.url){root.querySelector('[data-public-url-message]').textContent='Confirme a alteração da URL antes de salvar os outros campos.';publicInput.focus();return;}
      var payload={},submitted=new Map();fields().forEach(function(f){submitted.set(f,value(f));if(f.dataset.opt&&(f.dataset.opt!=='github_update_token'||!f.disabled))payload[f.dataset.opt]=value(f);});
      payload.post_types=Array.from(root.querySelectorAll('.gamb-pt-checkbox:checked')).map(function(f){return f.value;});
      payload._destination_reviewed=!root.querySelector('#panel-settings').hidden;
      return api.task('settings','settings',payload,function(status){
        submitted.forEach(function(v,f){baseline.set(f,v);});reviewRequired=status.destination_review_required;setPluginState(status.plugin_state);
        return Promise.resolve(api.onSaved(status)).finally(function(){var token=root.querySelector('[data-opt=github_update_token]');if(token&&token.disabled)baseline.set(token,'');changed();});
      });
    }
    root.querySelectorAll('.gamb-save-settings-btn').forEach(function(b){b.addEventListener('click',save);});
    root.addEventListener('input',changed);root.addEventListener('change',changed);
    window.addEventListener('beforeunload',function(e){if(dirty){e.preventDefault();e.returnValue='';}});
    pluginButton.addEventListener('click',function(){
      if(pluginButton.disabled||api.isBusy()||urlSaving)return;
      if(dirty){root.querySelector('[data-settings-status]').textContent='Salve as alterações antes de alterar o estado do plugin.';return;}
      var message=paused?'Reativar as funções e proteções do Gamb WP Static Guard?':'Pausar temporariamente o Gamb WP Static Guard? O WordPress original poderá ficar público. Conversão, automação e proteções serão suspensas. O painel continuará disponível para reativar. Configurações e arquivos serão preservados.';
      if(!window.confirm(message))return;
      api.task('settings','plugin-state',{paused:!paused,confirmed:true},function(state){setPluginState(state);api.reload();});
    });
    if(window.ResizeObserver){var footer=root.querySelector('[data-settings-footer]');new ResizeObserver(function(){root.style.setProperty('--gamb-save-footer-height',footer.getBoundingClientRect().height+'px');}).observe(footer);}
    sync();
    return {changed:changed,sync:sync,setPluginState:setPluginState,isDirty:function(){return dirty;},canExport:function(){if(dirty||reviewRequired||paused){api.select(root.querySelector('[data-tab=settings]'),false);sync();return false;}return true;}};
  };
})();
