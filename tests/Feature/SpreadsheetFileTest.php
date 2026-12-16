<?php

namespace Tests\Feature;

use App\ImportRecords;
use App\Models\DataImport;
use App\Models\Household;
use App\Models\Purok;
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
            Purok::factory()->create(['name' => 'Purok 1']);
            $sheet->fromArray(['HH-0011', 'Purok 1', '2026-01-15'], null, 'A2');
            $sheet->setCellValueExplicit('A2', 'HH-0011', DataType::TYPE_STRING);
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
        $this->assertSame('HH-0011', Household::query()->sole()->household_no);
        $this->assertSame('2026-01-15', Household::query()->sole()->survey_date->format('Y-m-d'));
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
            Purok::factory()->create(['name' => 'Purok 2']);
            $book->getActiveSheet()->fromArray(['HH-0012', 'Purok 2', '2026-01-15', ''], null, 'A2');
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

    #[DataProvider('calendars')]
    public function test_excel_survey_dates_are_normalized_and_saved_using_the_workbooks_calendar(int $calendar, int $serial): void
    {
        $book = $this->workbook();
        $book->setExcelCalendar($calendar);
        $book->getActiveSheet()->setCellValue('C2', $serial);
        $book->getActiveSheet()->getStyle('C2')->getNumberFormat()->setFormatCode('yyyy-mm-dd');
        $this->actingAs(User::factory()->create(['role' => 'admin']));

        $this->post(route('imports.store'), ['type' => 'households', 'file' => $this->excel($book)])->assertSessionHasNoErrors();
        $import = DataImport::query()->sole();
        $this->assertSame('ready', $import->status);
        $this->assertSame('2000-01-01', $import->payload[0]['values']['survey_date']);
        $this->post(route('imports.confirm', $import))->assertSessionHasNoErrors();

        $this->assertSame('2000-01-01', Household::query()->sole()->survey_date->format('Y-m-d'));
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
        $header = "household_no,purok,survey_date,contact_phone\n";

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
            'unclosed quote' => ['records.csv', $header.'HH-0001,One,2026-01-15,"09123456789'],
            'too many rows' => ['records.csv', $header.str_repeat("HH,One,Road,\n", 201)],
        ];
    }

    public function test_utf8_bom_is_supported_before_a_quoted_csv_header(): void
    {
        $purok = Purok::factory()->create(['name' => 'One']);
        $content = "\xEF\xBB\xBF\"household_no\",\"purok\",\"survey_date\"\r\n\"HH-0013\",\"One\",\"2026-01-15\"\r\n";
        $this->actingAs(User::factory()->create(['role' => 'admin']));

        $this->post(route('imports.store'), ['type' => 'households', 'file' => UploadedFile::fake()->createWithContent('records.csv', $content)])
            ->assertSessionHasNoErrors();

        $import = DataImport::query()->sole();
        $this->assertSame('ready', $import->status);
        $this->post(route('imports.confirm', $import))->assertSessionHasNoErrors();
        $this->assertDatabaseHas('households', ['household_no' => 'HH-0013', 'purok_id' => $purok->id]);
    }

    public function test_reordered_csv_with_blank_rows_and_a_legacy_household_phone_column_is_supported(): void
    {
        Purok::factory()->create(['name' => 'One']);
        $content = "\xEF\xBB\xBFSURVEY_DATE,contact_phone,purok,household_no\n\n2026-01-15,09123456789,One,HH-0013\n";
        $this->actingAs(User::factory()->create(['role' => 'admin']))
            ->post(route('imports.store'), ['type' => 'households', 'file' => UploadedFile::fake()->createWithContent('records.csv', $content)])
            ->assertSessionHasNoErrors();
        $import = DataImport::query()->sole();
        $this->assertSame('ready', $import->status);
        $this->assertSame(3, $import->payload[0]['line']);
        $this->assertArrayNotHasKey('contact_phone', $import->payload[0]['values']);
        $this->post(route('imports.confirm', $import))->assertSessionHasNoErrors();
        $this->assertNull(Household::sole()->contact_phone);
    }

    public function test_a_full_two_hundred_row_file_can_be_imported(): void
    {
        Purok::factory()->create(['name' => 'One']);
        $content = "household_no,purok,survey_date,contact_phone\n";
        for ($row = 1; $row <= 200; $row++) {
            $content .= 'HH-'.$row.",One,2026-01-15,\n";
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
