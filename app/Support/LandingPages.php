<?php

namespace App\Support;

use App\Models\Customer;
use App\Models\LandingPage;
use App\Models\Lead;
use App\Models\LeadStage;
use App\Models\Review;
use App\Models\Tour;
use App\Models\TourDeparture;
use App\Services\ImageUploadService;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/**
 * Campaign landing pages (CRM §20).
 *
 *  - A page is a hero (headline, subtitle, desktop / mobile image, price) plus ordered sections.
 *  - Sections can follow the master tour data live (dates, seats, price, itinerary, inclusions, reviews, photos)
 *    or carry the page's own marketing copy.
 *  - PRICE RULE: the promotional price is display only. The booking form always charges the real price of the
 *    chosen date; the page says so under the price. To sell at a lower price, change the date's price.
 *  - Requests from the page become leads in the Lead Pool, tagged with the page, campaign name, UTM tags,
 *    tour / date and the page's sales employee.
 */
class LandingPages
{
    /** type => [label, icon, default data] */
    public const SECTIONS = [
        'advantages' => ['Why travel with us', 'ri-star-smile-line', ['heading' => 'Why book this trip', 'items' => [['title' => 'Comfortable coach', 'text' => ''], ['title' => 'Friendly tour leader', 'text' => ''], ['title' => 'Pickups across the GTA', 'text' => '']]]],
        'dates' => ['Dates & seats (live)', 'ri-calendar-event-line', ['heading' => 'Choose your date']],
        'tours' => ['Tour comparison (live)', 'ri-layout-column-line', ['heading' => 'Pick your trip']],
        'itinerary' => ['Itinerary (from the tour)', 'ri-route-line', ['heading' => 'The day']],
        'inclusions' => ['What is included (from the tour)', 'ri-checkbox-circle-line', ['heading' => 'What is included']],
        'gallery' => ['Photo gallery', 'ri-gallery-line', ['heading' => 'Photos', 'images' => []]],
        'reviews' => ['Reviews (approved)', 'ri-chat-quote-line', ['heading' => 'What travellers say', 'limit' => 3]],
        'faq' => ['Questions & answers', 'ri-question-answer-line', ['heading' => 'Questions', 'items' => [['q' => '', 'a' => '']]]],
        'text' => ['Text block', 'ri-text', ['heading' => '', 'body' => '']],
        'form' => ['Request form', 'ri-mail-send-line', ['heading' => 'Ask us about this trip', 'text' => 'Leave your details and we will get back to you today.', 'button' => 'Send request']],
        'contact' => ['Phone, WhatsApp & email', 'ri-phone-line', ['heading' => 'Prefer to talk?']],
    ];

    public static function defaults(string $kind): array
    {
        $types = match ($kind) {
            'multi' => ['tours', 'advantages', 'reviews', 'faq', 'form', 'contact'],
            'promo' => ['text', 'advantages', 'form', 'contact'],
            default => ['advantages', 'dates', 'itinerary', 'inclusions', 'reviews', 'faq', 'form', 'contact'],
        };

        return array_map(fn ($t) => ['type' => $t, 'data' => self::SECTIONS[$t][2]], $types);
    }

    /** Keep only known section types and the fields each one has; trim text. */
    public static function clean(array $sections): array
    {
        return collect($sections)->filter(fn ($s) => isset(self::SECTIONS[$s['type'] ?? '']))->map(function ($s) {
            $d = $s['data'] ?? [];
            $text = fn ($v, $max) => mb_substr(trim((string) $v), 0, $max);
            $data = ['heading' => $text($d['heading'] ?? '', 150)];
            match ($s['type']) {
                'advantages' => $data['items'] = collect($d['items'] ?? [])->map(fn ($i) => ['title' => $text($i['title'] ?? '', 120), 'text' => $text($i['text'] ?? '', 400)])->filter(fn ($i) => $i['title'] !== '')->values()->take(8)->all(),
                'faq' => $data['items'] = collect($d['items'] ?? [])->map(fn ($i) => ['q' => $text($i['q'] ?? '', 200), 'a' => $text($i['a'] ?? '', 2000)])->filter(fn ($i) => $i['q'] !== '')->values()->take(15)->all(),
                'text' => $data['body'] = $text($d['body'] ?? '', 5000),
                'form' => $data += ['text' => $text($d['text'] ?? '', 400), 'button' => $text($d['button'] ?? 'Send request', 40) ?: 'Send request'],
                'gallery' => $data['images'] = collect($d['images'] ?? [])->map(fn ($v) => $text($v, 500))->filter()->values()->take(12)->all(),
                'reviews' => $data['limit'] = max(1, min(9, (int) ($d['limit'] ?? 3))),
                default => null,
            };

            return ['type' => $s['type'], 'data' => $data];
        })->values()->take(20)->all();
    }

    public static function slug(string $text, ?int $except = null): string
    {
        $base = Str::slug($text) ?: 'offer';
        $slug = $base;
        for ($i = 2; LandingPage::where('slug', $slug)->when($except, fn ($q) => $q->whereKeyNot($except))->exists(); $i++) {
            $slug = $base.'-'.$i;
        }

        return $slug;
    }

    public static function image(?string $value): ?string
    {
        return $value ? app(ImageUploadService::class)->url($value) : null;
    }

    /** Tours the page shows: its tour, or the compared tours (published ones only). */
    public static function tours(LandingPage $page): Collection
    {
        $ids = $page->kind === 'multi' ? array_map('intval', $page->tour_ids ?? []) : array_filter([$page->tour_id]);

        return Tour::with(['translations', 'inclusions.translations', 'itineraryDays.items.translations', 'departures' => fn ($q) => $q->where('departs_at', '>', \App\Support\TripTime::now())->orderBy('departs_at')])
            ->whereIn('id', $ids ?: [0])->where('status', 'published')->get()->sortBy(fn ($t) => array_search($t->id, $ids))->values();
    }

    /** Everything the public view needs, resolved once. */
    public static function view(LandingPage $page): array
    {
        $tours = self::tours($page);
        $main = $tours->first();
        $open = fn ($tour) => $tour->departures->filter(fn ($d) => $d->is_bookable)->values();
        $featured = $page->departure && $page->departure->is_bookable ? $page->departure : ($main ? $open($main)->first() : null);
        $realFrom = $main ? $open($main)->min('price') : null;

        $reviews = Review::with('translations')->approved()->where('is_active', true)->when($tours->isNotEmpty(), fn ($q) => $q->where(fn ($w) => $w->whereIn('tour_id', $tours->pluck('id'))->orWhereNull('tour_id')))->orderByDesc('rating')->latest('id')->limit(9)->get();
        $dates = $main ? $open($main)->take(12) : collect();
        // Visitors never see an empty section (a heading with nothing under it).
        $hasContent = fn (array $s) => match ($s['type']) {
            'advantages', 'faq' => collect($s['data']['items'] ?? [])->contains(fn ($i) => filled($i['title'] ?? $i['q'] ?? null)),
            'gallery' => !empty($s['data']['images']),
            'text' => filled($s['data']['body'] ?? null),
            'reviews' => $reviews->isNotEmpty(),
            'itinerary' => $main && $main->itineraryDays->flatMap->items->isNotEmpty(),
            'inclusions' => $main && $main->inclusions->isNotEmpty(),
            'tours' => $page->kind === 'multi' && $tours->isNotEmpty(),
            'dates' => (bool) $main,
            default => true,
        };

        return [
            'tours' => $tours,
            'main' => $main,
            'featured' => $featured,
            'dates' => $dates,
            'open' => $open,
            'realFrom' => $realFrom,
            'hero' => self::image($page->hero_image) ?? ($main ? self::image($main->main_image) : null),
            'heroMobile' => self::image($page->hero_image_mobile),
            'reviews' => $reviews,
            'bookUrl' => fn ($tour, $departure = null) => route('front.tours.book', array_filter([$tour->slug, 'departure' => $departure?->id])),
            'sections' => collect($page->sections ?? [])->filter(fn ($s) => isset(self::SECTIONS[$s['type'] ?? '']) && $hasContent($s))->values(),
        ];
    }

    /**
     * A request from the page → a lead in the pool, with the page, campaign, UTM tags (visitor's own first,
     * then the page's defaults), tour / date and the page's sales employee.
     */
    public static function request(LandingPage $page, array $data): ?Lead
    {
        $saved = Leads::attribution();
        $utm = array_filter([
            'utm_source' => $saved['utm_source'] ?? $page->utm_source,
            'utm_medium' => $saved['utm_medium'] ?? $page->utm_medium,
            'utm_campaign' => $saved['utm_campaign'] ?? ($page->utm_campaign ?: $page->campaign_name),
            'utm_term' => $saved['utm_term'] ?? null,
            'utm_content' => $saved['utm_content'] ?? null,
        ]);
        $customer = Customers::match([
            'first_name' => $data['first_name'], 'last_name' => $data['last_name'] ?? null, 'email' => $data['email'] ?? null, 'phone' => $data['phone'] ?? null,
        ], 'website', !empty($data['marketing_consent']) ? 'Landing page /lp/'.$page->slug : null);
        $departure = isset($data['tour_departure_id']) ? TourDeparture::find($data['tour_departure_id']) : null;
        $tourId = $departure?->tour_id ?? ($data['tour_id'] ?? null) ?? $page->tour_id;

        $lead = Lead::create($utm + [
            'landing_page_id' => $page->id,
            'campaign_name' => $page->campaign_name,
            'lead_stage_id' => LeadStage::byKey('new')->id,
            'customer_id' => $customer->id,
            'type' => $tourId ? 'tour' : 'contact',
            'tour_id' => $tourId,
            'tour_departure_id' => $departure?->id,
            'guests' => max(1, (int) ($data['guests'] ?? 1)),
            'first_name' => $data['first_name'],
            'last_name' => $data['last_name'] ?? null,
            'email' => $data['email'] ?? null,
            'phone' => $data['phone'] ?? null,
            'message' => $data['message'] ?? null,
            'source' => 'landing_page',
            'landing_page' => mb_substr((string) ($saved['landing_page'] ?? $page->url()), 0, 500),
            'referrer' => $saved['referrer'] ?? null,
        ]);
        if ($page->assignee) {
            Leads::assign($lead, $page->assignee);
        }

        return $lead;
    }

    /** A copy to start a new campaign from (draft, new slug). */
    public static function copy(LandingPage $page, \App\Models\User $by): LandingPage
    {
        $new = $page->replicate(['published_at']);
        $new->fill(['name' => $page->name.' (copy)', 'slug' => self::slug($page->slug.'-copy'), 'status' => 'draft', 'created_by' => $by->id, 'updated_by' => $by->id])->save();

        return $new;
    }
}
