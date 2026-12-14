<?php
declare(strict_types=1);

if (isset($_GET['draft_api'])) {
    require dirname(__DIR__) . '/templates/draft_api.php';
    handleDraftApi();
}

function escape(string $value): string
{
    return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8', false);
}

$groups = [
    'Dokumen' => [
        'doc_number' => ['No. dokumen', '001/LK-KLBI/2024'],
        'work_unit' => ['Unit kerja', 'Fisik Investasi dan Kalibrasi'],
        'doc_date' => ['Tanggal dokumen', '', 'date'],
        'doc_revision' => ['Revisi', '2'],
    ],
    'Identitas Alat yang Dikalibrasi' => [
        'certificate_number' => ['No. sertifikat'],
        'equipment_name' => ['Nama alat'],
        'measuring_range' => ['Rentang ukur'],
        'resolution' => ['Resolusi'],
        'type_model' => ['Tipe / model'],
        'brand' => ['Merk / Buatan'],
        'serial_number' => ['Nomor Seri (SN)'],
        'calibration_date' => ['Tanggal kalibrasi', '', 'date'],
        'owner_section' => ['Pemilik Alat'],
        'calibration_method' => ['Metode Kalibrasi'],
    ],
    'Data Alat Standar & Kondisi Lingkungan' => [
        'std_name' => ['Nama alat standar'],
        'std_certificate_number' => ['No. sertifikat standar'],
        'std_certificate_date' => ['Tanggal sertifikat standar', '', 'date'],
        'std_traceability' => ['Ketertelusuran'],
        'calibration_location' => ['Lokasi kalibrasi', 'Ruang Kalibrasi'],
        'env_temperature' => ['Suhu'],
        'env_humidity' => ['Kelembapan'],
    ],
    'Hasil pengukuran' => [
        'measurement_unit' => ['Satuan'],
        'uncertainty_u95' => ['U 95%'],
        'uncertainty_u95_rounded' => ['Nilai pembulatan'],
    ],
    'Pemeriksaan dan kalibrasi' => [
        'checked_by_name' => ['Nama pemeriksa'],
        'checked_date' => ['Tanggal pemeriksaan', '', 'date'],
        'calibrated_by_name' => ['Nama kalibrator'],
        'calibrated_by_date' => ['Tanggal kalibrasi (tanda tangan)', '', 'date'],
    ],
];

$standardEquipment = array_column(
    json_decode(file_get_contents(dirname(__DIR__) . '/templates/standard-equipment.json'), true, 512, JSON_THROW_ON_ERROR),
    null,
    'id'
);

$columns = ['scale' => 'Skala Pengukuran', 'm1' => 'Pengukuran 1', 'm2' => 'Pengukuran 2', 'm3' => 'Pengukuran 3', 'average' => 'Rata-Rata'];

function field(mixed $value): string
{
    return is_string($value) ? trim($value) : '';
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require dirname(__DIR__) . '/vendor/autoload.php';

    $worksheet = [];
    foreach ($groups as $fields) {
        foreach ($fields as $key => $definition) {
            $value = field($_POST[$key] ?? '');
            if ($value !== '') {
                $worksheet[$key] = $value;
            }
        }
    }
    $standardId = field($_POST['standard_equipment_id'] ?? '');
    if ($standardId !== '') {
        $standard = $standardEquipment[$standardId] ?? null;
        if ($standard === null) {
            http_response_code(422);
            exit('Alat standar yang dipilih tidak tersedia.');
        }
        $worksheet['std_name'] = $standard['name'];
        $worksheet['std_certificate_number'] = $standard['certificate_number'] ?? '';
        $worksheet['std_certificate_date'] = $standard['certificate_date'] ?? '';
        if (isset($standard['traceability'])) {
            $worksheet['std_traceability'] = $standard['traceability'];
        }
    }

    $worksheet['equipment_category'] = field($_POST['equipment_category'] ?? '');
    $worksheet['additional_notes'] = field($_POST['additional_notes'] ?? '');
    $worksheet['is_draft'] = isset($_POST['is_draft']);
    foreach ((array) ($_POST['measurements'] ?? []) as $input) {
        $row = [];
        foreach ($columns as $key => $label) {
            $row[$key] = field($input[$key] ?? '');
        }
        $worksheet['measurements'][] = $row;
    }

    $months = ['Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni',
        'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember'];
    $documentDate = $worksheet['doc_date'] ?? $worksheet['calibration_date'] ?? '';
    $date = DateTimeImmutable::createFromFormat('!Y-m-d', $documentDate);
    $worksheet['doc_date_formatted'] = $date
        ? $date->format('d') . ' ' . $months[(int) $date->format('n') - 1] . ' ' . $date->format('Y')
        : ($documentDate ?: '-');

    foreach (['calibration_date', 'std_certificate_date', 'checked_date', 'calibrated_by_date'] as $key) {
        if (isset($worksheet[$key])) {
            $date = DateTimeImmutable::createFromFormat('!Y-m-d', $worksheet[$key]);
            $target = $key === 'calibration_date' ? 'calibration_date_formatted' : $key;
            $worksheet[$target] = $date ? $date->format('d-m-Y') : $worksheet[$key];
        }
    }

    foreach (['checked_signature', 'calibrated_signature'] as $key) {
        $upload = $_FILES[$key] ?? [];
        if (($upload['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
            continue;
        }
        $path = $upload['tmp_name'] ?? '';
        $info = is_uploaded_file($path) ? getimagesize($path) : false;
        if (($upload['error'] ?? null) !== UPLOAD_ERR_OK || !$info
            || ($upload['size'] ?? 0) > 2 * 1024 * 1024
            || !in_array($info['mime'], ['image/png', 'image/jpeg'], true)
            || $info[0] * $info[1] > 16000000) {
            http_response_code(422);
            exit('Gunakan gambar tanda tangan PNG atau JPEG dengan ukuran maksimal 2 MB dan 16 megapiksel.');
        }
        $worksheet[$key] = 'data:' . $info['mime'] . ';base64,' . base64_encode(file_get_contents($path));
    }

    ob_start();
    require dirname(__DIR__) . '/templates/calibration_worksheet.php';
    $html = ob_get_clean();
    $candidateFontDirs = array_filter([
        getenv('LKK_ARIAL_NARROW_DIR') ?: '',
        dirname(__DIR__) . '/templates/fonts',
        PHP_OS_FAMILY === 'Windows' ? (getenv('WINDIR') ?: 'C:/Windows') . '/Fonts' : '',
    ]);
    $fontDirectory = '';
    $regular = '';
    $bold = '';
    foreach ($candidateFontDirs as $dir) {
        if (is_readable($dir . '/ARIALN.TTF') && is_readable($dir . '/ARIALNB.TTF')) {
            $fontDirectory = $dir;
            $regular = $dir . '/ARIALN.TTF';
            $bold = $dir . '/ARIALNB.TTF';
            break;
        }
    }
    $options = new Dompdf\Options();
    $options->setDefaultPaperSize('a4');
    $options->setDefaultPaperOrientation('portrait');
    $options->setDpi(96);
    $hasArialNarrow = $fontDirectory !== '';
    if ($hasArialNarrow) {
        $fontCache = sys_get_temp_dir() . '/lkk-dompdf-fonts';
        if (!is_dir($fontCache)) {
            mkdir($fontCache, 0700, true);
        }
        $options->setFontDir($fontCache);
        $options->setFontCache($fontCache);
        $options->setChroot([...$options->getChroot(), $fontDirectory]);
    }
    $pdf = new Dompdf\Dompdf($options);
    if ($hasArialNarrow) {
        $metrics = $pdf->getFontMetrics();
        $metrics->registerFont(['family' => 'Arial Narrow', 'style' => 'normal', 'weight' => 'normal'], $regular);
        $metrics->registerFont(['family' => 'Arial Narrow', 'style' => 'normal', 'weight' => 'bold'], $bold);
    }
    $pdf->loadHtml($html, 'UTF-8');
    $pdf->setPaper('a4', 'portrait');
    $pdf->render();
    $name = preg_replace('/[^A-Za-z0-9_-]/', '_', $worksheet['equipment_name'] ?? 'Alat');
    $pdf->stream('Lembar_Kerja_Kalibrasi_' . $name . '.pdf', ['Attachment' => false]);
    exit;
}
?>
<!doctype html>
<html lang="id">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Lembar Kerja Kalibrasi</title>
<link rel="stylesheet" href="form.css?v=<?= filemtime(__DIR__ . '/form.css') ?>">
</head>
<body>
<main>
<header class="workspace-header">
    <img src="peruri-logo.jpg" alt="PERURI">
    <h1>Lembar Kerja Kalibrasi</h1>
</header>
<section class="draft-library" aria-labelledby="draft-title">
    <h2 id="draft-title">Draf per barang</h2>
    <p>Buka draf untuk melanjutkan pekerjaan, atau tambahkan barang baru.</p>
    <button id="start-item" type="button">+ Input Barang Baru</button>
    <?php $localDraftAccess = !getenv('VERCEL') && in_array($_SERVER['REMOTE_ADDR'] ?? '', ['127.0.0.1', '::1'], true); ?>
    <div id="draft-auth" <?= $localDraftAccess ? 'hidden' : '' ?>>
    <label>Kunci akses draf <input id="draft-key" type="password" autocomplete="off"></label>
    <button id="connect-drafts" type="button">Buka Draf PostgreSQL</button>
    <button id="migrate-drafts" type="button">Salin Draf Browser ke PostgreSQL</button>
    </div>
    <label>Cari kelompok atau barang <input id="draft-search" type="search"></label>
    <div id="draft-list"></div>
    <p id="draft-status" role="status" aria-live="polite"></p>
</section>
<form method="post" enctype="multipart/form-data" target="_blank" hidden>
    <button id="back-to-drafts" type="button">Kembali ke Daftar Draf</button>
    <section class="draft-editor">
        <label>Kelompok pekerjaan <input id="draft-group" placeholder="Contoh: Kalibrasi Desember 2026"></label>
        <label>Nama draf barang <input id="draft-name" placeholder="Contoh: Penggaris Besi — SN 001"></label>
        <p id="draft-current">Barang baru, belum disimpan.</p>
    </section>
    <div class="document-header">
        <div class="document-logo"><img src="peruri-logo.jpg" alt="PERURI"></div>
        <div class="document-title">
            <div>DIVISI TEKNIK DAN JAMINAN KEANDALAN</div>
            <div>FISIK INVESTASI MESIN DAN KALIBRASI</div>
        </div>
        <div class="document-fields">
            <?php foreach ($groups['Dokumen'] as $key => $definition): ?>
                <label><span><?= escape($definition[0]) ?></span>
                    <input name="<?= escape($key) ?>" type="<?= escape($definition[2] ?? 'text') ?>"
                        value="<?= escape($definition[1] ?? '') ?>">
                </label>
            <?php endforeach; ?>
        </div>
    </div>
    <label class="category">Jenis Kalibrasi
        <select name="equipment_category">
            <option value="internal">Internal</option>
            <option value="external">Eksternal</option>
        </select>
    </label>
    <div class="equipment-panels">
    <?php foreach (array_slice($groups, 1, 2) as $group => $fields): ?>
        <section class="equipment-panel">
            <div class="panel-heading"><h2><?= escape($group) ?></h2><button type="button" class="reset reset-panel">Reset</button></div>
            <div class="equipment-fields">
                <?php foreach ($fields as $key => $definition): ?>
                    <label class="<?= in_array($key, ['certificate_number', 'equipment_name', 'std_name', 'std_certificate_number', 'calibration_location'], true) ? 'wide' : '' ?>">
                        <?= escape($definition[0]) ?>
                        <?php if ($key === 'std_name'): ?>
                            <select name="standard_equipment_id" id="standard-equipment">
                                <option value="">Pilih alat standar</option>
                                <?php foreach ($standardEquipment as $standard): ?>
                                    <option value="<?= escape((string) $standard['id']) ?>"
                                        data-certificate="<?= escape($standard['certificate_number'] ?? '') ?>"
                                        data-date="<?= escape($standard['certificate_date'] ?? '') ?>"
                                        data-traceability="<?= escape($standard['traceability'] ?? '') ?>">
                                        <?= escape($standard['name']) ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        <?php else: ?>
                        <span class="equipment-input">
                        <?php $unit = ['env_temperature' => '°C', 'env_humidity' => 'RH'][$key] ?? ''; ?>
                        <input<?= $unit ? ' class="with-unit"' : '' ?><?= in_array($key, ['std_certificate_number', 'std_certificate_date'], true) ? ' readonly' : '' ?> name="<?= escape($key) ?>" type="<?= escape($definition[2] ?? 'text') ?>"
                            value="<?= escape($definition[1] ?? '') ?>">
                        <?php if ($unit): ?><span class="unit-suffix"><?= escape($unit) ?></span><?php endif; ?>
                        </span>
                        <?php endif; ?>
                    </label>
                <?php endforeach; ?>
            </div>
        </section>
    <?php endforeach; ?>
    </div>
    <section class="results">
        <div class="results-header">
            <h2>Hasil Kalibrasi :</h2>
            <label>Satuan (Unit): <input name="measurement_unit" placeholder="mm"></label>
            <button type="button" class="reset" id="reset-table">Reset Tabel</button>
            <button type="button" id="add-row">+ Tambah Baris</button>
        </div>
            <div class="table"><table>
                <thead><tr><?php foreach ($columns as $label): ?><th scope="col"><?= escape($label) ?><br><span class="measurement-unit">(...)</span></th><?php endforeach; ?><th scope="col" class="row-action"><span class="sr-only">Aksi</span></th></tr></thead>
                <tbody id="measurements">
                <?php for ($row = 0; $row < 7; $row++): ?>
                    <tr>
                    <?php foreach ($columns as $key => $label): ?>
                        <td><span class="mobile-cell-label" aria-hidden="true"><?= escape($label) ?></span><input inputmode="decimal" placeholder="<?= $key === 'scale' ? 'e.g. 25' : '25.000' ?>" name="measurements[<?= $row ?>][<?= escape($key) ?>]"
                            aria-label="<?= escape($label . ', baris ' . ($row + 1)) ?>"></td>
                    <?php endforeach; ?>
                    <td class="row-action"><button type="button" class="remove-row" aria-label="Hapus baris"><span class="desktop-remove" aria-hidden="true">&times;</span><span class="mobile-remove" aria-hidden="true">Hapus baris</span></button></td>
                    </tr>
                <?php endfor; ?>
                </tbody>
            </table></div>
            <div class="uncertainty">
                <label><span>U 95% =</span>
                    <input name="uncertainty_u95">
                    <span class="measurement-unit">(...)</span>
                </label>
                <label><span>Nilai Pembulatan =</span>
                    <input name="uncertainty_u95_rounded">
                    <span class="measurement-unit">(...)</span>
                </label>
            </div>
            <label class="notes">Catatan (maksimal 5 baris)
                <textarea name="additional_notes" rows="5"></textarea>
            </label>
    </section>
    <section class="signatures">
        <h2>Pemeriksaan dan Kalibrasi</h2>
        <div class="equipment-panels">
            <?php foreach (['Pemeriksa' => ['checked_by_name', 'checked_date', 'checked_signature'],
                            'Kalibrator' => ['calibrated_by_name', 'calibrated_by_date', 'calibrated_signature']] as $role => [$name, $date, $signature]): ?>
                <section class="signature-panel">
                    <h3><?= escape($role) ?></h3>
                    <div>
                        <label>Nama <?= escape($role) ?> <input name="<?= escape($name) ?>"></label>
                        <label>Tanggal <input type="date" name="<?= escape($date) ?>"></label>
                        <label>Tanda Tangan <?= escape($role) ?>
                            <input type="file" name="<?= escape($signature) ?>" accept="image/png,image/jpeg">
                        </label>
                    </div>
                </section>
            <?php endforeach; ?>
        </div>
    </section>
    <div class="actions">
        <label><input type="checkbox" name="is_draft"> Tandai sebagai draf</label>
        <button id="new-draft" type="button" class="secondary-action">Barang Baru</button>
        <button type="submit">Pratinjau PDF</button>
        <button id="save-draft" type="button">Simpan Draf</button>
    </div>
</form>
</main>
<script>
const measurements = document.querySelector('#measurements');
const initialRows = measurements.innerHTML;
const unitInput = document.querySelector('[name="measurement_unit"]');

unitInput.addEventListener('input', () => {
    for (const label of document.querySelectorAll('.measurement-unit')) {
        label.textContent = '(' + (unitInput.value.trim() || '...') + ')';
    }
});

const standardSelect = document.querySelector('#standard-equipment');

function fillStandardCertificate() {
    const selected = standardSelect.selectedOptions[0];
    document.querySelector('[name="std_certificate_number"]').value = selected.dataset.certificate || '';
    document.querySelector('[name="std_certificate_date"]').value = selected.dataset.date || '';
    document.querySelector('[name="std_traceability"]').value = selected.dataset.traceability || '';
}

standardSelect.addEventListener('change', fillStandardCertificate);
window.addEventListener('pageshow', fillStandardCertificate);

for (const button of document.querySelectorAll('.reset-panel')) {
    button.addEventListener('click', () => {
        for (const input of button.closest('section').querySelectorAll('input')) {
            input.value = input.defaultValue;
        }
        if (button.closest('section').contains(standardSelect)) {
            standardSelect.selectedIndex = 0;
            fillStandardCertificate();
        }
    });
}

document.querySelector('#reset-table').addEventListener('click', () => {
    measurements.innerHTML = initialRows;
    for (const input of document.querySelectorAll('.uncertainty input')) input.value = '';
});

measurements.addEventListener('click', (event) => {
    const button = event.target.closest('.remove-row');
    if (!button) return;
    const row = button.closest('tr');
    if (measurements.rows.length > 1) row.remove();
    else for (const input of row.querySelectorAll('input')) input.value = '';
});

let nextRow = measurements.rows.length;
document.querySelector('#add-row').addEventListener('click', () => {
    const index = nextRow++;
    const row = measurements.rows[0].cloneNode(true);
    for (const input of row.querySelectorAll('input')) {
        input.name = input.name.replace(/\[\d+\]/, '[' + index + ']');
        input.setAttribute('aria-label', input.getAttribute('aria-label').replace(/baris \d+/, 'baris ' + (index + 1)));
        input.value = '';
    }
    measurements.append(row);
    row.querySelector('input').focus();
});
</script>
<style>
.draft-library { margin-bottom:24px; padding:20px; border:1px solid #cbd5e1; border-radius:12px; background:white; }
[hidden] { display:none !important; }
.draft-library > label { margin-top:16px; }
.draft-library p,.draft-editor p { font-size:13px; margin:10px 0; color:#475569; }
.draft-library h2 { margin:0 0 12px; }
.draft-editor { display:grid; gap:12px; padding-bottom:16px; border-bottom:1px solid #cbd5e1; }
.draft-buttons { display:flex; gap:10px; flex-wrap:wrap; }
#draft-list section { margin-top:16px; border-top:1px solid #e2e8f0; padding-top:12px; }
#draft-list h3 { font-size:14px; font-weight:700; margin-bottom:8px; }
.draft-item { display:flex; align-items:center; justify-content:space-between; gap:12px; padding:8px 0; }
.draft-item span { overflow-wrap:anywhere; font-size:14px; }
.draft-table-wrap { overflow-x:auto; border:1px solid #e2e8f0; border-radius:10px; }
.draft-library .draft-table { width:100%; min-width:560px; border-collapse:collapse; text-align:left; }
.draft-library .draft-table th { padding:12px 16px; background:#f8fafc; border:0; border-bottom:1px solid #e2e8f0; color:#475569; font-size:12px; font-weight:600; }
.draft-library .draft-table td { padding:12px 16px; border:0; border-bottom:1px solid #e2e8f0; background:white; font-size:14px; text-align:left; }
.draft-library .draft-table tr:last-child td { border-bottom:0; }
.draft-library .draft-table tbody tr:hover td { background:#f8fafc; }
.draft-library .draft-table th:last-child,.draft-library .draft-table td:last-child { width:140px; text-align:right; }
.draft-library .draft-table td:first-child { font-weight:600; overflow-wrap:anywhere; }
.draft-library .draft-table td:nth-child(2) { width:210px; color:#64748b; white-space:nowrap; }
.draft-library .draft-table button { white-space:nowrap; }
.draft-editor { grid-template-columns:repeat(2,minmax(0,1fr)); }
.draft-editor p { grid-column:1/-1; margin:0; }
.actions { gap:10px; padding-top:20px; }
.actions button { min-height:40px; }
#save-draft { background:#1d4ed8; color:white; }
#save-draft:hover { background:#1e40af; }
#save-draft:disabled { opacity:0.6; cursor:wait; }
.actions button.secondary-action { background:#f1f5f9; color:#334155; }
.actions label { margin-right:auto; }
@media(max-width:639px) { .draft-editor { grid-template-columns:1fr; } .draft-library { padding:16px; } .draft-library .draft-table td,.draft-library .draft-table th { padding:10px; } }
#draft-status { min-height:20px; }
body { background:#edf3f6; color:#173247; }
main { max-width:1200px; }
.workspace-header { display:flex; align-items:center; gap:24px; padding:24px 28px; margin-bottom:24px; border:1px solid #d8e5eb; border-radius:18px; background:linear-gradient(110deg,#fff 50%,#e2f3ef); box-shadow:0 6px 24px #153b4b06; }
.workspace-header img { width:100px; height:auto; padding-right:20px; border-right:1px solid #d6e4e8; }
.workspace-header h1 { margin:0; font-size:clamp(21px,3vw,30px); letter-spacing:-0.7px; color:#163c50; }
.draft-library { border:1px solid #d6e3e9; border-radius:18px; padding:26px; box-shadow:0 8px 28px #12374905; }
.draft-library h2 { font-size:17px; text-transform:none; letter-spacing:0; }
#start-item { background:#087f74; color:white; padding:11px 18px; margin:6px 0 4px; border-radius:9px; }
#start-item:hover { background:#06685f; }
#draft-search { max-width:520px; background:#f7fafb; padding:11px 13px; }
#draft-list section { margin-top:24px; border:0; padding:0; }
#draft-list h3 { color:#245166; font-size:14px; padding:0 0 12px; margin:0; }
.draft-library .draft-table th { background:#eaf3f5; color:#426171; padding:13px 16px; }
.draft-library .draft-table td { padding:14px 16px; }
.draft-library .draft-table tbody tr:nth-child(even) td { background:#fafcfd; }
.draft-library .draft-table tbody tr:hover td { background:#eef8f5; }
.draft-library .draft-table button { background:#e1f2ed; color:#076b60; border:1px solid #baded4; border-radius:8px; }
.draft-library .draft-table button:hover { background:#cce8df; }
form { border-radius:18px; border-color:#d6e3e9; box-shadow:0 8px 28px #12374905; }
#back-to-drafts { background:#edf3f6; color:#365769; }
.draft-editor { padding:18px; background:#f0f7f7; border:1px solid #d4e6e4; border-radius:12px; }
.equipment-panel { background:white; border:1px solid #dbe6ec; border-top:3px solid #199b8a; padding:20px; box-shadow:0 4px 16px #17324704; }
.equipment-panel:nth-child(2) { border-top-color:#5e8aba; }
.panel-heading { padding-bottom:12px; margin-bottom:16px; }
.panel-heading h2 { color:#21536a; font-size:13px; }
input:not([type=checkbox]),select,textarea { border-color:#ccdce4; border-radius:8px; transition:border-color .15s,box-shadow .15s; }
input:not([type=checkbox]):focus,select:focus,textarea:focus { outline:none; border-color:#178d7f; box-shadow:0 0 0 3px #148c7b19; }
input[readonly] { background:#f1f5f8; color:#5d7583; }
.results-header { background:#e5f2ee; border-color:#c4dfd7; padding:14px 16px; }
.results-header h2 { color:#126657; }
.results-header #add-row { background:#087f74; }
.signature-panel { background:white; }
.signature-panel h3 { background:#edf3f8; color:#305b78; }
.actions { padding:18px; border:1px solid #dce8eb; border-radius:12px; background:#f5f9fa; }
#save-draft { background:#087f74; padding:11px 22px; border-radius:8px; }
#save-draft:hover { background:#06685f; }
.actions button[type=submit] { background:white; color:#28536b; border:1px solid #bfd2de; border-radius:8px; }
.actions button[type=submit]:hover { background:#eaf2f7; }
button { transition:background .15s,box-shadow .15s; }
button:focus-visible { outline:3px solid #64b6a9; outline-offset:3px; }
@media(max-width:639px) {
    .workspace-header { gap:14px; padding:18px 16px; }
    .workspace-header img { width:78px; padding-right:14px; }
    .draft-library { padding:18px 14px; }
    .equipment-panel { padding:14px; }
    .actions { padding:14px; }
}
.workspace-header { background:linear-gradient(110deg,#fff 50%,#e7edf8); }
#start-item,#save-draft,.results-header #add-row { background:#172e57; color:white; }
#start-item:hover,#save-draft:hover { background:#0f2141; }
.draft-editor { background:#eef2f9; border-color:#d1dced; }
.equipment-panel,.equipment-panel:nth-child(2) { border-top-color:#243f70; }
.panel-heading h2,.results-header h2,#draft-list h3 { color:#1c355d; }
.results-header { background:#e7edf7; border-color:#c6d3e8; }
.draft-library .draft-table th { background:#e9eef7; color:#243e65; }
.draft-library .draft-table tbody tr:hover td { background:#eef3fb; }
.draft-library .draft-table button { background:#e9eef8; color:#203b66; border-color:#c9d5e9; }
.draft-library .draft-table button:hover { background:#d9e3f3; }
input:not([type=checkbox]):focus,select:focus,textarea:focus { border-color:#294978; box-shadow:0 0 0 3px #29497820; }
button:focus-visible { outline-color:#7490bc; }
.draft-pagination { display:flex; align-items:center; flex-wrap:wrap; gap:8px; padding-top:14px; }
.draft-pagination span { margin-right:auto; font-size:12px; color:#52657e; }
.draft-pagination button { border:1px solid #c9d5e9; background:white; color:#203b66; padding:8px 12px; border-radius:7px; }
.draft-pagination button:hover:not(:disabled) { background:#e9eef8; }
.draft-pagination button:disabled { opacity:0.4; cursor:default; }
@media(max-width:639px) { .draft-pagination span { width:100%; } }
button { position:relative; transition:background-color .18s ease,color .18s ease,border-color .18s ease,box-shadow .18s ease,transform .18s ease; }
button:not(:disabled):hover { transform:translateY(-1px); box-shadow:0 4px 10px #172e5718; }
button:not(:disabled):active { transform:translateY(0) scale(.98); box-shadow:0 1px 3px #172e5715; }
button:disabled { transform:none; box-shadow:none; }
button[aria-busy=true] { cursor:wait; }
button[aria-busy=true]::after { content:''; display:inline-block; width:12px; height:12px; margin-left:9px; border:2px solid currentColor; border-right-color:transparent; border-radius:50%; vertical-align:middle; animation:button-spin .7s linear infinite; }
@keyframes button-spin { to { transform:rotate(360deg); } }
@media(prefers-reduced-motion:reduce) { button { transition:none; } button:not(:disabled):hover,button:not(:disabled):active { transform:none; } button[aria-busy=true]::after { animation:none; } }
</style>
<script>
<?php readfile(__DIR__ . '/drafts.js'); ?>
</script>
</body>
</html>

