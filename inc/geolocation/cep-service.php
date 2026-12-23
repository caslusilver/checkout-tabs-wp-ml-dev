<?php
if (!defined('ABSPATH')) exit;

/** Shared CEP transport. The old shortcode keeps its raw response contract. */
function checkout_tabs_wp_ml_request_cep(array $payload) {
    $cep=is_string($payload['cep']??null)?preg_replace('/\D+/', '', $payload['cep']):'';
    if (strlen($cep)!==8) return new WP_Error('invalid_cep','Informe um CEP com 8 dígitos.',['status'=>422]);
    try { CTWPML_Product_Shipping::guard(); }
    catch (DomainException $e) { return new WP_Error('rate_limited',$e->getMessage(),['status'=>429]); }
    $url=checkout_tabs_wp_ml_get_webhook_url();
    $response=wp_safe_remote_post($url,[
        'timeout'=>15,'redirection'=>2,'limit_response_size'=>131072,
        'headers'=>['Content-Type'=>'application/json; charset=utf-8'],
        'body'=>wp_json_encode(['cep'=>$cep,'version'=>'1.0','event'=>'cep']),
        'cookies'=>[],
    ]);
    if (is_wp_error($response)) return new WP_Error('quote_unavailable','Não foi possível consultar o frete agora. Tente novamente ou continue sem informar o CEP.',['status'=>502]);
    $status=(int)wp_remote_retrieve_response_code($response);
    $data=json_decode((string)wp_remote_retrieve_body($response),true);
    if ($status<200||$status>=300||!is_array($data)) return new WP_Error('quote_invalid_response','O serviço de frete está indisponível no momento.',['status'=>$status===429?429:502]);
    return $data;
}
