<?php if (!defined('ABSPATH')) exit; $quote_id=uniqid('cg-cep-'); ?>
<section class="cg-shipping" aria-label="Frete para sua região">
    <div class="cg-shipping-top"><span data-quote-destination>Prazo e frete para sua região</span><button type="button" data-quote-open>Informar CEP</button></div>
    <div data-quote-results aria-live="polite">Informe seu CEP para consultar.</div><small data-quote-validity></small>
</section>
<dialog class="ctwpml-product-quote" data-quote-dialog aria-labelledby="<?php echo esc_attr($quote_id); ?>-title">
    <div class="cq-heading"><span aria-hidden="true">⌖</span><button type="button" data-quote-close aria-label="Fechar e continuar sem consultar">×</button></div>
    <h2 id="<?php echo esc_attr($quote_id); ?>-title">Qual é o seu CEP?</h2><p>Veja o prazo e o preço do frete para sua região.</p>
    <form novalidate><label for="<?php echo esc_attr($quote_id); ?>">CEP de entrega</label><input id="<?php echo esc_attr($quote_id); ?>" data-quote-input type="text" inputmode="numeric" maxlength="9" autocomplete="postal-code" placeholder="00000-000">
    <p data-quote-error role="alert" hidden></p><button type="submit" data-quote-submit>Calcular frete</button></form>
    <button type="button" class="cq-skip" data-quote-close>Continuar sem informar</button><small>A consulta fica salva por até 30 minutos neste navegador.</small>
</dialog>
