<?php

require __DIR__ . '/vendor/autoload.php';

$book = \PhpOffice\PhpSpreadsheet\IOFactory::load(
    __DIR__ . '/storage/app/templates/audit-findings-internal-template.xlsx'
);

foreach ($book->getAllSheets() as $sheet) {
    echo "\nSHEET: " . $sheet->getTitle() . "\n";

    for ($row = 1; $row <= $sheet->getHighestRow(); $row++) {
        echo "Row {$row}: ";

        for ($column = 1; $column <= \PhpOffice\PhpSpreadsheet\Cell\Coordinate::columnIndexFromString($sheet->getHighestColumn()); $column++) {
            $cell = $sheet->getCell(\PhpOffice\PhpSpreadsheet\Cell\Coordinate::stringFromColumnIndex($column) . $row);
            echo "[" . $cell->getCoordinate() . ": " . $cell->getValue() . "] ";
        }

        echo "\n";
    }
}

$book->disconnectWorksheets();


