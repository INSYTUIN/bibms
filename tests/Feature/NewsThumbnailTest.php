<?php

namespace Tests\Feature;

use App\Models\User;
use App\NewsThumbnail;
use GuzzleHttp\Promise\PromiseInterface;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class NewsThumbnailTest extends TestCase
{
    use LazilyRefreshDatabase;

    public function test_matching_thumbnails_are_cached_and_upgraded_to_https(): void
    {
        $this->actingAs(User::factory()->resident()->create());
        Http::preventStrayRequests();
        Http::fake([NewsThumbnail::FEED_URL.'*' => Http::response($this->feed('Digos community health update', 'http://www.bing.com/th?id=sample&pid=News'))]);

        $this->get(route('portal.news.thumbnail', ['title' => 'Digos community health update']))
            ->assertRedirect('https://www.bing.com/th?id=sample&pid=News');
        $this->get(route('portal.news.thumbnail', ['title' => 'Digos community health update']))
            ->assertRedirect('https://www.bing.com/th?id=sample&pid=News');

        Http::assertSentCount(1);
    }

    public function test_unrelated_news_images_are_not_used_as_a_story_thumbnail(): void
    {
        $this->actingAs(User::factory()->resident()->create());
        Http::fake([NewsThumbnail::FEED_URL.'*' => Http::response($this->feed('Unrelated regional sports tournament', 'https://www.bing.com/th?id=sample'))]);

        $this->get(route('portal.news.thumbnail', ['title' => 'Digos community health update']))
            ->assertRedirect(asset('news-placeholder.svg'));
    }

    public function test_punctuated_headlines_use_a_search_that_returns_the_available_article_image(): void
    {
        $title = '2,669 Davao del Sur BHWs receive ₱7.4M honorarium';
        $image = 'http://www.bing.com/th?id=ONUT.article-photo&pid=News';
        $this->actingAs(User::factory()->resident()->create());
        Http::preventStrayRequests();
        Http::fake([NewsThumbnail::FEED_URL.'*' => function (Request $request) use ($title, $image): PromiseInterface {
            return Http::response($request['q'] === $title ? $this->feed($title, $image) : '<rss><channel/></rss>');
        }]);

        $this->get(route('portal.news.thumbnail', ['title' => $title]))
            ->assertRedirect('https://www.bing.com/th?id=ONUT.article-photo&pid=News');

        Http::assertSentCount(1);
    }

    public function test_old_failed_lookups_do_not_hide_images_after_the_lookup_is_fixed(): void
    {
        $title = 'Digos community health update';
        Cache::put('news-thumbnail:v1:'.hash('sha256', $title), ['url' => null], 900);
        $this->actingAs(User::factory()->resident()->create());
        Http::preventStrayRequests();
        Http::fake([NewsThumbnail::FEED_URL.'*' => Http::response($this->feed($title, 'https://www.bing.com/th?id=available'))]);

        $this->get(route('portal.news.thumbnail', ['title' => $title]))->assertRedirect('https://www.bing.com/th?id=available');
        $this->get(route('portal.news.thumbnail', ['title' => $title]))->assertRedirect('https://www.bing.com/th?id=available');

        Http::assertSentCount(1);
    }

    #[DataProvider('unsafeImages')]
    public function test_unsafe_image_urls_are_replaced_with_the_local_placeholder(string $image): void
    {
        $this->actingAs(User::factory()->resident()->create());
        Http::preventStrayRequests();
        Http::fake([NewsThumbnail::FEED_URL.'*' => Http::response($this->feed('Digos community health update', $image))]);

        $this->get(route('portal.news.thumbnail', ['title' => 'Digos community health update']))
            ->assertRedirect(asset('news-placeholder.svg'));
    }

    public static function unsafeImages(): array
    {
        return ['script' => ['javascript:alert(1)'], 'other host' => ['https://example.com/th?id=image'],
            'local address' => ['https://127.0.0.1/th?id=image'], 'credentials' => ['https://user@www.bing.com/th?id=image'],
            'non standard port' => ['https://www.bing.com:8443/th?id=image'], 'lookalike host' => ['https://www.bing.com.evil.test/th?id=image'],
            'redirect path' => ['https://www.bing.com/redirect?url=example.com'], 'missing image' => ['']];
    }

    public function test_failed_image_lookup_is_cached_instead_of_repeatedly_calling_the_source(): void
    {
        $this->actingAs(User::factory()->resident()->create());
        Http::fake([NewsThumbnail::FEED_URL.'*' => Http::failedConnection()]);

        $this->get(route('portal.news.thumbnail', ['title' => 'Digos community health update']))->assertRedirect(asset('news-placeholder.svg'));
        $this->get(route('portal.news.thumbnail', ['title' => 'Digos community health update']))->assertRedirect(asset('news-placeholder.svg'));

        Http::assertSentCount(1);
    }

    #[DataProvider('brokenFeeds')]
    public function test_bad_thumbnail_responses_do_not_break_news_cards(string $body, int $status): void
    {
        $this->actingAs(User::factory()->resident()->create());
        Http::fake([NewsThumbnail::FEED_URL.'*' => Http::response($body, $status)]);

        $this->get(route('portal.news.thumbnail', ['title' => 'Digos community health update']))->assertRedirect(asset('news-placeholder.svg'));
    }

    public static function brokenFeeds(): array
    {
        return ['server failure' => ['', 503], 'redirect' => ['', 302], 'bad xml' => ['<rss>', 200],
            'oversized response' => [str_repeat('x', 1048577), 200],
            'entity definition' => ['<!DOCTYPE rss [<!ENTITY x SYSTEM "file:///etc/passwd">]><rss><channel/></rss>', 200]];
    }

    public function test_thumbnail_lookup_requires_a_bounded_headline(): void
    {
        $this->actingAs(User::factory()->resident()->create());
        Http::preventStrayRequests();

        $this->get(route('portal.news.thumbnail'))->assertSessionHasErrors('title');
        $this->get(route('portal.news.thumbnail', ['title' => str_repeat('x', 241)]))->assertSessionHasErrors('title');

        Http::assertNothingSent();
    }

    public function test_thumbnail_endpoint_is_private_to_verified_residents(): void
    {
        Http::preventStrayRequests();
        $this->get(route('portal.news.thumbnail', ['title' => 'Digos news']))->assertRedirectToRoute('login');
        $this->actingAs(User::factory()->create(['role' => 'pending']))
            ->get(route('portal.news.thumbnail', ['title' => 'Digos news']))->assertForbidden();

        Http::assertNothingSent();
    }

    private function feed(string $title, string $image): string
    {
        return '<rss xmlns:News="urn:news"><channel><item><title>'.htmlspecialchars($title, ENT_XML1).'</title><News:Image>'.htmlspecialchars($image, ENT_XML1).'</News:Image></item></channel></rss>';
    }
}
