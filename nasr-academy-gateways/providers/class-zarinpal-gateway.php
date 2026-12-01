<?php
namespace Nasr\Academy\Gateways;
defined('ABSPATH') || exit;

final class Zarinpal_Gateway extends \Nasr\Academy\Payment_Gateway {
    public function id() { return 'zarinpal'; }
    public function title() { return 'زرین‌پال'; }
    public function description() { return 'پرداخت آنلاین از طریق درگاه زرین‌پال'; }

    public function fields() {
        return array(
            array('key'=>'merchant_id','label'=>'مرچنت‌کد','type'=>'password','required'=>true,'secret'=>true,'help'=>'مرچنت‌کد ۳۶ کاراکتری دریافت‌شده از زرین‌پال'),
            array('key'=>'sandbox','label'=>'حالت آزمایشی Sandbox','type'=>'checkbox','required'=>false,'default'=>'0','help'=>'فقط برای آزمون؛ در پرداخت واقعی خاموش باشد.'),
        );
    }

    public function validate_settings($settings) {
        if (empty($settings['merchant_id'])) { return true; }
        if (!preg_match('/^[A-Za-z0-9-]{36}$/',(string)$settings['merchant_id'])) { return $this->gateway_error('مرچنت‌کد زرین‌پال باید ۳۶ کاراکتر معتبر باشد.','nasr_zarinpal_settings',400); }
        return true;
    }

    private function base($settings) { return !empty($settings['sandbox']) ? 'https://sandbox.zarinpal.com' : 'https://payment.zarinpal.com'; }

    private function error_message($data, $fallback) {
        if (is_array($data['errors'] ?? null) && !empty($data['errors']['message'])) { return sanitize_text_field((string)$data['errors']['message']); }
        return $this->response_message($data,$fallback);
    }

    public function request($transaction, $context, $settings) {
        $amount=$this->amount_in_rials($transaction['amount'],$transaction['currency']);
        $payload=array('merchant_id'=>$settings['merchant_id'],'amount'=>$amount,'description'=>$context['description'],'callback_url'=>$context['callback_url'],'metadata'=>array());
        if (!empty($context['mobile'])) { $payload['metadata']['mobile']=$context['mobile']; }
        $response=$this->remote($this->base($settings).'/pg/v4/payment/request.json','POST',array(),$payload);
        if (is_wp_error($response)) { return $response; }
        $data=$response['data'];$code=(int)($data['data']['code'] ?? 0);$authority=sanitize_text_field((string)($data['data']['authority'] ?? ''));
        if (!$response['ok'] || $code!==100 || $authority==='') { return $this->gateway_error($this->error_message($data,'ایجاد درخواست پرداخت زرین‌پال انجام نشد.')); }
        return array(
            'redirect_url'=>$this->base($settings).'/pg/StartPay/'.rawurlencode($authority),
            'provider_token'=>$authority,
            'request'=>array('amount'=>$amount,'description'=>$context['description'],'callback_url'=>$context['callback_url']),
            'response'=>array('code'=>$code,'authority'=>$authority),
        );
    }

    public function verify($transaction, $callback, $settings) {
        if (strtoupper((string)($callback['status'] ?? ''))!=='OK') { return $this->gateway_error('پرداخت زرین‌پال توسط کاربر لغو شد یا ناموفق بود.','nasr_zarinpal_cancelled',400); }
        $authority=sanitize_text_field((string)($callback['authority'] ?? ''));
        if ($authority==='' || !hash_equals((string)$transaction['provider_token'],$authority)) { return $this->gateway_error('شناسه بازگشت زرین‌پال با تراکنش مطابقت ندارد.','nasr_zarinpal_mismatch',400); }
        $amount=$this->amount_in_rials($transaction['amount'],$transaction['currency']);
        $payload=array('merchant_id'=>$settings['merchant_id'],'amount'=>$amount,'authority'=>$authority);
        $response=$this->remote($this->base($settings).'/pg/v4/payment/verify.json','POST',array(),$payload);
        if (is_wp_error($response)) { return $response; }
        $data=$response['data'];$code=(int)($data['data']['code'] ?? 0);
        if (!$response['ok'] || !in_array($code,array(100,101),true)) { return $this->gateway_error($this->error_message($data,'تأیید پرداخت زرین‌پال انجام نشد.')); }
        $reference=sanitize_text_field((string)($data['data']['ref_id'] ?? $authority));
        return array('success'=>true,'reference'=>$reference,'response'=>array('code'=>$code,'ref_id'=>$reference));
    }
}

return Zarinpal_Gateway::class;
