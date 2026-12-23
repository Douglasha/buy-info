# Changelog

Todas as mudanças relevantes do plugin **Gestão de Compras (`buyinfo`)** serão documentadas neste arquivo.

O formato segue o padrão [Keep a Changelog](https://keepachangelog.com/pt-BR/1.1.0/) e o versionamento segue [Semantic Versioning](https://semver.org/lang/pt-BR/).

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
