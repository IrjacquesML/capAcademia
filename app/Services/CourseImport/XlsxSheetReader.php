<?php

namespace App\Services\CourseImport;

use DOMDocument;
use DOMElement;
use InvalidArgumentException;
use ZipArchive;

/**
 * Lecteur minimal de la PREMIÈRE feuille d'un classeur Excel .xlsx (valeurs uniquement, sans formules).
 *
 * Un .xlsx est une archive ZIP de fichiers XML : on lit les chaînes partagées puis les cellules,
 * sans dépendance supplémentaire. Protégé contre les « bombes ZIP » et le chargement d'entités externes.
 */
class XlsxSheetReader
{
    /** Taille décompressée maximale des fichiers XML lus (anti bombe ZIP). */
    private const MAX_UNCOMPRESSED_BYTES = 50 * 1024 * 1024;

    private const REL_NS = 'http://schemas.openxmlformats.org/officeDocument/2006/relationships';

    /**
     * @return list<list<string>> lignes de la feuille, cellules vides comprises (complétées par '')
     */
    public function rows(string $path): array
    {
        $zip = new ZipArchive;
        if ($zip->open($path, ZipArchive::RDONLY) !== true) {
            throw new InvalidArgumentException('Le classeur Excel est illisible (archive .xlsx invalide).');
        }

        try {
            $shared = $this->sharedStrings($zip);
            $sheet = $this->read($zip, $this->firstSheetPath($zip));
            if ($sheet === null) {
                throw new InvalidArgumentException('Le classeur Excel ne contient aucune feuille lisible.');
            }

            return $this->cells($sheet, $shared);
        } finally {
            $zip->close();
        }
    }

    private function firstSheetPath(ZipArchive $zip): string
    {
        $workbook = $this->read($zip, 'xl/workbook.xml');
        $rels = $this->read($zip, 'xl/_rels/workbook.xml.rels');
        $sheet = $workbook?->getElementsByTagName('sheet')->item(0);

        if ($sheet instanceof DOMElement && $rels !== null) {
            $id = $sheet->getAttributeNS(self::REL_NS, 'id');
            foreach ($rels->getElementsByTagName('Relationship') as $rel) {
                if ($rel instanceof DOMElement && $rel->getAttribute('Id') === $id) {
                    $target = ltrim($rel->getAttribute('Target'), '/');

                    return str_starts_with($target, 'xl/') ? $target : 'xl/'.$target;
                }
            }
        }

        return 'xl/worksheets/sheet1.xml';
    }

    /**
     * @return list<string>
     */
    private function sharedStrings(ZipArchive $zip): array
    {
        $doc = $this->read($zip, 'xl/sharedStrings.xml');
        if ($doc === null) {
            return [];
        }

        $strings = [];
        foreach ($doc->getElementsByTagName('si') as $si) {
            // Texte enrichi : plusieurs <t> dans des <r>, on les concatène.
            $text = '';
            foreach ($si->getElementsByTagName('t') as $t) {
                $text .= $t->textContent;
            }
            $strings[] = $text;
        }

        return $strings;
    }

    /**
     * @param  list<string>  $shared
     * @return list<list<string>>
     */
    private function cells(DOMDocument $sheet, array $shared): array
    {
        $rows = [];

        foreach ($sheet->getElementsByTagName('row') as $row) {
            $values = [];

            foreach ($row->getElementsByTagName('c') as $cell) {
                if (! $cell instanceof DOMElement) {
                    continue;
                }

                // « C12 » → colonne 2 (0-based) : les cellules vides sont absentes du XML.
                $index = $this->columnIndex($cell->getAttribute('r'), count($values));
                $values = array_pad($values, $index, '');
                $values[$index] = $this->cellValue($cell, $shared);
            }

            $rows[] = $values;
        }

        $width = $rows === [] ? 0 : max(array_map('count', $rows));

        return array_map(fn (array $r): array => array_pad($r, $width, ''), $rows);
    }

    /**
     * @param  list<string>  $shared
     */
    private function cellValue(DOMElement $cell, array $shared): string
    {
        $type = $cell->getAttribute('t');

        if ($type === 'inlineStr') {
            $text = '';
            foreach ($cell->getElementsByTagName('t') as $t) {
                $text .= $t->textContent;
            }

            return $text;
        }

        $value = $cell->getElementsByTagName('v')->item(0)?->textContent ?? '';

        return match ($type) {
            's' => $shared[(int) $value] ?? '',
            'b' => $value === '1' ? 'VRAI' : 'FAUX',
            default => $value,
        };
    }

    private function columnIndex(string $reference, int $fallback): int
    {
        if (! preg_match('/^([A-Z]+)\d*$/', strtoupper($reference), $m)) {
            return $fallback;
        }

        $index = 0;
        foreach (str_split($m[1]) as $letter) {
            $index = $index * 26 + (ord($letter) - 64);
        }

        return $index - 1;
    }

    private function read(ZipArchive $zip, string $name): ?DOMDocument
    {
        $stat = $zip->statName($name);
        if ($stat === false) {
            return null;
        }

        if ($stat['size'] > self::MAX_UNCOMPRESSED_BYTES) {
            throw new InvalidArgumentException('Le classeur Excel est trop volumineux une fois décompressé.');
        }

        $xml = $zip->getFromName($name);
        if (! is_string($xml) || $xml === '') {
            return null;
        }

        $doc = new DOMDocument;
        // LIBXML_NONET : aucun accès réseau ; pas de LIBXML_NOENT → les entités externes ne sont pas résolues (XXE).
        if (! @$doc->loadXML($xml, LIBXML_NONET | LIBXML_COMPACT)) {
            throw new InvalidArgumentException('Le classeur Excel contient un fichier XML invalide.');
        }

        return $doc;
    }
}
