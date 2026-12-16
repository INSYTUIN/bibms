<?php

namespace Tests\Feature;

use App\ImportRecords;
use App\Models\DataImport;
use App\Models\Household;
use App\Models\Purok;
use App\Models\Resident;
use App\Models\User;
use DOMDocument;
use DOMElement;
use DOMXPath;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Reader\Xlsx as XlsxReader;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx as XlsxWriter;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class ImportSectionTest extends TestCase
{
    use LazilyRefreshDatabase;

    private function page(string $html): DOMXPath
    {
        $document = new DOMDocument;
        $document->loadHTML($html, LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING);

        return new DOMXPath($document);
    }

    private function element(DOMXPath $page, string $expression): DOMElement
    {
        $element = $page->query($expression)->item(0);
        $this->assertInstanceOf(DOMElement::class, $element);

        return $element;
    }

    #[DataProvider('sections')]
    public function test_choosing_a_section_loads_its_template_and_imports_into_that_section(string $type, string $format): void
    {
        $this->actingAs(User::factory()->create(['role' => 'admin']));
        $label = ImportRecords::TYPES[$type]['label'];
        $values = $this->values($type);
        $table = match ($type) {
            'households' => 'households', 'residents' => 'residents', 'emergency' => 'emergency_incidents',
            'health' => 'health_records', 'budgets' => 'budgets', 'finance' => 'finance_transactions',
        };
        $before = DB::table($table)->count();
        $home = $this->get(route('imports.index'))->assertOk();
        $homePage = $this->page($home->getContent());
        $link = $this->element($homePage, '//nav[@aria-label="Import section"]/a[normalize-space(.)="'.$label.'"]');

        $selection = $this->get($link->getAttribute('href'))->assertOk();
        $selectedPage = $this->page($selection->getContent());
        $this->assertSame($label, trim($this->element($selectedPage, '//nav[@aria-label="Import section"]/a[@aria-current="page"]')->textContent));
        $templateLink = $this->element($selectedPage, '//a[normalize-space(.)="Download '.($format === 'csv' ? 'CSV' : 'Excel').' template"]');
        $download = $this->get($templateLink->getAttribute('href'))->assertOk()->assertDownload($type.'-template.'.$format);
        $file = $this->fillTemplate($download->streamedContent(), $format, $values);
        $uploadForm = $this->element($selectedPage, '//form[@enctype="multipart/form-data"]');
        $inputType = $this->element($selectedPage, '//form[@enctype="multipart/form-data"]/input[@name="type"]')->getAttribute('value');
        $this->assertSame($type, $inputType);

        $this->post($uploadForm->getAttribute('action'), ['type' => $inputType, 'file' => $file])->assertSessionHasNoErrors();
        $batch = DataImport::query()->sole();
        $this->assertSame($type, $batch->type);
        $this->assertSame('ready', $batch->status);
        $this->assertDatabaseCount($table, $before);
        $preview = $this->get(route('imports.show', $batch))->assertOk();
        $confirmation = $this->element($this->page($preview->getContent()), '//form[button[contains(normalize-space(.), "Confirm and register")]]');
        $this->post($confirmation->getAttribute('action'))->assertSessionHasNoErrors()->assertRedirectToRoute('imports.show', $batch);
        $this->assertSame('completed', $batch->refresh()->status);
        $this->assertDatabaseCount($table, $before + 1);
        $this->assertDatabaseCount('data_import_items', 1);
        $this->assertDatabaseHas($table, match ($type) {
            'households' => ['household_no' => 'HH-0048'],
            'residents' => ['first_name' => 'Maria', 'last_name' => 'Santos', 'contact_phone' => '+63 917-555-0123'],
            'emergency' => ['title' => 'Community flood report', 'status' => 'open'],
            'health' => ['resident_id' => (int) $values['resident_id'], 'service_type' => 'consultation'],
            'budgets' => ['name' => 'Community health allocation', 'allocated_cents' => 120050],
            'finance' => ['description' => 'Community collection', 'amount_cents' => 1025, 'status' => 'posted'],
        });
    }

    public static function sections(): array
    {
        $cases = [];
        foreach (['households', 'residents', 'emergency', 'health', 'budgets', 'finance'] as $type) {
            foreach (['csv', 'xlsx'] as $format) {
                $cases[$type.' '.$format] = [$type, $format];
            }
        }

        return $cases;
    }

    /** @return array<string, string> */
    private function values(string $type): array
    {
        return match ($type) {
            'households' => ['household_no' => 'HH-0048', 'purok' => Purok::factory()->create()->reference, 'survey_date' => '2026-01-15'],
            'residents' => ['household_no' => Household::factory()->create()->household_no, 'first_name' => 'Maria', 'last_name' => 'Santos', 'contact_phone' => '+63 917-555-0123'],
            'emergency' => [
                'title' => 'Community flood report', 'category' => 'flood', 'priority' => 'high', 'location' => 'Purok 1',
                'description' => 'Rising river water', 'reported_at' => '2020-01-01T14:30',
            ],
            'health' => ['resident_id' => (string) Resident::factory()->create()->id, 'service_type' => 'consultation', 'visited_on' => '2020-01-01', 'visit_notes' => 'Imported consultation notes'],
            'budgets' => ['name' => 'Community health allocation', 'fiscal_year' => '2020', 'allocated_amount' => '1200.50'],
            'finance' => ['type' => 'income', 'transaction_date' => '2020-01-01', 'amount' => '10.25', 'description' => 'Community collection'],
        };
    }

    private function fillTemplate(string $content, string $format, array $values): UploadedFile
    {
        if ($format === 'csv') {
            $stream = fopen('php://temp', 'w+');
            fwrite($stream, $content);
            rewind($stream);
            $headings = fgetcsv($stream, 1048577, ',', '"', '');
            fseek($stream, 0, SEEK_END);
            fputcsv($stream, array_map(fn (string $heading): string => $values[ltrim($heading, "\xEF\xBB\xBF")] ?? '', $headings), ',', '"', '');
            rewind($stream);
            $filled = stream_get_contents($stream);
            fclose($stream);

            return UploadedFile::fake()->createWithContent('records.csv', $filled);
        }
        $path = tempnam(sys_get_temp_dir(), 'bibms-section-');
        $book = null;
        try {
            file_put_contents($path, $content);
            $book = (new XlsxReader)->load($path);
            $sheet = $book->getActiveSheet();
            foreach ($sheet->getRowIterator(1, 1) as $row) {
                foreach ($row->getCellIterator() as $cell) {
                    $sheet->setCellValueExplicit($cell->getColumn().'2', $values[$cell->getValue()] ?? '', DataType::TYPE_STRING);
                }
            }
            (new XlsxWriter($book))->save($path);

            return UploadedFile::fake()->createWithContent('records.xlsx', file_get_contents($path));
        } finally {
            $book?->disconnectWorksheets();
            unlink($path);
        }
    }

    #[DataProvider('staffSections')]
    public function test_staff_only_see_the_sections_they_can_import(string $role, array $sections): void
    {
        $this->actingAs(User::factory()->create(['role' => $role]));
        $response = $this->get(route('imports.index'))->assertOk();
        $page = $this->page($response->getContent());
        $links = $page->query('//nav[@aria-label="Import section"]/a');
        $this->assertSame(count($sections), $links->length);
        foreach ($sections as $type) {
            $label = ImportRecords::TYPES[$type]['label'];
            $link = $this->element($page, '//nav[@aria-label="Import section"]/a[normalize-space(.)="'.$label.'"]');
            $selection = $this->get($link->getAttribute('href'))->assertOk();
            $this->assertSame($type, $this->element($this->page($selection->getContent()), '//form[@enctype="multipart/form-data"]/input[@name="type"]')->getAttribute('value'));
        }
    }

    public static function staffSections(): array
    {
        return ['health' => ['health', ['health']], 'emergency' => ['emergency', ['emergency']], 'finance' => ['finance', ['budgets', 'finance']]];
    }
}
