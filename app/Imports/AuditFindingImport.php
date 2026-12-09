<?php

namespace App\Imports;

use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\RichText\RichText;
use PhpOffice\PhpSpreadsheet\Shared\Date as ExcelDate;
use RuntimeException;

class AuditFindingImport
{
    /**
     * Read worksheet names from an Excel file.
     */
    public static function getWorksheetNames(string $filePath): array
    {
        if (!is_file($filePath)) {
            throw new RuntimeException('The uploaded Excel file could not be found.');
        }

        $spreadsheet = IOFactory::load($filePath);

        try {
            return $spreadsheet->getSheetNames();
        } finally {
            $spreadsheet->disconnectWorksheets();
        }
    }

    /**
     * Check whether the workbook has the required worksheets.
     */
    public static function validateWorksheets(
        array $sheetNames,
        string $auditType
    ): void {
        if (!in_array($auditType, ['internal', 'external'], true)) {
            throw new RuntimeException('Invalid audit type selected.');
        }

        $requiredSheets = $auditType === 'internal'
            ? ['NC', 'OFI']
            : ['OFI'];

        foreach ($requiredSheets as $requiredSheet) {
            if (!in_array($requiredSheet, $sheetNames, true)) {
                throw new RuntimeException(
                    "The Excel file is missing the required worksheet: {$requiredSheet}."
                );
            }
        }
    }

    /**
     * Read and organise finding rows from the workbook.
     */
    public static function readRows(
        string $filePath,
        string $auditType
    ): array {
        if (!is_file($filePath)) {
            throw new RuntimeException('The uploaded Excel file could not be found.');
        }

        $spreadsheet = IOFactory::load($filePath);

        try {
            $sheetNames = $spreadsheet->getSheetNames();

            self::validateWorksheets($sheetNames, $auditType);

            $requiredSheets = $auditType === 'internal'
                ? ['NC', 'OFI']
                : ['OFI'];

            $results = [];

            foreach ($requiredSheets as $sheetName) {
                $worksheet = $spreadsheet->getSheetByName($sheetName);

                if (!$worksheet) {
                    continue;
                }

                $category = strtolower($sheetName);
                $headerRow = null;

                // Find the actual column heading row.
                for ($row = 1; $row <= $worksheet->getHighestRow(); $row++) {
                    $clauseColumn = ($auditType === 'external' && $category === 'ofi')
                        ? 'B'
                        : 'A';

                    $descriptionColumn = ($auditType === 'external' && $category === 'ofi')
                        ? 'C'
                        : 'B';

                    $clause = strtolower(trim((string) $worksheet->getCell("{$clauseColumn}{$row}")->getValue()));
                    $description = strtolower(trim((string) $worksheet->getCell("{$descriptionColumn}{$row}")->getValue()));

                    if ($clause === 'clause' && $description === 'description') {
                        $headerRow = $row;
                        break;
                    }
                }

                if (!$headerRow) {
                    throw new RuntimeException(
                        "Could not find the column headings in the {$sheetName} worksheet."
                    );
                }

                $lastColumn = $category === 'nc'
                    ? 'H'
                    : ($auditType === 'external' ? 'F' : 'E');

                // Read rows after the column headings.
                for (
                    $row = $headerRow + 1;
                    $row <= $worksheet->getHighestRow();
                    $row++
                ) {
                    $values = [];

                    foreach (range('A', $lastColumn) as $column) {
                        $values[$column] = self::normalizeCellValue(
                            $worksheet->getCell("{$column}{$row}")->getValue()
                        );
                    }

                    // Skip completely empty rows.
                    $hasData = false;

                    foreach ($values as $value) {
                        if (trim((string) $value) !== '') {
                            $hasData = true;
                            break;
                        }
                    }

                    if (!$hasData) {
                        continue;
                    }

                    $get = fn (string $column) => $values[$column] ?? null;

                    $finding = [
                        'sheet' => $sheetName,
                        'category' => $category,
                        'excel_row' => $row,
                        'clause' => $get('A'),
                        'description' => $get('B'),
                        'auditor' => null,
                        'root_cause_analysis' => null,
                        'correctives' => [],
                        'action_plans' => [],
                        'assignees' => [],
                        'completion_dates' => [],
                        'remarks' => [],
                    ];

                    // Extract auditor information included in external audit descriptions.
                    if ($auditType === 'external') {
                        $description = (string) ($finding['description'] ?? '');

                        if (preg_match('/(?:^|\R)\s*Auditor\s*:\s*(.+?)\s*$/isu', $description, $matches)) {
                            $finding['auditor'] = trim($matches[1]);

                            $finding['description'] = trim(
                                preg_replace('/(?:^|\R)\s*Auditor\s*:\s*.+?\s*$/isu', '', $description)
                            );
                        }
                    }

                    if ($category === 'nc') {
                        $finding['auditor'] = $get('C');
                        $finding['root_cause_analysis'] = $get('D');
                        $finding['correctives'] = self::splitList($get('E'));
                        $finding['action_plans'] = self::keepCellAsSingleItem($get('F'));
                        $finding['assignees'] = self::splitList($get('G'));
                        $finding['completion_dates'] = self::splitList($get('H'));
                   } else {
                        if ($auditType === 'external') {
                            $finding['clause'] = $get('B');
                            $finding['description'] = $get('C');
                            $finding['action_plans'] = self::keepCellAsSingleItem($get('D'));
                            $finding['assignees'] = self::splitList($get('E'));
                            $finding['completion_dates'] = self::splitList($get('F'));
                        } else {
                            $finding['action_plans'] = self::keepCellAsSingleItem($get('C'));
                            $finding['assignees'] = self::splitList($get('D'));
                            $finding['completion_dates'] = self::splitList($get('E'));
                        }
                    }

                    // Keep original dates and prepare normalized dates for importing.
                    $finding['normalized_completion_dates'] = array_map(
                        fn ($date) => self::normalizeDate($date),
                        $finding['completion_dates']
                    );

                    $results[] = $finding;
                }
            }

            return $results;
        } finally {
            $spreadsheet->disconnectWorksheets();
        }
    }

    /* Convert Excel cell values into usable plain text where necessary. */
    private static function normalizeCellValue($value)
    {
        if ($value instanceof RichText) {
            return $value->getPlainText();
        }

        return $value;
    }

    /* Convert Excel date values into Y-m-d format. */
    private static function normalizeDate($value): ?string
    {
        if ($value === null || trim((string) $value) === '') {
            return null;
        }

        if (is_numeric($value)) {
            return ExcelDate::excelToDateTimeObject((float) $value)
                ->format('Y-m-d');
        }

        $date = \DateTime::createFromFormat('!j/n/Y', trim((string) $value));

        if ($date !== false) {
            return $date->format('Y-m-d');
        }

        $date = \DateTime::createFromFormat('!j/n/y', trim((string) $value));

        if ($date !== false) {
            return $date->format('Y-m-d');
        }

        return null;
    }

    /* Split multiline Excel cells into individual values. */
    private static function splitList($value): array
    {
        if ($value === null || trim((string) $value) === '') {
            return [];
        }

        // Keep Excel date serial numbers as numbers.
        if (is_numeric($value)) {
            return [$value];
        }

        $items = preg_split('/\R/u', trim((string) $value));

        $items = array_map(function ($item) {
            return trim(
                preg_replace('/^\s*\d+\s*[.)\-]\s*/u', '', $item)
            );
        }, $items);

        return array_values(array_filter(
            $items,
            fn ($item) => $item !== ''
        ));
    }

    /**
     * Keep the entire Excel cell as one action-plan record.
     */
    private static function keepCellAsSingleItem($value): array
    {
        if ($value === null || trim((string) $value) === '') {
            return [];
        }

        return [trim((string) $value)];
    }
}
