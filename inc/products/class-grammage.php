<?php
if (!defined('ABSPATH')) exit;
require_once __DIR__.'/class-grammage-catalog.php';
require_once __DIR__.'/class-product-shipping.php';

/** Presentation families resolve real Woo products; cart quantity is never grams. */
final class CTWPML_Grammage {
    public const META = '_ctwpml_grammage';
    private static ?array $cart_snapshot = null;

    public static function init(): void {
        add_filter('woocommerce_product_data_tabs', [__CLASS__, 'tab']);
        add_action('woocommerce_product_data_panels', [__CLASS__, 'panel']);
        add_action('woocommerce_admin_process_product_object', [__CLASS__, 'save']);
        add_shortcode('checkout_ml_gramagem', [__CLASS__, 'shortcode']);
        add_action('wp', [__CLASS__, 'product_hook']);
        add_action('wp_ajax_ctwpml_grammage_add', [__CLASS__, 'ajax']);
        add_action('wp_ajax_nopriv_ctwpml_grammage_add', [__CLASS__, 'ajax']);
        add_action('woocommerce_checkout_create_order_line_item', [__CLASS__, 'order_item'], 10, 4);
        add_action('woocommerce_load_cart_from_session', [__CLASS__, 'snapshot'], 0);
        add_action('admin_enqueue_scripts', [__CLASS__, 'admin_assets']);
        add_filter('woocommerce_post_class', [__CLASS__, 'catalog_classes'], 10, 2);
        add_filter('woocommerce_product_add_to_cart_text', [__CLASS__, 'catalog_button'], 10, 2);
        add_filter('woocommerce_get_price_html', [__CLASS__, 'catalog_price'], 20, 2);
        add_action('woocommerce_before_shop_loop_item', [__CLASS__, 'catalog_assets'], 5);
        add_action('woocommerce_after_shop_loop_item_title', [__CLASS__, 'catalog_hint'], 11);
        add_filter('woocommerce_is_sold_individually', [__CLASS__, 'generated_multiplier'], 10, 2);
    }

    public static function snapshot(): void {
        if (($_REQUEST['action']??'')==='ctwpml_grammage_add' && self::$cart_snapshot===null && WC()->session) {
            self::$cart_snapshot=(array)WC()->session->get('cart',[]);
        }
    }

    public static function tab(array $tabs): array {
        $tabs['ctwpml_grammage'] = ['label'=>'Gramagem · ML', 'target'=>'ctwpml_grammage_data', 'class'=>['show_if_grouped'], 'priority'=>65];
        return $tabs;
    }

    public static function config($product): array {
        $value = $product ? $product->get_meta(self::META, true) : [];
        return array_replace(['enabled'=>false, 'replace'=>false, 'shipping_preview'=>true, 'vacuum_pack'=>0, 'unit'=>'', 'minimum_price'=>'', 'catalog_regular_price'=>'', 'bonus'=>0, 'rows'=>'', 'map'=>[], 'mode'=>is_array($value)&&!empty($value['map'])?'existing':'auto', 'digits'=>4, 'sku_basis'=>'delivered', 'minimum'=>4, 'minimum_basis'=>is_array($value)&&!empty($value['map'])?'purchased':'delivered', 'extra'=>'', 'packing'=>0, 'available'=>true], is_array($value) ? $value : []);
    }

    public static function admin_assets(): void {
        $screen=function_exists('get_current_screen')?get_current_screen():null;
        if (!$screen || $screen->post_type!=='product') return;
        wp_enqueue_script('ctwpml-grammage-admin',CHECKOUT_TABS_WP_ML_URL.'assets/js/product-grammage-admin.js',['jquery','wc-enhanced-select'],checkout_tabs_wp_ml_get_version(),true);
        wp_enqueue_style('ctwpml-grammage-admin',CHECKOUT_TABS_WP_ML_URL.'assets/css/product-grammage-admin.css',[],checkout_tabs_wp_ml_get_version());
    }

    public static function panel(): void {
        global $product_object;
        $c = self::config($product_object);
        echo '<div id="ctwpml_grammage_data" class="panel woocommerce_options_panel hidden"><div class="options_group">';
        wp_nonce_field('ctwpml_grammage_settings', 'ctwpml_grammage_nonce');
        woocommerce_wp_checkbox(['id'=>'ctwpml_grams_enabled','label'=>'Ativar seleção por gramagem','value'=>$c['enabled']?'yes':'no','description'=>'Marcado: habilita a roldana e o shortcode deste produto. Desmarcado: desativa o seletor.']);
        woocommerce_wp_checkbox(['id'=>'ctwpml_grams_replace','label'=>'Usar na página nativa','value'=>$c['replace']?'yes':'no','description'=>'Marcado: usa a roldana na página normal do produto. Para testar somente pelo shortcode, pode deixar desmarcado.']);
        echo '<input type="hidden" name="ctwpml_grams_presentation" value="1">';
        woocommerce_wp_checkbox(['id'=>'ctwpml_grams_shipping_preview','label'=>'Consultar frete antes da compra','value'=>$c['shipping_preview']?'yes':'no','description'=>'Abre a consulta opcional por CEP e mostra Flash/Correios neste produto. A cotação regional dura até 30 minutos; o checkout confirma o frete final. Desmarque para desativar somente esta camada.']);
        woocommerce_wp_text_input(['id'=>'ctwpml_grams_vacuum_pack','label'=>'Quantidade por pacote a vácuo (g)','value'=>$c['vacuum_pack'],'type'=>'number','custom_attributes'=>['min'=>'0','step'=>'1'],'description'=>'Informação visual. Use 2 se os produtos forem separados em pacotes a vácuo de 2 g; 0 para não informar embalagem. Não altera SKU, peso ou brinde.']);
        woocommerce_wp_select(['id'=>'ctwpml_grams_mode','label'=>'Como preparar os tamanhos','value'=>$c['mode'],'options'=>['auto'=>'Criar tamanhos automaticamente','existing'=>'Usar produtos que já existem'],'description'=>'Automático prepara os tamanhos ao salvar. Produtos existentes permite pesquisar e escolher cada produto.']);
        woocommerce_wp_text_input(['id'=>'ctwpml_grams_unit','label'=>'Preço por grama comprada','value'=>$c['unit'],'data_type'=>'price','description'=>'Preço dos tamanhos = gramas comprados × este valor. No modo automático, salvar atualiza somente os produtos gerados por este módulo.']);
        woocommerce_wp_text_input(['id'=>'ctwpml_grams_minimum_price','label'=>'Preço atual do mínimo (cobrado)','value'=>$c['minimum_price'],'data_type'=>'price','description'=>'Opcional. É o preço cobrado pelo tamanho mínimo e exibido após A partir de na Home. Ex.: 4 g por 110,00. Vazio usa gramas × preço por grama. Tamanhos maiores mantêm essa regra. Produtos associados manualmente precisam ter o mesmo preço no cadastro.']);
        woocommerce_wp_text_input(['id'=>'ctwpml_grams_catalog_regular_price','label'=>'Preço anterior do mínimo (riscado)','value'=>$c['catalog_regular_price'],'data_type'=>'price','description'=>'Opcional, somente para exibição na Home/listagem. Ex.: anterior 147,00 e atual 110,00. Aparece riscado apenas se for maior que o preço atual do mesmo tamanho mínimo. Deixe vazio para não mostrar. Não muda o valor cobrado, SKU ou cupom.']);
        woocommerce_wp_text_input(['id'=>'ctwpml_grams_bonus','label'=>'Brinde por embalagem (g)','value'=>$c['bonus'],'type'=>'number','custom_attributes'=>['min'=>'0','step'=>'1'],'description'=>'0 = sem brinde. Exemplo: 4 g comprados + 2 g de brinde = 6 g entregues; o cliente paga somente os 4 g.']);
        woocommerce_wp_text_input(['id'=>'ctwpml_grams_minimum','label'=>'Pedido mínimo (g)','value'=>$c['minimum'],'type'=>'number','custom_attributes'=>['min'=>'2','step'=>'2']]);
        woocommerce_wp_select(['id'=>'ctwpml_grams_minimum_basis','label'=>'O mínimo considera','value'=>$c['minimum_basis'],'options'=>['delivered'=>'O que o cliente recebe (compra + brinde)','purchased'=>'O que o cliente paga (sem brinde)'],'description'=>'Com mínimo 4 e brinde 2: recebe permite comprar 2 + ganhar 2; paga exige comprar 4 + ganhar 2. Sem brinde, as opções dão o mesmo resultado.']);
        echo '<div data-grams-auto>';
        woocommerce_wp_text_input(['id'=>'ctwpml_grams_digits','label'=>'Dígitos do sufixo','value'=>$c['digits'],'type'=>'number','custom_attributes'=>['min'=>'2','max'=>'8','step'=>'1'],'description'=>'4 dígitos: 0004, 0006, 0010. Prefixo = SKU deste agrupado, no campo Inventário. Não corta quantidades maiores.']);
        woocommerce_wp_select(['id'=>'ctwpml_grams_sku_basis','label'=>'Quantidade no SKU','value'=>$c['sku_basis'],'options'=>['delivered'=>'O que o cliente recebe (compra + brinde)','purchased'=>'O que o cliente paga (sem brinde)'],'description'=>'Define apenas o número no final do código. Exemplo: compra de 4 g com brinde 2 usa 0006 em recebe ou 0004 em paga. Não muda o preço.']);
        woocommerce_wp_text_input(['id'=>'ctwpml_grams_extra','label'=>'Outras gramagens compradas','value'=>$c['extra'],'description'=>'Opcional. Sugestões até 30 g são preparadas ao salvar. Para outros tamanhos: 34, 40, 50. Não é preciso escrever SKUs.']);
        woocommerce_wp_text_input(['id'=>'ctwpml_grams_packing','label'=>'Peso da embalagem (g)','value'=>$c['packing'],'type'=>'number','custom_attributes'=>['min'=>'0','step'=>'1'],'description'=>'Somado ao total entregue para o peso de frete dos produtos gerados.']);
        woocommerce_wp_checkbox(['id'=>'ctwpml_grams_available','label'=>'Liberar compra dos tamanhos','value'=>$c['available']?'yes':'no','description'=>'Marcado: salva os tamanhos gerados como disponíveis. Desmarcado: salva como FORA DE ESTOQUE e bloqueia adicionar ao carrinho. Clique Atualizar para aplicar.']);
        echo '<div class="cga-preview" aria-live="polite"><strong>Prévia antes de salvar</strong><p data-grams-preview-note></p><div class="cga-scroll"><table><thead><tr><th>Comprado</th><th>Brinde</th><th>Entregue</th><th>SKU novo</th><th>Preço</th></tr></thead><tbody data-grams-preview></tbody></table></div><p>Ao salvar, prepara produtos simples ocultos no catálogo. Reutiliza os tamanhos já gerados por este módulo; nunca sobrescreve outro produto que tenha o mesmo SKU. Os produtos antigos continuam cadastrados.</p></div></div>';
        echo '<div data-grams-existing><p class="form-field">Escolha a quantidade comprada e pesquise o produto correspondente. O SKU é lido automaticamente do produto selecionado.</p><div class="cga-links"><table><thead><tr><th>Comprado (g)</th><th>Produto existente</th><th>Ação</th></tr></thead><tbody data-grams-links>';
        $links=$c['map']?:array_fill_keys(range(4,30,2),['id'=>0]);
        foreach ($links as $g=>$row) {
            $child=!empty($row['id'])?wc_get_product($row['id']):false;
            echo '<tr><td><input type="number" min="2" step="2" class="cga-grams" name="ctwpml_grams_links['.esc_attr($g).'][grams]" value="'.esc_attr($g).'" aria-label="Gramas comprados"></td><td><select class="wc-product-search cga-product" name="ctwpml_grams_links['.esc_attr($g).'][product]" data-placeholder="Pesquisar por nome, ID ou SKU" data-action="woocommerce_json_search_products" data-allow_clear="true" aria-label="Produto existente">';
            if($child)echo '<option value="'.esc_attr($child->get_id()).'" selected>'.esc_html($child->get_name().' — '.$child->get_sku().' (#'.$child->get_id().')').'</option>';
            echo '</select></td><td><button type="button" class="button" data-grams-remove>Remover linha</button></td></tr>';
        }
        echo '</tbody></table><button type="button" class="button" data-grams-link-add>Adicionar gramagem</button></div></div>';
        echo self::saved_status($product_object);
        echo '<p class="form-field"><strong>Teste completo:</strong> <code>[checkout_ml_gramagem produto="'.esc_html($product_object ? $product_object->get_id() : 0).'"]</code><br>Somente seletor: <code>[checkout_ml_gramagem produto="ID" layout="seletor"]</code>. Use uma instalação de homologação para testar compras.</p></div></div>';
    }

    /** Read-only diagnostics: distinguish actual persisted readiness from the calculation preview. */
    public static function saved_status($parent): string {
        $c=self::config($parent); $ready=0; $rows='';
        foreach ($c['map'] as $g=>$row) {
            try { self::resolve($parent->get_id(),(string)$g); $status='Disponível para adicionar ao carrinho'; $ready++; }
            catch (DomainException $e) { $status=$e->getMessage(); }
            $rows.='<tr><td>'.esc_html($g).' g</td><td>'.esc_html($row['sku']).'</td><td>'.esc_html($status).'</td></tr>';
        }
        $total=count($c['map']);
        $out='<div class="cga-saved" data-saved-ready="'.esc_attr($ready).'"><strong>Estado salvo no produto</strong><p>Seletor '.($c['enabled']?'ativado':'desativado').'. '.esc_html($total).' tamanhos preparados; '.esc_html($ready).' disponíveis para compra.</p>';
        if (!$c['enabled']) $out.='<p class="cga-warning">Marque Ativar seleção por gramagem e clique Atualizar para habilitar este produto.</p>';
        elseif (!$total) $out.='<p class="cga-warning">A prévia é apenas um cálculo. Clique Atualizar para preparar e vincular os tamanhos.</p>';
        elseif (!$ready && $c['mode']==='auto' && !$c['available']) $out.='<p class="cga-warning">A compra foi salva como bloqueada: os tamanhos foram preparados sem disponibilidade. Marque Liberar compra dos tamanhos e clique Atualizar.</p>';
        if ($rows) $out.='<details><summary>Conferir situação de cada tamanho</summary><div class="cga-scroll"><table><thead><tr><th>Comprado</th><th>SKU salvo</th><th>Resultado da validação</th></tr></thead><tbody>'.$rows.'</tbody></table></div></details>';
        return $out.'<p>Esse diagnóstico lê os dados salvos. Alterar os campos acima ou visualizar a prévia não atualiza o estoque até salvar o produto.</p></div>';
    }

    public static function grams($value, int $minimum=4): int {
        if (!is_scalar($value) || !preg_match('/^[0-9]{1,9}$/D', (string)$value)) throw new DomainException('Escolha uma quantidade inteira, de 2 em 2 gramas, a partir de '.$minimum.' g.', 422);
        $g = (int)$value;
        if ($g < $minimum || $g % 2) throw new DomainException('Escolha uma quantidade de 2 em 2 gramas, a partir de '.$minimum.' g.', 422);
        return $g;
    }

    /** Explicit suffixes, never guess padding or the existing promotion's SKU grammar. */
    public static function parse(string $rows, string $prefix, int $family, int $minimum=4): array {
        if (strlen($rows)>16000) throw new DomainException('Mapeamento muito extenso. Divida a configuração.', 422);
        $map=[]; $used=[];
        foreach (preg_split('/\R/', trim($rows)) as $line) {
            if (trim($line)==='') continue;
            $parts=explode('=', $line, 2);
            if (count($parts)!==2) throw new DomainException('Use uma linha por tamanho: gramas=sufixo ou gramas=@SKU completo.',422);
            $g=self::grams(trim($parts[0]),$minimum); $suffix=trim($parts[1]);
            $sku=str_starts_with($suffix,'@')?substr($suffix,1):$prefix.$suffix;
            if ($suffix==='' || $sku==='' || strlen($sku)>100 || preg_match('/[\x00-\x1f<>]/',$sku) || isset($map[$g])) throw new DomainException('SKU vazio, inválido ou gramagem repetida.',422);
            $id=(int)wc_get_product_id_by_sku($sku); $child=$id?wc_get_product($id):false;
            if (!$child || $id===$family || !$child->is_type('simple') || $child->get_status()!=='publish' || (string)$child->get_sku()!==$sku || isset($used[$id])) throw new DomainException('Cada gramagem precisa de um produto simples publicado com SKU exato e exclusivo no mapeamento: '.$g.' g.',422);
            if (!current_user_can('edit_post',$id)) throw new DomainException('Você precisa de permissão para editar os produtos filhos desta família.',403);
            $owner=(int)$child->get_meta('_ctwpml_grammage_family',true);
            if ($owner && $owner!==$family) throw new DomainException('Um SKU já está associado a outra família. Não reutilize o mesmo filho entre famílias.',422);
            $map[$g]=['id'=>$id,'sku'=>$sku]; $used[$id]=true;
        }
        ksort($map,SORT_NUMERIC);
        if (!$map) throw new DomainException('Cadastre pelo menos uma gramagem e seu SKU existente.',422);
        return $map;
    }

    private static function price_matches($child, array $c, int $g): bool {
        $places=wc_get_price_decimals();
        return $c['unit']!=='' && (float)$c['unit']>0 && $child->get_price()!=='' &&
            CTWPML_Grammage_Catalog::price($c,$g)===wc_format_decimal($child->get_price(),$places);
    }

    public static function save($product): void {
        if (!isset($_POST['ctwpml_grammage_nonce']) || !is_string($_POST['ctwpml_grammage_nonce']) || !wp_verify_nonce(wp_unslash($_POST['ctwpml_grammage_nonce']),'ctwpml_grammage_settings') || !current_user_can('edit_post',$product->get_id())) return;
        $old=self::config($product);
        if (!$product->is_type('grouped')) return;
        $enabled=isset($_POST['ctwpml_grams_enabled']);
        if (!$enabled) { $old['enabled']=false; $product->update_meta_data(self::META,$old); return; }
        try {
            $unit=wc_format_decimal(is_string($_POST['ctwpml_grams_unit']??null)?wp_unslash($_POST['ctwpml_grams_unit']):'',4);
            $raw_bonus=$_POST['ctwpml_grams_bonus']??'0';
            if (!is_scalar($raw_bonus) || !preg_match('/^\d{1,6}$/D',(string)$raw_bonus)) throw new DomainException('Informe um brinde inteiro a partir de zero.',422);
            $mode=($_POST['ctwpml_grams_mode']??'existing')==='auto'?'auto':'existing';
            $new=array_replace($old,['enabled'=>true,'replace'=>isset($_POST['ctwpml_grams_replace']),'unit'=>$unit,'bonus'=>(int)$raw_bonus,'mode'=>$mode]);
            if (isset($_POST['ctwpml_grams_presentation'])) {
                $new['shipping_preview']=isset($_POST['ctwpml_grams_shipping_preview']);
                $pack=$_POST['ctwpml_grams_vacuum_pack']??'0';
                if (!is_string($pack)||!preg_match('/^\d{1,6}$/D',$pack)) throw new DomainException('Informe a quantidade por pacote ou 0 para não exibir.',422);
                $new['vacuum_pack']=(int)$pack;
            }
            if (array_key_exists('ctwpml_grams_minimum_price',$_POST)) {
                if (!is_string($_POST['ctwpml_grams_minimum_price'])) throw new DomainException('Informe um preço fixo mínimo válido ou deixe vazio.',422);
                $fixed=trim(wp_unslash($_POST['ctwpml_grams_minimum_price']));
                if ($fixed!=='' && !preg_match('/^\d{1,12}(?:[.,]\d{1,6})?$/D',$fixed)) throw new DomainException('Informe o preço fixo mínimo sem separador de milhar, por exemplo 110,00.',422);
                $new['minimum_price']=$fixed===''?'':wc_format_decimal(str_replace(',','.',$fixed),wc_get_price_decimals());
                if ($fixed!=='' && (!is_finite((float)$new['minimum_price']) || (float)$new['minimum_price']<=0)) throw new DomainException('O preço fixo do tamanho mínimo precisa ser maior que zero.',422);
            }
            if (array_key_exists('ctwpml_grams_catalog_regular_price',$_POST)) {
                $reference=$_POST['ctwpml_grams_catalog_regular_price'];
                if (!is_string($reference)) throw new DomainException('Informe um preço anterior válido ou deixe vazio.',422);
                $reference=trim(wp_unslash($reference));
                if ($reference!==''&&!preg_match('/^\d{1,12}(?:[.,]\d{1,6})?$/D',$reference)) throw new DomainException('Informe o preço anterior sem separador de milhar, por exemplo 147,00.',422);
                $new['catalog_regular_price']=$reference===''?'':wc_format_decimal(str_replace(',','.',$reference),wc_get_price_decimals());
                if ($reference!==''&&(!is_finite((float)$new['catalog_regular_price'])||(float)$new['catalog_regular_price']<=0)) throw new DomainException('O preço anterior precisa ser maior que zero.',422);
            }
            if (isset($_POST['ctwpml_grams_minimum'])) {
                $new=CTWPML_Grammage_Catalog::settings($_POST,$new); $new['mode']=$mode;
            } elseif ($mode==='existing') $new['minimum_basis']='purchased'; // Legacy map submissions used purchased grams.
            $minimum=CTWPML_Grammage_Catalog::minimum($new);
            if ($mode==='auto') $map=CTWPML_Grammage_Catalog::prepare($product,$new);
            else {
                $rows=is_string($_POST['ctwpml_grams_rows']??null)?sanitize_textarea_field(wp_unslash($_POST['ctwpml_grams_rows'])):'';
                if (isset($_POST['ctwpml_grams_links'])) {
                    if (!is_array($_POST['ctwpml_grams_links']) || count($_POST['ctwpml_grams_links'])>150) throw new DomainException('Lista de produtos inválida.',422);
                    $lines=[];
                    foreach ($_POST['ctwpml_grams_links'] as $link) {
                        if (!is_array($link)) throw new DomainException('Associação inválida.',422);
                        if (empty($link['product'])) continue;
                        $g=self::grams($link['grams']??null,$minimum); $id=$link['product'];
                        if (!is_scalar($id) || !preg_match('/^[1-9]\d{0,9}$/D',(string)$id)) throw new DomainException('Produto inválido na associação.',422);
                        $child=wc_get_product((int)$id); if (!$child) throw new DomainException('Um produto selecionado não existe mais.',422);
                        $lines[]=$g.'=@'.$child->get_sku();
                    }
                    $rows=implode("\n",$lines);
                }
                $map=self::parse($rows,(string)$product->get_sku(),$product->get_id(),$minimum);
                $new['rows']=$rows;
            }
            foreach ($map as $g=>$row) if (!self::price_matches(wc_get_product($row['id']),$new,(int)$g)) throw new DomainException('O preço nativo do SKU de '.$g.' g deve ser '.CTWPML_Grammage_Catalog::price($new,(int)$g).', conforme a regra configurada. Ajuste o produto filho e salve novamente.',422);
            $new['map']=$map;
            // Ownership is only for audit metadata; native cart identity remains untouched.
            $ids=array_column($map,'id');
            foreach ($old['map'] as $row) if (!in_array($row['id'],$ids,true)) {
                $p=wc_get_product($row['id']);
                if ($p && current_user_can('edit_post',$p->get_id()) && $p->get_meta('_ctwpml_grammage_generated',true)!=='yes' && (int)$p->get_meta('_ctwpml_grammage_family',true)===$product->get_id()) { $p->delete_meta_data('_ctwpml_grammage_family'); $p->save_meta_data(); }
            }
            foreach ($ids as $id) { $p=wc_get_product($id); $p->update_meta_data('_ctwpml_grammage_family',$product->get_id()); $p->save_meta_data(); }
            $product->set_children(array_values(array_unique($ids)));
            $product->update_meta_data(self::META,$new);
        } catch (DomainException $e) { WC_Admin_Meta_Boxes::add_error('Gramagem: '.$e->getMessage().' A configuração anterior foi preservada.'); }
    }

    private static function family(int $id) {
        $p=wc_get_product($id);
        if (!$p || !$p->is_type('grouped') || ($p->get_status()!=='publish' && !current_user_can('edit_post',$id)) || !self::config($p)['enabled']) throw new DomainException('Seleção de gramagem indisponível para este produto.',404);
        return $p;
    }

    public static function resolve(int $family, $grams): array {
        $parent=self::family($family); $c=self::config($parent); $g=self::grams($grams,CTWPML_Grammage_Catalog::minimum($c)); $row=$c['map'][$g]??null;
        $child=$row?wc_get_product((int)$row['id']):false;
        if (!$child || !$child->is_type('simple') || $child->get_status()!=='publish' || (string)$child->get_sku()!==$row['sku'] || (int)$child->get_meta('_ctwpml_grammage_family',true)!==$family || !in_array($child->get_id(),$parent->get_children(),true)) throw new DomainException('Esta gramagem ainda não está cadastrada. Escolha outro tamanho disponível.',422);
        if (!$child->is_purchasable()) throw new DomainException('Este tamanho não está liberado para compra no momento.',409);
        if (!$child->is_in_stock() || !$child->has_enough_stock(1)) throw new DomainException('Este tamanho está fora de estoque no momento.',409);
        if (!self::price_matches($child,$c,$g)) throw new DomainException('O preço mudou. A loja precisa revisar esta gramagem antes da compra.',409);
        return [$child,$c,$g];
    }

    /** Pure Woo identity: recovery links and existing webhook SKU consumers keep working. */
    public static function quantity($value): int {
        if ((!is_string($value) && !is_int($value)) || !preg_match('/^[1-6]$/D',(string)$value)) throw new DomainException('Escolha uma quantidade de 1 a 6 unidades.',422);
        return (int)$value;
    }

    public static function generated_multiplier(bool $sold, $product): bool {
        if (!$sold || $product->get_meta('_ctwpml_grammage_generated',true)!=='yes') return $sold;
        $parent=wc_get_product((int)$product->get_meta('_ctwpml_grammage_family',true));
        return $parent && self::cart_grams($product,1)!==null ? false : $sold;
    }

    public static function add(int $family, $grams, bool $replace=false, $quantity=null): array {
        $wanted=$quantity===null?null:self::quantity($quantity);
        [$child,$c,$g]=self::resolve($family,$grams); $cart=WC()->cart;
        $key=$cart->generate_cart_id($child->get_id(),0,[],[]);
        $existing=$cart->find_product_in_cart($key); $other=[];
        foreach ($cart->get_cart() as $k=>$line) if (!$line['variation_id'] && in_array((int)$line['product_id'],array_column($c['map'],'id'),true) && $k!==$existing) $other[]=$k;
        if ($other && !$replace) throw new DomainException('Você já tem outra gramagem deste produto no carrinho. Deseja trocar pela seleção atual?',409);
        $wanted=$wanted??($existing?(int)($cart->get_cart()[$existing]['quantity']??1):1);
        if (!$child->has_enough_stock($wanted) || ($wanted>1 && $child->is_sold_individually())) throw new DomainException('Esta quantidade de unidades não está disponível. Escolha uma quantidade menor.',409);
        // Never delete a previous selection before Woo accepts the new product/extension validation.
        if (!$existing) {
            if (!apply_filters('woocommerce_add_to_cart_validation',true,$child->get_id(),$wanted)) throw new DomainException('Este produto não pôde ser adicionado. Confira as opções ou fale com a loja.',409);
            $before=$cart->get_cart();
            $existing=$cart->add_to_cart($child->get_id(),$wanted);
            if (!$existing) throw new DomainException('Não foi possível adicionar. Confira a disponibilidade e tente novamente.',409);
            $line=$cart->get_cart()[$existing]??[];
            if ($existing!==$key || (float)($line['quantity']??0)!==(float)$wanted) {
                if (isset($before[$existing])) $cart->set_quantity($existing,$before[$existing]['quantity'],false);
                else $cart->remove_cart_item($existing);
                throw new DomainException('Este produto usa opções ou quantidades adicionais incompatíveis com o seletor. Use sua página original ou fale com a loja.',409);
            }
        } elseif ((int)$cart->get_cart()[$existing]['quantity']!==$wanted) {
            $beforeCart=$cart->get_cart();$before=$beforeCart[$existing];
            if (!apply_filters('woocommerce_update_cart_validation',true,$existing,$before,$wanted)) throw new DomainException('Não foi possível alterar a quantidade deste produto.',409);
            try {
                $accepted=$cart->set_quantity($existing,$wanted,false);
                if ($accepted===false || (float)($cart->get_cart()[$existing]['quantity']??0)!==(float)$wanted) throw new RuntimeException('Quantity rejected');
            } catch (Throwable $e) {
                $cart->set_cart_contents($beforeCart);
                $cart->set_session();
                throw new DomainException('Não foi possível alterar a quantidade. A seleção anterior foi mantida.',409);
            }
        }
        foreach ($other as $k) $cart->remove_cart_item($k);
        $cart->calculate_totals(); $cart->set_session();
        $qty=(float)($cart->get_cart()[$existing]['quantity']??1);
        return ['message'=>'Seleção no carrinho.','product_id'=>$child->get_id(),'grams'=>$g,'quantity'=>(int)$qty,'grams_total'=>($g+(int)$c['bonus'])*(int)$qty,'cart_url'=>wc_get_cart_url(),'checkout_url'=>wc_get_checkout_url()];
    }

    public static function ajax(): void {
        nocache_headers();
        if (($_SERVER['REQUEST_METHOD']??'')!=='POST' || !check_ajax_referer('ctwpml_grammage','nonce',false)) wp_send_json_error(['message'=>'Recarregue esta página para continuar.'],403);
        $origin=$_SERVER['HTTP_ORIGIN']??($_SERVER['HTTP_REFERER']??'');
        $same=is_string($origin);
        foreach ([PHP_URL_SCHEME,PHP_URL_HOST,PHP_URL_PORT] as $part) if (!$same || wp_parse_url($origin,$part)!==wp_parse_url(home_url(),$part)) $same=false;
        if (!$same) wp_send_json_error(['message'=>'Origem inválida.'],403);
        if (!function_exists('WC')) wp_send_json_error(['message'=>'WooCommerce indisponível.'],503);
        wc_load_cart();
        if (!WC()->session || !WC()->cart) wp_send_json_error(['message'=>'Carrinho indisponível.'],503);
        WC()->cart->get_cart();
        WC()->session->set_customer_session_cookie(true);
        global $wpdb;
        $lock='ctwpml_grams_'.substr(hash('sha256',(string)WC()->session->get_customer_id()),0,32);
        if ((int)$wpdb->get_var($wpdb->prepare('SELECT GET_LOCK(%s, 3)',$lock))!==1) wp_send_json_error(['message'=>'Aguarde a inclusão anterior e tente novamente.'],409);
        $data=[]; $status=200;
        try {
            // Fail closed on a stale parallel request rather than overwriting its newer cart.
            $session=WC()->session;
            $stored=method_exists($session,'get_session_data_from_storage')?$session->get_session_data_from_storage():$session->get_session($session->get_customer_id(),[]);
            if (is_array($stored) && array_key_exists('cart',$stored) && maybe_unserialize($stored['cart'])!==(self::$cart_snapshot??$session->get('cart',[]))) {
                remove_action('shutdown',[$session,'save_data'],20);
                throw new DomainException('O carrinho mudou em outra aba. Recarregue esta página antes de adicionar.',409);
            }
            $bucket='ctwpml_grams_'.substr(hash('sha256',$lock.floor(time()/60)),0,32); $count=(int)get_transient($bucket);
            if ($count>=30) throw new DomainException('Aguarde um minuto antes de tentar novamente.',429);
            set_transient($bucket,$count+1,60);
            $id=$_POST['product']??null;
            if (!is_scalar($id) || !preg_match('/^[1-9]\d{0,9}$/D',(string)$id)) throw new DomainException('Produto inválido.',422);
            $data=self::add((int)$id,$_POST['grams']??null,($_POST['replace']??'')==='1',array_key_exists('quantity',$_POST)?self::quantity($_POST['quantity']):null);
            WC()->session->save_data();
            $level=ob_get_level(); ob_start();
            try { woocommerce_mini_cart(); $mini=ob_get_contents(); }
            finally { while (ob_get_level()>$level) ob_end_clean(); }
            $data['fragments']=apply_filters('woocommerce_add_to_cart_fragments',['div.widget_shopping_cart_content'=>'<div class="widget_shopping_cart_content">'.$mini.'</div>']);
            $data['cart_hash']=WC()->cart->get_cart_hash();
        } catch (DomainException $e) { $status=$e->getCode()?:422; $data=['message'=>$e->getMessage(),'replace_required'=>str_starts_with($e->getMessage(),'Você já tem outra gramagem')]; }
        catch (Throwable $e) { $status=500; $data=['message'=>'Não foi possível atualizar o carrinho. Confira seu carrinho antes de tentar novamente.']; }
        finally { $wpdb->get_var($wpdb->prepare('SELECT RELEASE_LOCK(%s)',$lock)); }
        if ($status!==200) wp_send_json_error($data,$status);
        if (function_exists('ctwpml_write_isolated_debug_log')) ctwpml_write_isolated_debug_log('info','GRAMMAGE_ADDED product_id='.(int)$data['product_id'].' grams='.(int)$data['grams'].' quantity='.(int)$data['quantity']);
        wp_send_json_success($data);
    }

    public static function product_hook(): void {
        if (!function_exists('is_product') || !is_product()) return;
        $p=wc_get_product(get_queried_object_id()); $c=self::config($p);
        if ($p && $p->is_type('grouped') && $c['enabled'] && $c['replace']) {
            remove_action('woocommerce_grouped_add_to_cart','woocommerce_grouped_add_to_cart',30);
            add_action('woocommerce_grouped_add_to_cart',static function() use ($p) { echo self::shortcode(['produto'=>$p->get_id(),'layout'=>'seletor']); },30);
        }
    }

    private static function catalog_family($product): bool {
        return $product && $product->is_type('grouped') && self::config($product)['enabled'];
    }

    public static function catalog_classes(array $classes, $product): array {
        if (self::catalog_family($product)) $classes[]='ctwpml-grams-card';
        return $classes;
    }

    public static function catalog_button(string $text, $product): string {
        return self::catalog_family($product)?'Escolher quantidade (g)':$text;
    }

    public static function catalog_price(string $html, $product): string {
        if (!self::catalog_family($product)) return $html;
        if (function_exists('is_admin')&&is_admin()&&(!function_exists('wp_doing_ajax')||!wp_doing_ajax())) return $html;
        if (function_exists('is_product')&&is_product()&&(!function_exists('doing_action')||!doing_action('woocommerce_after_shop_loop_item_title'))) return $html;
        $c=self::config($product);$best=null;$size=0;$child=null;
        foreach ($c['map'] as $grams=>$row) try {
            [$candidate]=self::resolve($product->get_id(),(string)$grams);
            $price=(float)wc_get_price_to_display($candidate);
            if ($best===null||$price<$best) {$best=$price;$child=$candidate;$size=(int)$grams;}
        } catch (DomainException $error) { /* Do not advertise an unavailable size. */ }
        if ($best===null) return '<span class="cg-catalog-from">Indisponível</span>';
        $before='';
        if ($size===CTWPML_Grammage_Catalog::minimum($c)&&$c['catalog_regular_price']!=='') {
            $reference=(float)wc_get_price_to_display($child,['price'=>(float)$c['catalog_regular_price']]);
            if ($reference>$best) $before='<del class="cg-catalog-before" aria-label="Preço anterior do tamanho mínimo">'.wc_price($reference).'</del> ';
        }
        return '<span class="cg-catalog-from">A partir de</span> '.$before.'<ins class="cg-catalog-current" aria-label="Preço atual a partir de">'.wc_price($best).'</ins>';
    }

    public static function catalog_assets(): void {
        global $product;
        if (!self::catalog_family($product)) return;
        wp_enqueue_style('ctwpml-grammage-catalog',CHECKOUT_TABS_WP_ML_URL.'assets/css/product-grammage-catalog.css',[],checkout_tabs_wp_ml_get_version());
        // A shortcode/product loop can render after wp_head. Never print inside post_class.
        if (!wp_style_is('ctwpml-grammage-catalog','done')) wp_print_styles('ctwpml-grammage-catalog');
    }

    public static function catalog_hint(): void {
        global $product;
        if (!self::catalog_family($product)) return;
        $c=self::config($product);
        echo '<span class="cg-catalog-hint">Escolha sua quantidade · a partir de '.esc_html(CTWPML_Grammage_Catalog::minimum($c)).' g</span>';
    }

    /** Delivered grams for this native cart line; never infer from SKU digits or shipping weight. */
    public static function cart_grams($child, int $quantity): ?int {
        if (!$child || $quantity<1) return null;
        $family=(int)$child->get_meta('_ctwpml_grammage_family',true);
        $parent=$family?wc_get_product($family):false;
        if (!$parent || !$parent->is_type('grouped') || !in_array($child->get_id(),$parent->get_children(),true)) return null;
        $c=self::config($parent);
        foreach ($c['map'] as $grams=>$row) {
            if ((int)$row['id']===$child->get_id() && (string)$row['sku']===(string)$child->get_sku()) {
                return ((int)$grams+max(0,(int)$c['bonus']))*$quantity;
            }
        }
        return null;
    }

    /** Preview queries can point at the Elementor template rather than its selected product. */
    private static function shortcode_product_id(): int {
        $id = absint(get_queried_object_id());
        // Keep the established public-page contract; never read a preview ID from the URL.
        if (!class_exists('Elementor\\Plugin', false)) return $id;
        $elementor = \Elementor\Plugin::$instance;
        if (!$elementor) return $id;
        $preview = isset($elementor->preview) && $elementor->preview->is_preview_mode();
        $editor = isset($elementor->editor) && $elementor->editor->is_edit_mode();
        if ((!$preview && !$editor) || !isset($elementor->documents)) return $id;
        $documents = $elementor->documents;
        $document = $documents->get_current();
        if (!$document && $id && method_exists($documents, 'get_doc_or_auto_save')) $document = $documents->get_doc_or_auto_save($id);
        if (!$document || !method_exists($document, 'get_preview_as_query_args') ||
            !method_exists($document, 'get_main_id') || !current_user_can('edit_post', $document->get_main_id())) return $id;
        $args = $document->get_preview_as_query_args();
        if (($args['post_type'] ?? '') !== 'product') return $id;
        // An explicitly selected preview product is authoritative, even if disabled.
        if (!empty($args['p'])) return absint($args['p']);
        if ($id && wc_get_product($id)) return $id;
        $post_id = absint(get_the_ID());
        if ($post_id && wc_get_product($post_id)) return $post_id;
        global $product;
        return $product instanceof \WC_Product ? $product->get_id() : $id;
    }

    public static function shortcode($atts=[]): string {
        if (!function_exists('wc_get_product')) return '';
        $a=shortcode_atts(['produto'=>'','layout'=>'pagina'],$atts,'checkout_ml_gramagem');
        $id=$a['produto']===''?self::shortcode_product_id():absint($a['produto']);
        try { $p=self::family($id); } catch (DomainException $e) { return '<p class="ctwpml-grams-unavailable">'.esc_html($e->getMessage()).'</p>'; }
        $c=self::config($p); $options=[];
        foreach ($c['map'] as $g=>$row) {
            try {
                [$child]=self::resolve($p->get_id(),(string)$g);
                $totals=[];
                for ($qty=1;$qty<=6;$qty++) if ($child->has_enough_stock($qty) && ($qty===1 || !$child->is_sold_individually())) $totals[$qty]=html_entity_decode(wp_strip_all_tags(wc_price(wc_get_price_to_display($child,['qty'=>$qty]))),ENT_QUOTES,'UTF-8');
                $options[$g]=['price'=>$totals[1],'totals'=>$totals,'available'=>true];
            }
            catch (DomainException $e) { $options[$g]=['available'=>false,'reason'=>$e->getMessage()]; }
        }
        $version=checkout_tabs_wp_ml_get_version();
        wp_enqueue_style('ctwpml-grammage',CHECKOUT_TABS_WP_ML_URL.'assets/css/product-grammage.css',[],$version);
        wp_enqueue_script('ctwpml-grammage',CHECKOUT_TABS_WP_ML_URL.'assets/js/product-grammage.js',['jquery','wc-cart-fragments'],$version,true);
        if ($c['shipping_preview']) wp_enqueue_script('ctwpml-product-shipping',CHECKOUT_TABS_WP_ML_URL.'assets/js/product-shipping.js',['ctwpml-grammage'],$version,true);
        ob_start();
        // Shortcodes can be rendered by Elementor after wp_head. Print late CSS once as well.
        if (!wp_style_is('ctwpml-grammage','done')) wp_print_styles('ctwpml-grammage');
        $full=$a['layout']!=='seletor';
        $config=['product'=>$p->get_id(),'bonus'=>(int)$c['bonus'],'pack'=>(int)$c['vacuum_pack'],'min'=>CTWPML_Grammage_Catalog::minimum($c),'options'=>$options,'ajax'=>admin_url('admin-ajax.php'),'nonce'=>wp_create_nonce('ctwpml_grammage'),'quote'=>$c['shipping_preview']?['nonce'=>wp_create_nonce('ctwpml_product_quote'),'version'=>$version,'ttl'=>CTWPML_Product_Shipping::TTL,'scope'=>substr(hash('sha256',function_exists('checkout_tabs_wp_ml_get_webhook_url')?checkout_tabs_wp_ml_get_webhook_url():home_url('/')),0,16),'dispatch'=>CTWPML_Product_Shipping::dispatch()]:false];
        include CHECKOUT_TABS_WP_ML_DIR.'templates/product-grammage.php';
        return ob_get_clean();
    }

    public static function order_item($item, $key, $values, $order): void {
        $child=$values['data']??null; if (!$child) return;
        $family=(int)$child->get_meta('_ctwpml_grammage_family',true); if (!$family) return;
        $p=wc_get_product($family); $c=self::config($p);
        foreach ($c['map'] as $g=>$row) if ((int)$row['id']===$child->get_id() && $row['sku']===(string)$child->get_sku()) {
            $item->add_meta_data('Gramas comprados',(int)$g,true);
            $item->add_meta_data('Brinde (g)',(int)$c['bonus'],true);
            $item->add_meta_data('Gramas entregues',(int)$g+(int)$c['bonus'],true);
            $item->add_meta_data('_ctwpml_grammage_sku',(string)$child->get_sku(),true);
            $item->add_meta_data('_ctwpml_grammage_family',$family,true);
            break;
        }
    }
}
CTWPML_Grammage::init();
