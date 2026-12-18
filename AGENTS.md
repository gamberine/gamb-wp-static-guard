# Fluxo de trabalho do plugin

Ao concluir cada tarefa que alterar o Gamb WP Static Guard, execute as validações pertinentes e registre as alterações da tarefa em um commit Git.

Inclua somente os arquivos relacionados à tarefa, preservando alterações locais de outros trabalhos.

O manual público tem uma única fonte versionada: `assets/docs/manual.html`. Ao alterar funções, campos, menus, estados ou fluxos do plugin, atualize os tópicos correspondentes nessa mesma tarefa, confira a versão/data de referência e valide navegação e leitura responsiva. O pacote e a exportação devem usar essa fonte; não mantenha cópias editoriais independentes na publicação.

Para toda release, registre em `CHANGELOG.md` as alterações concluídas e alinhe as versões do plugin. Execute `python3 scripts/sync-release-docs.py`, revise as seções de uso afetadas no manual e commite os dois HTMLs gerados no mesmo PR. A apresentação e o manual recebem automaticamente o mesmo resumo de novidades; não edite à mão os blocos marcados.

## Dependências e release

Siga a [política de dependências e release](docs/DEPENDENCY-POLICY.md): sem novas dependências por padrão; exceções exigem dupla verificação e aprovação explícita de Weslley. Release não autoriza instalação no GAEPE.
