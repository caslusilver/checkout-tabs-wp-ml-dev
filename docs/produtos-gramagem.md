# Produtos por gramagem — cadastro simplificado 3.4.43

Guia de primeira configuração e teste com produtos fictícios. O módulo é genérico para produtos vendidos por peso. Não altera a instalação do site: os passos abaixo são feitos pelo operador na sua loja de testes.

## Camada 1 — Criar a família

1. Atualize o plugin de testes pelo Git Updater para 3.4.43.
2. Crie ou edite um **Produto agrupado**. Ele é a capa que aparece na vitrine. Preencha nome, foto, galeria, descrição curta e descrição completa.
3. Em **Inventário → SKU**, escreva o prefixo desejado. Exemplos fictícios podem usar `DEMO-`. O prefixo não deve ser um SKU já usado por outro produto.
4. Abra **Dados do produto → Gramagem · ML** e marque **Ativar seleção por gramagem**.
5. Em **Como preparar os tamanhos**, escolha **Criar tamanhos automaticamente**. A antiga caixa `4=006` deixa de ser necessária.

## Camada 2 — Preencher as regras

| Campo | Primeiro teste sem campanha | Campanha opcional |
| --- | --- | --- |
| Preço por grama comprada | 10 (exemplo fictício) | 10 (exemplo fictício) |
| Preço fixo do tamanho mínimo | Vazio para seguir o preço por grama | Opcional, por produto |
| Brinde por embalagem | 0 | 2 |
| Pedido mínimo | 4 | 4 |
| O mínimo considera | O que o cliente recebe (compra + brinde) | O que o cliente recebe (compra + brinde) |
| Dígitos do sufixo | 4 | 4 |
| Quantidade no SKU | O que o cliente recebe (compra + brinde) | O que o cliente recebe (compra + brinde) |
| Outras gramagens compradas | Deixe vazio para começar | Opcional: 34, 40, 50 |
| Peso da embalagem | 0, ou seu peso real em gramas inteiros | Mesmo critério |
| Liberar compra dos tamanhos | Marcado | Marcado |

Sem brinde, 4 g comprados = 4 g entregues. Com prefixo fictício `DEMO-`, o SKU será `DEMO-0004`, e o preço do exemplo será 40.

### Preço de entrada diferente — 3.4.41

Em **Dados do produto → Gramagem · ML → Preço fixo do tamanho mínimo**, informe por exemplo `110,00` ou `110.00`, sem separador de milhar. Com mínimo de 4 g, sem brinde e preço por grama de 27, o menor tamanho passa a 110 e 6 g permanecem 162. Esse campo é configurado separadamente em cada família. Aplica-se ao tamanho mínimo calculado pelas regras de comprado/entregue, não aos maiores nem como taxa fixa de todo pedido.

Clique **Atualizar** no produto. No modo automático, o preço nativo do filho mínimo é atualizado e os IDs/SKUs são preservados. A prévia, a página, o carrinho e o checkout usam essa mesma regra, respeitando os impostos nativos do WooCommerce. O multiplicador cobra por unidade: 6 unidades de 4 g a 110 totalizam 660 e 24 g sem brinde. Limpar o campo e salvar restaura 4 × 27 = 108. Valores inválidos bloqueiam o salvamento e preservam a configuração anterior.

No modo de associação a produtos existentes, o plugin não muda o preço do produto escolhido: ajuste o preço desse filho no WooCommerce para corresponder ao valor configurado e salve novamente a família. Assim a apresentação nunca promete um preço diferente do que o Woo cobra. O mínimo com brinde pode corresponder a menos gramas comprados; confira a primeira linha da prévia antes de salvar.

Com brinde de 2 g e mínimo de 4 g **entregues**, o primeiro tamanho passa a 2 g comprados + 2 g de brinde = 4 g entregues; preço do exemplo 20 e SKU `DEMO-0004`. O título do filho fica no formato Compre 2 g e leve 4 g.

Se preferir começar em 4 g **comprados** mesmo com brinde, selecione Somente gramas comprados em O mínimo considera. A primeira seleção será 4 + 2 = 6 g entregues, SKU `DEMO-0006` e preço do exemplo 40. O campo Quantidade no SKU também pode usar somente o comprado, mas o padrão novo considera o entregue.

Quatro dígitos significa completar com zeros à esquerda: 0004, 0006, 0010. Não são três zeros fixos. Quantidades maiores que a máscara não são truncadas. Se um SKU já pertencer a outro cadastro, o salvamento bloqueia antes da geração: não adota nem sobrescreve o produto antigo. Escolha outro prefixo ou outra largura do sufixo e confira a prévia.

## Camada 3 — Conferir a prévia e salvar

A prévia separa **Comprado / Brinde / Entregue / SKU novo / Preço**. Ela faz somente cálculos no navegador; nenhum produto é criado ao digitar ou deslizar.

Ao clicar em Atualizar/Publicar no produto, o servidor valida permissões e todas as colisões. Então prepara produtos simples reais, publicados e ocultos do catálogo, vinculados a essa família. Cada um tem seu SKU, preço nativo, imagem da família, disponibilidade e peso de frete (entregue + embalagem, convertido para a unidade Woo).

Salvar novamente reutiliza os mesmos IDs/SKUs pertencentes ao módulo. Alterar preço, foto, brinde ou disponibilidade sincroniza apenas os filhos gerados pelo próprio módulo. Não muda SKUs, preços ou títulos dos outros produtos antigos. Não reescreve pedidos anteriores. A lista de filhos vinculados ao agrupado passa a ser a da configuração atual; os registros anteriores não são apagados. Em falha de escrita durante a preparação, novas criações são enviadas à lixeira e atualizações desta preparação são revertidas.

As sugestões da roldana até 30 g são preparadas automaticamente. Outras quantidades são informadas por números em Outras gramagens compradas antes de salvar. Não há teto comercial fixo para a quantidade, mas cada tamanho precisa estar preparado: visitantes nunca criam produtos. Há limite técnico de 100 entradas adicionais por configuração para evitar preparações administrativas excessivas.

## Camada 4 — Página completa para testar

Crie uma página em branco/canvas no seu ambiente de testes. Troque 123 pelo **ID do agrupado**, que aparece no endereço de edição ou no shortcode mostrado na própria aba:

```text
[checkout_ml_gramagem produto="123"]
```

O número é o ID do WordPress; não é o SKU/prefixo. Este shortcode entrega Voltar à loja, título, foto com selo da quantidade entregue, galeria, descrição curta, roldana por toque/mouse/teclado, digitação, preço, brinde, botão com o SVG fornecido, retorno do carrinho e descrição completa. O cabeçalho extra com logo/Compra segura foi removido em 3.4.38.

O mínimo configurado já começa selecionado e com preço calculado, normalmente 4 g. Isso não adiciona ao carrinho automaticamente. Se o mínimo estiver indisponível, o aviso e o bloqueio permanecem; o cliente pode escolher outro tamanho disponível. Campanhas respeitam o mínimo comprado calculado conforme a regra de brinde, sem forçar 4 g para todos os produtos.

Desde 3.4.42, a roldana mostra sugestões até **12 g** (4, 6, 8, 10, 12 no mínimo usual). **Digitar quantidade** continua aceitando tamanhos maiores que estejam preparados, e o multiplicador permanece de 1 a 6. Não apaga os filhos acima de 12 g nem muda preço/SKU/estoque. Se o administrador definir mínimo acima de 12 g, esse mínimo ainda aparece e é respeitado.

Antes de **Adicionar ao carrinho** ou **Comprar agora**, o diálogo pergunta **Você selecionou a quantidade certa?**, informa o total entregue e discrimina unidades/gramas por unidade/brinde. Exemplo: 10 g + 2 g de brinde, quantidade 6 → **72 g**. **Corrigir quantidade**, Escape ou tocar fora fecham sem escrever no carrinho; **Sim, continuar** mantém o destino escolhido e só então usa o endpoint existente. Trocar uma gramagem já no carrinho conserva sua confirmação própria de substituição.

Para somente o bloco de compra:

```text
[checkout_ml_gramagem produto="123" layout="seletor"]
```

Não mantenha dois formulários de compra concorrentes no mesmo lugar. O template em branco/canvas evita repetir o cabeçalho do tema quando quiser testar só o layout completo.

## Camada 5 — Vitrine/home e página nativa

A família é um produto WooCommerce normal. Você pode selecioná-la no widget Produtos do Elementor ou no catálogo da home. Os filhos gerados ficam ocultos da vitrine. Imagem e título vêm do agrupado; preços vêm dos filhos nativos.

Para ensaiar numa página de vitrine separada, sem editar a home, use o shortcode nativo do WooCommerce:

```text
[products ids="123" columns="1"]
```

O card nativo abre a página nativa do agrupado. Marque **Usar na página nativa** em Gramagem · ML para que essa página use a roldana no lugar do formulário agrupado padrão. O restante da página continua sob o template do tema/Elementor.

Na 3.4.39, o card dos loops WooCommerce dessas famílias recebe apresentação compacta, título e preço nativo; na 3.4.40, o botão passa a Escolher quantidade (g). O shortcode `[products]` continua igual. A melhoria é restrita aos agrupados com Gramagem · ML ativa e aos templates que executam os hooks nativos de produto; construtores que substituem todo o loop precisam de validação específica. Outros produtos mantêm a apresentação anterior.

Na 3.4.41, listas formadas só por essas famílias organizam os cards lado a lado no desktop, com até 340 px por card, mesmo usando `columns="1"`. Quando falta espaço, mudam de linha. Mobile mantém o comportamento anterior; listas mistas preservam o layout do Woo. O título completo no desktop fica na largura da foto e quebra entre palavras, assim como os títulos dos cards.

O shortcode de página completa é independente desse card. Se quiser o layout completo também na página nativa, use o shortcode completo no template Single Product do Elementor, substituindo os widgets duplicados de título/galeria/compra. Em contexto de produto, `[checkout_ml_gramagem]` pode omitir o ID e usar o produto atual. Não é necessário substituir a home nem o tema para o primeiro teste.

### Elementor — ativar somente para as famílias escolhidas

Uma página de teste com ID fixo não muda os links da vitrine. Os links continuam levando ao endereço nativo do produto. Há dois caminhos:

1. **Manter o template atual:** no agrupado, marque Usar na página nativa. O widget Adicionar ao carrinho precisa executar o hook nativo do agrupado. A roldana substitui somente esse formulário; título, imagens e demais widgets continuam do Elementor.
2. **Usar o layout completo aprovado:** em Templates → Theme Builder → Single Product, prepare um template específico com widget Shortcode e `[checkout_ml_gramagem]`, sem ID fixo. Ajuste as condições de exibição para incluir somente as famílias de gramagem (produtos específicos ou categoria dedicada) e evite sobreposição com o template global. Não repita nesse template os widgets de título, foto e compra já fornecidos pelo shortcode. Selecione uma família habilitada na prévia do Elementor.

O plugin não alterou templates, condições nem a instalação do site. Não aplique o shortcode completo a todos os produtos sem condições: produtos sem Gramagem · ML ativa não usam esse módulo. Referências oficiais: [Single Product](https://elementor.com/help/woocommerce-single-product-builder/) e [condições de exibição](https://elementor.com/help/conditions/).

### Prévia do template no Elementor — 3.4.43

No modelo de produto, use `[checkout_ml_gramagem]` sem ID fixo. Nas configurações de prévia do Elementor, escolha o produto desejado e aplique a prévia. Na edição, é exibido o produto selecionado para visualizar o modelo; nas páginas públicas, o mesmo template usa o produto acessado.

O relato que originou 3.4.43 ocorre **somente na prévia do Elementor**: o segundo produto funciona pelo ID e a página pública já funciona. O shortcode antes consultava apenas `get_queried_object_id()`, que pode identificar o template durante a edição. Agora, exclusivamente na prévia/editor com permissão de editar o template, lê `get_preview_as_query_args()` do documento atual/autosave para respeitar o produto selecionado. Se a consulta já foi trocada e não há ID explícito de prévia, usa o post/produto Woo daquele contexto. Não muda a query ou os globais, não lê ID bruto da URL e não escolhe o primeiro produto habilitado como substituto.

Um `produto="ID"` continua tendo prioridade para páginas de teste. Produto comum/desativado/rascunho sem permissão continua indisponível; não é trocado por outro. Páginas públicas permanecem com o comportamento anterior, sem depender das configurações de prévia. Teste alternar entre as duas famílias nas configurações de prévia e abrir as respectivas páginas públicas. Se não houver um produto de prévia escolhido, selecione um antes de avaliar o template. A correção local foi testada com adaptadores do contrato do Elementor Pro 3.31.2 consultado no computador; a instalação/editor reais precisam de reteste do operador. Rollback à3.4.42, sem migração.

No resumo final da compra, **Qtd** continua sendo o número de unidades do SKU; **Gr** é a quantidade total entregue daquela linha, incluindo brinde. Exemplo: 10 g comprados + 2 g de brinde, Qtd 2 → Gr: 24 g. Sem brinde, Qtd 1 de 4 g → Gr: 4 g. Outros produtos não recebem um valor de gramas inventado. Em telas estreitas a linha pode quebrar para preservar leitura e o toque em Remover.

## Camada 6 — Carrinho, checkout e integração

1. Na página de teste, escolha a gramagem por unidade e confira comprado, brinde e preço. Ao lado do preço, escolha **Quantidade de 1 a 6**. O preço total vem do WooCommerce e o selo/descrição mostram as gramas totais. Mudar a seleção não escreve no carrinho.
2. Clique em **Adicionar ao carrinho** para permanecer na página e abrir o minicarrinho como antes, ou **Comprar agora** para incluir a seleção e ir ao checkout configurado da loja. Não conclui pedido nem pagamento automaticamente.
3. Entra o produto simples real com **quantity igual às unidades escolhidas**: por exemplo 30 g × 6 → quantity 6 do SKU de 30 g, 180 g comprados, mais eventual brinde por unidade. Não cria SKU de 180 g. Repetir o clique define a quantidade escolhida sem somar; outra gramagem pede confirmação. Outros produtos são preservados.
4. Avance pelo checkout já existente: dados/login, endereço, entrega, cupom, pagamento e conferência. Essa melhoria não troca os fluxos de autenticação, frete, cupom ou pagamento.
5. Num pedido fictício, confira ID/SKU real do filho, preço/total, quantity de unidades, peso/frete e metadados do item: gramas comprados, brinde, entregues e snapshot do SKU. Os metadados de gramas existentes continuam por unidade; Qtd e Gr do resumo indicam unidades e total entregue da linha. O consumidor da automação deve interpretar quantity nativo, como nos produtos comuns.
6. Se simular pagamento, use seu provedor/fluxo de testes. O agente não realizou pedidos, pagamentos, atualizações ou alterações na instalação do site.

Não considere o sufixo como preço: o preço sempre usa gramas comprados × preço por grama; o campo Quantidade no SKU escolhe o que será codificado. O peso físico sempre considera entregue + embalagem. Cupons/frete/totais continuam nativos.

O endpoint limita a seleção explícita a 1–6 e valida estoque/regras no servidor. O modo automático gera filhos que permitem múltiplas unidades; os filhos gerados antigos recebem compatibilidade em tempo de execução, sem exigir alteração remota pelo agente. Produtos associados manualmente conservam sua regra nativa de venda individual: se houver, somente 1 unidade fica disponível. Se a quantidade maior ficar indisponível após trocar gramagem, escolha uma quantidade menor; a interface não reduz unidades silenciosamente. Payload antigo sem campo quantity preserva uma quantidade que já exista no carrinho.

## Alternativa — Associar produtos existentes visualmente

Escolha **Como preparar os tamanhos → Usar produtos que já existem**. Para cada linha, informe a quantidade comprada e pesquise o produto por nome, ID ou SKU. Use Adicionar gramagem/Remover linha para ajustar a lista. O módulo lê o SKU do produto selecionado; não exige escrever ou completar zeros.

Linhas sem produto selecionado são ignoradas. O produto precisa ser simples e publicado, ter SKU único e preço compatível com o preço por grama configurado. A disponibilidade é a do próprio produto. Esse modo não gera nem reprecifica os produtos escolhidos. Configurações da versão anterior são carregadas nesta tabela visual e continuam usando os mesmos IDs.

## Validação e limites

### Se aparecer indisponível e o produto não entrar no carrinho

Preço e SKU corretos não significam que o produto está disponível em estoque. A opção **Liberar compra dos tamanhos**, quando desmarcada e salva, grava os produtos gerados como fora de estoque. A prévia mostra os cálculos mesmo nesse estado; ela não é uma confirmação de compra liberada.

Na 3.4.37, as marcações têm fundo azul/certinho branco e texto de estado. Foi corrigido um conflito com o CSS de formulários do WordPress, que usa certinho branco sobre fundo colorido: a regra anterior do módulo forçava fundo branco também no checkbox marcado e ocultava o indicador.

Para disponibilizar um teste que foi salvo sem estoque:

1. Marque Ativar seleção por gramagem e confirme o texto Ativado.
2. No modo automático, marque Liberar compra dos tamanhos e confirme Compra liberada ao salvar.
3. Clique Atualizar no produto. A marcação na tela ainda não altera estoque sem esse salvamento.
4. Confira Estado salvo no produto: ele deve mostrar tamanhos disponíveis para compra. Expanda Conferir situação de cada tamanho se algum continuar bloqueado; o motivo distingue falta de estoque, preço divergente, produto não preparado ou seletor desativado.
5. Recarregue a página do shortcode e teste adicionar. O carrinho continua validando o estoque/preço no servidor. Usar na página nativa é opcional e não é necessário para comprar pelo shortcode.

Não marque disponibilidade automaticamente para esconder o erro: o controle precisa refletir a decisão do operador. O código não altera estoque remoto por conta própria.

PHP/JS/diff e testes isolados do módulo verificam geração, máscaras, mínimos/brinde, ambos os critérios de SKU, conflitos antes de escrever, permissões/nonce, bloqueio de preparação concorrente, repetição sem duplicar, rollback parcial, associação visual e identidade nativa do carrinho. Edge renderiza o painel/template PHP real com adaptadores Woo, testa controles e contraste no desktop/celular, mais regressão da roldana/carrinho. A pesquisa visual foi exercitada com jQuery, SelectWoo e wc-enhanced-select oficiais da referência Woo 11.3.1, com resposta fictícia local, incluindo seleção do ID.

Esses testes não substituem uma instalação WordPress/MySQL/Elementor com endpoint de busca real, Safari/iOS ou PWA instalado. Não foram executados checkout, gateway ou n8n reais. Esses aceites são a próxima etapa do teste do operador.

Rollback: desative o seletor e remova o shortcode de teste. Os produtos gerados continuam ocultos, e pedidos históricos permanecem. Desativar não apaga filhos; para organização posterior, gerencie o catálogo pelo WooCommerce. O histórico do piloto manual está preservado no Git e no blueprint.

## PackPanel — atalho do último destino

Permanece a correção anterior: o botão do topo copia rua, número, bairro, cidade e estado, sem CEP/complemento; os detalhes completos continuam visíveis. Nenhum código de rotas foi alterado nesta versão.

## Home: a partir de e preço anterior — 3.4.57

Em **Dados do produto → Gramagem ML**, **Preço atual do mínimo (cobrado)** define a cobrança do tamanho mínimo no modo automático; vazio mantém gramas × preço por grama. **Preço anterior do mínimo (riscado)** é opcional, só para exibição na Home/listagem. Exemplo: atual `110,00`, anterior `147,00` → **A partir de ~~R$ 147,00~~ R$ 110,00**. Use uma referência real do mesmo tamanho. O anterior não altera o carrinho, descontos ou SKU; vazio, igual ou menor que o atual oculta o riscado.

A Home usa o menor preço disponível entre os tamanhos válidos e não mostra mais o máximo da faixa. Se o tamanho mínimo estiver indisponível, o menor disponível é mostrado sem reutilizar a referência anterior de outro tamanho. O shortcode nativo `[products ids="6976"]` e múltiplos IDs continuam funcionando. Produtos comuns e conteúdo da página individual preservam sua exibição nativa; o seletor personalizado continua com preço dinâmico.
