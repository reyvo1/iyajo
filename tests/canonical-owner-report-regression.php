<?php
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
define('TAMASYA_API_ENTRY', true);
$root = $argv[1] ?? dirname(__DIR__);
require $root . '/canonical_report_support.php';

$pass = 0; $fail = 0;
function verify($ok, string $name): void {
    global $pass, $fail;
    $ok ? $pass++ : $fail++;
    echo ($ok ? 'PASS ' : 'FAIL ') . $name . "\n";
}

// Fixture: mengembalikan slip gaji dengan rincian potongan/tunjangan.
final class OwnerReportFixture extends PDO {
    public function __construct() {}
    public function prepare(string $query, array $options = []): PDOStatement|false {
        $rows = [];
        if (strpos($query, 'salary_slips') !== false) {
            $rows = [[
                'period' => '2026-01',
                'staff_name' => 'Budi Santoso',
                'basic_salary' => 5000000,
                'allowances' => 800000,
                'bonus' => 200000,
                'deductions' => 175000,
                'net_salary' => 5825000,
                'status' => 'paid',
                'payment_method' => 'transfer',
                'paid_at' => '2026-01-31 10:00:00',
                'detailed_allowances' => json_encode([
                    ['name' => 'Tunjangan Jabatan', 'amount' => 500000],
                    ['name' => 'Uang Makan', 'amount' => 300000],
                ]),
                'detailed_deductions' => json_encode([
                    ['name' => 'BPJS Kesehatan', 'amount' => 100000],
                    ['name' => 'PPh 21', 'amount' => 50000],
                    ['name' => 'Kasbon', 'amount' => 25000],
                ]),
            ]];
        }
        return new OwnerReportStatement($rows);
    }
}
final class OwnerReportStatement extends PDOStatement {
    public array $rows;
    public function __construct(array $rows) { $this->rows = $rows; }
    public function execute(?array $params = null): bool { return true; }
    public function fetchAll(int $mode = PDO::FETCH_DEFAULT, mixed ...$args): array { return $this->rows; }
    public function fetchColumn(int $column = 0): mixed { return 0; }
}

$pdo = new OwnerReportFixture();

// 1) Tipe laporan gabungan terdaftar.
$types = tamasyaCanonicalReportTypes();
verify(isset($types['owner_report']), 'owner_report terdaftar di katalog laporan');

// 2) Helper gaji menyingkap rincian potongan & tunjangan per komponen.
$sal = tamasyaCanonicalReportSalarySheets($pdo, '2026-01', '2026-01');
verify($sal['summary']['Jumlah Slip'] === 1, 'salary: satu slip terbaca');
verify(abs($sal['summary']['Total Potongan'] - 175000.0) < 0.001, 'salary: total potongan 175000');
verify(abs($sal['summary']['Total Tunjangan'] - 800000.0) < 0.001, 'salary: total tunjangan 800000');
verify(abs($sal['summary']['Total Gaji Bersih'] - 5825000.0) < 0.001, 'salary: total gaji bersih 5825000');
$ded = $sal['sheets']['Rincian Potongan'];
$dedSum = array_sum(array_map(fn($r) => (float)$r['Nominal'], $ded));
verify(count($ded) === 3, 'salary: rincian potongan berisi 3 komponen');
verify(abs($dedSum - 175000.0) < 0.001, 'salary: jumlah rincian potongan = total potongan');
verify(in_array('BPJS Kesehatan', array_column($ded, 'Komponen'), true), 'salary: komponen BPJS Kesehatan muncul');
verify(count($sal['sheets']['Rincian Tunjangan']) === 2, 'salary: rincian tunjangan berisi 2 komponen');
$gajiRow = $sal['sheets']['Gaji'][0];
verify(isset($gajiRow['Rincian Potongan']) && strpos($gajiRow['Rincian Potongan'], 'BPJS Kesehatan: 100.000') !== false, 'salary: baris karyawan memuat keterangan potongan BPJS sesuai input');
verify(strpos($gajiRow['Rincian Potongan'], 'PPh 21: 50.000') !== false && strpos($gajiRow['Rincian Potongan'], 'Kasbon: 25.000') !== false, 'salary: seluruh komponen potongan input tertulis di baris karyawan');
verify(isset($gajiRow['Rincian Tunjangan']) && strpos($gajiRow['Rincian Tunjangan'], 'Tunjangan Jabatan: 500.000') !== false, 'salary: keterangan tunjangan sesuai input tertulis di baris karyawan');

// 3) Snapshot owner_report menggabungkan keuangan + gaji + potongan.
$snap = tamasyaCanonicalReportSnapshot($pdo, ['role' => 'owner', 'name' => 'Owner'], 'owner_report', '2026-01-01', '2026-01-31');
verify(($snap['success'] ?? false) === true, 'owner_report: snapshot berhasil');
verify($snap['meta']['role'] === 'owner', 'owner_report: dapat dibuat role owner (bos)');
verify(isset($snap['summary']['Pendapatan Operasional Diakui']), 'owner_report: ringkasan penerimaan ada');
verify(isset($snap['summary']['Beban Operasional Diakui']), 'owner_report: ringkasan pengeluaran ada');
verify(abs($snap['summary']['Total Potongan Gaji'] - 175000.0) < 0.001, 'owner_report: total potongan gaji di ringkasan');
verify(abs($snap['summary']['Total Gaji Bersih'] - 5825000.0) < 0.001, 'owner_report: total gaji bersih di ringkasan');
foreach (['Transaksi', 'Kas & Bank', 'Pajak', 'Gaji', 'Rincian Potongan', 'Rincian Tunjangan'] as $sheet) {
    verify(isset($snap['sheets'][$sheet]), 'owner_report: sheet "' . $sheet . '" ada');
}
$ownerDed = $snap['sheets']['Rincian Potongan'];
verify(in_array('PPh 21', array_column($ownerDed, 'Komponen'), true), 'owner_report: potongan PPh 21 ikut terbawa');

// 4) Render PDF/XLSX/CSV memuat rincian potongan.
$csv = tamasyaCanonicalReportCsv($snap);
verify(strpos($csv, 'Rincian Potongan') !== false && strpos($csv, 'BPJS Kesehatan') !== false, 'CSV memuat rincian potongan');
$xlsx = tamasyaCanonicalReportXlsx($snap);
verify(str_starts_with($xlsx, "PK"), 'XLSX terbentuk (zip)');
$pdf = tamasyaCanonicalReportPdf($snap);
verify(str_starts_with($pdf, '%PDF-') && strpos($pdf, 'Rincian Potongan') !== false, 'PDF memuat rincian potongan');

echo "OWNER REPORT REGRESSION: {$pass} PASS, {$fail} FAIL\n";
exit($fail ? 1 : 0);
