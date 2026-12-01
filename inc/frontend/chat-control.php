<?php
if(!defined('ABSPATH'))exit;

/** Optional checkout-only presentation adapter for the existing Chatwoot SDK. */
final class CTWPML_Chat_Control {
    public static function init(): void {
        add_action('admin_init',static function(){register_setting(CHECKOUT_TABS_WP_ML_SETTINGS_GROUP,'ctwpml_hide_chatwoot_checkout',['type'=>'integer','default'=>0,'sanitize_callback'=>static fn($v)=>(string)$v==='1'?1:0]);});
        add_action('wp_enqueue_scripts',[__CLASS__,'assets'],2);
    }
    public static function assets(): void {
        if(!(int)get_option('ctwpml_hide_chatwoot_checkout',0)||ctwpml_is_visual_editor())return;
        if(function_exists('is_order_received_page')&&is_order_received_page())return;
        if(class_exists('CTWPML_Thankyou')&&CTWPML_Thankyou::page())return;
        if(!ctwpml_is_checkout_ui_request()&&!(class_exists('CTWPML_Password_Recovery')&&CTWPML_Password_Recovery::is_page()))return;
        wp_enqueue_style('ctwpml-chat-control',CHECKOUT_TABS_WP_ML_URL.'assets/css/chat-control.css',[],checkout_tabs_wp_ml_get_version());
        wp_enqueue_script('ctwpml-chat-control',CHECKOUT_TABS_WP_ML_URL.'assets/js/chat-control.js',[],checkout_tabs_wp_ml_get_version(),false);
    }
}
CTWPML_Chat_Control::init();
