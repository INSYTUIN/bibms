<?php

namespace Tests\Feature;

use App\Models\Household;
use App\Models\Purok;
use App\Models\User;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Pagination\LengthAwarePaginator;
use Tests\TestCase;

class HouseholdTest extends TestCase
{
    use LazilyRefreshDatabase;

    public function test_the_register_shows_real_records_in_household_number_order_with_pagination(): void
    {
        $user = User::factory()->make(['role' => 'admin']);
        Household::factory()->count(11)->sequence(
            fn ($sequence) => ['household_no' => sprintf('HH-%04d', 11 - $sequence->index)]
        )->create();

        $this->actingAs($user)->get(route('households.index'))
            ->assertOk()
            ->assertSeeText('11 households registered')
            ->assertSeeTextInOrder(['HH-0001', 'HH-0010'])
            ->assertDontSeeText('HH-0011')
            ->assertSee(route('households.index', ['page' => 2]))
            ->assertViewHas('households', fn (LengthAwarePaginator $households): bool => $households->count() === 10);
    }

    public function test_the_second_page_shows_the_remaining_households(): void
    {
        $user = User::factory()->make(['role' => 'admin']);
        Household::factory()->count(11)->sequence(
            fn ($sequence) => ['household_no' => sprintf('HH-%04d', $sequence->index + 1)]
        )->create();

        $this->actingAs($user)->get(route('households.index', ['page' => 2]))
            ->assertOk()
            ->assertSeeText('HH-0011')
            ->assertDontSeeText('HH-0001');
    }

    public function test_an_empty_register_invites_admins_to_add_the_first_household(): void
    {
        $user = User::factory()->make(['role' => 'admin']);

        $this->actingAs($user)->get(route('households.index'))
            ->assertOk()
            ->assertSeeText('0 households registered')
            ->assertSeeText('No households recorded yet.')
            ->assertSee('href="'.route('puroks.create').'"', false);
    }

    public function test_an_out_of_range_page_links_back_to_existing_records(): void
    {
        $user = User::factory()->make(['role' => 'admin']);
        Household::factory()->create();

        $this->actingAs($user)->get(route('households.index', ['page' => 99]))
            ->assertOk()
            ->assertSeeText('No households on this page.')
            ->assertSeeText('Return to the household register')
            ->assertDontSeeText('No households recorded yet.');
    }

    public function test_admins_can_open_the_household_form(): void
    {
        $user = User::factory()->make(['role' => 'admin']);

        Purok::factory()->create();
        $this->actingAs($user)->get(route('households.create'))
            ->assertOk()
            ->assertSeeText('All fields are required.')
            ->assertSeeText('Save household')
            ->assertDontSee('name="contact_phone"', false)
            ->assertSee('action="'.route('households.store').'"', false)
            ->assertSee('href="'.route('households.index').'"', false);
    }

    public function test_admins_can_save_a_household_without_a_contact_number(): void
    {
        $user = User::factory()->make(['role' => 'admin']);
        $purok = Purok::factory()->create();
        $payload = ['household_no' => 'HH-0001', 'purok_id' => $purok->id, 'survey_date' => '2026-01-15'];

        $this->actingAs($user)->post(route('households.store'), $payload)
            ->assertRedirectToRoute('households.show', Household::sole())
            ->assertSessionHas('success', 'Household added successfully.');

        $this->assertDatabaseHas('households', ['household_no' => 'HH-0001', 'purok_id' => $purok->id, 'contact_phone' => null]);
        $this->assertSame('2026-01-15', Household::query()->sole()->survey_date->format('Y-m-d'));
        $this->assertDatabaseCount('households', 1);
    }

    public function test_household_creation_ignores_the_old_contact_number_field(): void
    {
        $user = User::factory()->make(['role' => 'admin']);
        $purok = Purok::factory()->create();
        $payload = [
            'household_no' => 'HH-0001', 'purok_id' => $purok->id,
            'survey_date' => '2026-01-15', 'contact_phone' => '09171234567',
        ];

        $this->actingAs($user)->post(route('households.store'), $payload)
            ->assertRedirectToRoute('households.show', Household::sole());

        $this->assertDatabaseHas('households', ['household_no' => 'HH-0001', 'purok_id' => $purok->id, 'contact_phone' => null]);
        $this->assertSame('2026-01-15', Household::query()->sole()->survey_date->format('Y-m-d'));
    }

    public function test_required_fields_are_validated_before_saving(): void
    {
        $user = User::factory()->make(['role' => 'admin']);

        $this->actingAs($user)->from(route('households.create'))->post(route('households.store'), [])
            ->assertRedirectToRoute('households.create')
            ->assertSessionHasErrors([
                'household_no' => 'The house number field is required.',
                'purok_id' => 'The purok field is required.',
                'survey_date' => 'The survey date field is required.',
            ]);

        $this->assertDatabaseCount('households', 0);
    }

    public function test_duplicate_household_numbers_are_rejected_without_overwriting_records(): void
    {
        $user = User::factory()->make(['role' => 'admin']);
        $household = Household::factory()->create(['household_no' => 'HH-0001', 'survey_date' => '2026-01-01']);

        $this->actingAs($user)->from(route('households.create'))->post(route('households.store'), [
            'household_no' => 'HH-0001', 'purok_id' => Purok::factory()->create(['name' => 'Purok 2'])->id, 'survey_date' => '2026-01-02',
        ])->assertRedirectToRoute('households.create')
            ->assertSessionHasErrors(['household_no' => Household::DUPLICATE_NUMBER]);

        $this->assertDatabaseCount('households', 1);
        $this->assertSame('2026-01-01', $household->fresh()->survey_date->format('Y-m-d'));
    }

    public function test_validation_errors_preserve_input_and_explain_which_fields_need_attention(): void
    {
        $user = User::factory()->make(['role' => 'admin']);

        Purok::factory()->create();
        $this->actingAs($user)->followingRedirects()
            ->from(route('households.create'))->post(route('households.store'), ['household_no' => 'HH-0099'])
            ->assertOk()
            ->assertSee('value="HH-0099"', false)
            ->assertSeeText('Please check the highlighted fields and try again.')
            ->assertSeeText('The purok field is required.')
            ->assertSee('aria-describedby="purok-help purok-error"', false);
    }

    public function test_household_details_are_escaped_in_the_register(): void
    {
        $user = User::factory()->make(['role' => 'admin']);
        $details = [
            'household_no' => '<b>HH-1</b>', 'purok' => '<b>Purok</b>',
        ];
        Household::factory()->for(Purok::factory()->create(['name' => $details['purok']]))->createQuietly([
            'household_no' => $details['household_no'],
        ]);

        $response = $this->actingAs($user)->get(route('households.index'));

        $response->assertOk();
        foreach ($details as $value) {
            $response->assertSee($value)->assertDontSee($value, false);
        }
    }
}
