<?php
/**
 * Plugin Name: درگاه‌های پرداخت سامانه نصر
 * Description: اتصال سامانهٔ نصر به زرین‌پال، اسنپ‌پی و ماژول‌های درگاه‌های دیگر.
 * Version: 1.0.0
 * Requires at least: 6.2
 * Requires PHP: 7.4
 * Requires Plugins: nasr-academy
 * Author: Nasr Academy
 * License: GPL-2.0-or-later
 */
namespace Nasr\Academy\Gateways;

use Nasr\Academy\Payment_Gateway;

defined('ABSPATH') || exit;

add_action('plugins_loaded', static function () {
    if (!defined('NASR_ACADEMY_VERSION') || version_compare(NASR_ACADEMY_VERSION, '1.4.0', '<') || !class_exists(Payment_Gateway::class)) {
        add_action('admin_notices', static function () {
            if (current_user_can('activate_plugins')) {
                echo '<div class="notice notice-error"><p>درگاه‌های پرداخت سامانه نصر به نسخهٔ ۱.۴.۰ یا جدیدتر افزونهٔ سامانه آموزشگاه نصر نیاز دارد.</p></div>';
            }
        });
        return;
    }

    $providers = array();
    foreach (glob(__DIR__.'/providers/class-*-gateway.php') ?: array() as $file) {
        $provider = require $file;
        if (is_string($provider) && is_subclass_of($provider, Payment_Gateway::class)) {
            $providers[] = $provider;
        }
    }

    // The core keeps the first adapter for each ID. Legacy plugins take priority while both are active.
    add_filter('nasr_academy_payment_gateways', static function ($gateways) use ($providers) {
        foreach ($providers as $provider) {
            $gateways[] = new $provider();
        }
        return $gateways;
    }, 20);
}, 20);
