(function () {
  'use strict';
  window.gambAdminTime=function(value){if(!value)return 'Não registrada';var zone=(window.gambGuardData||{}).timezone||'UTC',text=String(value);if(/^\d{4}-\d{2}-\d{2}T/.test(text)){try{text=new Intl.DateTimeFormat('pt-BR',{timeZone:zone,dateStyle:'short',timeStyle:'medium',hour12:false}).format(new Date(text));}catch(e){text+=' (ISO; fuso no próprio valor)';}}else{text=text.replace(/^(\d{4})-(\d{2})-(\d{2}) /,'$3/$2/$1 ');}return text+' · '+zone;};
  window.gambAdminInsights = function (api) {
    var time=window.gambAdminTime,root=api.root, saved, page=1, create=root.querySelector('[data-destination-create]'), path=root.querySelector('[data-opt=local_dir]');
    function node(tag,text,className){var n=document.createElement(tag);if(text!==undefined)n.textContent=text;if(className)n.className=className;return n;}
    function put(selector,text){root.querySelectorAll(selector).forEach(function(n){n.textContent=text;});}
    function list(selector,rows,empty){
      var box=root.querySelector(selector);
      box.replaceChildren();
      if(!rows.length)box.appendChild(node('li',empty));
      rows.forEach(function(row){
        var li=node('li'), heading=row.label||row.id||'Informação';
        if (selector === '[data-installation-checks]') {
          var tone = ['ok','warning','error'].indexOf(row.status) >= 0 ? row.status : 'info';
          if(tone==='error'||tone==='warning'){li.dataset.findingTone=tone;li.tabIndex=-1;}
          var header = node('div', undefined, 'gamb-diagnostic-heading');
          header.appendChild(node('strong', row.category || 'Diagnóstico'));
          header.appendChild(node('span', heading, 'gamb-diagnostic-tag gamb-diagnostic-tag--' + tone));
          li.appendChild(header);
        } else {
          li.appendChild(node('strong',(row.category?row.category+' · ':'')+heading));
        }
        li.appendChild(node('p',row.message||row.description||''));
        if(row.how_to_fix)li.appendChild(node('p',row.how_to_fix));
        if(row.field&&row.status!=='ok'){
          var button=node('button',row.field==='origin'?'Conferir origem':'Abrir configuração','button');
          button.type='button';
          button.dataset.fixSetting=row.field;
          li.appendChild(button);
        }
        box.appendChild(li);
      });
    }
    function report(which,r){var box=root.querySelector('[data-audit-report="'+which+'"]');box.replaceChildren();if(!r||!r.checked_at){box.appendChild(node('p','Nenhum relatório detalhado neste escopo. Execute a verificação correspondente.'));return;}
      var scope=r.scope==='origin'?'Origem: Home e página inexistente':r.context==='delivered'?'HTML da pasta local publicada':'HTML preparado no fluxo de exportação';
      box.appendChild(node('h3',r.success?'Aprovada nos controles executados':'Pontos de atenção',r.success?'gamb-result-ok':'gamb-result-error'));
      box.appendChild(node('p',scope+' · '+time(r.checked_at)+' · Plugin '+r.version));
      box.appendChild(node('p',(r.documents||0)+' documento(s) final(is) examinado(s)'+(r.expected_documents?' de '+r.expected_documents+' esperado(s)':'')+'. Aprovação limitada ao escopo e aos controles abaixo.'));
      (r.findings||[]).forEach(function(f){var issue=node('div',undefined,'gamb-callout'+(f.severity==='CRITICAL'?' gamb-result-error':''));if(f.severity==='CRITICAL'||f.severity==='WARN'){issue.dataset.findingTone=f.severity==='CRITICAL'?'error':'warning';issue.tabIndex=-1;}issue.appendChild(node('strong',(f.severity==='CRITICAL'?'Impedimento':'Atenção')+' · '+(f.label||f.code)));issue.appendChild(node('p','Documento: '+f.source+' · '+f.code));if(f.file||f.html_line)issue.appendChild(node('p','Arquivo da conversão: '+(f.file||f.source)+(f.html_line?' · linha '+f.html_line+' do HTML da etapa':'')));
        if(f.file_line)issue.appendChild(node('p','Arquivo: '+(f.file||f.source)+' | linha '+f.file_line));
        if(f.php_file)issue.appendChild(node('p',(f.php_location||'Arquivo PHP')+': '+f.php_file+' · linha '+f.php_line));
        if(f.shortcode)issue.appendChild(node('p','Shortcode: ['+f.shortcode+']'));
        if(f.element)issue.appendChild(node('p','Elemento HTML: '+f.element));
        if(f.identifier)issue.appendChild(node('p','Identificador encontrado: '+f.identifier));
        issue.appendChild(node('p',f.description||''));if(Array.isArray(f.reference_locations)&&f.reference_locations.length)issue.appendChild(node('p','Referências em: '+f.reference_locations.join('; ')));issue.appendChild(node('p','Onde: '+(f.where||'Etapa não registrada. Reexecute a auditoria.')+' · Documento: '+f.source));issue.appendChild(node('p','Causa provável: '+(f.probable_cause||'Relatório antigo sem atribuição de causa. Reexecute a auditoria; este resultado não identifica o responsável.')));issue.appendChild(node('p','Como proceder: '+(f.how_to_fix||'Revise a origem e execute novamente.')));box.appendChild(issue);});
      var repairs=r.repairs||[];if(repairs.length){var fixed=node('details');fixed.appendChild(node('summary','Correções automáticas ('+repairs.length+' documentos)'));repairs.forEach(function(t){fixed.appendChild(node('p',t.file+' | Contact Form 7 sem formulário e bibliotecas órfãs: '+t.removed+' recurso(s) dispensável(is) removido(s)'));});box.appendChild(fixed);}
      var traces=Object.entries(r.technical_references||{});if(traces.length){var details=node('details');details.appendChild(node('summary','Referências técnicas rastreadas ('+traces.length+' arquivos)'));details.appendChild(node('p','Rotas e endpoints exigem revisão; identificadores de bibliotecas preservados podem ser necessários ao visual ou à interação. Valores originais e parâmetros não são reproduzidos.'));traces.forEach(function(entry){entry[1].forEach(function(t){details.appendChild(node('p',entry[0]+' | linha '+t.line+' | '+t.category+' | '+t.count+' ocorrência(s) | '+(t.severity==='WARN'?'Revisar':'Preservado')));});});box.appendChild(details);}
      if(!(r.checks||[]).length)box.appendChild(node('p','Relatório anterior sem cobertura detalhada. Reexecute a verificação para registrar os controles.'));
      var checks=node('details');checks.open=!r.success;checks.appendChild(node('summary','Controles executados ('+(r.checks||[]).length+')'));
      (r.checks||[]).forEach(function(c){var item=node('div',undefined,'gamb-report-control');item.appendChild(node('strong',(c.failed?'Alerta: ':'Verificado: ')+c.label));item.appendChild(node('p',c.description+' '+c.checked+' aplicação(ões), '+c.failed+' falha(s).'));if(c.failed)item.appendChild(node('p','Como proceder: '+c.how_to_fix));checks.appendChild(item);});box.appendChild(checks);
      var records=node('details');records.appendChild(node('summary','Documentos e etapas inspecionados ('+(r.records||[]).length+' registros; limite de 5.000)'));var ul=node('ul');(r.records||[]).forEach(function(f){ul.appendChild(node('li',f.source+' · '+(f.stage==='origin'?'buffer original':'HTML final')+' · '+f.checks+' controles · '+(f.success?'aprovado':(f.failures||[]).join(', '))));});records.appendChild(ul);box.appendChild(records);
      var limits=node('ul');(r.limitations||[]).forEach(function(t){limits.appendChild(node('li',t));});box.appendChild(node('h3','Limites da verificação'));box.appendChild(limits);
    }
    function files(p){var body=root.querySelector('[data-inventory-files]'),query=root.querySelector('#gamb-file-search').value.toLowerCase();body.replaceChildren();var rows=(p.files||[]).filter(function(f){return f.path.toLowerCase().includes(query);});rows.forEach(function(f){var tr=node('tr'),name=node('td');if(f.url){var link=node('a',f.path);link.href=f.url;link.target='_blank';link.rel='noopener noreferrer';name.appendChild(link);}else name.textContent=f.path;tr.appendChild(name);tr.appendChild(node('td',f.size===null?'não informado':new Intl.NumberFormat('pt-BR').format(f.size)+' bytes'));tr.appendChild(node('td',f.exists?(f.url?'Arquivo público':'Arquivo de configuração; sem link público'):'Ausente no disco'));body.appendChild(tr);});if(!rows.length){var td=node('td','Nenhum arquivo nesta página para o filtro informado.');td.colSpan=3;var tr=node('tr');tr.appendChild(td);body.appendChild(tr);}
      var pages=Math.max(1,Math.ceil(p.count/p.per_page));put('[data-files-page]','Página '+p.page+' de '+pages+' · até 100 arquivos por página');root.querySelector('[data-files-prev]').disabled=p.page<=1;root.querySelector('[data-files-next]').disabled=p.page>=pages;
    }
    function refresh(next){page=next||page;return api.request('insights?page='+page).then(function(d){saved=d;if(d.presentation)put('[data-public-site-status]',d.presentation.message);var p=d.publication||{},dep=d.dependencies||{};
      root.querySelectorAll('[data-publication-link],[data-publication-url]').forEach(function(a){a.hidden=!p.public_url;if(p.public_url){a.href=p.public_url;if(a.hasAttribute('data-publication-url'))a.textContent=p.public_url;}});
      put('[data-publication-location]','Destino salvo: '+(p.public_url||'URL pública não configurada')+' · '+(p.method==='local'?'Pasta: '+p.directory:'Entrega em ZIP')+' · Ambiente: '+p.environment);
      put('[data-inventory-location]','Pasta: '+(p.directory||'não configurada')+' · URL pública: '+(p.public_url||'não configurada'));
      put('[data-inventory-summary]',p.processed_units+' unidades na última execução; '+p.count+' arquivos no manifesto. '+p.message);
      list('[data-analysis-alerts]',d.alerts||[],'Nenhum alerta no diagnóstico registrado. Confira a data e a cobertura antes de publicar.');
      list('[data-installation-checks]',(d.installation.checks||[]).map(function(c){return Object.assign({},c,{label:({ok:'Verificado',warning:'Atenção',error:'Impedimento'}[c.status]||'Informação'),how_to_fix:(d.alerts.find(function(a){return a.id===c.id;})||{}).how_to_fix});}),d.installation.stale?'A configuração mudou. Execute novamente o diagnóstico.':'Diagnóstico ainda não realizado.');put('[data-diagnostics-time]',d.installation.checked_at?time(d.installation.checked_at):'Não realizada');
      root.querySelectorAll('[data-delivered-section]').forEach(function(el){el.hidden=!d.delivery_ready;});
      report('conversion',d.conversion_report);
      outputInventory(d.output_inventory);report('publication',d.delivery_ready && d.publication_audit && d.publication_audit.context==='delivered'?d.publication_audit:null);report('origin',d.origin_audit);var audit=d.delivery_ready&&d.publication_audit&&d.publication_audit.context==='delivered'?d.publication_audit:{};put('[data-analysis-audit]',audit.checked_at?(audit.success?'Aprovada nos controles executados. ':'Há alertas. Consulte o documento, a etapa, a causa provável e como resolver. ')+(audit.documents||0)+' documento(s) final(is) examinado(s). Verificação: '+time(audit.checked_at)+'.':d.previous_audit.checked_at?'Existe um relatório anterior sem distinção de escopo. Revalide a publicação para obter evidências detalhadas.':'A publicação ainda não possui relatório neste escopo.');
      put('[data-dependency-count]',String((dep.dependencies||[]).length));put('[data-navigation-count]',String(dep.external_navigation_count||0));put('[data-dependency-state]',dep.limited?'Inspeção incompleta':dep.checked_at||dep.scope?'Escopo limitado a HTML e CSS':'Ainda não verificado');put('[data-dependency-summary]',(dep.checked_at?'Verificação: '+time(dep.checked_at)+'. ':'')+(dep.scope||'Execute o diagnóstico ou uma publicação completa para atualizar a inspeção.')+(dep.limited?' O limite da inspeção foi atingido; o resultado não é completo.':''));
      var links=root.querySelector('[data-dependency-list]');links.replaceChildren();(dep.dependencies||[]).forEach(function(r){links.appendChild(node('li',r.kind+': '+r.url+(r.source?' · Encontrado em '+r.source:'')));});if(!(dep.dependencies||[]).length)links.appendChild(node('li','Nenhum recurso externo encontrado no escopo inspecionado.'));
      var nav=root.querySelector('[data-navigation-list]');nav.replaceChildren();(dep.external_navigation||[]).forEach(function(url){nav.appendChild(node('li',url));});nav.appendChild(node('li',(dep.external_navigation||[]).length?'Lista limitada a '+(dep.navigation_limit||200)+' endereços; parâmetros sensíveis são omitidos.':'O relatório anterior não contém a lista de URLs. Execute novamente o diagnóstico ou a publicação.'));
      root.querySelectorAll('[data-report-download]').forEach(function(a){var type=a.dataset.reportDownload;
        a.hidden=(type==='conversion'&&!(d.conversion_report||{}).checked_at)||(type==='publication'&&(!d.delivery_ready||!d.publication_audit||d.publication_audit.context!=='delivered'));
        a.href=d.downloads[type];a.removeAttribute('aria-disabled');});files(p);proposed();return d;
    });}
    var projectButton=root.querySelector('[data-use-project-url]');
    function outputInventory(report){
      var box=root.querySelector('[data-output-inventory]');if(!box)return;box.replaceChildren();
      if(!report||!report.checked_at){box.appendChild(node('p','Execute uma geração para conferir a saída.'));return;}
      box.appendChild(node('p',(report.success?'Arquivos validados. ':'Inventário com alertas. ')+(report.files||[]).length+' arquivos · '+(report.references||[]).length+' referências · '+time(report.checked_at)));
      (report.findings||[]).forEach(function(f){
        var label=f.severity==='CRITICAL'?'Atenção prioritária':f.category==='editorial'?'Revisão editorial':f.severity==='WARN'?'Aviso':'Informação';
        var item=node('div',undefined,'gamb-callout'+(f.severity==='CRITICAL'?' gamb-result-error':''));
        item.appendChild(node('strong',label+' · '+f.code));item.appendChild(node('p','Página: '+f.page+' · Elemento: '+f.element));item.appendChild(node('p','Evidência: '+f.evidence));box.appendChild(item);
      });
    }
    var project=new URL(projectButton.dataset.projectUrl);
    var scheme=root.querySelector('[data-opt=destination_scheme]');
    var hostField=root.querySelector('[data-opt=destination_host]');
    hostField.placeholder=project.host;
    function proposed(){
      var get=function(key){return root.querySelector('[data-opt="'+key+'"]').value;};
      var host=hostField.value.trim(), trim=function(value){return value.replace(/^\/+|\/+$/g,'');};
      var savedBox=root.querySelector('[data-saved-address]');
      var savedUrl=root.querySelector('[data-public-url]')?root.querySelector('[data-public-url]').defaultValue:savedBox.querySelector('a').textContent.trim();
      var url, invalid;
      try{
        var rawHost=host.split('/')[0];
        var target=new URL('https://'+(rawHost||project.host));
        var name=target.hostname.toLowerCase().replace(/\.$/,'');
        var projectHost=project.hostname.toLowerCase().replace(/\.$/,'');
        var local=/^(localhost|\[::1\]|127\.\d+\.\d+\.\d+)$|\.(?:localhost|local|test)$/.test(name);
        if(!local && !/^(?:10\.|192\.168\.|172\.(?:1[6-9]|2\d|3[01])\.)/.test(name) && scheme.value==='http://')throw Error('Use HTTPS para o destino público.');
        var homePath=trim(project.pathname), hostPath=trim(host.slice(rawHost.length));
        var relative=trim(get('relative_path'));
        if(!host&&!relative&&get('delivery_method')==='local')relative=encodeURIComponent(trim(path.value.replace(/\\/g,'/')).split('/').pop());
        var publicPath=hostPath||relative;
        if(name!==projectHost&&projectHost.endsWith('.'+name))throw Error('Use o subdomínio da instalação.');
        if(name===projectHost&&homePath&&publicPath!==homePath&&!publicPath.startsWith(homePath+'/')){
          if(hostPath)throw Error('Use um caminho dentro da instalação.');
          publicPath=homePath+(publicPath?'/'+publicPath:'');
        }
        url=scheme.value+name+(target.port?':'+target.port:'')+'/'+(publicPath?publicPath+'/':'');
      }catch(error){invalid=error.message;}
      var changed=Boolean(url&&savedUrl&&url!==savedUrl);
      savedBox.hidden=!changed;
      put('[data-proposed-url]',invalid||(changed?'Endereço proposto: '+url+' · Salve para aplicar.':'Endereço público: '+url));
    }
    ['destination_host','relative_path','destination_scheme','delivery_method','local_dir'].forEach(function(key){root.querySelector('[data-opt="'+key+'"]').addEventListener('input',proposed);});
    proposed();
    function explainDelivery(){
      var method=root.querySelector('[data-opt=delivery_method]').value,local=method==='local';
      var format=root.querySelector('[data-opt=destination_url_type]').value,environment=root.querySelector('[data-opt=destination_environment]').value;
      root.querySelector('[data-delivery-local]').hidden=!local;root.querySelector('[data-delivery-zip]').hidden=local;
      put('[data-delivery-format]',{relative:'Use para um site publicado em servidor. Os links usam caminhos como /noticias/ e acompanham o domínio de acesso.',absolute:'Os links incluem protocolo e domínio. Use quando precisarem apontar sempre para a URL pública definida no box 1.',offline:'Os links são calculados entre os arquivos HTML. Use em pacotes preparados para esse tipo de navegação e valide o resultado no destino.'}[format]);
      put('[data-delivery-environment]',environment==='production'?'Para o site que será divulgado ao público. Mantém as regras de indexação da origem; não força a inclusão nos buscadores.':(environment==='preview'?'Para apresentar e revisar antes de publicar. ':'Para testar o funcionamento antes da publicação oficial. ')+'A cópia solicita aos buscadores que não a indexem. Isso não exige login nem torna o endereço privado.');
      var modeField=root.querySelector('[data-opt=public_site_mode]'),modeStatus=root.querySelector('[data-public-site-status]');
      var staticMode=(modeField ? modeField.value : (modeStatus ? modeStatus.getAttribute('data-public-site-mode') : ''))==='static',warning=root.querySelector('[data-delivery-warning]');
      warning.hidden=!(staticMode&&(!local||format==='offline'));
      warning.textContent=!local?'Esta instalação apresenta o estático na URL principal. Para manter essa apresentação, escolha Pasta neste servidor. O ZIP não ativa a entrega nesta instalação.':'Para apresentar o estático na URL principal, escolha Links do site ou URL completa.';
      var purpose={production:'site oficial',preview:'demonstração',homologation:'testes'}[environment];
      put('[data-delivery-summary]',(local?'Ao converter, os arquivos serão gravados '+(path.value.trim()?'na pasta '+path.value.trim()+'. ':'na pasta que você informar. '):'Ao converter, será gerado um ZIP para baixar. ')+'Finalidade: '+purpose+'. '+(local?'Verifique a pasta e salve a configuração antes de converter.':'Salve a configuração antes de converter.'));
    }
    ['delivery_method','destination_url_type','destination_environment','public_site_mode'].forEach(function(key){var field=root.querySelector('[data-opt="'+key+'"]');if(field)field.addEventListener('change',explainDelivery);});
    path.addEventListener('change',explainDelivery);
    explainDelivery();
    var pathRevision=0, destinationResult=root.querySelector('[data-destination-result]'), destinationValid=root.querySelector('[data-destination-valid]');
    function destinationStatus(tone,message){
      destinationResult.dataset.tone=tone;
      destinationResult.textContent=message;
      destinationValid.hidden=tone!=='success';
    }
    function invalidate(){pathRevision++;if(api.fieldsChanged)api.fieldsChanged();create.disabled=false;destinationStatus('neutral','Caminho alterado. Verifique ou crie a pasta antes de salvar.');}
    var publicInput=root.querySelector('[data-public-url]');
    function applyPublicUrl(){if(!publicInput)return;try{var u=new URL(publicInput.value);if(!['http:','https:'].includes(u.protocol)||u.username||u.password||u.search||u.hash)throw Error('Informe uma URL HTTP/HTTPS completa, sem credenciais ou parâmetros.');publicInput.setCustomValidity('');hostField.value=u.host;scheme.value=u.protocol+'//';root.querySelector('[data-opt=relative_path]').value=u.pathname.replace(/^\/+|\/+$/g,'');proposed();}catch(error){publicInput.setCustomValidity(error.message);}}
    if(publicInput)publicInput.addEventListener('input',applyPublicUrl);

    path.addEventListener('input',invalidate);root.querySelector('[data-destination-suggest]').addEventListener('click',function(){path.value=api.config.suggestedDirectory;invalidate();proposed();explainDelivery();});
    function destination(make){
      var requested=path.value, revision=pathRevision;
      function current(){return revision===pathRevision&&path.value===requested;}
      return api.task('destination','destination',{path:requested,create:make},function(d){
        if(!current())return;
        path.value=d.path;if(api.fieldsChanged)api.fieldsChanged();proposed();explainDelivery();
        destinationStatus(d.exists&&d.writable?'success':d.can_create?'warning':'error',d.message+' Caminho: '+d.path);
        create.disabled=d.exists;
      },function(e){if(current()){create.disabled=false;destinationStatus('error','Pasta recusada: '+e.message);}});
    }
    root.querySelector('[data-destination-check]').addEventListener('click',function(){destination(false);});create.addEventListener('click',function(){destination(true);});
    root.querySelectorAll('[data-open-panel]').forEach(function(b){b.addEventListener('click',function(){var tab=root.querySelector('[data-tab="'+b.dataset.openPanel+'"]');var detail=root.querySelector('#panel-'+b.dataset.openPanel);
        if(!tab){tab=root.querySelector('[data-tab="validation"]');}
        api.select(tab,true);
        if(detail&&detail.tagName==='DETAILS'&&!detail.hidden){detail.open=true;detail.querySelector('summary').focus();}
        else root.querySelector('#'+tab.getAttribute('aria-controls')).focus({preventScroll:true});});});
    root.querySelector('#gamb-file-search').addEventListener('input',function(){if(saved)files(saved.publication);});root.querySelector('[data-files-prev]').addEventListener('click',function(){api.load('Inventário da publicação',function(){return refresh(Math.max(1,page-1));});});root.querySelector('[data-files-next]').addEventListener('click',function(){api.load('Inventário da publicação',function(){return refresh(page+1);});});
    root.querySelectorAll('[data-report-download]').forEach(function(a){a.setAttribute('aria-disabled','true');a.addEventListener('click',function(e){if(!a.hasAttribute('href'))e.preventDefault();});});
    function help(field,key,label){var info=(api.config.fieldHelp||{})[key];if(!info||!label)return;var wrap=node('div',undefined,'gamb-field-heading'),button=node('button','i','gamb-info'),description=node('div',undefined,'gamb-field-help'),id='gamb-help-'+key;if(label.tagName==='LEGEND'){wrap=label;wrap.appendChild(button);}else{label.parentNode.insertBefore(wrap,label);wrap.appendChild(label);wrap.appendChild(button);}button.type='button';button.title='Detalhes e exemplo';button.setAttribute('aria-label','Informações sobre '+label.textContent.trim());button.setAttribute('aria-expanded','false');button.setAttribute('aria-controls',id);description.id=id;description.hidden=true;description.appendChild(node('p',info.description));description.appendChild(node('p','Exemplo: '+info.example));wrap.insertAdjacentElement('afterend',description);if(field)field.setAttribute('aria-describedby',((field.getAttribute('aria-describedby')||'')+' '+id).trim());button.addEventListener('click',function(){description.hidden=!description.hidden;button.setAttribute('aria-expanded',String(!description.hidden));});}
    root.querySelectorAll('[data-opt]').forEach(function(f){help(f,f.dataset.opt,(f.labels||[])[0]||f.closest('label'));});help(publicInput,'public_url',root.querySelector('label[for=gamb-public-url]'));help(null,'post_types',root.querySelector('#panel-conversion legend'));
    return {refresh:refresh};
  };
})();
