<?php if (!defined('ABSPATH')) exit; ?>
<section class="ctwpml-grams <?php echo $full?'cg-page':'cg-selector'; ?>" data-product-quote="<?php echo $config['quote']?'1':'0'; ?>" data-config="<?php echo esc_attr(wp_json_encode($config)); ?>" aria-label="Escolher quantidade de <?php echo esc_attr($p->get_name()); ?>">
<?php if ($full): ?>
    <a class="cg-back" href="<?php echo esc_url(wc_get_page_permalink('shop')); ?>">Voltar à loja</a>
    <h1><?php echo esc_html($p->get_name()); ?></h1>
    <div class="cg-mini-source" hidden><div class="cg-mini-content"><?php echo $p->get_image('thumbnail',['class'=>'cg-mini-image']); ?><div><strong><?php echo esc_html($p->get_name()); ?></strong><button type="button" data-photo-return>Ver foto inteira</button></div></div></div>
    <div class="cg-product-grid"><div class="cg-media">
        <div class="cg-image"><span class="cg-weight" hidden data-weight></span><?php if($config['quote']): ?><span class="cg-freight-badge" data-quote-badge><img src="<?php echo esc_url(CHECKOUT_TABS_WP_ML_URL.'assets/images/bolt.svg'); ?>" alt=""><span><b data-quote-brand>FRETE</b><small data-quote-caption>Consulte seu CEP</small></span></span><?php endif; ?><?php echo $p->get_image('large',['class'=>'cg-main-image']); ?></div>
        <?php $images=array_filter(array_merge([$p->get_image_id()],$p->get_gallery_image_ids())); if(count($images)>1): ?>
        <div class="cg-thumbs" aria-label="Imagens do produto"><?php foreach ($images as $image): $src=wp_get_attachment_image_url($image,'large'); ?>
            <button type="button" data-image="<?php echo esc_url($src); ?>" aria-label="Ver imagem do produto"><?php echo wp_get_attachment_image($image,'thumbnail'); ?></button>
        <?php endforeach; ?></div><?php endif; ?>
        <?php if ($p->get_short_description()): ?><div class="cg-summary"><?php echo wp_kses_post(wpautop($p->get_short_description())); ?></div><?php endif; ?>
    </div>
<?php endif; ?>
    <div class="cg-purchase">
        <h2>Quanto você quer levar?</h2>
        <p class="cg-hint"><?php if($config['pack']): ?>Embalagens a vácuo de <?php echo esc_html($config['pack']); ?> g.<?php else: ?>Escolha de 2 em 2 gramas.<?php endif; ?> Pedido mínimo: <?php echo esc_html($config['min']); ?> g.<?php if ($c['minimum_basis']==='delivered' && $c['bonus']): ?> Mínimo de <?php echo esc_html($c['minimum']); ?> g entregues com o brinde.<?php endif; ?></p>
        <div class="cg-selection"><label class="cg-quantity">Multiplicar<select data-quantity aria-label="Multiplicar a quantidade escolhida"><?php for($qty=1;$qty<=6;$qty++): ?><option value="<?php echo $qty; ?>"><?php echo $qty.($qty===1?' vez':' vezes'); ?></option><?php endfor; ?></select></label><div class="cg-picked" aria-live="polite"><span>Quantidade escolhida</span><div><strong data-selected>—</strong><span>g</span></div></div></div>
        <div class="cg-ruler-wrap"><span class="cg-pointer" aria-hidden="true"></span>
            <div class="cg-ruler" tabindex="0" role="group" aria-label="Gramagem. Deslize ou use as setas para escolher.">
                <div class="cg-ruler-track">
                <?php for ($g=$config['min'];$g<=max(12,$config['min']);$g+=2): ?><button type="button" data-grams="<?php echo $g; ?>" aria-pressed="false" aria-label="<?php echo $g; ?> gramas"><?php echo $g; ?><i aria-hidden="true"></i></button><?php endfor; ?>
                </div>
            </div>
        </div>
        <div class="cg-input-row"><span>Deslize para escolher</span><button type="button" class="cg-edit" data-edit><span class="cg-dialpad" aria-hidden="true"></span>Digitar quantidade</button></div>
        <form class="cg-custom" hidden novalidate><label>Quantos gramas?<input type="text" inputmode="numeric" pattern="[0-9]*" autocomplete="off" placeholder="Ex.: 34" aria-label="Quantidade em gramas"></label><button type="submit">Usar</button></form>
        <div class="cg-total-selection"><strong data-equation aria-live="polite"></strong><p class="cg-bonus" data-bonus aria-live="polite"></p></div>
        <?php if($config['quote']) include __DIR__.'/product-shipping.php'; ?>
        <div class="cg-checkout"><div class="cg-price-row"><div class="cg-price"><span>Total do produto</span><strong data-price aria-live="polite" aria-atomic="true">Selecione a quantidade</strong><small data-tax><?php echo wp_kses_post($p->get_price_suffix()); ?></small></div><span class="cg-total-grams" data-total-grams></span></div>
            <button type="button" class="cg-buy" data-buy>Comprar agora</button>
            <button type="button" class="cg-add" data-add><img src="<?php echo esc_url(CHECKOUT_TABS_WP_ML_URL.'assets/images/add-shopping-cart.svg'); ?>" alt="" width="24" height="24"><span>Adicionar ao carrinho</span></button>
        </div>
        <p class="cg-feedback" role="status" aria-live="polite" data-feedback></p>
        <div class="cg-conflict" hidden><p>Trocar a gramagem deste produto? Os outros produtos serão preservados.</p><button type="button" data-replace>Trocar gramagem</button><button type="button" data-keep>Manter atual</button></div>
        <a class="cg-cart-link" href="<?php echo esc_url(wc_get_cart_url()); ?>" hidden>Ver meu carrinho</a>
        <dialog class="cg-confirm" aria-label="Confirmar quantidade em gramas">
            <h2>Você selecionou a quantidade certa?</h2>
            <p>Você vai levar, no total:</p><strong class="cg-confirm-total" data-confirm-total></strong>
            <p data-confirm-description></p>
            <div class="cg-confirm-actions"><button type="button" class="cg-buy" data-confirm>Sim, continuar</button><button type="button" class="cg-add" data-cancel>Corrigir quantidade</button></div>
        </dialog>
        <noscript>Ative o JavaScript para usar este seletor.</noscript>
    </div>
<?php if ($full): ?></div><?php if ($p->get_description()): ?><details class="cg-description"><summary>Sobre o produto</summary><div><?php echo wp_kses_post(wpautop($p->get_description())); ?></div></details><?php endif; ?><footer class="cg-footer">Confira o frete e as opções de pagamento no checkout.</footer><?php endif; ?>
</section>
