# Fila da futura versão 6.0

Atualizado em 09/12/2026. O usuário solicitou a limpeza das branches e dos PRs pendentes e informou que ainda enviará outras alterações. A versão 6.0 deve ser gerada somente após o encerramento dessa fila.

## Bases de trabalho

- `main`: linha estável da 5.6.5, com o registro do backup e a correção do limite da fixture oficial de testes. O PR #36 foi integrado em `2e06a2fd35afa35e0e895f2fac4ce6099c0a7751`.
- `develop/6.0`: consolidação das alterações funcionais e de documentação da futura versão. Novas tarefas dessa fila devem partir desta branch e retornar a ela após validação.
- `v5.6.5` e `bkup/5.6.5-producao-2026-12-09`: preservam o commit aprovado em produção, `4208273674ec29b19331896607784f7ba2c1d4f2`.

Nenhuma release 6.0 foi criada nesta tarefa. A versão dos metadados ainda identifica a última referência publicada; os artefatos de teste da branch de desenvolvimento não devem substituir o ZIP original 5.6.5. Ao encerrar a fila, alinhar os metadados, changelog e manual à nova versão antes de empacotar e publicar uma nova etiqueta.

## Consolidação dos PRs

| PR | Origem | Destino e resultado |
| --- | --- | --- |
| #26 | `chore/sincroniza-documentacao-release` | Incorporado em `develop/6.0`, preservando o manual atual. A sincronização aceita os separadores históricos do changelog, corrige referências de quatro componentes e atualiza a série do manual. |
| #27 | `fix/impedimento-linha-separada` | Incorporado em `develop/6.0`. Preserva o feedback de pasta da 5.6.5 e adiciona seleção de shortcodes sem perder valores salvos. |
| #35 | `codex/metadata-e-busca-acessivel` | Incorporado em `develop/6.0`, com regressões adicionais para metadados, inserção condicional da busca e uso por teclado. |
| #36 | `docs/backup-producao-5.6.5` | Incorporado na `main`. O limite do ZIP oficial de teste passou de 40 para 64 MiB, mantendo as validações por entrada e por caminho. |

As três origens funcionais foram incorporadas com seu histórico por merges locais na branch de desenvolvimento. As referências remotas concluídas podem ser removidas após a confirmação do envio e da integração. O registro do backup na `main` usou squash conforme a proteção do repositório.

## Branch antiga arquivada

`pacote-presencial`, no commit `4a22cbe011a712b48d17d55486309062cb6f7fce`, foi preservada em `archive/2026-12-09/pacote-presencial`. Seu diferencial remove a exclusão de `.codex-artifacts` e substitui a orientação da URL pública por um texto anterior. Essas diferenças não foram incorporadas sobre a base aprovada.

## Recuperação e evidências

Backup externo à instalação nesta estação:

`D:\Users\weslley.murta\Documents\Backups\gamb-wp-static-guard\limpeza-branches-2026-12-09`

O arquivo `antes-da-limpeza.bundle` contém o histórico completo e as referências anteriores à limpeza, acompanhado de `referencias-antes.txt`. A pasta `visual` contém capturas do manual e dos shortcodes em 1440, 768 e 390 px e o resultado da conferência no navegador. O backup específico da 5.6.5 continua no diretório indicado em `BASE-PRODUCAO-5.6.5.md`.

Validações da consolidação:

- 519 verificações independentes em PHP 8.3 e 566 com a HTML API oficial atual.
- Regressões de configuração: seleção inicial, shortcode salvo sem registro atual, seleção individual, seleção completa, limpeza e envio dos valores ao salvar.
- Metadados preservados nos três modos de URL e script de pesquisa inserido somente em páginas com campo compatível ativo. Atributos ausentes são normalizados para texto, atendendo também ao parser HTML do PHP recente.
- Manual: sincronização, escape, idempotência, navegação e foco dos tópicos, leitura contínua e reflow nos três tamanhos.
- Busca no Chromium: índice consultado a partir de dois caracteres, reutilização do índice, recusa de resultados de outra origem, setas, Escape e Enter.
- Shortcodes no Chromium: interação por teclado, envio para uma API simulada, motivo de impedimento abaixo do rótulo e ausência de transbordamento.

Os ensaios de interface utilizaram fixtures e CSS real. Não constituem homologação autenticada em produção. A instalação e o conteúdo editorial do portal não receberam as alterações da futura 6.0.


## Preparação seguinte

A solicitação seguinte acrescentou exportação autônoma, diagnóstico e páginas públicas de erro no layout disponível do tema. O pacote 6.0.0 foi preparado na branch de trabalho, com manuais e apresentação sincronizados. A instalação e a base estável permanecem preservadas. O escopo recebido também contém a instrução de não publicar release; a publicação depende do esclarecimento dessa instrução. Consulte `VALIDATION-6.0.0.md` para o escopo e os resultados.
