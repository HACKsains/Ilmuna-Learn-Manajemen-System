<?php
/**
 * ==============================================================================
 * ILMUNA LEARN — TEMPLATE SOAL (.DOCX & .XLSX), IMPORTER, PANDUAN SKOR,
 *                DAN EKSPOR ANALISIS KUESIONER, ANGKET & SURVEI PER KELAS
 * ==============================================================================
 * Zero-dependency OpenXML Engine (Native ZipArchive).
 * Endpoints:
 *   GET  ?action=download_template_docx&kuesioner_id=...&kelas_id=...&scale=...
 *   GET  ?action=download_panduan_docx
 *   GET  ?action=download_template_xlsx&kuesioner_id=...&kelas_id=...&scale=...
 *   GET  ?action=export_results_xlsx&kuesioner_id=...&kelas_id=...
 *   GET  ?action=export_ngain_xlsx&pre_kuesioner_id=...&post_kuesioner_id=...&kelas_id=...&skor_maks=...&basis=...
 *   POST action=import_file (upload .docx atau .xlsx untuk kuesioner_id)
 * ==============================================================================
 */

if (!defined('KUESIONER_TEMPLATES_EMBEDDED')) {
    require_once __DIR__ . '/../../config.php';
    require_once __DIR__ . '/../../auth.php';
    require_once __DIR__ . '/../../database.php';
    require_once __DIR__ . '/../../includes/kuesioner-schema.php';

    if (php_sapi_name() !== 'cli') {
        $sessActiveRole = $_SESSION['active_role'] ?? '';
        if (isLoggedIn() && $sessActiveRole !== '' && $sessActiveRole !== 'admin') {
            header('Location: ' . getRoleDashboardUrl($sessActiveRole) . '?error=forbidden');
            exit;
        }
        requireRole('admin');
    }

    $pdo = getDBConnection();
    ensureKuesionerSchema($pdo);
}

/* ==============================================================================
 * HELPER: XML ESCAPING & PURE OPENXML XLSX / DOCX BUILDER
 * ============================================================================== */

if (!function_exists('kueXmlEsc')) {
    function kueXmlEsc($str) {
        $s = (string)$str;
        $s = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/u', '', $s);
        return htmlspecialchars($s, ENT_XML1 | ENT_QUOTES, 'UTF-8');
    }
}

if (!function_exists('kueColLetter')) {
    function kueColLetter($idx) {
        $letter = '';
        $n = (int)$idx + 1;
        while ($n > 0) {
            $mod = ($n - 1) % 26;
            $letter = chr(65 + $mod) . $letter;
            $n = intdiv($n - $mod, 26);
        }
        return $letter;
    }
}

if (!function_exists('kueColIndex')) {
    function kueColIndex($col) {
        $col = strtoupper(preg_replace('/[^A-Z]/', '', (string)$col));
        $num = 0;
        for ($i = 0; $i < strlen($col); $i++) {
            $num = $num * 26 + (ord($col[$i]) - 64);
        }
        return max(0, $num - 1);
    }
}

/**
 * Membangun file OpenXML Excel (.xlsx) multi-sheet bergaya Lumina Gold
 * $sheets = [ ['name' => 'Sheet1', 'widths' => [8,24,...], 'rows' => [ ['cells'=>[...], 'style'=>1], ... ] ], ... ]
 * Styles:
 *   0 = Default cell (wrap, top/center align, thin border)
 *   1 = Title Banner (Navy #1D3B5E fill, bold white 13pt)
 *   2 = Table Header (Teal #0D7A87 fill, bold white 10pt, centered)
 *   3 = Zebra Row (Soft Slate #F8FAFC fill)
 *   4 = Accent Gold Info (Amber soft #FEF3C7 fill, bold #92400E)
 *   5 = Bold Highlight (Soft Teal #CCFBF1 fill, bold #0F766E)
 */
function buildKuesionerXlsxFile(array $sheets) {
    $tempFile = tempnam(sys_get_temp_dir(), 'ilmuna_kue_xlsx_');
    $zip = new ZipArchive();
    if ($zip->open($tempFile, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
        throw new RuntimeException('Gagal membuat arsip XLSX sementara.');
    }

    // [Content_Types].xml
    $overrides = '<Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/>'
               . '<Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/>';
    $sheetRels = '';
    $wbSheets = '';
    foreach ($sheets as $idx => $sh) {
        $sNum = $idx + 1;
        $safeName = substr(preg_replace('/[\[\]\:\*\?\/\\\\]/', '', (string)$sh['name']), 0, 31) ?: ("Sheet{$sNum}");
        $overrides .= '<Override PartName="/xl/worksheets/sheet' . $sNum . '.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>';
        $sheetRels .= '<Relationship Id="rId' . $sNum . '" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet' . $sNum . '.xml"/>';
        $wbSheets  .= '<sheet name="' . kueXmlEsc($safeName) . '" sheetId="' . $sNum . '" r:id="rId' . $sNum . '"/>';
    }
    $styleRelId = count($sheets) + 1;
    $sheetRels .= '<Relationship Id="rId' . $styleRelId . '" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" Target="styles.xml"/>';

    $zip->addFromString('[Content_Types].xml', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
        . '<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">'
        . '<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>'
        . '<Default Extension="xml" ContentType="application/xml"/>'
        . $overrides
        . '</Types>');

    $zip->addFromString('_rels/.rels', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
        . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
        . '<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/>'
        . '</Relationships>');

    $zip->addFromString('xl/workbook.xml', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
        . '<workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">'
        . '<sheets>' . $wbSheets . '</sheets>'
        . '</workbook>');

    $zip->addFromString('xl/_rels/workbook.xml.rels', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
        . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
        . $sheetRels
        . '</Relationships>');

    $stylesXml = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>
<styleSheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">
  <fonts count="5">
    <font><sz val="10"/><color rgb="FF1E293B"/><name val="Calibri"/></font>
    <font><b/><sz val="13"/><color rgb="FFFFFFFF"/><name val="Calibri"/></font>
    <font><b/><sz val="10"/><color rgb="FFFFFFFF"/><name val="Calibri"/></font>
    <font><b/><sz val="10"/><color rgb="FF92400E"/><name val="Calibri"/></font>
    <font><b/><sz val="10"/><color rgb="FF0F766E"/><name val="Calibri"/></font>
  </fonts>
  <fills count="7">
    <fill><patternFill patternType="none"/></fill>
    <fill><patternFill patternType="gray125"/></fill>
    <fill><patternFill patternType="solid"><fgColor rgb="FF1D3B5E"/></patternFill></fill>
    <fill><patternFill patternType="solid"><fgColor rgb="FF0D7A87"/></patternFill></fill>
    <fill><patternFill patternType="solid"><fgColor rgb="FFF8FAFC"/></patternFill></fill>
    <fill><patternFill patternType="solid"><fgColor rgb="FFFEF3C7"/></patternFill></fill>
    <fill><patternFill patternType="solid"><fgColor rgb="FFCCFBF1"/></patternFill></fill>
  </fills>
  <borders count="2">
    <border><left/><right/><top/><bottom/><diagonal/></border>
    <border>
      <left style="thin"><color rgb="FFCBD5E1"/></left>
      <right style="thin"><color rgb="FFCBD5E1"/></right>
      <top style="thin"><color rgb="FFCBD5E1"/></top>
      <bottom style="thin"><color rgb="FFCBD5E1"/></bottom>
      <diagonal/>
    </border>
  </borders>
  <cellStyleXfs count="1"><xf numFmtId="0" fontId="0" fillId="0" borderId="0"/></cellStyleXfs>
  <cellXfs count="6">
    <xf numFmtId="0" fontId="0" fillId="0" borderId="1" applyBorder="1" applyAlignment="1"><alignment vertical="top" wrapText="1"/></xf>
    <xf numFmtId="0" fontId="1" fillId="2" borderId="1" applyFont="1" applyFill="1" applyBorder="1" applyAlignment="1"><alignment horizontal="left" vertical="center" wrapText="1"/></xf>
    <xf numFmtId="0" fontId="2" fillId="3" borderId="1" applyFont="1" applyFill="1" applyBorder="1" applyAlignment="1"><alignment horizontal="center" vertical="center" wrapText="1"/></xf>
    <xf numFmtId="0" fontId="0" fillId="4" borderId="1" applyFill="1" applyBorder="1" applyAlignment="1"><alignment vertical="top" wrapText="1"/></xf>
    <xf numFmtId="0" fontId="3" fillId="5" borderId="1" applyFont="1" applyFill="1" applyBorder="1" applyAlignment="1"><alignment vertical="center" wrapText="1"/></xf>
    <xf numFmtId="0" fontId="4" fillId="6" borderId="1" applyFont="1" applyFill="1" applyBorder="1" applyAlignment="1"><alignment vertical="center" wrapText="1"/></xf>
  </cellXfs>
</styleSheet>';
    $zip->addFromString('xl/styles.xml', $stylesXml);

    foreach ($sheets as $idx => $sh) {
        $sNum = $idx + 1;
        $colsXml = '';
        if (!empty($sh['widths'])) {
            $colsXml = '<cols>';
            foreach ($sh['widths'] as $cIdx => $w) {
                $colNum = $cIdx + 1;
                $colsXml .= '<col min="' . $colNum . '" max="' . $colNum . '" width="' . (float)$w . '" customWidth="1"/>';
            }
            $colsXml .= '</cols>';
        }

        $rowsXml = '';
        $merges = [];
        foreach ($sh['rows'] as $rIdx => $rowSpec) {
            $rowNum = $rIdx + 1;
            $cells = isset($rowSpec['cells']) ? $rowSpec['cells'] : $rowSpec;
            $style = isset($rowSpec['style']) ? (int)$rowSpec['style'] : 0;
            $heightAttr = isset($rowSpec['height']) ? ' ht="' . (float)$rowSpec['height'] . '" customHeight="1"' : '';
            if (!empty($rowSpec['merge_to'])) {
                $merges[] = 'A' . $rowNum . ':' . kueColLetter((int)$rowSpec['merge_to']) . $rowNum;
            }

            $rowsXml .= '<row r="' . $rowNum . '"' . $heightAttr . '>';
            foreach ($cells as $cIdx => $val) {
                $ref = kueColLetter($cIdx) . $rowNum;
                if (is_int($val) || is_float($val)) {
                    $rowsXml .= '<c r="' . $ref . '" s="' . $style . '"><v>' . $val . '</v></c>';
                } else {
                    $rowsXml .= '<c r="' . $ref . '" s="' . $style . '" t="inlineStr"><is><t>' . kueXmlEsc((string)$val) . '</t></is></c>';
                }
            }
            $rowsXml .= '</row>';
        }

        $mergeXml = '';
        if (!empty($merges)) {
            $mergeXml = '<mergeCells count="' . count($merges) . '">';
            foreach ($merges as $m) {
                $mergeXml .= '<mergeCell ref="' . $m . '"/>';
            }
            $mergeXml .= '</mergeCells>';
        }

        $sheetXml = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
            . $colsXml
            . '<sheetData>' . $rowsXml . '</sheetData>'
            . $mergeXml
            . '</worksheet>';
        $zip->addFromString("xl/worksheets/sheet{$sNum}.xml", $sheetXml);
    }

    $zip->close();
    return $tempFile;
}

/**
 * Membangun file OpenXML Word (.docx) dari fragmen body XML.
 */
function buildKuesionerDocxFile($bodyXml) {
    $tempFile = tempnam(sys_get_temp_dir(), 'ilmuna_kue_docx_');
    $zip = new ZipArchive();
    if ($zip->open($tempFile, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
        throw new RuntimeException('Gagal membuat arsip DOCX sementara.');
    }

    $zip->addFromString('[Content_Types].xml', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>
<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">
  <Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>
  <Default Extension="xml" ContentType="application/xml"/>
  <Override PartName="/word/document.xml" ContentType="application/vnd.openxmlformats-officedocument.wordprocessingml.document.main+xml"/>
</Types>');

    $zip->addFromString('_rels/.rels', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>
<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">
  <Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="word/document.xml"/>
</Relationships>');

    $zip->addFromString('word/_rels/document.xml.rels', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>
<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">
</Relationships>');

    $docXml = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>
<w:document xmlns:w="http://schemas.openxmlformats.org/wordprocessingml/2006/main">
  <w:body>
    ' . $bodyXml . '
    <w:sectPr>
      <w:pgSz w:w="11906" w:h="16838"/>
      <w:pgMar w:top="1080" w:right="1080" w:bottom="1080" w:left="1080"/>
    </w:sectPr>
  </w:body>
</w:document>';
    $zip->addFromString('word/document.xml', $docXml);
    $zip->close();
    return $tempFile;
}

function makeDocxItemBox($no, array $spec) {
    $scaleDef = getKuesionerScaleByKey($spec['skala'] ?? 'likert_5');
    $aspek    = kueXmlEsc($spec['aspek'] ?? 'Umum');
    $kode     = kueXmlEsc($spec['kode'] ?? ('P-' . str_pad((string)$no, 2, '0', STR_PAD_LEFT)));
    $skalaKey = kueXmlEsc($scaleDef['key']);
    $skalaNm  = kueXmlEsc($scaleDef['short_name']);
    $arah     = kueXmlEsc($spec['arah'] ?? ($scaleDef['scorable'] ? 'Favorable' : 'Netral'));
    $teks     = kueXmlEsc($spec['teks'] ?? 'Tuliskan pernyataan atau pertanyaan di sini...');
    $bobot    = kueXmlEsc((string)($spec['bobot'] ?? ($scaleDef['key'] === 'thurstone' ? '8.5' : '1')));
    $wajib    = kueXmlEsc($spec['wajib'] ?? 'Ya');

    $extraLines = '';
    if (!empty($scaleDef['has_bipolar']) || !empty($spec['kiri']) || !empty($spec['kanan'])) {
        $kiri  = kueXmlEsc($spec['kiri'] ?? $scaleDef['default_left']);
        $kanan = kueXmlEsc($spec['kanan'] ?? $scaleDef['default_right']);
        $extraLines .= '<w:p><w:r><w:rPr><w:b/><w:color w:val="0D7A87"/></w:rPr><w:t>LABEL KIRI: </w:t></w:r><w:r><w:t>' . $kiri . '</w:t></w:r></w:p>';
        $extraLines .= '<w:p><w:r><w:rPr><w:b/><w:color w:val="0D7A87"/></w:rPr><w:t>LABEL KANAN: </w:t></w:r><w:r><w:t>' . $kanan . '</w:t></w:r></w:p>';
    }

    if (!empty($spec['opsi']) && is_array($spec['opsi'])) {
        $opsiPipe = kueXmlEsc(implode(' | ', $spec['opsi']));
        $extraLines .= '<w:p><w:r><w:rPr><w:b/><w:color w:val="B45309"/></w:rPr><w:t>OPSI KUSTOM: </w:t></w:r><w:r><w:t>' . $opsiPipe . '</w:t></w:r></w:p>';
    } elseif (!empty($scaleDef['options'])) {
        $preview = array_map(function($o) use ($arah, $scaleDef) {
            $sc = (strtolower($arah) === 'unfavorable' && !empty($scaleDef['supports_reverse'])) ? $o['skor_neg'] : $o['skor_pos'];
            return "{$o['kode']} ({$o['label']}={$sc})";
        }, array_slice($scaleDef['options'], 0, 7));
        $extraLines .= '<w:p><w:r><w:rPr><w:i/><w:color w:val="64748B"/><w:sz w:val="18"/></w:rPr><w:t>Preview Opsi Otomatis: ' . kueXmlEsc(implode(' ; ', $preview)) . '</w:t></w:r></w:p>';
    }

    $headerFill = (strtolower($arah) === 'unfavorable') ? 'FEF2F2' : ((strtolower($arah) === 'netral') ? 'F8FAFC' : 'F0FDFA');
    $borderHex  = (strtolower($arah) === 'unfavorable') ? 'DC2626' : ((strtolower($arah) === 'netral') ? '64748B' : '0D7A87');

    return '
    <w:tbl>
      <w:tblPr>
        <w:tblW w:w="5000" w:type="pct"/>
        <w:tblBorders>
          <w:top w:val="single" w:sz="10" w:space="0" w:color="' . $borderHex . '"/>
          <w:left w:val="single" w:sz="10" w:space="0" w:color="' . $borderHex . '"/>
          <w:bottom w:val="single" w:sz="10" w:space="0" w:color="' . $borderHex . '"/>
          <w:right w:val="single" w:sz="10" w:space="0" w:color="' . $borderHex . '"/>
          <w:insideH w:val="single" w:sz="4" w:space="0" w:color="E2E8F0"/>
          <w:insideV w:val="none"/>
        </w:tblBorders>
      </w:tblPr>
      <w:tr>
        <w:tc>
          <w:tcPr><w:shd w:val="clear" w:color="auto" w:fill="' . $headerFill . '"/></w:tcPr>
          <w:p><w:r><w:rPr><w:b/><w:sz w:val="21"/><w:color w:val="1D3B5E"/></w:rPr><w:t>KOTAK BUTIR PERNYATAAN NOMOR ' . $no . ' — [' . $skalaNm . ']</w:t></w:r></w:p>
        </w:tc>
      </w:tr>
      <w:tr>
        <w:tc>
          <w:p><w:r><w:rPr><w:b/></w:rPr><w:t>ASPEK / DIMENSI: </w:t></w:r><w:r><w:t>' . $aspek . '</w:t></w:r></w:p>
          <w:p><w:r><w:rPr><w:b/></w:rPr><w:t>KODE INDIKATOR: </w:t></w:r><w:r><w:t>' . $kode . '</w:t></w:r></w:p>
          <w:p><w:r><w:rPr><w:b/><w:color w:val="0D7A87"/></w:rPr><w:t>SKALA: </w:t></w:r><w:r><w:rPr><w:b/></w:rPr><w:t>' . $skalaKey . '</w:t></w:r></w:p>
          <w:p><w:r><w:rPr><w:b/><w:color w:val="1D3B5E"/></w:rPr><w:t>ARAH: </w:t></w:r><w:r><w:t>' . $arah . '</w:t></w:r></w:p>
          <w:p><w:r><w:rPr><w:b/></w:rPr><w:t>PERNYATAAN: </w:t></w:r><w:r><w:t>' . $teks . '</w:t></w:r></w:p>
          ' . $extraLines . '
          <w:p><w:r><w:rPr><w:color w:val="475569"/></w:rPr><w:t>BOBOT: ' . $bobot . ' | WAJIB: ' . $wajib . '</w:t></w:r></w:p>
        </w:tc>
      </w:tr>
    </w:tbl>
    <w:p><w:r><w:t></w:t></w:r></w:p>';
}

/**
 * Helper ambil konteks kuesioner & kelas untuk header template.
 */
function resolveTemplateMeta(PDO $pdo, $kuesionerId, $kelasId, $scaleParam) {
    $namaKelas = 'Semua Rombel Kelas';
    $judul = 'Instrumen Kuesioner / Angket / Survei Kelas';
    $jenis = 'Kuesioner';
    $skala = $scaleParam ?: 'all';
    $skalaKeys = [];
    $skalaNamesLabel = 'Lengkap Multi-Skala (19 Skala Didukung)';
    $skorMaksNGain = 100.00;
    $tahap = 'Umum / Tunggal';
    $tahun = '2026/2027';

    if ($kuesionerId > 0) {
        $st = $pdo->prepare("SELECT * FROM kuesioner WHERE id = ? LIMIT 1");
        $st->execute([$kuesionerId]);
        if ($row = $st->fetch(PDO::FETCH_ASSOC)) {
            $judul = $row['judul'];
            $jenis = $row['jenis_instrumen'];
            $tahun = $row['tahun_pelajaran'];
            $tahap = $row['tahap_pengukuran'] ?? 'Umum / Tunggal';
            $skorMaksNGain = resolveKuesionerMaxScoreForNGain($pdo, $row);
            $skalaKeys = parseKuesionerScales($row);
            if (!$scaleParam) {
                $skala = $skalaKeys[0] ?? $row['skala_default'];
            }
            $names = array_map(function($k) { return getKuesionerScaleByKey($k)['name']; }, $skalaKeys);
            $skalaNamesLabel = implode(' + ', $names);

            $stC = $pdo->prepare("SELECT GROUP_CONCAT(k.nama_kelas ORDER BY k.nama_kelas SEPARATOR ', ') FROM kuesioner_kelas kk JOIN kelas k ON kk.id_kelas = k.id WHERE kk.id_kuesioner = ?");
            $stC->execute([$kuesionerId]);
            $clsStr = $stC->fetchColumn();
            if ($clsStr) $namaKelas = $clsStr;
        }
    }
    if ($kelasId > 0) {
        $stK = $pdo->prepare("SELECT nama_kelas, tahun_pelajaran FROM kelas WHERE id = ? LIMIT 1");
        $stK->execute([$kelasId]);
        if ($kr = $stK->fetch(PDO::FETCH_ASSOC)) {
            $namaKelas = $kr['nama_kelas'];
            $tahun = $kr['tahun_pelajaran'] ?: $tahun;
        }
    }
    return compact('namaKelas', 'judul', 'jenis', 'skala', 'skalaKeys', 'skalaNamesLabel', 'skorMaksNGain', 'tahap', 'tahun');
}

function getSampleItemsForMultiScales(array $scaleKeys) {
    $all = [];
    $idx = 1;
    foreach ($scaleKeys as $sk) {
        $norm = normalizeKuesionerScaleKey($sk);
        $sc = getKuesionerScaleByKey($norm);
        $base = getSampleItemsForScaleParam($norm);
        // Ambil 2 butir utama per skala bila multi-skala (>1) agar template padat dan representatif
        $take = (count($scaleKeys) > 1) ? array_slice($base, 0, min(2, count($base))) : $base;
        foreach ($take as $item) {
            if (count($scaleKeys) > 1 && ($item['skala'] ?? '') === 'isian_terbuka' && $norm !== 'isian_terbuka') {
                continue;
            }
            $item['kode'] = 'S' . $idx . '-' . str_pad((string)(count($all) + 1), 2, '0', STR_PAD_LEFT);
            $item['aspek'] = ($item['aspek'] ?? 'Dimensi') . ' (' . $sc['short_name'] . ')';
            $all[] = $item;
        }
        $idx++;
    }
    return $all;
}

function getSampleItemsForScaleParam($scaleParam) {
    $presets = getKuesionerPresetBlueprints();
    if ($scaleParam === 'all' || $scaleParam === 'semua' || $scaleParam === '') {
        return $presets['demo_semua_skala_lengkap']['items'];
    }
    $key = normalizeKuesionerScaleKey($scaleParam);
    $sc = getKuesionerScaleByKey($key);
    $samples = [];
    if ($sc['input_mode'] === 'text') {
        $samples[] = ['aspek' => 'Refleksi & Saran', 'kode' => 'Q-01', 'skala' => $key, 'arah' => 'Netral', 'teks' => 'Tuliskan kesan, masukan, atau saran perbaikan pembelajaran di kelas Anda:'];
        $samples[] = ['aspek' => 'Harapan Siswa', 'kode' => 'Q-02', 'skala' => $key, 'arah' => 'Netral', 'teks' => 'Topik atau kegiatan praktik apa yang paling ingin Anda pelajari lebih dalam?'];
    } elseif ($sc['input_mode'] === 'multi_select') {
        $samples[] = ['aspek' => 'Preferensi Media', 'kode' => 'Q-01', 'skala' => $key, 'arah' => 'Netral', 'teks' => 'Media pembelajaran apa saja yang paling membantu Anda memahami materi? (Boleh pilih lebih dari satu)', 'opsi' => ['Video Pembelajaran', 'Slide Presentasi & Infografis', 'Modul Bacaan PDF', 'Diskusi Kelompok', 'Praktik Langsung']];
    } elseif ($sc['input_mode'] === 'ranking') {
        $samples[] = ['aspek' => 'Prioritas Metode', 'kode' => 'Q-01', 'skala' => $key, 'arah' => 'Netral', 'teks' => 'Urutkan metode belajar berikut dari yang paling Anda sukai (#1) hingga terakhir:', 'opsi' => ['Diskusi Interaktif', 'Proyek & P5 (PjBL)', 'Kuis Gamifikasi CBT', 'Ceramah & Tanya Jawab']];
    } elseif ($sc['key'] === 'pilihan_ganda_tunggal') {
        $samples[] = ['aspek' => 'Gaya Belajar', 'kode' => 'Q-01', 'skala' => $key, 'arah' => 'Netral', 'teks' => 'Gaya belajar mana yang paling sesuai dengan diri Anda?', 'opsi' => ['Visual (Melihat gambar/diagram)', 'Auditori (Mendengar penjelasan)', 'Kinestetik (Praktik langsung)', 'Membaca & Menulis']];
    } else {
        $samples[] = ['aspek' => 'Dimensi 1: Kualitas Pembelajaran', 'kode' => 'D1-01', 'skala' => $key, 'arah' => 'Favorable', 'bobot' => ($key === 'thurstone' ? 9.5 : 1), 'teks' => 'Materi yang disampaikan di kelas tersusun secara sistematis, relevan, dan mudah dipahami.', 'kiri' => $sc['default_left'], 'kanan' => $sc['default_right']];
        $samples[] = ['aspek' => 'Dimensi 1: Kualitas Pembelajaran', 'kode' => 'D1-02', 'skala' => $key, 'arah' => 'Favorable', 'bobot' => ($key === 'thurstone' ? 8.0 : 1), 'teks' => 'Guru memberikan kesempatan bertanya, berdiskusi, dan umpan balik yang membangun bagi siswa.', 'kiri' => $sc['default_left'], 'kanan' => $sc['default_right']];
        if (!empty($sc['supports_reverse'])) {
            $samples[] = ['aspek' => 'Dimensi 2: Hambatan Belajar (Reverse Score)', 'kode' => 'D2-01', 'skala' => $key, 'arah' => 'Unfavorable', 'teks' => 'Saya sering merasa kesulitan mengikuti alur kegiatan pembelajaran di kelas. (Pernyataan Negatif — Skor Dibalik Otomatis)', 'kiri' => $sc['default_left'], 'kanan' => $sc['default_right']];
        }
        $samples[] = ['aspek' => 'Dimensi 3: Dampak & Refleksi', 'kode' => 'D3-01', 'skala' => $key, 'arah' => 'Favorable', 'bobot' => ($key === 'thurstone' ? 10.2 : 1), 'teks' => 'Kegiatan pembelajaran ini meningkatkan motivasi, pemahaman, dan pengamalan nilai positif dalam kehidupan sehari-hari.', 'kiri' => $sc['default_left'], 'kanan' => $sc['default_right']];
        $samples[] = ['aspek' => 'Saran Kualitatif', 'kode' => 'SR-01', 'skala' => 'isian_terbuka', 'arah' => 'Netral', 'teks' => 'Tuliskan saran atau catatan tambahan Anda terkait topik instrumen ini (opsional):'];
    }
    return $samples;
}

/* ==============================================================================
 * ROUTER ACTION
 * ============================================================================== */
$action = $_REQUEST['action'] ?? '';

// ------------------------------------------------------------------------------
// 1. DOWNLOAD TEMPLATE SOAL WORD (.DOCX)
// ------------------------------------------------------------------------------
if ($action === 'download_template_docx') {
    $kuesionerId = (int)($_REQUEST['kuesioner_id'] ?? 0);
    $kelasId     = (int)($_REQUEST['kelas_id'] ?? 0);
    $scaleParam  = trim((string)($_REQUEST['scale'] ?? ($kuesionerId > 0 ? '' : 'all')));
    $meta = resolveTemplateMeta($pdo, $kuesionerId, $kelasId, $scaleParam);
    if ($scaleParam === '' && !empty($meta['skalaKeys'])) {
        $samples = getSampleItemsForMultiScales($meta['skalaKeys']);
    } else {
        $samples = getSampleItemsForScaleParam($scaleParam ?: $meta['skala']);
    }
    $catalog = getKuesionerScaleCatalog();

    $body  = '<w:p><w:pPr><w:jc w:val="center"/></w:pPr><w:r><w:rPr><w:b/><w:sz w:val="30"/><w:color w:val="1D3B5E"/></w:rPr><w:t>TEMPLATE BUTIR KUESIONER, ANGKET &amp; SURVEI</w:t></w:r></w:p>';
    $body .= '<w:p><w:pPr><w:jc w:val="center"/></w:pPr><w:r><w:rPr><w:b/><w:sz w:val="20"/><w:color w:val="0D7A87"/></w:rPr><w:t>ILMUNA LEARN — SISTEM EXAM &amp; SURVEI MULTI-SKALA PER KELAS</w:t></w:r></w:p><w:p/>';

    $skalaHeaderVal = ($scaleParam === 'all')
        ? 'Lengkap Multi-Skala (19 Skala Didukung)'
        : ($scaleParam === '' && !empty($meta['skalaKeys']) ? $meta['skalaNamesLabel'] : getKuesionerScaleByKey($meta['skala'])['name']);

    // Kotak Identitas
    $idRows = [
        ['ROMBEL KELAS', $meta['namaKelas']],
        ['JENIS INSTRUMEN', $meta['jenis'] . ' — ' . $meta['tahap']],
        ['JUDUL INSTRUMEN', $meta['judul']],
        ['SKALA PENGUKURAN', $skalaHeaderVal],
        ['SKOR MAKSIMAL (N-GAIN)', (string)$meta['skorMaksNGain'] . ' (S_maks Ideal untuk rumus Hake: g = (Post - Pre) / (S_maks - Pre))'],
        ['TAHUN PELAJARAN', $meta['tahun']],
    ];
    $body .= '<w:tbl><w:tblPr><w:tblW w:w="5000" w:type="pct"/><w:tblBorders>'
          . '<w:top w:val="single" w:sz="12" w:space="0" w:color="1D3B5E"/>'
          . '<w:left w:val="single" w:sz="12" w:space="0" w:color="1D3B5E"/>'
          . '<w:bottom w:val="single" w:sz="12" w:space="0" w:color="1D3B5E"/>'
          . '<w:right w:val="single" w:sz="12" w:space="0" w:color="1D3B5E"/>'
          . '<w:insideH w:val="single" w:sz="6" w:space="0" w:color="CBD5E1"/>'
          . '<w:insideV w:val="single" w:sz="6" w:space="0" w:color="CBD5E1"/>'
          . '</w:tblBorders></w:tblPr>';
    foreach ($idRows as $ir) {
        $body .= '<w:tr>'
              . '<w:tc><w:tcPr><w:tcW w:w="1600" w:type="pct"/><w:shd w:val="clear" w:color="auto" w:fill="F1F5F9"/></w:tcPr><w:p><w:r><w:rPr><w:b/><w:color w:val="1D3B5E"/></w:rPr><w:t>' . kueXmlEsc($ir[0]) . '</w:t></w:r></w:p></w:tc>'
              . '<w:tc><w:tcPr><w:tcW w:w="3400" w:type="pct"/></w:tcPr><w:p><w:r><w:rPr><w:b/><w:color w:val="0D7A87"/></w:rPr><w:t>' . kueXmlEsc($ir[1]) . '</w:t></w:r></w:p></w:tc>'
              . '</w:tr>';
    }
    $body .= '</w:tbl><w:p/>';

    // Petunjuk singkat
    $body .= '<w:p><w:r><w:rPr><w:b/><w:color w:val="B45309"/></w:rPr><w:t>PETUNJUK PENGISIAN &amp; IMPORT OTOMATIS:</w:t></w:r></w:p>';
    $body .= '<w:p><w:r><w:t>1. Salin (Copy-Paste) kotak butir pernyataan di bawah untuk menambah butir baru. Jangan menghapus label kunci (ASPEK / DIMENSI:, SKALA:, ARAH:, PERNYATAAN:).</w:t></w:r></w:p>';
    $body .= '<w:p><w:r><w:t>2. Nilai ARAH: Favorable (pernyataan positif, skor normal), Unfavorable (pernyataan negatif, sistem otomatis menerapkan Reverse Scoring), atau Netral (non-skoring / nominal / isian terbuka).</w:t></w:r></w:p>';
    $body .= '<w:p><w:r><w:t>3. Untuk skala pilihan_ganda_tunggal, checkbox_multi, atau ranking_prioritas, tuliskan opsi pada baris OPSI KUSTOM: pisahkan dengan tanda garis tegak (|).</w:t></w:r></w:p><w:p/>';

    // Kotak Butir Pernyataan
    $no = 1;
    foreach ($samples as $sp) {
        $body .= makeDocxItemBox($no++, $sp);
    }

    // Ringkasan Kode 19 Skala Valid di bagian akhir dokumen
    $body .= '<w:p><w:r><w:rPr><w:b/><w:sz w:val="24"/><w:color w:val="1D3B5E"/></w:rPr><w:t>DAFTAR KODE 19 SKALA VALID &amp; PANDUAN PENSKORAN</w:t></w:r></w:p>';
    $body .= '<w:tbl><w:tblPr><w:tblW w:w="5000" w:type="pct"/><w:tblBorders>'
          . '<w:top w:val="single" w:sz="8" w:space="0" w:color="0D7A87"/><w:left w:val="single" w:sz="8" w:space="0" w:color="0D7A87"/>'
          . '<w:bottom w:val="single" w:sz="8" w:space="0" w:color="0D7A87"/><w:right w:val="single" w:sz="8" w:space="0" w:color="0D7A87"/>'
          . '<w:insideH w:val="single" w:sz="4" w:space="0" w:color="CBD5E1"/><w:insideV w:val="single" w:sz="4" w:space="0" w:color="CBD5E1"/>'
          . '</w:tblBorders></w:tblPr>';
    $body .= '<w:tr>'
          . '<w:tc><w:tcPr><w:shd w:val="clear" w:color="auto" w:fill="0D7A87"/></w:tcPr><w:p><w:r><w:rPr><w:b/><w:color w:val="FFFFFF"/></w:rPr><w:t>Kode Skala</w:t></w:r></w:p></w:tc>'
          . '<w:tc><w:tcPr><w:shd w:val="clear" w:color="auto" w:fill="0D7A87"/></w:tcPr><w:p><w:r><w:rPr><w:b/><w:color w:val="FFFFFF"/></w:rPr><w:t>Nama Skala</w:t></w:r></w:p></w:tc>'
          . '<w:tc><w:tcPr><w:shd w:val="clear" w:color="auto" w:fill="0D7A87"/></w:tcPr><w:p><w:r><w:rPr><w:b/><w:color w:val="FFFFFF"/></w:rPr><w:t>Rentang &amp; Reverse</w:t></w:r></w:p></w:tc>'
          . '</w:tr>';
    foreach ($catalog as $c) {
        $rev = !empty($c['supports_reverse']) ? 'Mendukung Reverse' : 'Tanpa Reverse';
        $rng = $c['scorable'] ? "{$c['min_score']} s.d. {$c['max_score']} ({$rev})" : 'Non-Skor / Frekuensi';
        $body .= '<w:tr>'
              . '<w:tc><w:p><w:r><w:rPr><w:b/></w:rPr><w:t>' . kueXmlEsc($c['key']) . '</w:t></w:r></w:p></w:tc>'
              . '<w:tc><w:p><w:r><w:t>' . kueXmlEsc($c['name']) . '</w:t></w:r></w:p></w:tc>'
              . '<w:tc><w:p><w:r><w:t>' . kueXmlEsc($rng) . '</w:t></w:r></w:p></w:tc>'
              . '</w:tr>';
    }
    $body .= '</w:tbl>';

    $file = buildKuesionerDocxFile($body);
    $slug = preg_replace('/[^A-Za-z0-9_-]+/', '_', ($scaleParam === 'all' ? 'Lengkap_Semua_Skala' : $meta['skala']));
    $filename = "Template_Soal_Kuesioner_{$slug}.docx";

    if (php_sapi_name() !== 'cli') {
        while (ob_get_level()) ob_end_clean();
        header('Content-Type: application/vnd.openxmlformats-officedocument.wordprocessingml.document');
        header('Content-Disposition: attachment; filename="' . $filename . '"');
        header('X-Download-Filename: ' . $filename);
        header('Cache-Control: no-store, no-cache, must-revalidate');
        header('Content-Length: ' . filesize($file));
        readfile($file);
        @unlink($file);
        exit;
    }
    echo "DOCX_OK:" . $file;
    exit;
}

// ------------------------------------------------------------------------------
// 2. DOWNLOAD BUKU PANDUAN SKALA & PEDOMAN SKOR LENGKAP (.DOCX)
// ------------------------------------------------------------------------------
if ($action === 'download_panduan_docx') {
    $catalog = getKuesionerScaleCatalog();
    $bands5  = getDefaultInterpretationBands('5_level');
    $bands4  = getDefaultInterpretationBands('4_level');

    $body  = '<w:p><w:pPr><w:jc w:val="center"/></w:pPr><w:r><w:rPr><w:b/><w:sz w:val="34"/><w:color w:val="1D3B5E"/></w:rPr><w:t>BUKU PANDUAN SKALA PENGUKURAN &amp; PEDOMAN PENSKORAN</w:t></w:r></w:p>';
    $body .= '<w:p><w:pPr><w:jc w:val="center"/></w:pPr><w:r><w:rPr><w:b/><w:sz w:val="22"/><w:color w:val="0D7A87"/></w:rPr><w:t>KUESIONER, ANGKET &amp; SURVEI MULTI-SKALA — ILMUNA LEARN</w:t></w:r></w:p><w:p/>';

    $body .= '<w:p><w:r><w:rPr><w:b/><w:sz w:val="24"/><w:color w:val="1D3B5E"/></w:rPr><w:t>BAGIAN 1: PERBEDAAN KUESIONER, ANGKET &amp; SURVEI</w:t></w:r></w:p>';
    $body .= '<w:p><w:r><w:t>• Kuesioner: Instrumen terstruktur berisi daftar pernyataan/pertanyaan baku untuk mengukur konstruk psikologis, sikap, atau variabel penelitian (biasanya berskala Likert/Interval + analisis reliabilitas Cronbach Alpha).</w:t></w:r></w:p>';
    $body .= '<w:p><w:r><w:t>• Angket: Daftar pernyataan/pertanyaan tertulis untuk menggali minat, motivasi, kebiasaan belajar, profil siswa, dan refleksi diri peserta didik per kelas.</w:t></w:r></w:p>';
    $body .= '<w:p><w:r><w:t>• Survei: Pengumpulan umpan balik terukur dari populasi kelas/sekolah (kepuasan CSAT, rekomendasi NPS 0–10, iklim belajar, prioritas layanan) untuk pengambilan keputusan mutu.</w:t></w:r></w:p><w:p/>';

    $body .= '<w:p><w:r><w:rPr><w:b/><w:sz w:val="24"/><w:color w:val="1D3B5E"/></w:rPr><w:t>BAGIAN 2: KATALOG LENGKAP 19 SKALA &amp; ATURAN PENSKORAN</w:t></w:r></w:p>';
    $no = 1;
    foreach ($catalog as $c) {
        $body .= '<w:p><w:r><w:rPr><w:b/><w:sz w:val="21"/><w:color w:val="0D7A87"/></w:rPr><w:t>' . ($no++) . '. ' . kueXmlEsc($c['name']) . ' [' . kueXmlEsc($c['key']) . ']</w:t></w:r></w:p>';
        $body .= '<w:p><w:r><w:rPr><w:b/></w:rPr><w:t>Tingkat Pengukuran: </w:t></w:r><w:r><w:t>' . kueXmlEsc($c['category']) . ' | Rentang Skor: ' . kueXmlEsc($c['scorable'] ? "{$c['min_score']} s.d. {$c['max_score']}" : 'Kategorikal / Kualitatif') . '</w:t></w:r></w:p>';
        $body .= '<w:p><w:r><w:t>' . kueXmlEsc($c['description']) . '</w:t></w:r></w:p>';
        $body .= '<w:p><w:r><w:rPr><w:b/><w:color w:val="B45309"/></w:rPr><w:t>Rumus Skor: </w:t></w:r><w:r><w:t>' . kueXmlEsc($c['formula']) . '</w:t></w:r></w:p>';
        if (!empty($c['options'])) {
            $optTxt = [];
            foreach ($c['options'] as $o) {
                $optTxt[] = "{$o['kode']} ({$o['label']}): Positif={$o['skor_pos']} / Negatif(Reverse)={$o['skor_neg']}";
            }
            $body .= '<w:p><w:r><w:rPr><w:i/><w:color w:val="475569"/></w:rPr><w:t>Bobot Opsi: ' . kueXmlEsc(implode(' | ', $optTxt)) . '</w:t></w:r></w:p>';
        }
        $body .= '<w:p/>';
    }

    $body .= '<w:p><w:r><w:rPr><w:b/><w:sz w:val="24"/><w:color w:val="1D3B5E"/></w:rPr><w:t>BAGIAN 3: TABEL INTERPRETASI SKOR (INDEKS 0–100%)</w:t></w:r></w:p>';
    $body .= '<w:tbl><w:tblPr><w:tblW w:w="5000" w:type="pct"/><w:tblBorders>'
          . '<w:top w:val="single" w:sz="8" w:space="0" w:color="1D3B5E"/><w:left w:val="single" w:sz="8" w:space="0" w:color="1D3B5E"/>'
          . '<w:bottom w:val="single" w:sz="8" w:space="0" w:color="1D3B5E"/><w:right w:val="single" w:sz="8" w:space="0" w:color="1D3B5E"/>'
          . '<w:insideH w:val="single" w:sz="4" w:space="0" w:color="CBD5E1"/><w:insideV w:val="single" w:sz="4" w:space="0" w:color="CBD5E1"/>'
          . '</w:tblBorders></w:tblPr>';
    $body .= '<w:tr>'
          . '<w:tc><w:tcPr><w:shd w:val="clear" w:color="auto" w:fill="1D3B5E"/></w:tcPr><w:p><w:r><w:rPr><w:b/><w:color w:val="FFFFFF"/></w:rPr><w:t>Rentang (%)</w:t></w:r></w:p></w:tc>'
          . '<w:tc><w:tcPr><w:shd w:val="clear" w:color="auto" w:fill="1D3B5E"/></w:tcPr><w:p><w:r><w:rPr><w:b/><w:color w:val="FFFFFF"/></w:rPr><w:t>Kategori (5 Tingkat)</w:t></w:r></w:p></w:tc>'
          . '<w:tc><w:tcPr><w:shd w:val="clear" w:color="auto" w:fill="1D3B5E"/></w:tcPr><w:p><w:r><w:rPr><w:b/><w:color w:val="FFFFFF"/></w:rPr><w:t>Rekomendasi Tindak Lanjut</w:t></w:r></w:p></w:tc>'
          . '</w:tr>';
    foreach ($bands5 as $b) {
        $body .= '<w:tr>'
              . '<w:tc><w:p><w:r><w:rPr><w:b/></w:rPr><w:t>' . kueXmlEsc("{$b['min']}% – {$b['max']}%") . '</w:t></w:r></w:p></w:tc>'
              . '<w:tc><w:p><w:r><w:rPr><w:b/></w:rPr><w:t>' . kueXmlEsc($b['label']) . '</w:t></w:r></w:p></w:tc>'
              . '<w:tc><w:p><w:r><w:t>' . kueXmlEsc($b['deskripsi']) . '</w:t></w:r></w:p></w:tc>'
              . '</w:tr>';
    }
    $body .= '</w:tbl><w:p/>';

    $body .= '<w:p><w:r><w:rPr><w:b/><w:sz w:val="22"/><w:color w:val="1D3B5E"/></w:rPr><w:t>BAGIAN 4: PANDUAN RELIABILITAS CRONBACH\'S ALPHA (α) &amp; NPS</w:t></w:r></w:p>';
    $body .= '<w:p><w:r><w:t>• Cronbach\'s Alpha ≥ 0.90: Sangat Reliabel (Excellent) | 0.80–0.89: Reliabel Tinggi (Good) | 0.70–0.79: Reliabel / Diterima (Acceptable) | 0.60–0.69: Cukup (Questionable) | &lt; 0.60: Perlu Revisi Butir.</w:t></w:r></w:p>';
    $body .= '<w:p><w:r><w:t>• Net Promoter Score (NPS) = %Promoters (Skor 9–10) − %Detractors (Skor 0–6). Zona: &gt; 50 Istimewa (World Class), 30–50 Sangat Baik, 0–29 Baik, &lt; 0 Perlu Perbaikan Mendesak.</w:t></w:r></w:p><w:p/>';

    $body .= '<w:p><w:r><w:rPr><w:b/><w:sz w:val="22"/><w:color w:val="1D3B5E"/></w:rPr><w:t>BAGIAN 5: PANDUAN PERHITUNGAN N-GAIN SCORE (HAKE, 1999)</w:t></w:r></w:p>';
    $body .= '<w:p><w:r><w:rPr><w:b/><w:color w:val="0D7A87"/></w:rPr><w:t>Rumus Normalized Gain: g = (S_post − S_pre) / (S_maks − S_pre)  |  N-Gain (%) = g × 100%</w:t></w:r></w:p>';
    $body .= '<w:p><w:r><w:t>• S_pre = Skor Pre-Test (Pengukuran Awal), S_post = Skor Post-Test (Pengukuran Akhir), S_maks = Skor Maksimal Ideal yang ditentukan pada Master Instrumen.</w:t></w:r></w:p>';
    $body .= '<w:p><w:r><w:t>• Kategori Perolehan N-Gain (g): g ≥ 0.70 = TINGGI | 0.30 ≤ g &lt; 0.70 = SEDANG | g &lt; 0.30 = RENDAH.</w:t></w:r></w:p>';
    $body .= '<w:p><w:r><w:t>• Kategori Tafsiran Efektivitas N-Gain (%): &gt; 76% = Efektif | 56% – 75% = Cukup Efektif | 40% – 55% = Kurang Efektif | &lt; 40% = Tidak Efektif.</w:t></w:r></w:p>';

    $file = buildKuesionerDocxFile($body);
    if (php_sapi_name() !== 'cli') {
        while (ob_get_level()) ob_end_clean();
        $pFile = 'Panduan_Lengkap_Skala_dan_Skor_Kuesioner_Ilmuna.docx';
        header('Content-Type: application/vnd.openxmlformats-officedocument.wordprocessingml.document');
        header('Content-Disposition: attachment; filename="' . $pFile . '"');
        header('X-Download-Filename: ' . $pFile);
        header('Cache-Control: no-store, no-cache, must-revalidate');
        header('Content-Length: ' . filesize($file));
        readfile($file);
        @unlink($file);
        exit;
    }
    echo "PANDUAN_DOCX_OK:" . $file;
    exit;
}

// ------------------------------------------------------------------------------
// 3. DOWNLOAD TEMPLATE SOAL EXCEL (.XLSX) — 4 SHEET LENGKAP
// ------------------------------------------------------------------------------
if ($action === 'download_template_xlsx') {
    $kuesionerId = (int)($_REQUEST['kuesioner_id'] ?? 0);
    $kelasId     = (int)($_REQUEST['kelas_id'] ?? 0);
    $scaleParam  = trim((string)($_REQUEST['scale'] ?? ($kuesionerId > 0 ? '' : 'all')));
    $meta        = resolveTemplateMeta($pdo, $kuesionerId, $kelasId, $scaleParam);
    if ($scaleParam === '' && !empty($meta['skalaKeys'])) {
        $samples = getSampleItemsForMultiScales($meta['skalaKeys']);
    } else {
        $samples = getSampleItemsForScaleParam($scaleParam ?: $meta['skala']);
    }
    $catalog     = getKuesionerScaleCatalog();

    // Sheet 1: Template Butir Kuesioner
    $s1Rows = [
        ['cells' => ["TEMPLATE IMPORT BUTIR KUESIONER, ANGKET & SURVEI — {$meta['judul']} ({$meta['namaKelas']})"], 'style' => 1, 'height' => 28, 'merge_to' => 10],
        ['cells' => ['Petunjuk: Isi mulai baris ke-4. Kolom "Kode Skala" wajib merujuk Sheet 2 (contoh: likert_5, likert_4, guttman, semantic_differential_7, rating_scale_10, nps_0_10, stapel, thurstone, bogardus, checkbox_multi, ranking_prioritas, isian_terbuka).'], 'style' => 4, 'height' => 28, 'merge_to' => 10],
        ['cells' => ['No', 'Aspek / Dimensi', 'Kode Indikator', 'Kode Skala', 'Arah (Favorable/Unfavorable/Netral)', 'Teks Pernyataan / Pertanyaan', 'Label Kutub Kiri', 'Label Kutub Kanan', 'Bobot / Skala Ahli', 'Wajib (Ya/Tidak)', 'Opsi Kustom (pisahkan |)'], 'style' => 2, 'height' => 26],
    ];
    foreach ($samples as $i => $sp) {
        $sc = getKuesionerScaleByKey($sp['skala'] ?? 'likert_5');
        $opsiStr = (!empty($sp['opsi']) && is_array($sp['opsi'])) ? implode(' | ', $sp['opsi']) : '';
        $s1Rows[] = [
            'cells' => [
                $i + 1,
                $sp['aspek'] ?? 'Umum',
                $sp['kode'] ?? ('P-' . str_pad((string)($i + 1), 2, '0', STR_PAD_LEFT)),
                $sc['key'],
                $sp['arah'] ?? ($sc['scorable'] ? 'Favorable' : 'Netral'),
                $sp['teks'] ?? '',
                $sp['kiri'] ?? ($sc['has_bipolar'] ? $sc['default_left'] : ''),
                $sp['kanan'] ?? ($sc['has_bipolar'] ? $sc['default_right'] : ''),
                (float)($sp['bobot'] ?? ($sc['key'] === 'thurstone' ? 8.5 : 1)),
                'Ya',
                $opsiStr,
            ],
            'style' => ($i % 2 === 1) ? 3 : 0,
        ];
    }

    // Sheet 2: Katalog 19 Skala Lengkap
    $s2Rows = [
        ['cells' => ['KATALOG RESMI 19 SKALA PENGUKURAN KUESIONER, ANGKET & SURVEI (ILMUNA LEARN)'], 'style' => 1, 'height' => 26, 'merge_to' => 7],
        ['cells' => ['Kode Skala', 'Nama Skala', 'Kategori Pengukuran', 'Rentang Skor', 'Reverse Scoring', 'Opsi Default & Bobot Positif (+)', 'Rumus Perhitungan', 'Contoh Penggunaan'], 'style' => 2, 'height' => 24],
    ];
    $r2 = 0;
    foreach ($catalog as $c) {
        $optsPreview = !empty($c['options'])
            ? implode(' | ', array_map(function($o) { return "{$o['kode']}: {$o['label']} ({$o['skor_pos']})"; }, $c['options']))
            : 'Teks Terbuka / Kualitatif';
        $s2Rows[] = [
            'cells' => [
                $c['key'],
                $c['name'],
                $c['category'],
                $c['scorable'] ? "{$c['min_score']} s.d. {$c['max_score']}" : 'Non-Skor / Frekuensi',
                !empty($c['supports_reverse']) ? 'Ya (Otomatis)' : 'Tidak',
                $optsPreview,
                $c['formula'],
                $c['use_case'],
            ],
            'style' => ($r2++ % 2 === 1) ? 3 : 0,
        ];
    }

    // Sheet 3: Panduan Skor & Interpretasi
    $s3Rows = [
        ['cells' => ['PANDUAN PENSKORAN, REVERSE SCORING, RELIABILITAS & KRITERIA INTERPRETASI'], 'style' => 1, 'height' => 26, 'merge_to' => 3],
        ['cells' => ['Rentang Indeks (%)', 'Kategori 5 Tingkat (Standar)', 'Kategori 4 Tingkat (Alternatif)', 'Makna & Rekomendasi Tindak Lanjut'], 'style' => 2, 'height' => 24],
    ];
    $b5 = getDefaultInterpretationBands('5_level');
    $b4 = getDefaultInterpretationBands('4_level');
    foreach ($b5 as $idx => $band) {
        $alt = isset($b4[$idx]) ? "{$b4[$idx]['min']}-{$b4[$idx]['max']}%: {$b4[$idx]['label']}" : '-';
        $s3Rows[] = [
            'cells' => ["{$band['min']}% – {$band['max']}%", $band['label'], $alt, $band['deskripsi']],
            'style' => ($idx % 2 === 1) ? 3 : 0,
        ];
    }
    $s3Rows[] = ['cells' => ['RUMUS KUNCI ANALISIS PSIKOMETRIK & SURVEI'], 'style' => 5, 'height' => 22, 'merge_to' => 3];
    $s3Rows[] = ['cells' => ['Reverse Scoring (Unfavorable)', 'Skor Balik = (Skor Maks + Skor Min) - Skor Asli', 'Contoh Likert 5: SS=1, S=2, N=3, TS=4, STS=5', 'Otomatis diterapkan sistem bila kolom Arah = Unfavorable'], 'style' => 0];
    $s3Rows[] = ['cells' => ['Indeks Capaian (%)', '(Total Skor Diperoleh / Skor Maksimal Ideal) × 100%', 'Khusus Stapel (-5..+5): ((Skor - (-5)) / 10) × 100%', 'Memungkinkan penggabungan adil antar skala berbeda'], 'style' => 3];
    $s3Rows[] = ['cells' => ['Net Promoter Score (NPS)', '%Promoters (9–10) − %Detractors (0–6)', 'Rentang -100 s.d. +100 (>50 Istimewa, 30-50 Sangat Baik)', 'Otomatis dihitung pada tab Rekap & Analisis per Kelas'], 'style' => 0];
    $s3Rows[] = ['cells' => ['Cronbach\'s Alpha (α)', 'α = (k/(k-1)) × (1 - ΣVar(item) / Var(total))', '≥0.90 Excellent | ≥0.80 Good | ≥0.70 Acceptable', 'Mengukur konsistensi internal butir instrumen per kelas'], 'style' => 3];
    $s3Rows[] = ['cells' => ['Skor Borda (Ranking)', 'Σ (Jumlah Opsi - Peringkat + 1)', 'Rata-rata Peringkat terkecil = Prioritas #1', 'Digunakan pada skala ranking_prioritas'], 'style' => 0];
    $s3Rows[] = ['cells' => ['PEDOMAN PERHITUNGAN N-GAIN SCORE (HAKE, 1999)'], 'style' => 5, 'height' => 22, 'merge_to' => 3];
    $s3Rows[] = ['cells' => ['Rumus N-Gain (g)', 'g = (S_post - S_pre) / (S_maks - S_pre)', 'N-Gain (%) = g × 100%', 'S_maks = Skor Maksimal Ideal pada Master Instrumen'], 'style' => 0];
    $s3Rows[] = ['cells' => ['Kategori Gain (g)', 'Tinggi: g ≥ 0,70', 'Sedang: 0,30 ≤ g < 0,70', 'Rendah: g < 0,30'], 'style' => 3];
    $s3Rows[] = ['cells' => ['Tafsiran Efektivitas (%)', 'Efektif: > 76%', 'Cukup Efektif: 56% – 75%', 'Kurang Efektif: 40% – 55% | Tidak Efektif: < 40%'], 'style' => 0];

    // Sheet 4: Referensi Kelas & Instrumen Aktif dari DB
    $s4Rows = [
        ['cells' => ['REFERENSI ROMBEL KELAS & INSTRUMEN KUESIONER AKTIF (DATA LIVE DATABASE)'], 'style' => 1, 'height' => 26, 'merge_to' => 4],
        ['cells' => ['ID Kelas', 'Nama Rombel Kelas', 'Tahun Pelajaran', 'Jumlah Siswa', 'Keterangan'], 'style' => 2, 'height' => 22],
    ];
    $clsRows = $pdo->query("SELECT k.id, k.nama_kelas, k.tahun_pelajaran, (SELECT COUNT(*) FROM siswa s WHERE s.id_kelas = k.id) AS jml FROM kelas k ORDER BY k.nama_kelas ASC")->fetchAll(PDO::FETCH_ASSOC);
    foreach ($clsRows as $i => $cl) {
        $s4Rows[] = ['cells' => [(int)$cl['id'], $cl['nama_kelas'], $cl['tahun_pelajaran'], (int)$cl['jml'], 'Aktif'], 'style' => ($i % 2 === 1) ? 3 : 0];
    }

    $file = buildKuesionerXlsxFile([
        ['name' => 'Template Butir Kuesioner', 'widths' => [6, 24, 14, 24, 18, 48, 22, 22, 14, 12, 36], 'rows' => $s1Rows],
        ['name' => 'Katalog 19 Skala',         'widths' => [24, 34, 20, 18, 16, 46, 42, 34], 'rows' => $s2Rows],
        ['name' => 'Panduan Skor',             'widths' => [26, 34, 32, 48], 'rows' => $s3Rows],
        ['name' => 'Referensi Kelas',          'widths' => [10, 32, 18, 14, 20], 'rows' => $s4Rows],
    ]);

    $slug = preg_replace('/[^A-Za-z0-9_-]+/', '_', ($scaleParam === 'all' ? 'Lengkap_19_Skala' : $meta['skala']));
    $filename = "Template_Kuesioner_Excel_{$slug}.xlsx";
    if (php_sapi_name() !== 'cli') {
        while (ob_get_level()) ob_end_clean();
        header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
        header('Content-Disposition: attachment; filename="' . $filename . '"');
        header('X-Download-Filename: ' . $filename);
        header('Cache-Control: no-store, no-cache, must-revalidate');
        header('Content-Length: ' . filesize($file));
        readfile($file);
        @unlink($file);
        exit;
    }
    echo "XLSX_OK:" . $file;
    exit;
}

// ------------------------------------------------------------------------------
// 4. IMPORT BUTIR PERNYATAAN DARI .DOCX ATAU .XLSX
// ------------------------------------------------------------------------------
if ($action === 'import_file' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    while (ob_get_level()) ob_end_clean();
    header('Content-Type: application/json; charset=utf-8');

    $kuesionerId = (int)($_POST['kuesioner_id'] ?? 0);
    $replaceExisting = (int)($_POST['replace_existing'] ?? 0) === 1;

    if ($kuesionerId <= 0) {
        echo json_encode(['success' => false, 'message' => 'Pilih instrumen kuesioner tujuan terlebih dahulu.']);
        exit;
    }

    $stKue = $pdo->prepare("SELECT * FROM kuesioner WHERE id = ? LIMIT 1");
    $stKue->execute([$kuesionerId]);
    $kue = $stKue->fetch(PDO::FETCH_ASSOC);
    if (!$kue) {
        echo json_encode(['success' => false, 'message' => 'Instrumen kuesioner tidak ditemukan.']);
        exit;
    }

    if (empty($_FILES['file_import']) || $_FILES['file_import']['error'] !== UPLOAD_ERR_OK) {
        echo json_encode(['success' => false, 'message' => 'Berkas tidak ditemukan atau gagal diunggah.']);
        exit;
    }

    $tmpPath = $_FILES['file_import']['tmp_name'];
    $origName = $_FILES['file_import']['name'];
    $ext = strtolower(pathinfo($origName, PATHINFO_EXTENSION));
    if (!in_array($ext, ['docx', 'xlsx'], true)) {
        echo json_encode(['success' => false, 'message' => 'Format berkas tidak didukung. Gunakan file template .docx atau .xlsx.']);
        exit;
    }

    $parsedItems = [];
    $logs = [];

    try {
        if ($ext === 'xlsx') {
            $zip = new ZipArchive();
            if ($zip->open($tmpPath) !== true) {
                throw new RuntimeException('Berkas Excel (.xlsx) tidak valid atau rusak.');
            }
            $sharedStrings = [];
            $ssXml = $zip->getFromName('xl/sharedStrings.xml');
            if ($ssXml !== false) {
                $sx = @simplexml_load_string($ssXml);
                if ($sx && isset($sx->si)) {
                    foreach ($sx->si as $si) {
                        $txt = '';
                        if (isset($si->t)) {
                            $txt = (string)$si->t;
                        } elseif (isset($si->r)) {
                            foreach ($si->r as $r) $txt .= (string)$r->t;
                        }
                        $sharedStrings[] = $txt;
                    }
                }
            }
            $sheetXml = $zip->getFromName('xl/worksheets/sheet1.xml');
            $zip->close();
            if ($sheetXml === false) {
                throw new RuntimeException('Sheet pertama tidak ditemukan di dalam file Excel.');
            }

            $dom = new DOMDocument();
            @$dom->loadXML($sheetXml);
            $xp = new DOMXPath($dom);
            $xp->registerNamespace('x', 'http://schemas.openxmlformats.org/spreadsheetml/2006/main');
            $rows = $xp->query('//x:sheetData/x:row');

            $headerFound = false;
            foreach ($rows as $rNode) {
                $rowArr = [];
                foreach ($xp->query('x:c', $rNode) as $cNode) {
                    $ref = $cNode->getAttribute('r');
                    $colIdx = kueColIndex($ref);
                    $type = $cNode->getAttribute('t');
                    $val = '';
                    if ($type === 's') {
                        $vNode = $xp->query('x:v', $cNode)->item(0);
                        $siIdx = $vNode ? (int)$vNode->nodeValue : -1;
                        $val = $sharedStrings[$siIdx] ?? '';
                    } elseif ($type === 'inlineStr') {
                        $tNodes = $xp->query('x:is//x:t', $cNode);
                        foreach ($tNodes as $tn) $val .= $tn->nodeValue;
                    } else {
                        $vNode = $xp->query('x:v', $cNode)->item(0);
                        $val = $vNode ? $vNode->nodeValue : '';
                    }
                    $rowArr[$colIdx] = trim($val);
                }
                if (empty($rowArr)) continue;

                // Deteksi baris header tabel (harus punya >= 5 kolom dan mengandung kata kunci header, bukan baris petunjuk 1-sel)
                $joined = strtolower(implode(' ', $rowArr));
                if (!$headerFound) {
                    if (count($rowArr) >= 5 && (strpos($joined, 'teks pernyataan') !== false || strpos($joined, 'pernyataan') !== false)) {
                        $headerFound = true;
                    }
                    continue;
                }

                $teks = trim((string)($rowArr[5] ?? ''));
                if ($teks === '' || stripos($teks, 'Teks Pernyataan') === 0) continue;

                $opsiRaw = trim((string)($rowArr[10] ?? ''));
                $customOpts = [];
                if ($opsiRaw !== '') {
                    foreach (explode('|', $opsiRaw) as $p) {
                        $p = trim($p);
                        if ($p !== '') $customOpts[] = $p;
                    }
                }

                $parsedItems[] = [
                    'aspek_dimensi'   => trim((string)($rowArr[1] ?? 'Umum')) ?: 'Umum',
                    'kode_indikator'  => trim((string)($rowArr[2] ?? '')),
                    'tipe_skala'      => trim((string)($rowArr[3] ?? $kue['skala_default'])) ?: $kue['skala_default'],
                    'arah_pernyataan' => trim((string)($rowArr[4] ?? 'Favorable')) ?: 'Favorable',
                    'teks_pernyataan' => $teks,
                    'label_kiri'      => trim((string)($rowArr[6] ?? '')),
                    'label_kanan'     => trim((string)($rowArr[7] ?? '')),
                    'bobot_item'      => is_numeric($rowArr[8] ?? '') ? (float)$rowArr[8] : 1.0,
                    'wajib_diisi'     => (strtolower(trim((string)($rowArr[9] ?? 'ya'))) === 'tidak' || trim((string)($rowArr[9] ?? '')) === '0') ? 0 : 1,
                    'opsi'            => $customOpts,
                ];
            }
        } else {
            // Parse DOCX (Kotak Tabel per Butir Pernyataan)
            $zip = new ZipArchive();
            if ($zip->open($tmpPath) !== true) {
                throw new RuntimeException('Berkas Word (.docx) tidak valid atau rusak.');
            }
            $docXml = $zip->getFromName('word/document.xml');
            $zip->close();
            if ($docXml === false) {
                throw new RuntimeException('Konten word/document.xml tidak ditemukan.');
            }

            $dom = new DOMDocument();
            @$dom->loadXML($docXml);
            $xp = new DOMXPath($dom);
            $xp->registerNamespace('w', 'http://schemas.openxmlformats.org/wordprocessingml/2006/main');

            $tables = $xp->query('//w:body/w:tbl');
            foreach ($tables as $tbl) {
                $lines = [];
                foreach ($xp->query('.//w:p', $tbl) as $pNode) {
                    $pText = '';
                    foreach ($xp->query('.//w:t', $pNode) as $tNode) {
                        $pText .= $tNode->nodeValue;
                    }
                    $pText = trim(preg_replace('/\s+/', ' ', $pText));
                    if ($pText !== '') $lines[] = $pText;
                }
                if (empty($lines)) continue;

                // Lewati tabel identitas & tabel referensi skala
                $fullTxt = implode("\n", $lines);
                if (stripos($fullTxt, 'PERNYATAAN:') === false && stripos($fullTxt, 'KOTAK BUTIR') === false) {
                    continue;
                }

                $item = [
                    'aspek_dimensi'   => 'Umum',
                    'kode_indikator'  => '',
                    'tipe_skala'      => $kue['skala_default'],
                    'arah_pernyataan' => 'Favorable',
                    'teks_pernyataan' => '',
                    'label_kiri'      => '',
                    'label_kanan'     => '',
                    'bobot_item'      => 1.0,
                    'wajib_diisi'     => 1,
                    'opsi'            => [],
                ];

                foreach ($lines as $ln) {
                    if (preg_match('/^ASPEK(?:\s*\/\s*DIMENSI)?\s*:\s*(.+)$/iu', $ln, $m)) {
                        $item['aspek_dimensi'] = trim($m[1]);
                    } elseif (preg_match('/^KODE(?:\s*INDIKATOR)?\s*:\s*(.+)$/iu', $ln, $m)) {
                        $item['kode_indikator'] = trim($m[1]);
                    } elseif (preg_match('/^SKALA\s*:\s*(.+)$/iu', $ln, $m)) {
                        $item['tipe_skala'] = trim($m[1]);
                    } elseif (preg_match('/^ARAH(?:\s*PERNYATAAN)?\s*:\s*(.+)$/iu', $ln, $m)) {
                        $item['arah_pernyataan'] = trim($m[1]);
                    } elseif (preg_match('/^(?:PERNYATAAN|PERTANYAAN)\s*:\s*(.+)$/iu', $ln, $m)) {
                        $item['teks_pernyataan'] = trim($m[1]);
                    } elseif (preg_match('/^LABEL\s*KIRI\s*:\s*(.+)$/iu', $ln, $m)) {
                        $item['label_kiri'] = trim($m[1]);
                    } elseif (preg_match('/^LABEL\s*KANAN\s*:\s*(.+)$/iu', $ln, $m)) {
                        $item['label_kanan'] = trim($m[1]);
                    } elseif (preg_match('/^OPSI(?:\s*KUSTOM)?\s*:\s*(.+)$/iu', $ln, $m)) {
                        foreach (explode('|', $m[1]) as $p) {
                            $p = trim($p);
                            if ($p !== '') $item['opsi'][] = $p;
                        }
                    } elseif (preg_match('/^BOBOT\s*:\s*([0-9.,]+)/iu', $ln, $m)) {
                        $item['bobot_item'] = (float)str_replace(',', '.', $m[1]);
                        if (preg_match('/WAJIB\s*:\s*(tidak|no|0)/iu', $ln)) {
                            $item['wajib_diisi'] = 0;
                        }
                    }
                }

                if ($item['teks_pernyataan'] !== '') {
                    $parsedItems[] = $item;
                }
            }
        }

        if (empty($parsedItems)) {
            echo json_encode([
                'success' => false,
                'message' => 'Tidak ada butir pernyataan valid yang terbaca dari berkas. Pastikan menggunakan Template Resmi (.docx / .xlsx).',
            ]);
            exit;
        }

        $pdo->beginTransaction();
        if ($replaceExisting) {
            $pdo->prepare("DELETE FROM kuesioner_item WHERE id_kuesioner = ?")->execute([$kuesionerId]);
        }

        $inserted = 0;
        $skipped = 0;
        $importedScales = [];
        foreach ($parsedItems as $idx => $pi) {
            if (trim((string)$pi['teks_pernyataan']) === '') {
                $skipped++;
                continue;
            }
            $newId = insertKuesionerItemWithOptions($pdo, $kuesionerId, $pi);
            $scDef = getKuesionerScaleByKey($pi['tipe_skala']);
            $importedScales[] = $scDef['key'];
            $inserted++;
            $logs[] = "Butir #" . ($idx + 1) . " OK [{$scDef['short_name']} | {$pi['arah_pernyataan']}]: " . mb_substr($pi['teks_pernyataan'], 0, 65) . " (ID:{$newId})";
        }
        if (!empty($importedScales)) {
            syncKuesionerScaleSelection($pdo, $kuesionerId, $importedScales);
        }
        $pdo->commit();

        echo json_encode([
            'success' => true,
            'message' => "Berhasil mengimpor {$inserted} butir pernyataan dari berkas " . strtoupper($ext) . ".",
            'data'    => [
                'inserted'   => $inserted,
                'skipped'    => $skipped,
                'total_rows' => count($parsedItems),
                'logs'       => $logs,
            ],
        ], JSON_UNESCAPED_UNICODE);
        exit;
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        echo json_encode(['success' => false, 'message' => 'Gagal memproses berkas import: ' . $e->getMessage()]);
        exit;
    }
}

// ------------------------------------------------------------------------------
// 5. EKSPOR HASIL & ANALISIS KUESIONER PER KELAS (.XLSX — 5 SHEET LENGKAP)
// ------------------------------------------------------------------------------
if ($action === 'export_results_xlsx') {
    $kuesionerId = (int)($_REQUEST['kuesioner_id'] ?? 0);
    $kelasId     = (int)($_REQUEST['kelas_id'] ?? 0);

    $analytics = computeKuesionerClassAnalytics($pdo, $kuesionerId, $kelasId);
    if (!$analytics) {
        while (ob_get_level()) ob_end_clean();
        http_response_code(404);
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode(['success' => false, 'message' => 'Instrumen kuesioner tidak ditemukan.']);
        exit;
    }

    $kue = $analytics['kuesioner'];
    $sum = $analytics['summary'];
    $kelasLabel = 'Semua_Kelas';
    if ($kelasId > 0) {
        $stK = $pdo->prepare("SELECT nama_kelas FROM kelas WHERE id = ? LIMIT 1");
        $stK->execute([$kelasId]);
        $kelasLabel = $stK->fetchColumn() ?: "Kelas_{$kelasId}";
    }

    // Sheet 1: Rekap Responden Per Kelas
    $s1 = [
        ['cells' => ["LAPORAN REKAP HASIL {$kue['jenis_instrumen']}: {$kue['judul']} ({$kelasLabel})"], 'style' => 1, 'height' => 28, 'merge_to' => 11],
        ['cells' => ["Partisipasi: {$sum['total_selesai']}/{$sum['total_siswa_target']} siswa ({$sum['partisipasi_pct']}%) | Indeks: {$sum['avg_persen']}% ({$sum['kategori_kelas']}) | S_maks (N-Gain): {$sum['skor_maksimal_ngain']} | Cronbach Alpha: " . ($sum['cronbach_alpha'] !== null ? "α={$sum['cronbach_alpha']} ({$sum['cronbach_label']})" : "N/A ({$sum['cronbach_label']})") . ($sum['nps'] ? " | NPS: {$sum['nps']['score']} (Pro {$sum['nps']['pct_pro']}% / Pas {$sum['nps']['pct_pas']}% / Det {$sum['nps']['pct_det']}%)" : '') . " | Mode: Anonim"], 'style' => 5, 'height' => 28, 'merge_to' => 11],
        ['cells' => ['No', 'Kelas', 'NIS / ID', 'Nama Responden', 'Sumber', 'Status', 'Terjawab', 'Skor Total', 'Skor Maks', 'Indeks (%)', 'Rata-rata', 'Kategori Interpretasi'], 'style' => 2, 'height' => 24],
    ];
    foreach ($analytics['responden'] as $i => $r) {
        $s1[] = [
            'cells' => [
                $i + 1,
                $r['nama_kelas'],
                $r['nis'],
                $r['nama_lengkap'],
                $r['sumber_pengisian'],
                $r['status_respon'],
                "{$r['total_terjawab']}/{$r['total_item']}",
                (float)$r['skor_total'],
                (float)$r['skor_maksimal'],
                (float)$r['skor_persen'],
                (float)$r['rata_rata_skor'],
                $r['kategori_interpretasi'],
            ],
            'style' => ($i % 2 === 1) ? 3 : 0,
        ];
    }

    // Sheet 2: Matriks Skor Per Butir (Siap Olah SPSS / Excel)
    $itemHeaders = ['No', 'Kelas', 'Responden'];
    foreach ($analytics['items'] as $it) {
        $itemHeaders[] = 'P' . $it['nomor_urut'] . ' (' . ($it['kode_indikator'] ?: $it['nama_skala']) . ')';
    }
    $itemHeaders[] = 'Total Skor';
    $itemHeaders[] = 'Indeks (%)';

    $s2 = [
        ['cells' => ['MATRIKS JAWABAN & SKOR PER BUTIR (SIAP OLAH SPSS / STATISTIK)'], 'style' => 1, 'height' => 26, 'merge_to' => max(4, count($itemHeaders) - 1)],
        ['cells' => $itemHeaders, 'style' => 2, 'height' => 24],
    ];

    // Map jawaban siswa -> item
    $stAllJ = $pdo->prepare("SELECT id_siswa, id_item, nilai_skor, kode_opsi, jawaban_teks FROM kuesioner_jawaban WHERE id_kuesioner = ?");
    $stAllJ->execute([$kuesionerId]);
    $jMatrix = [];
    foreach ($stAllJ->fetchAll(PDO::FETCH_ASSOC) as $jr) {
        $jMatrix[(int)$jr['id_siswa']][(int)$jr['id_item']] = $jr;
    }
    foreach ($analytics['responden'] as $i => $r) {
        $row = [$i + 1, $r['nama_kelas'], $r['nama_lengkap']];
        foreach ($analytics['items'] as $it) {
            $ans = $jMatrix[$r['id_siswa']][$it['id']] ?? null;
            if (!$ans) {
                $row[] = '';
            } elseif ($ans['nilai_skor'] !== null) {
                $row[] = (float)$ans['nilai_skor'];
            } else {
                $row[] = $ans['kode_opsi'] ?: ($ans['jawaban_teks'] ?? '');
            }
        }
        $row[] = (float)$r['skor_total'];
        $row[] = (float)$r['skor_persen'];
        $s2[] = ['cells' => $row, 'style' => ($i % 2 === 1) ? 3 : 0];
    }

    // Sheet 3: Analisis Per Dimensi / Aspek & Per Skala Pengukuran
    $s3 = [
        ['cells' => ['ANALISIS REKAPITULASI PER ASPEK / DIMENSI & MULTI-SKALA'], 'style' => 1, 'height' => 26, 'merge_to' => 5],
        ['cells' => ['No', 'Aspek / Dimensi', 'Jumlah Butir', 'Rata-rata Skor', 'Indeks Capaian (%)', 'Kategori Interpretasi'], 'style' => 2, 'height' => 24],
    ];
    foreach ($analytics['dimensi'] as $i => $d) {
        $s3[] = ['cells' => [$i + 1, $d['dimensi'], (int)$d['jumlah_butir'], (float)$d['rata_rata'], (float)$d['persen'], $d['kategori']], 'style' => ($i % 2 === 1) ? 3 : 0];
    }
    if (!empty($analytics['per_skala'])) {
        $s3[] = ['cells' => ['REKAPITULASI PER SKALA PENGUKURAN (MULTI-SKALA DALAM 1 INSTRUMEN)'], 'style' => 5, 'height' => 24, 'merge_to' => 5];
        $s3[] = ['cells' => ['No', 'Nama Skala Pengukuran', 'Jumlah Butir', 'Rata-rata Skor', 'Indeks Capaian (%)', 'Kategori Interpretasi'], 'style' => 2, 'height' => 24];
        foreach ($analytics['per_skala'] as $i => $ps) {
            $s3[] = [
                'cells' => [
                    $i + 1,
                    $ps['nama_lengkap'],
                    (int)$ps['jumlah_butir'],
                    $ps['rata_rata'] !== null ? (float)$ps['rata_rata'] : '-',
                    $ps['persen'] !== null ? (float)$ps['persen'] : '-',
                    $ps['kategori'],
                ],
                'style' => ($i % 2 === 1) ? 3 : 0,
            ];
        }
    }

    // Sheet 4: Distribusi Per Butir & Reliabilitas
    $s4 = [
        ['cells' => ['ANALISIS DISTRIBUSI PER BUTIR PERNYATAAN & RELIABILITAS'], 'style' => 1, 'height' => 26, 'merge_to' => 8],
        ['cells' => ['No', 'Dimensi', 'Pernyataan', 'Skala', 'Arah', 'Responden', 'Mean', 'SD', 'Indeks (%) & Distribusi Opsi'], 'style' => 2, 'height' => 24],
    ];
    foreach ($analytics['items'] as $i => $it) {
        $distParts = [];
        foreach ($it['distribusi'] as $d) {
            if ($it['input_mode'] === 'ranking') {
                $distParts[] = "{$d['label']} [Borda:{$d['borda_score']}, AvgRank:" . ($d['avg_rank'] ?? '-') . "]";
            } else {
                $distParts[] = "{$d['kode']}: {$d['count']} ({$d['percent']}%)";
            }
        }
        $distStr = ($it['persen'] !== null ? "[{$it['persen']}% - {$it['kategori']}] " : '') . implode(' | ', $distParts);
        $s4[] = [
            'cells' => [
                (int)$it['nomor_urut'],
                $it['aspek_dimensi'],
                $it['teks_pernyataan'],
                $it['nama_skala'],
                $it['arah_pernyataan'],
                (int)$it['total_jawaban'],
                $it['mean'] !== null ? (float)$it['mean'] : '-',
                $it['sd'] !== null ? (float)$it['sd'] : '-',
                $distStr,
            ],
            'style' => ($i % 2 === 1) ? 3 : 0,
        ];
    }

    // Sheet 5: Jawaban Isian Terbuka / Kualitatif
    $s5 = [
        ['cells' => ['REKAP JAWABAN ISIAN TERBUKA / SARAN KUALITATIF'], 'style' => 1, 'height' => 26, 'merge_to' => 4],
        ['cells' => ['No Butir', 'Pertanyaan', 'Kelas', 'Responden', 'Jawaban / Saran Kualitatif'], 'style' => 2, 'height' => 24],
    ];
    $r5 = 0;
    foreach ($analytics['items'] as $it) {
        foreach ($it['isian_terbuka'] as $op) {
            $s5[] = ['cells' => [(int)$it['nomor_urut'], $it['teks_pernyataan'], $op['nama_kelas'], $op['siswa'], $op['teks']], 'style' => ($r5++ % 2 === 1) ? 3 : 0];
        }
    }
    if ($r5 === 0) {
        $s5[] = ['cells' => ['-', 'Tidak ada tanggapan isian terbuka pada kelas ini.', '-', '-', '-'], 'style' => 0];
    }

    $w2 = array_merge([6, 20, 26], array_fill(0, count($analytics['items']), 14), [12, 12]);
    $file = buildKuesionerXlsxFile([
        ['name' => 'Rekap Responden',      'widths' => [6, 20, 14, 28, 15, 14, 10, 11, 11, 11, 10, 26], 'rows' => $s1],
        ['name' => 'Matriks Skor (SPSS)',  'widths' => $w2, 'rows' => $s2],
        ['name' => 'Analisis Dimensi',     'widths' => [6, 28, 14, 15, 18, 28], 'rows' => $s3],
        ['name' => 'Distribusi Butir',     'widths' => [6, 22, 42, 18, 14, 11, 9, 9, 55], 'rows' => $s4],
        ['name' => 'Isian Terbuka',        'widths' => [10, 38, 20, 24, 52], 'rows' => $s5],
    ]);

    $safeTitle = preg_replace('/[^A-Za-z0-9_-]+/', '_', $kue['kode_kuesioner'] . '_' . $kelasLabel);
    $filename = "Hasil_Analisis_{$safeTitle}.xlsx";
    if (php_sapi_name() !== 'cli') {
        while (ob_get_level()) ob_end_clean();
        header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
        header('Content-Disposition: attachment; filename="' . $filename . '"');
        header('X-Download-Filename: ' . $filename);
        header('Cache-Control: no-store, no-cache, must-revalidate');
        header('Content-Length: ' . filesize($file));
        readfile($file);
        @unlink($file);
        exit;
    }
    echo "EXPORT_XLSX_OK:" . $file;
    exit;
}

// ------------------------------------------------------------------------------
// 6. EKSPOR HASIL PERHITUNGAN N-GAIN SCORE PER KELAS (.XLSX — 2 SHEET)
// ------------------------------------------------------------------------------
if ($action === 'export_ngain_xlsx') {
    $preId    = (int)($_REQUEST['pre_kuesioner_id'] ?? 0);
    $postId   = (int)($_REQUEST['post_kuesioner_id'] ?? 0);
    $kelasId  = (int)($_REQUEST['kelas_id'] ?? 0);
    $skorMaks = (float)($_REQUEST['skor_maks'] ?? 0);
    $basis    = trim((string)($_REQUEST['basis'] ?? 'skor'));

    $ngain = computeKuesionerNGainAnalytics($pdo, $preId, $postId, $kelasId, $skorMaks, $basis);
    if (!$ngain) {
        while (ob_get_level()) ob_end_clean();
        http_response_code(404);
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode(['success' => false, 'message' => 'Instrumen Pre-Test atau Post-Test tidak ditemukan.']);
        exit;
    }

    $kelasLabel = 'Semua_Kelas';
    if ($kelasId > 0) {
        $stK = $pdo->prepare("SELECT nama_kelas FROM kelas WHERE id = ? LIMIT 1");
        $stK->execute([$kelasId]);
        $kelasLabel = $stK->fetchColumn() ?: "Kelas_{$kelasId}";
    }

    $sum = $ngain['summary'];
    $unit = ($ngain['basis'] === 'persen') ? '%' : '';

    // Sheet 1: Rekap N-Gain Per Kelas (Mode Anonim)
    $s1 = [
        ['cells' => ["LAPORAN PERHITUNGAN N-GAIN SCORE (HAKE, 1999) — {$kelasLabel}"], 'style' => 1, 'height' => 28, 'merge_to' => 10],
        ['cells' => ["Pre-Test: {$ngain['pre_kuesioner']['judul']}  →  Post-Test: {$ngain['post_kuesioner']['judul']}  |  S_maks = {$ngain['skor_maks']}{$unit}  |  Mode Anonim"], 'style' => 4, 'height' => 24, 'merge_to' => 10],
        ['cells' => ["Berpasangan: {$sum['total_berpasangan']} siswa | Mean Pre: {$sum['mean_pre']}{$unit} | Mean Post: {$sum['mean_post']}{$unit} | Mean N-Gain (g): {$sum['mean_ngain']} ({$sum['kategori_gain']}) | N-Gain (%): {$sum['mean_ngain_persen']}% ({$sum['kategori_efektivitas']})"], 'style' => 5, 'height' => 24, 'merge_to' => 10],
        ['cells' => ['No', 'Responden (Anonim)', 'Kelas', 'Skor Pre (S_pre)', 'Skor Post (S_post)', 'Skor Maks (S_maks)', 'Selisih (Δ)', 'S_maks - S_pre', 'N-Gain (g)', 'N-Gain (%)', 'Kategori Gain & Efektivitas'], 'style' => 2, 'height' => 24],
    ];
    foreach ($ngain['rows'] as $i => $r) {
        $s1[] = [
            'cells' => [
                (int)$r['no'],
                $r['responden_anonim'],
                $r['nama_kelas'],
                (float)$r['skor_pre'],
                (float)$r['skor_post'],
                (float)$r['skor_maks'],
                (float)$r['selisih'],
                (float)$r['penyebut'],
                (float)$r['ngain'],
                (float)$r['ngain_persen'],
                "{$r['kategori_gain']} / {$r['kategori_efektivitas']}",
            ],
            'style' => ($i % 2 === 1) ? 3 : 0,
        ];
    }
    if ($sum['total_berpasangan'] > 0) {
        $s1[] = [
            'cells' => [
                '',
                'RATA-RATA KELAS',
                $kelasLabel,
                (float)$sum['mean_pre'],
                (float)$sum['mean_post'],
                (float)$ngain['skor_maks'],
                (float)$sum['mean_selisih'],
                '-',
                (float)$sum['mean_ngain'],
                (float)$sum['mean_ngain_persen'],
                "{$sum['kategori_gain']} / {$sum['kategori_efektivitas']}",
            ],
            'style' => 5,
            'height' => 24,
        ];
    } else {
        $s1[] = ['cells' => ['-', 'Belum ada responden yang menyelesaikan Pre-Test dan Post-Test sekaligus.', '-', 0, 0, (float)$ngain['skor_maks'], 0, 0, 0, 0, '-'], 'style' => 0];
    }

    // Sheet 2: Distribusi & Panduan N-Gain (Hake, 1999)
    $s2 = [
        ['cells' => ['RINGKASAN DISTRIBUSI & PEDOMAN INTERPRETASI N-GAIN SCORE (HAKE, 1999)'], 'style' => 1, 'height' => 26, 'merge_to' => 3],
        ['cells' => ['Kategori Gain (Hake)', 'Kriteria Nilai g', 'Jumlah Siswa', 'Persentase (%)'], 'style' => 2, 'height' => 24],
        ['cells' => ['Tinggi', 'g ≥ 0,70', (int)$sum['dist_tinggi'], (float)$sum['pct_tinggi']], 'style' => 0],
        ['cells' => ['Sedang', '0,30 ≤ g < 0,70', (int)$sum['dist_sedang'], (float)$sum['pct_sedang']], 'style' => 3],
        ['cells' => ['Rendah', 'g < 0,30', (int)$sum['dist_rendah'], (float)$sum['pct_rendah']], 'style' => 0],
        ['cells' => ['RUMUS & KRITERIA TAFSIRAN EFEKTIVITAS N-GAIN (%)'], 'style' => 5, 'height' => 22, 'merge_to' => 3],
        ['cells' => ['Rumus N-Gain', 'g = (S_post - S_pre) / (S_maks - S_pre)', 'N-Gain (%) = g × 100%', 'Min g: ' . $sum['min_ngain'] . ' | Max g: ' . $sum['max_ngain']], 'style' => 0],
        ['cells' => ['Efektif', '> 76%', 'Cukup Efektif', '56% – 75%'], 'style' => 3],
        ['cells' => ['Kurang Efektif', '40% – 55%', 'Tidak Efektif', '< 40%'], 'style' => 0],
    ];

    $file = buildKuesionerXlsxFile([
        ['name' => 'Rekap N-Gain Per Kelas', 'widths' => [6, 26, 18, 14, 14, 15, 13, 14, 13, 13, 28], 'rows' => $s1],
        ['name' => 'Panduan N-Gain (Hake)',  'widths' => [24, 34, 24, 30], 'rows' => $s2],
    ]);

    $safeSlug = preg_replace('/[^A-Za-z0-9_-]+/', '_', $ngain['pre_kuesioner']['kode'] . '_vs_' . $ngain['post_kuesioner']['kode'] . '_' . $kelasLabel);
    $filename = "Laporan_NGain_{$safeSlug}.xlsx";
    if (php_sapi_name() !== 'cli') {
        while (ob_get_level()) ob_end_clean();
        header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
        header('Content-Disposition: attachment; filename="' . $filename . '"');
        header('X-Download-Filename: ' . $filename);
        header('Cache-Control: no-store, no-cache, must-revalidate');
        header('Content-Length: ' . filesize($file));
        readfile($file);
        @unlink($file);
        exit;
    }
    echo "EXPORT_NGAIN_XLSX_OK:" . $file;
    exit;
}

http_response_code(400);
header('Content-Type: application/json; charset=utf-8');
echo json_encode(['success' => false, 'message' => 'Action template/ekspor tidak dikenal.']);
