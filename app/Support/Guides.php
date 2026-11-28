<?php

namespace App\Support;

use App\Models\Guide;
use App\Models\Tour;
use App\Models\TourDeparture;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/** The destination guide library: which guides belong to a tour, who may read them, and safe HTML. */
class Guides
{
    /** Guides for a tour: linked to it, or for its destination or any parent destination. */
    public static function forTour(?Tour $tour, ?string $audience = null): Collection
    {
        if (!$tour) {
            return collect();
        }
        $destinations = [];
        for ($d = $tour->destination; $d && count($destinations) < 6; $d = $d->parent) {
            $destinations[] = $d->id;
        }

        return Guide::query()->with('files')
            ->where(fn ($q) => $q->whereHas('tours', fn ($t) => $t->whereKey($tour->id))->orWhereIn('destination_id', $destinations ?: [0]))
            ->when($audience, fn ($q) => $q->where('audience', $audience))
            ->orderBy('audience')->orderBy('title')->get();
    }

    /** Office staff with the list permission, or staff assigned to a trip of a tour the guide belongs to. */
    public static function canSee(?User $user, Guide $guide): bool
    {
        if ($guide->isPublic()) {
            return true;
        }
        if (!$user) {
            return false;
        }
        if ($user->can('list-guides')) {
            return true;
        }
        $tourIds = TourDeparture::whereIn('id', $user->tripAssignments()->pluck('tour_departure_id'))->pluck('tour_id')->unique();

        return Tour::whereIn('id', $tourIds)->get()->contains(fn ($tour) => self::forTour($tour)->contains('id', $guide->id));
    }

    public static function slug(string $title, ?int $except = null): string
    {
        $base = Str::slug($title) ?: 'guide';
        $slug = $base;
        for ($i = 2; Guide::withTrashed()->where('slug', $slug)->when($except, fn ($q) => $q->whereKeyNot($except))->exists(); $i++) {
            $slug = $base.'-'.$i;
        }

        return $slug;
    }

    /**
     * Keep the formatting the editor makes (headings, lists, links, tables, images) and drop anything that runs:
     * scripts, styles, iframes, event handlers and javascript: links. Guest guides are shown on the website.
     */
    public static function clean(?string $html): ?string
    {
        if (blank($html)) {
            return null;
        }
        $allowed = '<p><br><h2><h3><h4><strong><b><em><i><u><s><a><ul><ol><li><blockquote><table><thead><tbody><tr><th><td><figure><figcaption><img><hr>';
        $html = preg_replace('~<(script|style|iframe|object|embed)[^>]*>.*?</\1>~is', '', (string) $html);
        $html = strip_tags($html, $allowed);
        $html = preg_replace('~\s+on[a-z]+\s*=\s*("[^"]*"|\'[^\']*\'|[^\s>]+)~i', '', $html);
        $html = preg_replace('~(href|src)\s*=\s*(["\']?)\s*(javascript|vbscript|data):[^"\'>\s]*\2~i', '$1="#"', $html);
        $html = preg_replace('~\sstyle\s*=\s*("[^"]*"|\'[^\']*\')~i', '', $html);

        return trim($html);
    }
}
