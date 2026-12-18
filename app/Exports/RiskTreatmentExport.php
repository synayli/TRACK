<?php

namespace App\Exports;

use App\Models\RiskTreatment;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Conditional;
use PhpOffice\PhpSpreadsheet\Style\ConditionalFormatting\ConditionalDataBar;
use PhpOffice\PhpSpreadsheet\Style\ConditionalFormatting\ConditionalFormatValueObject;

class RiskTreatmentExport
{
    public static function generateExcel(int $companyId, int $yearId): string
    {
        $spreadsheet = new Spreadsheet();
        $sheet = $spreadsheet->getActiveSheet();

        $sheet->setTitle('Risk Treatment Plan');

        // Exact RTP table headers
        $headers = [
            'Risk ID',
            'Risk Level',
            'Treatment Activity',
            'Risk Owner (Person in Charge)',
            'Target Completion Date',
            'Progress (%)',
            'Implementation Status',
            'Issue Status',
            'Action / Resolution',
            'Revised Target Date',
            'Evidence / Reference',
            'Remarks / Follow-up',
            'Days Remaining',
            'Schedule Status',
            'Residual Risk',
        ];

        $sheet->fromArray($headers, null, 'A1');

        // Retrieve all records belonging to the logged-in company
        $risks = RiskTreatment::query()
            ->where('company_id', $companyId)
            ->where('implementation_year_id', $yearId)
            ->with('assignee')
            ->orderBy('id')
            ->get();

        $today = now()->startOfDay();

        $rows = $risks->map(function ($risk) use ($today) {
            $targetDate = $risk->target_date;
            $revisedDate = $risk->revised_target_date;

            $effectiveDate = $revisedDate ?: $targetDate;

            $daysRemaining = $effectiveDate
                ? (int) $today->diffInDays(
                    \Carbon\Carbon::parse($effectiveDate)->startOfDay(),
                    false
                )
                : null;

            $status = ucwords(str_replace('_', ' ', $risk->status));

            if ($status === 'Closed') {
                $scheduleStatus = 'Completed';
            } elseif ($daysRemaining === null) {
                $scheduleStatus = 'No Target Date';
            } elseif ($daysRemaining < 0) {
                $scheduleStatus = 'Overdue';
            } else {
                $scheduleStatus = 'On Track';
            }

            // Export numeric progress only.
            $progress = $risk->progress ?? 0;

            // Combine existing remarks with the written progress update.
            $remarks = collect([
                $risk->remarks,
                $risk->progress_remarks,
            ])
                ->filter(fn ($value) => filled($value))
                ->unique()
                ->implode("\n");

            return [
                $risk->risk_id,
                ucfirst(str_replace('_', ' ', $risk->risk_level)),
                $risk->description,
                $risk->assignee?->name ?? $risk->risk_owner_name,
                $targetDate ? \Carbon\Carbon::parse($targetDate)->format('d-M-Y') : null,
                $progress,
                $status,
                $risk->issue_status
                    ? ucwords(str_replace('_', ' ', $risk->issue_status))
                    : null,
                $risk->action_resolution,
                $revisedDate
                    ? \Carbon\Carbon::parse($revisedDate)->format('d-M-Y')
                    : null,
                $risk->evidence_reference,
                $remarks,
                $daysRemaining,
                $scheduleStatus,
                $risk->residual_risk
                    ? ucwords(str_replace('_', ' ', $risk->residual_risk))
                    : null,
            ];
        })->all();

        if (! empty($rows)) {
            $sheet->fromArray($rows, null, 'A2');

            foreach ($rows as $index => $row) {
                $sheet->setCellValueExplicit(
                    'F' . ($index + 2),
                    (float) ($row[5] ?? 0),
                    \PhpOffice\PhpSpreadsheet\Cell\DataType::TYPE_NUMERIC
                );
            }
        }

        $lastRow = max(2, $sheet->getHighestRow());
        $lastColumn = 'O';

        // General font and alignment
        $sheet->getStyle("A1:{$lastColumn}{$lastRow}")
            ->getFont()
            ->setName('Carlito')
            ->setSize(10);

        $sheet->getStyle("A1:{$lastColumn}{$lastRow}")
            ->getAlignment()
            ->setVertical(Alignment::VERTICAL_CENTER)
            ->setWrapText(true);

        // Header styling
        $sheet->getStyle("A1:{$lastColumn}1")->applyFromArray([
            'font' => [
                'bold' => true,
                'color' => ['argb' => 'FFFFFFFF'],
                'size' => 10,
            ],
            'fill' => [
                'fillType' => Fill::FILL_SOLID,
                'startColor' => ['argb' => 'FF19395F'],
            ],
            'alignment' => [
                'horizontal' => Alignment::HORIZONTAL_CENTER,
                'vertical' => Alignment::VERTICAL_CENTER,
                'wrapText' => true,
            ],
            'borders' => [
                'bottom' => [
                    'borderStyle' => Border::BORDER_MEDIUM,
                    'color' => ['argb' => 'FF159A91'],
                ],
            ],
        ]);

        $sheet->getRowDimension(1)->setRowHeight(30);

        // Alternating row colours and borders
        for ($row = 2; $row <= $lastRow; $row++) {
            $background = $row % 2 === 0
                ? 'FFB4D6E3'
                : 'FFE7E7E7';

            $sheet->getStyle("A{$row}:{$lastColumn}{$row}")
                ->applyFromArray([
                    'fill' => [
                        'fillType' => Fill::FILL_SOLID,
                        'startColor' => ['argb' => $background],
                    ],
                    'borders' => [
                        'allBorders' => [
                            'borderStyle' => Border::BORDER_THIN,
                            'color' => ['argb' => 'FFD0D0D0'],
                        ],
                    ],
                ]);

            $sheet->getRowDimension($row)->setRowHeight(-1);
        }

        // Centre important columns
        foreach (['A', 'B', 'E', 'F', 'G', 'H', 'K', 'M', 'N', 'O'] as $column) {
            $sheet->getStyle("{$column}2:{$column}{$lastRow}")
                ->getAlignment()
                ->setHorizontal(Alignment::HORIZONTAL_CENTER);
        }

        // Numeric progress formatting
        $sheet->getStyle("F2:F{$lastRow}")
            ->getFont()
            ->setBold(true);

        $sheet->getStyle("F2:F{$lastRow}")
            ->getNumberFormat()
            ->setFormatCode('0"%"');

        // Purple progress bars (hide when progress is 100%)
        $conditional = new Conditional();

        $conditional->setConditionType(
            Conditional::CONDITION_DATABAR
        );

        $dataBar = new ConditionalDataBar();

        $dataBar
            ->setMinimumConditionalFormatValueObject(
                new ConditionalFormatValueObject('num', '0')
            )
            ->setMaximumConditionalFormatValueObject(
                new ConditionalFormatValueObject('num', '100')
            )
            ->setColor('FF8064A2')
            ->setShowValue(true);

        $conditional->setDataBar($dataBar);

        $sheet->getStyle("F2:F{$lastRow}")
            ->setConditionalStyles([$conditional]);

        // Soft implementation status colours (column G)
        for ($row = 2; $row <= $lastRow; $row++) {
            $status = $sheet->getCell("G{$row}")->getValue();

            $styles = match ($status) {
                'Closed' => [
                    'fill' => 'FFDCEFE2',
                    'font' => 'FF17643A',
                ],
                'In Progress' => [
                    'fill' => 'FFFFF0CC',
                    'font' => 'FF805B00',
                ],
                'Not Started' => [
                    'fill' => 'FFE8EDF2',
                    'font' => 'FF526170',
                ],
                'Pending Verification' => [
                    'fill' => 'FFDDEAF7',
                    'font' => 'FF245A91',
                ],
                'On Hold' => [
                    'fill' => 'FFFFE8D6',
                    'font' => 'FF9A4D0B',
                ],
                default => null,
            };

            if ($styles) {
                $sheet->getStyle("G{$row}")->applyFromArray([
                    'fill' => [
                        'fillType' => Fill::FILL_SOLID,
                        'startColor' => ['argb' => $styles['fill']],
                    ],
                    'font' => [
                        'bold' => true,
                        'color' => ['argb' => $styles['font']],
                    ],
                ]);
            }
        }

        // Column widths
        $widths = [
            'A' => 12,
            'B' => 14,
            'C' => 45,
            'D' => 25,
            'E' => 18,
            'F' => 25,
            'G' => 22,
            'H' => 16,
            'I' => 30,
            'J' => 20,
            'K' => 22,
            'L' => 30,
            'M' => 16,
            'N' => 16,
            'O' => 18,
        ];

        foreach ($widths as $column => $width) {
            $sheet->getColumnDimension($column)->setWidth($width);
        }

        // Keep header visible while scrolling
        $sheet->freezePane('A2');

        // Enable Excel filters
        $sheet->setAutoFilter("A1:{$lastColumn}{$lastRow}");

        // Page layout
        $sheet->getPageSetup()
            ->setOrientation(
                \PhpOffice\PhpSpreadsheet\Worksheet\PageSetup::ORIENTATION_LANDSCAPE
            );

        $sheet->getPageSetup()
            ->setFitToWidth(1)
            ->setFitToHeight(0);

        $sheet->getPageSetup()->setFitToPage(true);

        $filePath = storage_path(
            'app/risk-treatment-plan-' . now()->format('Ymd-His') . '.xlsx'
        );

        $writer = new Xlsx($spreadsheet);
        $writer->save($filePath);

        $spreadsheet->disconnectWorksheets();

        return $filePath;
    }
}
