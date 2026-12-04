<?php

final class AdminBulkAccountImport
{
    public const MAX_ROWS = 100;
    public const MAX_FILE_SIZE = 2000000;
    private const XLSX_MAX_XML_SIZE = 5000000;
    private const XLSX_MAIN_NS = 'http://schemas.openxmlformats.org/spreadsheetml/2006/main';
    private const XLSX_REL_NS = 'http://schemas.openxmlformats.org/officeDocument/2006/relationships';

    /**
     * @return array<string, string>
     */
    public static function columnLabels(string $role): array
    {
        $labels = [
            'admin' => [
                'nama' => 'Nama Lengkap',
                'username' => 'Username',
                'email' => 'Email Pemulihan (opsional)',
                'password' => 'Password Awal',
                'status' => 'Status (aktif/nonaktif/ditangguhkan)',
            ],
            'siswa' => [
                'nama' => 'Nama Lengkap Siswa',
                'username' => 'Username Akun',
                'email' => 'Email Pemulihan',
                'password' => 'Password Awal',
                'nisn' => 'NISN',
                'nis' => 'NIS',
                'kelas_id' => 'ID Kelas (Kelas & Jurusan)',
                'jenis_kelamin' => 'Jenis Kelamin (L/P)',
                'no_hp' => 'No. Kontak Siswa',
                'alamat' => 'Alamat Lengkap Siswa',
                'nama_orang_tua' => 'Nama Orang Tua/Wali',
                'no_hp_orang_tua' => 'No. Telepon Orang Tua/Wali',
                'status' => 'Status Siswa/Akun (aktif/nonaktif)',
            ],
            'guru' => [
                'nama' => 'Nama Lengkap & Gelar',
                'nip' => 'NIP/NUPTK',
                'username' => 'Username Akun',
                'email' => 'Email Pemulihan',
                'password' => 'Password Awal',
                'jenis_kelamin' => 'Jenis Kelamin (L/P)',
                'no_hp' => 'No. Kontak Guru',
                'alamat' => 'Alamat Guru',
                'jurusan_id' => 'ID Jurusan',
                'kuota_bimbingan' => 'Kuota Bimbingan (siswa)',
                'status_bimbingan' => 'Status Bimbingan (aktif/nonaktif)',
                'status' => 'Status Akun (aktif/nonaktif)',
            ],
        ];

        if (!isset($labels[$role])) {
            throw new InvalidArgumentException('Role akun tidak valid.');
        }

        return $labels[$role];
    }

    private static function dataSheetName(string $role): string
    {
        return [
            'admin' => 'Data Akun',
            'siswa' => 'Data Siswa + Akun',
            'guru' => 'Data Guru + Akun',
        ][$role];
    }

    public static function writeXlsxTemplate(
        string $path,
        string $role,
        array $classes = [],
        array $departments = []
    ): void
    {
        $labels = self::columnLabels($role);
        $classes = $role === 'siswa' ? $classes : [];
        $departments = $role === 'guru' ? $departments : [];
        $dataSheetName = self::dataSheetName($role);
        $hasReferenceSheet = in_array($role, ['siswa', 'guru'], true);
        $referenceSheetName = $role === 'siswa' ? 'Referensi Kelas' : 'Referensi Jurusan';
        $sheetNames = $hasReferenceSheet
            ? ['Petunjuk', $dataSheetName, 'Referensi Kelas']
            : ['Petunjuk', $dataSheetName];
        if ($role === 'guru') {
            $sheetNames[2] = $referenceSheetName;
        }
        $files = [
            '[Content_Types].xml' => self::contentTypesXml($hasReferenceSheet),
            '_rels/.rels' => self::rootRelationshipsXml(),
            'xl/workbook.xml' => self::workbookXml($sheetNames),
            'xl/_rels/workbook.xml.rels' => self::workbookRelationshipsXml(count($sheetNames)),
            'xl/styles.xml' => self::stylesXml(),
            'xl/theme/theme1.xml' => self::themeXml(),
            'xl/worksheets/sheet1.xml' => self::instructionsSheetXml($role, $labels, $hasReferenceSheet),
            'xl/worksheets/sheet2.xml' => self::dataSheetXml($labels),
            'xl/worksheets/_rels/sheet2.xml.rels' => self::dataSheetRelationshipsXml(),
            'xl/tables/table1.xml' => self::tableXml($labels),
        ];
        if ($role === 'siswa') {
            $files['xl/worksheets/sheet3.xml'] = self::classReferenceSheetXml($classes);
        } elseif ($role === 'guru') {
            $files['xl/worksheets/sheet3.xml'] = self::departmentReferenceSheetXml($departments);
        }

        self::writeZipArchive($path, $files);
    }

    /**
     * @return array{headers: array<int, string>, rows: array<int, array{row_number: int, data: array<string, string>, errors: array<int, string>}>, errors: array<int, string>}
     */
    public static function readXlsx(
        string $path,
        string $role,
        array $classIds = [],
        array $departmentIds = []
    ): array
    {
        $labels = self::columnLabels($role);
        $dataSheetName = self::dataSheetName($role);
        if (!is_file($path) || filesize($path) === false || filesize($path) > self::MAX_FILE_SIZE) {
            throw new InvalidArgumentException('Ukuran file maksimal 2 MB.');
        }

        try {
            $archive = new PharData($path, 0, null, Phar::ZIP);
            $workbook = self::parseXml(self::readXlsxEntry($archive, 'xl/workbook.xml'));
            $workbook->registerXPathNamespace('x', self::XLSX_MAIN_NS);
            $workbook->registerXPathNamespace('r', self::XLSX_REL_NS);
            $dataSheetRelationshipId = null;
            foreach ($workbook->xpath('//x:sheets/x:sheet') ?: [] as $sheet) {
                if ((string) $sheet['name'] === $dataSheetName) {
                    $attributes = $sheet->attributes(self::XLSX_REL_NS);
                    $dataSheetRelationshipId = (string) ($attributes['id'] ?? '');
                    break;
                }
            }
            if ($dataSheetRelationshipId === null || $dataSheetRelationshipId === '') {
                throw new InvalidArgumentException('Lembar "' . $dataSheetName . '" tidak ditemukan di file Excel.');
            }

            $relationships = self::parseXml(self::readXlsxEntry($archive, 'xl/_rels/workbook.xml.rels'));
            $relationships->registerXPathNamespace('r', 'http://schemas.openxmlformats.org/package/2006/relationships');
            $sheetTarget = null;
            foreach ($relationships->xpath('//r:Relationship') ?: [] as $relationship) {
                if ((string) $relationship['Id'] === $dataSheetRelationshipId) {
                    $sheetTarget = (string) $relationship['Target'];
                    break;
                }
            }
            if (!is_string($sheetTarget) || !preg_match('~^(?:/xl/)?worksheets/sheet[0-9]+\.xml$~', $sheetTarget)) {
                throw new InvalidArgumentException('Referensi lembar ' . $dataSheetName . ' di file Excel tidak valid.');
            }
            $sheetPath = str_starts_with($sheetTarget, '/xl/')
                ? substr($sheetTarget, 1)
                : 'xl/' . $sheetTarget;
            $worksheet = self::parseXml(self::readXlsxEntry($archive, $sheetPath));
            $worksheet->registerXPathNamespace('x', self::XLSX_MAIN_NS);
            $sharedStrings = [];
            if (isset($archive['xl/sharedStrings.xml'])) {
                $sharedStringXml = self::parseXml(self::readXlsxEntry($archive, 'xl/sharedStrings.xml'));
                $sharedStringXml->registerXPathNamespace('x', self::XLSX_MAIN_NS);
                foreach ($sharedStringXml->xpath('//x:si') ?: [] as $stringItem) {
                    $sharedStrings[] = self::xmlText($stringItem);
                }
            }
            $sheetRows = $worksheet->xpath('//x:sheetData/x:row') ?: [];
        } catch (InvalidArgumentException $exception) {
            throw $exception;
        } catch (Throwable $exception) {
            throw new InvalidArgumentException('File Excel tidak dapat dibaca. Gunakan template .xlsx yang diunduh dari halaman ini.', 0, $exception);
        }

        $rows = [];
        $headerKeys = [];
        foreach ($sheetRows as $sheetRow) {
            $sheetRow->registerXPathNamespace('x', self::XLSX_MAIN_NS);
            $rowNumber = (int) ($sheetRow['r'] ?? 0);
            $values = [];
            foreach ($sheetRow->xpath('./x:c') ?: [] as $cell) {
                $reference = (string) ($cell['r'] ?? '');
                if (!preg_match('/^([A-Z]+)[0-9]+$/', $reference, $matches)) {
                    continue;
                }
                $columnIndex = self::columnIndex($matches[1]);
                $values[$columnIndex] = self::xlsxCellValue($cell, $sharedStrings);
            }
            if ($values === []) {
                continue;
            }
            ksort($values);

            if ($rowNumber === 1) {
                $expectedLabels = array_values($labels);
                $actualLabels = [];
                for ($column = 0; $column < count($expectedLabels); $column++) {
                    $actualLabels[] = trim((string) ($values[$column] ?? ''));
                }
                if ($actualLabels !== $expectedLabels || count($values) > count($expectedLabels)) {
                    throw new InvalidArgumentException('Header kolom pada lembar "' . $dataSheetName . '" tidak sesuai template role ini.');
                }
                $headerKeys = array_keys($labels);
                continue;
            }

            if ($headerKeys === []) {
                throw new InvalidArgumentException('Header lembar "' . $dataSheetName . '" tidak ditemukan pada baris pertama.');
            }
            if (count($rows) >= self::MAX_ROWS) {
                throw new InvalidArgumentException('Maksimal ' . self::MAX_ROWS . ' akun dapat diproses sekaligus.');
            }

            $data = [];
            $errors = [];
            foreach ($headerKeys as $index => $key) {
                $data[$key] = trim((string) ($values[$index] ?? ''));
            }
            foreach ($values as $index => $value) {
                if ($index >= count($headerKeys) && trim($value) !== '') {
                    $errors[] = 'Ada data di luar kolom template.';
                    break;
                }
            }
            if (array_filter($data, static fn (string $value): bool => $value !== '') === []) {
                continue;
            }
            $rows[] = [
                'row_number' => $rowNumber,
                'data' => $data,
                'errors' => array_merge($errors, self::validateRow($data, $role, $classIds, $departmentIds)),
            ];
        }

        if ($rows === []) {
            throw new InvalidArgumentException('Tambahkan minimal satu baris akun pada lembar "' . $dataSheetName . '".');
        }

        self::markDuplicates($rows, 'username', 'Username');
        self::markDuplicates($rows, 'email', 'Email');
        if ($role === 'siswa') {
            self::markDuplicates($rows, 'nisn', 'NISN');
            self::markDuplicates($rows, 'nis', 'NIS');
        } elseif ($role === 'guru') {
            self::markDuplicates($rows, 'nip', 'NIP');
        }

        return ['headers' => array_keys($labels), 'rows' => $rows, 'errors' => []];
    }

    /**
     * @return array{headers: array<int, string>, rows: array<int, array{row_number: int, data: array<string, string>, errors: array<int, string>}>, errors: array<int, string>}
     */
    public static function readCsv(
        string $path,
        string $role,
        array $classIds = [],
        array $departmentIds = []
    ): array
    {
        $headersByRole = self::headersByRole();
        if (!isset($headersByRole[$role])) {
            throw new InvalidArgumentException('Role akun tidak valid.');
        }

        if (!is_file($path) || filesize($path) === false || filesize($path) > self::MAX_FILE_SIZE) {
            throw new InvalidArgumentException('Ukuran file maksimal 2 MB.');
        }

        $handle = fopen($path, 'rb');
        if ($handle === false) {
            throw new RuntimeException('File template tidak dapat dibaca.');
        }

        try {
            $firstLine = fgets($handle);
            if ($firstLine === false) {
                throw new InvalidArgumentException('File CSV kosong.');
            }
            $delimiter = substr_count($firstLine, ';') > substr_count($firstLine, ',') ? ';' : ',';
            rewind($handle);

            $headers = fgetcsv($handle, 0, $delimiter, '"', '');
            if (!is_array($headers)) {
                throw new InvalidArgumentException('Header file CSV tidak dapat dibaca.');
            }
            $headers[0] = preg_replace('/^\xEF\xBB\xBF/', '', (string) ($headers[0] ?? '')) ?? '';
            $headers = array_map(static fn ($header): string => strtolower(trim((string) $header)), $headers);
            $expectedHeaders = $headersByRole[$role];
            if ($headers !== $expectedHeaders) {
                throw new InvalidArgumentException(
                    'Kolom template tidak sesuai. Unduh template terbaru untuk role ini dan jangan ubah nama atau urutan kolom.'
                );
            }

            $rows = [];
            $rowNumber = 1;
            while (($values = fgetcsv($handle, 0, $delimiter, '"', '')) !== false) {
                $rowNumber++;
                if ($values === [null] || (count($values) === 1 && trim((string) $values[0]) === '')) {
                    continue;
                }
                if (count($rows) >= self::MAX_ROWS) {
                    throw new InvalidArgumentException('Maksimal ' . self::MAX_ROWS . ' akun dapat diproses sekaligus.');
                }

                $data = [];
                foreach ($expectedHeaders as $index => $header) {
                    $data[$header] = trim((string) ($values[$index] ?? ''));
                }
                $rows[] = [
                    'row_number' => $rowNumber,
                    'data' => $data,
                    'errors' => array_merge(
                        self::validateRow($data, $role, $classIds, $departmentIds),
                        count($values) > count($expectedHeaders)
                            ? ['Jumlah kolom pada baris tidak sesuai template.']
                            : []
                    ),
                ];
            }
        } finally {
            fclose($handle);
        }

        if ($rows === []) {
            throw new InvalidArgumentException('Tambahkan minimal satu baris akun setelah baris header.');
        }

        self::markDuplicates($rows, 'username', 'Username');
        self::markDuplicates($rows, 'email', 'Email');
        if ($role === 'siswa') {
            self::markDuplicates($rows, 'nisn', 'NISN');
            self::markDuplicates($rows, 'nis', 'NIS');
        } elseif ($role === 'guru') {
            self::markDuplicates($rows, 'nip', 'NIP');
        }

        return [
            'headers' => $expectedHeaders,
            'rows' => $rows,
            'errors' => [],
        ];
    }

    /**
     * @return array<string, array<int, string>>
     */
    public static function headersByRole(): array
    {
        return [
            'admin' => ['nama', 'username', 'email', 'password', 'status'],
            'siswa' => [
                'nama', 'username', 'email', 'password', 'nisn', 'nis', 'kelas_id',
                'jenis_kelamin', 'no_hp', 'alamat', 'nama_orang_tua', 'no_hp_orang_tua', 'status',
            ],
            'guru' => [
                'nama', 'nip', 'username', 'email', 'password', 'jenis_kelamin', 'no_hp',
                'alamat', 'jurusan_id', 'kuota_bimbingan', 'status_bimbingan', 'status',
            ],
        ];
    }

    /**
     * @param array<int, array{row_number: int, data: array<string, string>, errors?: array<int, string>}> $rows
     * @return array<int, array{row_number: int, data: array<string, string>, errors: array<int, string>}>
     */
    public static function validateRows(
        array $rows,
        string $role,
        array $classIds = [],
        array $departmentIds = []
    ): array
    {
        self::columnLabels($role);
        foreach ($rows as $index => $row) {
            $data = $row['data'] ?? null;
            if (!is_array($data)) {
                throw new InvalidArgumentException('Data baris pratinjau tidak valid.');
            }
            $rows[$index]['errors'] = self::validateRow($data, $role, $classIds, $departmentIds);
        }

        self::markDuplicates($rows, 'username', 'Username');
        self::markDuplicates($rows, 'email', 'Email');
        if ($role === 'siswa') {
            self::markDuplicates($rows, 'nisn', 'NISN');
            self::markDuplicates($rows, 'nis', 'NIS');
        } elseif ($role === 'guru') {
            self::markDuplicates($rows, 'nip', 'NIP');
        }

        return $rows;
    }

    private static function contentTypesXml(bool $hasClassSheet): string
    {
        $overrides = '<Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/>'
            . '<Override PartName="/xl/worksheets/sheet1.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>'
            . '<Override PartName="/xl/worksheets/sheet2.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>'
            . '<Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/>'
            . '<Override PartName="/xl/theme/theme1.xml" ContentType="application/vnd.openxmlformats-officedocument.theme+xml"/>'
            . '<Override PartName="/xl/tables/table1.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.table+xml"/>';
        if ($hasClassSheet) {
            $overrides .= '<Override PartName="/xl/worksheets/sheet3.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>';
        }

        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">'
            . '<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>'
            . '<Default Extension="xml" ContentType="application/xml"/>'
            . $overrides
            . '</Types>';
    }

    private static function rootRelationshipsXml(): string
    {
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
            . '<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/>'
            . '</Relationships>';
    }

    private static function workbookXml(array $sheetNames): string
    {
        $sheets = '';
        foreach ($sheetNames as $index => $name) {
            $sheets .= '<sheet name="' . self::xmlEscape($name) . '" sheetId="' . ($index + 1)
                . '" r:id="rId' . ($index + 1) . '"/>';
        }

        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<workbook xmlns="' . self::XLSX_MAIN_NS . '" xmlns:r="' . self::XLSX_REL_NS . '">'
            . '<bookViews><workbookView activeTab="1"/></bookViews><sheets>' . $sheets . '</sheets>'
            . '<calcPr calcId="191029"/></workbook>';
    }

    private static function workbookRelationshipsXml(int $sheetCount): string
    {
        $relationships = '';
        for ($index = 1; $index <= $sheetCount; $index++) {
            $relationships .= '<Relationship Id="rId' . $index
                . '" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet'
                . $index . '.xml"/>';
        }
        $relationships .= '<Relationship Id="rId' . ($sheetCount + 1)
            . '" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" Target="styles.xml"/>'
            . '<Relationship Id="rId' . ($sheetCount + 2)
            . '" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/theme" Target="theme/theme1.xml"/>';

        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
            . $relationships . '</Relationships>';
    }

    private static function stylesXml(): string
    {
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<styleSheet xmlns="' . self::XLSX_MAIN_NS . '">'
            . '<fonts count="2"><font><name val="Calibri"/><sz val="11"/></font><font><name val="Calibri"/><b/><color rgb="FFFFFFFF"/><sz val="11"/></font></fonts>'
            . '<fills count="3"><fill><patternFill patternType="none"/></fill><fill><patternFill patternType="gray125"/></fill><fill><patternFill patternType="solid"><fgColor rgb="FF176B8B"/><bgColor indexed="64"/></patternFill></fill></fills>'
            . '<borders count="2"><border><left/><right/><top/><bottom/><diagonal/></border><border><left/><right/><top/><bottom style="thin"><color rgb="FFD7E2EA"/></bottom><diagonal/></border></borders>'
            . '<cellStyleXfs count="1"><xf numFmtId="0" fontId="0" fillId="0" borderId="0"/></cellStyleXfs>'
            . '<cellXfs count="2"><xf numFmtId="0" fontId="0" fillId="0" borderId="0" xfId="0"/>'
            . '<xf numFmtId="0" fontId="1" fillId="2" borderId="1" xfId="0" applyFont="1" applyFill="1" applyBorder="1" applyAlignment="1"><alignment vertical="center" wrapText="1"/></xf></cellXfs>'
            . '<cellStyles count="1"><cellStyle name="Normal" xfId="0" builtinId="0"/></cellStyles>'
            . '</styleSheet>';
    }

    private static function themeXml(): string
    {
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<a:theme xmlns:a="http://schemas.openxmlformats.org/drawingml/2006/main" name="E-PKL">'
            . '<a:themeElements><a:clrScheme name="E-PKL">'
            . '<a:dk1><a:sysClr val="windowText" lastClr="000000"/></a:dk1>'
            . '<a:lt1><a:sysClr val="window" lastClr="FFFFFF"/></a:lt1>'
            . '<a:dk2><a:srgbClr val="1F497D"/></a:dk2><a:lt2><a:srgbClr val="EEECE1"/></a:lt2>'
            . '<a:accent1><a:srgbClr val="176B8B"/></a:accent1><a:accent2><a:srgbClr val="24B7C5"/></a:accent2>'
            . '<a:accent3><a:srgbClr val="4472C4"/></a:accent3><a:accent4><a:srgbClr val="70AD47"/></a:accent4>'
            . '<a:accent5><a:srgbClr val="ED7D31"/></a:accent5><a:accent6><a:srgbClr val="A5A5A5"/></a:accent6>'
            . '<a:hlink><a:srgbClr val="0563C1"/></a:hlink><a:folHlink><a:srgbClr val="954F72"/></a:folHlink>'
            . '</a:clrScheme><a:fontScheme name="E-PKL">'
            . '<a:majorFont><a:latin typeface="Arial"/><a:ea typeface=""/><a:cs typeface=""/></a:majorFont>'
            . '<a:minorFont><a:latin typeface="Calibri"/><a:ea typeface=""/><a:cs typeface=""/></a:minorFont>'
            . '</a:fontScheme><a:fmtScheme name="E-PKL">'
            . '<a:fillStyleLst><a:solidFill><a:schemeClr val="phClr"/></a:solidFill>'
            . '<a:gradFill rotWithShape="1"><a:gsLst><a:gs pos="0"><a:schemeClr val="phClr"><a:lumMod val="110000"/><a:satMod val="105000"/></a:schemeClr></a:gs>'
            . '<a:gs pos="100000"><a:schemeClr val="phClr"><a:lumMod val="100000"/></a:schemeClr></a:gs></a:gsLst><a:lin ang="0" scaled="1"/></a:gradFill>'
            . '<a:gradFill rotWithShape="1"><a:gsLst><a:gs pos="0"><a:schemeClr val="phClr"><a:lumMod val="105000"/><a:satMod val="105000"/></a:schemeClr></a:gs>'
            . '<a:gs pos="100000"><a:schemeClr val="phClr"><a:lumMod val="95000"/></a:schemeClr></a:gs></a:gsLst><a:lin ang="0" scaled="1"/></a:gradFill></a:fillStyleLst>'
            . '<a:lnStyleLst><a:ln w="6350" cap="flat" cmpd="sng" algn="ctr"><a:solidFill><a:schemeClr val="phClr"/></a:solidFill><a:prstDash val="solid"/><a:miter lim="800000"/></a:ln>'
            . '<a:ln w="12700" cap="flat" cmpd="sng" algn="ctr"><a:solidFill><a:schemeClr val="phClr"/></a:solidFill><a:prstDash val="solid"/><a:miter lim="800000"/></a:ln>'
            . '<a:ln w="19050" cap="flat" cmpd="sng" algn="ctr"><a:solidFill><a:schemeClr val="phClr"/></a:solidFill><a:prstDash val="solid"/><a:miter lim="800000"/></a:ln></a:lnStyleLst>'
            . '<a:effectStyleLst><a:effectStyle><a:effectLst/></a:effectStyle><a:effectStyle><a:effectLst/></a:effectStyle><a:effectStyle><a:effectLst/></a:effectStyle></a:effectStyleLst>'
            . '<a:bgFillStyleLst><a:solidFill><a:schemeClr val="phClr"/></a:solidFill>'
            . '<a:solidFill><a:schemeClr val="phClr"><a:tint val="95000"/><a:satMod val="170000"/></a:schemeClr></a:solidFill>'
            . '<a:solidFill><a:schemeClr val="phClr"><a:tint val="90000"/><a:satMod val="150000"/></a:schemeClr></a:solidFill></a:bgFillStyleLst>'
            . '</a:fmtScheme></a:themeElements><a:objectDefaults/><a:extraClrSchemeLst/></a:theme>';
    }

    private static function instructionsSheetXml(string $role, array $labels, bool $hasClassSheet): string
    {
        $roleLabel = ['admin' => 'Administrator', 'siswa' => 'Siswa', 'guru' => 'Guru'][$role];
        $dataSheetName = self::dataSheetName($role);
        $rows = [
            ['Template Pembuatan Akun Massal - ' . $roleLabel],
            [],
            ['LANGKAH', 'PETUNJUK'],
            ['1', 'Isi seluruh data akun dan biodata pada lembar ' . $dataSheetName . ', satu akun untuk setiap baris. Jangan mengubah judul kolom.'],
            ['2', 'Kolom yang tidak diwajibkan oleh form boleh dikosongkan. Kolom lainnya harus diisi.'],
            ['3', 'Password awal minimal 8 karakter dan wajib dibagikan dengan aman kepada pemilik akun.'],
            ['4', 'Simpan buku kerja dalam format .xlsx, lalu unggah file tersebut pada halaman pembuatan akun massal.'],
            ['5', 'Periksa pratinjau dan perbaiki semua baris yang ditandai sebelum menekan tombol Generate.'],
        ];
        if ($role === 'admin') {
            $rows[] = ['6', 'Status yang diperbolehkan: aktif, nonaktif, atau ditangguhkan.'];
        } elseif ($role === 'siswa') {
            $rows[] = ['6', 'Gunakan nilai L atau P untuk Jenis Kelamin. ID Kelas beserta jurusannya tersedia pada lembar Referensi Kelas.'];
            $rows[] = ['7', 'NISN, NIS, dan nomor telepon sebaiknya diisi sebagai teks agar angka nol di depan tidak hilang.'];
        } else {
            $rows[] = ['6', 'Status akun dan status bimbingan: aktif atau nonaktif. Gunakan nilai L atau P untuk Jenis Kelamin.'];
            $rows[] = ['7', 'ID Jurusan tersedia pada lembar Referensi Jurusan. NIP dan nomor telepon sebaiknya diisi sebagai teks.'];
        }
        if ($hasClassSheet) {
            if ($role === 'siswa') {
                $rows[] = ['8', 'Email pemulihan wajib diisi. Isi ID Kelas menggunakan daftar pada lembar Referensi Kelas.'];
            } else {
                $rows[] = ['8', 'Email pemulihan wajib diisi.'];
            }
        }
        $rows[] = [];
        $rows[] = ['KOLOM', 'KETERANGAN'];
        foreach ($labels as $key => $label) {
            $description = match ($key) {
                'nama' => 'Nama lengkap pemilik akun.',
                'username' => match ($role) {
                    'siswa' => 'Username untuk login; gunakan NISN bila sesuai.',
                    'guru' => 'Username untuk login; gunakan NIP bila sesuai.',
                    default => 'Username unik untuk login.',
                },
                'email' => $role === 'admin' ? 'Email pemulihan; boleh dikosongkan.' : 'Email aktif untuk pemulihan kata sandi.',
                'password' => 'Password awal, minimal 8 karakter.',
                'kelas_id' => 'Nomor ID kelas dari lembar Referensi Kelas; jurusan mengikuti kelas yang dipilih.',
                'jurusan_id' => 'Nomor ID jurusan dari lembar Referensi Jurusan; opsional.',
                'nisn' => 'NISN unik siswa; wajib.',
                'nis' => 'NIS siswa; opsional dan harus unik bila diisi.',
                'jenis_kelamin' => 'Gunakan L atau P.',
                'no_hp' => 'Nomor kontak; wajib untuk siswa dan opsional untuk guru.',
                'nama_orang_tua' => 'Nama orang tua/wali siswa; opsional.',
                'no_hp_orang_tua' => 'Nomor telepon orang tua/wali; opsional.',
                'alamat' => 'Alamat siswa/guru; opsional.',
                'nip' => 'NIP/NUPTK guru; opsional dan unik bila diisi.',
                'kuota_bimbingan' => 'Angka 0 sampai 100; boleh dikosongkan untuk nilai awal 0.',
                'status_bimbingan' => 'Status bimbingan guru; aktif atau nonaktif.',
                'status' => 'Nilai status awal akun.',
                default => '',
            };
            $rows[] = [$label, $description];
        }

        return self::simpleWorksheetXml($rows, [24, 100], true);
    }

    private static function dataSheetXml(array $labels): string
    {
        $columns = count($labels);
        $lastColumn = self::columnLetters($columns - 1);
        $headerCells = [];
        foreach (array_values($labels) as $index => $label) {
            $headerCells[] = self::inlineCell(self::columnLetters($index) . '1', $label, 1);
        }
        $widths = array_map(
            static fn (string $key): int => match ($key) {
                'nama' => 28,
                'nip' => 20,
                'username' => 24,
                'email' => 34,
                'password' => 24,
                'kelas_id' => 14,
                'jurusan_id' => 14,
                'jenis_kelamin' => 20,
                'no_hp' => 22,
                'no_hp_orang_tua' => 27,
                'nama_orang_tua' => 28,
                'alamat' => 42,
                'kuota_bimbingan' => 24,
                'status', 'status_bimbingan' => 34,
                default => 20,
            },
            array_keys($labels)
        );
        $columnXml = '';
        foreach ($widths as $index => $width) {
            $columnXml .= '<col min="' . ($index + 1) . '" max="' . ($index + 1) . '" width="' . $width . '" customWidth="1"/>';
        }

        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<worksheet xmlns="' . self::XLSX_MAIN_NS . '" xmlns:r="' . self::XLSX_REL_NS . '">'
            . '<dimension ref="A1:' . $lastColumn . (self::MAX_ROWS + 1) . '"/>'
            . '<sheetViews><sheetView workbookViewId="0" tabSelected="1"><pane ySplit="1" topLeftCell="A2" activePane="bottomLeft" state="frozen"/><selection pane="bottomLeft" activeCell="A2" sqref="A2"/></sheetView></sheetViews>'
            . '<sheetFormatPr defaultRowHeight="20"/><cols>' . $columnXml . '</cols>'
            . '<sheetData><row r="1" ht="32" customHeight="1">' . implode('', $headerCells) . '</row></sheetData>'
            . '<tableParts count="1"><tablePart r:id="rId1"/></tableParts></worksheet>';
    }

    private static function dataSheetRelationshipsXml(): string
    {
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
            . '<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/table" Target="../tables/table1.xml"/>'
            . '</Relationships>';
    }

    private static function tableXml(array $labels): string
    {
        $lastColumn = self::columnLetters(count($labels) - 1);
        $columns = '';
        foreach (array_values($labels) as $index => $label) {
            $columns .= '<tableColumn id="' . ($index + 1) . '" name="' . self::xmlEscape($label) . '"/>';
        }
        $range = 'A1:' . $lastColumn . (self::MAX_ROWS + 1);

        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<table xmlns="' . self::XLSX_MAIN_NS . '" id="1" name="TabelDataAkun" displayName="TabelDataAkun" ref="' . $range . '" totalsRowShown="0">'
            . '<autoFilter ref="' . $range . '"/><tableColumns count="' . count($labels) . '">' . $columns . '</tableColumns>'
            . '<tableStyleInfo name="TableStyleMedium2" showFirstColumn="0" showLastColumn="0" showRowStripes="1" showColumnStripes="0"/>'
            . '</table>';
    }

    private static function classReferenceSheetXml(array $classes): string
    {
        $rows = [['ID Kelas', 'Nama Kelas', 'Jurusan (Kode - Nama)']];
        foreach ($classes as $class) {
            if (is_array($class)) {
                $department = is_array($class['jurusan'] ?? null) ? $class['jurusan'] : [];
                $departmentCode = trim((string) ($department['kode'] ?? ''));
                $departmentName = trim((string) ($department['nama'] ?? ''));
                $departmentLabel = $departmentCode !== ''
                    ? $departmentCode . ' - ' . $departmentName
                    : $departmentName;
                $rows[] = [
                    (string) ($class['id'] ?? ''),
                    (string) ($class['nama'] ?? ''),
                    $departmentLabel,
                ];
            }
        }

        return self::simpleWorksheetXml($rows, [18, 42, 42], true);
    }

    private static function departmentReferenceSheetXml(array $departments): string
    {
        $rows = [['ID Jurusan', 'Kode', 'Nama Jurusan']];
        foreach ($departments as $department) {
            if (is_array($department)) {
                $rows[] = [
                    (string) ($department['id'] ?? ''),
                    (string) ($department['kode'] ?? ''),
                    (string) ($department['nama'] ?? ''),
                ];
            }
        }

        return self::simpleWorksheetXml($rows, [18, 18, 42], true);
    }

    private static function simpleWorksheetXml(array $rows, array $widths, bool $headerRow): string
    {
        $xmlRows = [];
        foreach ($rows as $rowIndex => $values) {
            if ($values === []) {
                continue;
            }
            $rowNumber = $rowIndex + 1;
            $cells = [];
            foreach ($values as $columnIndex => $value) {
                $style = $headerRow && ($rowIndex === 0 || $values[0] === 'LANGKAH' || $values[0] === 'KOLOM')
                    ? 1
                    : 0;
                $cells[] = self::inlineCell(self::columnLetters($columnIndex) . $rowNumber, (string) $value, $style);
            }
            $xmlRows[] = '<row r="' . $rowNumber . '">' . implode('', $cells) . '</row>';
        }
        $maxColumns = max(1, count($widths));
        $columns = '';
        foreach ($widths as $index => $width) {
            $columns .= '<col min="' . ($index + 1) . '" max="' . ($index + 1) . '" width="' . $width . '" customWidth="1"/>';
        }

        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<worksheet xmlns="' . self::XLSX_MAIN_NS . '"><dimension ref="A1:' . self::columnLetters($maxColumns - 1) . max(1, count($rows)) . '"/>'
            . '<sheetViews><sheetView workbookViewId="0"/></sheetViews><sheetFormatPr defaultRowHeight="22"/>'
            . '<cols>' . $columns . '</cols><sheetData>' . implode('', $xmlRows) . '</sheetData></worksheet>';
    }

    private static function inlineCell(string $reference, string $value, int $style = 0): string
    {
        return '<c r="' . $reference . '" t="inlineStr" s="' . $style . '"><is><t xml:space="preserve">'
            . self::xmlEscape($value) . '</t></is></c>';
    }

    private static function xmlEscape(string $value): string
    {
        return htmlspecialchars($value, ENT_XML1 | ENT_QUOTES, 'UTF-8');
    }

    private static function columnLetters(int $index): string
    {
        $letters = '';
        for ($number = $index + 1; $number > 0; $number = intdiv($number - 1, 26)) {
            $letters = chr(65 + (($number - 1) % 26)) . $letters;
        }

        return $letters;
    }

    private static function columnIndex(string $letters): int
    {
        $index = 0;
        foreach (str_split($letters) as $letter) {
            $index = ($index * 26) + ord($letter) - 64;
        }

        return $index - 1;
    }

    private static function parseXml(string $xml): SimpleXMLElement
    {
        if (stripos($xml, '<!DOCTYPE') !== false) {
            throw new InvalidArgumentException('File Excel mengandung deklarasi XML yang tidak diizinkan.');
        }
        $parsed = simplexml_load_string($xml, SimpleXMLElement::class, LIBXML_NONET | LIBXML_NOBLANKS | LIBXML_COMPACT);
        if (!$parsed instanceof SimpleXMLElement) {
            throw new InvalidArgumentException('Struktur XML pada file Excel tidak valid.');
        }

        return $parsed;
    }

    private static function readXlsxEntry(PharData $archive, string $path): string
    {
        if (!isset($archive[$path])) {
            throw new InvalidArgumentException('Bagian wajib file Excel tidak ditemukan: ' . $path);
        }
        $entry = $archive[$path];
        if (!($entry instanceof PharFileInfo)) {
            throw new InvalidArgumentException('Bagian file Excel tidak dapat dibaca.');
        }
        if ($entry->getSize() > self::XLSX_MAX_XML_SIZE) {
            throw new InvalidArgumentException('Ukuran data di dalam file Excel melebihi batas.');
        }

        return $entry->getContent();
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
            $centralDirectorySize = strlen($centralDirectory);
            self::writeAll($output, pack(
                'VvvvvVVv',
                0x06054b50,
                0,
                0,
                count($files),
                count($files),
                $centralDirectorySize,
                $centralDirectoryOffset,
                0
            ));
        } finally {
            fclose($output);
        }
    }

    /**
     * @param resource $output
     */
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

    private static function xmlText(SimpleXMLElement $node): string
    {
        $node->registerXPathNamespace('x', self::XLSX_MAIN_NS);
        $text = '';
        foreach ($node->xpath('.//x:t') ?: [] as $textNode) {
            $text .= (string) $textNode;
        }

        return $text;
    }

    private static function xlsxCellValue(SimpleXMLElement $cell, array $sharedStrings): string
    {
        $cell->registerXPathNamespace('x', self::XLSX_MAIN_NS);
        $type = (string) ($cell['t'] ?? '');
        if ($type === 'inlineStr') {
            $inline = $cell->xpath('./x:is');

            return isset($inline[0]) ? self::xmlText($inline[0]) : '';
        }
        $value = $cell->xpath('./x:v');
        if (!isset($value[0])) {
            return '';
        }
        if ($type === 's') {
            $index = (int) $value[0];
            return $sharedStrings[$index] ?? '';
        }

        return (string) $value[0];
    }

    private static function validateRow(
        array $data,
        string $role,
        array $classIds,
        array $departmentIds = []
    ): array
    {
        $errors = [];
        $name = $data['nama'] ?? '';
        $username = $data['username'] ?? '';
        $email = $data['email'] ?? '';
        $password = $data['password'] ?? '';
        $status = strtolower($data['status'] ?? '');
        $usernameMax = ['admin' => 60, 'siswa' => 20, 'guru' => 30][$role];
        $allowedStatuses = $role === 'admin'
            ? ['aktif', 'nonaktif', 'ditangguhkan']
            : ['aktif', 'nonaktif'];

        if ($name === '' || mb_strlen($name) > 120) {
            $errors[] = 'Nama wajib diisi dan maksimal 120 karakter.';
        }
        if ($username === '' || mb_strlen($username) > $usernameMax) {
            $errors[] = 'Username wajib diisi dan maksimal ' . $usernameMax . ' karakter.';
        }
        if ($role !== 'admin' && $email === '') {
            $errors[] = 'Email wajib diisi untuk akun ' . $role . '.';
        }
        if ($email !== '' && (!filter_var($email, FILTER_VALIDATE_EMAIL) || mb_strlen($email) > 150)) {
            $errors[] = 'Email tidak valid atau melebihi 150 karakter.';
        }
        if (mb_strlen($password) < 8 || mb_strlen($password) > 255) {
            $errors[] = 'Password wajib diisi dengan panjang 8-255 karakter.';
        }
        if (!in_array($status, $allowedStatuses, true)) {
            $errors[] = 'Status harus salah satu dari: ' . implode(', ', $allowedStatuses) . '.';
        }

        if ($role === 'siswa') {
            $nisn = $data['nisn'] ?? '';
            $nis = $data['nis'] ?? '';
            $gender = strtoupper($data['jenis_kelamin'] ?? '');
            $phone = $data['no_hp'] ?? '';
            if ($nisn === '' || mb_strlen($nisn) > 20) {
                $errors[] = 'NISN wajib diisi dan maksimal 20 karakter.';
            }
            if ($nis !== '' && mb_strlen($nis) > 30) {
                $errors[] = 'NIS maksimal 30 karakter.';
            }
            if (!in_array($gender, ['L', 'P'], true)) {
                $errors[] = 'Jenis kelamin wajib diisi dengan L atau P.';
            }
            if ($phone === '' || mb_strlen($phone) > 25) {
                $errors[] = 'Nomor kontak siswa wajib diisi dan maksimal 25 karakter.';
            }
            if (mb_strlen($data['alamat'] ?? '') > 5000) {
                $errors[] = 'Alamat siswa maksimal 5000 karakter.';
            }
            if (mb_strlen($data['nama_orang_tua'] ?? '') > 120) {
                $errors[] = 'Nama orang tua/wali maksimal 120 karakter.';
            }
            if (mb_strlen($data['no_hp_orang_tua'] ?? '') > 25) {
                $errors[] = 'Nomor telepon orang tua/wali maksimal 25 karakter.';
            }
            $classId = $data['kelas_id'] ?? '';
            if ($classIds !== [] && $classId === '') {
                $errors[] = 'Kelas wajib dipilih karena data kelas tersedia.';
            } elseif (
                $classId !== ''
                && (!ctype_digit($classId) || ($classIds !== [] && !in_array((int) $classId, $classIds, true)))
            ) {
                $errors[] = 'ID kelas tidak ditemukan. Gunakan ID dari daftar kelas.';
            }
        } elseif ($role === 'guru') {
            $nip = $data['nip'] ?? '';
            $gender = strtoupper($data['jenis_kelamin'] ?? '');
            $departmentId = $data['jurusan_id'] ?? '';
            $quota = $data['kuota_bimbingan'] ?? '';
            $guidanceStatus = strtolower($data['status_bimbingan'] ?? '');
            if ($nip !== '' && mb_strlen($nip) > 30) {
                $errors[] = 'NIP/NUPTK maksimal 30 karakter.';
            }
            if ($gender !== '' && !in_array($gender, ['L', 'P'], true)) {
                $errors[] = 'Jenis kelamin harus L atau P.';
            }
            if (mb_strlen($data['no_hp'] ?? '') > 25) {
                $errors[] = 'Nomor kontak guru maksimal 25 karakter.';
            }
            if (mb_strlen($data['alamat'] ?? '') > 5000) {
                $errors[] = 'Alamat guru maksimal 5000 karakter.';
            }
            if (
                $departmentId !== ''
                && (!ctype_digit($departmentId)
                    || ($departmentIds !== [] && !in_array((int) $departmentId, $departmentIds, true)))
            ) {
                $errors[] = 'ID jurusan tidak ditemukan. Gunakan ID dari daftar jurusan.';
            }
            if ($quota !== '' && filter_var($quota, FILTER_VALIDATE_INT, ['options' => ['min_range' => 0, 'max_range' => 100]]) === false) {
                $errors[] = 'Kuota bimbingan harus berupa angka 0 sampai 100.';
            }
            if ($guidanceStatus !== '' && !in_array($guidanceStatus, ['aktif', 'nonaktif'], true)) {
                $errors[] = 'Status bimbingan harus aktif atau nonaktif.';
            }
        }

        return $errors;
    }

    private static function markDuplicates(array &$rows, string $field, string $label): void
    {
        $seen = [];
        foreach ($rows as $index => $row) {
            $value = strtolower(trim($row['data'][$field] ?? ''));
            if ($value === '') {
                continue;
            }
            if (isset($seen[$value])) {
                $rows[$index]['errors'][] = $label . ' duplikat pada file (juga ada di baris ' . $seen[$value]['row_number'] . ').';
                $rows[$seen[$value]['index']]['errors'][] = $label . ' duplikat pada file (juga ada di baris ' . $row['row_number'] . ').';
                continue;
            }
            $seen[$value] = ['index' => $index, 'row_number' => $row['row_number']];
        }
    }
}
