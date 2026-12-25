(function () {
  'use strict';
  // Choose the first actionable item in the validation sequence, with errors before alerts.
  window.gambPublicationBadgeState=function(data,fields,activation){
    if(!data)return null;
    var sections=data.sections||{}, items=['static','guard'].map(function(key){return sections[key];}).filter(Boolean);
    var configError=(fields||[]).some(function(field){return field.dataset.blockingActive==='true';});
    var error=items.find(function(item){return item.tone==='error';});
    var warning=items.find(function(item){return item.tone==='warning';});
    if(configError)return {label:'Impedimento',tone:'error',target:'fields',message:'Resolva o primeiro campo com impedimento.'};
    if(activation)return {label:'Impedimento',tone:'error',target:activation.target,message:activation.message};
    if(error)return {label:'Impedimento',tone:'error',target:error.target||'diagnostics',message:error.message};
    if((fields||[]).length)return {label:'Atenção',tone:'warning',target:'fields',message:'Confira a primeira configuração pendente.'};
    if(warning)return {label:'Atenção',tone:'warning',target:warning.target||'diagnostics',message:warning.message};
    if(data.tone==='warning'||data.tone==='error')return {label:data.label,tone:data.tone,target:'convert',message:data.message};
    return {label:data.label,tone:data.tone,target:'',message:data.message};
  };
  document.addEventListener('DOMContentLoaded', function () {
    var config=window.gambGuardData, root=document.getElementById('gamb-guard-admin-app'), single=document.querySelector('[data-gamb-single]');
    if (!config || (!root && !single)) return;
    var title=document.title, busy=false, timer, activeId='', detachedId='', locked=new Map(), last, controlPending=false, notice=root && root.querySelector('#gamb-toast');
    if (!notice) { notice=document.createElement('div'); notice.className='gamb-process'; notice.setAttribute('role','status'); notice.setAttribute('aria-live','polite'); notice.innerHTML='<div class="gamb-process-heading"><strong data-process-label></strong><span data-process-percent></span></div><div class="gamb-progress-track" role="progressbar" aria-label="Progresso das etapas" aria-valuemin="0" aria-valuemax="100" aria-valuenow="0"><span data-process-bar></span></div><p data-process-message></p><small data-process-units></small>'; single.parentNode.appendChild(notice); }
    if(!notice.querySelector('.gamb-process-detail')){var detail=document.createElement('div'),summary=document.createElement('div');detail.className='gamb-process-detail';summary.className='gamb-process-summary';summary.appendChild(notice.querySelector('[data-process-message]'));summary.appendChild(notice.querySelector('[data-process-units]'));detail.appendChild(summary);notice.appendChild(detail);}
    if(!notice.querySelector('.gamb-process-actions')){var actions=document.createElement('div');actions.className='gamb-process-actions';actions.hidden=true;actions.innerHTML='<button type="button" class="button gamb-process-stop" data-process-stop hidden>Pausar</button><button type="button" class="button button-primary" data-process-resume hidden>Continuar</button><button type="button" class="button" data-process-cancel hidden>Cancelar</button><button type="button" class="button" data-process-clear hidden>Limpar processamento</button>';notice.querySelector('.gamb-process-detail').appendChild(actions);}
    function routeUrl(route){var split=route.indexOf('?'),path=split<0?route:route.slice(0,split),url=new URL(config.restUrl+path,location.href);if(split>=0)new URLSearchParams(route.slice(split+1)).forEach(function(value,key){url.searchParams.set(key,value);});return url.href;}
    async function request(route, payload, timeout, controller) {
      controller = controller || new AbortController();
      var deadline = setTimeout(function(){controller.abort();}, timeout || 8000);
      try {
        var response = await fetch(routeUrl(route), {
          method: payload === undefined ? 'GET' : 'POST',
          credentials: 'same-origin', cache: 'no-store', signal: controller.signal,
          headers: {'Content-Type':'application/json', 'X-WP-Nonce':config.nonce},
          body: payload === undefined ? undefined : JSON.stringify(payload)
        });
        var data = await response.json();
        if (!response.ok || !data || data.success === false || data.code) {
          var error = Error(data && data.message || 'Não foi possível concluir a operação.');
          error.status=response.status;
          error.code=data&&data.code;error.data=data&&data.data;
          throw error;
        }
        return data;
      } catch (error) {
        if (controller.signal.aborted) { throw Error('Tempo de resposta excedido. Confira a configuração registrada antes de tentar novamente.'); }
        if (error instanceof SyntaxError) { throw Error('O servidor retornou uma resposta inválida. Confira a sessão e o diagnóstico.'); }
        throw error;
      } finally { clearTimeout(deadline); }
    }
    function lock(value) {
      busy=value;
      if (value) {
        document.querySelectorAll('#gamb-guard-admin-app button:not([data-tab]):not([data-open-panel]):not([data-fix-setting]):not(.gamb-process-actions button),[data-gamb-single]').forEach(function(b){
          if(!locked.has(b))locked.set(b,b.disabled);
          b.disabled=true;
        });
      } else { locked.forEach(function(v,b){b.disabled=v;});locked.clear(); }
      if(settingsUI)settingsUI.sync();
    }
    function terminal(s) { return !['queued','running','paused','pausing','resuming','cancelling'].includes(s.status); }
    function render(s){
      last=s;
      controls(s);
      notice.hidden=s.status==='idle';
      if(notice.hidden){notice.setAttribute('aria-busy','false');document.title=title;return;}
      var p=Math.max(0,Math.min(100,Number(s.percent)||0)),ongoing=!terminal(s);
      notice.dataset.state=s.status;
      notice.setAttribute('aria-busy',String(ongoing&&s.status!=='paused'));
      notice.querySelector('[data-process-label]').textContent=s.label||'Operação';
      notice.querySelector('[data-process-percent]').textContent=p+'%';
      notice.querySelector('[data-process-bar]').style.width=p+'%';
      notice.querySelector('[role=progressbar]').setAttribute('aria-valuenow',String(p));
      notice.querySelector('[data-process-message]').textContent=s.message||'';
      notice.querySelector('[data-process-units]').textContent=s.phases?'Etapa '+s.phase+'/'+s.phases+' · '+s.done+'/'+s.total+' unidades.':'';
      document.title=ongoing?'['+p+'%] '+(s.label||'Operação')+' — '+title:title;
      if(single){var message=document.querySelector('[data-gamb-single-message]');if(message)message.textContent=s.message||'';}
    }
    function local(label,status,message,percent){return{label:label,status:status,message:message,percent:percent};}
    function controls(s) {
      var stop=notice.querySelector('[data-process-stop]'), resume=notice.querySelector('[data-process-resume]');
      var cancel=notice.querySelector('[data-process-cancel]'), clear=notice.querySelector('[data-process-clear]');
      var paused=['paused','resuming'].includes(s.status);
      stop.hidden=!s.controllable||paused;
      stop.disabled=controlPending||s.status==='pausing'||s.status==='cancelling';
      stop.textContent=s.status==='pausing'?'Pausando…':'Pausar';
      resume.hidden=!s.controllable||!paused;
      resume.disabled=controlPending||s.status==='resuming';
      cancel.hidden=!s.cancellable;
      cancel.disabled=controlPending||s.status==='cancelling';
      clear.hidden=!s.clearable||!['error','cancelled'].includes(s.status);
      clear.disabled=controlPending;
      notice.querySelector('.gamb-process-actions').hidden=stop.hidden&&resume.hidden&&cancel.hidden&&clear.hidden;
    }
    async function control(action) {
      if(controlPending||!last||!last.id)return;
      var id=last.id;
      controlPending=true;
      controls(last);
      try {
        var state=await request('operation-control',{id:id,action:action});
        render(state);
        if (!terminal(state) && !activeId) { lock(true); watch(id); }
      } catch(error) {
        notice.querySelector('[data-process-message]').textContent+=' '+error.message;
      } finally {
        controlPending=false;
        if(last)controls(last);
      }
    }
    notice.querySelector('[data-process-stop]').addEventListener('click',function(){control('pause');});
    notice.querySelector('[data-process-resume]').addEventListener('click',function(){control('resume');});
    notice.querySelector('[data-process-cancel]').addEventListener('click',function(){control('cancel');});
    notice.querySelector('[data-process-clear]').addEventListener('click',function(){control('clear');});
    function fail(e,label){render(local(label||'Operação','error',e.message,last?last.percent:0));}
    function sectionBadges(sections){['static','guard'].forEach(function(key){var b=root.querySelector('[data-section-badge="'+key+'"]'),s=sections&&sections[key];if(!b||!s)return;b.textContent=s.label;b.dataset.tone=s.tone;b.title=s.message;b.dataset.target=['warning','error'].includes(s.tone)?s.target||'diagnostics':'';b.setAttribute('aria-disabled',String(!b.dataset.target));});root.querySelectorAll('[data-tab]').forEach(function(tab){
      var alerts=['static','guard'].map(function(key){return sections&&sections[key];}).filter(function(item){return item&&item.target===tab.dataset.tab&&['warning','error'].includes(item.tone);});
      tab.dataset.pending=alerts.some(function(item){return item.tone==='error';})?'error':alerts.length?'warning':'';
      if(tab.dataset.pending)tab.setAttribute('aria-label',tab.textContent.trim()+' · '+(tab.dataset.pending==='error'?'Impedimento':'Atenção'));else tab.removeAttribute('aria-label');
    });var problem=root.querySelector('[data-static-problem]'),state=sections&&sections.static;if(problem&&state){problem.hidden=['warning','error','stale'].indexOf(state.state)<0&&state.tone!=='warning'&&state.tone!=='error';problem.textContent='STATIC: '+state.message;}}
    var publicationData=null,publicationFields=[],activationIssue=null;
    function renderPublicationBadge(){
      var state=window.gambPublicationBadgeState(publicationData,publicationFields,activationIssue);if(!state)return;
      var b=root.querySelector('[data-publication-badge]');b.textContent=state.label;b.dataset.tone=state.tone;b.dataset.target=state.target;b.title=state.message;b.setAttribute('aria-disabled',String(!state.target));
      b.setAttribute('aria-label',state.label+(state.target?': abrir primeira pendência':''));
      root.querySelector('[data-publication-message]').textContent=state.message+(publicationData.published_at?' Última entrega: '+(window.gambAdminTime?window.gambAdminTime(publicationData.published_at):publicationData.published_at)+'.':'');
    }
    function publication(){if(!root)return Promise.resolve();return request('publication-status').then(function(d){publicationData=d;sectionBadges(d.sections);if(typeof settingsUI!=='undefined'&&settingsUI)settingsUI.setPublicationBlockers(d.configuration_blockers);renderPublicationBadge();});}
    function stopWatching(id) {
      if(activeId!==id)return;
      clearTimeout(timer);
      activeId='';
    }
    function operationStatus(id) {
      return request('operation-status'+(id?'?id='+encodeURIComponent(id):''));
    }
    function watch(id, controller) {
      clearTimeout(timer);
      activeId=id;
      var failures=0;
      async function tick() {
        try {
          var state=await operationStatus(id);
          if(activeId!==id)return;
          failures=0;
          render(state);
          if(terminal(state)){
            stopWatching(id);
            if(!controller){lock(false);publication().catch(function(){});}
            return;
          }
        } catch(error) {
          if(activeId!==id)return;
          if(error.status===410||++failures>=2){
            stopWatching(id);
            detachedId=id;
            if(controller){controller.abort();}
            else{lock(false);fail(Error('A consulta de progresso foi interrompida. Recarregue a página para verificar o estado no servidor.'));}
            return;
          }
        }
        timer=setTimeout(tick,document.hidden?1800:850);
      }
      timer=setTimeout(tick,650);
    }
    async function task(kind,route,payload,done,onError) {
      if(busy)return;
      lock(true);
      render(local('Preparando operação','running','Solicitando a execução ao servidor.',0));
      var id='', controller=new AbortController(), data;
      try {
        var state=await request('operations',{kind:kind});
        id=state.id;
        detachedId='';
        render(state);
        watch(id,controller);
        var timeout=kind==='settings'?20000:kind==='diagnostics'?45000:180000;
        data=await request(route,Object.assign({},payload||{},{_gamb_operation:id}),timeout,controller);
      } catch(error) {
        if(settingsUI&&['settings','public-url','destination'].includes(route))settingsUI.markPublicationError(error);
        if(onError)onError(error);
        var observed=id&&last&&last.id===id?last:null;
        if(observed&&observed.status==='queued'){request('operation-control',{id:id,action:'cancel'}).catch(function(){});}
        if(!observed||!terminal(observed)){
          detachedId=id;
          fail(error);
        }
        return;
      } finally {
        stopWatching(id);
        lock(false);
      }
      if(!last||last.id!==id||!terminal(last)){
        var checks=data.installation&&data.installation.checks||[];
        var audited=data.audit&&data.audit.success===false;
        var summary=data.report&&data.report.summary||{};
        var warning=data.warning_count||checks.some(function(check){return check.status!=='ok';})||summary.attention||summary.failed||summary.unverified||data.dependency_warnings;
        var status=audited?'error':warning?'warning':'success';
        render(Object.assign({},last,local(last&&last.label,status,audited?'Auditoria concluída com impedimentos.':warning?'Operação concluída. Confira os resultados.':'Operação concluída.',100),{cancellable:false,controllable:false}));
        operationStatus(id).then(function(state){if(!busy&&last&&last.id===id&&terminal(state))render(state);}).catch(function(){});
      }
      try { if(done)await done(data); }
      catch(error){if(!busy)notice.querySelector('[data-process-message]').textContent+=' Atualize a página para recarregar os dados.';}
      if(!busy)publication().catch(function(){});
    }
    function load(label,callback){if(busy)return Promise.resolve().then(callback).catch(function(){});render(local(label,'running','Carregando dados.',0));return Promise.resolve().then(callback).then(function(){if(!busy)render(local(label,'success','Dados carregados.',100));}).catch(function(e){if(!busy)fail(e,label);});}
    window.addEventListener('beforeunload',function(e){if(busy){e.preventDefault();e.returnValue='';}});
    var observing=false;
    function observe(){
      if(busy||observing)return;
      observing=true;
      operationStatus().then(function(s){
        if(busy||!s.id)return;
        if(!terminal(s)&&s.id!==detachedId){lock(true);render(s);watch(s.id);}
        else if(terminal(s)&&(s.id===detachedId||(!last&&['error','cancelled'].includes(s.status)))){detachedId='';render(s);}
      }).catch(function(){}).finally(function(){observing=false;});
    }
    observe();
    setInterval(observe,5000);
    if(single)single.addEventListener('click',function(){task('single','apply-single',{post_id:Number(single.dataset.gambSingle)});});
    if(!root)return;
    var workspaceFrame,sidebar=root.querySelector('.gamb-sidebar'),adminBar=document.getElementById('wpadminbar'),layout=root.querySelector('.gamb-layout'),workspaceSlot=document.createElement('div');
    workspaceSlot.className='gamb-workspace-slot';layout.parentNode.insertBefore(workspaceSlot,layout);workspaceSlot.appendChild(layout);
    function workspace(){workspaceFrame=null;root.style.setProperty('--gamb-dock-height',root.querySelector('.gamb-convert-dock').offsetHeight+'px');var bar=adminBar?Math.max(0,adminBar.getBoundingClientRect().bottom):0,top=Math.max(bar,(document.querySelector('.gamb-original-notice')||{getBoundingClientRect:function(){return {bottom:0};}}).getBoundingClientRect().bottom)+6,height=notice.hidden?0:notice.getBoundingClientRect().height,offset=top+height+(height?12:0);root.style.setProperty('--gamb-toolbar-top',top+'px');root.style.setProperty('--gamb-workspace-top',offset+'px');root.classList.add('gamb-workspace-ready');var slot=workspaceSlot.getBoundingClientRect();root.style.setProperty('--gamb-workspace-visible-top',Math.max(offset,slot.top)+'px');root.style.setProperty('--gamb-workspace-left',slot.left+'px');root.style.setProperty('--gamb-workspace-width',slot.width+'px');root.classList.toggle('gamb-workspace-docked',innerHeight>520&&slot.top<=offset+1);}
    function scheduleWorkspace(){if(!workspaceFrame)workspaceFrame=requestAnimationFrame(workspace);}
    window.addEventListener('scroll',scheduleWorkspace,{passive:true});window.addEventListener('resize',scheduleWorkspace,{passive:true});
    layout.addEventListener('wheel',function(e){if(e.ctrlKey||innerHeight<=520||root.classList.contains('gamb-workspace-docked')||e.deltaY<=0||Math.abs(e.deltaX)>Math.abs(e.deltaY))return;var distance=workspaceSlot.getBoundingClientRect().top-parseFloat(root.style.getPropertyValue('--gamb-workspace-top'));if(distance>0){var delta=e.deltaY*(e.deltaMode===1?16:e.deltaMode===2?innerHeight:1);e.preventDefault();window.scrollBy({top:Math.min(distance,delta),behavior:'instant'});scheduleWorkspace();}},{passive:false});
    if(window.ResizeObserver){var workspaceObserver=new ResizeObserver(scheduleWorkspace);workspaceObserver.observe(notice);workspaceObserver.observe(root.querySelector('.gamb-convert-dock'));if(adminBar)workspaceObserver.observe(adminBar);}
    workspace();
    function githubTokenState(status) {
      var field = root.querySelector('#gamb-github-token');
      var badge = root.querySelector('[data-token-badge]');
      var remove = root.querySelector('[data-remove-github-token]');
      var configured = status.token_configured === true;
      var lockedByServer = status.token_locked === true;
      field.disabled = configured || lockedByServer;
      field.placeholder = configured ? '****************' : '';
      if (field.disabled) field.value = '';
      badge.textContent = configured ? 'configurado' : 'não configurado';
      badge.dataset.tone = configured ? 'success' : 'neutral';
      var removeDisabled = !configured || lockedByServer;
      if (busy && locked.has(remove)) locked.set(remove, removeDisabled);
      remove.disabled = busy || removeDisabled;
    }
    function removeGithubToken() {
      var remove = root.querySelector('[data-remove-github-token]');
      if (busy || remove.disabled || !confirm('Remover o token GitHub salvo? Repositórios privados exigem uma credencial para consultar atualizações.')) return;
      lock(true);
      return request('github-token/remove', {}).then(function(status) {
        githubTokenState(status);
        render(local('Token GitHub', 'success', 'Token removido. Você pode adicionar outra credencial.', 100));
        var field = root.querySelector('#gamb-github-token');
        if (!field.disabled && !field.closest('.gamb-panel').hidden) field.focus({preventScroll:true});
      }).catch(function(error) {
        fail(error, 'Token GitHub');
      }).finally(function() {
        lock(false);
      });
    }
    function security(status) {
      var installed = root.querySelector('[data-installed-version]');
      var github = root.querySelector('[data-github-version]');
      var compared = Boolean(status.latest) && [-1, 0, 1].includes(status.version_order);
      var order = status.version_order;
      installed.textContent = status.installed;
      github.textContent = status.latest || 'Consulta indisponível';
      installed.dataset.tone = !compared ? 'neutral' : order < 0 ? 'error' : 'success';
      github.dataset.tone = !compared ? 'neutral' : order > 0 ? 'error' : 'success';
      github.dataset.pulse = String(compared && order < 0);
      root.querySelector('[data-update-status]').hidden = !status.update_available;
      githubTokenState(status);
    }
    root.querySelector('[data-remove-github-token]').addEventListener('click', removeGithubToken);
    root.querySelector('[data-check-updates]').addEventListener('click',function(){task('updates','check-updates',{},security);});
    root.querySelector('[data-validate-all]').addEventListener('click',function(){
      if (!settingsUI.canValidate()) return;
      var message = root.querySelector('[data-validation-message]');
      message.textContent = 'Validação em andamento.';
      task('validate','validate',{},async function(data){
        await insightsUI.refresh();
        if (data.delivery_checked) await destinationAuditUI.refresh();
        message.textContent = (data.warning_count ? 'Concluída com alertas. ' : 'Concluída. ') + data.delivery_message;
      },function(error){message.textContent=error.message;});
    });
    function diagnostics(){return insightsUI.refresh();}
    root.addEventListener('click',function(event){
      var button=event.target.closest('[data-fix-setting]');
      if(!button)return;
      var field=button.dataset.fixSetting;
      if(!/^[a-z_]+$/.test(field))return;
      var target=field==='origin'?root.querySelector('[data-origin-setting]'):root.querySelector('[data-blocking-option="'+field+'"]');
      var panel=target&&target.closest('.gamb-panel');
      if(!panel)return;
      var tab=root.querySelector('[aria-controls="'+panel.id+'"]');
      if(tab){select(tab,false);target.focus();}
    });
    function backups(){return request('backups').then(function(rows){var box=root.querySelector('[data-backup-list]');box.replaceChildren();if(!rows.length){box.textContent='Nenhuma cópia de segurança registrada.';return;}var table=document.createElement('table'),head=document.createElement('thead'),tr=document.createElement('tr'),body=document.createElement('tbody');['Arquivo','Data','Tamanho','Ações'].forEach(function(t){var c=document.createElement('th');c.scope='col';c.textContent=t;tr.appendChild(c);});head.appendChild(tr);table.appendChild(head);rows.forEach(function(b){var row=document.createElement('tr');[b.filename,b.created_at,b.size_formatted].forEach(function(t,i){var c=document.createElement('td');c.textContent=t;if(i===0)c.className=/\.zip$/i.test(b.filename)?'gamb-backup-zip':'gamb-backup-sql';row.appendChild(c);});var actions=document.createElement('td'),controls=document.createElement('div'),link=document.createElement('a'),remove=document.createElement('button');controls.className='gamb-backup-actions';link.href=b.download_url;link.className='button button-primary';link.textContent='Baixar';link.setAttribute('aria-label','Baixar '+b.filename);controls.appendChild(link);remove.type='button';remove.className='button gamb-button-danger';remove.textContent='Excluir';remove.setAttribute('aria-label','Excluir '+b.filename);remove.addEventListener('click',function(){if(!busy&&confirm('Excluir esta cópia de segurança?'))task('backup-delete','backup/delete',{filename:b.filename},backups);});controls.appendChild(remove);actions.appendChild(controls);row.appendChild(actions);body.appendChild(row);});table.appendChild(body);box.appendChild(table);});}
    function monitor(){return request('version-monitor').then(function(d){root.querySelector('[data-monitor-status]').textContent=(d.enabled?'Habilitado. ':'Desabilitado. ')+'Conexão recebida de: '+d.peer+'. IP avaliado: '+(d.client_ip||'não identificado; confira os proxies confiáveis')+'. '+(d.allowed?'Esta origem está autorizada.':'Acesso bloqueado. Cadastre o IP avaliado, se ele for seu e autorizado. IP privado como 192.168.18.11 não representa sua conexão na internet. Confira proxies com a hospedagem e salve antes de testar.');});}
    root.querySelector('[data-test-monitor]').addEventListener('click',function(){if(busy)return;load('Verificação do monitor',function(){var u=new URL(root.querySelector('[data-monitor-url]').href);if(u.origin!==location.origin)throw Error('O endpoint deve pertencer à origem atual.');return fetch(u.href,{credentials:'omit',cache:'no-store',mode:'same-origin'}).then(function(r){if(!(r.headers.get('content-type')||'').includes('application/json'))throw Error('HTTP '+r.status+': o endereço do monitor não respondeu em JSON. Confira se a versão atual do Static Guard está instalada e ativa e se o servidor encaminha /monitor-version ao WordPress, sem cache ou bloqueio de firewall.');return r.json().then(function(d){var output=root.querySelector('[data-monitor-result]');output.hidden=false;output.textContent='HTTP '+r.status+'\n'+JSON.stringify(d,null,2);if(!r.ok)throw Error(d.message||'Acesso recusado conforme a política de IPs.');});});});});
    var tabs=Array.from(root.querySelectorAll('[data-tab]'));
    root.querySelectorAll('.gamb-admin-nav').forEach(function(n){n.setAttribute('role','tablist');n.setAttribute('aria-orientation','vertical');});
    function select(b,fetchData){tabs.forEach(function(t){var on=t===b;t.setAttribute('aria-pressed',String(on));t.setAttribute('aria-selected',String(on));t.tabIndex=on?0:-1;});root.querySelectorAll('.gamb-admin-nav').forEach(function(n){if(!n.querySelector('[aria-selected=true]'))n.querySelector('[data-tab]').tabIndex=0;});root.querySelectorAll('.gamb-panel').forEach(function(p){p.hidden=p.id!==b.getAttribute('aria-controls');if(!p.hidden){p.scrollTop=0;root.querySelector('[data-settings-footer]').hidden=!p.hasAttribute('data-settings-panel');}});b.closest('details').open=true;if(settingsUI)settingsUI.sync();requestAnimationFrame(function(){var rect=b.getBoundingClientRect(),view=sidebar.getBoundingClientRect();if(rect.top<view.top||rect.bottom>view.bottom)sidebar.scrollTop+=rect.top-view.top-sidebar.clientHeight/3;});if(fetchData){if(b.dataset.tab==='validation')load('Validações',async function(){var d=await diagnostics();if(d.delivery_ready)await destinationAuditUI.refresh();});if(b.dataset.tab==='backup')load('Lista de backups',backups);if(b.dataset.tab==='diagnostics'||b.dataset.tab==='dependencies')load('Diagnóstico registrado',diagnostics);if(b.dataset.tab==='updates')load('Atualizações e auditoria',function(){return request('security-status').then(security);});if(b.dataset.tab==='monitor')load('Monitor da versão WordPress',monitor);}}
    tabs.forEach(function(b){b.classList.add('gamb-tab');b.setAttribute('role','tab');b.id='gamb-tab-'+b.dataset.tab;var p=root.querySelector('#'+b.getAttribute('aria-controls'));p.setAttribute('role','tabpanel');p.setAttribute('aria-labelledby',b.id);p.tabIndex=0;b.addEventListener('click',function(){select(b,true);});b.addEventListener('keydown',function(e){var a=Array.from(b.parentNode.querySelectorAll('[data-tab]')),i=a.indexOf(b),t;if(e.key==='ArrowDown'||e.key==='ArrowRight')t=a[(i+1)%a.length];if(e.key==='ArrowUp'||e.key==='ArrowLeft')t=a[(i+a.length-1)%a.length];if(e.key==='Home')t=a[0];if(e.key==='End')t=a[a.length-1];if(t){e.preventDefault();t.focus({preventScroll:true});select(t,true);}});});
    var sections=Array.from(root.querySelectorAll('.gamb-sidebar details'));sections.forEach(function(d){d.addEventListener('toggle',function(){if(d.open)sections.forEach(function(o){if(o!==d)o.open=false;});});});select(tabs[0],false);
    root.querySelectorAll('[data-section-badge]').forEach(function(badge){
      badge.addEventListener('click',function(event){
        event.preventDefault();
        var tab=tabs.find(function(item){return item.dataset.tab===badge.dataset.target;});
        if(tab){select(tab,true);tab.focus({preventScroll:true});}
      });
    });
    var statusBadge=root.querySelector('[data-publication-badge]');
    statusBadge.addEventListener('click',function(){
      var target=statusBadge.dataset.target;if(!target||busy)return;
      if(target==='fields'){var resolve=root.querySelector('[data-resolve-fields]');if(resolve.onclick)resolve.onclick();return;}
      if(target==='convert'){var convert=root.querySelector('.gamb-run-export-btn');if(convert){convert.focus();convert.scrollIntoView({block:'center'});}return;}
      if(target==='url'||target==='delivery'){
        select(root.querySelector('[data-tab="settings"]'),false);
        var field=root.querySelector(target==='url'?'[data-use-project-url]':'[data-blocking-option="delivery_method"]');
        if(field){field.focus();field.scrollIntoView({block:'center'});}return;
      }
      var detail=root.querySelector('#panel-'+target);var tab=tabs.find(function(item){return item.dataset.tab===target;})||root.querySelector('[data-tab="validation"]');
      if(!tab)return;select(tab,false);
      if(detail&&detail.tagName==='DETAILS'&&!detail.hidden){
        detail.open=true;
        var issue=detail.querySelector('[data-finding-tone="'+statusBadge.dataset.tone+'"]');
        var first=issue||detail.querySelector('summary');if(first){first.focus();first.scrollIntoView({block:'center'});}
      } else {tab.focus();}
    });
    var settingsUI=window.gambSettingsUI({root:root,config:config,request:request,task:task,isBusy:function(){return busy;},select:select,onActivationIssue:function(error){
      activationIssue=error?{target:(error.data&&['url','delivery','convert'].includes(error.data.activation_target)?error.data.activation_target:'url'),message:error.message}:null;renderPublicationBadge();
    },onBlockers:function(fields){
      publicationFields=fields;renderPublicationBadge();
      var button=root.querySelector('[data-resolve-fields]');
      button.hidden=!fields.length;
      button.textContent=fields.length?'Resolver pendências ('+fields.length+')':'';
      button.onclick=function(){
        var field=fields[0], panel=field.closest('.gamb-panel');
        if(panel) select(root.querySelector('[aria-controls="'+panel.id+'"]'),false);
        var input=field.matches('fieldset')?field.querySelector('input'):field;
        if(input){input.focus();input.scrollIntoView({block:'center'});}
      };
    },reload:function(){location.reload();},onSaved:function(status){githubTokenState(status);return Promise.all([monitor(),insightsUI.refresh(1)]);}});
    var destinationAuditUI=window.gambDestinationAudit({root:root,request:request,task:task});
    var insightsUI=window.gambAdminInsights({root:root,config:config,request:request,task:task,load:load,select:select,fieldsChanged:settingsUI.changed});

    function updateActivity(activity) {
      if (!activity) return;
      var details=root.querySelector('[data-update-activity-files]'), list=details.querySelector('ul');
      root.querySelector('[data-update-activity-summary]').textContent=[activity.datetime,activity.source,activity.user||'Usuário indisponível'].join(' · ');
      details.hidden=false;
      details.querySelector('summary').textContent=(activity.method==='zip'?'Arquivos incluídos no ZIP':'Arquivos incluídos ou alterados')+' ('+activity.files.length+')';
      list.replaceChildren();
      activity.files.forEach(function(file){var item=document.createElement('li');item.textContent=file;list.appendChild(item);});
    }
    root.querySelectorAll('.gamb-run-export-btn').forEach(function(b){b.addEventListener('click',function(){if(!settingsUI.canExport())return;task('export','start-export',{type:root.querySelector('#gamb-quick-scope').value},function(d){if(activationIssue&&activationIssue.target==='convert'){activationIssue=null;renderPublicationBadge();}settingsUI.setPluginState(d.plugin_state);updateActivity(d.update_activity);root.querySelector('#stat-last-time').textContent=d.exported_at;root.querySelector('#stat-last-scope').textContent=d.scope_label;root.querySelector('#stat-last-count').textContent=d.files_count;if(d.first_full_export_completed){root.querySelectorAll('#gamb-quick-scope option').forEach(function(o){o.disabled=false;});root.querySelector('[data-first-full-notice]').hidden=true;}var log=root.querySelector('#gamb-activity-log-box');log.replaceChildren();(d.messages||[]).forEach(function(e){var p=document.createElement('p');p.textContent=e.datetime+' - '+e.message;log.appendChild(p);});if(d.download_url){var a=document.createElement('a');a.href=d.download_url;a.className='button';a.textContent='Baixar pacote estático';root.querySelector('#gamb-latest-zip-wrap').replaceChildren(a);}return insightsUI.refresh(1);});});});
    root.querySelectorAll('.gamb-create-backup-btn').forEach(function(b){b.addEventListener('click',function(){task('backup','backup',{type:b.dataset.backupType},backups);});});
    lock(true);render(local('Carregando painel','running','Consultando os estados registrados.',0));var count=0,saved;
    Promise.all([request('operation-status').then(function(s){saved=s;if(s.id&&!terminal(s))render(s);}),publication(),monitor(),insightsUI.refresh(1)].map(function(p){return p.then(function(){count++;if(!saved||!saved.id||terminal(saved))render(local('Carregando painel','running',count+'/4 consultas concluídas.',Math.floor(count/4*100)));});})).then(function(){if(saved&&saved.id){render(saved);if(!terminal(saved)){watch(saved.id);}else lock(false);}else{lock(false);render(local('Painel','success','Estados da publicação e do monitor carregados.',100));}}).catch(function(e){lock(false);fail(e,'Carregamento do painel');});
  });
})();
