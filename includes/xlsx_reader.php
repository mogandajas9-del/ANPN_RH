<?php
/** Lecteur XLSX minimal utilisé par l’import des agents sans dépendance externe. */

define('XLSX_READER_DEFAULT_DATE_BASE', 1900);

class SimpleXlsxReader
{
    public static function parseFile(string $filePath): array
    {
        if (!file_exists($filePath) || !is_readable($filePath)) {
            throw new RuntimeException('Fichier XLSX introuvable ou illisible.');
        }

        $zip = new ZipArchive();
        if ($zip->open($filePath) !== true) {
            throw new RuntimeException('Impossible d’ouvrir le fichier XLSX.');
        }

        $sharedStrings = self::getSharedStrings($zip);
        $sheetPath = self::getFirstSheetPath($zip);
        $rows = self::getSheetData($zip, $sheetPath, $sharedStrings);
        $zip->close();

        return $rows;
    }

    private static function getSharedStrings(ZipArchive $zip): array
    {
        $strings = [];
        $path = 'xl/sharedStrings.xml';
        if (!$zip->locateName($path)) {
            return $strings;
        }

        $xml = simplexml_load_string($zip->getFromName($path));
        if (!$xml) {
            return $strings;
        }

        foreach ($xml->si as $si) {
            $value = '';
            if (isset($si->t)) {
                $value = (string)$si->t;
            } else {
                foreach ($si->r as $run) {
                    $value .= (string)$run->t;
                }
            }
            $strings[] = $value;
        }

        return $strings;
    }

    private static function getFirstSheetPath(ZipArchive $zip): string
    {
        $workbook = simplexml_load_string($zip->getFromName('xl/workbook.xml'));
        if (!$workbook) {
            throw new RuntimeException('Fichier workbook XLSX invalide.');
        }

        $relationships = simplexml_load_string($zip->getFromName('xl/_rels/workbook.xml.rels'));
        if (!$relationships) {
            throw new RuntimeException('Relations du workbook XLSX introuvables.');
        }

        $sheetId = null;
        $relationshipId = null;
        foreach ($workbook->sheets->sheet as $sheet) {
            $sheetId = (string)$sheet['sheetId'];
            $relationshipId = (string)$sheet['{http://schemas.openxmlformats.org/officeDocument/2006/relationships}id'];
            break;
        }

        if ($relationshipId === null) {
            throw new RuntimeException('Impossible de récupérer la première feuille XLSX.');
        }

        foreach ($relationships->Relationship as $rel) {
            if ((string)$rel['Id'] === $relationshipId) {
                return 'xl/' . ltrim((string)$rel['Target'], '/');
            }
        }

        throw new RuntimeException('Chemin de feuille XLSX introuvable.');
    }

    private static function getSheetData(ZipArchive $zip, string $sheetPath, array $sharedStrings): array
    {
        $xml = simplexml_load_string($zip->getFromName($sheetPath));
        if (!$xml) {
            throw new RuntimeException('Feuille XLSX invalide.');
        }

        $data = [];
        foreach ($xml->sheetData->row as $row) {
            $rowData = [];
            foreach ($row->c as $cell) {
                $cellValue = self::extractCellValue($cell, $sharedStrings);
                $columnIndex = self::columnIndexFromReference((string)$cell['r']);
                $rowData[$columnIndex] = $cellValue;
            }
            if ($rowData) {
                ksort($rowData, SORT_NUMERIC);
                $data[] = array_values($rowData);
            }
        }

        return $data;
    }

    private static function extractCellValue(SimpleXMLElement $cell, array $sharedStrings)
    {
        $value = isset($cell->v) ? (string)$cell->v : '';
        $type = (string)$cell['t'];

        if ($type === 's') {
            return $sharedStrings[(int)$value] ?? '';
        }

        if ($type === 'b') {
            return $value === '1' ? 'TRUE' : 'FALSE';
        }

        return $value;
    }

    private static function columnIndexFromReference(string $reference): int
    {
        $column = preg_replace('/\d+/', '', $reference);
        $index = 0;
        $length = strlen($column);
        for ($i = 0; $i < $length; $i++) {
            $index = $index * 26 + (ord($column[$i]) - ord('A') + 1);
        }
        return $index - 1;
    }
}
