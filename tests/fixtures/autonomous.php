<?php
/** Two independent, synthetic layouts. No installation content or configuration. */
$svg='<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 20 20"><rect id="tile" width="20" height="20" fill="#24618a"/></svg>';
return array(
    'alpha'=>array(
        'index.html'=>'<!doctype html><html lang="pt-BR"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Alpha educação</title><meta property="og:url" content="https://example.test/site/"><meta property="og:image" content="https://example.test/site/v/picture"><meta property="og:title" content="Texto original Alpha"><link rel="stylesheet" href="/site/v/layout"></head><body><header>Layout Alpha</header><nav><a href="/site/news/deep/">Notícia</a><a href="https://outside.example/site/news/">Navegação externa</a></nav><main><h1 id="title">Alpha</h1><div data-gamb-search><label>Pesquisar<input type="search" name="s"></label></div><img src="/site/v/picture" alt="Ilustração original" srcset="/site/v/picture 1x, /site/images/tile.svg 2x"><a href="/site/documents/guide.pdf">Documento</a><div data-file="/site/v/picture"></div><svg><use href="/site/v/symbols#tile"></use></svg><a href="#title">Início</a></main><footer>Rodapé Alpha</footer><script src="/site/v/app"></script></body></html>',
        'news/deep/index.html'=>'<!doctype html><html lang="pt-BR"><head><meta charset="utf-8"><title>Notícia Alpha</title><link rel="stylesheet" href="../../v/layout"></head><body><header>Layout Alpha</header><main><h1 id="news">Educação</h1><p>Conteúdo público aprovado da fixture.</p><div data-gamb-search><label>Pesquisar<input type="search" name="s"></label></div><img src="../../images/tile.svg" alt="Detalhe"><a href="../../">Voltar</a></main><footer>Rodapé Alpha</footer><script src="../../v/app"></script></body></html>',
        '404.html'=>'<!doctype html><html lang="pt-BR"><head><meta charset="utf-8"><title>Página não encontrada</title><link rel="stylesheet" href="/site/v/layout"></head><body><header>Layout Alpha</header><main><h1>404 Alpha</h1></main><footer>Rodapé Alpha</footer></body></html>',
        'v/layout.css'=>'@import "nested.css"; main{background-image:url("../images/tile.svg#tile")} body{font:16px sans-serif;margin:0}main,header,footer,nav{padding:1rem}img{max-width:100%;width:40px}input{max-width:100%;box-sizing:border-box}svg{width:20px;height:20px}',
        'v/nested.css'=>'main{max-width:900px;margin:auto}a{margin-right:1rem}',
        'v/app.js'=>'window.fixtureReady="alpha"; const preserved="/site/unrelated-text";',
        'v/picture.svg'=>$svg,
        'v/symbols.svg'=>$svg,
        'images/tile.svg'=>$svg,
        'documents/guide.pdf'=>"%PDF-1.4\n1 0 obj<</Type/Catalog>>endobj\ntrailer<</Root 1 0 R>>\n%%EOF\n",
    ),
    'beta'=>array(
        'index.html'=>'<!doctype html><html lang="pt-BR"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Beta catálogo</title><link rel="stylesheet" href="/site/assets/site.css"></head><body><header>Layout Beta</header><article class="entry-content"><h1>Beta</h1><label>Busca do tema<input type="search" name="s"></label><p id="same">Texto original</p><p id="same" aria-labelledby="absent">Revisão editorial</p><a href="/site/catalog/#missing">Catálogo</a><img src="/site/assets/shape.svg"><a href="https://outside.example/site/assets/file.pdf">Link externo</a></article><footer>Rodapé Beta</footer><script src="/site/assets/site.js"></script></body></html>',
        'catalog/index.html'=>'<!doctype html><html lang="pt-BR"><head><meta charset="utf-8"><title>Catálogo Beta</title><link rel="stylesheet" href="../assets/site.css"></head><body><header>Layout Beta</header><article class="entry-content"><h1 id="catalog">Catálogo</h1><a href="../">Voltar</a><img src="../assets/shape.svg" alt="Forma"></article><footer>Rodapé Beta</footer></body></html>',
        '404.html'=>'<!doctype html><html lang="pt-BR"><head><meta charset="utf-8"><title>Página não encontrada</title><link rel="stylesheet" href="/site/assets/site.css"></head><body><header>Layout Beta</header><article class="entry-content"><h1>404 Beta</h1></article><footer>Rodapé Beta</footer></body></html>',
        'assets/site.css'=>'body{margin:0;font:18px serif;color:#163024}header,footer{padding:1rem;background:#dbe9dd}.entry-content{padding:1rem;max-width:760px;margin:auto}img{max-width:100%;width:40px}',
        'assets/site.js'=>'window.fixtureReady="beta";',
        'assets/shape.svg'=>'<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 20 20"><circle cx="10" cy="10" r="10" fill="#164b30"/></svg>',
    ),
);
