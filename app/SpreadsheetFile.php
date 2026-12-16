<?php

namespace App;

use Illuminate\Http\UploadedFile;
use InvalidArgumentException;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Reader\Xlsx;
use PhpOffice\PhpSpreadsheet\RichText\RichText;
use PhpOffice\PhpSpreadsheet\Shared\Date;
use Throwable;
use XMLReader;
use ZipArchive;

class SpreadsheetFile
{
    public const MAX_ROWS = 200;

    public const MAX_COLUMNS = 32;

    /** @return list<array{line: int, values: array<string, ?string>}> */
    public function read(UploadedFile $file, array $headers, array $ignoredHeaders = []): array
    {
        try {
            $extension = mb_strtolower($file->getClientOriginalExtension());
            $rows = match ($extension) {
                'csv' => $this->csv($file->getRealPath()),
                'xlsx' => $this->xlsx($file->getRealPath()),
                default => throw new InvalidArgumentException('Use an Excel .xlsx or UTF-8 .csv file. Older .xls files are not supported.'),
            };

            return $this->mapRows($rows, $headers, $ignoredHeaders);
        } catch (InvalidArgumentException $exception) {
            throw $exception;
        } catch (Throwable $exception) {
            report($exception);
            throw new InvalidArgumentException('The spreadsheet could not be read. It may be damaged, password-protected, or in an unsupported format. Download a fresh template and paste values into it.');
        }
    }

    private function csv(string $path): array
    {
        $input = fopen($path, 'r');
        try {
            if (fread($input, 3) !== "\xEF\xBB\xBF") {
                rewind($input);
            }

            $field = '(?:[ \t]*+"(?:[^"]++|"")*+"[ \t]*+|[^,"\r\n]*+)';
            $recordPattern = '/\A'.$field.'(?:,'.$field.')*+(?:\r\n|\n|\r)?\z/';
            $rows = [];
            $offset = ftell($input);
            while (($row = fgetcsv($input, null, ',', '"', '')) !== false) {
                $end = ftell($input);
                $record = stream_get_contents($input, $end - $offset, $offset);
                if ($record === false || preg_match($recordPattern, $record) !== 1) {
                    throw new InvalidArgumentException('The CSV has an incorrectly quoted cell. Check the quotation marks or export a fresh CSV.');
                }
                $offset = $end;
                $rows[] = $row;
                if (count($rows) > self::MAX_ROWS + 1 || count($row) > self::MAX_COLUMNS) {
                    throw new InvalidArgumentException('Use at most 200 data rows and 32 columns in a single upload.');
                }
            }

            return $rows;
        } finally {
            fclose($input);
        }
    }

    private function xlsx(string $path): array
    {
        if (! class_exists(ZipArchive::class)) {
            throw new InvalidArgumentException('Excel support needs PHP ZIP enabled. Restart Laravel or Laragon after enabling the ZIP extension.');
        }
        $this->checkArchive($path);
        $reader = new Xlsx;
        $reader->setReadEmptyCells(false);
        $calendar = Date::getExcelCalendar();
        $book = $reader->load($path);
        Date::setExcelCalendar($book->getExcelCalendar());
        try {
            if ($book->getSheetCount() !== 1) {
                throw new InvalidArgumentException('Use a workbook with exactly one worksheet. Import each worksheet separately.');
            }
            $sheet = $book->getSheet(0);
            $rows = [];
            for ($row = 1; $row <= $sheet->getHighestDataRow(); $row++) {
                $values = [];
                for ($column = 1; $column <= Coordinate::columnIndexFromString($sheet->getHighestDataColumn()); $column++) {
                    $cell = $sheet->getCell([$column, $row]);
                    if ($cell->getDataType() === DataType::TYPE_FORMULA || $cell->getDataType() === DataType::TYPE_ERROR) {
                        throw new InvalidArgumentException('Formulas and Excel error cells are not supported. Paste values only.');
                    }
                    $value = $cell->getValue();
                    if ($value instanceof RichText) {
                        $value = $value->getPlainText();
                    }
                    if (is_numeric($value) && Date::isDateTime($cell)) {
                        $header = mb_strtolower(trim((string) $sheet->getCell([$column, 1])->getValue()));
                        $date = Date::excelToDateTimeObject($value);
                        $value = $date->format($header === 'reported_at' ? 'Y-m-d\TH:i' : 'Y-m-d');
                    }
                    $values[] = $value === null ? '' : (string) $value;
                }
                $rows[] = $values;
            }

            return $rows;
        } finally {
            $book->disconnectWorksheets();
            Date::setExcelCalendar($calendar);
        }
    }

    private function checkArchive(string $path): void
    {
        $zip = new ZipArchive;
        if ($zip->open($path, ZipArchive::RDONLY) !== true) {
            throw new InvalidArgumentException('This is not a valid .xlsx workbook. Save the file as Excel Workbook (.xlsx).');
        }
        try {
            if ($zip->numFiles > 100) {
                throw new InvalidArgumentException('This workbook is too complex. Paste values into the supplied template.');
            }
            $totalSize = 0;
            $totalNodes = 0;
            $sheets = 0;
            $names = [];
            for ($index = 0; $index < $zip->numFiles; $index++) {
                $entry = $zip->statIndex($index);
                $name = $entry['name'];
                $totalSize += $entry['size'];
                $normalized = mb_strtolower($name);
                if (isset($names[$normalized]) || str_contains($name, '..') || str_contains($name, '\\')
                    || str_starts_with($name, '/') || ($entry['encryption_method'] ?? 0) !== 0
                    || preg_match('~vba|externalLinks|embeddings|activeX|xl/media~i', $name)
                    || $totalSize > 10485760 || $entry['size'] / max(1, $entry['comp_size']) > 500) {
                    throw new InvalidArgumentException('The workbook contains unsupported or oversized content. Use the supplied template with values only.');
                }
                $names[$normalized] = true;
                if (! preg_match('/\.(xml|rels)$/i', $name)) {
                    continue;
                }
                $xml = $zip->getFromIndex($index);
                if ($xml === false || preg_match('/<!DOCTYPE|<!ENTITY|macroEnabled|TargetMode\s*=\s*["\']External/i', $xml)) {
                    throw new InvalidArgumentException('Macros, external links, and external XML entities are not allowed.');
                }
                $worksheet = preg_match('~^xl/worksheets/[^/]+\.xml$~', $name) === 1;
                $sheets += (int) $worksheet;
                $parser = new XMLReader;
                if (! @$parser->XML($xml, null, LIBXML_NONET)) {
                    throw new InvalidArgumentException('The workbook contains invalid XML.');
                }
                try {
                    while (@$parser->read()) {
                        if (++$totalNodes > 50000 || $parser->depth > 32) {
                            throw new InvalidArgumentException('The workbook is too complex. Use a clean template.');
                        }
                        if (in_array($parser->nodeType, [XMLReader::DOC_TYPE, XMLReader::ENTITY_REF], true)) {
                            throw new InvalidArgumentException('XML entities and document type declarations are not allowed.');
                        }
                        if ($parser->nodeType !== XMLReader::ELEMENT) {
                            continue;
                        }
                        if ($parser->localName === 'sheet' && $parser->getAttribute('state') !== null && $parser->getAttribute('state') !== 'visible') {
                            throw new InvalidArgumentException('Hidden worksheets are not supported.');
                        }
                        if (! $worksheet) {
                            continue;
                        }
                        if (in_array($parser->localName, ['f', 'mergeCell'], true)) {
                            throw new InvalidArgumentException('Formulas and merged cells are not supported. Paste values into the template.');
                        }
                        if ($parser->localName === 'row' && ((int) $parser->getAttribute('r') > self::MAX_ROWS + 1 || in_array($parser->getAttribute('hidden'), ['1', 'true'], true))) {
                            throw new InvalidArgumentException('Use at most 200 data rows, with no hidden rows.');
                        }
                        if ($parser->localName === 'col' && ((int) $parser->getAttribute('max') > self::MAX_COLUMNS || in_array($parser->getAttribute('hidden'), ['1', 'true'], true))) {
                            throw new InvalidArgumentException('Use at most 32 columns, with no hidden columns.');
                        }
                        if ($parser->localName === 'c') {
                            $reference = $parser->getAttribute('r');
                            if (! preg_match('/^([A-Z]{1,3})([1-9][0-9]{0,2})$/', (string) $reference, $matches)
                                || (int) $matches[2] > self::MAX_ROWS + 1
                                || Coordinate::columnIndexFromString($matches[1]) > self::MAX_COLUMNS) {
                                throw new InvalidArgumentException('Use at most 200 data rows and 32 columns.');
                            }
                        }
                    }
                } finally {
                    $parser->close();
                }
            }
            if ($sheets !== 1 || ! isset($names['xl/workbook.xml']) || ! isset($names['[content_types].xml'])) {
                throw new InvalidArgumentException('Use a valid .xlsx workbook with exactly one worksheet.');
            }
        } finally {
            $zip->close();
        }
    }

    private function mapRows(array $rows, array $expected, array $ignoredHeaders): array
    {
        if ($rows === []) {
            throw new InvalidArgumentException('The file is empty.');
        }
        $headers = array_map(fn (mixed $value): string => mb_strtolower(trim(str_replace("\xEF\xBB\xBF", '', (string) $value))), array_shift($rows));
        while ($headers !== [] && end($headers) === '') {
            array_pop($headers);
        }
        if (count(array_unique($headers)) !== count($headers) || in_array('', $headers, true)) {
            throw new InvalidArgumentException('Column headings must be present and unique. Use the supplied template.');
        }
        if (array_diff($headers, $expected, $ignoredHeaders) !== [] || array_diff($expected, $headers) !== []) {
            throw new InvalidArgumentException('The columns do not match this import type. Download its template and keep the headings unchanged.');
        }
        $mapped = [];
        foreach ($rows as $offset => $row) {
            if (count($row) > count($headers) && array_filter(array_slice($row, count($headers)), fn (mixed $value): bool => trim((string) $value) !== '') !== []) {
                throw new InvalidArgumentException('A row contains data outside the template columns.');
            }
            $row = array_pad(array_slice($row, 0, count($headers)), count($headers), '');
            if (array_filter($row, fn (mixed $value): bool => trim((string) $value) !== '') === []) {
                continue;
            }
            $values = [];
            foreach ($row as $index => $value) {
                if (in_array($headers[$index], $ignoredHeaders, true)) {
                    continue;
                }
                $value = trim((string) $value);
                if (! mb_check_encoding($value, 'UTF-8') || mb_strlen($value) > 10000 || preg_match('/[\x00-\x08\x0B\x0C\x0E-\x1F]/', $value)) {
                    throw new InvalidArgumentException('A cell has invalid text or exceeds 10,000 characters. Use UTF-8 text and shorter values.');
                }
                $internationalPhone = $headers[$index] === 'contact_phone' && preg_match('/^\+(?=.*[0-9])[0-9 ()-]+$/D', $value);
                if (! $internationalPhone && preg_match('/^[=+@\x{FEFF}-]/u', $value) && ! preg_match('/^[+-]?[0-9]+(?:\.[0-9]+)?$/', $value)) {
                    throw new InvalidArgumentException('Formulas are not supported. Paste values only.');
                }
                $values[$headers[$index]] = $value === '' ? null : $value;
            }
            $mapped[] = ['line' => $offset + 2, 'values' => $values];
        }
        if ($mapped === [] || count($mapped) > self::MAX_ROWS) {
            throw new InvalidArgumentException('Include between 1 and 200 data rows.');
        }

        return $mapped;
    }
}
