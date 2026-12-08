<?php

namespace App\Services;

use Carbon\Carbon;
use DOMDocument;
use DOMElement;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\File;
use RuntimeException;
use ZipArchive;

class PerjadinBankTransferExcelExporter
{
    private const NS = 'http://schemas.openxmlformats.org/spreadsheetml/2006/main';

    public const TRANSFER_HEADING = 'PEMINDAH BUKUAN DARI REKENING 0601017254 BEND 03 PENG DIKNAS PROV.MU';

    public const CLEARING_HEADING = 'DAFTAR KLIRING 0603402054 A.N VIVI IRIYANTI';

    public function export(Collection $groups, array $options = []): string
    {
        $template = json_decode(File::get(resource_path('excel/payment-bank.json')), true, flags: JSON_THROW_ON_ERROR);
        $template = $this->fitBankColumn($template, $groups);
        $document = new DOMDocument('1.0', 'UTF-8');
        $sheet = $document->createElementNS(self::NS, 'worksheet');
        $sheet->setAttributeNS('http://www.w3.org/2000/xmlns/', 'xmlns:r', 'http://schemas.openxmlformats.org/officeDocument/2006/relationships');
        $document->appendChild($sheet);
        $views = $document->createElement('sheetViews');
        $view = $document->createElement('sheetView');
        $view->setAttribute('workbookViewId', '0');
        $view->setAttribute('showGridLines', '0');
        $views->appendChild($view);
        $sheet->appendChild($views);
        $format = $document->createElement('sheetFormatPr');
        $format->setAttribute('defaultRowHeight', '18.75');
        $sheet->appendChild($format);
        $this->appendXml($sheet, $template['columns']);
        $data = $document->createElement('sheetData');
        $sheet->appendChild($data);
        $merges = ['A7:I7'];
        for ($row = 1; $row <= 9; $row++) {
            $overrides = $row === 7 ? ['A' => $options['heading'] ?? self::TRANSFER_HEADING] : [];
            $this->appendRow($data, $template, $row, $row, $overrides);
        }

        $entries = $groups->flatMap(function ($group) use ($options) {
            return $group['entries']->map(function ($entry) use ($group, $options) {
                $recipient = $options['recipients'][$entry->id] ?? [];

                return ['entry' => $entry, 'purpose' => $group['paymentGroup']->purpose, 'options' => $recipient];
            });
        });
        [$clearing, $ordinary] = $entries->partition(fn ($row) => (bool) ($row['options']['clearing'] ?? false));
        $next = 10;
        $sequence = 1;
        $totals = [];
        foreach ([$ordinary, $clearing] as $section => $recipients) {
            if ($section === 1) {
                $this->appendRow($data, $template, 44, $next++);
                $this->appendRow($data, $template, 45, $next, ['A' => $options['clearing_heading'] ?? self::CLEARING_HEADING]);
                $merges[] = 'A'.$next.':I'.$next;
                $next++;
            }
            $first = $next;
            $grossTotal = 0;
            $feeTotal = 0;
            foreach ($recipients as $recipient) {
                $entry = $recipient['entry'];
                $gross = (int) $entry->grand_total;
                $fee = (int) ($recipient['options']['bank_deduction'] ?? 0);
                if ($fee < 0 || $fee > $gross) {
                    throw new RuntimeException('Potongan bank tidak boleh negatif atau melebihi bruto.');
                }
                $values = [
                    'A' => $sequence++,
                    'B' => $entry->employee?->bank_account_name ?: $entry->executor_name,
                    'C' => $entry->employee?->bank_account_number ?? '',
                    'D' => $entry->employee?->bank_name ?? '',
                    'E' => $gross, 'F' => $fee,
                    'G' => ['formula' => 'E'.$next.'-F'.$next, 'value' => $gross - $fee],
                    'H' => 'Perjalanan dinas biasa kegiatan '.trim((string) $recipient['purpose']),
                    'I' => $recipient['options']['account_code'] ?? $entry->lrfkEntry?->kode_rekening ?? '',
                ];
                $textHeight = $this->textRowHeight($values, $template['widths']);
                $height = $section === 1 ? max(18.75, $textHeight - 45) : max(59.25, $textHeight);
                $this->appendRow($data, $template, $section === 1 ? 46 : 10, $next, $values, $height);
                if ($section === 1) {
                    // The reference clearing record spans three physical rows.
                    foreach (range('A', 'I') as $column) {
                        $merges[] = $column.$next.':'.$column.($next + 2);
                    }
                    $this->appendRow($data, $template, 47, $next + 1);
                    $this->appendRow($data, $template, 48, $next + 2);
                    $next += 3;
                } else {
                    $next++;
                }
                $grossTotal += $gross;
                $feeTotal += $fee;
            }
            $totals[] = ['row' => $next, 'gross' => $grossTotal, 'fee' => $feeTotal];
            $values = ['A' => 'SUB TOTAL '.($section === 0 ? 'I' : 'II')];
            foreach (['E' => $grossTotal, 'F' => $feeTotal, 'G' => $grossTotal - $feeTotal] as $column => $value) {
                $values[$column] = ['formula' => $first < $next ? 'SUM('.$column.$first.':'.$column.($next - 1).')' : '0', 'value' => $value];
            }
            $this->appendRow($data, $template, $section === 0 ? 43 : 49, $next, $values);
            $merges[] = 'A'.$next.':D'.$next;
            $next++;
        }
        $this->appendRow($data, $template, 50, $next++);
        $values = ['A' => 'TOTAL'];
        foreach (['E' => 'gross', 'F' => 'fee', 'G' => 'net'] as $column => $field) {
            $value = array_sum(array_map(fn ($total) => $field === 'net' ? $total['gross'] - $total['fee'] : $total[$field], $totals));
            $values[$column] = ['formula' => $column.$totals[0]['row'].'+'.$column.$totals[1]['row'], 'value' => $value];
        }
        $this->appendRow($data, $template, 51, $next, $values);
        $merges[] = 'A'.$next.':D'.$next;
        $next++;
        $date = Carbon::parse($options['date'] ?? now())->locale('id')->translatedFormat('d F Y');
        $this->appendRow($data, $template, 52, $next++, ['G' => 'Sofifi,  '.$date]);
        foreach ([53, 54, 55, 56, 57] as $prototype) {
            $this->appendRow($data, $template, $prototype, $next);
            if (in_array($prototype, [53, 56, 57], true)) {
                $merges[] = 'A'.$next.':C'.$next;
            }
            $next++;
        }
        $mergeCells = $document->createElement('mergeCells');
        $mergeCells->setAttribute('count', (string) count($merges));
        foreach ($merges as $range) {
            $merge = $document->createElement('mergeCell');
            $merge->setAttribute('ref', $range);
            $mergeCells->appendChild($merge);
        }
        $sheet->appendChild($mergeCells);
        $this->appendXml($sheet, '<printOptions horizontalCentered="1"/>');
        $this->appendXml($sheet, '<pageMargins left="0.7" right="0.7" top="0.75" bottom="0.75" header="0.3" footer="0.3"/>');
        $this->appendXml($sheet, '<pageSetup paperSize="9" orientation="portrait" fitToWidth="1" fitToHeight="0"/>');
        $drawing = $document->createElement('drawing');
        $drawing->setAttributeNS('http://schemas.openxmlformats.org/officeDocument/2006/relationships', 'r:id', 'rId1');
        $sheet->appendChild($drawing);
        $properties = $document->createElement('sheetPr');
        $this->appendXml($properties, '<pageSetUpPr fitToPage="1"/>');
        $sheet->insertBefore($properties, $views);

        $directory = storage_path('app/exports');
        File::ensureDirectoryExists($directory);
        $path = $directory.'/pemindahbukuan-perjadin-'.bin2hex(random_bytes(12)).'.xlsx';
        $zip = new ZipArchive;
        if ($zip->open($path, ZipArchive::CREATE | ZipArchive::EXCL) !== true) {
            throw new RuntimeException('File Excel pemindahbukuan tidak dapat dibuat.');
        }
        try {
            foreach ($this->packageParts($next - 1) as $name => $xml) {
                if (! $zip->addFromString($name, $xml)) throw new RuntimeException('Gagal menulis paket Excel.');
            }
            $zip->addFromString('xl/styles.xml', $template['styles']);
            $zip->addFromString('xl/theme/theme1.xml', $template['theme']);
            $zip->addFromString('xl/worksheets/sheet1.xml', $document->saveXML());
            $zip->addFromString('xl/drawings/drawing1.xml', $template['drawing']);
            $zip->addFile(resource_path('excel/payment-bank-logo.png'), 'xl/media/image1.png');
        } finally {
            if (! $zip->close()) throw new RuntimeException('File Excel pemindahbukuan gagal diselesaikan.');
        }

        return $path;
    }

    private function appendXml(DOMElement $parent, string $xml): DOMElement
    {
        $fragment = new DOMDocument;
        if (! $fragment->loadXML($xml, LIBXML_NONET)) throw new RuntimeException('Template Excel tidak valid.');
        $node = $parent->ownerDocument->importNode($fragment->documentElement, true);
        $parent->appendChild($node);

        return $node;
    }

    private function fitBankColumn(array $template, Collection $groups): array
    {
        $width = 13;
        foreach ($groups as $group) {
            foreach ($group['entries'] as $entry) {
                $width = max($width, min(40, mb_strwidth($entry->employee?->bank_name ?? '') + 3));
            }
        }
        $columns = new DOMDocument;
        $columns->loadXML($template['columns'], LIBXML_NONET);
        foreach ($columns->getElementsByTagName('col') as $column) {
            if ($column->getAttribute('min') === '4') {
                $column->setAttribute('width', (string) $width);
                $column->setAttribute('bestFit', '1');
            }
            $template['widths'][chr(64 + (int) $column->getAttribute('min'))] = (float) $column->getAttribute('width');
        }
        $template['columns'] = $columns->saveXML($columns->documentElement);

        // A bounded column avoids shrinking the entire portrait page for a long bank name.
        $styles = new DOMDocument;
        $styles->loadXML($template['styles'], LIBXML_NONET);
        $formats = $styles->getElementsByTagName('cellXfs')->item(0);
        foreach ([10, 46] as $prototype) {
            $row = new DOMDocument;
            $row->loadXML($template['rows'][(string) $prototype], LIBXML_NONET);
            foreach ($row->getElementsByTagName('c') as $cell) {
                if ($cell->getAttribute('r') !== 'D'.$prototype) continue;
                $format = $formats->getElementsByTagName('xf')->item((int) $cell->getAttribute('s'))->cloneNode(true);
                $alignment = $format->getElementsByTagName('alignment')->item(0);
                if (! $alignment) {
                    $alignment = $styles->createElementNS(self::NS, 'alignment');
                    $format->appendChild($alignment);
                }
                $alignment->setAttribute('wrapText', '1');
                $format->setAttribute('applyAlignment', '1');
                $cell->setAttribute('s', (string) $formats->getElementsByTagName('xf')->length);
                $formats->appendChild($format);
            }
            $template['rows'][(string) $prototype] = $row->saveXML($row->documentElement);
        }
        $formats->setAttribute('count', (string) $formats->getElementsByTagName('xf')->length);
        $template['styles'] = $styles->saveXML();

        return $template;
    }

    private function textRowHeight(array $values, array $widths): float
    {
        $lines = 1;
        foreach (['B', 'D', 'H', 'I'] as $column) {
            $capacity = max(1, (int) floor($widths[$column] * 0.9));
            $count = 0;
            foreach (preg_split('/\R/u', (string) ($values[$column] ?? '')) as $line) {
                $used = 0;
                $count++;
                foreach (preg_split('/\s+/u', trim($line), flags: PREG_SPLIT_NO_EMPTY) as $word) {
                    $length = mb_strwidth($word);
                    if ($used > 0 && $used + 1 + $length > $capacity) {
                        $count++;
                        $used = 0;
                    }
                    $count += max(0, (int) ceil($length / $capacity) - 1);
                    $used = $length > $capacity ? (($length - 1) % $capacity) + 1 : $used + ($used > 0 ? 1 : 0) + $length;
                }
            }
            $lines = max($lines, $count);
        }

        return min(409, $lines * 14 + 6);
    }

    private function appendRow(DOMElement $parent, array $template, int $prototype, int $number, array $values = [], ?float $height = null): void
    {
        $row = $this->appendXml($parent, $template['rows'][(string) $prototype] ?? '<row/>');
        $row->setAttribute('r', (string) $number);
        $row->setAttribute('spans', '1:9');
        if ($height !== null) {
            $row->setAttribute('ht', (string) $height);
            $row->setAttribute('customHeight', '1');
        }
        $cells = [];
        foreach ($row->childNodes as $cell) {
            if (! $cell instanceof DOMElement || $cell->localName !== 'c') continue;
            $column = preg_replace('/[0-9]+/', '', $cell->getAttribute('r'));
            $cell->setAttribute('r', $column.$number);
            $cells[$column] = $cell;
        }
        foreach ($values as $column => $value) {
            $cell = $cells[$column] ?? $row->ownerDocument->createElementNS(self::NS, 'c');
            if (! isset($cells[$column])) {
                $cell->setAttribute('r', $column.$number);
                $row->appendChild($cell);
            }
            while ($cell->firstChild) $cell->removeChild($cell->firstChild);
            $cell->removeAttribute('t');
            if (is_array($value)) {
                $formula = $row->ownerDocument->createElementNS(self::NS, 'f');
                $formula->appendChild($row->ownerDocument->createTextNode($value['formula']));
                $cell->appendChild($formula);
                $cell->appendChild($row->ownerDocument->createElementNS(self::NS, 'v', (string) $value['value']));
            } elseif (is_int($value)) {
                $cell->appendChild($row->ownerDocument->createElementNS(self::NS, 'v', (string) $value));
            } else {
                $cell->setAttribute('t', 'inlineStr');
                $inline = $row->ownerDocument->createElementNS(self::NS, 'is');
                $text = $row->ownerDocument->createElementNS(self::NS, 't');
                $text->setAttribute('xml:space', 'preserve');
                $text->appendChild($row->ownerDocument->createTextNode(preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F]/', '', (string) $value)));
                $inline->appendChild($text);
                $cell->appendChild($inline);
            }
        }
    }

    private function packageParts(int $lastRow): array
    {
        $ns = self::NS;
        $relationshipNs = 'http://schemas.openxmlformats.org/package/2006/relationships';
        $types = 'http://schemas.openxmlformats.org/officeDocument/2006/relationships/';
        $relationships = function (array $rows) use ($relationshipNs): string {
            $xml = '<Relationships xmlns="'.$relationshipNs.'">';
            foreach ($rows as [$id, $type, $target]) $xml .= '<Relationship Id="'.$id.'" Type="'.$type.'" Target="'.$target.'"/>';

            return $xml.'</Relationships>';
        };

        return [
            '[Content_Types].xml' => '<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types"><Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/><Default Extension="xml" ContentType="application/xml"/><Default Extension="png" ContentType="image/png"/><Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/><Override PartName="/xl/worksheets/sheet1.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/><Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/><Override PartName="/xl/theme/theme1.xml" ContentType="application/vnd.openxmlformats-officedocument.theme+xml"/><Override PartName="/xl/drawings/drawing1.xml" ContentType="application/vnd.openxmlformats-officedocument.drawing+xml"/></Types>',
            '_rels/.rels' => $relationships([['rId1', $types.'officeDocument', 'xl/workbook.xml']]),
            'xl/workbook.xml' => '<workbook xmlns="'.$ns.'" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships"><sheets><sheet name="BG" sheetId="1" r:id="rId1"/></sheets><definedNames><definedName name="_xlnm.Print_Area" localSheetId="0">\'BG\'!$A$1:$I$'.$lastRow.'</definedName><definedName name="_xlnm.Print_Titles" localSheetId="0">\'BG\'!$1:$9</definedName></definedNames><calcPr calcMode="autoNoTable" fullCalcOnLoad="1" iterate="1" iterateCount="100" iterateDelta="0.001"/></workbook>',
            'xl/_rels/workbook.xml.rels' => $relationships([['rId1', $types.'worksheet', 'worksheets/sheet1.xml'], ['rId2', $types.'styles', 'styles.xml'], ['rId3', $types.'theme', 'theme/theme1.xml']]),
            'xl/worksheets/_rels/sheet1.xml.rels' => $relationships([['rId1', $types.'drawing', '../drawings/drawing1.xml']]),
            'xl/drawings/_rels/drawing1.xml.rels' => $relationships([['rId1', $types.'image', '../media/image1.png']]),
        ];
    }
}
