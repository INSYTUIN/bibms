<?php

namespace Tests\Feature;

use App\ImportRecords;
use App\Models\DataImport;
use App\Models\Household;
use App\Models\User;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Http\UploadedFile;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Shared\Date;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;
use ZipArchive;

class SpreadsheetFileTest extends TestCase
{
    use LazilyRefreshDatabase;

    private function workbook(string $type = 'households'): Spreadsheet
    {
        $book = new Spreadsheet;
        $sheet = $book->getActiveSheet();
        $sheet->fromArray(ImportRecords::TYPES[$type]['columns']);
        if ($type === 'households') {
            $sheet->fromArray(['HH-EXCEL', 'Purok 1', 'Balutakay', '09123456789'], null, 'A2');
            $sheet->setCellValueExplicit('D2', '09123456789', DataType::TYPE_STRING);
        }

        return $book;
    }

    private function excel(Spreadsheet $book, ?callable $changeArchive = null): UploadedFile
    {
        $path = tempnam(sys_get_temp_dir(), 'bibms-test-');
        try {
            (new Xlsx($book))->save($path);
            if ($changeArchive) {
                $zip = new ZipArchive;
                $this->assertTrue($zip->open($path) === true);
                try {
                    $changeArchive($zip);
                } finally {
                    $zip->close();
                }
            }

            return UploadedFile::fake()->createWithContent('records.xlsx', file_get_contents($path));
        } finally {
            $book->disconnectWorksheets();
            unlink($path);
        }
    }

    public function test_excel_values_and_text_identifiers_can_be_previewed_and_imported(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'admin']));
        $this->post(route('imports.store'), ['type' => 'households', 'file' => $this->excel($this->workbook())])->assertSessionHasNoErrors();
        $import = DataImport::query()->sole();
        $this->assertSame('ready', $import->status);
        $this->assertDatabaseCount('households', 0);
        $this->post(route('imports.confirm', $import))->assertSessionHasNoErrors();
        $this->assertSame('09123456789', Household::query()->sole()->contact_phone);
    }

    public function test_the_downloaded_excel_template_can_be_filled_and_uploaded(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'admin']));
        $response = $this->get(route('imports.template', ['type' => 'households', 'format' => 'xlsx']));
        $response->assertOk()->assertDownload('households-template.xlsx');
        $path = tempnam(sys_get_temp_dir(), 'bibms-template-');
        try {
            file_put_contents($path, $response->streamedContent());
            $book = (new \PhpOffice\PhpSpreadsheet\Reader\Xlsx)->load($path);
            $book->getActiveSheet()->fromArray(['HH-TEMPLATE', 'Purok 2', 'Main road', ''], null, 'A2');
            $this->post(route('imports.store'), ['type' => 'households', 'file' => $this->excel($book)])->assertSessionHasNoErrors();
        } finally {
            unlink($path);
        }
        $this->assertSame('ready', DataImport::query()->sole()->status);
    }

    #[DataProvider('calendars')]
    public function test_excel_dates_use_the_workbooks_calendar(int $calendar, int $serial): void
    {
        $book = $this->workbook('residents');
        $book->setExcelCalendar($calendar);
        $household = Household::factory()->create();
        $book->getActiveSheet()->fromArray([$household->household_no, 'Maria', '', 'Cruz', '', $serial, 'Female', 'Single', ''], null, 'A2');
        $book->getActiveSheet()->getStyle('F2')->getNumberFormat()->setFormatCode('yyyy-mm-dd');
        $this->actingAs(User::factory()->create(['role' => 'admin']))
            ->post(route('imports.store'), ['type' => 'residents', 'file' => $this->excel($book)])->assertSessionHasNoErrors();
        $import = DataImport::query()->sole();
        $this->assertSame('ready', $import->status);
        $this->assertSame('2000-01-01', $import->payload[0]['values']['birth_date']);
    }

    public static function calendars(): array
    {
        return ['windows' => [Date::CALENDAR_WINDOWS_1900, 36526], 'mac' => [Date::CALENDAR_MAC_1904, 35064]];
    }

    #[DataProvider('invalidWorkbooks')]
    public function test_unsafe_or_ambiguous_workbooks_are_rejected_without_creating_a_preview(string $case): void
    {
        $book = $this->workbook();
        $sheet = $book->getActiveSheet();
        match ($case) {
            'formula' => $sheet->setCellValue('D2', '=1+1'),
            'error' => $sheet->setCellValueExplicit('D2', '#DIV/0!', DataType::TYPE_ERROR),
            'merged cells' => $sheet->mergeCells('A2:B2'),
            'hidden row' => $sheet->getRowDimension(2)->setVisible(false),
            'hidden column' => $sheet->getColumnDimension('A')->setVisible(false),
            'hidden sheet' => $sheet->setSheetState(Worksheet::SHEETSTATE_HIDDEN),
            'multiple sheets' => $book->createSheet(),
            'far row' => $sheet->setCellValue('A1000000', 'unexpected'),
            'far column' => $sheet->setCellValue('XFD2', 'unexpected'),
            'external hyperlink' => $sheet->getCell('A2')->getHyperlink()->setUrl('https://example.com'),
        };
        $this->actingAs(User::factory()->create(['role' => 'admin']))
            ->post(route('imports.store'), ['type' => 'households', 'file' => $this->excel($book)])->assertSessionHasErrors('file');
        $this->assertDatabaseCount('data_imports', 0);
        $this->assertDatabaseCount('households', 0);
    }

    public static function invalidWorkbooks(): array
    {
        return array_map(fn (string $case): array => [$case], [
            'formula', 'error', 'merged cells', 'hidden row', 'hidden column', 'hidden sheet',
            'multiple sheets', 'far row', 'far column', 'external hyperlink',
        ]);
    }

    #[DataProvider('invalidPackages')]
    public function test_workbook_package_limits_block_embedded_or_hostile_content(string $case): void
    {
        $file = $this->excel($this->workbook(), function (ZipArchive $zip) use ($case): void {
            match ($case) {
                'macro' => $zip->addFromString('xl/vbaProject.bin', 'fake macro'),
                'embedded file' => $zip->addFromString('xl/embeddings/file.bin', 'fake attachment'),
                'traversal' => $zip->addFromString('../outside.xml', '<test/>'),
                'entity' => $zip->addFromString('custom.xml', '<!DOCTYPE x [<!ENTITY external SYSTEM "file:///sensitive">]><x>&external;</x>'),
                'compression bomb' => $zip->addFromString('xl/oversized.xml', str_repeat('0', 10485761)),
                'too many files' => $this->addManyFiles($zip),
            };
        });
        $this->actingAs(User::factory()->create(['role' => 'admin']))
            ->post(route('imports.store'), ['type' => 'households', 'file' => $file])->assertSessionHasErrors('file');
        $this->assertDatabaseCount('data_imports', 0);
    }

    private function addManyFiles(ZipArchive $zip): bool
    {
        for ($index = 0; $index < 101; $index++) {
            $zip->addFromString('custom'.$index.'.txt', 'content');
        }

        return true;
    }

    public static function invalidPackages(): array
    {
        return array_map(fn (string $case): array => [$case], ['macro', 'embedded file', 'traversal', 'entity', 'compression bomb', 'too many files']);
    }

    #[DataProvider('invalidTextFiles')]
    public function test_invalid_text_files_return_a_file_error_and_do_not_register_data(string $name, string $content): void
    {
        $this->actingAs(User::factory()->create(['role' => 'admin']))
            ->post(route('imports.store'), ['type' => 'households', 'file' => UploadedFile::fake()->createWithContent($name, $content)])
            ->assertSessionHasErrors('file');
        $this->assertDatabaseCount('data_imports', 0);
        $this->assertDatabaseCount('households', 0);
    }

    public static function invalidTextFiles(): array
    {
        $header = "household_no,purok,address,contact_phone\n";

        return [
            'old excel' => ['records.xls', 'not an xls'],
            'spoofed excel' => ['records.xlsx', $header."HH,One,Street,\n"],
            'html csv' => ['records.csv', '<html>Not a spreadsheet</html>'],
            'empty' => ['records.csv', ''],
            'headings only' => ['records.csv', $header],
            'wrong headings' => ['records.csv', "name,email\nJuan,juan@example.com"],
            'duplicate headings' => ['records.csv', "household_no,purok,purok,contact_phone\nHH,One,Road,"],
            'extra cell' => ['records.csv', $header.'HH,One,Road,,extra'],
            'bad utf8' => ['records.csv', $header."HH,One,\xFF,"],
            'null byte' => ['records.csv', $header."HH,One,Str\x00eet,"],
            'formula csv' => ['records.csv', $header.'HH,One,=1+1,'],
            'dde formula' => ['records.csv', $header.'HH,One,@SUM(1),'],
            'oversized cell' => ['records.csv', $header.'HH,One,'.str_repeat('a', 10001).','],
            'too many rows' => ['records.csv', $header.str_repeat("HH,One,Road,\n", 201)],
        ];
    }

    public function test_reordered_csv_columns_bom_blank_rows_and_optional_values_are_supported(): void
    {
        $content = "\xEF\xBB\xBFADDRESS,contact_phone,purok,household_no\n\nBalutakay,,One,HH-CSV\n";
        $this->actingAs(User::factory()->create(['role' => 'admin']))
            ->post(route('imports.store'), ['type' => 'households', 'file' => UploadedFile::fake()->createWithContent('records.csv', $content)])
            ->assertSessionHasNoErrors();
        $import = DataImport::query()->sole();
        $this->assertSame('ready', $import->status);
        $this->assertSame(3, $import->payload[0]['line']);
        $this->assertNull($import->payload[0]['values']['contact_phone']);
    }

    public function test_a_full_two_hundred_row_file_can_be_imported(): void
    {
        $content = "household_no,purok,address,contact_phone\n";
        for ($row = 1; $row <= 200; $row++) {
            $content .= 'HH-'.$row.",One,Road,\n";
        }
        $this->actingAs(User::factory()->create(['role' => 'admin']))
            ->post(route('imports.store'), ['type' => 'households', 'file' => UploadedFile::fake()->createWithContent('records.csv', $content)])
            ->assertSessionHasNoErrors();
        $import = DataImport::query()->sole();
        $this->assertSame(200, $import->row_count);
        $this->post(route('imports.confirm', $import))->assertSessionHasNoErrors();
        $this->assertDatabaseCount('households', 200);
        $this->assertDatabaseCount('data_import_items', 200);
    }
}
