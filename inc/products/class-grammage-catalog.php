<?php
if (!defined('ABSPATH')) exit;

/** Administrative preparation only. Scrolling/public cart requests never create products. */
final class CTWPML_Grammage_Catalog {
    public static function numbers($raw): array {
        if (!is_string($raw) || strlen($raw)>2000) throw new DomainException('Informe as gramagens adicionais separadas por vírgula.',422);
        $out=[];
        foreach (preg_split('/[\s,;]+/',trim($raw),-1,PREG_SPLIT_NO_EMPTY) as $value) $out[]=CTWPML_Grammage::grams($value,2);
        if (count($out)>100) throw new DomainException('Prepare até 100 tamanhos adicionais por vez.',422);
        return array_values(array_unique($out));
    }

    public static function minimum(array $c): int {
        $base=(int)($c['minimum']??4);
        if (($c['minimum_basis']??'purchased')==='delivered') $base-=(int)$c['bonus'];
        return max(2,(int)(ceil($base/2)*2));
    }

    /** Native per-unit price; the optional override applies only to the first size. */
    public static function price(array $c,int $grams): string {
        $fixed=(string)($c['minimum_price']??'');
        return wc_format_decimal($fixed!=='' && $grams===self::minimum($c)?$fixed:(float)$c['unit']*$grams,wc_get_price_decimals());
    }

    public static function sku(string $prefix,int $g,array $c): string {
        if ($prefix==='' || strlen($prefix)>60 || preg_match('/[\x00-\x1f<>]/',$prefix)) throw new DomainException('Preencha um SKU/prefixo válido em Inventário antes de preparar os tamanhos.',422);
        $amount=$g+(($c['sku_basis']??'delivered')==='delivered'?(int)$c['bonus']:0);
        return $prefix.str_pad((string)$amount,(int)$c['digits'],'0',STR_PAD_LEFT);
    }

    public static function settings(array $post,array $old): array {
        $c=$old;
        foreach (['digits'=>[2,8,4],'minimum'=>[2,1000000,4],'packing'=>[0,1000000,0]] as $key=>$rule) {
            $raw=$post['ctwpml_grams_'.$key]??(string)$rule[2];
            if (!is_scalar($raw) || !preg_match('/^\d{1,7}$/D',(string)$raw) || (int)$raw<$rule[0] || (int)$raw>$rule[1]) throw new DomainException('Revise o campo '.['digits'=>'dígitos do sufixo','minimum'=>'pedido mínimo','packing'=>'peso da embalagem'][$key].'.',422);
            $c[$key]=(int)$raw;
        }
        if ($c['minimum']%2) throw new DomainException('Use um pedido mínimo de 2 em 2 gramas.',422);
        $c['sku_basis']=($post['ctwpml_grams_sku_basis']??'delivered')==='purchased'?'purchased':'delivered';
        $c['minimum_basis']=($post['ctwpml_grams_minimum_basis']??'delivered')==='purchased'?'purchased':'delivered';
        $c['extra']=is_string($post['ctwpml_grams_extra']??null)?sanitize_text_field(wp_unslash($post['ctwpml_grams_extra'])):'';
        $c['available']=($post['ctwpml_grams_mode']??'auto')==='auto'?isset($post['ctwpml_grams_available']):(bool)$old['available'];
        $c['mode']='auto';
        return $c;
    }

    /** Preflight every conflict before making any catalog changes. */
    public static function plan($parent,array $c): array {
        $first=self::minimum($c); $grams=range($first,max(30,$first),2);
        $grams=array_values(array_unique(array_merge($grams,self::numbers((string)$c['extra'])))); sort($grams,SORT_NUMERIC);
        $plan=[];
        if (!is_finite((float)$c['unit']) || (float)$c['unit']<=0) throw new DomainException('Informe um preço por grama maior que zero.',422);
        foreach ($grams as $g) {
            if ($g<$first) throw new DomainException('Uma gramagem adicional está abaixo do pedido mínimo.',422);
            $sku=self::sku((string)$parent->get_sku(),$g,$c); $id=(int)wc_get_product_id_by_sku($sku); $child=$id?wc_get_product($id):false;
            if ($id && (!$child || !$child->is_type('simple') || (int)$child->get_meta('_ctwpml_grammage_family',true)!==$parent->get_id() || $child->get_meta('_ctwpml_grammage_generated',true)!=='yes')) throw new DomainException('O SKU '.$sku.' já pertence a outro cadastro. Escolha outro prefixo ou mais dígitos; nenhum produto antigo foi alterado.',409);
            if ($id && !current_user_can('edit_post',$id)) throw new DomainException('Você não pode atualizar um dos tamanhos gerados.',403);
            $price=self::price($c,$g);
            if (!is_numeric($price) || (float)$price<=0 || !is_finite((float)$price)) throw new DomainException('Preço fora do intervalo válido.',422);
            $plan[$g]=['id'=>$id,'sku'=>$sku,'price'=>$price,'delivered'=>$g+(int)$c['bonus']];
        }
        return $plan;
    }

    public static function prepare($parent,array $c): array {
        if (!current_user_can('edit_post',$parent->get_id()) || !current_user_can('publish_products')) throw new DomainException('Você precisa de permissão para editar e publicar produtos.',403);
        global $wpdb;
        // Serialize preparations across prefixes too: masks of different lengths can otherwise converge on one SKU.
        $lock='ctwpml_grams_catalog';
        if ((int)$wpdb->get_var($wpdb->prepare('SELECT GET_LOCK(%s, 3)',$lock))!==1) throw new DomainException('Outro salvamento está preparando os tamanhos. Aguarde e tente novamente.',409);
        $created=[];$backups=[];
        try {
            $plan=self::plan($parent,$c);$map=[];
            foreach ($plan as $g=>$row) {
                $child=$row['id']?wc_get_product($row['id']):new WC_Product_Simple();
                if ($row['id']) $backups[$row['id']]=array_intersect_key($child->get_data(),array_flip(['name','status','price','regular_price','sale_price','date_on_sale_from','date_on_sale_to','stock_status','weight','image_id','tax_status','tax_class','sold_individually']));
                else {
                    $child->set_sku($row['sku']);$child->set_status('publish');$child->set_catalog_visibility('hidden');$child->set_manage_stock(false);
                }
                $child->set_sold_individually(false);
                $child->set_name($parent->get_name().' — '.($c['bonus']?'Compre '.$g.' g e leve '.$row['delivered'].' g':$g.' g'));
                $child->set_status('publish');
                $child->set_tax_status($parent->get_tax_status());$child->set_tax_class($parent->get_tax_class());
                // Only products explicitly generated by this module can have their price/weight synchronized.
                $child->set_regular_price($row['price']);$child->set_sale_price('');$child->set_price($row['price']);$child->set_date_on_sale_from(null);$child->set_date_on_sale_to(null);
                $child->set_stock_status($c['available']?'instock':'outofstock');$child->set_image_id($parent->get_image_id());
                $child->set_weight(wc_format_decimal(wc_get_weight(($row['delivered']+(int)$c['packing'])/1000,get_option('woocommerce_weight_unit','kg'),'kg'),6));
                $child->update_meta_data('_ctwpml_grammage_family',$parent->get_id());$child->update_meta_data('_ctwpml_grammage_generated','yes');
                $id=(int)$child->save();
                if (!$id) throw new RuntimeException('Product save failed');
                if (!$row['id']) $created[]=$id;
                $map[$g]=['id'=>$id,'sku'=>$row['sku']];
            }
            return $map;
        } catch (Throwable $e) {
            $rollback_failed=false;
            foreach ($created as $id) {
                try { if (!wp_trash_post($id)) { $child=wc_get_product($id); if ($child) { $child->set_status('draft');$child->save(); } } }
                catch (Throwable $rollback_error) { $rollback_failed=true; }
            }
            foreach ($backups as $id=>$data) {
                try { $child=wc_get_product($id); if ($child) { $child->set_props($data);$child->save(); } }
                catch (Throwable $rollback_error) { $rollback_failed=true; }
            }
            if ($rollback_failed) throw new DomainException('A preparação falhou e parte da reversão requer revisão. Confira os produtos gerados desta família antes de tentar novamente.',500);
            if ($e instanceof DomainException) throw $e;
            throw new DomainException('Não foi possível preparar todos os tamanhos. As alterações desta preparação foram revertidas; confira e tente novamente.',500);
        } finally { $wpdb->get_var($wpdb->prepare('SELECT RELEASE_LOCK(%s)',$lock)); }
    }
}
