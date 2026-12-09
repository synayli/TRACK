<?php

namespace App\Imports;

use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Shared\Date as ExcelDate;
use PhpOffice\PhpSpreadsheet\RichText\RichText;
use RuntimeException;
use Throwable;

class RiskTreatmentImport
{
    private const HEADERS = [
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

    private const PREVIOUS_HEADERS = [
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
    ];

    private const LEGACY_HEADERS = [
        'Risk ID',
        'Risk Level',
        'Treatment Activity',
        'Risk Owner (Person in Charge)',
        'Target Completion Date',
        'Progress (%)',
        'Implementation Status',
        'Issue Status',
        'Issue / Blocker',
        'Action / Resolution',
        'Revised Target Date',
        'Evidence / Reference',
        'Remarks / Follow-up',
        'Days Remaining',
        'Schedule Status',
    ];

    private const LEGACY_WITH_RESIDUAL_HEADERS = [
        'Risk ID',
        'Risk Level',
        'Treatment Activity',
        'Risk Owner (Person in Charge)',
        'Target Completion Date',
        'Progress (%)',
        'Implementation Status',
        'Issue Status',
        'Issue / Blocker',
        'Action / Resolution',
        'Revised Target Date',
        'Evidence / Reference',
        'Remarks / Follow-up',
        'Days Remaining',
        'Schedule Status',
        'Residual Risk',
    ];

    public function getWorksheetNames(string $filePath): array
    {
        $spreadsheet = IOFactory::load($filePath);

        try {
            return $spreadsheet->getSheetNames();
        } finally {
            $spreadsheet->disconnectWorksheets();
        }
    }

    public function validateWorksheets(string $filePath): void
    {
        $spreadsheet = IOFactory::load($filePath);

        try {
            $worksheet = $spreadsheet->getSheet(0);
            $actualHeaders = [];

            foreach (range('A', 'P') as $column) {
                $header = $this->normalizeText(
                    $worksheet->getCell($column . '1')->getValue()
                );

                if ($header !== '') {
                    $actualHeaders[] = $header;
                }
            }

            if (
                $actualHeaders !== self::HEADERS &&
                $actualHeaders !== self::PREVIOUS_HEADERS &&
                $actualHeaders !== self::LEGACY_HEADERS &&
                $actualHeaders !== self::LEGACY_WITH_RESIDUAL_HEADERS
            ) {
                throw new RuntimeException(
                    'The Excel headers do not match the expected Risk Treatment Plan export format. Please use the exported RTP Excel template.'
                );
            }
        } finally {
            $spreadsheet->disconnectWorksheets();
        }
    }

    public function readRows(string $filePath): array
    {
        $spreadsheet = IOFactory::load($filePath);

        try {
            $worksheet = $spreadsheet->getSheet(0);
            $highestRow = $worksheet->getHighestDataRow();

            // Map Excel column letters to their header names.
            $columnByHeader = [];

            foreach (range('A', 'P') as $column) {
                $header = $this->normalizeText(
                    $worksheet->getCell($column . '1')->getValue()
                );

                if ($header !== '') {
                    $columnByHeader[$header] = $column;
                }
            }

            $rows = [];

            for ($row = 2; $row <= $highestRow; $row++) {
                $getValue = function (string $header) use (
                    $columnByHeader,
                    $worksheet,
                    $row
                ) {
                    if (!isset($columnByHeader[$header])) {
                        return null;
                    }

                    $column = $columnByHeader[$header];
                    $cell = $worksheet->getCell($column . $row);
                    $value = $cell->getValue();

                    if (
                        $header === 'Progress (%)' &&
                        is_numeric($value) &&
                        str_contains(
                            $worksheet->getStyle($cell->getCoordinate())
                                ->getNumberFormat()
                                ->getFormatCode(),
                            '%'
                        ) &&
                        (float) $value <= 1
                    ) {
                        $value = (float) $value * 100;
                    }

                    return $this->normalizeCellValue($value);
                };

                $riskId = $getValue('Risk ID');
                $riskLevel = $getValue('Risk Level');
                $description = $getValue('Treatment Activity');
                $riskOwner = $getValue('Risk Owner (Person in Charge)');
                $targetDate = $getValue('Target Completion Date');
                $progress = $getValue('Progress (%)');
                $status = $getValue('Implementation Status');
                $issueStatus = $getValue('Issue Status');
                $actionResolution = $getValue('Action / Resolution');
                $revisedTargetDate = $getValue('Revised Target Date');
                $evidenceReference = $getValue('Evidence / Reference');
                $remarks = $getValue('Remarks / Follow-up');
                $residualRisk = $getValue('Residual Risk');

                // Ignore rows without actual RTP data.
                $importableValues = [
                    $riskId,
                    $riskLevel,
                    $description,
                    $riskOwner,
                    $targetDate,
                    $progress,
                    $status,
                    $issueStatus,
                    $actionResolution,
                    $revisedTargetDate,
                    $evidenceReference,
                    $remarks,
                ];

                if (count(array_filter(
                    $importableValues,
                    fn ($value) => $value !== null && $value !== ''
                )) === 0) {
                    continue;
                }

                $rows[] = [
                    'excel_row' => $row,
                    'risk_id' => $riskId,
                    'risk_level' => $riskLevel,
                    'description' => $description,
                    'risk_owner' => $riskOwner,
                    'target_date' => $this->normalizeDate($targetDate),
                    'progress_value' => $progress,
                    'status' => $status,
                    'issue_status' => $issueStatus,
                    'action_resolution' => $actionResolution,
                    'revised_target_date' => $this->normalizeDate($revisedTargetDate),
                    'evidence_reference' => $evidenceReference,
                    'remarks' => $remarks,
                    'residual_risk' => $residualRisk,

                    // Calculated/export-only columns.
                    'days_remaining' => $getValue('Days Remaining'),
                    'schedule_status' => $getValue('Schedule Status'),
                ];
            }

            return $rows;
        } finally {
            $spreadsheet->disconnectWorksheets();
        }
    }

    private function normalizeCellValue(mixed $value): mixed
    {
        if ($value instanceof RichText) {
            return trim($value->getPlainText());
        }

        if (is_string($value)) {
            return trim($value);
        }

        return $value;
    }

    private function normalizeText(mixed $value): string
    {
        $value = $this->normalizeCellValue($value);

        return is_scalar($value) ? trim((string) $value) : '';
    }

    private function normalizeDate(mixed $value): ?string
    {
        if ($value === null || $value === '') {
            return null;
        }

        $originalValue = $value;

        try {
            // Convert native Excel date serial numbers.
            if (is_numeric($value)) {
                return ExcelDate::excelToDateTimeObject((float) $value)
                    ->format('Y-m-d');
            }

            $value = trim((string) $value);

            foreach (['!d-M-Y', '!d-m-Y', '!Y-m-d', '!d/m/Y', '!j-M-Y'] as $format) {
                $date = \DateTime::createFromFormat($format, $value);

                if ($date !== false && $date->format(substr($format, 1)) === $value) {
                    return $date->format('Y-m-d');
                }
            }

            // Preserve invalid dates so validation can flag them.
            return $value;

        } catch (Throwable) {
            return is_scalar($originalValue)
                ? (string) $originalValue
                : null;
        }
    }
}
