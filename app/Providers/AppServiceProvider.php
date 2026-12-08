<?php

namespace App\Providers;

use App\Models\Destination;
use App\Models\Tour;
use Carbon\Carbon;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        Carbon::setLocale(config('app.locale'));

        // Sprint notes 25/26: a booking made by staff records who sold it; confirming records who approved it.
        \App\Models\Booking::creating(function (\App\Models\Booking $b) {
            if (!$b->sold_by && ($user = auth()->user()) && !$user->partner_id) {
                $b->sold_by = $user->id;
            }
        });
        \App\Models\Booking::updating(function (\App\Models\Booking $b) {
            if ($b->isDirty('status') && $b->status === 'confirmed' && !$b->approved_by && auth()->id()) {
                $b->approved_by = auth()->id();
                $b->approved_at = now();
            }
        });

        // Lets the activity history tell staff and visitors (HTTP) apart from the system (queue, artisan).
        \Illuminate\Support\Facades\Event::listen(\Illuminate\Routing\Events\RouteMatched::class, fn () => app()->instance('activity.http', true));
        // Scheduled-job health (CRM §25): every scheduled command records its last success / failure.
        $taskKey = fn ($task) => 'task:'.(preg_match('/artisan\'?\s+([a-z0-9:_-]+)/i', (string) $task->command, $m) ? $m[1] : ($task->description ?: 'closure'));
        \Illuminate\Support\Facades\Event::listen(\Illuminate\Console\Events\ScheduledTaskFinished::class, fn ($e) => \App\Support\SystemHealth::beat($taskKey($e->task), ($e->task->exitCode ?? 0) === 0, ($e->task->exitCode ?? 0) === 0 ? null : 'Exit code '.$e->task->exitCode));
        \Illuminate\Support\Facades\Event::listen(\Illuminate\Console\Events\ScheduledTaskFailed::class, fn ($e) => \App\Support\SystemHealth::beat($taskKey($e->task), false, $e->exception->getMessage()));

        // Partner attribution (CRM §17): referral cookie or the customer's partner; the customer becomes theirs.
        \App\Models\Booking::creating(function ($b): void { $b->partner_id = \App\Support\Partners::forNewBooking($b); });
        \App\Models\Booking::saved(function ($b): void {
            if ($b->wasRecentlyCreated || $b->wasChanged('partner_id')) {
                \App\Support\Partners::claimCustomer($b);
            }
        });
        \App\Models\Lead::creating(function ($l): void { $l->partner_id = \App\Support\Partners::forNewLead($l); });

        // Staff alerts follow model events, so every path (website, admin, commands) raises them (CRM §15).
        \App\Support\Alerts::listen();

        if ($redirect = config('mail.redirect_to')) {
            Mail::alwaysTo($redirect);
        }

        // The footer lists tours and destinations on every page, including the
        // tour detail page, which is not served with the catalogue payload.
        View::composer('front.partials.footer', function ($view) {
            $view->with([
                'footerTours' => Tour::query()
                    ->where('status', 'published')
                    ->with(['translations', 'departures' => fn ($q) => $q->where('departs_at', '>=', \App\Support\TripTime::now())->orderBy('departs_at')])
                    ->orderByDesc('show_on_home')
                    ->orderBy('sort_order')
                    ->take(5)
                    ->get(),
                'footerDestinations' => Destination::query()
                    ->where('is_active', true)
                    ->withCount(['tours' => fn ($q) => $q->where('status', 'published')])
                    ->with('translations')
                    ->orderByDesc('tours_count')
                    ->orderBy('sort_order')
                    ->take(6)
                    ->get()
                    ->each(function (Destination $destination) {
                        // Open the listing page that holds most of this destination's tours.
                        $slug = Tour::where('status', 'published')->whereHas('destination', fn ($q) => $q->whereKey($destination->id)->orWhere('parent_id', $destination->id))
                            ->with('categories.translations')->get()
                            ->flatMap(fn (Tour $tour) => $tour->categories->pluck('slug'))
                            ->intersect(['one-day', 'multi-day', 'international', 'cruises'])
                            ->countBy()->sortDesc()->keys()->first();
                        $destination->listing_url = ['multi-day' => '/multi-day-tours', 'international' => '/international-tours', 'cruises' => '/cruises'][$slug] ?? '/one-day-tours';
                    }),
            ]);
        });
    }
}
