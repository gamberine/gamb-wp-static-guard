<?php
require_once dirname(__DIR__).'/src/class-gamb-coming-soon.php';
require_once dirname(__DIR__).'/src/class-gamb-ecosystem-menu.php';
use GambWPStaticGuard\Coming_Soon as Soon;
use GambWPStaticGuard\Ecosystem_Menu as Group;
expect(Soon::state()===array('enabled'=>false,'html'=>''),'Coming Soon desativado por padrão.');
expect(!Soon::should_serve(false,false,false,true),'Desligado não intercepta.');
expect(Soon::should_serve(true,false,false,true),'Visitante recebe modelo.');
expect(!Soon::should_serve(true,true,false,true),'Usuário autenticado ignora Coming Soon.');
expect(!Soon::should_serve(true,false,true,true),'Captura, painel e tarefas são preservados.');
expect(!Soon::should_serve(true,false,false,false),'Não interceptar recursos.');
foreach(array('/site/','/site/contato/','/site/index.php','/site/index.php/sobre','/site/pagina.html')as$uri)expect(Soon::page_target($uri,'/site/'),'Documento público '.$uri);
foreach(array('/site/wp-login.php','/site/wp-admin/','/site/wp-json/gamb/v1/','/site/wp-cron.php','/site/monitor-version','/site/v/foto','/site/static/app.js','/site/arquivo.css','/outra-instalacao/')as$uri)expect(!Soon::page_target($uri,'/site/'),'Preservar rota '.$uri);
$html=Soon::document(array('enabled'=>true),'Nome <site>','data:image/png;base64,YQ==');
expect(str_contains($html,'Site em manutenção')&&str_contains($html,'alt="Nome &lt;site&gt;"')&&!str_contains($html,'class="brand"'),'Logo substitui nome visível e título é escapado.');
expect(str_contains($html,'width:90%')&&str_contains($html,'max-width:100%'),'Logo responsiva até 90% do espaço.');
$html=Soon::document(array(),'Nome <site>','javascript:evil');
expect(str_contains($html,'class="brand"')&&!str_contains($html,'javascript:'),'Fallback de nome sem URL arbitrária.');
global $menu;$oldMenu=$menu??null;$menu=array();
$sample=array('index.php','gamb-wp-static-guard','plugins.php','duplicator-pro','gamb-wp-migrator',Group::SEPARATOR,'gamb-wp-acf-plus');
expect(Group::reorder($sample)===array('index.php','plugins.php','duplicator-pro',Group::SEPARATOR,'gamb-wp-acf-plus','gamb-wp-migrator','gamb-wp-static-guard'),'Agrupamento final alfabético sem alterar terceiros.');
expect(Group::reorder(array('index.php','plugins.php'))===array('index.php','plugins.php'),'Sem Gamb, nenhuma mudança.');
$menu=$oldMenu;

expect(GambWPStaticGuard\Origin_Context::local_test_authority('http://acolher_redesign.test/',array('HTTP_HOST'=>'acolher_redesign.test','REMOTE_ADDR'=>'127.0.0.1')),'Aceitar host local exato com sublinhado.');
expect(!GambWPStaticGuard\Origin_Context::local_test_authority('http://acolher_redesign.test/',array('HTTP_HOST'=>'outro.test','REMOTE_ADDR'=>'127.0.0.1')),'Não aceitar host local diferente.');
expect(!GambWPStaticGuard\Origin_Context::local_test_authority('http://acolher_redesign.test/',array('HTTP_HOST'=>'acolher_redesign.test','REMOTE_ADDR'=>'10.0.0.2')),'Não ampliar validação para clientes remotos.');
