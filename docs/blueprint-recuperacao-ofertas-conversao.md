# Blueprint — Ofertas de recuperação, conversão e receita recuperada

Data: 28/11/2026. Estado: proposta para validação visual, sem implementação ou publicação. Base examinada: develop, v3.4.25, commit 3b9e6b2f998491ab2d32ed4959a8f2969a1412be.

## Evolução autorizada — 28/11/2026

### Correção após o teste real — 3.4.27

O usuário relatou que o menu principal levava a `/wp-admin/ctwpml-recovery` (não erro crítico) e que a tela intermediária Retome sua compra carregava o tema/carrinho lateral, exibindo carrinho vazio e tarja acima da sobreposição. Solicitou preservar a experiência já existente, recuperar o produto real e integrar por parâmetros, sem reinventar a navegação; autorizou correção e merge para develop.

Diagnóstico confirmado no código: Recuperação era registrada antes do menu pai; a primeira página filha também tomava a posição de entrada do menu. Correção: menu pai/Configurações registrados antes da Recuperação (prioridade 30), mantendo a rota administrativa `admin.php?page=...`. Removida a renderização intermediária de header/footer da oferta: controlador recupera carrinho/sessão no servidor e redireciona ao checkout nativo. Itens antigos simples ou variações com atributos completos podem ser recuperados pelo ID; não há associação por título aproximado. Modo Escolher depois permanece distinto e leva ao catálogo se vazio. Cartão administrativo reflete o modo salvo do link. Prévias conhecidas não consomem prazo e não criam carrinho.

CSS somente durante abertura do carrinho Elementor dá precedência à camada nativa e oculta avisos de envio/status/oferta que a cobriam. Ao fechar, os avisos voltam. Não há outro carrinho, tela ou alteração de dados de endereço/login.

Regressões específicas: ordem antiga do menu reproduzida em fixture; caminho do controlador real exercitado em processos PHP com redirecionamento terminado como no WordPress, cobrindo carrinho antes do redirect, simples legado, variação fixa, reabertura sem somar quantidade, preview e produto indisponível. Edge simula DOM/marcador nativos para confirmar fechar em 320/390/1280 e restaurar avisos, além da regressão existente. WordPress/Elementor reais da instalação continuam exigindo aceite do usuário após Git Updater.

O usuário aprovou o visual, autorizou a implementação e depois autorizou expressamente o merge para develop. Implementação v3.4.26 em `codex/recovery-offers`, documentada em `docs/recuperacao-ofertas.md`; este blueprint preserva as decisões de planejamento abaixo como origem. Escopo entregue inclui mensagem/rascunho por caso, oferta/cupom nativo, prazo para emitir o pedido, card compacto, relatórios de conversão/receita e seta de expansão nos cartões. Não reconstrói o Kanban já encontrado pelo usuário.

Decisões técnicas explícitas: cupons dedicados são marcados como restritos à recuperação somente com confirmação do operador; não há clonagem de limites. Link tem confirmação de retomada para não iniciar prazo por previews. Restauração limitada a simples/variações com snapshot compatível, recusando adicionais desconhecidos e snapshots antigos. Cupons com frete grátis ficam fora desta versão para não calcular economia indevida. Coortes novas e pagamentos sem histórico suficiente não são reconstruídos retroativamente. Servidor mantém o prazo, e expiração exige revisão do total antes de concluir. Pix já emitido não é cancelado.

Validação local: sintaxe PHP/JS e diff, 14 testes Node de recuperação/admin/coleta, suíte PHP com criptografia real/fixtures para prazos, autorização, conflito/rollback, idempotência, atribuição e reembolsos, mais duas suítes Edge com PHP/JS/CSS reais, HTTP/armazenamento simulados, 320–1280 px, contraste Elementor, arraste, cópia e card compacto. Aceite de MySQL/Woo/cache/gateway e Safari/PWA reais continua no site; testes não executam transações reais. Publicação será registrada no Segundo Cérebro com commit/PR/release após a integração autorizada.

## Intenção e origem

Evolução da Central de Recuperação do projeto Operação sem Atrito — Checkout e Expedição 2026. O usuário quer transformar atendimentos manuais em compras: escolher um cupom existente, copiar um link com produto e desconto, oferecer um prazo realmente limitado e medir pessoas convertidas e dinheiro recuperado. Quer preservar o email-first, login rápido, carrinho, cupons e pagamento existentes. Pediu perguntas e uma prévia antes de autorizar código.

Origem: conversa de 28/11/2026, proposta detalhada de recuperação com PURASORTE e respostas às três perguntas; complemento posterior: visão financeira acessível pelo celular, mostrando quanto está em aberto e quanto foi recuperado por atendimento manual. Esta síntese é derivada, não uma transcrição literal da conversa.

## Decisões confirmadas pelo usuário

- A oportunidade realmente expira; recarregar não deve renovar. Uma nova oportunidade pode ser liberada manualmente pelo administrador, com histórico.
- Conversão principal: pagamento aprovado em até 24 horas da entrada identificada da jornada.
- Se já existe BLACK25 ou cupom incompatível, manter o atual e pedir confirmação para trocar.
- Incluir receita recuperada e dimensão financeira das compras não concluídas, com boa leitura e detalhes expansíveis no celular.
- Não implementar antes de validar esta proposta.

## Propostas ainda sujeitas ao aceite

- Padrão de 3 minutos, configurável, começando na primeira aplicação válida em um carrinho elegível. Abrir o link vazio, prévia do WhatsApp e criar o link não iniciam o prazo.
- A expiração limita a criação de um novo pedido com desconto. Um Pix já emitido preserva valor e validade bancária. O pedido do usuário estabelece urgência verdadeira, mas não decidiu inequivocamente cancelar Pix não pago após três minutos. Exigir pagamento dentro do prazo precisará de outra especificação e integração de cancelamento/conciliação; não prometer esse comportamento nesta proposta.
- Receita recuperada usa valores pagos após descontos e reembolsos; exibir produtos e frete separadamente. Moedas diferentes não serão somadas sem conversão explícita.
- Atendimento encerrado como Recuperado sem pedido continua permitido, mas não gera receita. Associação manual de pedido exige o vínculo já validado e pagamento confirmado; pedidos anteriores à intervenção não contam como receita recuperada.
- Valor potencial em aberto não será denominado perda definitiva. Usar último carrinho válido por oportunidade, nunca somar tentativas, sinalizar frete desconhecido e dados incompletos. Encerrados sem compra podem ser exibidos separadamente como potencial não convertido, não prejuízo contábil.

## O que existe e pode ser reutilizado

| Referência | Observado | Extensão proposta |
| --- | --- | --- |
| `inc/recovery/class-recovery.php` | Casos, tentativas e eventos; contato criptografado; vínculo assinado ao pedido; detecção de processing; autorização e retenção | Oportunidade, oferta, atribuição e agregados financeiros |
| `inc/recovery/view.php` | Lista/Kanban, detalhes, copiar registros/Pix, filtros, indicadores | Ação Preparar recuperação, painel de valores e conversão |
| `inc/ajax-coupon.php` | Aplicação/remoção nativa Woo, nonce, cálculo de totais | Pré-validação da oferta e conflitos, sem substituir regras Woo |
| `inc/frontend/addresses-api.php` | Preservação dos cupons durante autenticação | Persistir também vínculo e prazo da oferta no servidor |
| `assets/js/early-login.js` e `inc/frontend/early-login.php` | Entrada por email e autenticação vinculada à conta | Preservar como caminho obrigatório; oferta não autentica |
| `docs/recuperacao.md` | Gestão, limites, eventos e dados atuais | Documentar separadamente nova métrica e operação |

Hoje os indicadores filtram a última atividade do caso; casos abertos podem reunir tentativas dos últimos sete dias. Isso não equivale a uma coorte de conversão de 24h. Não recalcular retroativamente uma taxa precisa com dados incompletos.

O snapshot atual do carrinho não contém todo o contrato de variações, atributos e adicionais. Antes de gerar links, mapear esses componentes no carrinho Woo e garantir restauração compatível; caso contrário solicitar seleção do produto, sem escolher variação arbitrária.

## Existe uma solução pronta sem código?

O checkout é clássico WooCommerce com camada customizada deste plugin. Não foi verificado o inventário dos plugins ativos nem a versão Woo instalada no site.

A documentação oficial do checkout-link informa que ele limpa os produtos e cupons existentes antes de restaurar os do URL. Não atende à regra de preservar o carrinho. A extensão URL Coupons oferece aplicação por link e aplicação adiada, respeitando elegibilidade; sua instalação não foi constatada e ela não comprova o prazo individual, a mesclagem idempotente nem nossa atribuição. Não orientar compra/instalação como requisito sem primeiro verificar o site.

Referências:

- https://woocommerce.com/document/creating-sharable-checkout-urls-in-woocommerce/
- https://developer.woocommerce.com/docs/best-practices/urls-and-routing/checkout-urls
- https://woocommerce.com/document/url-coupons/
- https://woocommerce.com/document/coupon-management/

## Jornada proposta

1. Administrador abre o caso na mesma Central e escolhe um cupom elegível já cadastrado. A lista mostra código, restrições e disponibilidade real; nenhum percentual é presumido pelo nome PURASORTE.
2. Escolhe Retomar produtos desta tentativa ou Escolher depois. Define prazo e gera a oportunidade. Pode copiar link e mensagem; nunca enviar mensagem automaticamente.
3. Link público contém identificador opaco de oferta, sem email, CPF, telefone ou chave do pedido. É uma oferta comercial, não prova de identidade. Ao abrir não revelar contatos/endereço da ficha administrativa.
4. Requisição de confirmação na sessão do cliente aplica a oferta; previews/bots não alteram carrinho nem consomem prazo. No modo Escolher depois, fica pendente até existir um carrinho elegível.
5. Restaurar itens por identidade completa do item: produto, variação, atributos e adicionais suportados. Se a linha equivalente já está presente, preservar quantidade em vez de somar. Preservar outros produtos; nunca esvaziar carrinho. Repetições, abas e login não duplicam.
6. WooCommerce confere preço atual, estoque, restrições, consumo e compatibilidade. Não confiar em valores da URL ou navegador. Item indisponível gera explicação e mantém resto do carrinho.
7. Se houver conflito com BLACK25, apresentar Manter desconto atual / Trocar por PURASORTE e valores comparáveis. Troca confirmada deve ser atômica ou restaurar cupom anterior se o novo falhar.
8. Primeira aplicação válida grava início e vencimento imutáveis no servidor. Email-first e passkeys continuam; o link não pula etapas. Barra informa o prazo para concluir o pedido, inclusive após login/recarregamento.
9. Ao vencer, servidor rejeita novos pedidos com a oferta, recalcula totais com feedback e preserva dados digitados. Compra sem desconto continua possível. Validar novamente no envio do pedido, não apenas no JavaScript. Abas simultâneas e concorrência exigem reserva/consumo idempotentes.
10. Pedido criado guarda vínculo de oportunidade/oferta e contexto de preço; pagamento confirmado atualiza o resultado. Expiração não modifica uma cobrança bancária já emitida.
11. Nova liberação é uma nova revisão autorizada, não reinicia a anterior nem invalida pedidos já emitidos. Guardar operador, data, motivo e vínculo anterior.

### Contrato do cupom por pessoa

### Comparativo de economia junto ao timer — complemento do usuário

Bloco compacto: total antes do cupom riscado, total atualizado abaixo e, ao lado, “Você economizou R$ X”. Fonte real: totais validados no WooCommerce, na mesma composição de itens, quantidades, impostos e frete. Economia é a diferença em unidades monetárias inteiras (centavos), com arredondamento da moeda; não inferir percentual pelo nome PURASORTE, nem comparar preço de catálogo com total final. Mostrar prévia como “Economia prevista” antes da aplicação e “Você economizou” somente após sucesso confirmado. Sem frete definido, informar que ele será calculado, sem chamar subtotal de total final. Atualizar quando carrinho, endereço, frete ou cupom mudarem.

Revisão visual posterior do usuário (prevalece sobre a composição acima): tudo no MESMO card sutil do timer, sem bloco extra de preços, sem texto “Economia prevista” e sem aumentar significativamente a altura do checkout. Barra fina no topo; uma linha com quatro grupos: PURASORTE/Aplicado, preço anterior riscado sobre preço final, Economizou sobre valor, timer à direita. Somente aparece para oferta de recuperação efetivamente aplicada e vigente; não mostrar “Economizou” antes da aplicação real. Ao expirar, retirar o card e informar o recálculo pelo feedback normal do checkout. Prévia: aproximadamente 60 px de altura; fontes legíveis de 11–12 px e timer 15–17 px, adaptando sem sobreposição em 320 px. Totais exemplificados não definem desconto real da campanha. A linha de explicação de frete/valores fictícios pertence aos controles da simulação, fora do card do cliente.

Ao trocar BLACK25, comparar os totais efetivos antes e depois, sem alegar economia se a troca aumentar o preço ou não reduzir. Não somar economia já obtida por outro cupom como benefício novo de PURASORTE. Ao expirar antes do pedido, remover preço riscado/economia ativa e mostrar o novo total confirmado pelo servidor; cobrança já emitida preserva seu contrato. Interface com valores legíveis no celular, quebra de linha sem overflow, acessibilidade do preço anterior e sem anúncio de leitor de tela a cada segundo do timer. Prévia usa exemplo fictício R$ 95,00 → R$ 87,00, economia R$ 8,00, incluindo o mesmo frete R$ 15,00.

PURASORTE compartilhado não pode ter a validade global alterada para expirar para um único cliente. A oferta terá prazo individual no servidor e regras Woo preservadas. Na implementação, definir se a oferta encapsula cupom base ou gera cupom individual. Não clonar cegamente e contornar limites globais/por usuário, exclusões, gasto mínimo ou controle de utilização. A digitação manual do cupom base não pode contornar a expiração anunciada da campanha. Inventariar utilizações atuais do código antes de restringi-lo; nunca quebrar campanhas existentes silenciosamente.

Não utilizar somente Individual use only para substituir cupons sem consentimento. Essa opção é mais ampla que bloquear apenas o par PURASORTE/BLACK25.

## Conversão em 24 horas

- Denominador: perfis identificados em jornadas que iniciaram no intervalo selecionado. Tentativas, reloads e retorno do login na mesma oportunidade não multiplicam a pessoa.
- Numerador principal: perfis dessa coorte com pagamento confirmado em até 24h da primeira entrada qualificada, em pedido vinculado à jornada. Taxa = numerador / denominador; denominador zero exibe sem dados.
- Mostrar também pedidos criados, mesmo pendentes, em indicador separado.
- Uma compra de sete horas antes da nova entrada nunca converte a nova jornada por simples correspondência de email. Vincular execução/oportunidade ao pedido e conferir cronologia.
- Reabertura após compra concluída ou nova intenção separada gera nova oportunidade operacional; a apresentação deve deduplicar perfis dentro da coorte selecionada e permitir detalhe por jornada, sem somar denominadores de coortes sobrepostas.
- Coorte ainda dentro das 24h aparece Provisória. Coorte madura mantém histórico; pagamentos posteriores são Tardios e podem ser recuperações sem inflar conversão em 24h.
- Separar visitantes não identificados. Email/telefone normalizados são identidade operacional, não certeza de pessoa física única nem autenticação. Não apresentar essa taxa como conversão de todo o site.
- Datas do banco em UTC, recorte/exibição pelo fuso configurado da loja, com definição visível.

## Visão financeira e recuperação manual — complemento do usuário

Nova seção Valores recuperados acessível por toque no celular, sem tabela larga como único acesso. Valor principal grande, resumo e linhas expansíveis para pedidos/tentativas de origem. Período Hoje/intervalo independente da janela de atribuição de 24h.

- Receita recuperada confirmada: soma de pedidos pagos atribuídos a uma intervenção de recuperação anterior à compra. Deduplicar por order_id. Um pedido com oferta e atendimento recebe dois marcadores, mas soma uma vez. Proposta para subtotais exclusivos: Atendimento manual (inclui manual + oferta), Oferta sem atendimento manual.
- Atendimento manual: registrar intervenção com data e operador, associar pedido opcional e conferir pagamento/cronologia. Marcar Recuperado sem pedido apenas fecha a fila. Associação posterior não transforma pedido antigo em venda recuperada. Pedido vinculado ambiguamente fica aguardando confirmação, sem receita.
- Total do pedido pago após descontos, frete separado, reembolsos totais/parciais abatidos e visíveis. Não chamar de lucro; taxas/custos de produto não foram integrados. Dados sem confirmação financeira ficam pendentes.
- Potencial em aberto: último carrinho válido de cada oportunidade sem pagamento, com total conhecido e estimativa identificada. Não somar todas as execuções da pessoa. Evitar duplicar o mesmo perfil/carrinho em oportunidades simultâneas; conservar detalhe e declarar ambiguidades.
- Potencial não convertido: janela encerrada sem pagamento, estimativa separada; nunca prejuízo realizado. Pagamento tardio remove da pendência e entra no resultado apropriado sem dupla contagem.
- Drill-down mostra pedido, situação financeira, origem da recuperação e itens/frete. Não oferecer acesso público a esses dados; manter capacidade administrativa.
- Receita atribuída não demonstra causalidade incremental. Não prometer que todo o valor teria sido perdido sem atendimento.

## Dados e segurança propostos

Planejar persistência de oportunidades, ofertas e referências ao pedido, reaproveitando casos/tentativas/eventos. Campos conceituais: id, case_id, journey_id, coupon_reference, modo, itens/identidade, issued_at, first_applied_at, expires_at, status, revision, replaced_offer_id, order_id, intervention_at/operator, payment_at, amounts/currency. Escolha final de tabela/metadados após revisar migração e índices; não alterar Supabase.

Token de link aleatório de alta entropia, validação protegida, escopo de oferta e revogação; não guardar token bruto nos logs. Requisições administrativas com nonce/capacidade, públicas limitadas à própria oferta/sessão, rate limit e política anti-replay/concorrência. Não confiar em nonce como autenticação do comprador. Cache/CDN/PWA não deve compartilhar estado de sessão ou oferta.

Logs: OFFER_CREATED, OFFER_OPENED, CART_ITEM_ADDED, CART_ITEM_ALREADY_PRESENT, COUPON_DEFERRED, COUPON_CONFLICT, COUPON_APPLIED, COUPON_REJECTED, TIMER_STARTED, TIMER_EXPIRED, AUTH_RESUMED, ORDER_CREATED, PAYMENT_CONFIRMED, RECOVERY_ATTRIBUTED, ATTRIBUTION_EXCLUDED, REQUEST_FAILED. Relacionar IDs internos de caso/jornada/oferta/pedido/requisição, versão, código de motivo e duração. Não registrar contato completo, token, URL completa com parâmetros, payload Pix ou respostas livres. Observação nunca bloqueia compra. Eventos podem falhar; confirmação financeira vem do servidor.

## Entregas após aprovação

1. Conversão e finanças com definições claras, vínculo temporal e testes de deduplicação. Migração aditiva e flag independente; nenhuma alteração financeira de pedidos.
2. Preparar/copiar ofertas e mensagens; restaurar carrinho de modo idempotente; aplicação adiada e conflitos.
3. Prazo real, barra responsiva e liberação manual, com servidor como fonte do tempo.
4. Integrar indicadores e diagnóstico; validar produção pelo usuário. Branch codex/, PR develop, versão/changelog e validações do AGENTS.md somente após autorização de implementar.

Não executar alterações no site, instalar extensão, publicar, emitir cobrança ou enviar WhatsApp durante planejamento. Nesta etapa só documentação e simulação visual.

## Critérios de aceite e testes planejados

- Desktop, 320/390px, iOS/Safari, Android e PWA; contraste prevalece sobre Elementor, foco visível, ações por toque e financeiro expansível sem rolagem horizontal.
- Visitante/logado/anônimo, armazenamento bloqueado, várias abas, reload/voltar/login, cliques repetidos e prévia de link: nenhum item duplicado, removido ou prazo reiniciado indevidamente.
- Variações/adicionais, produto indisponível/preço alterado, carrinho vazio, cupom inválido/esgotado/incompatível. Troca mal-sucedida restaura desconto anterior.
- Expiração no último segundo, submissões concorrentes, manipulação do relógio/URL e liberação manual. Validar pedido em servidor. Pix emitido mantém contrato.
- Email-first/passkeys/conta nova e checkout sem campanha permanecem funcionais; nenhuma atualização apaga campos ou estado editável.
- Pessoa com três tentativas conta uma vez; pedido anterior não converte tentativa nova; pagamento fora de 24h separado; coortes abertas provisórias; pedidos pagos duplicados/eventos repetidos não duplicam receita.
- Recuperado manual sem pedido não soma dinheiro; manual + oferta soma uma vez; pedido anterior à intervenção recusado na receita; reembolso parcial/total, frete ausente e moeda diferente tratados explicitamente.
- Endpoints recusam cliente comum/nonce inválido, logs/exportações não contêm segredos ou dados pessoais desnecessários.

## Migração e reversão

Migração aditiva e versionada; ativação independente para campanhas e indicadores novos. Sem reescrever pedidos financeiros ou apagar histórico. Retroatividade marcada como incompleta quando não há intervenção/vínculo temporal. Desativar ofertas impede novas emissões; definir antes do lançamento como honrar ofertas ainda válidas, sem corte silencioso. Reverter interface não apaga tabelas; preservar validação no servidor enquanto houver ofertas abertas. Manter retenção de 90 dias para dados de recuperação e política de agregados definida antes de adicionar retenção mais longa.

## Prévia e limites

### Complemento — mensagem editável e Kanban localizado

O usuário confirmou que encontrou o seletor Kanban que estava escondido e retirou o pedido de alterar essa visualização. Preservar o Kanban atual; não tratar o relato inicial como defeito confirmado.

Complemento posterior: ajustar somente o controle de expansão dos cartões, tanto na lista quanto no Kanban. Substituir o botão textual Detalhes/Recolher por uma seta discreta à direita, na faixa do nome; toda essa faixa abre/recolhe. Seta para baixo no estado fechado e girada para cima no aberto. Suporte a teclado, foco e estado acessível; controles de seleção, cópia, WhatsApp, edição e mudança de estado não alternam expansão. Diferenciar clique de gesto de arraste; soltar um cartão não deve abri-lo. Preservar rascunhos e dados em edição ao recolher, mover ou atualizar. A prévia demonstra o cabeçalho clicável sem reconstruir o Kanban existente. Nenhuma mudança de plugin foi autorizada nesta etapa de planejamento.

Adicionar ao atendimento uma caixa editável para a mensagem e as ações Copiar mensagem, Salvar rascunho e Abrir no WhatsApp. O último abre a conversa do contato selecionado com texto previamente preenchido; o operador confirma o envio no WhatsApp. Não enviar automaticamente nem marcar como entregue/recebido por ter aberto o link. Oferecer variáveis {nome}, {cupom}, {prazo} e {link}, com prévia do resultado e texto livre. Sem telefone válido, manter cópia e explicar a indisponibilidade da abertura.

Proposta: modelo padrão nas configurações e rascunho por atendimento, salvos com nonce/capacidade, contato protegido e revisão para edição simultânea. Preservar rascunho ao mudar visualização, expandir/recolher cartão ou atualizar; nunca reescrever texto editado ao gerar ou renovar oferta sem confirmação. Só produzir URL do WhatsApp ao clicar, sem guardar URL completa ou mensagem com dados pessoais nos logs. Reutilizar o helper de contato/WhatsApp existente e validar DDI. Abrir conversa não cria automaticamente uma recuperação financeira. A prévia usa telefone demonstrativo e não abre conversa real.

Arquivo de simulação: C:/Users/Dell/.codex/visualizations/2026/11/16/01a1e5cd-82e8-7220-8261-12709f4d4886/recuperacao-ofertas-conversao-previa.html. Todos os contatos, pedidos, links, valores e conversões são exemplos. Nenhum cupom real, pedido, configuração ou token foi alterado. Ainda faltam aceite visual, confirmação do limite do prazo (pedido emitido versus pagamento) e testes reais da instalação WooCommerce antes de implementar.


## Ajuste aprovado em 28/11/2026 — v3.4.28

Substitui a decisão inicial de encerramento definitivo da primeira janela: cada link terá três janelas efetivamente aplicadas. Retirar produto, conexão interrompida e reload preservam a chance atual; após vencer, reabrir inicia outra, até três. Pedido emitido consome definitivamente. As regras e a validade nativas do cupom continuam soberanas. Migração reconhece ofertas antigas já iniciadas como primeira janela.

Timer único no checkout até Revise e confirme: à esquerda no resumo desktop; dentro da área de ações visível no celular. Fila operacional mostra contatos identificados, com sessões anônimas opcionais para diagnóstico. Adição expressa do usuário: gesto de puxar para atualizar no shortcode da Central, seguindo o Pack Panel e preservando edições/visualização em vez de recarregar todo o documento.

Implementação e testes isolados não equivalem a aceite real na loja; verificar mobile, desktop, PWA e limite das chances após atualização.


## Evolução aprovada em 28/11/2026 — 3.4.33

Origem: usuário validou a posição desktop e a migração mobile entre resumo e confirmação fixa, mas relatou competição de foco no frete. Pediu começar o prazo no pagamento Pix, segunda/última chance no próprio checkout, campanhas de e-mail com o mesmo mecanismo, remoção de produtos na conferência e WhatsApp no último destino da rota.

Decisão complementar: controle por navegador foi submetido ao usuário. Ele delegou a escolha técnica priorizando velocidade e preservação do fluxo de visitante/cliente existente; não solicitou novo bloqueio de login. Implementado marcador aleatório sem usar e-mail como autenticação; três chances por navegador/campanha. O acesso rápido segue opcional nos limites já existentes. Novo navegador/cookies apagados não permitem prometer limite por pessoa.

Arquitetura reaproveitada: CTWPML_Recovery_Offers, sessão Woo, validação WC_Discounts e cupom original; mesma Central e shortcode; mesmos componentes/ícones de cópia e phoneCountry da rota. Tabelas aditivas campanhas/visitas e índice único garantem ofertas independentes por visitante; migração para schema 3 preserva o histórico. Recuperação individual mantém restauração exata dos produtos. Link de campanha preserva o carrinho e permite escolher produtos, sem vincular arbitrariamente um atendimento.

Aceite previsto: nenhum contador no formulário/frete; início uma vez no Pix; voltar/recarregar sem reset; segundas chances explicitamente acionadas e quarta recusada; limites nativos/BLACK25 preservados; campanha em dois navegadores sem compartilhar prazo; remover linha exata e revalidar antes da confirmação; rota com telefone diretamente abaixo do mapa. Sem alteração de autenticação, dados bancários, pedidos ou mensagens reais.

Operação, contratos de dados, guardas, testes, limitações e rollback estão detalhados em docs/recuperacao-ofertas.md (seção 3.4.33) e docs/rotas-retirada-administrativa.md. Instalação/migração MySQL real, Safari/PWA/cache e gateway continuam sujeitos a aceite no site após Git Updater.
