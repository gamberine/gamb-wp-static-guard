# Preparação e validação da versão 6.0.0

Referência: 09/12/2026. Alterações limitadas ao Gamb WP Static Guard. A base de produção 5.6.5 permanece preservada. Não houve instalação em produção, consulta a conteúdo editorial real ou alteração de roteamento do portal.

## Resultado implementado

- O inventário trabalha exclusivamente na área de geração, relaciona páginas, arquivos, referências, tipos, tamanhos e SHA-256 e não consulta a origem. Recusa a raiz da aplicação e diretórios com marcadores de instalação.
- HTML/SVG, `href`, `src`, `srcset`, CSS e atributos `data-*` declarados recebem tratamento de URL por contexto. Recursos `/v/` passam a arquivos com extensão. Scripts executáveis e textos não recebem substituições genéricas. Links de navegação externos permanecem externos.
- A geração recusa recursos locais obrigatórios ausentes, tipos incompatíveis e dependências externas não autorizadas. Configurações, PHP, backups, logs, segredos detectáveis e mapas não autorizados ficam fora da saída pública. A validação inclui assinaturas básicas e rejeita HTML como CSS/JS/JSON/PDF.
- A cópia local mantém um diário privado e restaura bytes e manifesto anteriores quando ocorre uma exceção. Recusa colisões com arquivos não gerenciados. A geração não envia arquivos de política do servidor e preserva regras existentes.
- A operação autenticada de conversão aceita `package_only: true`, delegando ao modo conector. Esse modo gera e valida somente o pacote, sem entregar no diretório, alterar roteamento, marcar publicação ou enviar notificações. Mantém as permissões e o nonce da operação existente.
- Busca requer `data-gamb-search` ou ativação explícita dos campos do tema. O índice contém apenas páginas aprovadas do escopo exportado e é validado no servidor e no navegador. Resultados usam APIs DOM de texto; links relativos usam a base do índice.
- Canonical é gerada por página. URLs sociais existentes seguem o destino, sem inventar títulos ou descrições. SRI é recalculado após a conversão de referências e o inventário registra os hashes finais.
- Diagnóstico informa página, elemento, evidência, severidade e categoria, distinguindo impedimentos, avisos, revisão editorial e informações para CSP. IDs, ARIA, alt e headings de terceiros não são corrigidos automaticamente.
- Espera e erros públicos utilizam o modelo de erro disponível no tema; na ausência, tentam página ou modelo principal, depois cabeçalho/rodapé. A mensagem substitui a região de conteúdo. Não há retorno ao conteúdo original como alternativa à entrega ausente. 403/404/503 e HEAD são preservados, com no-store e noindex. Recursos e API conservam respostas próprias.

## Evidência reprodutível

As fixtures independentes Alpha e Beta estão em `tests/fixtures/autonomous.php`. Usam somente nomes e domínios sintéticos reservados. Alpha contém busca explicitamente montada, aliases, CSS aninhado, SVG, srcset e PDF. Beta conserva a busca do tema sem ativar o plugin e contém revisões editoriais deliberadas.

Resultado local: 534 verificações independentes em PHP 8.3; 634 com WordPress 6.2 e 634 com a distribuição oficial atual. As verificações HTTP, JavaScript, empacotamento e navegador abaixo também passaram, sem avisos na rodada final. A limpeza de arquivos temporários das fixtures usa repetição limitada para bloqueios transitórios do Windows.

- `tests/run.php`: regressões independentes e integração com a HTML API oficial do WordPress 6.2 e distribuição atual. A integração cobre três modos de URL, índice não aprovado, recursos ausentes, MIME incorreto, SVG inválido, dependências externas, limites de achados, rollback e preservação de arquivos de terceiros.
- `tests/autonomous-browser.cjs`: duas saídas em modos relativo e entre arquivos, servidas por um host estático sintético. Confere execução com acesso à origem bloqueado, imagens, busca por teclado, índice inválido, texto sem interpretação HTML, páginas aninhadas, MIME e 404 real, em 1440, 768 e 390 px.
- `tests/publication-error-http.py`: 16 respostas HTTP em dois layouts, cobrindo preferência por 404, fallback de página, status 403/404/503, GET/HEAD, no-store, noindex e escape da mensagem.
- `tests/package-verification.py`: verifica o ZIP efetivamente gerado pelo ensaio do conector, com CRC, entradas únicas, CSS e ausência de código de servidor e arquivos de política.
- `tests/release-docs.py` e `scripts/sync-release-docs.py --check`: metadados, geração de notas, escape e idempotência da fonte única do manual e da apresentação.

O navegador usa Playwright e Chromium indicados por `PLAYWRIGHT_MODULE` e `CHROMIUM_EXECUTABLE`; esses caminhos são do ambiente de teste e não integram a distribuição. As capturas e resultados ficam em `tests/runtime/autonomous/browser`, fora do versionamento. A verificação do manual e da apresentação acompanha os mesmos três tamanhos.

## Limites observados

A execução no navegador cobre as duas fixtures, não uma homologação de todos os temas ou plugins. Os testes de templates utilizam shells sintéticos e não uma instalação autenticada em produção. Sem template funcional, o erro usa uma página HTML mínima; não inventa um layout institucional.

O inventário estático não interpreta toda a linguagem JavaScript nem certifica serviços de terceiros. Dependências HTTPS explicitamente autorizadas são relatadas sem serem baixadas. A revisão de CSP não altera a política do servidor nem desativa TLS. A busca usa fetch em HTTP(S); o protocolo file:// está sujeito às restrições do navegador.

O diário restaura falhas capturadas e interrupções normais do processo PHP; não é garantia de recuperação automática após desligamento abrupto do sistema. Restrições de escrita que impeçam a restauração exigem conferir o diário privado antes de repetir a operação.

## Publicação

Este registro descreve a preparação do pacote. A mensagem de escopo contém “Não publique release nem altere produção”; nenhuma etiqueta de release deve ser enviada enquanto essa restrição não for esclarecida. O pacote não substitui o backup aprovado 5.6.5.
