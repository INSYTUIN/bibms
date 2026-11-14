<?php

namespace Tests\Feature;

use App\Models\Household;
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
            ->assertSee('href="'.route('households.create').'"', false);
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

        $this->actingAs($user)->get(route('households.create'))
            ->assertOk()
            ->assertSeeText('All fields are required except the contact number.')
            ->assertSeeText('Save household')
            ->assertSee('action="'.route('households.store').'"', false)
            ->assertSee('href="'.route('households.index').'"', false);
    }

    public function test_admins_can_save_a_household_without_a_contact_number(): void
    {
        $user = User::factory()->make(['role' => 'admin']);
        $payload = ['household_no' => 'HH-0001', 'purok' => 'Purok 1', 'address' => 'Balutakay'];

        $this->actingAs($user)->post(route('households.store'), $payload)
            ->assertRedirectToRoute('households.index')
            ->assertSessionHas('success', 'Household added successfully.');

        $this->assertDatabaseHas('households', [...$payload, 'contact_phone' => null]);
        $this->assertDatabaseCount('households', 1);
    }

    public function test_a_saved_household_keeps_its_contact_number(): void
    {
        $user = User::factory()->make(['role' => 'admin']);
        $payload = [
            'household_no' => 'HH-0001', 'purok' => 'Purok 1',
            'address' => 'Balutakay', 'contact_phone' => '09171234567',
        ];

        $this->actingAs($user)->post(route('households.store'), $payload)
            ->assertRedirectToRoute('households.index');

        $this->assertDatabaseHas('households', $payload);
    }

    public function test_required_fields_are_validated_before_saving(): void
    {
        $user = User::factory()->make(['role' => 'admin']);

        $this->actingAs($user)->from(route('households.create'))->post(route('households.store'), [])
            ->assertRedirectToRoute('households.create')
            ->assertSessionHasErrors([
                'household_no' => 'The household no field is required.',
                'purok' => 'The purok field is required.',
                'address' => 'The address field is required.',
            ]);

        $this->assertDatabaseCount('households', 0);
    }

    public function test_duplicate_household_numbers_are_rejected_without_overwriting_records(): void
    {
        $user = User::factory()->make(['role' => 'admin']);
        $household = Household::factory()->create(['household_no' => 'HH-0001', 'address' => 'Original address']);

        $this->actingAs($user)->from(route('households.create'))->post(route('households.store'), [
            'household_no' => 'HH-0001', 'purok' => 'Purok 2', 'address' => 'Different address',
        ])->assertRedirectToRoute('households.create')
            ->assertSessionHasErrors(['household_no' => 'The household no has already been taken.']);

        $this->assertDatabaseCount('households', 1);
        $this->assertSame('Original address', $household->fresh()->address);
    }

    public function test_validation_errors_preserve_input_and_explain_which_fields_need_attention(): void
    {
        $user = User::factory()->make(['role' => 'admin']);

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
            'address' => '<script>alert(1)</script>', 'contact_phone' => '<b>0917</b>',
        ];
        Household::factory()->create($details);

        $response = $this->actingAs($user)->get(route('households.index'));

        $response->assertOk();
        foreach ($details as $value) {
            $response->assertSee($value)->assertDontSee($value, false);
        }
    }
}
