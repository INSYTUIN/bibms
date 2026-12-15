<?php

namespace Tests\Feature;

use App\Models\BarangayProject;
use App\Models\Budget;
use App\Models\FinanceTransaction;
use App\Models\User;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Carbon;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class BarangayProjectTest extends TestCase
{
    use LazilyRefreshDatabase;

    #[DataProvider('financeRoles')]
    public function test_finance_staff_can_create_drafts_and_publish_projects_with_current_budget_totals(string $role): void
    {
        $budget = Budget::factory()->create(['allocated_cents' => 1000000, 'fiscal_year' => 2020]);
        $staff = User::factory()->create(['role' => $role]);
        $this->actingAs($staff)->get(route('projects.create'))->assertOk();

        $this->post(route('projects.store'), $this->projectData($budget))->assertRedirectToRoute('projects.edit', BarangayProject::query()->sole());

        $project = BarangayProject::query()->sole();
        $this->assertNull($project->published_at);
        $this->assertSame($budget->id, $project->budget_id);
        $this->assertSame($staff->id, $project->updated_by);
        $this->get(route('projects.index'))->assertOk()->assertSeeText('Bridge rehabilitation');
        $this->get(route('projects.edit', $project))->assertOk()->assertSee('value="Bridge rehabilitation"', false);
        $this->put(route('projects.update', $project), array_replace($this->projectData($budget), [
            'version' => 1, 'publish' => 1, 'status' => 'ongoing', 'progress' => 35,
        ]))->assertRedirectToRoute('projects.edit', $project);
        $this->assertNotNull($project->fresh()->published_at);
        $this->assertSame(35, $project->fresh()->progress);
        $this->actingAs(User::factory()->resident()->create())->get(route('portal.projects.show', $project))->assertOk()->assertSeeText('35%');
    }

    public static function financeRoles(): array
    {
        return ['admin' => ['admin'], 'finance' => ['finance']];
    }

    #[DataProvider('otherRoles')]
    public function test_other_roles_cannot_manage_project_publications(string $role): void
    {
        $project = BarangayProject::factory()->create();
        $this->actingAs(User::factory()->create(['role' => $role]));

        $this->get(route('projects.index'))->assertForbidden();
        $this->get(route('projects.create'))->assertForbidden();
        $this->get(route('projects.edit', $project))->assertForbidden();
        $this->post(route('projects.store'), [])->assertForbidden();
        $this->put(route('projects.update', $project), [])->assertForbidden();
        $this->assertDatabaseCount('barangay_projects', 1);
    }

    public static function otherRoles(): array
    {
        return ['resident' => ['resident'], 'health' => ['health'], 'emergency' => ['emergency'], 'pending' => ['pending']];
    }

    public function test_guests_cannot_manage_project_publications(): void
    {
        $project = BarangayProject::factory()->create();

        $this->get(route('projects.index'))->assertRedirectToRoute('login');
        $this->get(route('projects.create'))->assertRedirectToRoute('login');
        $this->get(route('projects.edit', $project))->assertRedirectToRoute('login');
        $this->post(route('projects.store'), [])->assertRedirectToRoute('login');
        $this->put(route('projects.update', $project), [])->assertRedirectToRoute('login');
    }

    public function test_residents_see_only_published_projects_and_cannot_open_drafts_or_future_publications(): void
    {
        $this->travelTo(Carbon::parse('2020-03-01'));
        $published = BarangayProject::factory()->published()->create(['title' => 'PUBLIC PROJECT']);
        $draft = BarangayProject::factory()->create(['title' => 'DRAFT PROJECT']);
        $future = BarangayProject::factory()->create(['title' => 'FUTURE PROJECT', 'published_at' => '2020-03-02 00:00:00']);
        $this->actingAs(User::factory()->resident()->create());

        $this->get(route('portal.projects.index'))->assertRedirect(route('portal.index').'#barangay-projects');
        $this->get(route('portal.index'))->assertOk()
            ->assertSee('data-projects-disclosure open', false)
            ->assertSeeText(['Show projects', 'Hide projects', 'PUBLIC PROJECT'])
            ->assertDontSeeText(['DRAFT PROJECT', 'FUTURE PROJECT']);
        $this->get(route('portal.projects.show', $published))->assertOk()
            ->assertSee('href="'.route('portal.index').'#barangay-projects"', false);
        $this->get(route('portal.projects.show', $draft))->assertNotFound();
        $this->get(route('portal.projects.show', $future))->assertNotFound();
    }

    public function test_project_pagination_stays_on_the_overview_and_links_back_to_the_projects_section(): void
    {
        $oldest = BarangayProject::factory()->published()->create([
            'title' => 'EARLIEST PROJECT', 'published_at' => now()->subDays(10),
        ]);
        BarangayProject::factory()->published()->count(12)->create();
        $this->actingAs(User::factory()->resident()->create());

        $pageTwo = route('portal.index', ['projects_page' => 2]);
        $this->get(route('portal.index'))->assertOk()->assertDontSeeText($oldest->title)
            ->assertSee($pageTwo.'#barangay-projects');
        $this->get($pageTwo)->assertOk()->assertSeeText($oldest->title)
            ->assertSeeText(['Upcoming activities', 'Local news']);
        $this->get(route('portal.projects.index', ['page' => 2]))->assertRedirect($pageTwo.'#barangay-projects');
    }

    public function test_project_finances_use_exact_posted_expenses_without_leaking_ledger_data(): void
    {
        $budget = Budget::factory()->create(['allocated_cents' => 100010, 'notes' => 'PRIVATE BUDGET NOTE']);
        $project = BarangayProject::factory()->published()->create(['budget_id' => $budget->id]);
        FinanceTransaction::factory()->expense($budget)->create(['amount_cents' => 12345, 'description' => 'PRIVATE LEDGER DETAIL', 'party_name' => 'PRIVATE PAYEE', 'notes' => 'PRIVATE TRANSACTION NOTE']);
        FinanceTransaction::factory()->expense($budget)->create(['amount_cents' => 88888, 'status' => 'voided']);
        FinanceTransaction::factory()->create(['amount_cents' => 99999]);
        $this->actingAs(User::factory()->resident()->create());

        $this->get(route('portal.projects.show', $project))->assertOk()->assertSeeText(['₱1,000.10', '₱123.45', '₱876.65'])
            ->assertDontSeeText(['PRIVATE BUDGET NOTE', 'PRIVATE LEDGER DETAIL', 'PRIVATE PAYEE', 'PRIVATE TRANSACTION NOTE', '₱888.88']);
    }

    public function test_unpublishing_a_project_immediately_removes_resident_access(): void
    {
        $project = BarangayProject::factory()->published()->create();
        $this->actingAs(User::factory()->create(['role' => 'finance']));

        $this->put(route('projects.update', $project), array_replace($this->projectData($project->budget), ['version' => 1, 'publish' => 0]))
            ->assertRedirectToRoute('projects.edit', $project);

        $this->assertNull($project->fresh()->published_at);
        $this->actingAs(User::factory()->resident()->create())->get(route('portal.projects.show', $project))->assertNotFound();
    }

    public function test_a_budget_cannot_be_published_under_multiple_projects(): void
    {
        $project = BarangayProject::factory()->create();
        $this->actingAs(User::factory()->create(['role' => 'finance']));

        $this->post(route('projects.store'), $this->projectData($project->budget))->assertSessionHasErrors('budget_id');

        $this->assertDatabaseCount('barangay_projects', 1);
    }

    public function test_existing_projects_cannot_be_reassigned_to_another_budget_by_forged_fields(): void
    {
        $project = BarangayProject::factory()->create();
        $other = Budget::factory()->create();
        $this->actingAs(User::factory()->create(['role' => 'finance']));

        $this->put(route('projects.update', $project), $this->projectData($other) + ['version' => 1, 'updated_by' => 99999, 'published_at' => '2000-01-01'])
            ->assertRedirectToRoute('projects.edit', $project);

        $this->assertSame($project->budget_id, $project->fresh()->budget_id);
        $this->assertNull($project->fresh()->published_at);
        $this->assertNotSame(99999, $project->fresh()->updated_by);
    }

    public function test_stale_project_edits_cannot_overwrite_a_newer_update(): void
    {
        $project = BarangayProject::factory()->create(['version' => 2, 'title' => 'Newer title']);
        $this->actingAs(User::factory()->create(['role' => 'finance']));

        $this->put(route('projects.update', $project), $this->projectData($project->budget) + ['version' => 1])
            ->assertSessionHasErrors('version');

        $this->assertSame('Newer title', $project->fresh()->title);
    }

    #[DataProvider('invalidProjectValues')]
    public function test_invalid_project_values_are_rejected(string $field, mixed $value): void
    {
        $budget = Budget::factory()->create();
        $this->actingAs(User::factory()->create(['role' => 'finance']));

        $this->post(route('projects.store'), array_replace($this->projectData($budget), [$field => $value]))->assertSessionHasErrors($field);

        $this->assertDatabaseCount('barangay_projects', 0);
    }

    public static function invalidProjectValues(): array
    {
        return [
            'title missing' => ['title', ''], 'location missing' => ['location', ''], 'description missing' => ['description', ''],
            'unknown status' => ['status', 'invalid'], 'negative progress' => ['progress', -1],
            'over 100' => ['progress', 101], 'decimal progress' => ['progress', 50.5],
            'invalid visibility' => ['publish', 'invalid'], 'unknown budget' => ['budget_id', 99999],
            'planned progress' => ['progress', 20],
        ];
    }

    public function test_completed_projects_require_100_percent_progress(): void
    {
        $budget = Budget::factory()->create();
        $this->actingAs(User::factory()->create(['role' => 'finance']));

        $this->post(route('projects.store'), array_replace($this->projectData($budget), ['status' => 'completed', 'progress' => 99]))->assertSessionHasErrors('progress');
        $this->post(route('projects.store'), array_replace($this->projectData($budget), ['status' => 'completed', 'progress' => 100]))->assertRedirect();

        $this->assertSame(100, BarangayProject::query()->sole()->progress);
    }

    public function test_project_text_is_escaped_in_resident_views(): void
    {
        $markup = '<script>alert("project")</script>';
        $project = BarangayProject::factory()->published()->create(['title' => $markup, 'description' => $markup, 'location' => $markup]);
        $this->actingAs(User::factory()->resident()->create());

        $this->get(route('portal.projects.show', $project))->assertOk()->assertSee($markup)->assertDontSee($markup, false);
        $this->get(route('portal.index'))->assertOk()->assertSee($markup)->assertDontSee($markup, false);
    }

    private function projectData(Budget $budget): array
    {
        return ['budget_id' => $budget->id, 'title' => 'Bridge rehabilitation', 'location' => 'Balutakay bridge', 'description' => 'Repairing the community bridge.', 'status' => 'planned', 'progress' => 0, 'publish' => 0];
    }
}
