# Manual de Utilização — Gestão de Compras (`buyinfo`)

Este manual orienta o dia a dia da equipe no uso do módulo **Gestão de Compras** no GLPI: consulta de chamados, preenchimento de dados das aquisições, seleção de fornecedores, avaliação de fornecedores (ISO 9001), finalização/reabertura de lançamentos e exportação de planilhas Excel (`.xlsx`).

---

## Sumário

1. [Como acessar](#1-como-acessar)
2. [Visão geral do Painel](#2-visão-geral-do-painel)
3. [Filtros e Busca rápida](#3-filtros-e-busca-rápida)
4. [Como preencher ou editar os dados de uma compra](#4-como-preencher-ou-editar-os-dados-de-uma-compra)
   - [Pesquisa nos campos de seleção](#pesquisa-nos-campos-de-seleção)
   - [Seção 1 — Dados da compra (e múltiplos fornecedores)](#seção-1--dados-da-compra-e-múltiplos-fornecedores)
   - [Seção 2 — Datas e valores (cálculo automático de economia)](#seção-2--datas-e-valores-cálculo-automático-de-economia)
   - [Seção 3 — Aprovação, fiscal e entrega](#seção-3--aprovação-fiscal-e-entrega)
   - [Seção 4 — Avaliação do fornecedor (ISO 9001) e observações](#seção-4--avaliação-do-fornecedor-iso-9001-e-observações)
5. [Salvar, Finalizar e Reabrir lançamentos](#5-salvar-finalizar-e-reabrir-lançamentos)
6. [Preenchimento pela aba dentro do próprio Chamado](#6-preenchimento-pela-aba-dentro-do-próprio-chamado)
7. [Exportar planilha Excel (XLSX)](#7-exportar-planilha-excel-xlsx)
8. [Dúvidas frequentes (FAQ)](#8-dúvidas-frequentes-faq)

---

## 1. Como acessar

1. Faça login normalmente no **GLPI**.
2. No menu lateral esquerdo, acesse:
   - **Aplicações Unimed > Gestão de Compras** *(quando o Unimed Hub estiver ativo)*; ou
   - **Ferramentas > Gestão de Compras**.

> **Permissões de acesso:**
> - Usuários com permissão de **Preencher e editar** podem lançar, alterar, finalizar e reabrir compras.
> - Usuários com permissão somente de **Visualizar e exportar** podem consultar todos os dados, abrir os detalhes em modo somente leitura e exportar a planilha XLSX.

---

## 2. Visão geral do Painel

Ao abrir a **Gestão de Compras**, o painel já carrega automaticamente os chamados da **competência (mês) atual**, organizados em quatro blocos: **Filtros**, **Indicadores (KPIs)**, **Tabela de solicitações** e o botão **Exportar XLSX** no canto superior direito.

![Painel principal do módulo Gestão de Compras](images/01-painel-principal.png)

### Indicadores no topo (KPIs)

Os cartões refletem em tempo real os chamados exibidos conforme os filtros aplicados:

| Indicador | O que representa |
| :--- | :--- |
| **Solicitações** | Quantidade total de chamados de compras no período/filtro selecionado. |
| **Pendentes** | Quantidade de chamados que ainda não possuem nenhum dado de compra lançado. |
| **Valor inicial** | Soma dos valores iniciais (orçamento antes da negociação) dos chamados listados. |
| **Valor negociado** | Soma dos valores fechados após negociação. |
| **Economia obtida** | Diferença acumulada (`Valor inicial - Valor negociado`) das compras que possuem ambos os valores informados. |
| **Aprovadas** | Quantidade de solicitações que possuem **Data da aprovação** preenchida. |

### Situação do preenchimento (coluna **Dados**)

Cada chamado na tabela exibe um selo que facilita identificar em que ponto está o lançamento:

| Selo | Significado | Botão de ação |
| :--- | :--- | :--- |
| **Pendente** | Nenhum dado da compra foi preenchido ainda. | `+ Preencher` |
| **Em andamento** | Parte dos dados já foi lançada, mas o processo ainda segue em atualização. | `Editar` |
| **Completo** | Os dados principais (Item, Fornecedor, Data da compra, Valor negociado e Entrega/Resultado) já estão preenchidos. | `Editar` |
| **Finalizado** | Lançamento concluído e travado pelo comprador para evitar alterações acidentais. | `Finalizado` |

> **Dica de navegação:** você pode clicar tanto no botão da coluna **Ação** quanto em **qualquer lugar da linha** para abrir o formulário lateral daquele chamado. Para abrir o chamado completo no GLPI (histórico, anexos, acompanhamentos), clique diretamente no número **`#ID`** na primeira coluna.

---

## 3. Filtros e Busca rápida

Os filtros permitem combinar múltiplos critérios ao mesmo tempo. Após escolher as opções desejadas, clique em **Aplicar**. Para voltar ao filtro inicial do mês atual, clique em **Limpar**.

| Filtro | Como usar |
| :--- | :--- |
| **Competência** | Filtra chamados abertos em um mês/ano específico (ex.: `novembro de 2026`). Ao preencher datas específicas de abertura ou aprovação, a competência é limpa automaticamente. |
| **Abertura inicial / final** | Filtra pelo período exato em que o chamado foi aberto no GLPI. |
| **Aprovação inicial / final** | Filtra pelo período em que a compra foi aprovada (campo *Data da aprovação*). |
| **Avaliação fornecedor** | Filtra chamados pela avaliação consolidada do fornecedor (ISO 9001): **Atende**, **Atende parcialmente**, **Não atende** ou **Sem avaliação**. |
| **Preenchimento** | Filtra pela situação do lançamento: **Pendente**, **Em andamento**, **Completo** ou **Finalizado**. |
| **Unidade de destino** | Filtra pela unidade informada pelo solicitante na abertura do formulário (Unimed, Hospital, NAS Passos, NAS Piumhi, Laboratório, Fisioterapia). |
| **Local de uso** | Filtra pela localização cadastrada no GLPI (possui campo de pesquisa interna para localizar rapidamente o setor). |
| **Fornecedor** | Pesquisa por qualquer trecho do nome do fornecedor (funciona mesmo quando a compra possui mais de um fornecedor vinculado). |
| **Busca rápida** | Filtro instantâneo **na tela**, sem recarregar a página: digite o número do chamado, parte do título, item, unidade ou fornecedor e a tabela é filtrada enquanto você digita. |

---

## 4. Como preencher ou editar os dados de uma compra

Ao selecionar um chamado na tabela, um **painel lateral (drawer)** desliza à direita mantendo a lista e os filtros preservados ao fundo.

No topo do painel lateral aparece um **cartão de resumo do chamado** com:
- Título da solicitação;
- Solicitante;
- Data e hora de abertura;
- Unidade de destino (quando informada na abertura);
- Botão **Abrir chamado**, que abre o ticket completo em uma nova aba do navegador caso precise consultar anexos, cotações ou mensagens do solicitante.

![Formulário lateral — Dados da compra e Datas e valores](images/02-drawer-dados-valores.png)

### Pesquisa nos campos de seleção

**Todos os campos de seleção** possuem busca integrada:
1. Clique no campo desejado para abrir a lista.
2. Digite qualquer parte do nome (não é necessário usar acentos nem maiúsculas).
3. Clique na opção desejada (ou use as setas `↑` / `↓` e `Enter`).
4. Para limpar um campo preenchido, clique no ícone **`×`** à direita do campo.

---

### Seção 1 — Dados da compra (e múltiplos fornecedores)

- **Item**: descrição objetiva do produto ou serviço adquirido (ex.: *02 un Fita Rotuladora 12mm*).
- **Tipo**: classificação da aquisição (ex.: *Produto*, *Serviço*, *Serviço de Manutenção*, *Equipamento / TI*).
- **Local de uso**: selecione a localização na estrutura do GLPI usando o campo de pesquisa.
  - Caso o local ainda não exista no cadastro do GLPI, clique em **Outro local** (no canto direito do rótulo) para informar um texto livre.
- **Fornecedor(es)** *(permite escolher mais de um)*:
  1. Clique no campo **Fornecedor(es)**.
  2. Digite parte do nome do primeiro fornecedor e clique na caixinha de seleção ao lado do nome.
  3. Continue pesquisando e marcando quantos fornecedores forem necessários para o mesmo processo de compra.
  4. Clique em **Concluir** (ou fora da lista). Os fornecedores escolhidos aparecerão em **etiquetas (tags)** dentro do campo; para remover algum, clique no **`×`** da própria etiqueta.
  - Caso algum fornecedor ainda não esteja cadastrado no GLPI, clique em **Não cadastrado** para informá-lo como texto complementar.
- **Forma de pagamento**: selecione o meio de pagamento (*PIX*, *Boleto*, *Cartão Corporativo*, *Transferência Bancária*, *Faturado*, etc.).
- **Condição / detalhes do pagamento**: complemento livre para detalhar prazo ou parcelamento (ex.: *Pix à vista*, *Boleto 30 dias*, *3x sem juros*).

---

### Seção 2 — Datas e valores (cálculo automático de economia)

- **Data da compra**: data em que a compra foi efetivada.
- **Valor inicial (R$)**: valor orçado inicialmente antes da negociação (aceita formato brasileiro com vírgula, ex.: `1.751,91` ou `1751,91`).
- **Valor negociado (R$)**: valor final fechado após negociação.
- **Economia obtida**: calculada **automaticamente** conforme você digita (`Valor inicial - Valor negociado`), exibindo o valor em reais e o percentual de desconto.
  - Em **verde** quando há economia (`>= R$ 0,00`);
  - Em **vermelho** caso o valor final seja superior ao valor inicial;
  - Em **`—`** enquanto um dos dois valores ainda estiver em branco (evitando distorções no indicador de economia).

---

### Seção 3 — Aprovação, fiscal e entrega

![Formulário lateral — Aprovação, fiscal, entrega e Avaliação ISO 9001](images/03-drawer-aprovacao-iso9001.png)

- **Aprovado**: indica a situação de aprovação (*Sim*, *Não*, *Em análise*, *Pendente*).
- **Data da aprovação**: data em que a alçada aprovou a solicitação *(este campo contabiliza o chamado no indicador **Aprovadas** do painel e é usado nos filtros de data de aprovação)*.
- **Aprovado por**: selecione a alçada responsável conforme a regra de negócio do setor:
  - **Diretoria**
  - **Superintendente**
  - **Compras**
- **Nota fiscal**: situação da nota fiscal (*Emitida*, *Recebida*, *Pendente*, *Não se aplica*).
- **Nº Nota Fiscal**: número da nota fiscal (opcional; preservado como texto na planilha para manter zeros à esquerda).
- **Envio financeiro**: indica se o documento/processo já foi encaminhado ao setor financeiro (*Sim*, *Não*, *Pendente*).
- **Entregue**: indica a situação da entrega (*Sim*, *Parcial*, *Não*, *Em trânsito*).

---

### Seção 4 — Avaliação do fornecedor (ISO 9001) e observações

Para atender ao monitoramento da **ISO 9001**, as três perguntas de avaliação possuem respostas padronizadas que mantêm compatibilidade direta com os cálculos da planilha da qualidade:

- **Aquisição / recebimento**
- **Custo-benefício**
- **Resultado final**

Opções disponíveis nas três perguntas:
- **`Atende`**
- **`Atende parcialmente`**
- **`Não atende`**

#### Como funciona a consolidação automática no painel e no filtro
Na tabela principal (coluna **Avaliação**) e no filtro **Avaliação fornecedor**, o sistema consolida automaticamente as respostas preenchidas:
- **Não atende** *(selo vermelho)*: quando pelo menos uma das 3 perguntas recebeu *Não atende*.
- **Atende parcialmente** *(selo amarelo)*: quando há pelo menos um *Atende parcialmente* e nenhum *Não atende*.
- **Atende** *(selo verde)*: quando todas as perguntas respondidas receberam *Atende*.
- **`—` (Sem avaliação)**: quando nenhuma das 3 perguntas foi respondida ainda.

> **Dica:** ao passar o mouse sobre o selo na coluna **Avaliação** da tabela, o sistema exibe o detalhamento das 3 respostas sem precisar abrir o chamado.

- **Observações internas**: espaço livre para anotações relevantes sobre cotações, justificativas de negociação, prazos ou ocorrências na entrega.

---

## 5. Salvar, Finalizar e Reabrir lançamentos

No rodapé do formulário (tanto no painel lateral quanto na aba do chamado), você conta com controle flexível sobre o andamento de cada compra:

### 1. **Salvar** *(botão principal)*
- Grava os dados preenchidos até o momento e mantém o lançamento aberto para futuras atualizações.
- Atualiza imediatamente a linha na tabela e os indicadores do topo sem recarregar a página.
- Ideal quando a compra ainda aguarda aprovação, emissão de nota fiscal, entrega ou avaliação.

### 2. **Salvar e finalizar** *(botão verde com cadeado)*
- **Pode ser usado mesmo sem preencher todos os campos** (útil para compras simplificadas, solicitações encerradas sem nota fiscal ou processos que não passam por todas as etapas).
- Salva os dados informados, solicita confirmação e marca o chamado como **`Finalizado`**.
- Após finalizado, todos os campos ficam **bloqueados contra alterações acidentais**, exibindo a data, hora e o usuário responsável pela finalização.

### 3. **Reabrir para edição** *(botão amarelo)*
- Aparece automaticamente no rodapé sempre que você abrir um lançamento **`Finalizado`**.
- Caso identifique qualquer informação lançada incorretamente ou precise complementar um campo (como a Nota Fiscal ou a Avaliação ISO 9001), basta clicar em **Reabrir para edição**.
- Os campos são destravados imediatamente na própria tela para correção. Após ajustar, você pode clicar em **Salvar** ou novamente em **Salvar e finalizar**.

---

## 6. Preenchimento pela aba dentro do próprio Chamado

Além do painel **Gestão de Compras**, todo chamado da categoria de Compras exibe automaticamente a aba **Informações da Compra** dentro da própria tela do Ticket no GLPI.

- Os campos, listas, cálculo automático de economia e botões (**Salvar**, **Salvar e finalizar**, **Reabrir para edição**) são exatamente os mesmos do painel lateral.
- Tudo o que for salvo na aba do chamado aparece instantaneamente no painel **Gestão de Compras** (e vice-versa), pois ambos utilizam a mesma base de dados.

---

## 7. Exportar planilha Excel (XLSX)

1. Aplique no painel os filtros desejados (por exemplo: competência do mês, período de aprovação, unidade de destino, fornecedor ou avaliação do fornecedor).
2. Clique em **Exportar XLSX** no canto superior direito.
3. O download de uma planilha nativa do Excel (`gestao-compras-AAAA-MM-DD-HHmmss.xlsx`) iniciará imediatamente.

### O que a planilha exportada oferece
- **Respeita exatamente os filtros ativos** na tela (apenas os registros filtrados são exportados).
- **Formatação pronta para uso**: cabeçalho estilizado, primeira linha congelada ao rolar, auto-filtro habilitado em todas as colunas e largura ajustada automaticamente.
- **Valores monetários numéricos reais (`R$`)**: as colunas *Valor inicial*, *Valor negociado* e *Economia* vão como número (não texto), permitindo usar fórmulas como `=SOMA(...)` diretamente no Excel.
- **Colunas da ISO 9001 preservadas**: as colunas *Avaliação aquisição/recebimento*, *Custo-benefício* e *Resultado final* levam exatamente os textos `Atende`, `Atende parcialmente` ou `Não atende`, prontos para as fórmulas de monitoramento da qualidade.
- **Múltiplos fornecedores e Nº da NF**: todos os fornecedores vinculados aparecem na coluna *Fornecedor(es)* e o *Nº Nota Fiscal* preserva zeros à esquerda e caracteres sem desconfigurar.

---

## 8. Dúvidas frequentes (FAQ)

**1. Por que a "Economia obtida" aparece como `—` mesmo eu tendo preenchido o Valor inicial?**  
A economia só é calculada quando **ambos** os campos (*Valor inicial* e *Valor negociado*) estão preenchidos. Isso evita que uma compra ainda em cotação (sem valor negociado) seja contabilizada erroneamente como 100% de desconto nos indicadores.

**2. Qual a diferença entre "Unidade de destino" e "Local de uso"?**  
- **Unidade de destino** é preenchida automaticamente a partir do formulário de abertura do chamado pelo solicitante (mostrando inclusive as quantidades quando a entrega é dividida entre mais de uma unidade).  
- **Local de uso** é o setor/localização do GLPI gerenciado pela equipe de Compras no preenchimento da compra.

**3. Como faço para adicionar mais de um fornecedor no mesmo chamado?**  
Abra o campo **Fornecedor(es)**, pesquise e marque a caixa de seleção do primeiro fornecedor, depois pesquise e marque os demais fornecedores desejados e clique em **Concluir**.

**4. Finalizei um lançamento sem querer ou digitei um valor errado. Como corrigir?**  
Clique no chamado (botão **Finalizado**) para abrir o painel lateral e clique em **Reabrir para edição**. Os campos serão liberados na hora para ajuste.

**5. Preciso de uma nova opção em uma lista (ex.: novo Tipo de compra ou Forma de pagamento). Como incluir?**  
Usuários com permissão de **Configurar** podem gerenciar todas as listas em **Gestão de Compras > Configurações > Listas configuráveis** (adicionar novas opções, renomear, reordenar ou desativar opções antigas sem afetar o histórico).
