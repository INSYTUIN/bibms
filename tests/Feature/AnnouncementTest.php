<?php

namespace Tests\Feature;

use App\Models\Announcement;
use App\Models\AnnouncementImage;
use App\Models\Resident;
use App\Models\User;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;
use Tests\TestCase;

class AnnouncementTest extends TestCase
{
    use LazilyRefreshDatabase;

    #[DataProvider('guestEndpoints')]
    public function test_announcements_require_login(string $method, string $path): void
    {
        $this->{$method}($path)->assertRedirectToRoute('login');
    }

    public static function guestEndpoints(): array
    {
        return ['index' => ['get', '/announcements'], 'create' => ['get', '/announcements/create'],
            'store' => ['post', '/announcements'], 'show' => ['get', '/announcements/1'],
            'edit' => ['get', '/announcements/1/edit'], 'update' => ['put', '/announcements/1'],
            'delete' => ['delete', '/announcements/1'], 'image' => ['get', '/announcements/1/images/1']];
    }

    #[DataProvider('postingRoles')]
    public function test_authorized_roles_can_publish_announcements_with_private_images(string $role, string $department): void
    {
        Storage::fake('local');
        $actor = User::factory()->create(['role' => $role]);
        $this->actingAs($actor)->get(route('announcements.create'))->assertOk();

        $this->post(route('announcements.store'), $this->postData() + [
            'images' => [UploadedFile::fake()->image('notice.jpg')],
            'author_id' => 99999, 'published_at' => '2000-01-01', 'version' => 99999,
        ])->assertRedirectToRoute('announcements.show', Announcement::query()->sole());

        $post = Announcement::query()->sole();
        $this->assertSame($actor->id, $post->author_id);
        $this->assertSame($department, $post->department);
        $this->assertSame(1, $post->version);
        $this->assertNotNull($post->published_at);
        $image = $post->images()->sole();
        Storage::disk('local')->assertExists($image->path);
        $this->get(route('announcements.images.show', [$post, $image]))->assertOk()
            ->assertHeader('Content-Type', 'image/jpeg')->assertHeader('X-Content-Type-Options', 'nosniff');
        $this->get(route('announcements.show', $post))->assertOk()->assertSeeText('Community notice');
    }

    public static function postingRoles(): array
    {
        return ['admin' => ['admin', 'general'], 'emergency' => ['emergency', 'emergency'], 'health' => ['health', 'health'], 'finance' => ['finance', 'finance']];
    }

    #[DataProvider('blockedPosters')]
    public function test_residents_and_unassigned_roles_cannot_post_or_manage_announcements(string $role): void
    {
        $post = Announcement::factory()->create();
        $user = User::factory()->create(['role' => $role, 'resident_id' => $role === 'resident' ? Resident::factory() : null]);
        $this->actingAs($user);

        $this->get(route('announcements.create'))->assertForbidden();
        $this->post(route('announcements.store'), $this->postData())->assertForbidden();
        $this->put(route('announcements.update', $post), $this->postData() + ['version' => 1])->assertForbidden();
        $this->delete(route('announcements.destroy', $post), ['version' => 1])->assertForbidden();
        $this->assertDatabaseCount('announcements', 1);
    }

    public static function blockedPosters(): array
    {
        return ['resident' => ['resident'], 'pending' => ['pending'], 'unknown' => ['unknown']];
    }

    #[DataProvider('residentAudiences')]
    public function test_resident_visibility_matches_the_selected_audience(string $audience, bool $visible): void
    {
        Storage::fake('local');
        $post = Announcement::factory()->create(['audience' => $audience, 'title' => 'Audience specific notice']);
        $image = $post->images()->create(['path' => UploadedFile::fake()->image('notice.png')->store('announcements', 'local'), 'mime_type' => 'image/png']);
        $this->actingAs(User::factory()->resident()->create());

        $index = $this->get(route('announcements.index'))->assertOk();
        $detail = $this->get(route('announcements.show', $post));
        $attachment = $this->get(route('announcements.images.show', [$post, $image]));
        if ($visible) {
            $index->assertSeeText('Audience specific notice');
            $detail->assertOk();
            $attachment->assertOk();
        } else {
            $index->assertDontSeeText('Audience specific notice');
            $detail->assertNotFound();
            $attachment->assertNotFound();
        }
    }

    public static function residentAudiences(): array
    {
        return ['staff only' => ['staff', false], 'residents' => ['residents', true], 'both' => ['both', true]];
    }

    public function test_staff_can_read_other_departments_staff_notices_without_editing_them(): void
    {
        $public = Announcement::factory()->create(['department' => 'finance', 'audience' => 'staff', 'title' => 'Staff coordination']);
        $private = Announcement::factory()->create(['audience' => 'residents', 'title' => 'RESIDENT NOTICE']);
        $this->actingAs(User::factory()->create(['role' => 'health']));

        $this->get(route('announcements.index'))->assertOk()->assertSeeText('Staff coordination')->assertDontSeeText('RESIDENT NOTICE');
        $this->get(route('announcements.show', $public))->assertOk();
        $this->get(route('announcements.show', $private))->assertNotFound();
        $this->get(route('announcements.edit', $public))->assertForbidden();
        $this->put(route('announcements.update', $public), [])->assertForbidden();
        $this->delete(route('announcements.destroy', $public), ['version' => 1])->assertForbidden();
    }

    public function test_staff_can_manage_their_own_resident_only_draft_but_other_accounts_cannot_read_it(): void
    {
        $author = User::factory()->create(['role' => 'health']);
        $post = Announcement::factory()->draft()->create(['author_id' => $author->id, 'department' => 'health', 'audience' => 'residents']);
        $this->actingAs($author)->get(route('announcements.edit', $post))->assertOk();
        $this->get(route('announcements.show', $post))->assertOk();
        $this->actingAs(User::factory()->resident()->create())->get(route('announcements.show', $post))->assertNotFound();
        $this->actingAs(User::factory()->create(['role' => 'finance']))->get(route('announcements.show', $post))->assertNotFound();
        $this->actingAs(User::factory()->create(['role' => 'admin']))->get(route('announcements.edit', $post))->assertOk();
    }

    public function test_staff_cannot_forge_another_posting_department(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'health']));

        $this->post(route('announcements.store'), array_replace($this->postData(), ['department' => 'finance']))->assertRedirect();

        $this->assertSame('health', Announcement::query()->sole()->department);
    }

    public function test_editing_can_replace_images_without_exceeding_the_three_image_limit(): void
    {
        Storage::fake('local');
        $author = User::factory()->create(['role' => 'health']);
        $post = Announcement::factory()->create(['author_id' => $author->id, 'department' => 'health']);
        $images = AnnouncementImage::factory()->count(3)->create(['announcement_id' => $post->id]);
        $this->actingAs($author);

        $this->put(route('announcements.update', $post), $this->postData() + ['version' => 1, 'images' => [UploadedFile::fake()->image('new.png')]])
            ->assertSessionHasErrors('images');
        $this->put(route('announcements.update', $post), $this->postData() + [
            'version' => 1, 'remove_images' => [$images[0]->id], 'images' => [UploadedFile::fake()->image('new.png')],
        ])->assertRedirectToRoute('announcements.show', $post);

        $this->assertCount(3, $post->images()->get());
        $this->assertSoftDeleted($images[0]);
        $this->assertSame(2, $post->fresh()->version);
    }

    public function test_images_from_other_announcements_cannot_be_removed_or_served_under_another_post(): void
    {
        $post = Announcement::factory()->create();
        $foreign = AnnouncementImage::factory()->create();
        $this->actingAs(User::factory()->create(['role' => 'admin']));

        $this->put(route('announcements.update', $post), $this->postData() + ['version' => 1, 'remove_images' => [$foreign->id]])
            ->assertSessionHasErrors('remove_images');
        $this->get(route('announcements.images.show', [$post, $foreign]))->assertNotFound();

        $this->assertNotSoftDeleted($foreign);
        $this->assertSame(1, $post->fresh()->version);
    }

    public function test_unpublishing_immediately_revokes_resident_access_to_the_post_and_its_images(): void
    {
        $post = Announcement::factory()->create();
        $image = AnnouncementImage::factory()->create(['announcement_id' => $post->id]);
        $this->actingAs(User::factory()->create(['role' => 'admin']));

        $this->put(route('announcements.update', $post), array_replace($this->postData(), ['publish' => 0, 'version' => 1]))
            ->assertRedirectToRoute('announcements.show', $post);

        $this->assertNull($post->fresh()->published_at);
        $this->actingAs(User::factory()->resident()->create())->get(route('announcements.show', $post))->assertNotFound();
        $this->get(route('announcements.images.show', [$post, $image]))->assertNotFound();
    }

    public function test_removed_posts_and_images_disappear_from_all_reading_routes(): void
    {
        $author = User::factory()->create(['role' => 'emergency']);
        $post = Announcement::factory()->create(['author_id' => $author->id, 'department' => 'emergency', 'title' => 'REMOVED NOTICE']);
        $image = AnnouncementImage::factory()->create(['announcement_id' => $post->id]);
        $this->actingAs(User::factory()->create(['role' => 'admin']));

        $this->delete(route('announcements.destroy', $post), ['version' => 1, 'password' => 'password', 'confirm_delete' => 1])->assertRedirectToRoute('announcements.index');

        $this->assertSoftDeleted($post);
        $this->get(route('announcements.show', $post))->assertNotFound();
        $this->get(route('announcements.images.show', [$post, $image]))->assertNotFound();
        $this->get(route('home'))->assertOk()->assertDontSeeText('REMOVED NOTICE');
    }

    public function test_stale_edits_and_deletions_preserve_the_newer_announcement(): void
    {
        $post = Announcement::factory()->create(['version' => 2, 'title' => 'Latest notice']);
        $this->actingAs(User::factory()->create(['role' => 'admin']));

        $this->put(route('announcements.update', $post), $this->postData() + ['version' => 1])->assertSessionHasErrors('version');
        $this->delete(route('announcements.destroy', $post), ['version' => 1, 'password' => 'password', 'confirm_delete' => 1])->assertSessionHasErrors('version');

        $this->assertSame('Latest notice', $post->fresh()->title);
        $this->assertNotSoftDeleted($post);
    }

    public function test_images_are_cleaned_up_if_the_database_save_fails(): void
    {
        Storage::fake('local');
        $this->actingAs(User::factory()->create(['role' => 'admin']));
        Event::listen('eloquent.creating: '.AnnouncementImage::class, function (): void {
            throw new RuntimeException('Simulated database failure.');
        });
        try {
            $this->post(route('announcements.store'), $this->postData() + ['images' => [UploadedFile::fake()->image('notice.jpg')]])->assertStatus(500);
        } finally {
            Event::forget('eloquent.creating: '.AnnouncementImage::class);
        }

        $this->assertDatabaseCount('announcements', 0);
        $this->assertDatabaseCount('announcement_images', 0);
        $this->assertSame([], Storage::disk('local')->allFiles('announcements'));
    }

    public function test_image_validation_rejects_non_images_svg_oversized_and_excess_uploads(): void
    {
        Storage::fake('local');
        $this->actingAs(User::factory()->create(['role' => 'admin']));

        $this->post(route('announcements.store'), $this->postData() + ['images' => [UploadedFile::fake()->create('unsafe.svg', 1, 'image/svg+xml')]])->assertSessionHasErrors('images.0');
        $this->post(route('announcements.store'), $this->postData() + ['images' => [UploadedFile::fake()->image('large.jpg')->size(2049)]])->assertSessionHasErrors('images.0');
        $this->post(route('announcements.store'), $this->postData() + ['images' => [UploadedFile::fake()->create('not-image.jpg', 1, 'text/plain')]])->assertSessionHasErrors('images.0');
        $this->post(route('announcements.store'), $this->postData() + ['images' => array_map(fn (): UploadedFile => UploadedFile::fake()->image('photo.jpg'), range(1, 4))])->assertSessionHasErrors('images');

        $this->assertDatabaseCount('announcements', 0);
        $this->assertSame([], Storage::disk('local')->allFiles('announcements'));
    }

    #[DataProvider('invalidPosts')]
    public function test_invalid_announcement_fields_do_not_create_posts(string $field, mixed $value): void
    {
        $this->actingAs(User::factory()->create(['role' => 'admin']));

        $this->post(route('announcements.store'), array_replace($this->postData(), [$field => $value]))->assertSessionHasErrors($field);

        $this->assertDatabaseCount('announcements', 0);
    }

    public static function invalidPosts(): array
    {
        return ['title missing' => ['title', ''], 'long title' => ['title', str_repeat('x', 151)],
            'body missing' => ['body', ''], 'long body' => ['body', str_repeat('x', 10001)],
            'audience' => ['audience', 'invalid'], 'department' => ['department', 'invalid'], 'publication' => ['publish', 'invalid']];
    }

    public function test_dashboard_previews_respect_audience_and_hide_drafts(): void
    {
        Announcement::factory()->create(['audience' => 'staff', 'title' => 'STAFF NOTICE']);
        Announcement::factory()->create(['audience' => 'residents', 'title' => 'RESIDENT NOTICE']);
        Announcement::factory()->create(['audience' => 'both', 'title' => 'SHARED NOTICE']);
        Announcement::factory()->draft()->create(['title' => 'DRAFT NOTICE']);
        $this->actingAs(User::factory()->resident()->create());

        $this->get(route('portal.index'))->assertOk()->assertSeeText(['RESIDENT NOTICE', 'SHARED NOTICE'])->assertDontSeeText(['STAFF NOTICE', 'DRAFT NOTICE']);
        $this->actingAs(User::factory()->create(['role' => 'finance']))->get(route('home'))->assertOk()
            ->assertSeeText(['STAFF NOTICE', 'SHARED NOTICE'])->assertDontSeeText(['RESIDENT NOTICE', 'DRAFT NOTICE']);
    }

    public function test_announcement_content_is_escaped_in_views(): void
    {
        $markup = '<script>alert("notice")</script>';
        $post = Announcement::factory()->create(['title' => $markup, 'body' => $markup]);
        $this->actingAs(User::factory()->resident()->create());

        $this->get(route('announcements.show', $post))->assertOk()->assertSee($markup)->assertDontSee($markup, false);
        $this->get(route('announcements.index'))->assertOk()->assertSee($markup)->assertDontSee($markup, false);
    }

    public function test_writes_recheck_the_authors_current_department_permission(): void
    {
        $author = User::factory()->create(['role' => 'health']);
        $post = Announcement::factory()->create(['author_id' => $author->id, 'department' => 'health']);
        User::query()->whereKey($author->id)->update(['role' => 'finance']);
        $this->actingAs($author);

        $this->put(route('announcements.update', $post), $this->postData() + ['version' => 1])->assertForbidden();
        $this->delete(route('announcements.destroy', $post), ['version' => 1])->assertForbidden();

        $this->assertSame(1, $post->fresh()->version);
        $this->assertNotSoftDeleted($post);
    }

    public function test_an_author_promoted_during_an_edit_keeps_the_existing_department(): void
    {
        $author = User::factory()->create(['role' => 'health']);
        $post = Announcement::factory()->create(['author_id' => $author->id, 'department' => 'health']);
        User::query()->whereKey($author->id)->update(['role' => 'admin']);
        $this->actingAs($author);

        $this->put(route('announcements.update', $post), $this->postData() + ['version' => 1])->assertRedirectToRoute('announcements.show', $post);

        $this->assertSame('health', $post->fresh()->department);
        $this->assertSame(2, $post->fresh()->version);
    }

    private function postData(): array
    {
        return ['title' => 'Community notice', 'body' => 'Barangay service details.', 'department' => 'general', 'audience' => 'both', 'publish' => 1];
    }
}
