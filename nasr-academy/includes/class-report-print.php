<?php
namespace Nasr\Academy;
defined('ABSPATH') || exit;

final class Report_Print {
    public static function boot() {
        add_action('template_redirect',array(__CLASS__,'serve'),-1);
    }

    private static function key($ticket) {
        return 'nasr_report_print_'.hash('sha256',$ticket);
    }

    public static function issue($report) {
        if (!is_ssl()) { throw new Problem('باز کردن کارنامه به ارتباط HTTPS نیاز دارد.',400); }
        $report['preferences']=array_intersect_key(Preferences::get(),array_flip(array('print_report_supervisor','print_report_manager')));
        $ticket=bin2hex(random_bytes(32));
        if (!set_transient(self::key($ticket),$report,180)) {
            throw new Problem('نشانی چاپ کارنامه آماده نشد. دوباره تلاش کنید.',503);
        }
        return array('url'=>add_query_arg('nasr_report_print','1',home_url('/')).'#'.$ticket);
    }

    public static function serve() {
        if (($_GET['nasr_report_print'] ?? null)!=='1') { return; }
        nocache_headers();
        header('Cache-Control: private, no-store, max-age=0',true);
        header('Referrer-Policy: no-referrer',true);
        header('X-Content-Type-Options: nosniff',true);
        header('X-Robots-Tag: noindex, nofollow',true);
        header('X-Frame-Options: DENY',true);
        if (!is_ssl()) { status_header(403); exit; }

        $method=$_SERVER['REQUEST_METHOD'] ?? '';
        if ($method==='POST') {
            $ticket=$_POST['ticket'] ?? '';
            if (is_string($ticket) && preg_match('/\A[a-f0-9]{64}\z/',$ticket)) {
                $key=self::key($ticket);
                $report=get_transient($key);
                // Only the request that removes the grant may read the report.
                if (is_array($report) && delete_transient($key)) { wp_send_json($report); }
            }
            wp_send_json_error(array('message'=>'کارنامه را دوباره از داخل اپ باز کنید.'),404);
        }
        if (!in_array($method,array('GET','HEAD'),true)) {
            status_header(405);
            header('Allow: GET, HEAD, POST');
            exit;
        }

        status_header(200);
        header('Content-Type: text/html; charset=utf-8',true);
        header("Content-Security-Policy: default-src 'self'; style-src 'self' 'unsafe-inline'; frame-ancestors 'none'; base-uri 'none'; object-src 'none'",true);
        if ($method==='HEAD') { exit; }
        $assets=NASR_ACADEMY_URL.'assets/';
        ?>
<!doctype html>
<html lang="fa" dir="rtl">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>چاپ کارنامه نصر</title>
  <style>
    *{box-sizing:border-box}
    body{margin:0;color:#152637;font:16px/1.6 Tahoma,Arial,sans-serif}
    header{padding:12px 16px;text-align:center;background:#f4f6fb}
    header p{margin:0 0 8px}
    button{font:inherit;padding:5px 16px;background:#1f4b87;color:white;border:0;border-radius:6px;cursor:pointer}
    #nasr-report-card{width:148mm}
    @media screen{#nasr-report-card{margin:12px auto;zoom:var(--nasr-report-zoom,1)}#nasr-report-card .nasr-card-print+.nasr-card-print{margin-top:12px}}
    @media print{header{display:none}#nasr-report-card{print-color-adjust:exact;-webkit-print-color-adjust:exact}}
    @page{size:A5 portrait;margin:0}
  </style>
  <script defer src="<?php echo esc_url($assets.'portal-features.js?v='.NASR_ACADEMY_VERSION); ?>"></script>
  <script defer src="<?php echo esc_url($assets.'report-print.js?v='.NASR_ACADEMY_VERSION); ?>"></script>
</head>
<body data-assets="<?php echo esc_url($assets); ?>">
  <header>
    <p id="nasr-report-message" role="status">در حال باز کردن کارنامه…</p>
    <button id="nasr-report-submit" type="button" hidden>چاپ یا ذخیرهٔ PDF</button>
  </header>
  <main id="nasr-report-card" dir="ltr" lang="en" hidden></main>
</body>
</html>
        <?php
        exit;
    }
}
