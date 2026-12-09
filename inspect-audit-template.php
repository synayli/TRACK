<?php

require 'vendor/autoload.php';

$files = [
    'storage/app/templates/audit-findings-internal-template.xlsx',
    'storage/app/templates/audit-findings-external-template.xlsx',
];

foreach ($files as $file) {
    echo PHP_EOL . 'FILE: ' . $file . PHP_EOL;

    $spreadsheet = \PhpOffice\PhpSpreadsheet\IOFactory::load($file);

    foreach ($spreadsheet->getAllSheets() as $sheet) {
        echo PHP_EOL . 'SHEET: ' . $sheet->getTitle() . PHP_EOL;

        for ($column = 1; $column <= 9; $column++) {
            $cell = \PhpOffice\PhpSpreadsheet\Cell\Coordinate::stringFromColumnIndex($column) . '3';
            echo $cell . ': ' . $sheet->getCell($cell)->getValue() . PHP_EOL;
        }
    }

    $spreadsheet->disconnectWorksheets();
}
