<?php
declare(strict_types=1);

/**
 * Regresi statis untuk seluruh perbaikan [AMANKAN] r21 yang diterapkan di
 * tree produksi. Tidak memakai DB: memverifikasi bahwa kode produksi
 * mengandung perbaikan yang benar, dan belum kembali ke bentuk lama.
 *
 * Item yang dicakup:
 *  - FIN-15  PUT booking totalAmount tidak lagi dipotong jadi integer
 *  - EML-02  dedup email laporan via operation_id
 *  - EML-03  exception SMTP di canonical-report-email ditangkap, fallback jalan
 *  - FIN-21  payment-link-transaction menolak intent final / intent ganda
 *  - TG-07   worker & cron disamakan timezone dengan APP_TIMEZONE
 *  - FIN-04  transaksi kas Telegram menyimpan taxRuleName
 *  - FIN-17  /laporan & laporan_kas_refresh membawa label "akumulasi"
 *  - TG-06   outbox backoff 1m/5m + alert in-app saat gagal permanen
 *  - FIN-24  penebusan voucher menolak akumulasi melebihi discountAmount
 *  - FIN-13  wholesale include_tax=0 ditolak (simpan & kuotasi)
 *  - FIN-28  r_sell_confirm cross-check kamar/durasi dari sesi nego
 *  - TG-02   notifikasi late check-out yang berbiaya diarahkan ke bookings
 *  - TG-01   broadcast check-in dieksplisitkan target bookings
 *
 * Jalankan: php tests/aman-r21-regression.php
 */
$root = dirname(__DIR__);
$failures = [];
$checks = 0;
function check(string $label, bool $ok, array $observed = []): void {
    global $failures, $checks;
    $checks++;
    if (!$ok) $failures[] = $label . ' observed=' . json_encode($observed, JSON_UNESCAPED_SLASHES);
}
$read = function(string $path) use ($root): string {
    return (string)@file_get_contents($root . '/' . $path);
};

// ---------------------------------------------------------------- FIN-15
$booking = $read('api/routes/020_hotel_booking.php');
check('FIN-15 file terbaca', $booking !== '', ['len' => strlen($booking)]);
check('FIN-15 int rounding terhapus dari path PUT totalAmount',
    !str_contains($booking, '(int)round(floatval($bData[\'totalAmount\']))'),
    ['masih_ada' => str_contains($booking, '(int)round(floatval($bData[\'totalAmount\']))')]);
check('FIN-15 decimal rounding (2 desimal) dipakai',
    (bool)preg_match('/\$params\[\] *= *round\(floatval\(\$bData\[.totalAmount.\]\),\s*2\);/s', $booking),
    ['cari' => 'round(floatval($bData[\'totalAmount\']), 2)']);

// ---------------------------------------------------------------- EML-02
$reports = $read('api/routes/095_canonical_reports.php');
check('EML-02 file terbaca', $reports !== '', ['len' => strlen($reports)]);
check('EML-02 cek duplicate sebelum kirim',
    str_contains($reports, 'tamasyaCanonicalReportEmailAlreadySent') &&
    str_contains($reports, "'duplicate'=>true"),
    ['cek' => str_contains($reports, 'tamasyaCanonicalReportEmailAlreadySent'),
     'dup' => str_contains($reports, "'duplicate'=>true")]);
$support = $read('canonical_report_support.php');
check('EML-02 helper dedup ada di canonical_report_support',
    str_contains($support, 'function tamasyaCanonicalReportEmailAlreadySent') &&
    str_contains($support, "action='Mengirim laporan resmi canonical' AND operation_id=?"),
    ['fn' => str_contains($support, 'function tamasyaCanonicalReportEmailAlreadySent')]);

// ---------------------------------------------------------------- EML-03
check('EML-03 exception SMTP ditangkap di canonical-report-email',
    (bool)preg_match('/sendSmtpMail\(\$email,\$subject,\$body,\$conf,\$attachments\);if\(\$sent\)\$method=.SMTP.;\s*}\s*catch\(Throwable \$smtpFailure\)/s', $reports)
    || (str_contains($reports, 'catch(Throwable $smtpFailure)') && str_contains($reports, '[canonical-report-email] SMTP exception, fallback PHP mail()')),
    ['catch' => str_contains($reports, 'catch(Throwable $smtpFailure)')]);
check('EML-03 fallback mail tetap dijalankan bila SMTP gagal',
    str_contains($reports, "if(!\$sent){\$sent=tamasyaPhpMailWithAttachments(\$email,\$subject,\$body,\$attachments,\$conf);if(\$sent)\$method='PHP mail()';}"),
    ['fallback' => str_contains($reports, "if(!\$sent){\$sent=tamasyaPhpMailWithAttachments")]);

// ---------------------------------------------------------------- FIN-21
$growth = $read('api/routes/110_growth_suite.php');
check('FIN-21 file terbaca', $growth !== '', ['len' => strlen($growth)]);
check('FIN-21 status intent diverifikasi sebelum link',
    str_contains($growth, 'Payment intent berstatus ') &&
    str_contains($growth, "['created','provider_paid']"),
    ['guard' => str_contains($growth, "['created','provider_paid']")]);
check('FIN-21 satu intent hanya satu transaksi',
    str_contains($growth, "sudah menautkan transaksi lain"),
    ['dup-link' => str_contains($growth, "sudah menautkan transaksi lain")]);

// ---------------------------------------------------------------- TG-07
$worker = $read('communication_worker.php');
check('TG-07 worker terbaca', $worker !== '', ['len' => strlen($worker)]);
check('TG-07 worker set timezone dari APP_TIMEZONE',
    str_contains($worker, "getenv('APP_TIMEZONE')") &&
    str_contains($worker, 'date_default_timezone_set'),
    ['env' => str_contains($worker, "getenv('APP_TIMEZONE')")]);
$cron = $read('maintenance_cron.php');
check('TG-07 cron terbaca', $cron !== '', ['len' => strlen($cron)]);
check('TG-07 cron set timezone dari APP_TIMEZONE',
    str_contains($cron, "getenv('APP_TIMEZONE')") && str_contains($cron, 'date_default_timezone_set'),
    ['env' => str_contains($cron, "getenv('APP_TIMEZONE')")]);

// ---------------------------------------------------------------- FIN-04
$tg = $read('api/modules/front_office/040_rooms_checkout_housekeeping.php');
check('FIN-04 file terbaca', $tg !== '', ['len' => strlen($tg)]);
check('FIN-04 jalur Telegram menyimpan taxRuleName',
    str_contains($tg, "\$transaction['taxRuleName']=\$serverTax['taxRuleName']??null;"),
    ['set' => str_contains($tg, "\$transaction['taxRuleName']=\$serverTax['taxRuleName']??null;")]);

// ---------------------------------------------------------------- FIN-17
$hook = $read('api/routes/080_telegram_webhook.php');
check('FIN-17 webhook terbaca', $hook !== '', ['len' => strlen($hook)]);
$labelCount = substr_count($hook, 'ℹ️ *Akumulasi sejak awal pencatatan*');
check('FIN-17 label akumulasi ada di /laporan dan laporan_kas_refresh',
    $labelCount >= 2, ['jumlah' => $labelCount]);

// ---------------------------------------------------------------- TG-06
$outbox = $read('api/modules/comms/045_communication_core.php');
check('TG-06 outbox terbaca', $outbox !== '', ['len' => strlen($outbox)]);
check('TG-06 backoff 1 menit/5 menit diatur',
    (bool)preg_match('/\$delayMinutes=\$attemptNumber===1\?1:5;/s', $outbox),
    ['backoff' => str_contains($outbox, '$delayMinutes=$attemptNumber===1?1:5;')]);
check('TG-06 scheduled_at ikut ditulis saat retry',
    str_contains($outbox, "UPDATE communication_outbox SET status=?,last_error=?,sent_at=?,scheduled_at=?"),
    ['sql' => str_contains($outbox, "UPDATE communication_outbox SET status=?,last_error=?,sent_at=?,scheduled_at=?")]);
check('TG-06 alert in-app saat outbox gagal permanen',
    str_contains($outbox, "INSERT INTO system_alerts (id,severity,source,title,message,created_at)") &&
    str_contains($outbox, 'Outbox komunikasi gagal permanen'),
    ['alert' => str_contains($outbox, 'Outbox komunikasi gagal permanen')]);

// ---------------------------------------------------------------- FIN-24
$ent = $read('api/modules/growth_enterprise_locked/107_enterprise_completion.php');
check('FIN-24 file terbaca', $ent !== '', ['len' => strlen($ent)]);
check('FIN-24 akumulasi voucher lain yang sudah ditebus dihitung',
    str_contains($ent, "SELECT COALESCE(SUM(COALESCE(redemption_value,0)),0) AS already FROM growth_loyalty_vouchers WHERE status='redeemed' AND redeemed_booking_id=? AND id<>?"),
    ['sum' => str_contains($ent, 'SUM(COALESCE(redemption_value,0),0)')]);
check('FIN-24 tolak bila total voucher melebihi discountAmount',
    str_contains($ent, "memenuhi" === 'memenuhi' ? 'Total voucher' : 'Total voucher') &&
    str_contains($ent, 'melebihi diskon booking'),
    ['guard' => str_contains($ent, 'melebihi diskon booking')]);

// ---------------------------------------------------------------- FIN-13
$wholesale = $read('api/routes/088_wholesale_rates.php');
check('FIN-13 file terbaca', $wholesale !== '', ['len' => strlen($wholesale)]);
check('FIN-13 include_tax=0 ditolak saat simpan',
    str_contains($wholesale, 'hanya menerima harga yang sudah termasuk pajak (include_tax=1)'),
    ['simpan' => str_contains($wholesale, 'hanya menerima harga yang sudah termasuk pajak')]);
$wsRates = $read('api/modules/finance/031_wholesale_contract_rates.php');
check('FIN-13 include_tax=0 ditolak saat kuotasi',
    str_contains($wsRates, 'Paket tarif kontrak ini memakai harga tanpa pajak'),
    ['kuota' => str_contains($wsRates, 'Paket tarif kontrak ini memakai harga tanpa pajak')]);

// ---------------------------------------------------------------- FIN-28
$ctxGuard = substr_count($hook, 'KONFIRMASI DITOLAK');
check('FIN-28 cross-check kamar/durasi nego ada (>=2 lokasi r_sell_confirm)',
    $ctxGuard >= 2, ['jumlah' => $ctxGuard]);
check('FIN-28 pesan tolak kamar tidak cocok',
    str_contains($hook, 'Kamar di sesi nego'),
    ['pesan' => str_contains($hook, 'Kamar di sesi nego')]);

// ---------------------------------------------------------------- TG-02
$ops = $read('api/routes/090_operations_communications.php');
check('TG-02 file terbaca', $ops !== '', ['len' => strlen($ops)]);
check('TG-02 late check-out berbiaya diarahkan ke bookings',
    str_contains($ops, "\$lateIsFinancial = in_array(\$action,['charged','extended'],true) && \$fee>0;") &&
    str_contains($ops, "false,\$lateIsFinancial?'bookings':'operations'"),
    ['flag' => str_contains($ops, '$lateIsFinancial')]);

// ---------------------------------------------------------------- TG-01
$bookingFin = $read('api/modules/finance/030_booking_finance.php');
check('TG-01 file terbaca', $bookingFin !== '', ['len' => strlen($bookingFin)]);
check('TG-01 broadcast check-in target bookings eksplisit',
    str_contains($bookingFin, "broadcastTelegramNotification(\$pdo,\$telegramMessage,false,'bookings')"),
    ['target' => str_contains($bookingFin, "broadcastTelegramNotification(\$pdo,\$telegramMessage,false,'bookings')")]);

if ($failures) {
    fwrite(STDERR, "AMANKAN r21 regression FAILED:\n");
    foreach ($failures as $f) fwrite(STDERR, '  - ' . $f . "\n");
    exit(1);
}
echo "AMANKAN r21 regression passed: {$checks} checks\n";
