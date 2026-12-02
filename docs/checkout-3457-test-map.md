# 3.4.57 — preço inicial, limpeza e continuidade da compra

## Pedido e evidência

O operador relatou “Não foi possível confirmar a limpeza” e pediu o menor preço na Home, com referência anterior opcional riscada. Depois de atribuir inicialmente o retorno à Home a um snippet, repetiu o teste Android/iOS com snippets desativados e relatou novamente Home/carrinho vazio após autenticar uma conta nova. O relato posterior reabre a hipótese; não tratar o snippet como causa confirmada. Nenhum novo arquivo de execução foi fornecido para identificar unicamente o responsável.

A referência local do Secure Passkeys foi lida: `src/utils/secure-passkeys-helper.php::login_redirect_to()` usa Home quando não recebe `redirect_to`; seu script nativo pode navegar independentemente do adaptador. Isso identifica um caminho possível, não comprova que foi o executado no sandbox. Não houve edição do plugin externo ou do site.

## Ação → implementação → evidência

| Ação / estado | Responsável | Resultado observável e teste |
| --- | --- | --- |
| Ver produto na Home | Filtro nativo `woocommerce_get_price_html`, família habilitada | “A partir de”, menor tamanho realmente disponível; sem máximo. Referência anterior só se maior que o valor do mesmo tamanho mínimo. PHP e navegador 320/390/768/1280, CSS hostil carregado depois. |
| Salvar preços | Painel Gramagem ML, nonce/capacidades existentes | Preço atual do mínimo altera cobrança; preço anterior é somente exibição. Valores inválidos preservam configuração. SKU, cupom e tamanhos maiores inalterados. |
| Limpar seleção/lote | Endpoint administrativo, confirmação e transação | Leitura do resumo → recibos em lotes de 200 → DELETE restrito → COMMIT. Erro faz ROLLBACK. Código `cleanup_<etapa>` e HTTP na interface; sem SQL ou detalhes do banco. |
| Eventos chegando durante a confirmação | Fronteira superior da prévia | Eventos posteriores permanecem. Teste em MariaDB real local mantém outra tentativa/pessoa, contagens de erro e vínculos; rollback depois dos recibos e lote com 205 tentativas. |
| Criar conta ou entrar no checkout | Helpers de carrinho/sessão e endpoints existentes | Persistir antes da criação/autenticação; finalizar pelo inicializador público do Woo, sem manipular IDs protegidos. `AUTH_SESSION_MIGRATION_RESULT`: motivo, `sameCart`, `cartItems`. |
| Login por chave | Adaptador Secure Passkeys | Destino canônico de checkout em contexto antecipado/tardio; recibo autenticado existente. Retira script de login/autofill nativo concorrente antes da impressão, somente no checkout. Menu/conta fora desse contexto preservados. `AUTH_PASSKEY_REDIRECT`. |
| Retomar compra após autenticar | Snapshot local comparado com composição do carrinho no servidor e conta autenticada | Mesma conta/carrinho permite continuar com as validações atuais. Mudança, vazio ou snapshot antigo desarma envio automático; mantém revisão. `CHK_AUTH_RESUME_CART_CHANGED`. Não importa o produto de outra aba nem inventa autenticação. |
| Investigar outro redirecionamento | Observador de `wp_redirect` e coletor existente | Destino por categoria, componente de plugin e linha quando detectáveis, sem caminho absoluto, URL, argumentos, senha ou cookies. Dados seguros sobrevivem armazenamento/exportação; log geral conserva migração/componente. |

## Validação e limites

- MariaDB 11.4.10 descartável, em loopback, tabelas reais do módulo e SQL estrito: seleção, evento novo, outra pessoa, recibos de erro, rollback e lote de 205. O caminho antigo também passou no banco local; a falha do servidor do operador continua sem causa única comprovada. A revisão reduz dependências da consulta e permite identificar a etapa se houver nova falha.
- Classes oficiais de sessão do WooCommerce 11.3.1 e da referência atual trunk: migração real pelo método público, nova propriedade da sessão e cookie, exclusão do identificador visitante e carrinho presente na requisição seguinte. Banco/cookies dessa fixture são isolados; não é uma instalação WordPress completa. Fontes: `woocommerce/trunk/plugins/woocommerce/includes/abstracts/abstract-wc-session.php` e `includes/class-wc-session-handler.php` (SHA256 desta última: `384489974F8C41A8C82EBE32B280A16C8B6471082660991C676123AD6C41B31B`). O template de catálogo usado na regressão é o oficial da referência local WooCommerce 11.3.1.
- Suítes PHP/Node dos módulos alterados; regressão de conta nova, senha, migração de endereço/contato, passkeys, carrinho, CRM e exportação. Navegador Edge local testa componentes reais com transporte fictício, responsividade e CSS conflitante. Não confundir com Safari/Android/PWA físicos ou hooks de todos os plugins do sandbox.
- Nenhum email, pedido, cobrança ou limpeza real foi executado. A entrega de email e a causa do redirecionamento real dependem de novo teste. Pix, anel aprovado, elegibilidade do acesso rápido e recuperação protegida de senha permanecem.

## Como testar

1. Atualizar no Git Updater pela branch `develop`, confirmando versão **3.4.57**.
2. Produto agrupado habilitado → **Dados do produto → Gramagem ML**: **Preço atual do mínimo (cobrado)** `110,00`; **Preço anterior do mínimo (riscado)** `147,00`, opcional. Atualizar. Na Home com `[products ids="6976"]`, conferir “A partir de” e os preços; sem preço máximo. Na página individual conferir que a seleção continua cobrando o preço real.
3. Recuperação → abrir o atendimento de teste → selecionar uma execução → **Limpar logs selecionados** → confirmar. Conferir as demais execuções e dados do atendimento. O recibo mínimo permanece; não significa falha de exclusão. Para limpar todas, usar a seleção de atendimentos e a ação em lote existente. Se falhar, copiar o código e HTTP mostrados.
4. Sem login, fazer compra de teste com conta nova até finalizar; repetir com senha e chave. Não deve exigir clicar em outro produto para recuperar o carrinho. Conferir itens, quantidade, frete e total finais.
5. Em duas abas, alterar a quantidade de produto depois de abrir o login: a aba antiga deve voltar à revisão e não enviar automaticamente uma compra diferente. Repetir recuperação de senha, preservando seu caminho protegido.
6. Exportar nova execução/log geral: procurar migração, destino/chegada e, se houver saída indevida, componente do redirecionamento. Navegação JavaScript de terceiros fora dos componentes pode continuar sem autoria; não afirmar cobertura completa.

Rollback de código: v3.4.56. Não há migração de schema. Reverter código não restaura logs apagados com confirmação nem desfaz preços de produtos salvos pelo operador. Arquivos pessoais não rastreados preservados.
