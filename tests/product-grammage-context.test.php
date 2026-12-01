<?php
namespace Elementor { class Plugin { public static $instance; } }
namespace {
$markup_mode=($argv[1]??'')==='preview-markup';if($markup_mode)ob_start();
require __DIR__.'/product-grammage.test.php';
class_alias(Product::class, 'WC_Product');
$c=CTWPML_Grammage::config($products[100]);$c['enabled']=true;$products[100]->meta[CTWPML_Grammage::META]=$c;
$products[101]=new class(101,'grouped','DEMO2') extends Product { function get_name(){return 'Segundo produto';} };
$products[104]=new Product(104,'simple','DEMO20004','48.00');$products[104]->meta['_ctwpml_grammage_family']=101;
$products[101]->children=[104];$products[101]->meta[CTWPML_Grammage::META]=array_replace($c,['bonus'=>0,'map'=>[4=>['sku'=>'DEMO20004','id'=>104]]]);
$args=['post_type'=>'product','p'=>101];$document=new class($args) {
    public $args;
    function __construct($args){$this->args=$args;}
    function get_main_id(){return 900;}
    function get_preview_as_query_args(){return $this->args;}
};
$manager=new class($document) {
    public $current,$saved;
    function __construct($doc){$this->current=$this->saved=$doc;}
    function get_current(){return $this->current;}
    function get_doc_or_auto_save($id){return $id===900?$this->saved:null;}
};
$preview=new class {public $active=true;function is_preview_mode(){return $this->active;}};
$editor=new class {public $active=false;function is_edit_mode(){return $this->active;}};
\Elementor\Plugin::$instance=(object)['preview'=>$preview,'editor'=>$editor,'documents'=>$manager];
$fixture_queried_id=900;$fixture_post_id=900;$product=$products[100];
if($markup_mode){ob_end_clean();echo CTWPML_Grammage::shortcode();exit;}
function rendered_product($atts=[]){
    $html=CTWPML_Grammage::shortcode($atts);
    if(!preg_match('/data-config="([^"]+)"/',$html,$match))return null;
    return json_decode(html_entity_decode($match[1],ENT_QUOTES,'UTF-8'),true)['product'];
}
// Reproduces the report: current query/template is not a Woo product, selected preview is.
expect(rendered_product(),101,'selected second preview, despite stale global first product');
expect(rendered_product(['produto'=>100]),100,'explicit ID still wins');
expect(rendered_product(['produto'=>999]),null,'invalid explicit ID never silently switches');
$document->args['p']=100;expect(rendered_product(),100,'same template first product');
$document->args['p']=101;expect(rendered_product(),101,'switch back without static product caching');
$manager->current=null;expect(rendered_product(),101,'document lookup supports template preview render');$manager->current=$document;
$preview->active=false;$editor->active=true;expect(rendered_product(),101,'editor widget AJAX context');
$fixture_queried_id=100;$preview->active=$editor->active=false;expect(rendered_product(),100,'public product ignores document preview settings');
$fixture_queried_id=101;expect(rendered_product(),101,'public second product ignores stale global first');
$fixture_queried_id=900;expect(rendered_product(),null,'public plain page does not inherit global product');
$preview->active=true;$fixture_denied_products=[900];expect(rendered_product(),null,'preview override requires permission on template');$fixture_denied_products=[];
$document->args=['post_type'=>'page','p'=>101];expect(rendered_product(),null,'non-product preview not repurposed');
$document->args=['post_type'=>'product','p'=>0];$fixture_post_id=101;expect(rendered_product(),101,'already-switched native product post');
$fixture_post_id=900;$product=$products[101];expect(rendered_product(),101,'Woo product global fallback only in authorized product preview');
$document->args['p']=200;expect(rendered_product(),null,'ordinary product does not fall back to enabled global');
$document->args['p']=101;$products[101]->meta[CTWPML_Grammage::META]['enabled']=false;expect(rendered_product(),null,'disabled selected family not replaced');
$products[101]->meta[CTWPML_Grammage::META]['enabled']=true;$products[101]->status='draft';$fixture_denied_products=[101];expect(rendered_product(),null,'draft requires product edit capability');
$products[101]->status='publish';$fixture_denied_products=[];expect(rendered_product(),101,'published selected product remains available');
$preview->active=false;$fixture_queried_id=101;\Elementor\Plugin::$instance=null;expect(rendered_product(),101,'Elementor absent/inactive remains optional');
echo "Dynamic shortcode: both public products, explicit IDs, authorized selected Elementor preview/editor/document fallback, stale globals, no cache bleed, disabled/ordinary/draft guards and optional Elementor passed.\n";
}
