<?php

namespace App\Services;

use RuntimeException;
use SimpleXMLElement;
use ZipArchive;

class PerjadinAccountWorkbookReader
{
    private const NS = 'http://schemas.openxmlformats.org/spreadsheetml/2006/main';

    public function read(string $path): array
    {
        $zip = new ZipArchive;
        if ($zip->open($path) !== true) {
            throw new RuntimeException('File XLSX tidak bisa dibaca.');
        }
        try {
            $formats = [0 => 'General', 1 => '0', 49 => '@'];
            $styles = [0 => 'General'];
            if ($zip->locateName('xl/styles.xml') !== false) {
                $styleXml = $this->xml($zip->getFromName('xl/styles.xml'));
                foreach ($styleXml->children(self::NS)->numFmts->numFmt as $format) {
                    $formats[(int) $format->attributes()['numFmtId']] = (string) $format->attributes()['formatCode'];
                }
                $styles = [];
                foreach ($styleXml->children(self::NS)->cellXfs->xf as $style) {
                    $styles[] = $formats[(int) $style->attributes()['numFmtId']] ?? null;
                }
            }
            $shared = [];
            if ($zip->locateName('xl/sharedStrings.xml') !== false) {
                $xml = $this->xml($zip->getFromName('xl/sharedStrings.xml'));
                foreach ($xml->children(self::NS)->si as $si) {
                    $shared[] = $this->text($si);
                }
            }
            $relationships = [];
            $rels = $this->xml($zip->getFromName('xl/_rels/workbook.xml.rels'));
            foreach ($rels->children('http://schemas.openxmlformats.org/package/2006/relationships')->Relationship as $rel) {
                if ((string) $rel->attributes()['TargetMode'] === 'External') {
                    continue;
                }
                $target = (string) $rel->attributes()['Target'];
                if (str_contains($target, '..')) {
                    throw new RuntimeException('Path sheet tidak valid.');
                }
                $relationships[(string) $rel->attributes()['Id']] = str_starts_with($target, '/') ? ltrim($target, '/') : 'xl/'.$target;
            }
            $workbook = $this->xml($zip->getFromName('xl/workbook.xml'));
            $result = [];
            foreach ($workbook->children(self::NS)->sheets->sheet as $sheet) {
                $name = (string) $sheet->attributes()['name'];
                if (! in_array($name, ['PNS', 'PPPK'], true)) {
                    continue;
                }
                $id = (string) $sheet->attributes('http://schemas.openxmlformats.org/officeDocument/2006/relationships')['id'];
                $part = $relationships[$id] ?? '';
                $xml = $this->xml($zip->getFromName($part));
                $headers = [];
                foreach ($xml->children(self::NS)->sheetData->row as $row) {
                    $values = [];
                    $types = [];
                    $accountSafe = true;
                    foreach ($row->children(self::NS)->c as $cell) {
                        $column = preg_replace('/\d/', '', (string) $cell->attributes()['r']);
                        $type = (string) $cell->attributes()['t'];
                        $value = (string) $cell->children(self::NS)->v;
                        $types[$column] = $type;
                        $values[$column] = match ($type) {
                            's' => $shared[(int) $value] ?? '',
                            'inlineStr' => $this->text($cell->children(self::NS)->is),
                            default => $value,
                        };
                        if (isset($cell->children(self::NS)->f)) {
                            $types[$column] = 'formula';
                        }
                        if ($column === 'E' && (int) $row->attributes()['r'] > 1) {
                            $format = $styles[(int) $cell->attributes()['s']] ?? null;
                            if (in_array($types[$column], ['', 'n'], true)) {
                                $accountSafe = (bool) preg_match('/^\d{1,15}$/D', $value);
                                if ($format !== null && preg_match('/^0{1,34}$/D', $format)) {
                                    $values[$column] = str_pad($value, strlen($format), '0', STR_PAD_LEFT);
                                } elseif (! in_array($format, ['General', '@'], true)) {
                                    $accountSafe = false;
                                }
                            } elseif (! in_array($types[$column], ['s', 'inlineStr'], true)) {
                                $accountSafe = false;
                            }
                        }
                    }
                    if ((int) $row->attributes()['r'] === 1) {
                        $headers = $values;
                        foreach (['A' => 'NIP Pegawai', 'B' => 'Nama Pegawai', 'D' => 'Nama Bank', 'E' => 'Nomor Rekening Bank Pegawai'] as $col => $label) {
                            if (trim($headers[$col] ?? '') !== $label) {
                                throw new RuntimeException('Header '.$name.'!'.$col.'1 tidak sesuai.');
                            }
                        }

                        continue;
                    }
                    if (trim($values['B'] ?? '') === '') {
                        continue;
                    }
                    $result[] = ['sheet' => $name, 'row' => (int) $row->attributes()['r'], 'nip' => trim($values['A'] ?? ''), 'nip_is_text' => in_array($types['A'] ?? '', ['s', 'inlineStr'], true), 'name' => trim($values['B']), 'bank_name' => trim($values['D'] ?? ''), 'bank_account_number' => trim($values['E'] ?? ''), 'account_is_safe' => $accountSafe];
                }
            }
            if ($result === []) {
                throw new RuntimeException('Tidak ada daftar PNS/PPPK dalam file.');
            }

            return $result;
        } finally {
            $zip->close();
        }
    }

    private function xml(string|false $source): SimpleXMLElement
    {
        if ($source === false || str_contains(strtoupper($source), '<!DOCTYPE') || str_contains(strtoupper($source), '<!ENTITY')) {
            throw new RuntimeException('Struktur XML tidak valid.');
        }
        $xml = simplexml_load_string($source, SimpleXMLElement::class, LIBXML_NONET);
        if ($xml === false) {
            throw new RuntimeException('XML workbook tidak bisa dibaca.');
        }

        return $xml;
    }

    private function text(SimpleXMLElement $element): string
    {
        $element->registerXPathNamespace('s', self::NS);

        return implode('', array_map(fn ($node) => (string) $node, $element->xpath('.//s:t') ?: []));
    }
}
