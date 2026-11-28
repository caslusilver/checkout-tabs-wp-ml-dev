# Recuperação: ofertas, conversão e valores — 3.4.28

O mesmo shortcode `[checkout_ml_recuperacao]` e acesso exclusivo de administradores. Nenhum novo shortcode, Supabase ou plugin de cupons é necessário. Ofertas começam desativadas; a coleta geral continua seguindo sua configuração atual.

## Preparar e compartilhar

1. Atualize o plugin e abra a Central como administrador. O primeiro acesso prepara as cinco tabelas adicionais `ctwpml_rec_offers`, `ctwpml_rec_drafts`, `ctwpml_rec_journeys`, `ctwpml_rec_members` e `ctwpml_rec_sales`. Não altera pedidos antigos.
2. Em **Ofertas e mensagem padrão**, habilite novas ofertas, escolha os minutos (1–60, padrão 3) e a mensagem. Variáveis: `{nome}`, `{cupom}`, `{prazo}`, `{link}`. Salve.
3. Expanda um atendimento tocando a faixa do nome ou a seta à direita. Lista e Kanban existentes mantêm os mesmos estados. Controles internos não alternam a expansão.
4. Edite a mensagem e use **Salvar rascunho**. O texto continua na memória ao recolher, filtrar ou trocar visualização; o salvamento protegido preserva-o também entre acessos. Conflito de revisão não apaga sua edição. Nunca saia da página com rascunho não salvo se precisar mantê-lo após fechar o navegador.
5. Selecione um cupom já existente em Marketing → Cupons. Os 100 mais recentes são listados; use Buscar cupom para localizar códigos mais antigos. Validade/restrições são conferidas pelo WooCommerce. Nesta versão cupons com frete grátis não são aceitos em campanhas, para não prometer uma economia sem base comparável.
6. Confirme **Restringir este cupom a ofertas válidas**. Isso muda o uso desse código: ele não poderá ser digitado fora de uma oferta válida. Use um cupom dedicado à recuperação; não selecione o código de outra campanha ativa. Nenhum cupom é clonado, portanto seus limites globais/por cliente continuam compartilhados e controlados pelo WooCommerce.
7. Escolha Retomar produtos ou Escolher produtos depois. O primeiro recupera itens simples/variações pelo ID exato, inclusive snapshots antigos quando suas opções são completas. Adicionais declarados e variações ambíguas são recusados; não há busca aproximada por título. Neste caso use o segundo modo. O destino salvo da oferta existente é exibido no cartão, sem confundir Escolher depois com restauração.
8. Crie a oferta e copie o link/mensagem, ou **Abrir no WhatsApp**. O telefone precisa ter DDI. O botão apenas abre o texto preenchido; confirme o envio no WhatsApp. Abertura é registrada como intervenção, não prova de entrega/leitura/pagamento.

## Como o cliente usa

O link opaco recupera o carrinho no servidor e redireciona diretamente ao checkout que já existe, sem renderizar página intermediária, cabeçalho ou outro carrinho. Somente itens ausentes são adicionados; linhas equivalentes preservam quantidade e outros produtos são mantidos. A sessão é persistida antes do redirecionamento. O cliente segue o email-first/login rápido atual. HEAD/prefetch e robôs de prévia reconhecidos não adicionam produtos nem iniciam prazo; a detecção de robôs não é identificação infalível de todos os clientes HTTP.

No modo Escolher depois, um carrinho vazio leva ao catálogo normal e a oferta fica na sessão até existir um carrinho elegível; esse modo não recupera produtos por definição. Para enviar um produto pronto, gere um link em Retomar produtos. Se houver outro desconto, o cliente mantém o atual ou confirma sua substituição. Se a aplicação falhar, o módulo tenta restaurar os cupons anteriores e recalcula; restrições Woo de estoque, produto, gasto/email e limites não são ignoradas.

Primeira aplicação válida inicia o prazo no servidor. Recarregar, entrar novamente ou retirar um produto não renova o prazo nem consome outra chance. Depois de vencer, reabrir o link permite a próxima janela, até três aplicações válidas por link. Uma rejeição por restrições nativas ou um carrinho vazio não gasta a chance. O card acompanha os botões visíveis no celular (inclusive a confirmação fixa ao rolar) e o resumo à esquerda no desktop até emitir o pedido, com barra fina, código, total anterior riscado, total com desconto, economia e relógio. A comparação usa totais/parcelas efetivas; frete desconhecido é indicado como a calcular. Ao trocar um desconto melhor por um pior, não anuncia economia positiva.

Ao vencer, o cupom deixa de valer para novos pedidos, o carrinho/dados são mantidos e o total recalculado. A primeira tentativa de concluir com o total alterado é recusada para o comprador revisar e confirmar novamente. O relógio do aparelho não decide a validade. Um pedido já emitido consome a oferta; seu Pix mantém valor/validade bancária. Nenhuma cobrança é cancelada por esse timer.

Links sem aplicação não têm o antigo limite de sete dias; continuam sujeitos à validade nativa do cupom, revogação administrativa e retenção de 90 dias. A terceira janela expirada encerra o link. Janelas iniciadas antes da atualização contam como primeira chance. **Liberar nova oferta** cria outro link, mediante confirmação; links anteriores ainda não aplicados são revogados. Ofertas já aplicadas não têm seu prazo alterado. Desativar novas ofertas impede novas ativações, preservando as já aplicadas até o prazo. Não desative a validação enquanto houver ofertas vigentes.

## Fila e atualização no PWA

A fila padrão inclui somente perfis com contato identificado. Se ainda não há nome, usa e-mail ou telefone. Sessões anônimas continuam no histórico técnico e no contador separado; marque **Incluir sessões sem contato (diagnóstico)** para vê-las, sem tratá-las como pessoas recuperáveis.

No topo da Central, puxe a faixa **Puxe para atualizar** e solte quando ela indicar **Solte para atualizar**. Toque simples, gesto curto ou cancelado não atualizam. A atualização busca os dados da fila sem recarregar o documento, preservando visualização, cartões abertos, seleção ainda disponível e rascunhos em memória. O botão Atualizar continua disponível; Enter/Espaço na faixa também atualiza. Erros liberam os controles para tentar novamente.

## Indicadores

- A aba Conversão usa jornadas novas, com primeira entrada identificada, tentativas agrupadas e pedido ligado à execução. Perfis distintos por email/telefone normalizados, não todos os visitantes do site. O numerador principal é pagamento aprovado em até 24h; pedidos apenas criados são separados. Pedidos anteriores não convertem uma jornada nova. Janelas ainda dentro das 24h são provisórias.
- Valores recuperados soma pedidos pagos vinculados a uma oferta ou a uma intervenção manual anterior à criação do pedido. Associar pedido de antes da intervenção não cria receita recuperada. Encerrar como Recuperado sem pedido continua permitido e soma zero na receita.
- Um pedido com atendimento e oferta soma uma vez; aparece no subtotal manual, com os dois marcadores no detalhe. Subtotal de oferta contém os demais pedidos. Pagamentos/refundos atualizam a mesma linha por `order_id`, sem duplicação.
- Receita é total pago após descontos/reembolsos, com frete incluído; não é lucro. O detalhe separa frete e reembolsos. Moedas são agrupadas, nunca somadas silenciosamente.
- Potencial em aberto usa o último carrinho por perfil sem pagamento, não a soma das tentativas. É estimativa, não perda definitiva. Até 1.000 carrinhos recentes; acima disso sinaliza parcial. Registros com moeda diferente, valores/frete desconhecidos são sinalizados; não há conversão de moeda.
- O período seleciona entradas da coorte na conversão e datas de pagamento no financeiro. Banco em UTC, referência de fuso da loja indicada. As métricas gerais antigas continuam por última atividade e não devem ser confundidas com esta coorte.
- Não há reconstrução retroativa confiável dos novos vínculos. Contas compartilhadas, bloqueadores e compra sem vínculo de execução podem deixar lacunas; nenhuma telemetria bloqueia uma compra normal.

## Diagnóstico, dados e reversão

Rascunhos e tokens de oferta são criptografados pelo cofre existente; IDs públicos não retornam contatos. Administração exige capacidade/nonce, controle de revisão e limites. O cliente usa nonce ou prova aleatória limitada à própria sessão para sobreviver ao login. Não são credenciais para ler a Central. Logs só contêm eventos/códigos técnicos, não mensagem, link completo, telefone, token ou Pix. Preserve as chaves/salts do cofre no backup protegido.

Eventos de oferta/cupom/expiração/contato/pedido/pagamento entram no histórico técnico do atendimento. Cupons rejeitados/adiados não precisam indicar erro de checkout; a compra pode seguir sem a promoção. Retenção segue os 90 dias do caso. Limpeza de órfãos ocorre no cron de recuperação; manter cron ativo.

Exclua URLs `?ctwpml_offer=`, a Central e estado do carrinho do cache/CDN/PWA. Cabeçalhos locais de não armazenamento não substituem a configuração do cache externo. A oferta não retorna dados pessoais nem autentica por um email informado.

Para pausar, desative novas ofertas. Não reverta para código sem validador enquanto houver ofertas vigentes: a versão antiga não conhece a restrição por prazo do cupom. Aguarde consumo/expiração, ou retire os cupons dedicados de circulação pela operação administrativa. Não apagar tabelas ou pedidos no rollback.

## Validação no site após atualizar

Use um cupom dedicado e um atendimento próprio. Teste computador e celular: mensagem/rascunho; link em guia anônima; carrinho com/sem o produto; recarga e login; BLACK25 já aplicado; oferta ainda sem produtos; expiração de um minuto e revisão do total; reabertura após expiração até três chances e bloqueio da quarta; novo link pelo admin. Remova/recoloque um produto e confirme que a janela em curso não é consumida duas vezes. Gere um pedido próprio e confirme pagamento; confira um único registro financeiro e os marcadores. Teste frete/variação/estoque/restrições do cupom e que o timer some após criar o pedido.

Testes locais usam PHP/JavaScript reais e transporte/banco simulados, incluindo Edge. Não substituem MySQL real, configuração de cache, Safari/iOS/PWA, APIs de frete e gateway na loja. Nenhuma transação real é executada pelo teste automatizado.


## Reconciliação e frete — v3.4.29

O checkout tenta reaplicar automaticamente o frete selecionado em até duas oportunidades durante a espera, sem sobrepor alterações HTTP. Não libera compra com frete não confirmado, não muda a escolha do cliente nem recria pedido. Erro persistente do servidor/rede pode continuar impedindo a conclusão: a camada é recuperação limitada, não promessa de ausência de falhas externas.

Na Recuperação, pagamentos/pedidos em processing ou completed podem fechar fichas pelo e-mail exato normalizado mesmo sem vínculo da navegação. Apenas pedidos criados depois do início da ficha (até 90 dias) são elegíveis. Ao atualizar o painel, a busca retroativa processa lotes de 25 fichas, com cursor e intervalo de 30 segundos. Fichas já associadas preservam seu pedido. Não autentica pelo e-mail, não coleta CPF e não transforma esse match em receita recuperada ou conversão de uma jornada sem vínculo assinado.

A fila exibe a ficha mais recente por identidade no período, mantendo detalhes/exportação das fichas relacionadas. Não apaga registros, ofertas ou rascunhos das fichas anteriores; associação administrativa existente continua preservada. E-mails diferentes ou sem correspondência exata não são mesclados por aproximação. Os dados permanecem sujeitos à retenção de 90 dias.

Teste em instalação controlada: retornar à conferência com seleção restaurada, resposta lenta/ausente, troca de frete com requisição em voo; conferir até duas tentativas e método/valor finais. CRM: pedido pago com identificador ausente, mesmo e-mail com caixa diferente, telefone alterado, compra anterior à tentativa, compra pendente, múltiplas fichas e histórico agregado. Conferir que o checkout normal sem falha não aciona reparo.


## Atualização 3.4.33 — prazo no Pix, próximas chances e campanhas

Regra atual substitui o início imediato da versão 3.4.28: abrir o link restaura somente os produtos. Login, formulário e frete não iniciam o contador nem exibem o cartão. Ao entrar no pagamento Pix, o cliente solicita a aplicação e o servidor verifica as regras do cupom. Somente aplicação válida inicia uma janela. A oferta continua na conferência, acima da ação visível no celular (inclusive confirmação fixa ao rolar), e no resumo à esquerda no desktop. Voltar uma etapa oculta o cartão, mas não pausa nem reinicia uma janela já iniciada. Ofertas que já estavam contando na versão anterior mantêm seu prazo.

Depois de vencer: **Usar mais uma chance**; quando resta uma: **Usar minha última chance**. Repetir a requisição durante uma janela ativa não gasta outra. As três janelas permanecem no servidor; a quarta é recusada. O carrinho é preservado. A expiração remove somente o desconto e exige conferir o novo total antes de gerar o pedido. Não altera um Pix já emitido.

### Campanhas de cupom na mesma Central

1. Como administrador, abra **Campanhas de cupom**. As ofertas precisam estar habilitadas em **Ofertas e mensagem padrão**.
2. Dê um nome à campanha, escolha/busque o cupom de Marketing → Cupons e ajuste 1–60 minutos por chance.
3. Se o código ainda não estiver controlado, confirme que passará a funcionar somente por ofertas válidas. Use um cupom dedicado. As restrições e limites de uso do WooCommerce continuam compartilhados; cupons com frete grátis permanecem fora deste recurso.
4. Clique **Gerar link da campanha** e depois **Copiar link**. O link usa `?ctwpml_campaign=<token opaco>` e pode ser enviado em uma campanha de e-mail. Não é necessário escolher um atendimento nem produto. Preserva produtos já existentes; sem produtos, leva à loja para escolher. Links individuais de recuperação continuam restaurando seus produtos exatos.
5. Cada navegador recebe uma oferta própria, com até três janelas. Reabrir o mesmo link mantém a contagem; após emitir pedido a oferta daquele navegador fica consumida. O timer só começa no pagamento. Nenhuma nova exigência de login; a identificação e a criação de conta existentes permanecem iguais.
6. **Pausar novas entradas** impede abrir o link para iniciar/retomar a campanha. Janelas já abertas continuam com o prazo combinado. **Retomar campanha** libera novas entradas durante a validade; não zera chances existentes.

Contagem é por marcador aleatório de navegador, cookie HttpOnly/SameSite e referência na sessão Woo, não por CPF/e-mail. Não autentica ninguém. Outro aparelho, navegador, janela anônima sem o marcador anterior ou cookies apagados podem receber uma contagem diferente. Não é limite infalível por pessoa. Identificador armazenado como HMAC; token da campanha é cifrado e só aparece na interface administrativa/URL compartilhada. Sem contatos ou tokens em debug. Preferência técnica delegada pelo usuário: priorizar velocidade sem nova etapa de login.

Schema de ofertas 3 adiciona `ctwpml_rec_campaigns` e `ctwpml_rec_campaign_visits`, sem apagar ofertas, rascunhos ou pedidos existentes. Associação `(campanha, navegador)` é única e criação usa bloqueio; cada visitante aponta para sua própria linha de oferta. Pré-visualizadores conhecidos não criam visita nem aplicam cupom. Retenção e disponibilidade da campanha: 90 dias; validade nativa do cupom pode ser menor. Limite da lista: 100 campanhas mais recentes. Pedido guarda `_ctwpml_offer_campaign` quando utiliza o desconto; não confundir campanha com recuperação manual comprovada.

### Remover produto na conferência

Botão X vermelho + Remover abaixo do valor remove a linha exata, incluindo suas opções/variação, com toda a quantidade daquela linha. Não atua apenas pelo ID do produto nem multiplica outro item. Requisições repetidas são inofensivas. A interface bloqueia operações simultâneas e confirmação enquanto remove; depois usa a preparação e as validações existentes para sincronizar frete/total. Termos já aceitos são preservados no redesenho; endereço e dados digitados permanecem. Se falhar, o formulário é mantido e a conferência relê o carrinho antes de liberar a confirmação: a resposta pode ter sido perdida depois de uma remoção bem-sucedida no servidor. A chamada de remoção tem timeout de 15 segundos. Último item removido leva ao carrinho nativo vazio, sem restaurá-lo automaticamente.

### Validação e retorno

Fixtures PHP verificam nonce/POST, linha exata, totais, repetição, última linha, três chances e separação de campanhas/navegadores. Node verifica bloqueio de clique duplo, erro preservando dados e criação administrativa. Edge com assets reais/transporte simulado verifica 320/390/1280, ausência de timer no formulário/frete, início no Pix, segunda/última chance, exaustão, realocação na conferência e contraste. Migração MySQL real, concorrência de processos, Safari/iOS, PWA/cache instalado e gateway exigem aceite na loja.

Teste pelo Git Updater: atualizar para 3.4.33; abrir um link novo; passar por dados/frete sem desconto contando; entrar em Pix e observar o prazo; deixar vencer e usar as chances no próprio checkout; conferir que não há quarta. Testar dois navegadores na mesma campanha e recarregamento no mesmo. Conferir remoção de um entre dois itens, variação, erro e último item. Rollback do código preserva tabelas; campanhas novas não existem nas versões anteriores. Pausar campanhas antes de reverter e não apagar tabelas ou pedidos.


## Complemento 3.4.34 — quantidade e entrada opcional por e-mail

X vermelho + Remover foi deslocado da coluna do preço para a mesma linha de Qtd: 1. Texto preto, alvo de toque e chave exata/nonce/revalidação mantidos. A coluna do valor não inclui mais o botão. A entrada antecipada agora pergunta se já comprou: Sim oferece recuperação por e-mail; primeira compra vai ao formulário sem consulta de identidade. E-mail necessário à compra continua sendo coletado com os dados normais, pelo fluxo existente. Timer segue começando somente no pagamento Pix; não alterado nesta entrega.
