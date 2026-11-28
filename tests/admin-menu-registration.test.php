<?php
/** Menu registration order, isolated from WordPress and the live site. */
define('ABSPATH',__DIR__);define('CHECKOUT_TABS_WP_ML_SETTINGS_PAGE','checkout-tabs-wp-ml');
$actions=[];$parents=[];$children=[];
function add_action($hook,$callback,$priority=10,...$args){$GLOBALS['actions'][$hook][$priority][]=$callback;}
function add_shortcode(...$args){}function add_filter(...$args){}
function add_menu_page($title,$label,$cap,$slug,$callback,...$args){$GLOBALS['parents'][$slug]=$callback;}
function add_submenu_page($parent,$title,$label,$cap,$slug,$callback,...$args){
    if(!isset($GLOBALS['parents'][$parent]))throw new LogicException('Submenu registered before its parent');
    $GLOBALS['children'][$parent][]=['slug'=>$slug,'callback'=>$callback,'label'=>$label,'url'=>'admin.php?page='.$slug];
}
require dirname(__DIR__).'/inc/recovery/class-recovery.php';
require dirname(__DIR__).'/inc/admin/menu.php';
// The old order reproduced the broken registration; the fix must register parent first.
$recovery=$actions['admin_menu'][30][0];$legacyFailed=false;
try{$recovery();}catch(LogicException $error){$legacyFailed=true;}
if(!$legacyFailed)throw new LogicException('Legacy registration failure was not reproduced');
ksort($actions['admin_menu']);foreach($actions['admin_menu']as $callbacks)foreach($callbacks as $callback)$callback();
$items=$children[CHECKOUT_TABS_WP_ML_SETTINGS_PAGE];
if($items[0]['slug']!==CHECKOUT_TABS_WP_ML_SETTINGS_PAGE||$items[0]['callback']!=='checkout_tabs_wp_ml_render_admin_page')throw new LogicException('Top-level menu no longer points to settings');
if($items[1]['url']!=='admin.php?page=ctwpml-recovery')throw new LogicException('Recovery is a relative admin path');
echo "Admin menu: legacy parent-order failure reproduced; settings first and recovery registered after parent passed.\n";
