# Blueprint V0 — Duas famílias, gramagem e SKU preservado

Captura: 29/11/2026. Projeto: Operação sem Atrito — Checkout e Expedição 2026. Vincular ao Roadmap V2 como prioridade relevante de simplificação do catálogo/conversão, preservando a triagem P0 de riscos existentes.

**Estado: diagnóstico e prévia para aprovação.** Nenhuma alteração de comportamento, produto, preço, estoque, SKU, automação ou instalação da loja foi aplicada. Plugin permanece 3.4.34. Este documento não é uma release nem garantia de compatibilidade já testada no site.

## 1. Problema e intenção preservada

O usuário vende produtos em diversos anúncios com quantidades fixas, embora queira apresentar somente as famílias necessárias. A multiplicidade torna diferenças pouco claras, aumenta esforço de decisão e perguntas ao atendimento. Quer duas bases visíveis, inicialmente Produto 1 e Produto 2, e gramagem escolhida dentro de cada página. Nome, espécie, foto e descrição serão definidos no site. O contexto esclarecido é juba-de-leão desidratada em pacotes; as imagens de extrato de 30 ml são somente referência visual da estrutura atual.

O maior receio é quebrar a automação que interpreta o SKU. Por isso pediu estudar um pedido processado e os contratos reais, em vez de apenas mudar aparência ou inventar um campo substituto. Reaproveitar recursos WooCommerce, galeria e checkout existentes, com módulo opt-in por produto e configuração junto a Dados do produto. Não substituir pagamentos, login, webhook, CRM, obrigado ou rastreio sem necessidade demonstrada.

## 2. Decisões do usuário e exemplo comercial

| Item | Regra/estado |
| --- | --- |
| Identidade da prévia | Produto 1 e Produto 2; nomes finais ficam a cargo do operador |
| Preço | Preço fixo por grama, confirmado na entrevista |
| Quantidade | Somente gramagem escolhida; sem segundo multiplicador de pacotes |
| Mínimo e passo | A partir de 4 g; avançar de 2 em 2, inteiros pares |
| Sugestões | 4, 6, 8, ... 30 g |
| Acima de 30 g | Usuário quer digitação personalizada e nenhum teto comercial arbitrário; disponibilidade e limites técnicos precisam ser respeitados |
| Seleção inicial | Nenhuma; não confundir zero com uma quantidade comprável |
| Disponibilidade | Hoje apenas disponível/indisponível, sem contagem quantitativa |
| Promoção existente | Compre X e leve mais 2 g no exemplo informado |
| Exemplo SKU | 4 g comprados → 6 g entregues → `2104006`; 10 g → 12 g entregues → `210412` |

Há três medidas distintas: gramas comprados, gramas de brinde e gramas entregues. Proposta coerente com o preço fixo informado: preço da linha = gramas comprados × preço por grama; entrega = comprados + brinde. Brinde não é cobrado. A prévia usa R$ 12/g e R$ 10/g somente como valores fictícios para explorar a interação, não como preço consultado na loja.

Não deduzir a estrutura completa do SKU pelos exemplos. Os zeros e comprimentos diferem e devem ser preservados exatamente como recebidos. Não converter SKU em número nem padronizar silenciosamente. A relação entre o prefixo, a gramagem entregue e os dígitos ainda precisa ser conferida no consumidor da automação. O exemplo não confirma que toda gramagem, ambos os produtos e toda campanha terão brinde de 2 g.

## 3. Experiência proposta

A vitrine mostra duas famílias com foto e título reconhecíveis. A faixa de preço corresponde às sugestões de 4–30 g; indicar esse intervalo e que há outras quantidades, sem apresentar 30 g como máximo absoluto. Alternativa aceitável: A partir de R$ X, evitando falso teto.

Ao abrir, preservar título, foto principal, galeria e descrição do Woo/Elementor; reorganizar o componente de compra. Não reutilizar as fotos do extrato como se fossem pacotes desidratados. A prévia usa ilustração neutra de embalagem, sem alegações de efeito/benefício, sem avaliações ou contadores inventados.

O seletor será uma régua/roldana horizontal com encaixe de 2 em 2, marca central laranja e opção Digitar com teclado numérico. O valor visual grande e o preço acompanham a escolha. Sem seleção, Adicionar mostra orientação junto ao seletor, sem inserir item nem cobrar zero. Ímpares, negativos, frações, texto e valores menores que 4 são recusados com mensagem clara; não arredondar a compra sem consentimento.

Com brinde, o usuário vê por exemplo 10 g + 2 g de brinde, total a pagar calculado sobre 10 g e selo de 12 g no pacote sobre a foto, no canto superior esquerdo. Sem brinde, selecionado e entregue coincidem. A imagem original permanece intacta; o selo é sobreposição de interface.

Digitar permite explorar acima de 30 g; a prévia mostra 34 g comprados, 36 g entregues se brinde 2, com preço linear. Isso é simulação, não prova de que há SKU/produto real correspondente. Produto indisponível não permite adicionar. O botão conserva nome intuitivo e abre o carrinho já existente na futura integração, sem landing/carrinho novo concorrente.

Sem campo separado 1/2/3 pacotes. **Proposta a validar na implementação:** se a família já estiver no carrinho, oferecer ajuste/substituição explícita da gramagem e não somar pacotes escondidos. Preservar os demais itens do carrinho. Definir se brinde é por embalagem, linha ou pedido antes de tratar repetições e combinação de produtos.

## 4. Evidência do código e da referência

Base local consultada: checkout-tabs-wp-ml-dev em develop, versão 3.4.34, merge `88c67bf29b7d59db2914ac9283165f98f819026d`. Arquivos locais do usuário não rastreados de motoboy foram preservados.

| Origem | O que foi observado | Consequência |
| --- | --- | --- |
| `packing-panel-woo-dev/inc/core/class-utils.php:112` | prepare_order_items_payload lê product_id, variation_id, quantity, total e `$item->get_product()->get_sku()` | O SKU precisa existir no produto real do item; metadado visual não basta |
| `packing-panel-woo-dev/inc/integrations/class-webhook-client.php:302` | Normalização preserva product_id/variation_id/quantity/total/sku | Não renomear campos do contrato existente |
| `inc/frontend/cart-api.php:61` | Carrinho expõe IDs, chave exata, quantidade e totais nativos | Reaproveitar o produto correto; não interpretar quantity como gramas sem revisão de todos os consumidores |
| `inc/recovery/class-recovery.php:347` | Contexto de carrinho guarda ID da variação/opções e recusa identidade extra desconhecida como restorable | Dados personalizados de carrinho exigiriam adaptar restauração; produto simples existente evita essa regressão |
| `inc/recovery/class-recovery-offers.php:297` | Resolve/restaura produtos simples ou variações específicas; evita duplicar quantidade por identidade | Manter compatibilidade com recuperação por link, cupons e variações |
| Referência `own-gateway-clone/includes/gateway/class-pix-clone.php:151` | Invoice usa ID, quantidade, subtotal/total de linha e total do pedido; campo price lê preço atual do produto | Preservar quantidade e totais; auditoria de replay deve conferir preço atual versus valor histórico do pedido |
| Três exports n8n da pasta INTEGRAÇÃO INTER | Encontradas referências a items/order_id; a busca não localizou o parser SKU nesses arquivos | Não afirmar que o consumidor da regra de SKU já foi auditado; exports podem não ser a versão instalada |

WooCommerce 11.3.1 foi baixado do pacote oficial, versão conferida no cabeçalho. Cópia completa de código disponível em `C:/Users/Dell/.codex/visualizations/2026/11/16/01a1e5cd-82e8-7220-8261-12709f4d4886/referencias-gramagem/woocommerce-11.3.1/woocommerce/`. SHA256 do ZIP: `1502600c738840f7f9ebfa2f11e1aaff087221a5fc5a2006c51be2d874ae2a09`.

É **referência de código**, não uma instalação WordPress/WooCommerce executando com banco nem atualização da loja. A versão instalada no site e overrides do tema/Elementor ainda não foram confirmados.

Referências nativas lidas: templates/content-single-product.php; templates/single-product/product-image.php; templates/single-product/product-thumbnails.php; templates/single-product/price.php; templates/single-product/add-to-cart/simple.php, grouped.php e variable.php; includes/wc-template-hooks.php; includes/class-wc-product-grouped.php; includes/abstracts/abstract-wc-product.php (get_sku/set_sku e unicidade); includes/class-wc-cart.php (generate_cart_id/add_to_cart); includes/class-wc-order-item-product.php:get_product.

Os hooks nativos separam imagem/galeria, título, preço, descrição e adicionar ao carrinho. Isso permite substituir só a área de compra por shortcode proposto `[checkout_ml_gramagem]` em contexto de produto, ou hook opt-in. O shortcode é **proposto e ainda não existe**. Elementor pode substituir esses hooks; identificar o template Single Product e widget Add to Cart efetivamente utilizados antes de decidir o ponto exato de inserção. Purchase Summary, já copiado em ARQUIVOS DO WC, é da página de obrigado e não é o formulário de produto.

## 5. Arquitetura candidata e alternativas

**Candidata de menor impacto: duas famílias visíveis, usando produto agrupado WooCommerce e filhos compráveis reais.** A família organiza a vitrine. Cada gramagem/promoção resolve um produto simples já cadastrado, preservando SKU e ID. O item do carrinho/pedido é esse produto filho com quantity 1, e não o agrupador nem uma unidade fictícia de 2 g multiplicada. A seleção é única, embora o formulário padrão de agrupados liste vários filhos; o módulo muda a seleção visual, não o significado da quantidade nativa.

Exemplo, sem inventar IDs: Produto 1 → 10 g comprados + 2 g → localizar produto existente do SKU `210412` → adicionar esse ID com quantity 1 → subtotal calculado/validado no servidor → checkout, invoice e PackPanel continuam usando o item real. Exibir só duas famílias não significa apagar todos os registros internos.

Filhos continuam publicados/compráveis, com visibilidade de catálogo adequada; ocultar do catálogo não é tornar privado. Não apagar produtos antigos, trocar seus SKUs nem redirecionar URLs em massa nesta fase. Preservar histórico e preparar migração de SEO/canonical/URLs separadamente. SKUs nativos são únicos: não criar variação com o mesmo SKU de um simples existente.

Alternativa: dois produtos variáveis, com variações nativas por gramagem. É natural para um catálogo novo, mas muda product_id/variation_id, exige migrar mapeamentos e enfrenta a unicidade dos SKUs existentes. Não é automaticamente errado; é menos conservador antes da auditoria dos consumidores. Não converter antigos simples em variações silenciosamente.

Alternativa de preço/metadado dinâmico em dois produtos simples: mantém só dois IDs, mas get_sku continuaria retornando um único SKU por produto. Exigiria adaptar e testar todos os consumidores (Woo REST/webhook, PackPanel, gateway, n8n, etiquetas e relatórios), além de identidade/restauração do carrinho. Não recomendar como atalho de aparência.

**Gramagem personalizada:** nenhuma destas soluções nativas cria uma infinidade de SKUs automaticamente. Primeiro confirmar o algoritmo com a automação. Depois decidir resolver/criar um filho real para cada gramagem efetivamente aceita, com unicidade e bloqueio, ou exigir mapeamento administrativo prévio. Cotação/rolagem não devem criar registros; não permitir criação pública irrestrita. Sem regra validada, gramagem sem produto correspondente fica bloqueada na integração real, embora possa ser explorada na prévia. Não publicar uma promessa de ilimitado antes de completar esse contrato.

## 6. Configuração proposta e validação no servidor

Configuração opt-in junto a Dados do produto da família: ativar seletor, identificação/SKU nativo existente, preço por grama comprada, mínimo, passo, sugestões, promoção de brinde (ativação/regra/escopo) e disponibilidade disponível/indisponível. Mapeamento SKU → ID por gramagem comprada/entregue, sem renomear os campos usados pela automação. Unidade de peso física deve ser a entregue, com a embalagem se a regra de frete exigir; preço usa somente peso comprado.

O servidor recebe família e gramagem escolhida, ignora total/preço/SKU arbitrários enviados pelo cliente, verifica mínimo/paridade, associação ao produto real, disponibilidade e promoção vigente. Calcula preço com precisão monetária e regras de impostos Woo, depois permite validação nativa de carrinho/cupom/frete. O preço fixo por grama da nova família pode diferir dos preços antigos: exigir prévia das diferenças e aprovação antes de sincronizar preços dos filhos. Não alterar pedidos históricos.

Salvar configuração requer nonce e capacidade de editar o produto. Ação pública trabalha somente na sessão atual e em produtos permitidos, com proteção de origem/nonce ou prova de sessão, tamanho/rate limit e sem duplicar solicitações. Resolver novo SKU exige unicidade/bloqueio e política de criação delimitada. Logs só com IDs técnicos e motivos, sem contatos, tokens, order_key ou payload de pagamento.

Capturar no pedido as medidas compradas/brinde/entregues, preço da venda e identificação resolvida para auditoria, mantendo os campos existentes; não usar dados mutáveis do produto para reescrever venda antiga. Eventuais novos metadados de item são complementares, não substitutos do SKU nativo. Não introduzir metadados extras de carrinho sem adaptar o contrato de Recuperação.

## 7. Etapas, aceite e retorno

| Etapa | Entrega e limite |
| --- | --- |
| Agora | Blueprint, referências e simulação visual; aprovação do usuário ainda pendente |
| Contrato | Conferir catálogo/SKUs e um pedido concluído sanitizado, consumidor n8n/etiqueta, promoções, unidade física do frete e duplicação no carrinho |
| Piloto | Dois produtos-base em rascunho/homologação, filhos mapeados, feature flag por família, preço/quantidade validados; não ocultar catálogo antigo ainda |
| Integração | Carrinho nativo, cupons, oferta de recuperação, cobrança/QR Pix, confirmação, PackPanel e expedição com medidas/SKU certos |
| Corte | Após aceite, exibir famílias e ocultar filhos do catálogo preservando histórico; tratar SEO/URLs; rollback com flag desligada e visibilidade anterior restaurada |

Aceite mínimo: escolher 4/10 g retorna SKUs exatos `2104006`/`210412` dos exemplos; preço usa gramas comprados e pacote mostra brinde/total real. Quantidade nativa não é confundida com gramas. Não permite ímpar/menor que 4, manipular preço, outra família/SKU ou item indisponível. Repetição/double click e restauração de link não duplicam produto/brinde. Acima de 30 só funciona quando há correspondência válida. Valor de Pix usa total do pedido, nunca somente primeiro item. ERP/etiqueta/recovery recebem o item correto, e histórico anterior permanece legível.

A prévia foi separada da loja. QA executado em Edge isolado: seleção por clique e rolagem da régua, digitação, sem seleção, rejeição de 0/3/5/fração/texto, valores acima de 30, preço por grama comprada, brinde/peso entregue, dois SKUs recebidos, troca de produto, configuração local e disponibilidade. Layout 320/390/736/1024, screenshots reais inspecionadas; ajustado min-width das colunas para impedir recorte dos controles. Código da prévia não faz chamadas de compra/loja. Teclado, Safari/iOS e PWA reais ainda precisam de aceite. Isso não comprova integração Woo/WordPress/MySQL/Elementor/gateway instalada, que será validada só após implementação autorizada.

Pendências materiais: parser e prefixo exato/zeros do SKU; dois exemplos não bastam para gerar todos; identificação dos dois produtos-base; escopo do brinde por família/campanha/linha/pedido; repetição de Adicionar e eventual alteração do que já está no carrinho; formato real de peso/frete; template/widget efetivo; cópia corrente dos fluxos externos. A proposta foi salva sem resolver essas lacunas por suposição.

## 8. Fontes oficiais

- Versão estável consultada em 29/11/2026: https://developer.woocommerce.com/releases/ e https://developer.woocommerce.com/2026/11/19/woocommerce-11-3-1/
- Variações e seus SKUs/preços/estoque: https://woocommerce.com/document/variable-product/
- Tipos de produto, SKU e visibilidade de catálogo: https://woocommerce.com/document/managing-products/product-editor-settings/
- Pacote oficial: https://downloads.wordpress.org/plugin/woocommerce.11.3.1.zip

Proposta de layout interativo: `C:/Users/Dell/.codex/visualizations/2026/11/16/01a1e5cd-82e8-7220-8261-12709f4d4886/produtos-gramagem-previa.html`. Scripts e imagens de QA ficam no mesmo diretório de trabalho, fora do plugin distribuído.

## 9. Implementação piloto autorizada em 29/11/2026 — 3.4.35

Após aprovar a apresentação, o usuário autorizou a primeira versão: ativação por produto com prefixo de SKU, shortcode completo para testar em ambiente separado, roldana por dedo com blur sutil e SVG de adicionar ao carrinho fornecido. Pediu também que a cópia do endereço no topo da rota exclua CEP e complemento e que o CSS prevaleça sobre Elementor/tema.

Implementado pela candidata de menor impacto: agrupado nativo + filhos simples reais. A aba Gramagem · ML configura preço por grama, brinde por embalagem e mapa explícito gramas=sufixo. O prefixo vem do SKU nativo do agrupado; `@SKU` aceita referência completa. Os exemplos de padding desigual continuam literais. Configuração valida preços e não modifica preços/estoque/SKUs antigos. Só campos administrativos vinculam filhos; visitantes não criam produtos. Tamanhos personalizados acima de 30 são aceitos quando já mapeados, sem prometer geração infinita de SKUs.

O shortcode `[checkout_ml_gramagem produto="ID"]` renderiza a página completa; `layout="seletor"` renderiza só a compra. A opção Usar na página nativa troca somente o formulário nativo do agrupado; começa desmarcada para testar primeiro o shortcode. Guia reproduzível em `docs/produtos-gramagem.md`.

Repetir a seleção não incrementa unidades; trocar pede confirmação e mantém outros produtos. Endpoint valida nonce/origem/sessão/limites/estoque/preço, chama validação nativa e preserva identidade compatível com Recuperação. Cart fragments/evento padrão permitem ao minicarrinho existente reagir. Snapshot do SKU e das medidas é anexado ao novo item de pedido, sem alterar o contrato existente de SKU/ID/quantity. Não foram alterados gateway, n8n, produtos instalados ou configurações de produção.

PackPanel gera campo estruturado rua/número/bairro/cidade/estado para a cópia do último destino; CEP/complemento permanecem visíveis, fora do texto copiado.

Validação local: PHP/JS/diff, módulo com adaptadores isolados (erros, permissões, IDs/preços/SKUs, replay, troca e sessão concorrente), regressões de carrinho/Recuperação/campanhas/rotas, HTML PHP real renderizado no Edge em 320/390/736/1280, gesto de toque via navegador, mouse/teclado, customizado, falha de rede, colors globais conflitantes e redução de movimento. Screenshots desktop/mobile inspecionadas. Não equivale a teste integrado em WordPress/MySQL/Elementor/Safari/PWA real: aceite em homologação continua necessário antes de promover o catálogo.

## 10. Simplificação autorizada e esclarecimento de testes — 3.4.36

O usuário considerou a tabela de sufixos complexa e relatou erro de associação ao salvar um tamanho cujo produto não existia. Solicitou pesquisa visual de produto ou montagem automática com prefixo e sufixo preenchido com zeros, sem apagar/editar os SKUs antigos. Esclareceu que os nomes de referência e pedidos eram fictícios, em loja de testes, e que desenvolve o componente para produtos por peso, citando Hericium erinaceus. Esse é um esclarecimento do usuário; o trabalho subsequente não consultou nem modificou a instalação do site e usou fixtures genéricas locais.

Brinde é opcional e não é uma regra universal. O mínimo pode considerar comprado ou entregue: sem brinde, mínimo 4 g; com 2 g de brinde e mínimo entregue 4 g, a primeira compra é de 2 g e entrega 4 g. A quantidade representada no SKU também é configurável; padrão novo é a entregue. Não transformar exemplos de campanha em regra permanente do catálogo.

Implementação: modo automático com máscara de sufixo, prévia completa e preparação administrativa de filhos simples ocultos, preços/pesos/estoque nativos. Colisões externas bloqueiam antes de escrever; somente registros gerados pelo módulo são sincronizados. Visitantes não criam produtos; tamanhos adicionais são preparados por lista numérica no administrador. Modo existente com tabela visual de quantidade + busca Woo por nome/ID/SKU preserva os mapas antigos. O formulário textual permanece apenas como compatibilidade de importação, não como obrigação de interface.

Camadas e teste reproduzível atualizados em `docs/produtos-gramagem.md`: cadastro/regras, prévia e salvamento, página completa por shortcode, vitrine nativa Woo, página de produto e checkout existente. Interface e domínio validados com adaptadores locais; aceite em instalação WordPress/MySQL/SelectWoo/Elementor/Safari/PWA e integrações continua pendente. Nenhuma instalação, catálogo remoto, pedido ou pagamento foi alterado pelo agente.

## 11. Diagnóstico e correção da disponibilidade — 3.4.37

Usuário relatou marcação invisível, opções pouco explicativas e indisponibilidade que bloqueia o carrinho. As imagens mostram preço 27/g, brinde zero, mínimo 4 e sufixo de quatro dígitos: a regra aritmética está coerente. Consulta pública somente leitura do cadastro de teste confirmou a família vinculada a 14 filhos; amostra de três tamanhos (4/6/8 g) tem preço correspondente (108/162/216) e estoque falso. Não é ausência de produto nem falha de concatenação desses SKUs.

O CSS público de formulários do WordPress usado no ambiente confirma certinho branco sobre fundo colorido no estado marcado. O CSS do módulo forçava fundo branco a todos os inputs, inclusive checkbox marcado. Correção separa checkboxes, fixa estados visuais e foco com contraste e adiciona texto explícito de estado. A disponibilidade passa a Liberar compra dos tamanhos; desmarcar e salvar conserva o comportamento intencional de fora de estoque, sem liberação automática.

Nova seção somente leitura Estado salvo no produto conta tamanhos prontos e apresenta motivo por SKU. A prévia avisa quando o seletor está desativado ou a compra será bloqueada ao salvar. Frontend preserva o motivo fornecido pela validação, inclusive falta de estoque, sem relaxar as validações de carrinho/preço/identidade. As opções de recebido/pago ganham exemplos claros. O guia orienta marcar, salvar, conferir o diagnóstico persistido e recarregar a página de teste.

Os testes locais reproduzem salvar disponibilidade desmarcada, bloquear carrinho e depois liberar explicitamente e salvar com os mesmos IDs. Nenhum produto, estoque, carrinho ou configuração remota foi alterado pelo agente. O aceite na instalação após atualização/regravação pelo usuário permanece pendente.
## Ajuste do teste das 19h — 3.4.38

Pedido do operador em 29/11/2026: manter o design aprovado, remover o cabeçalho extra do shortcode e iniciar na gramagem mínima. O operador relata que a contagem no carrinho funcionou e verificou o SKU correto; isso é aceite parcial do operador, não auditoria do JSON da automação pelo agente.

Implementação: Voltar à loja/título/fotos preservados; mínimo configurado selecionado ao iniciar, sem incluir produto automaticamente e sem ignorar estoque/preço/SKU. Testes cobrem mínimo 4, campanha cujo mínimo comprado é 2 e mínimo sem estoque.

Análise do recorte após 19h BRT encontrou falha 503 no cálculo nativo de totais e flag de atualização presa, com passkey bem-sucedida. A correção e o procedimento de reteste estão em [Recuperação do cálculo de totais](checkout-recuperacao-totais.md). O SKU não foi remapeado e nenhum produto/pedido remoto foi alterado. Esta seção registra a evolução; as decisões e versões anteriores permanecem acima.

## Reteste fluido e apresentação — 3.4.39

Operador validou subjetivamente a fluidez da 3.4.38 e forneceu o novo export. Recorte às 19:43–19:44 confirma passkey, avanço do frete, cálculo cancelado seguido de recuperação e uma finalização nativa bem-sucedida, sem os timeouts anteriores. Há um único ORDER_CREATED observado; isso não substitui auditoria bancária ou comprova ausência de todos os erros possíveis. Detalhes estão no diagnóstico de totais vinculado acima.

Solicitou pequenas melhorias preservando a operação: card da vitrine mais alinhado ao layout aprovado e total de gramas na linha de quantidade/remover. Implementação reutiliza hooks, classes, preço e permalink do loop nativo Woo, com CSS isolado somente nos agrupados habilitados. Botão Escolher gramagem, imagem compacta, título e preço legíveis. Outros produtos não mudam. Resumo recebe grams_total do servidor, calculado pela correspondência exata família/filho/SKU, somando brinde e multiplicando unidades; também aparece na coluna desktop. Não deduz a quantidade pelo sufixo antigo nem pelo peso de frete.

A discussão de Elementor é direcionamento futuro, não autorização para editar o site: página de teste separada não muda destinos. O layout completo pode entrar num Single Product dedicado com shortcode sem ID fixo e condições só para famílias habilitadas; alternativa preserva o template atual e substitui apenas o formulário nativo com Usar na página nativa. Guia atualizado com ambas as opções e referências oficiais.

## Multiplicador e compra direta — decisão de 30/11/2026 | 3.4.40

Pedido novo autoriza ampliar a decisão inicial de uma unidade: manter a gramagem escolhida na roldana como tamanho por unidade e adicionar multiplicador de 1 a 6 junto do preço. Home recebe o texto Escolher quantidade (g). Referência fornecida mostra Comprar agora azul forte e Adicionar ao carrinho azul claro. Em resposta explícita à pergunta de comportamento, o operador escolheu enviar ao carrinho **somente ao clicar em um dos botões**; trocar o multiplicador apenas atualiza preço/gramas na tela.

Modelo aprovado: 30 g × 6 unidades = 180 g comprados; eventual brinde é multiplicado por unidade. O SKU continua sendo o filho de 30 g e o quantity Woo é 6, sem fabricar outro SKU. Totais de preço são formatados no servidor pelo helper Woo por quantidade, sem interpretar moedas no JavaScript. Quantidade no SKU mantém a regra existente por tamanho.

Comprar agora chama o mesmo endpoint de inclusão, persiste a sessão e navega para wc_get_checkout_url, validando mesma origem no cliente. Não dispara added_to_cart para evitar abrir a gaveta antes de navegar; não emite pedido/pagamento. Adicionar ao carrinho mantém o evento/fragments anterior e a página. Ambas as ações compartilham busy/validações; em conflito de tamanho, Trocar gramagem preserva a intenção do botão escolhido. Repetir a seleção define quantidade absoluta, sem incremento duplicado. Endpoint mantém nonce, origem, lock, comparação de sessão, rate limit, estoque e filtros nativos. Alterar quantidade já presente usa woocommerce_update_cart_validation e confere o resultado.

Filhos gerados novos/atualizados permitem múltiplas unidades; antigos gerados com venda individual recebem compatibilidade por filtro restrito à identidade família/filho/SKU. A restrição de produtos comuns e associados manualmente não é removida. O filtro também preserva carrinhos existentes se a apresentação do módulo for desativada. Nenhuma alteração de catálogo remoto foi feita pelo agente.

Compatibilidade: requisição antiga sem quantity conserva unidades já existentes. Metadados de gramas do item do pedido continuam por unidade; quantity, preço/total, peso e Gr do resumo acompanham o multiplicador. O consumidor externo deve respeitar quantity nativo. Configuração do Elementor e shortcodes não mudam nesta versão; nenhuma condição/template do site foi editada.

## Cards desktop, títulos e preço de entrada — 30/11/2026 | 3.4.41

Usuário pediu organizar os produtos lado a lado no computador, evitar que os botões ocupem toda uma linha da página e limitar o título à largura da foto, com quebra por palavra. Implementação limita cards a 340 px e usa grid em vitrines compostas exclusivamente por famílias habilitadas; listas mistas e mobile mantêm o comportamento anterior. Título do layout completo acompanha a largura da coluna da foto; título de card e de página têm word-break/overflow-wrap normais e hyphens desativado.

Nova decisão sobre preços: permitir valor fixo no tamanho de entrada, por família, por exemplo 4 g a 110 em vez de 108 calculados a 27/g; os maiores continuam pela regra normal (6 g a 162). Campo opcional Preço fixo do tamanho mínimo é aplicado pelo helper comum ao preparo, prévia e verificação do preço nativo. A cobrança é real e o multiplicador opera sobre o preço por unidade; não é um preço fictício mostrado na vitrine. Vazio restaura a regra por grama. A regra considera o mínimo comprado calculado, incluindo a influência do brinde; não cria taxa por pedido.

Modo automático reprecifica somente filhos próprios ao salvar; associação manual exige ajustar o preço nativo do filho escolhido e nunca o sobrescreve. Valores inválidos/sem permissão preservam a configuração anterior. Nenhuma família, SKU, preço ou template remoto foi alterado pelo agente. O operador precisa atualizar o plugin e configurar/salvar cada produto desejado.
