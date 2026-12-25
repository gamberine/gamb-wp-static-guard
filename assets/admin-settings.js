(function () {
  'use strict';
  window.gambSettingsUI = function (api) {
    var root=api.root, baseline=new Map(), dirty=false, fieldsDirty=false, urlSaving=false;
    var urlState=api.config.publicUrl, pluginState=api.config.pluginState, paused=pluginState.paused;
    var reviewRequired=api.config.destinationReviewRequired;
    var publicInput=root.querySelector('[data-public-url]'), mode=root.querySelector('[data-use-project-url]');
    var pluginButton=root.querySelector('[data-plugin-toggle]'), pluginAllowed=pluginButton.dataset.canActivate==='true';
    var urlKeys=['destination_host','destination_scheme','relative_path'];
    function fields(){return Array.from(root.querySelectorAll('[data-opt],.gamb-pt-checkbox,[data-public-url]')).filter(function(f){return urlKeys.indexOf(f.dataset.opt)===-1;});}
    function value(f){return f.type==='checkbox'?f.checked:(f.dataset.opt==='github_update_token'&&f.disabled?'':f.value);}
    fields().forEach(function(f){baseline.set(f,value(f));});
    var recordedBlockers={}, formBlockers={}, pendingFields=[];
    var blockerFields={invalid_public_url:'public_url',invalid_public_destination:'public_url',invalid_origin:'public_url',invalid_scheme:'public_url',invalid_url_path:'public_url',invalid_local:'local_dir',invalid_delivery:'delivery_method',invalid_environment:'destination_environment',invalid_url_type:'destination_url_type',invalid_presentation:'public_site_mode',static_publication_not_ready:'public_site_mode',missing_types:'post_types'};
    function setPublicationBlockers(items){recordedBlockers=items||{};sync();}
    function markPublicationError(error){var key=blockerFields[error.code];if(key){formBlockers[key]=error.message;sync();focusPending();}}
    function syncBlockingFields(){
      pendingFields=[];
      var options=root.querySelectorAll('[data-blocking-option]');
      var values={};options.forEach(function(f){values[f.dataset.blockingOption]=f;});
      options.forEach(function(f){
        var key=f.dataset.blockingOption,label=root.querySelector('[data-blocking-label="'+key+'"]');
        var active=(f.type!=='checkbox'||f.checked)&&(key!=='audit_unresolved_shortcodes'||String(f.value).trim());
        var reason=formBlockers[key]||(active&&baseline.get(f)===value(f)&&recordedBlockers[key])||'';
        if(key==='local_dir'&&values.delivery_method&&values.delivery_method.value==='local'&&!String(f.value).trim())reason='Informe uma pasta para a entrega local.';
        if(key==='post_types'&&!root.querySelectorAll('.gamb-pt-checkbox:checked').length)reason='Selecione ao menos um tipo de conteúdo.';
        if(key==='local_dir'&&values.delivery_method&&values.delivery_method.value!=='local')reason='';
        if(key==='public_url'&&(!String(f.value).trim()||(f.validity&&!f.validity.valid)))reason='Informe a URL pública completa.';
        if(reason)pendingFields.push(f);
        f.dataset.blockingActive=String(!!reason);
        f.setAttribute('aria-invalid',String(!!reason));
        if(label){
          label.dataset.blockingActive=String(!!reason);
          var detail=label.querySelector('.gamb-blocking-reason');
          if(!detail){detail=document.createElement('span');detail.className='gamb-blocking-reason';detail.setAttribute('role','status');label.appendChild(detail);}
          detail.hidden=!reason;detail.textContent=reason?'Impedimento: '+reason:'';
        }
      });
    }
    function changed(event){var field=event&&event.target;if(field&&field.dataset&&field.dataset.blockingOption)delete formBlockers[field.dataset.blockingOption];if(field&&field.classList&&field.classList.contains('gamb-pt-checkbox'))delete formBlockers.post_types;fieldsDirty=fields().some(function(f){return f!==publicInput&&baseline.get(f)!==value(f);});dirty=fieldsDirty||publicInput.value!==urlState.url;sync();}
    function sync(){
      var busy=api.isBusy()||urlSaving, settingsOpen=!root.querySelector('#panel-settings').hidden;
      root.dataset.unsaved=String(dirty);
      root.querySelectorAll('.gamb-save-settings-btn').forEach(function(b){b.disabled=busy||(!fieldsDirty&&!(reviewRequired&&settingsOpen));b.textContent=fieldsDirty?'Salvar configuração · alterações pendentes':reviewRequired&&settingsOpen?'Confirmar destino e salvar':'Salvar configuração';});
      var status=root.querySelector('[data-settings-status]');
      status.textContent=urlSaving?'Confirmando e salvando a URL…':fieldsDirty?'Há alterações não salvas. Clique em Salvar configuração.':dirty?'Corrija e confirme a alteração da URL pública.':reviewRequired?'Confira e confirme Destino e endereços antes de converter.':'Configuração salva. Nenhuma alteração pendente.';
      root.querySelector('[data-settings-footer]').hidden=!dirty&&!root.querySelector('.gamb-panel:not([hidden])[data-settings-panel]');
      root.querySelector('[data-destination-review]').hidden=!reviewRequired;
      syncBlockingFields();
      if(api.onBlockers){var actionable=pendingFields.slice();if(reviewRequired&&actionable.indexOf(publicInput)===-1)actionable.push(publicInput);if(dirty)fields().forEach(function(f){if(baseline.get(f)!==value(f)&&actionable.indexOf(f)===-1)actionable.push(f);});api.onBlockers(actionable);}
      root.querySelectorAll('.gamb-run-export-btn').forEach(function(b){b.disabled=busy||dirty||reviewRequired||paused||pendingFields.length>0;});
      pluginButton.disabled=busy||!pluginAllowed||!pluginState.can_toggle;
      root.querySelector('[data-plugin-message]').textContent=pluginState.message;
      pluginButton.setAttribute('aria-checked',String(!paused));
      root.querySelector('[data-plugin-label]').textContent=paused?'pausado':'ativo';
      mode.disabled=busy;publicInput.readOnly=busy||!urlState.custom;
    }
    function focusPending(){
      if(!api.onBlockers)return;
      var button=root.querySelector('[data-resolve-fields]');
      if(button&&!button.hidden&&button.onclick)button.onclick();
    }
    function canValidate(){
      if(dirty||reviewRequired||pendingFields.length){focusPending();return false;}
      return !paused;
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
        persisted=true;if(api.onActivationIssue)api.onActivationIssue(null);renderUrl(state);root.querySelector('[data-public-url-message]').textContent='URL salva automaticamente: '+state.url+' Confira o destino antes de converter.';
      },function(error){
        mode.setAttribute('aria-checked',String(urlState.custom));
        root.querySelector('[data-public-url-message]').textContent=(persisted?'URL salva; não foi possível atualizar o diagnóstico: ':'Não foi possível confirmar o salvamento da URL: ')+error.message;
      }).finally(function(){urlSaving=false;changed();});
    }
    mode.addEventListener('click',function(){saveUrl(!urlState.custom);});
    publicInput.addEventListener('change',function(){if(urlState.custom&&publicInput.value!==urlState.url)saveUrl(true);});
    function save(){
      if(api.isBusy()||urlSaving)return;
      var payload={},submitted=new Map(),typesChanged=false;
      fields().forEach(function(f){
        var current=value(f);
        if(f===publicInput||baseline.get(f)===current)return;
        submitted.set(f,current);
        if(f.dataset.opt&&(f.dataset.opt!=='github_update_token'||!f.disabled)){payload[f.dataset.opt]=current;}
        if(f.classList.contains('gamb-pt-checkbox')){typesChanged=true;}
      });
      if(typesChanged){payload.post_types=Array.from(root.querySelectorAll('.gamb-pt-checkbox:checked')).map(function(f){return f.value;});}
      payload._destination_reviewed=publicInput.value===urlState.url&&!root.querySelector('#panel-settings').hidden;
      return api.task('settings','settings',payload,function(status){
        submitted.forEach(function(v,f){baseline.set(f,v);});if(api.onActivationIssue)api.onActivationIssue(null);formBlockers={};reviewRequired=status.destination_review_required;setPluginState(status.plugin_state);setPublicationBlockers(status.configuration_blockers);
        return Promise.resolve(api.onSaved(status)).finally(function(){var token=root.querySelector('[data-opt=github_update_token]');if(token&&token.disabled)baseline.set(token,'');changed();});
      });
    }
    root.querySelectorAll('.gamb-save-settings-btn').forEach(function(b){b.addEventListener('click',save);});
    var activate=root.querySelector('[data-activate-static]');
    if(activate)activate.addEventListener('click',function(){
      if(api.isBusy()||urlSaving)return;
      if(dirty||reviewRequired){root.querySelector('[data-settings-status]').textContent='Salve e confirme o destino antes de ativar a entrega na URL principal.';return;}
      if(!window.confirm('Ativar a entrega estática validada na URL principal desta instalação?'))return;
      api.task('settings','settings',{public_site_mode:'static'},function(status){
        root.querySelector('[data-public-site-status]').textContent=status.presentation.message;
        if(api.onActivationIssue)api.onActivationIssue(null);
        activate.hidden=true;
      },function(error){root.querySelector('[data-public-site-status]').textContent=error.message;if(api.onActivationIssue)api.onActivationIssue(error);});
    });
    var restore=root.querySelector('[data-restore-settings]');
    if(restore)restore.addEventListener('click',function(){
      if(api.isBusy()||urlSaving||!window.confirm('Restaurar os ajustes da última entrega completa? Alterações de configuração pendentes nesta tela serão descartadas.'))return;
      api.task('settings','settings/restore',{confirmed:true},function(){dirty=false;api.reload();});
    });
    root.addEventListener('input',changed);root.addEventListener('change',changed);

    function initShortcodePicker(){
      var picker=root.querySelector('[data-shortcode-picker]');
      if(!picker)return;
      var field=root.querySelector('[data-opt="audit_unresolved_shortcodes"]');
      if(!field)return;
      var registered;
      try{registered=JSON.parse(picker.dataset.shortcodePicker);}catch(error){return;}
      if(!Array.isArray(registered))return;
      var selected=new Set(field.value.split(/[\s,]+/).filter(Boolean));
      var registeredSet=new Set(registered), names=Array.from(new Set(registered.concat(Array.from(selected))));
      function element(tag,content,cls){
        var node=document.createElement(tag);
        node.textContent=content;
        if(cls)node.className=cls;
        return node;
      }
      var hint=element('p','Opcional. Selecione os shortcodes que devem gerar alertas quando não forem renderizados.','gamb-help');
      hint.id='gamb-shortcode-picker-hint';
      picker.setAttribute('role','group');
      picker.setAttribute('aria-label','Shortcodes que devem ser inspecionados');
      picker.setAttribute('aria-describedby',hint.id);
      picker.appendChild(hint);
      if(!names.length){
        picker.appendChild(element('p','Nenhum shortcode compatível registrado neste WordPress.','gamb-help'));
        field.hidden=true;
        picker.hidden=false;
        return;
      }
      var controls=element('div','','gamb-shortcode-controls'), all=element('button','','button');
      all.type='button';
      controls.appendChild(all);
      var status=element('span','','gamb-help');
      status.setAttribute('role','status');
      controls.appendChild(status);
      picker.appendChild(controls);
      var list=element('div','','gamb-shortcode-tags'), tags=new Map();
      picker.appendChild(list);
      names.forEach(function(name){
        var tag=element('button','['+name+']'+(registeredSet.has(name)?'':' (não registrado)'),'button gamb-shortcode-tag');
        tag.type='button';
        tags.set(name,tag);
        list.appendChild(tag);
        tag.addEventListener('click',function(){
          if(selected.has(name))selected.delete(name);else selected.add(name);
          commitSelection();
        });
      });
      function render(){
        tags.forEach(function(tag,name){tag.setAttribute('aria-pressed',String(selected.has(name)));});
        all.textContent=selected.size===names.length?'Limpar seleção':'Selecionar todos';
        status.textContent=selected.size+' de '+names.length+' selecionados';
      }
      function commitSelection(){
        field.value=names.filter(function(name){return selected.has(name);}).join(', ');
        field.dispatchEvent(new Event('change',{bubbles:true}));
        render();
      }
      all.addEventListener('click',function(){
        if(selected.size===names.length)selected.clear();
        else names.forEach(function(name){selected.add(name);});
        commitSelection();
      });
      render();
      field.hidden=true;
      picker.hidden=false;
    }
    initShortcodePicker();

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
    return {canValidate:canValidate,changed:changed,sync:sync,setPluginState:setPluginState,setPublicationBlockers:setPublicationBlockers,markPublicationError:markPublicationError,isDirty:function(){return dirty;},canExport:function(){if(pendingFields.length){focusPending();return false;}if(dirty||reviewRequired||paused){api.select(root.querySelector('[data-tab=settings]'),false);sync();return false;}return true;}};
  };
})();
