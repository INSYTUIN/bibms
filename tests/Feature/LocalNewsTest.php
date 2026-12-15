<?php

namespace Tests\Feature;

use App\LocalNews;
use App\Models\User;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class LocalNewsTest extends TestCase
{
    use LazilyRefreshDatabase;

    public function test_portal_places_collapsible_news_at_the_bottom_without_waiting_for_external_requests(): void
    {
        Http::preventStrayRequests();
        $this->actingAs(User::factory()->resident()->create());

        $this->get(route('portal.index'))->assertOk()
            ->assertSeeInOrder([
                'id="resident-service-shortcuts"', 'id="announcements-title"', 'id="agenda-title"',
                'id="barangay-projects"', 'id="local-news-title"',
            ], false)
            ->assertSee('data-news-disclosure open', false)
            ->assertSeeText(['Local news', 'Show news', 'Hide news'])
            ->assertSee('data-local-news="'.route('portal.news').'"', false);
        Http::assertNothingSent();
    }

    public function test_guest_news_requests_require_sign_in(): void
    {
        $this->get('/portal/news')->assertRedirectToRoute('login');
    }

    #[DataProvider('blockedRoles')]
    public function test_only_linked_residents_can_load_portal_headlines(string $role): void
    {
        Http::preventStrayRequests();
        $this->actingAs(User::factory()->create(['role' => $role]));

        $this->get(route('portal.news'))->assertForbidden();

        Http::assertNothingSent();
    }

    public static function blockedRoles(): array
    {
        return ['admin' => ['admin'], 'emergency' => ['emergency'], 'health' => ['health'], 'finance' => ['finance'], 'pending' => ['pending'], 'unlinked resident' => ['resident']];
    }

    public function test_local_headlines_are_prioritized_limited_and_cached_with_manila_dates(): void
    {
        $this->signInResident();
        Http::fake([LocalNews::FEED_URL => Http::response($this->feed([
            ['title' => 'Mindanao regional update', 'url' => 'https://news.google.com/rss/articles/region', 'date' => 'Fri, 13 Nov 2026 07:30:00 GMT'],
            ['title' => 'Digos community update - Local Publisher', 'url' => 'https://news.google.com/rss/articles/digos', 'date' => 'Fri, 13 Nov 2026 06:00:00 GMT'],
            ['title' => 'Bansalan local update', 'url' => 'https://news.google.com/rss/articles/bansalan', 'date' => 'Fri, 13 Nov 2026 05:00:00 GMT'],
            ['title' => 'Davao del Sur community update', 'url' => 'https://news.google.com/rss/articles/province', 'date' => 'Fri, 13 Nov 2026 04:00:00 GMT'],
        ]))]);

        $response = $this->get(route('portal.news'))->assertOk()
            ->assertSeeText(['Digos community update', 'Bansalan local update', 'Davao del Sur community update', 'Local Publisher', 'Nov 13, 2026', '2:00 PM'])
            ->assertDontSeeText('Mindanao regional update');

        $this->assertCount(3, $response->viewData('news')['items']);
        $this->assertSame('Digos community update', $response->viewData('news')['items'][0]['title']);
        $this->get(route('portal.news'))->assertOk();
        Http::assertSentCount(1);
    }

    public function test_feed_failure_serves_saved_headlines_and_backs_off_repeated_requests(): void
    {
        $this->signInResident();
        Http::fakeSequence()->push($this->feed([['title' => 'Digos saved headline']]))->pushStatus(503);
        $this->get(route('portal.news'))->assertOk();
        $this->travel(16)->minutes();

        $this->get(route('portal.news'))->assertOk()->assertSeeText(['Digos saved headline', 'Showing saved headlines']);

        $this->get(route('portal.news'))->assertOk()->assertSeeText('Digos saved headline');
        Http::assertSentCount(2);
    }

    public function test_saved_headlines_are_not_retained_after_the_one_day_fallback_expires(): void
    {
        $this->signInResident();
        Http::fakeSequence()->push($this->feed([['title' => 'Digos expired headline']]))->pushStatus(503);
        $this->get(route('portal.news'))->assertOk();
        $this->travel(25)->hours();

        $this->get(route('portal.news'))->assertOk()->assertDontSeeText('Digos expired headline')
            ->assertSeeText('Local headlines are temporarily unavailable.');

        Http::assertSentCount(2);
    }

    public function test_network_failure_returns_an_unavailable_message_instead_of_breaking_the_portal(): void
    {
        $this->signInResident();
        Http::fake([LocalNews::FEED_URL => Http::failedConnection()]);

        $this->get(route('portal.news'))->assertOk()->assertSeeText('Local headlines are temporarily unavailable.');
    }

    #[DataProvider('invalidFeeds')]
    public function test_unusable_feed_responses_have_a_safe_fallback(string $body): void
    {
        $this->signInResident();
        Http::fake([LocalNews::FEED_URL => Http::response($body)]);

        $this->get(route('portal.news'))->assertOk()->assertSeeText('Local headlines are temporarily unavailable.');
    }

    public static function invalidFeeds(): array
    {
        return ['html' => ['<html><body>Blocked</body></html>'], 'malformed xml' => ['<rss><channel>'],
            'external entity' => ['<!DOCTYPE rss [<!ENTITY external SYSTEM "file:///etc/passwd">]><rss><channel><title>&external;</title></channel></rss>'],
            'oversized feed' => [str_repeat('x', 1048577)]];
    }

    #[DataProvider('unsafeLinks')]
    public function test_news_links_cannot_point_to_unapproved_or_executable_urls(string $url): void
    {
        $this->signInResident();
        Http::fake([LocalNews::FEED_URL => Http::response($this->feed([['title' => 'Unsafe headline', 'url' => $url]]))]);

        $this->get(route('portal.news'))->assertOk()->assertDontSeeText('Unsafe headline');
    }

    public static function unsafeLinks(): array
    {
        return ['script' => ['javascript:alert(1)'], 'plain http' => ['http://news.google.com/rss/articles/test'],
            'other host' => ['https://example.com/rss/articles/test'], 'lookalike host' => ['https://news.google.com.evil.test/rss/articles/test'],
            'credentials' => ['https://user@news.google.com/rss/articles/test'], 'port' => ['https://news.google.com:8443/rss/articles/test'],
            'unapproved path' => ['https://news.google.com/redirect?url=example.com']];
    }

    public function test_old_future_invalid_and_duplicate_items_do_not_fill_the_news_section(): void
    {
        $this->signInResident();
        Http::fake([LocalNews::FEED_URL => Http::response($this->feed([
            ['title' => 'Old headline', 'date' => 'Sun, 01 Nov 2026 07:00:00 GMT', 'url' => 'https://news.google.com/rss/articles/old'],
            ['title' => 'Future headline', 'date' => 'Sat, 14 Nov 2026 07:00:00 GMT', 'url' => 'https://news.google.com/rss/articles/future'],
            ['title' => 'Bad date headline', 'date' => 'not-a-date', 'url' => 'https://news.google.com/rss/articles/date'],
            ['title' => 'Valid local update'], ['title' => 'Valid local update'],
        ]))]);

        $response = $this->get(route('portal.news'))->assertOk()->assertSeeText('Valid local update')
            ->assertDontSeeText(['Old headline', 'Future headline', 'Bad date headline']);

        $this->assertCount(1, $response->viewData('news')['items']);
    }

    public function test_external_headline_markup_is_never_rendered_as_html(): void
    {
        $this->signInResident();
        Http::fake([LocalNews::FEED_URL => Http::response($this->feed([
            ['title' => '<img src=x onerror=alert(1)>Digos update', 'source' => '<script>alert(1)</script>Publisher'],
        ]))]);

        $this->get(route('portal.news'))->assertOk()->assertSeeText('Digos update')
            ->assertDontSee('<img src=x', false)->assertDontSee('<script>', false)
            ->assertSee('rel="noopener noreferrer"', false);
    }

    private function signInResident(): void
    {
        $this->travelTo(Carbon::parse('2026-11-13 08:00:00', 'UTC'));
        $this->actingAs(User::factory()->resident()->create());
        Http::preventStrayRequests();
    }

    private function feed(array $items): string
    {
        $body = '<rss version="2.0"><channel><title>Local news</title>';
        foreach ($items as $item) {
            $item = array_replace(['title' => 'Local update', 'source' => 'Local Publisher', 'url' => 'https://news.google.com/rss/articles/example', 'date' => 'Fri, 13 Nov 2026 07:00:00 GMT'], $item);
            $body .= '<item><title>'.htmlspecialchars($item['title'], ENT_XML1).'</title><link>'.htmlspecialchars($item['url'], ENT_XML1).'</link><source>'.htmlspecialchars($item['source'], ENT_XML1).'</source><pubDate>'.$item['date'].'</pubDate></item>';
        }

        return $body.'</channel></rss>';
    }
}
