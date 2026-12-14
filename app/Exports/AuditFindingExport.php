<?php

namespace App\Exports;

use Illuminate\Support\Collection;
use Illuminate\Support\Carbon;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use ZipArchive;
use RuntimeException;

class AuditFindingExport
{
    public static function generateExcel(
        string $auditType,
        Collection $findings
    ): string {
        if (!in_array($auditType, ['internal', 'external'], true)) {
            throw new RuntimeException('Invalid audit type.');
        }

        $templatePath = storage_path(
            "app/templates/audit-findings-{$auditType}-template.xlsx"
        );

        if (!file_exists($templatePath)) {
            throw new RuntimeException('Excel template not found.');
        }

        $spreadsheet = IOFactory::load($templatePath);

        if ($auditType === 'internal') {
            self::fillWorksheet(
                $spreadsheet->getSheetByName('NC'),
                $findings->where('finding_category', 'nc')->values(),
                'nc'
            );

            self::fillWorksheet(
                $spreadsheet->getSheetByName('OFI'),
                $findings->where('finding_category', 'ofi')->values(),
                'ofi'
            );
        } else {
            self::fillWorksheet(
                $spreadsheet->getSheetByName('OFI'),
                $findings->where('finding_category', 'ofi')->values(),
                'external'
            );
        }

        $outputPath = tempnam(sys_get_temp_dir(), 'track_audit_');
        $finalPath = $outputPath . '.xlsx';

        rename($outputPath, $finalPath);

        $writer = new Xlsx($spreadsheet);
        $writer->save($finalPath);

        $spreadsheet->disconnectWorksheets();

        return $finalPath;
    }

    private static function fillWorksheet(
        $sheet,
        Collection $findings,
        string $category
    ): void {
        if (!$sheet) {
            throw new RuntimeException('Required worksheet not found.');
        }

        // Keep only the columns required for this report.
        $lastColumn = match ($category) {
            'nc' => 9,
            'ofi' => 6,
            'external' => 7,
        };

        // Insert a new No. column before Clause.
        $sheet->insertNewColumnBefore('A', 1);

        $currentLastColumn = Coordinate::columnIndexFromString(
            $sheet->getHighestColumn()
        );

        if ($currentLastColumn > $lastColumn) {
            $sheet->removeColumn(
                Coordinate::stringFromColumnIndex($lastColumn + 1),
                $currentLastColumn - $lastColumn
            );
        }

        // Remove the empty second row.
        // The column headings move from row 3 to row 2.
        $sheet->removeRow(2, 1);
        $sheet->setCellValue('A2', 'No.');
        $sheet->duplicateStyle($sheet->getStyle('B2'), 'A2');
        $sheet->getColumnDimension('A')->setWidth(6);
        $sheet->getStyle('A2:A' . $sheet->getHighestRow())
            ->getAlignment()
            ->setHorizontal('center')
            ->setVertical('top');

        $firstDataRow = 3;
        $lastTemplateRow = $sheet->getHighestRow();

        // Clear existing sample records but preserve their formatting.
        for ($row = $firstDataRow; $row <= $lastTemplateRow; $row++) {
            for ($column = 1; $column <= $lastColumn; $column++) {
                $sheet->setCellValue(
                    Coordinate::stringFromColumnIndex($column) . $row,
                    null
                );
            }
        }

        foreach ($findings as $index => $finding) {
            $row = $firstDataRow + $index;
            $sheet->setCellValue("A{$row}", $index + 1);

            // Copy the original sample row formatting when more rows are needed.
            if ($row > $lastTemplateRow) {
                $sourceRange = "A{$firstDataRow}:"
                    . Coordinate::stringFromColumnIndex($lastColumn)
                    . $firstDataRow;

                $targetRange = "A{$row}:"
                    . Coordinate::stringFromColumnIndex($lastColumn)
                    . $row;

                $sheet->duplicateStyle(
                    $sheet->getStyle($sourceRange),
                    $targetRange
                );

                $sheet->getRowDimension($row)->setRowHeight(30);
            }

            $actions = $finding->actions;

            $correctives = $finding->correctives
                ->pluck('corrective')
                ->filter()
                ->values()
                ->all();

            $assignees = $finding->assignees
                ->pluck('person_in_charge')
                ->filter()
                ->values()
                ->all();

            $actionPlans = $actions
                ->pluck('action_plan')
                ->filter()
                ->values()
                ->all();

            $completionDates = $actions
                ->map(fn ($action) => self::formatDate($action->completion_date))
                ->all();

            $sheet->setCellValue("B{$row}", $finding->clause);
            $sheet->setCellValue("C{$row}", $finding->description);

            if ($category === 'nc') {
                $sheet->setCellValue("D{$row}", $finding->auditor);

                $sheet->setCellValue(
                    "E{$row}",
                    self::formatList(
                        $finding->root_cause_analysis
                            ? [$finding->root_cause_analysis]
                            : []
                    )
                );

                $sheet->setCellValue("F{$row}", self::formatList($correctives));
                $sheet->setCellValue("G{$row}", self::formatList($actionPlans));
                $sheet->setCellValue("H{$row}", self::formatList($assignees));

                $sheet->setCellValue(
                    "I{$row}",
                    implode("\n", $completionDates)
                );
            } else {
                $sheet->setCellValue("D{$row}", self::formatList($actionPlans));
                $sheet->setCellValue("E{$row}", self::formatList($assignees));

                $sheet->setCellValue(
                    "F{$row}",
                    implode("\n", $completionDates)
                );

                // External template has an additional Remarks column.
                if ($category === 'external') {
                    $remarks = $actions
                        ->pluck('remarks')
                        ->filter()
                        ->values()
                        ->all();

                    $sheet->setCellValue(
                        "G{$row}",
                        self::formatList($remarks)
                    );
                }
            }

        }

        // Copy the exact cell formatting from Clause to No.
        $lastDataRow = $firstDataRow + $findings->count() - 1;

        for ($row = 2; $row <= $lastDataRow; $row++) {
            $sheet->duplicateStyle(
                $sheet->getStyle("B{$row}"),
                "A{$row}"
            );
        }

        // Keep No. centred and aligned to the top.
        $sheet->getStyle("A2:A{$lastDataRow}")
            ->getAlignment()
            ->setHorizontal('center')
            ->setVertical('top');

        // Automatically adjust row height based on cell content.
        $lastDataRow = $firstDataRow + $findings->count() - 1;

        for ($row = $firstDataRow; $row <= $lastDataRow; $row++) {
            $sheet->getRowDimension($row)->setRowHeight(-1);

            for ($column = 1; $column <= $lastColumn; $column++) {
                $cell = $sheet->getCell(
                    Coordinate::stringFromColumnIndex($column) . $row
                );

                $cell->getStyle()->getAlignment()->setWrapText(true);
            }
        }

        // Remove unused template rows.
        if ($lastTemplateRow > $lastDataRow) {
            $sheet->removeRow(
                $lastDataRow + 1,
                $lastTemplateRow - $lastDataRow
            );
        }

        // Apply borders to the entire populated table.
        $borderLastRow = max(2, $lastDataRow);
        $lastColumnLetter = Coordinate::stringFromColumnIndex($lastColumn);

        $sheet->getStyle("A2:{$lastColumnLetter}{$borderLastRow}")
            ->applyFromArray([
                'borders' => [
                    'allBorders' => [
                        'borderStyle' => \PhpOffice\PhpSpreadsheet\Style\Border::BORDER_THIN,
                        'color' => ['argb' => 'FF000000'],
                    ],
                ],
            ]);
    }

    private static function formatList(array $items): string
    {
        $items = array_values(array_filter(
            $items,
            fn ($item) => trim((string) $item) !== ''
        ));

        if (count($items) > 1) {
            return implode("\n", array_map(
                fn ($item, $index) => ($index + 1) . '. ' . $item,
                $items,
                array_keys($items)
            ));
        }

        return $items[0] ?? '';
    }

    private static function formatDate($date): string
    {
        if (!$date) {
            return '';
        }

        return Carbon::parse($date)->format('j/m/Y');
    }

    
    public static function generateZip(Collection $findings, string $companyName): string
    {
        $zipPath = tempnam(sys_get_temp_dir(), 'track_audit_zip_');

        if ($zipPath === false) {
            throw new RuntimeException('Unable to create temporary ZIP file.');
        }

        unlink($zipPath);
        $zipPath .= '.zip';

        $zip = new ZipArchive();

        if ($zip->open($zipPath, ZipArchive::CREATE) !== true) {
            throw new RuntimeException('Unable to create ZIP file.');
        }

        $internalPath = self::generateExcel(
            'internal',
            $findings->where('audit_type', 'internal')->values()
        );

        $externalPath = self::generateExcel(
            'external',
            $findings->where('audit_type', 'external')->values()
        );

        $zip->addFile(
            $internalPath,
            "Internal Audit Findings - {$companyName}.xlsx"
        );

        $zip->addFile(
            $externalPath,
            "External Audit Findings - {$companyName}.xlsx"
        );

        $zip->close();

        @unlink($internalPath);
        @unlink($externalPath);

        return $zipPath;
    }

}
