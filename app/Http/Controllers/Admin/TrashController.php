<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Support\Activity;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** Admin › Recently deleted (sprint note 46): anything deleted can be brought back by an authorised admin. */
class TrashController extends Controller
{
    /** key => [model, label, route to open it after restoring (or null)] */
    public const TYPES = [
        'leads' => [\App\Models\Lead::class, 'Leads', 'leads.show'],
        'customers' => [\App\Models\Customer::class, 'Customers', 'customers.show'],
        'tours' => [\App\Models\Tour::class, 'Tours', 'tours.edit'],
        'reviews' => [\App\Models\Review::class, 'Reviews', 'reviews.edit'],
        'guides' => [\App\Models\Guide::class, 'Guides', 'guides.edit'],
        'faqs' => [\App\Models\Faq::class, 'FAQs', 'faqs.edit'],
        'pickup-points' => [\App\Models\PickupPoint::class, 'Pickup points', null],
        'destinations' => [\App\Models\Destination::class, 'Destinations', null],
        'visa-services' => [\App\Models\VisaService::class, 'Visa services', null],
        'pages' => [\App\Models\Page::class, 'Pages', null],
        'gallery-albums' => [\App\Models\GalleryAlbum::class, 'Gallery albums', null],
        'socials' => [\App\Models\Social::class, 'Social links', 'socials.edit'],
    ];

    public function __construct()
    {
        $this->middleware('permission:restore-deleted');
    }

    public function index(Request $request): View
    {
        $type = $request->validate(['type' => ['nullable', Rule::in(array_keys(self::TYPES))]])['type'] ?? 'leads';
        $counts = collect(self::TYPES)->map(fn ($t) => $t[0]::onlyTrashed()->count());
        $items = self::TYPES[$type][0]::onlyTrashed()->latest('deleted_at')->paginate(30)->withQueryString();

        return view('admin.trash.index', ['type' => $type, 'types' => self::TYPES, 'counts' => $counts, 'items' => $items]);
    }

    public function restore(Request $request, string $type, int $id): RedirectResponse
    {
        abort_unless(isset(self::TYPES[$type]), 404);
        [$class, , $route] = self::TYPES[$type];
        $model = $class::onlyTrashed()->findOrFail($id);
        $model->restore();
        Activity::record('restored', $model);
        $label = Activity::label($model) ?? '#'.$id;

        return redirect()->route('trash.index', ['type' => $type])->with('message', $label.' restored.'.($route ? '' : ''));
    }
}
