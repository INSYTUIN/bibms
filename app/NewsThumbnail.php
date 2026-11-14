<?php

namespace App;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;

class NewsThumbnail
{
    public const FEED_URL = 'https://www.bing.com/news/search';

    public function url(string $title): ?string
    {
        $result = Cache::remember('news-thumbnail:v1:'.hash('sha256', $title), 900, function () use ($title): array {
            try {
                $response = Http::connectTimeout(1)->timeout(3)->withOptions(['allow_redirects' => false])
                    ->get(self::FEED_URL, ['q' => '"'.$title.'"', 'format' => 'rss', 'mkt' => 'en-PH'])->throw();
                $body = $response->body();
                if (! $response->successful() || strlen($body) > 1048576 || preg_match('/<!DOCTYPE|<!ENTITY/i', $body)) {
                    return ['url' => null];
                }

                return ['url' => $this->matchingImage($body, $title)];
            } catch (ConnectionException|RequestException) {
                return ['url' => null];
            }
        });

        return $result['url'];
    }

    private function matchingImage(string $body, string $title): ?string
    {
        $previousErrors = libxml_use_internal_errors(true);
        try {
            $xml = simplexml_load_string($body, options: LIBXML_NONET);
            if ($xml === false || ! isset($xml->channel)) {
                return null;
            }
            $wanted = $this->words($title);
            if ($wanted === []) {
                return null;
            }
            foreach ($xml->channel->item as $item) {
                $candidate = $this->words((string) $item->title);
                $common = count(array_intersect($wanted, $candidate));
                if ($common < min(3, count($wanted)) || $common / max(count($wanted), count($candidate), 1) < 0.8) {
                    continue;
                }
                $images = $item->xpath('./*[local-name()="Image"]');
                $image = trim((string) ($images[0] ?? ''));
                $parts = parse_url($image);
                $host = $parts['host'] ?? '';
                if (! in_array($parts['scheme'] ?? '', ['http', 'https'], true)
                    || ! preg_match('/^(www\.bing\.com|tse[1-4]\.mm\.bing\.net)$/', $host)
                    || ($parts['path'] ?? '') !== '/th' || isset($parts['user']) || isset($parts['pass']) || isset($parts['port'])
                    || strlen($image) > 2048) {
                    continue;
                }

                return preg_replace('/^http:/', 'https:', $image);
            }

            return null;
        } finally {
            libxml_clear_errors();
            libxml_use_internal_errors($previousErrors);
        }
    }

    /** @return list<string> */
    private function words(string $title): array
    {
        return array_values(array_unique(preg_split('/[^\p{L}\p{N}]+/u', mb_strtolower(strip_tags($title)), -1, PREG_SPLIT_NO_EMPTY)));
    }
}
