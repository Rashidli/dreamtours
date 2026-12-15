<?php
namespace App\Http\Controllers\Admin;
use App\Http\Controllers\Admin\Concerns\HandlesMediaUploads;
use App\Http\Controllers\Controller;
use App\Models\{Tour,TourContentItem,TourDeparture,TourDeparturePrice,TourItineraryDay,TourItineraryItem};
use Illuminate\Http\{Request,RedirectResponse};
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class TourStructureController extends Controller
{
 use HandlesMediaUploads;

 public function index(Request $r,Tour $tour,string $section):View|RedirectResponse
 {
  abort_unless(in_array($section,['departures','itinerary','content'],true),404);
  // Dates are managed on the tour page itself now.
  if($section==='departures')return redirect()->to(route('tours.edit',$tour).'#departures');
  $permission=$section==='departures'?'list-tour-departures':($section==='itinerary'?'list-tour-itineraries':'list-tour-content');
  abort_unless($r->user()->can($permission),403);
  if($section==='departures')$items=$tour->departures()->with('prices')->when($r->filled('q'),fn($q)=>$q->where(fn($x)=>$x->where('status',$r->q)->orWhere('currency','like','%'.$r->q.'%')))->orderByDesc('departs_at')->paginate(20)->withQueryString();
  elseif($section==='itinerary')$items=$tour->itineraryDays()->with(['translations','items.translations'])->when($r->filled('q'),fn($q)=>$q->whereTranslationLike('title','%'.$r->q.'%'))->paginate(20)->withQueryString();
  else $items=$tour->contentItems()->with('translations')->when($r->filled('q'),fn($q)=>$q->where(fn($x)=>$x->where('type',$r->q)->orWhereTranslationLike('title','%'.$r->q.'%')))->orderBy('sort_order')->paginate(20)->withQueryString();
  return view('admin.tours.structure',compact('tour','section','items'));
 }
 public function storeDeparture(Request $r,Tour $tour):RedirectResponse{abort_unless($r->user()->can('create-tour-departures'),403);$tour->departures()->create($this->departureData($r));return back()->with('message','Departure added.');}
 public function updateDeparture(Request $r,Tour $tour,TourDeparture $departure):RedirectResponse{abort_unless($r->user()->can('edit-tour-departures'),403);abort_unless($departure->tour_id===$tour->id,404);$departure->update($this->departureData($r));return back()->with('message','Departure updated.');}
 public function destroyDeparture(Request $r,Tour $tour,TourDeparture $departure):RedirectResponse{abort_unless($r->user()->can('delete-tour-departures'),403);abort_unless($departure->tour_id===$tour->id,404);$departure->delete();return back()->with('message','Departure deleted.');}
 public function storeDay(Request $r,Tour $tour):RedirectResponse{abort_unless($r->user()->can('create-tour-itineraries'),403);$day=$tour->itineraryDays()->create($this->dayData($r));return $this->backTo('day-'.$day->id,'Itinerary day added.');}
 public function updateDay(Request $r,Tour $tour,TourItineraryDay $day):RedirectResponse{abort_unless($r->user()->can('edit-tour-itineraries'),403);abort_unless($day->tour_id===$tour->id,404);$day->update($this->dayData($r));return $this->backTo('day-'.$day->id,'Itinerary day updated.');}
 public function destroyDay(Request $r,Tour $tour,TourItineraryDay $day):RedirectResponse{abort_unless($r->user()->can('delete-tour-itineraries'),403);abort_unless($day->tour_id===$tour->id,404);$day->delete();return $this->backTo('itinerary','Itinerary day deleted.');}
 public function storeItem(Request $r,TourItineraryDay $day):RedirectResponse{abort_unless($r->user()->can('create-tour-itineraries'),403);$item=$day->items()->create($this->itemData($r));return $this->backTo('stop-'.$item->id,'Itinerary stop added.');}
 public function updateItem(Request $r,TourItineraryDay $day,TourItineraryItem $item):RedirectResponse{abort_unless($r->user()->can('edit-tour-itineraries'),403);abort_unless($item->tour_itinerary_day_id===$day->id,404);$item->update($this->itemData($r));return $this->backTo('stop-'.$item->id,'Itinerary stop “'.$item->location_name.'” updated.');}
 public function destroyItem(Request $r,TourItineraryDay $day,TourItineraryItem $item):RedirectResponse{abort_unless($r->user()->can('delete-tour-itineraries'),403);abort_unless($item->tour_itinerary_day_id===$day->id,404);$item->delete();return $this->backTo('day-'.$day->id,'Itinerary stop deleted.');}
 public function storeContent(Request $r,Tour $tour):RedirectResponse{abort_unless($r->user()->can('create-tour-content'),403);$tour->contentItems()->create($this->contentData($r));return back()->with('message','Tour content added.');}
 public function updateContent(Request $r,Tour $tour,TourContentItem $content):RedirectResponse{abort_unless($r->user()->can('edit-tour-content'),403);abort_unless($content->tour_id===$tour->id,404);$content->update($this->contentData($r));return back()->with('message','Tour content updated.');}
 public function destroyContent(Request $r,Tour $tour,TourContentItem $content):RedirectResponse{abort_unless($r->user()->can('delete-tour-content'),403);abort_unless($content->tour_id===$tour->id,404);$content->delete();return back()->with('message','Tour content deleted.');}
 public function storePrice(Request $r,TourDeparture $departure):RedirectResponse{abort_unless($r->user()->can('edit-tour-departures'),403);/* The tour's room / cabin options decide which room codes can be priced (tour settings brief §2, §4). */$codes=$departure->tour?$departure->tour->priceCodes():array_keys(TourDeparturePrice::CODES);$d=$r->validate(['code'=>['required',Rule::in($codes)],'price'=>['required','numeric','min:0'],'apply_to_all'=>['nullable','boolean']]);$targets=$r->boolean('apply_to_all')&&$departure->tour?$departure->tour->departures:collect([$departure]);foreach($targets as $target){$target->prices()->updateOrCreate(['code'=>$d['code']],['price'=>$d['price'],'sort_order'=>(int)array_search($d['code'],$codes,true)]);$this->syncBasePrice($target);}return back()->with('message','Price saved.');}
 public function destroyPrice(Request $r,TourDeparture $departure,TourDeparturePrice $price):RedirectResponse{abort_unless($r->user()->can('edit-tour-departures'),403);abort_unless($price->tour_departure_id===$departure->id,404);$price->delete();$this->syncBasePrice($departure);return back()->with('message','Price removed.');}
 /** The date's base price follows its lowest full fare (not a child or free infant fare). */
 private function syncBasePrice(TourDeparture $departure):void{$min=$departure->prices()->whereNotIn('code',TourDeparture::REDUCED_FARES)->min('price');if($min!==null)$departure->update(['price'=>$min]);}
 private function departureData(Request $r):array{return $r->validate(['departs_at'=>['required','date'],'returns_at'=>['nullable','date','after_or_equal:departs_at'],'price'=>['required','numeric','min:0'],'old_price'=>['nullable','numeric','gte:price'],'currency'=>['required','string','size:3'],'capacity'=>['required','integer','min:1'],'reserved_seats'=>['nullable','integer','min:0','lte:capacity'],'status'=>['required',Rule::in(['available','limited','sold_out','cancelled'])]]);}
 /** Back to the page that sent the form, scrolled to the record that changed. */
 private function backTo(string $anchor,string $message):RedirectResponse{return redirect()->to(strtok(url()->previous(),'#').'#'.$anchor)->with('message',$message);}
 private function dayData(Request $r):array{return $r->validate(['day_number'=>['required','integer','min:1'],'en.title'=>['nullable','string','max:255'],'en.description'=>['nullable','string']]);}
 private function itemData(Request $r):array{$d=$r->validate(['arrival_time'=>['nullable','date_format:H:i'],'departure_time'=>['nullable','date_format:H:i'],'duration_minutes'=>['nullable','integer','min:1'],'address'=>['nullable','string','max:255'],'map_url'=>['nullable','url','max:500'],'video_url'=>['nullable','url','max:500'],'images_text'=>['nullable','string'],'images'=>['nullable','array','max:20'],'images.*'=>[\App\Services\ImageUploadService::PHOTO_RULE,'max:'.\App\Services\ImageUploadService::PHOTO_MAX_KB],'entrance_included'=>['nullable','boolean'],'is_optional'=>['nullable','boolean'],'own_expense'=>['nullable','boolean'],'en.location_name'=>['required','string','max:255'],'en.description'=>['nullable','string'],'en.sights'=>['nullable','string'],'en.activities'=>['nullable','string'],'en.notes'=>['nullable','string']]);foreach(['entrance_included','is_optional','own_expense'] as $flag)$d[$flag]=$r->boolean($flag);$this->resolveMediaList($r,$d,'images');return $d;}
 private function contentData(Request $r):array{$d=$r->validate(['type'=>['required',Rule::in(['included','excluded','what_to_bring','document_requirement','children','seniors','faq'])],'icon'=>['nullable',Rule::in(array_keys(TourContentItem::ICONS))],'sort_order'=>['nullable','integer','min:0'],'en.title'=>['required','string','max:255'],'en.description'=>['nullable','string']]);$d['icon']=$d['icon']??null;$d['sort_order']=$d['sort_order']??0;return $d;}
}
