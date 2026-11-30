<?php if (!defined('ABSPATH')) exit; ?>
<section class="ctwpml-grams <?php echo $full?'cg-page':'cg-selector'; ?>" data-config="<?php echo esc_attr(wp_json_encode($config)); ?>" aria-label="Escolha a gramagem de <?php echo esc_attr($p->get_name()); ?>">
<?php if ($full): ?>
    <a class="cg-back" href="<?php echo esc_url(wc_get_page_permalink('shop')); ?>">Voltar à loja</a>
    <h1><?php echo esc_html($p->get_name()); ?></h1>
    <div class="cg-product-grid"><div class="cg-media">
        <div class="cg-image"><span class="cg-weight" hidden data-weight></span><?php echo $p->get_image('large',['class'=>'cg-main-image']); ?></div>
        <?php $images=array_filter(array_merge([$p->get_image_id()],$p->get_gallery_image_ids())); if(count($images)>1): ?>
        <div class="cg-thumbs" aria-label="Imagens do produto"><?php foreach ($images as $image): $src=wp_get_attachment_image_url($image,'large'); ?>
            <button type="button" data-image="<?php echo esc_url($src); ?>" aria-label="Ver imagem do produto"><?php echo wp_get_attachment_image($image,'thumbnail'); ?></button>
        <?php endforeach; ?></div><?php endif; ?>
        <?php if ($p->get_short_description()): ?><div class="cg-summary"><?php echo wp_kses_post(wpautop($p->get_short_description())); ?></div><?php endif; ?>
    </div>
<?php endif; ?>
    <div class="cg-purchase">
        <span class="cg-eyebrow">DO SEU JEITO</span><h2>Quanto você quer levar?</h2>
        <p class="cg-hint">Escolha de 2 em 2 gramas comprados, a partir de <?php echo esc_html($config['min']); ?> g.<?php if ($c['minimum_basis']==='delivered' && $c['bonus']): ?> Mínimo de <?php echo esc_html($c['minimum']); ?> g entregues com o brinde.<?php endif; ?></p>
        <div class="cg-picked" aria-live="polite"><strong data-selected>—</strong><span>gramas</span></div>
        <div class="cg-ruler-wrap"><span class="cg-pointer" aria-hidden="true"></span>
            <div class="cg-ruler" tabindex="0" role="group" aria-label="Gramagem. Deslize ou use as setas para escolher.">
                <?php for ($g=$config['min'];$g<=max(12,$config['min']);$g+=2): ?><button type="button" data-grams="<?php echo $g; ?>" aria-pressed="false" aria-label="<?php echo $g; ?> gramas"><?php echo $g; ?><i aria-hidden="true"></i></button><?php endfor; ?>
            </div>
        </div>
        <div class="cg-input-row"><span>Deslize para escolher</span><button type="button" class="cg-edit" data-edit>Digitar quantidade</button></div>
        <form class="cg-custom" hidden novalidate><label>Quantos gramas?<input type="text" inputmode="numeric" pattern="[0-9]*" autocomplete="off" placeholder="Ex.: 34" aria-label="Quantidade em gramas"></label><button type="submit">Usar</button></form>
        <p class="cg-bonus" data-bonus aria-live="polite"><?php echo $c['bonus']?'Brinde de '.esc_html($c['bonus']).' g nesta embalagem.':'Você escolhe a gramagem total da embalagem.'; ?></p>
        <div class="cg-checkout"><div class="cg-price-row"><div class="cg-price"><span>Total do produto</span><strong data-price aria-live="polite" aria-atomic="true">Selecione a quantidade</strong><small data-tax><?php echo wp_kses_post($p->get_price_suffix()); ?></small></div>
            <label class="cg-quantity">Quantidade:<select data-quantity aria-label="Quantidade de unidades"><?php for($qty=1;$qty<=6;$qty++): ?><option value="<?php echo $qty; ?>"><?php echo $qty; ?></option><?php endfor; ?></select></label></div>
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
