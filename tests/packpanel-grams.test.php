<?php
if (PHP_SAPI !== 'cli') exit;
define('ABSPATH', __DIR__);
function esc_html($s) { return htmlspecialchars((string)$s, ENT_QUOTES); }
function number_format_i18n($n, $d=0) { return number_format($n,$d,',','.'); }
function wc_placeholder_img_url() { return '/placeholder.png'; }
class WC_Order {
    public function get_items() {
        return array_map(function($row) { return new class($row) {
            private $row;
            function __construct($row) { $this->row=$row; }
            function get_product() { return null; }
            function get_product_id() { return 1; }
            function get_variation_id() { return 0; }
            function get_name() { return 'Produto de teste'; }
            function get_total() { return 100; }
            function get_quantity() { return $this->row[1]; }
            function get_meta($key) { return $key==='Gramas entregues'?$this->row[0]:''; }
        }; }, [[6,3],[12,2]]);
    }
}
require dirname(__DIR__).'/packing-panel-woo-dev/inc/core/class-utils.php';
$items=PPWOO_Utils::get_order_items(new WC_Order());
$markup=PPWOO_Utils::order_grams_markup($items);
if (!str_contains($markup,'42 g') || !str_contains($markup,'Total de gramas')) throw new RuntimeException('Snapshot total must be 6×3 + 12×2, not money, SKU or units alone.');
if (!str_contains(PPWOO_Utils::order_grams_markup([['name'=>'21040012','quantity'=>3]]),'Gramagem não informada')) throw new RuntimeException('Legacy SKU must not be guessed.');
foreach ([null,-1,'bad',INF,NAN] as $invalid) {
    $partial=PPWOO_Utils::order_grams_markup(array_merge($items,[['grams_total'=>$invalid]]));
    if (!str_contains($partial,'42 g') || !str_contains($partial,'Gramas identificados')) throw new RuntimeException('Partial total must be explicit.');
}
if (in_array('--markup',$argv,true)) { echo $markup; exit; }
echo "PackPanel: delivered snapshot × native units, multiple items, partial/legacy/invalid quantities passed.\n";
