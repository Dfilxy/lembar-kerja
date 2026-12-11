<?php
declare(strict_types=1);

function downloadWorksheetWord(array $worksheet): void
{
    $word = new \PhpOffice\PhpWord\PhpWord();
    $word->setDefaultFontName('Arial Narrow');
    $word->setDefaultFontSize(9);
    $word->setDefaultParagraphStyle(['spaceAfter' => 0, 'spaceBefore' => 0, 'lineHeight' => 1.2]);
    $section = $word->addSection([
        'pageSizeW' => 11906, 'pageSizeH' => 16838,
        'marginTop' => 680, 'marginBottom' => 680,
        'marginLeft' => 850, 'marginRight' => 850,
    ]);
    $width = 10206;
    $value = static fn(string $key): string => (string) ($worksheet[$key] ?? '');
    $tableStyle = ['borderSize' => 6, 'borderColor' => '000000',
        'cellMarginTop' => 35, 'cellMarginBottom' => 35,
        'cellMarginLeft' => 70, 'cellMarginRight' => 70,
        'layout' => 'fixed', 'width' => $width, 'unit' => 'dxa'];
    $center = ['alignment' => 'center'];
    $heading = $section->addTable($tableStyle);
    $metaRows = [];
    foreach (['No Dokumen' => $worksheet['doc_number'] ?? '001/LK-KLBI/2024',
        'Unit Kerja' => $worksheet['work_unit'] ?? 'Fisik Investasi dan Kalibrasi',
        'Tanggal Dokumen' => $value('doc_date_formatted'), 'Revisi' => $worksheet['doc_revision'] ?? '2'] as $label => $text) {
        $metaRows[] = [$label, $text];
    }
    foreach ($metaRows as $index => [$label, $text]) {
        $heading->addRow(360, ['cantSplit' => true]);
        $logo = $heading->addCell(1840, ['valign' => 'center', 'vMerge' => $index === 0 ? 'restart' : 'continue']);
        if ($index === 0) {
            $logo->addImage(__DIR__ . '/peruri-logo.jpg', ['width' => 82, 'alignment' => 'center']);
        }
        $title = $heading->addCell(5100, ['valign' => 'center', 'vMerge' => $index % 2 === 0 ? 'restart' : 'continue']);
        if ($index % 2 === 0) {
            $title->addText($index === 0 ? 'DIVISI TEKNIK DAN JAMINAN KEANDALAN' : 'FISIK INVESTASI MESIN DAN KALIBRASI', ['bold' => true, 'size' => 9.75], $center);
        }
        $heading->addCell(1531, ['valign' => 'center', 'borderRightSize' => 0])->addText($label, ['size' => 6.75, 'bold' => true]);
        $heading->addCell(1735, ['valign' => 'center', 'borderLeftSize' => 0])->addText(': ' . $text, ['size' => 6.75, 'bold' => true]);
    }
    $section->addText(($worksheet['equipment_category'] ?? '') === 'external' ? 'KALIBRASI EKSTERNAL' : 'KALIBRASI INTERNAL', ['bold' => true, 'size' => 9.75], ['alignment' => 'center', 'spaceBefore' => 225]);
    $section->addText('LEMBAR KERJA KALIBRASI', ['bold' => true], ['alignment' => 'center', 'spaceBefore' => 30, 'spaceAfter' => 150]);
    $info = $section->addTable(['layout' => 'fixed', 'width' => $width, 'unit' => 'dxa',
        'cellMarginTop' => 15, 'cellMarginBottom' => 15,
        'cellMarginLeft' => 45, 'cellMarginRight' => 45]);
    $identity = ['No. Sertifikat' => 'certificate_number', 'Nama Alat' => 'equipment_name',
        'Rentang ukur' => 'measuring_range', 'Resolusi' => 'resolution', 'Tipe/Model' => 'type_model',
        'Nomor Seri' => 'serial_number', 'Merk/Buatan' => 'brand', 'Tanggal Kalibrasi' => 'calibration_date_formatted',
        'Metode kalibrasi' => 'calibration_method', 'Pemilik Alat' => 'owner_section'];
    $standard = ['Data Alat Standar' => '', 'Nama' => 'std_name', 'No. Sertifikat' => 'std_certificate_number',
        'Tanggal Sertifikat' => 'std_certificate_date', 'Ketertelusuran' => 'std_traceability',
        ' ' => '', 'Lokasi Kalibrasi' => 'calibration_location',
        'Kondisi Lingkungan' => 'env_temperature', '  ' => 'env_humidity', '   ' => ''];
    $labels = [array_keys($identity), array_keys($standard)];
    $keys = [array_values($identity), array_values($standard)];
    for ($i = 0; $i < 10; $i++) {
        $info->addRow(290, ['cantSplit' => true]);
        for ($column = 0; $column < 2; $column++) {
            $key = $keys[$column][$i];
            $text = $value($key);
            $indented = in_array($key, ['measuring_range', 'resolution', 'type_model', 'serial_number', 'brand',
                'std_name', 'std_certificate_number', 'std_certificate_date', 'std_traceability'], true);
            $labelWidth = $column === 0 ? 1939 : 2143;
            $valueWidth = 5103 - $labelWidth - 204;
            $info->addCell($labelWidth)->addText($labels[$column][$i], ['bold' => true], ['indentation' => ['left' => $indented ? 195 : 0]]);
            $info->addCell(204)->addText(trim($labels[$column][$i]) !== '' ? ':' : '');
            if (in_array($key, ['env_temperature', 'env_humidity'], true)) {
                $run = $info->addCell($valueWidth)->addTextRun(['tabs' => [new \PhpOffice\PhpWord\Style\Tab('right', $valueWidth - 100)]]);
                $run->addText($text);
                $run->addText("\t" . ($key === 'env_temperature' ? '°C' : 'RH'), ['bold' => true]);
            } else {
                $info->addCell($valueWidth)->addText($text);
            }
        }
    }
    $section->addText('', [], ['lineHeight' => 0.4, 'spaceAfter' => 75]);
    $bar = $section->addTable(array_replace($tableStyle, ['borderColor' => '64748B',
        'cellMarginTop' => 52, 'cellMarginBottom' => 52, 'cellMarginLeft' => 120]));
    $bar->addRow(310, ['cantSplit' => true]);
    $bar->addCell($width, ['bgColor' => 'CBD5E1'])->addText('Hasil Kalibrasi :', ['bold' => true]);
    $section->addText('', [], ['lineHeight' => 0.25, 'spaceAfter' => 0]);
    $measure = $section->addTable($tableStyle);
    $measure->addRow(552, ['cantSplit' => true, 'tblHeader' => true]);
    $unit = $value('measurement_unit') ?: '....';
    foreach (['Skala Pengukuran', 'Pengukuran 1', 'Pengukuran 2', 'Pengukuran 3', 'Rata-Rata'] as $label) {
        $cell = $measure->addCell(2041, ['bgColor' => 'F8FAFC']);
        $cell->addText($label, ['bold' => true], $center);
        $cell->addText('(' . $unit . ')', ['bold' => true], $center);
    }
    $rows = $worksheet['measurements'] ?? [];
    for ($i = 0; $i < max(7, count($rows)); $i++) {
        $measure->addRow(300, ['cantSplit' => true]);
        foreach (['scale', 'm1', 'm2', 'm3', 'average'] as $key) {
            $measure->addCell(2041)->addText((string) ($rows[$i][$key] ?? ''), ['bold' => $key === 'average'], $center);
        }
    }
    $measure->addRow(null, ['cantSplit' => true]);
    $uncertainty = $measure->addCell($width, ['gridSpan' => 5]);
    $uncertainty->addText('U 95% = ' . $value('uncertainty_u95'), ['bold' => true]);
    if ($value('uncertainty_u95_rounded') !== '') {
        $uncertainty->addText('Nilai Pembulatan = ' . $value('uncertainty_u95_rounded'), ['size' => 8.25, 'bold' => true]);
    }
    $section->addText('', [], ['spaceAfter' => 30, 'lineHeight' => 0.3]);
    $notes = $section->addTable($tableStyle);
    $lines = preg_split('/\r\n|\r|\n/', $value('additional_notes'));
    for ($i = 0; $i < max(2, count($lines)); $i++) {
        $notes->addRow(285, ['cantSplit' => true]);
        $notes->addCell($width)->addText($lines[$i] ?? '');
    }
    $section->addText('', [], ['spaceAfter' => 30, 'lineHeight' => 0.3]);
    $sign = $section->addTable($tableStyle);
    foreach ([['', 'Diperiksa', 'Dikalibrasi'], ['Tanggal', $worksheet['checked_date'] ?? $value('calibration_date_formatted'), $worksheet['calibrated_by_date'] ?? $value('calibration_date_formatted')],
        ['Nama', $value('checked_by_name'), $value('calibrated_by_name')], ['Tanda tangan', '', '']] as $index => $texts) {
        $sign->addRow($index === 3 ? 1065 : 321, ['cantSplit' => true]);
        foreach ($texts as $column => $text) {
            if ($column === 0 && $index > 0) {
                $sign->addCell(1837, ['valign' => 'center', 'borderRightSize' => 0])->addText($text);
                $sign->addCell(205, ['valign' => 'center', 'borderLeftSize' => 0])->addText(':', [], ['alignment' => 'right']);
                continue;
            }
            $cell = $sign->addCell($column === 0 ? 2042 : 4082, ['valign' => 'center',
                'bgColor' => $index === 0 ? 'F8FAFC' : 'FFFFFF', 'gridSpan' => $column === 0 ? 2 : 1]);
            $cell->addText($text, ['bold' => $index === 0 || ($index === 2 && $column > 0)], $column === 0 ? [] : $center);
            if ($index === 3 && $column > 0) {
                $signature = $value($column === 1 ? 'checked_signature' : 'calibrated_signature');
                if ($signature !== '') {
                    $cell->addImage($signature, ['height' => 42, 'alignment' => 'center']);
                }
            }
        }
    }
    $name = preg_replace('/[^A-Za-z0-9_-]/', '_', $worksheet['equipment_name'] ?? 'Alat');
    header('Content-Type: application/vnd.openxmlformats-officedocument.wordprocessingml.document');
    header('Content-Disposition: attachment; filename="Lembar_Kerja_Kalibrasi_' . $name . '.docx"');
    \PhpOffice\PhpWord\IOFactory::createWriter($word, 'Word2007')->save('php://output');
}
