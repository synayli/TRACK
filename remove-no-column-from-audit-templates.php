<?php

require 'vendor/autoload.php';

$files = [
    'storage/app/templates/audit-findings-internal-template.xlsx',
    'storage/app/templates/audit-findings-external-template.xlsx',
];

foreach ($files as $file) {
    $spreadsheet = \PhpOffice\PhpSpreadsheet\IOFactory::load($file);

    foreach ($spreadsheet->getAllSheets() as $sheet) {
        $sheet->removeColumn('A');
    }

    $writer = \PhpOffice\PhpSpreadsheet\IOFactory::createWriter($spreadsheet, 'Xlsx');
    $writer->save($file);

    $spreadsheet->disconnectWorksheets();

    echo "Updated: {$file}" . PHP_EOL;
}
