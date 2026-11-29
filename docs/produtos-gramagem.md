# Produtos por gramagem — piloto 3.4.35

Esta versão implementa o layout aprovado como um recurso opcional por **produto agrupado**. A família é a capa visível. Cada tamanho aponta para um produto simples real, com SKU e ID nativos. A quantidade do carrinho é uma embalagem, não gramas. O catálogo anterior não é migrado, ocultado nem reprecificado automaticamente.

## Preparar o ambiente de teste

1. Instale a versão em uma cópia/homologação do WordPress com WooCommerce. Uma página separada dentro da instalação de produção ainda compartilha o carrinho, produtos, pedidos e integrações de produção. Ela não é um sandbox. No ambiente de homologação, use pagamentos de teste e desligue os envios externos reais.
2. Crie ou confira os produtos simples que serão comprados. Cada um deve estar publicado, ter o SKU exato, preço, disponibilidade e peso físico corretos. Visibilidade **Oculto** no catálogo mantém o produto comprável. Não reutilize o mesmo SKU em uma nova variação: ele já pertence ao produto existente.
3. Crie um novo **Produto agrupado**, chamado Produto 1 (ou seu nome final). Preencha foto, galeria, descrição curta e descrição completa normalmente. Em Inventário, o SKU desse agrupado é o prefixo, por exemplo `2104`. Esse SKU também precisa ser único.
4. Em Dados do produto, abra **Gramagem · ML**. Ative a seleção. Deixe **Usar na página nativa** desmarcado para começar pelo shortcode.
5. Defina o preço por grama comprada (mesmo critério de impostos dos preços nativos) e o brinde por embalagem. O padrão é zero de brinde. O brinde é somado à quantidade entregue, não ao preço. Configure o peso físico entregue/embalagem nos produtos filhos para que o frete nativo continue correto.
6. Preencha o mapa. Os exemplos abaixo são de identificação, não de preços atuais da loja:

```text
4=006
10=12
```

Com prefixo `2104`, isso resolve os produtos existentes `2104006` e `210412`. O sufixo é literal: zeros e comprimentos não são padronizados. Se preferir ignorar o prefixo numa linha, escreva o SKU completo com `@`:

```text
4=@2104006
10=@210412
```

7. O preço nativo de cada filho deve ser igual a gramas comprados × preço por grama. Exemplo fictício de R$ 12/g: 4 g = R$ 48; 10 g = R$ 120. A gravação recusa divergência e preserva a configuração anterior. Ela não muda os preços dos produtos silenciosamente. Promoções antigas com preço diferente exigem revisão consciente antes de habilitar esse piloto.
8. Salve o agrupado. Os filhos válidos são vinculados automaticamente. Cada filho só pode pertencer a uma família deste seletor, para manter a auditoria inequívoca. Para criar Produto 2, repita com seu prefixo, mapa, preço e brinde próprios.

## Shortcode da página completa

Crie uma página em branco no ambiente de teste e coloque, trocando 123 pelo ID do agrupado:

```text
[checkout_ml_gramagem produto="123"]
```

O shortcode entrega cabeçalho com logo/nome e link para home, título do produto, imagem com selo de gramas entregues, galeria, descrição curta, roldana, digitação, preço, brinde, botão com o SVG fornecido e descrição completa recolhível. A página/tema pode continuar fornecendo cabeçalhos externos: escolha um template em branco/canvas no Elementor quando quiser só esse conteúdo.

Para somente o bloco de compra:

```text
[checkout_ml_gramagem produto="123" layout="seletor"]
```

Para usar o seletor na página nativa do agrupado, marque **Usar na página nativa**. A substituição usa o hook nativo do formulário agrupado; títulos e galerias do tema continuam. Um template Elementor que não passa pelo hook nativo deve usar o shortcode no lugar do widget de compra. Não mantenha dois formulários concorrentes no mesmo produto.

## Regras da primeira versão

- Começa sem quantidade escolhida. Adicionar orienta a escolher primeiro.
- Roldana por toque, rolagem, arraste com mouse e setas do teclado. Encaixe de 2 em 2 entre 4 e 30 g. Blur leve nos vizinhos durante a movimentação; respeita redução de movimento.
- Digitar aceita outros números pares a partir de 4. **Acima de 30 funciona quando há linha correspondente no mapa**, sem teto comercial fixo. Valores sem produto real são sinalizados como indisponíveis e não são adicionados. Nenhum visitante cria SKU/produto no banco.
- A referência de 10 g + 2 g mostra 12 g no selo; o total usa 10 g comprados e o preço nativo validado pelo servidor. Não aceita preço, SKU ou ID de filho fornecido pelo navegador.
- Preço/estoque/SKU/associação são conferidos novamente ao adicionar, inclusive quando o HTML veio do cache. Mudança incompatível bloqueia a nova inclusão e pede revisão da loja.
- Adicionar a mesma seleção novamente não multiplica unidades. Outra gramagem da família pede **Trocar gramagem** ou **Manter atual**. Só remove a seleção anterior depois que Woo aceita o novo filho. Os demais produtos são preservados.
- A inclusão usa a sessão Woo, validações nativas, fragments e evento `added_to_cart`, permitindo que o minicarrinho existente reaja. Não cria um novo carrinho paralelo. O link Ver meu carrinho serve como alternativa, inclusive em falha de rede.
- Recuperação continua guardando/restaurando IDs nativos, sem adicionar identidade extra à linha do carrinho. Cupons, total do pedido e pagamento não recebem um SKU visual falso. Plugins externos com personalizações/add-ons ainda precisam ser validados no ambiente real.
- Checkout registra no item gramas comprados, brinde e entregues por embalagem, família e snapshot do SKU. Não reescreve pedidos anteriores. Integrações existentes continuam recebendo o SKU nativo do produto real.
- AJAX exige POST, nonce, origem da própria loja e sessão; limita chamadas, bloqueia simultaneidade do próprio módulo e recusa uma sessão que já ficou desatualizada em outra aba. Campos de configuração exigem nonce e permissão de editar o produto.
- Debug existente recebe `GRAMMAGE_ADDED` com ID técnico e gramas; não registra contato, CPF, token ou dados de pagamento.
- CSS fica escopado ao componente e define contraste explicitamente para prevalecer sobre estilos globais do tema/Elementor. Versão do plugin invalida o cache dos assets.

## Testar antes de promover

Teste 4 g, 10 g, personalizado mapeado, não mapeado, ímpar, indisponível e preço alterado. Deslize a régua no celular e confira o encaixe e blur discreto. Adicione duas vezes e depois troque a gramagem mantendo outro produto no carrinho. Confira o SKU/ID real, quantity 1, total, peso/frete, cupom, recuperação, emissão/retorno Pix e PackPanel no pedido de teste.

Os testes locais do módulo e do HTML PHP executam com adaptadores isolados; não equivalem a um WordPress/MySQL/Elementor instalado. Conferência visual em Edge móvel/desktop e cores globais conflitantes foi feita. Safari/iPhone, PWA instalado e integrações externas precisam de validação em homologação.

Rollback: desmarque Ativar seleção por gramagem e remova o shortcode/página de teste. A página agrupada volta ao formulário nativo; os produtos e pedidos anteriores permanecem. Para desfazer a microcorreção de cópia de rota, reverta o commit da versão conforme o fluxo Git.

## PackPanel: cópia do último destino

O botão do topo copia somente rua, número, bairro, cidade e estado, em campo estruturado. CEP e complemento continuam visíveis para consulta e nos dados completos de entrega, mas não entram nesse atalho de cópia. Nome e WhatsApp continuam com cópias próprias.
