<?php

namespace App;

use Carbon\CarbonImmutable;
use Exception;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use UnexpectedValueException;

class LocalNews
{
    public const FEED_URL = 'https://news.google.com/rss/search?q=%22Davao%20del%20Sur%22%20OR%20Digos%20OR%20Bansalan%20OR%20Matanao%20OR%20Mindanao%20when%3A7d&hl=en-PH&gl=PH&ceid=PH%3Aen';

    public const SEARCH_URL = 'https://news.google.com/search?q=%22Davao%20del%20Sur%22%20OR%20Mindanao&hl=en-PH&gl=PH&ceid=PH%3Aen';

    /** @return array{items: list<array{title: string, url: string, source: string, published_at: string}>, fetched_at: ?string, unavailable: bool} */
    public function latest(): array
    {
        $cached = Cache::get('local-news:current:v1');
        if ($cached !== null) {
            return $cached;
        }

        try {
            $response = Http::accept('application/rss+xml')->connectTimeout(2)->timeout(4)
                ->withOptions(['allow_redirects' => false])->get(self::FEED_URL)->throw();
            if (! $response->successful()) {
                throw new UnexpectedValueException('The news feed did not return a successful response.');
            }
            $result = ['items' => $this->parse($response->body()), 'fetched_at' => now()->toIso8601String(), 'unavailable' => false];
            Cache::put('local-news:last-good:v1', $result, 86400);
            Cache::put('local-news:current:v1', $result, 900);
        } catch (ConnectionException|RequestException|UnexpectedValueException) {
            $result = Cache::get('local-news:last-good:v1', ['items' => [], 'fetched_at' => null]);
            $result['unavailable'] = true;
            Cache::put('local-news:current:v1', $result, 300);
        }

        return $result;
    }

    /** @return list<array{title: string, url: string, source: string, published_at: string}> */
    private function parse(string $body): array
    {
        if (strlen($body) > 1048576 || preg_match('/<!DOCTYPE|<!ENTITY/i', $body)) {
            throw new UnexpectedValueException('Unsupported news feed.');
        }
        $previousErrors = libxml_use_internal_errors(true);
        try {
            $xml = simplexml_load_string($body, options: LIBXML_NONET);
            if ($xml === false || $xml->getName() !== 'rss' || ! isset($xml->channel)) {
                throw new UnexpectedValueException('Invalid news feed.');
            }
            $items = [];
            foreach ($xml->channel->item as $item) {
                $title = trim(strip_tags((string) $item->title));
                $source = trim(strip_tags((string) $item->source));
                $url = trim((string) $item->link);
                $parts = parse_url($url);
                if ($title === '' || $source === '' || $parts === false
                    || ($parts['scheme'] ?? '') !== 'https' || ($parts['host'] ?? '') !== 'news.google.com'
                    || isset($parts['user']) || isset($parts['pass']) || isset($parts['port'])
                    || ! str_starts_with($parts['path'] ?? '', '/rss/articles/')) {
                    continue;
                }
                $date = trim((string) $item->pubDate);
                if ($date === '') {
                    continue;
                }
                try {
                    $publishedAt = CarbonImmutable::parse($date);
                } catch (Exception) {
                    continue;
                }
                if ($publishedAt->lt(now()->subDays(7)) || $publishedAt->gt(now()->addMinutes(5))) {
                    continue;
                }
                if (str_ends_with($title, ' - '.$source)) {
                    $title = substr($title, 0, -strlen(' - '.$source));
                }
                $items[$url] = [
                    'title' => mb_substr($title, 0, 240), 'url' => $url,
                    'source' => mb_substr($source, 0, 100), 'published_at' => $publishedAt->toIso8601String(),
                ];
            }
            $items = array_values($items);
            usort($items, function (array $left, array $right): int {
                $localPattern = '/Davao del Sur|Digos|Bansalan|Matanao|Hagonoy|Magsaysay/i';
                $localOrder = preg_match($localPattern, $right['title']) <=> preg_match($localPattern, $left['title']);

                return $localOrder ?: (strtotime($right['published_at']) <=> strtotime($left['published_at']));
            });

            return array_slice($items, 0, 3);
        } finally {
            libxml_clear_errors();
            libxml_use_internal_errors($previousErrors);
        }
    }
}
