# Changelog

Todas as mudanças relevantes do plugin **Gestão de Compras (`buyinfo`)** serão documentadas neste arquivo.

O formato segue o padrão [Keep a Changelog](https://keepachangelog.com/pt-BR/1.1.0/) e o versionamento segue [Semantic Versioning](https://semver.org/lang/pt-BR/).

## [1.2.2] - 2026-12-30

### Corrigido
- Aprimorada a detecção de **Fornecedor** em `FieldsMigrator::resolveSupplier()` para inspecionar dinamicamente colunas `*_id` / `*forneced*` / `*supplier*` da tabela do Fields (excluindo `plugin_fields_containers_id` para evitar falsos vínculos) e gravar tanto em `suppliers_id` quanto na tabela relacional `glpi_plugin_buyinfo_purchases_suppliers`.
- Aprimorada a detecção de **Local de uso** em `FieldsMigrator::resolveLocation()` para priorizar a localização estruturada (`glpi_locations` do Fields ou do próprio chamado) e preservar o detalhamento textual antigo (`setordeusofield`) no campo **Observações**.

## [1.2.1] - 2026-12-30

### Corrigido
- Substituída a dependência do Select2 (que não é carregado por padrão em páginas customizadas do GLPI 11) por um componente nativo de combobox pesquisável (`public/js/searchable-select.js`), garantindo busca instantânea em todos os campos de seleção do drawer, da aba do chamado e dos filtros.
- Corrigida a exibição e seleção múltipla do campo **Fornecedor(es)**: agora funciona como campo pesquisável compacto com checkboxes no dropdown e tags removíveis, sem estourar o layout.
- Expandidos os campos **Local de uso** e **Fornecedor(es)** para largura total (`col-12`) no formulário para melhor leitura de nomes extensos, e adicionado cache-busting (`?v=1.2.1`) nos assets CSS/JS.

## [1.2.0] - 2026-12-30

### Adicionado
- **Múltiplos fornecedores por compra**: nova tabela relacional `glpi_plugin_buyinfo_purchases_suppliers` (criada e populada automaticamente via backfill), seleção múltipla com tags no drawer e na aba do chamado, e exibição/filtragem consolidada.
- **Exportação nativa em XLSX** (`XlsxExporter`): substitui o CSV por planilha Excel `.xlsx` real com cabeçalho estilizado, congelamento da linha de títulos, auto-filtro, larguras automáticas e valores monetários numéricos (`R$`).
- **Pesquisa em todos os campos de seleção**: Select2 com campo de busca ativo em todos os selects do drawer lateral, aba do chamado e filtros principais do painel.
- **Filtro Avaliação do fornecedor** substituindo "Status chamado" no painel (`Atende`, `Atende parcialmente`, `Não atende`, `Sem avaliação`) e coluna **Avaliação** na tabela com detalhe das 3 respostas ISO 9001 no tooltip.
- Lista configurável dedicada **Aprovado por** com opções de regra de negócio: `Diretoria`, `Superintendente` e `Compras` (desvinculada dos usuários nativos do GLPI).

### Alterado
- Padronização das 3 perguntas de avaliação do fornecedor para conformidade **ISO 9001**: `Atende`, `Atende parcialmente` e `Não atende`, com sincronização automática das opções existentes em `OptionRepository::syncStandardLists()`.
- Atualizada a migração do plugin Fields (`FieldsMigrator`) para mapear `Aprovado por` na nova lista `aprovado_por` e sincronizar a tabela relacional de fornecedores.

## [1.1.0] - 2026-12-23

### Adicionado
- Botão **Salvar e finalizar** no drawer lateral e na aba do chamado, permitindo concluir um lançamento mesmo sem preencher todos os campos e bloqueando os campos contra edições acidentais.
- Botão **Reabrir para edição** para destravar lançamentos finalizados caso alguma informação precise ser corrigida (com atualização instantânea do formulário no drawer).
- Colunas `is_finalized`, `finalized_at` e `users_id_finalized` em `glpi_plugin_buyinfo_purchases`, aplicadas automaticamente via `Purchase::ensureSchema()` e `hook.php`.
- Opção **Finalizado** no filtro **Preenchimento** do painel e indicador visual na coluna de ações/dados.

### Melhorado
- Painel e tela de Configurações expandidos para largura total (`container-fluid`), aproveitando melhor toda a área horizontal da tela e reduzindo a rolagem horizontal da tabela.
- Filtros e cartões de KPIs compactados em duas linhas e ajuste responsivo de altura da tabela ativado a partir de `700px` de altura de viewport.

## [1.0.2] - 2026-12-23

### Corrigido
- Removido filtro fixo `is_deleted = 0` em consultas à tabela `glpi_locations` (que não possui a coluna `is_deleted` no GLPI), substituindo por verificação dinâmica via `$DB->fieldExists()` em `PurchaseService`, `Dashboard` e `FieldsMigrator`.

## [1.0.1] - 2026-12-23

### Corrigido
- Adicionada declaração explícita `global $DB;` nos entrypoints `ajax/purchase.php`, `front/config.php` e `front/purchase.form.php` para compatibilidade com o `LegacyFileLoadController` do GLPI 11.
- Substituído `Toolbox::logError()` por `error_log()` nos blocos de captura de erro, evitando falhas secundárias no GLPI 11 e exibindo detalhe do erro para Super-Admin nas chamadas AJAX.
- Corrigida a leitura de mensagens de erro JSON no drawer lateral (`public/js/dashboard.js`) quando o GLPI retorna `{ "error": true, "message": "..." }`.
- Adicionada proteção extra no diagnóstico de tabelas/colunas do plugin Fields em `FieldsMigrator::diagnose()`.

## [1.0.0] - 2026-12-23

### Adicionado
- Estrutura completa do plugin independente `buyinfo` (**Gestão de Compras**) para GLPI 10/11 e PHP 8.2+.
- Tabelas nativas `glpi_plugin_buyinfo_purchases` (1:1 com `glpi_tickets`) e `glpi_plugin_buyinfo_options` (listas configuráveis com opções iniciais).
- Painel principal com KPIs, filtros (competência, datas de abertura/aprovação, status, preenchimento, unidade de destino, local, fornecedor e busca rápida) e **drawer lateral** para lançamento e edição direta dos dados da compra.
- Aba sincronizada **Informações da Compra** no próprio chamado (`Ticket`) compartilhando o mesmo formulário e cálculo automático de economia.
- Tela de **Configurações** com seleção de categorias monitoradas, CRUD de listas configuráveis e rotina de **Migração do plugin Fields** (com diagnóstico e modo *dry-run*).
- Controle de permissões granulares por perfil (**Visualizar e exportar**, **Preencher e editar** e **Configurar**) e integração automática com `unimedhub`.
- Exportação CSV compatível com Excel preservando os filtros aplicados.
