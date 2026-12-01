<?php
namespace Nasr\Academy\Gateways;
defined('ABSPATH') || exit;

final class Snapppay_Gateway extends \Nasr\Academy\Payment_Gateway {
    private $token='';

    public function id() { return 'snapppay'; }
    public function title() { return 'اسنپ‌پی'; }
    public function description() { return 'پرداخت اعتباری و اقساطی اسنپ‌پی'; }

    public function fields() {
        return array(
            array('key'=>'base_url','label'=>'آدرس پایه API','type'=>'url','required'=>true,'default'=>'https://api.snapppay.ir/','help'=>'برای تست، آدرس Stage دریافتی از اسنپ‌پی را وارد کنید.'),
            array('key'=>'client_id','label'=>'Client ID','type'=>'password','required'=>true,'secret'=>true),
            array('key'=>'client_secret','label'=>'Client Secret','type'=>'password','required'=>true,'secret'=>true),
            array('key'=>'username','label'=>'Username','type'=>'password','required'=>true,'secret'=>true),
            array('key'=>'password','label'=>'Password','type'=>'password','required'=>true,'secret'=>true),
            array('key'=>'payment_method','label'=>'محدودسازی روش پرداخت','type'=>'select','required'=>false,'default'=>'','options'=>array(''=>'همه روش‌های فعال','INSTALLMENT'=>'اقساطی','POSTPAID'=>'آخر ماه','FINANCING'=>'تأمین مالی')),
            array('key'=>'commission_type','label'=>'کد نوع کمیسیون','type'=>'number','required'=>true,'default'=>'100','help'=>'برای خدمات آموزشی، در صورت اعلام‌نشدن کد اختصاصی مقدار ۱۰۰ را وارد کنید.'),
        );
    }

    public function validate_settings($settings) {
        if (empty($settings['base_url'])) { return true; }
        $host=strtolower((string)wp_parse_url($settings['base_url'],PHP_URL_HOST));
        if (!$host || !preg_match('/(^|\.)snapppay\.ir$/',$host)) { return $this->gateway_error('آدرس API اسنپ‌پی باید روی دامنه snapppay.ir و با HTTPS باشد.','nasr_snapppay_settings',400); }
        return true;
    }

    private function base($settings) { return rtrim((string)$settings['base_url'],'/'); }

    private function access_token($settings) {
        if ($this->token!=='') { return $this->token; }
        $headers=array('Authorization'=>'Basic '.base64_encode($settings['client_id'].':'.$settings['client_secret']),'User-Agent'=>'SnappPay, '.$settings['client_id']);
        $body=array('grant_type'=>'password','scope'=>'online-merchant','username'=>$settings['username'],'password'=>$settings['password']);
        $response=$this->remote($this->base($settings).'/api/online/v1/oauth/token','POST',$headers,$body,true);
        if (is_wp_error($response)) { return $response; }
        $data=$response['data'];$token=sanitize_text_field((string)($data['access_token'] ?? ''));
        if (!$response['ok'] || $token==='') { return $this->gateway_error($this->response_message($data,'ورود به وب‌سرویس اسنپ‌پی انجام نشد.')); }
        $this->token=$token;return $token;
    }

    private function authorized($settings, $path, $body = null, $method = 'POST') {
        $token=$this->access_token($settings);if (is_wp_error($token)) { return $token; }
        $headers=array('Authorization'=>'Bearer '.$token,'User-Agent'=>'SnappPay, '.$settings['client_id']);
        return $this->remote($this->base($settings).$path,$method,$headers,$body);
    }

    private function successful($data) { return !empty($data['successful']); }
    private function api_message($data, $fallback) { return $this->response_message($data,$fallback); }

    public function availability($context, $settings) {
        $amount=$this->amount_in_rials($context['amount'],$context['currency']);
        $query=array('amount'=>$amount);
        if (!empty($settings['payment_method'])) { $query['paymentMethodTypes']=$settings['payment_method']; }
        $url='/api/online/offer/v1/eligible?'.http_build_query($query,'','&');
        $response=$this->authorized($settings,$url,null,'GET');
        if (is_wp_error($response)) { return $response; }
        $data=$response['data'];
        if (!$response['ok'] || !$this->successful($data)) { return $this->gateway_error($this->api_message($data,'بررسی امکان پرداخت اسنپ‌پی انجام نشد.')); }
        if (empty($data['response']['eligible'])) { return false; }
        return array('title'=>sanitize_text_field((string)($data['response']['title_message'] ?? $this->title())),'description'=>sanitize_text_field((string)($data['response']['description'] ?? $this->description())));
    }

    private function cart($transaction, $context, $settings, $amount) {
        return array(
            'cartId'=>$transaction['provider_order_id'],'totalAmount'=>$amount,'taxAmount'=>0,'shippingAmount'=>0,'isShipmentIncluded'=>false,'isTaxIncluded'=>false,
            'cartItems'=>array(array('name'=>$context['class_name'].' - '.$context['term_name'],'count'=>1,'amount'=>$amount,'id'=>(string)$context['class_id'],'category'=>'آموزش زبان','commissionType'=>(int)$settings['commission_type'])),
        );
    }

    public function request($transaction, $context, $settings) {
        $mobile=\Nasr\Academy\Support::phone($context['mobile'] ?? '',true);
        if (is_wp_error($mobile)) { return $this->gateway_error('شماره همراه زبان‌آموز برای اسنپ‌پی معتبر نیست.','nasr_snapppay_mobile',400); }
        $amount=$this->amount_in_rials($transaction['amount'],$transaction['currency']);
        $payload=array('amount'=>$amount,'discountAmount'=>0,'externalSourceAmount'=>0,'mobile'=>$mobile,'returnURL'=>$context['static_callback_url'],'transactionId'=>$transaction['provider_order_id'],'cartList'=>array($this->cart($transaction,$context,$settings,$amount)));
        if (!empty($settings['payment_method'])) { $payload['forcedPaymentMethodTypes']=array($settings['payment_method']); }
        $response=$this->authorized($settings,'/api/online/payment/v1/token',$payload);
        if (is_wp_error($response)) { return $response; }
        $data=$response['data'];$payment_token=sanitize_text_field((string)($data['response']['paymentToken'] ?? ''));$redirect=esc_url_raw($data['response']['paymentPageUrl'] ?? '');
        if (!$response['ok'] || !$this->successful($data) || $payment_token==='' || !$redirect) { return $this->gateway_error($this->api_message($data,'دریافت توکن پرداخت اسنپ‌پی انجام نشد.')); }
        $logged=$payload;unset($logged['mobile']);
        return array('redirect_url'=>$redirect,'provider_token'=>$payment_token,'provider_order_id'=>$transaction['provider_order_id'],'request'=>$logged,
            'response'=>array('successful'=>true,'paymentToken'=>$payment_token,'paymentPageUrl'=>$redirect));
    }

    private function payment_status($settings, $payment_token) {
        $path='/api/online/payment/v1/status?'.http_build_query(array('paymentToken'=>$payment_token),'','&');
        $response=$this->authorized($settings,$path,null,'GET');
        if (is_wp_error($response) || !$response['ok'] || !$this->successful($response['data'])) { return ''; }
        return strtoupper((string)($response['data']['response']['status'] ?? ($response['data']['response'] ?? '')));
    }

    private function settle($settings, $payment_token) {
        return $this->authorized($settings,'/api/online/payment/v1/settle',array('paymentToken'=>$payment_token));
    }

    public function verify($transaction, $callback, $settings) {
        if (strtoupper((string)($callback['state'] ?? ''))!=='OK') { return $this->gateway_error('پرداخت اسنپ‌پی ناموفق یا توسط کاربر لغو شد.','nasr_snapppay_cancelled',400); }
        $provider=sanitize_text_field((string)($callback['transactionid'] ?? ''));
        $expected=$this->amount_in_rials($transaction['amount'],$transaction['currency']);
        $amount=(int)\Nasr\Academy\Support::digits($callback['amount'] ?? '0');
        if ($provider==='' || !hash_equals((string)$transaction['provider_order_id'],$provider) || $amount!==$expected) { return $this->gateway_error('مبلغ یا شناسه بازگشتی اسنپ‌پی با تراکنش مطابقت ندارد.','nasr_snapppay_mismatch',400); }
        $payment_token=(string)$transaction['provider_token'];
        if ($payment_token==='') { return $this->gateway_error('توکن پرداخت اسنپ‌پی در تراکنش موجود نیست.'); }

        $status=$this->payment_status($settings,$payment_token);
        if ($status==='SETTLE') { return array('success'=>true,'reference'=>$provider,'response'=>array('status'=>'SETTLE','transactionId'=>$provider)); }
        if ($status!=='VERIFY') {
            $verify=$this->authorized($settings,'/api/online/payment/v1/verify',array('paymentToken'=>$payment_token));
            if (is_wp_error($verify)) {
                $status=$this->payment_status($settings,$payment_token);
                if ($status!=='VERIFY' && $status!=='SETTLE') { return $verify; }
            } elseif (!$verify['ok'] || !$this->successful($verify['data'])) {
                return $this->gateway_error($this->api_message($verify['data'],'تأیید پرداخت اسنپ‌پی انجام نشد.'));
            } else { $status='VERIFY'; }
        }
        if ($status==='SETTLE') { return array('success'=>true,'reference'=>$provider,'response'=>array('status'=>'SETTLE','transactionId'=>$provider)); }
        $settle=$this->settle($settings,$payment_token);
        if (!is_wp_error($settle) && $settle['ok'] && $this->successful($settle['data'])) { return array('success'=>true,'reference'=>$provider,'response'=>array('status'=>'SETTLE','transactionId'=>$provider)); }
        $status=$this->payment_status($settings,$payment_token);
        if ($status==='SETTLE') { return array('success'=>true,'reference'=>$provider,'response'=>array('status'=>'SETTLE','transactionId'=>$provider)); }
        if ($status==='VERIFY') {
            $retry=$this->settle($settings,$payment_token);
            if (!is_wp_error($retry) && $retry['ok'] && $this->successful($retry['data'])) { return array('success'=>true,'reference'=>$provider,'response'=>array('status'=>'SETTLE','transactionId'=>$provider)); }
        }
        return $this->gateway_error('نهایی‌سازی (Settle) پرداخت اسنپ‌پی انجام نشد؛ پیش از پرداخت دوباره با آموزشگاه تماس بگیرید.','nasr_snapppay_settle',502);
    }
}

return Snapppay_Gateway::class;
