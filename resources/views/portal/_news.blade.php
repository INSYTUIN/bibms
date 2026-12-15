@if ($news['unavailable'])
    <p class="portal-news-note" role="status">{{ count($news['items']) ? 'Showing saved headlines while the news source is unavailable.' : 'Local headlines are temporarily unavailable. You can browse the latest coverage below.' }}</p>
@elseif (empty($news['items']))
    <p class="portal-news-note">No recent local headlines are available right now.</p>
@endif
@if (!empty($news['items']))
    @if (count($news['items']) > 1)<p class="portal-news-scroll-hint">Swipe to see more headlines.</p>@endif
    <ul class="portal-news-grid" tabindex="0" aria-label="Local news headlines">
        @foreach ($news['items'] as $item)
            <li>
                <div class="portal-news-thumbnail">
                    <img src="{{ asset('news-placeholder.svg') }}" data-news-thumbnail="{{ route('portal.news.thumbnail', ['title' => $item['title']]) }}"
                         alt="" width="480" height="270" loading="lazy" decoding="async" referrerpolicy="no-referrer">
                </div>
                <span class="portal-news-source">{{ $item['source'] }}</span>
                <a href="{{ $item['url'] }}" target="_blank" rel="noopener noreferrer">{{ $item['title'] }} <x-bibms-icon name="arrow-up-right" /></a>
                <time datetime="{{ $item['published_at'] }}">{{ \Carbon\CarbonImmutable::parse($item['published_at'])->timezone('Asia/Manila')->format('M j, Y · g:i A') }}</time>
            </li>
        @endforeach
    </ul>
@endif
<p class="portal-news-note">Via Google News · Davao del Sur &amp; Mindanao
    @if ($news['fetched_at']) · Retrieved {{ \Carbon\CarbonImmutable::parse($news['fetched_at'])->timezone('Asia/Manila')->format('M j, g:i A') }} (Manila)@endif
</p>
