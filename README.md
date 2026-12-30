# Gestão de Compras (`buyinfo`) para GLPI

Plugin nativo para GLPI 10/11 que substitui o uso de campos adicionais externos (plugin **Fields**) na gestão das informações de compras dos chamados, trazendo o preenchimento diretamente para a lista de chamados de compras e mantendo uma aba sincronizada no próprio chamado.

> 📖 **Manual do Usuário Final:** consulte o guia passo a passo ilustrado em [docs/MANUAL_USUARIO.md](docs/MANUAL_USUARIO.md).

## Principais recursos

- **Armazenamento 100% nativo** em tabelas próprias (`glpi_plugin_buyinfo_purchases`, `glpi_plugin_buyinfo_purchases_suppliers` e `glpi_plugin_buyinfo_options`), sem depender do plugin Fields.
- **Preenchimento direto na lista de chamados**: ao clicar em qualquer chamado no painel **Gestão de Compras**, um drawer lateral abre o formulário completo (com busca nos campos de seleção, suporte a múltiplos fornecedores e botões **Salvar**, **Salvar e finalizar** e **Reabrir para edição**).
- **Aba sincronizada no Chamado (`Ticket`)**: exibe automaticamente a aba **Informações da Compra** em chamados das categorias configuradas (ou que já tenham registro salvo), gravando na mesma base de dados.
- **Cálculo automático de economia**: diferença entre Valor inicial e Valor negociado (em R$ e %) exibida em tempo real no formulário e consolidada nos KPIs do painel.
- **Reaproveitamento de cadastros nativos do GLPI**: Fornecedor(es) (`glpi_suppliers`, com seleção múltipla) e Local de uso (`glpi_locations`), com campo auxiliar opcional quando houver exceções.
- **Regras de negócio e ISO 9001**: campo **Aprovado por** padronizado (`Diretoria`, `Superintendente`, `Compras`) e as 3 perguntas de avaliação do fornecedor padronizadas (`Atende`, `Atende parcialmente`, `Não atende`), com filtro dedicado no painel.
- **Listas configuráveis no plugin**: gerenciamento de opções (criar, renomear, ordenar, desativar/ativar) para todas as listas do processo.
- **Migração assistida do plugin Fields**: diagnóstico, simulação (*dry-run*) e importação idempotente dos registros antigos do bloco `Informações da compra`.
- **Exportação XLSX nativa**: gera planilha Excel (`.xlsx`) formatada com cabeçalho estilizado, painel congelado, auto-filtro e valores monetários numéricos reais, preservando os filtros aplicados.
- **Integração com Unimed Hub**: aparece automaticamente em **Aplicações Unimed** quando `unimedhub` estiver ativo (ou em **Ferramentas** caso contrário), podendo coexistir com o plugin `compras` durante a transição.

## Requisitos

- GLPI 10.0+ ou 11.x;
- PHP 8.2 ou superior.

## Instalação

> **Importante:** no GLPI, a pasta dentro de `plugins/` **precisa se chamar exatamente `buyinfo`** (`plugins/buyinfo`), acompanhando a chave `<key>buyinfo</key>` de `buyinfo.xml` e as funções `plugin_*_buyinfo()` em `setup.php`.

```bash
git clone https://github.com/Douglasha/buy-info.git buyinfo
```

1. Copie (ou clone) a pasta **`buyinfo`** para o diretório `plugins/` do GLPI (`plugins/buyinfo`).
2. Acesse o GLPI como **Super-Admin** e vá em **Configurar > Plugins**.
3. Instale e ative **Gestão de Compras**.
4. Revise as permissões na aba **Gestão de Compras** em **Administração > Perfis**:
   - **Visualizar e exportar**: acessa o painel, consulta os detalhes em modo leitura e exporta CSV.
   - **Preencher e editar**: cria e atualiza dados de compra no drawer do painel e na aba do chamado.
   - **Configurar**: gerencia categorias monitoradas, listas configuráveis e executa a migração do plugin Fields.
5. Acesse **Aplicações Unimed > Gestão de Compras** (quando `unimedhub` estiver ativo) ou **Ferramentas > Gestão de Compras**.

## Migração de dados do plugin Fields

Para importar o histórico já cadastrado anteriormente no bloco **Informações da compra** do plugin Fields:

1. Acesse **Gestão de Compras > Configurações > Migração do Fields**.
2. Confira o diagnóstico automático (total encontrado no Fields vs. pendentes no BuyInfo).
3. Clique em **Simular migração (Dry-run)** para validar quantos registros serão importados e quais novas opções serão criadas nas listas.
4. Clique em **Executar migração agora** para concluir a importação.

A rotina é **idempotente**: por padrão, chamados já preenchidos no `buyinfo` são preservados.

## Licença

GPLv3+
