# Convenção dos menus Gamb no WordPress

- Menus de primeiro nível dos produtos Gamb usam identificador estável com prefixo `gamb-` (ou legado `gamb_`), como `gamb-wp-static-guard`, `gamb-wp-migrator` e `gamb-wp-acf-plus`.
- Quando o Static Guard está instalado, sua classe Ecosystem_Menu reúne automaticamente esses identificadores no fim do menu lateral, em ordem alfabética, com faixa Ecossistema Gamb. Mantém permissões, submenus e a ordem relativa dos demais.
- Novos plugins devem reutilizar a mesma convenção. Se forem distribuídos isoladamente, podem implementar a mesma regra e o mesmo identificador de separador, de modo idempotente; não criar menu pai adicional e não mudar plugins de terceiros.
- O agrupamento é visual, não altera permissões ou funcionalidades. A instalação do Static Guard não atualiza outros plugins.

- Para novos controles na barra administrativa superior, padronizar padding horizontal em 1rem (`padding: 0 1rem`), sem eliminar os estados de foco, contraste e responsividade.
