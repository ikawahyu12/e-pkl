<?php

declare(strict_types=1);

final class AdminInstansiImport
{
    public const MAX_ROWS = 100;
    public const MAX_FILE_SIZE = 2000000;

    private const MAIN_NS = 'http://schemas.openxmlformats.org/spreadsheetml/2006/main';
    private const REL_NS = 'http://schemas.openxmlformats.org/officeDocument/2006/relationships';

    public static function labels(): array
    {
        return [
            'nama' => 'Nama Instansi/Perusahaan',
            'jenis' => 'Jenis Instansi (internal/eksternal)',
            'nama_penanggung_jawab' => 'Penanggung Jawab/Pembimbing',
            'telepon' => 'Nomor Kontak/WhatsApp Instansi',
            'alamat' => 'Alamat Lengkap',
            'latitude' => 'Latitude',
            'longitude' => 'Longitude',
            'radius_geofence_meter' => 'Radius Geofence (meter)',
            'periode_id' => 'ID Periode PKL',
            'kuota_siswa' => 'Kuota Tempat (Siswa)',
        ];
    }

    public static function writeTemplate(string $path, array $periods = []): void
    {
        $labels = array_values(self::labels());
        $files = [
            '[Content_Types].xml' => self::contentTypesXml(),
            '_rels/.rels' => self::rootRelationshipsXml(),
            'xl/workbook.xml' => self::workbookXml(),
            'xl/_rels/workbook.xml.rels' => self::workbookRelationshipsXml(),
            'xl/styles.xml' => self::stylesXml(),
            'xl/theme/theme1.xml' => self::themeXml(),
            'xl/worksheets/sheet1.xml' => self::instructionsSheetXml(),
            'xl/worksheets/sheet2.xml' => self::dataSheetXml($labels),
            'xl/worksheets/sheet3.xml' => self::periodSheetXml($periods),
        ];

        self::writeZipArchive($path, $files);
    }

    public static function readTemplate(string $path, array $periodIds = [], array $existingNames = []): array
    {
        if (!is_file($path) || filesize($path) === false || filesize($path) > self::MAX_FILE_SIZE) {
            throw new InvalidArgumentException('Ukuran file maksimal 2 MB.');
        }

        try {
            $archive = new PharData($path, 0, null, Phar::ZIP);
            $workbook = self::xml(self::entry($archive, 'xl/workbook.xml'));
            $workbook->registerXPathNamespace('x', self::MAIN_NS);
            $workbook->registerXPathNamespace('r', self::REL_NS);
            $relationshipId = null;
            foreach ($workbook->xpath('//x:sheets/x:sheet') ?: [] as $sheet) {
                if ((string) $sheet['name'] === 'Data Instansi') {
                    $relationshipId = (string) $sheet->attributes(self::REL_NS)['id'];
                    break;
                }
            }
            if (!$relationshipId) {
                throw new InvalidArgumentException('Lembar "Data Instansi" tidak ditemukan.');
            }

            $relationships = self::xml(self::entry($archive, 'xl/_rels/workbook.xml.rels'));
            $relationships->registerXPathNamespace('r', 'http://schemas.openxmlformats.org/package/2006/relationships');
            $target = null;
            foreach ($relationships->xpath('//r:Relationship') ?: [] as $relationship) {
                if ((string) $relationship['Id'] === $relationshipId) {
                    $target = (string) $relationship['Target'];
                    break;
                }
            }
            if (!is_string($target) || !preg_match('~^(?:/xl/)?worksheets/sheet[0-9]+\.xml$~', $target)) {
                throw new InvalidArgumentException('Referensi lembar Data Instansi tidak valid.');
            }

            $sheetPath = str_starts_with($target, '/xl/') ? substr($target, 1) : 'xl/' . $target;
            $worksheet = self::xml(self::entry($archive, $sheetPath));
            $worksheet->registerXPathNamespace('x', self::MAIN_NS);

            $sharedStrings = [];
            if (isset($archive['xl/sharedStrings.xml'])) {
                $shared = self::xml(self::entry($archive, 'xl/sharedStrings.xml'));
                $shared->registerXPathNamespace('x', self::MAIN_NS);
                foreach ($shared->xpath('//x:si') ?: [] as $item) {
                    $text = '';
                    foreach ($item->xpath('.//x:t') ?: [] as $node) {
                        $text .= (string) $node;
                    }
                    $sharedStrings[] = $text;
                }
            }
        } catch (InvalidArgumentException $exception) {
            throw $exception;
        } catch (Throwable $exception) {
            throw new InvalidArgumentException('File Excel tidak dapat dibaca. Gunakan template .xlsx halaman ini.');
        }

        $labels = self::labels();
        $keys = array_keys($labels);
        $expectedHeaders = array_values($labels);
        $rows = [];
        foreach ($worksheet->xpath('//x:sheetData/x:row') ?: [] as $sheetRow) {
            $sheetRow->registerXPathNamespace('x', self::MAIN_NS);
            $rowNumber = (int) ($sheetRow['r'] ?? 0);
            $values = [];
            foreach ($sheetRow->xpath('./x:c') ?: [] as $cell) {
                if (!preg_match('/^([A-Z]+)[0-9]+$/', (string) $cell['r'], $match)) {
                    continue;
                }
                $values[self::columnIndex($match[1])] = self::cellValue($cell, $sharedStrings);
            }
            ksort($values);
            if ($rowNumber === 1) {
                $actualHeaders = [];
                for ($index = 0; $index < count($expectedHeaders); $index++) {
                    $actualHeaders[] = trim((string) ($values[$index] ?? ''));
                }
                if ($actualHeaders !== $expectedHeaders || count($values) > count($expectedHeaders)) {
                    throw new InvalidArgumentException('Header kolom pada lembar "Data Instansi" tidak sesuai template.');
                }
                continue;
            }
            if ($values === []) {
                continue;
            }
            if (count($rows) >= self::MAX_ROWS) {
                throw new InvalidArgumentException('Maksimal 100 instansi dapat diproses sekaligus.');
            }

            $data = [];
            foreach ($keys as $index => $key) {
                $data[$key] = trim((string) ($values[$index] ?? ''));
            }
            $dataHasExtraColumn = false;
            foreach ($values as $index => $value) {
                if ($index >= count($keys) && trim((string) $value) !== '') {
                    $dataHasExtraColumn = true;
                    break;
                }
            }
            if (array_filter($data, static fn (string $value): bool => $value !== '') === []) {
                continue;
            }
            $rows[] = [
                'row_number' => $rowNumber,
                'data' => $data,
                'errors' => array_merge(
                    self::validateRow($data, $periodIds, $existingNames),
                    !empty($dataHasExtraColumn) ? ['Ada data di luar kolom template.'] : []
                ),
            ];
            unset($dataHasExtraColumn);
        }
        if ($rows === []) {
            throw new InvalidArgumentException('Tambahkan minimal satu baris pada lembar "Data Instansi".');
        }

        $counts = [];
        foreach ($rows as $row) {
            $name = strtolower(trim((string) ($row['data']['nama'] ?? '')));
            if ($name !== '') {
                $counts[$name] = ($counts[$name] ?? 0) + 1;
            }
        }
        foreach ($rows as $index => $row) {
            $name = strtolower(trim((string) ($row['data']['nama'] ?? '')));
            if ($name !== '' && ($counts[$name] ?? 0) > 1) {
                $rows[$index]['errors'][] = 'Instansi duplikat dalam file Excel.';
            }
        }

        return ['rows' => $rows];
    }

    public static function validateRow(array $data, array $periodIds = [], array $existingNames = []): array
    {
        $errors = [];
        $nama = trim((string) ($data['nama'] ?? ''));
        $jenis = strtolower(trim((string) ($data['jenis'] ?? '')));
        $alamat = trim((string) ($data['alamat'] ?? ''));
        $telepon = trim((string) ($data['telepon'] ?? ''));
        $pic = trim((string) ($data['nama_penanggung_jawab'] ?? ''));
        $periode = trim((string) ($data['periode_id'] ?? ''));
        $kuota = trim((string) ($data['kuota_siswa'] ?? ''));

        if ($nama === '') { $errors[] = 'Nama Instansi wajib diisi.'; }
        elseif (strlen($nama) > 160) { $errors[] = 'Nama Instansi maksimal 160 karakter.'; }
        if (!in_array($jenis, ['internal', 'eksternal'], true)) { $errors[] = 'Jenis Instansi harus internal atau eksternal.'; }
        if ($alamat === '') { $errors[] = 'Alamat Lengkap wajib diisi.'; }
        if ($pic === '') { $errors[] = 'Penanggung Jawab/Pembimbing wajib diisi.'; }
        elseif (mb_strlen($pic) > 120) { $errors[] = 'Penanggung Jawab/Pembimbing maksimal 120 karakter.'; }
        if ($telepon === '') { $errors[] = 'Nomor Telepon wajib diisi.'; }
        elseif (!preg_match('/^[0-9+\-\s().]{6,25}$/', $telepon)) { $errors[] = 'Format Nomor Telepon tidak valid.'; }
        if ($periode === '' || filter_var($periode, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) === false) { $errors[] = 'ID Periode PKL harus berupa angka.'; }
        elseif (!in_array((int) $periode, array_map('intval', $periodIds), true)) { $errors[] = 'ID Periode PKL tidak ditemukan.'; }
        if ($kuota === '' || filter_var($kuota, FILTER_VALIDATE_INT, ['options' => ['min_range' => 0, 'max_range' => 4294967295]]) === false) { $errors[] = 'Kuota PKL harus berupa angka 0 sampai 4294967295.'; }

        foreach ([['latitude', -90, 90], ['longitude', -180, 180]] as [$key, $min, $max]) {
            $value = trim((string) ($data[$key] ?? ''));
            if ($value === '' || !is_numeric($value) || (float) $value < $min || (float) $value > $max) {
                $errors[] = ucfirst($key) . ' harus berupa angka dalam rentang yang valid.';
            }
        }
        $radius = trim((string) ($data['radius_geofence_meter'] ?? ''));
        if ($radius === '' || filter_var($radius, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 4294967295]]) === false) {
            $errors[] = 'Radius Geofence harus berupa angka 1 sampai 4294967295.';
        }
        if ($nama !== '') {
            foreach ($existingNames as $existingName) {
                if (strcasecmp(trim((string) $existingName), $nama) === 0) {
                    $errors[] = 'Instansi duplikat: nama sudah terdaftar.';
                    break;
                }
            }
        }
        return array_values(array_unique($errors));
    }

    private static function entry(PharData $archive, string $path): string
    {
        if (!isset($archive[$path])) {
            throw new InvalidArgumentException('Komponen file Excel tidak lengkap.');
        }
        $entry = $archive[$path];
        if (!($entry instanceof PharFileInfo)) {
            throw new InvalidArgumentException('Komponen file Excel tidak valid.');
        }
        $content = $entry->getContent();
        if (!is_string($content) || strlen($content) > 5000000) {
            throw new InvalidArgumentException('Komponen file Excel tidak valid.');
        }
        return $content;
    }

    private static function xml(string $xml): SimpleXMLElement
    {
        if (stripos($xml, '<!DOCTYPE') !== false) {
            throw new InvalidArgumentException('File Excel mengandung deklarasi XML yang tidak diizinkan.');
        }
        $previous = libxml_use_internal_errors(true);
        $element = simplexml_load_string($xml, SimpleXMLElement::class, LIBXML_NONET | LIBXML_NOBLANKS | LIBXML_COMPACT);
        libxml_clear_errors();
        libxml_use_internal_errors($previous);
        if (!$element instanceof SimpleXMLElement) {
            throw new InvalidArgumentException('Struktur XML file Excel tidak valid.');
        }
        return $element;
    }

    private static function writeZipArchive(string $path, array $files): void
    {
        $output = fopen($path, 'wb');
        if ($output === false) {
            throw new RuntimeException('File sementara Excel tidak dapat dibuka untuk ditulis.');
        }

        $centralDirectory = '';
        $offset = 0;
        $time = getdate();
        $dosTime = ($time['hours'] << 11) | ($time['minutes'] << 5) | intdiv($time['seconds'], 2);
        $dosDate = (($time['year'] - 1980) << 9) | ($time['mon'] << 5) | $time['mday'];

        try {
            foreach ($files as $name => $contents) {
                $compressed = gzdeflate($contents, 6);
                if ($compressed === false) {
                    throw new RuntimeException('Isi template Excel tidak dapat dikompresi.');
                }
                $nameLength = strlen($name);
                $compressedSize = strlen($compressed);
                $uncompressedSize = strlen($contents);
                $checksum = crc32($contents);
                $localHeader = pack(
                    'VvvvvvVVVvv',
                    0x04034b50,
                    20,
                    0,
                    8,
                    $dosTime,
                    $dosDate,
                    $checksum,
                    $compressedSize,
                    $uncompressedSize,
                    $nameLength,
                    0
                ) . $name;

                self::writeAll($output, $localHeader . $compressed);
                $centralDirectory .= pack(
                    'VvvvvvvVVVvvvvvVV',
                    0x02014b50,
                    20,
                    20,
                    0,
                    8,
                    $dosTime,
                    $dosDate,
                    $checksum,
                    $compressedSize,
                    $uncompressedSize,
                    $nameLength,
                    0,
                    0,
                    0,
                    0,
                    0,
                    $offset
                ) . $name;
                $offset += strlen($localHeader) + $compressedSize;
            }

            $centralDirectoryOffset = $offset;
            self::writeAll($output, $centralDirectory);
            self::writeAll($output, pack(
                'VvvvvVVv',
                0x06054b50,
                0,
                0,
                count($files),
                count($files),
                strlen($centralDirectory),
                $centralDirectoryOffset,
                0
            ));
        } finally {
            fclose($output);
        }
    }

    private static function writeAll($output, string $data): void
    {
        $length = strlen($data);
        $written = 0;
        while ($written < $length) {
            $chunkLength = fwrite($output, substr($data, $written));
            if ($chunkLength === false || $chunkLength === 0) {
                throw new RuntimeException('File Excel tidak dapat ditulis sampai selesai.');
            }
            $written += $chunkLength;
        }
    }

    private static function columnIndex(string $letters): int
    {
        $index = 0;
        foreach (str_split($letters) as $letter) {
            $index = $index * 26 + (ord($letter) - 64);
        }
        return $index - 1;
    }

    private static function columnName(int $index): string
    {
        $name = '';
        for ($index++; $index > 0; $index = intdiv($index - 1, 26)) {
            $name = chr(65 + (($index - 1) % 26)) . $name;
        }
        return $name;
    }

    private static function cellValue(SimpleXMLElement $cell, array $sharedStrings): string
    {
        $cell->registerXPathNamespace('x', self::MAIN_NS);
        $type = (string) $cell['t'];
        $nodes = $cell->xpath('./x:v');
        $value = $nodes !== false && count($nodes) > 0 ? (string) $nodes[0] : '';
        if ($type === 's' && $value !== '') {
            return (string) ($sharedStrings[(int) $value] ?? '');
        }
        if ($type === 'inlineStr') {
            $text = '';
            foreach ($cell->xpath('.//x:t') ?: [] as $node) {
                $text .= (string) $node;
            }
            return $text;
        }
        return $value;
    }

    private static function contentTypesXml(): string
    {
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">'
            . '<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>'
            . '<Default Extension="xml" ContentType="application/xml"/>'
            . '<Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/>'
            . '<Override PartName="/xl/worksheets/sheet1.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>'
            . '<Override PartName="/xl/worksheets/sheet2.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>'
            . '<Override PartName="/xl/worksheets/sheet3.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>'
            . '<Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/>'
            . '<Override PartName="/xl/theme/theme1.xml" ContentType="application/vnd.openxmlformats-officedocument.theme+xml"/>'
            . '</Types>';
    }

    private static function rootRelationshipsXml(): string
    {
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
            . '<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/>'
            . '</Relationships>';
    }

    private static function workbookXml(): string
    {
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><workbook xmlns="' . self::MAIN_NS
            . '" xmlns:r="' . self::REL_NS . '"><sheets><sheet name="Petunjuk" sheetId="1" r:id="rId1"/>'
            . '<sheet name="Data Instansi" sheetId="2" r:id="rId2"/><sheet name="Referensi Periode" sheetId="3" r:id="rId3"/></sheets></workbook>';
    }

    private static function workbookRelationshipsXml(): string
    {
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
            . '<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet1.xml"/>'
            . '<Relationship Id="rId2" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet2.xml"/>'
            . '<Relationship Id="rId3" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet3.xml"/>'
            . '<Relationship Id="rId4" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" Target="styles.xml"/>'
            . '<Relationship Id="rId5" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/theme" Target="theme/theme1.xml"/>'
            . '</Relationships>';
    }

    private static function stylesXml(): string
    {
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<styleSheet xmlns="' . self::MAIN_NS . '"><fonts count="2"><font><sz val="11"/><name val="Calibri"/></font>'
            . '<font><b/><color rgb="FFFFFFFF"/><sz val="11"/><name val="Calibri"/></font></fonts>'
            . '<fills count="3"><fill><patternFill patternType="none"/></fill><fill><patternFill patternType="gray125"/></fill>'
            . '<fill><patternFill patternType="solid"><fgColor rgb="FF2563EB"/></patternFill></fill></fills>'
            . '<borders count="1"><border><left/><right/><top/><bottom/><diagonal/></border></borders>'
            . '<cellStyleXfs count="1"><xf numFmtId="0" fontId="0" fillId="0" borderId="0"/></cellStyleXfs>'
            . '<cellXfs count="2"><xf numFmtId="0" fontId="0" fillId="0" borderId="0" xfId="0"/>'
            . '<xf numFmtId="0" fontId="1" fillId="2" borderId="0" xfId="0" applyFill="1" applyFont="1"/></cellXfs>'
            . '<cellStyles count="1"><cellStyle name="Normal" xfId="0" builtinId="0"/></cellStyles></styleSheet>';
    }

    private static function themeXml(): string
    {
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<a:theme xmlns:a="http://schemas.openxmlformats.org/drawingml/2006/main" name="Office Theme">'
            . '<a:themeElements><a:clrScheme name="Office"><a:dk1><a:sysClr val="windowText"/></a:dk1><a:lt1><a:sysClr val="window"/></a:lt1>'
            . '<a:accent1><a:srgbClr val="4F81BD"/></a:accent1><a:accent2><a:srgbClr val="C0504D"/></a:accent2></a:clrScheme>'
            . '<a:fontScheme name="Office"><a:majorFont><a:latin typeface="Calibri Light"/></a:majorFont><a:minorFont><a:latin typeface="Calibri"/></a:minorFont></a:fontScheme>'
            . '<a:fmtScheme name="Office"><a:fillStyleLst/><a:lnStyleLst/><a:effectStyleLst/><a:bgFillStyleLst/></a:fmtScheme></a:themeElements></a:theme>';
    }

    private static function instructionsSheetXml(): string
    {
        $lines = [
            'PETUNJUK IMPORT DATA INSTANSI MITRA',
            '1. Isi lembar Data Instansi. Jangan mengubah judul kolom.',
            '2. Isi semua kolom sesuai form Tambah Instansi. Nomor kontak, koordinat, radius, periode, dan kuota harus valid.',
            '3. Jenis: internal atau eksternal.',
            '4. Status Instansi menggunakan nilai awal yang berlaku pada database.',
            '5. Gunakan ID Periode pada lembar Referensi Periode.',
            '6. Nomor telepon, koordinat, dan ID sebaiknya diisi sebagai teks/nilai numerik tanpa rumus.',
            '7. Maksimal 100 baris dan ukuran file 2 MB.',
        ];
        $rows = '';
        foreach ($lines as $index => $line) {
            $row = $index + 1;
            $rows .= '<row r="' . $row . '"><c r="A' . $row . '" t="inlineStr"><is><t>' . self::escape($line) . '</t></is></c></row>';
        }
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><worksheet xmlns="' . self::MAIN_NS . '"><sheetData>' . $rows . '</sheetData></worksheet>';
    }

    private static function dataSheetXml(array $labels): string
    {
        $header = '';
        foreach ($labels as $index => $label) {
            $col = self::columnName($index);
            $header .= '<c r="' . $col . '1" t="inlineStr" s="1"><is><t>' . self::escape($label) . '</t></is></c>';
        }
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><worksheet xmlns="' . self::MAIN_NS . '"><sheetData>'
            . '<row r="1">' . $header . '</row></sheetData></worksheet>';
    }

    private static function periodSheetXml(array $periods): string
    {
        $rows = '<row r="1"><c r="A1" t="inlineStr" s="1"><is><t>ID Periode</t></is></c><c r="B1" t="inlineStr" s="1"><is><t>Nama Periode</t></is></c><c r="C1" t="inlineStr" s="1"><is><t>Status</t></is></c></row>';
        foreach ($periods as $index => $period) {
            $row = $index + 2;
            $rows .= '<row r="' . $row . '"><c r="A' . $row . '" t="inlineStr"><is><t>' . self::escape((string) ($period['id'] ?? '')) . '</t></is></c>'
                . '<c r="B' . $row . '" t="inlineStr"><is><t>' . self::escape((string) ($period['nama'] ?? '')) . '</t></is></c>'
                . '<c r="C' . $row . '" t="inlineStr"><is><t>' . self::escape((string) ($period['status'] ?? '')) . '</t></is></c></row>';
        }
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><worksheet xmlns="' . self::MAIN_NS . '"><sheetData>' . $rows . '</sheetData></worksheet>';
    }

    private static function escape(string $value): string
    {
        return htmlspecialchars($value, ENT_XML1 | ENT_QUOTES, 'UTF-8');
    }
}
