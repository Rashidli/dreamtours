<?php
namespace App\Http\Controllers\Admin;
use App\Http\Controllers\Admin\Concerns\HandlesMediaUploads;
use App\Http\Controllers\Controller;
use App\Models\{Destination,PickupPoint,Tour,TourCategory,TourDeparture,Transportation};
use Illuminate\Http\{Request,RedirectResponse};
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class TourController extends Controller
{
 use HandlesMediaUploads;
 public function __construct(){ $this->middleware('permission:list-tours')->only('index'); $this->middleware('permission:create-tours')->only(['create','store']); $this->middleware('permission:edit-tours')->only(['edit','update']); $this->middleware('permission:delete-tours')->only('destroy'); }
 /** Admin tour list sort options (older ?sort=name_asc style links keep working). */
 public const SORTS=['name_asc'=>'Tour name (A–Z)','name_desc'=>'Tour name (Z–A)','created_desc'=>'Date added (newest)','created_asc'=>'Date added (oldest)','departure_asc'=>'Departure date (earliest)','departure_desc'=>'Departure date (latest)'];
 /** Sortable columns of the list: ?sort=<column>&dir=asc|desc. */
 public const SORT_COLUMNS=['name','destination','category','dates','status','created'];
 public const STATUSES=['draft'=>'Draft','published'=>'Published','archived'=>'Archived'];

 public function index(Request $r):View{
  // Excel-style column filters: several statuses / destinations / categories at once, a date range,
  // month / year, an exact date and the All / Upcoming / Past / No dates view. Past dates are never hidden from admin.
  $r->validate(['q'=>['nullable','string','max:200'],'status'=>['nullable'],'status.*'=>[Rule::in(array_keys(self::STATUSES))],'destination_id'=>['nullable'],'destination_id.*'=>['integer'],'category_id'=>['nullable'],'category_id.*'=>['integer'],
   'month'=>['nullable','integer','between:1,12'],'year'=>['nullable','integer','between:2000,2100'],'date'=>['nullable','date'],'date_from'=>['nullable','date'],'date_to'=>['nullable','date','after_or_equal:date_from'],
   'when'=>['nullable',Rule::in(['all','upcoming','past','none'])],'sort'=>['nullable',Rule::in(array_merge(array_keys(self::SORTS),self::SORT_COLUMNS))],'dir'=>['nullable',Rule::in(['asc','desc'])],'per_page'=>['nullable',Rule::in([20,50,100])]]);
  $many=fn(string $key)=>collect((array)$r->input($key,[]))->filter(fn($v)=>$v!==null&&$v!=='')->values();
  $statuses=$many('status');$destinationIds=$many('destination_id')->map(fn($v)=>(int)$v);$categoryIds=$many('category_id')->map(fn($v)=>(int)$v);
  [$sort,$dir]=match($r->input('sort')){'name_asc'=>['name','asc'],'name_desc'=>['name','desc'],'created_desc'=>['created','desc'],'created_asc'=>['created','asc'],'departure_asc'=>['dates','asc'],'departure_desc'=>['dates','desc'],default=>[$r->input('sort'),$r->input('dir','asc')]};
  $when=$r->input('when');
  $departures=fn($q)=>$q->when($r->filled('year'),fn($x)=>$x->whereYear('departs_at',$r->integer('year')))->when($r->filled('month'),fn($x)=>$x->whereMonth('departs_at',$r->integer('month')))->when($r->filled('date'),fn($x)=>$x->whereDate('departs_at',$r->date('date')))
   ->when($r->filled('date_from'),fn($x)=>$x->whereDate('departs_at','>=',$r->date('date_from')))->when($r->filled('date_to'),fn($x)=>$x->whereDate('departs_at','<=',$r->date('date_to')))
   ->when($when==='upcoming',fn($x)=>$x->where('departs_at','>=',\App\Support\TripTime::now()))->when($when==='past',fn($x)=>$x->where('departs_at','<',\App\Support\TripTime::now()));
  $filtersDepartures=collect($r->only(['year','month','date','date_from','date_to']))->filter()->isNotEmpty()||in_array($when,['upcoming','past'],true);
  $tours=Tour::with(['translations','destination.translations','categories.translations','departures'=>fn($q)=>$q->select('id','tour_id','departs_at')->orderBy('departs_at')])->withCount(['departures','itineraryDays','contentItems'])
   ->when($r->filled('q'),fn($q)=>$q->whereTranslationLike('name','%'.$r->string('q').'%'))
   ->when($statuses->isNotEmpty(),fn($q)=>$q->whereIn('tours.status',$statuses))
   ->when($destinationIds->isNotEmpty(),fn($q)=>$q->where(fn($x)=>$x->whereIn('tours.destination_id',$destinationIds->filter())->when($destinationIds->contains(0),fn($y)=>$y->orWhereNull('tours.destination_id'))))
   ->when($categoryIds->isNotEmpty(),fn($q)=>$q->where(fn($x)=>$x->whereHas('categories',fn($c)=>$c->whereKey($categoryIds->filter()))->when($categoryIds->contains(0),fn($y)=>$y->orWhereDoesntHave('categories'))))
   ->when($r->boolean('home'),fn($q)=>$q->where('tours.show_on_home',true))->when($r->boolean('carousel'),fn($q)=>$q->where('tours.show_in_carousel',true))
   ->when($when==='none',fn($q)=>$q->whereDoesntHave('departures'))
   ->when($filtersDepartures,fn($q)=>$q->whereHas('departures',$departures));
  $dir=$dir==='desc'?'desc':'asc';
  // Departure sorting uses the dates that match the filters: earliest first, or latest first. Empty values go last.
  match($sort){
   'name'=>$tours->orderByTranslation('name',$dir)->orderBy('tours.sort_order'),
   'destination'=>$tours->addSelect(['sort_destination'=>\App\Models\DestinationTranslation::select('name')->whereColumn('destination_id','tours.destination_id')->where('locale','en')->limit(1)])->orderByRaw('sort_destination is null')->orderBy('sort_destination',$dir)->orderBy('tours.sort_order'),
   'category'=>$tours->addSelect(['sort_category'=>\Illuminate\Support\Facades\DB::table('tour_category')->join('tour_category_translations','tour_category_translations.tour_category_id','=','tour_category.tour_category_id')->where('tour_category_translations.locale','en')->whereColumn('tour_category.tour_id','tours.id')->selectRaw('min(tour_category_translations.name)')])->orderByRaw('sort_category is null')->orderBy('sort_category',$dir)->orderBy('tours.sort_order'),
   'dates'=>$tours->addSelect(['sort_departure'=>TourDeparture::selectRaw($dir==='asc'?'min(departs_at)':'max(departs_at)')->whereColumn('tour_id','tours.id')->where($departures)])->orderByRaw('sort_departure is null')->orderBy('sort_departure',$dir)->orderBy('tours.sort_order'),
   'status'=>$tours->orderBy('tours.status',$dir)->orderBy('tours.sort_order'),
   'created'=>$tours->orderBy('tours.created_at',$dir)->orderBy('tours.id',$dir),
   default=>$tours->orderBy('tours.sort_order'),
  };
  $years=TourDeparture::selectRaw('min(departs_at) first, max(departs_at) last')->first();
  return view('admin.tours.index',['tours'=>$tours->paginate((int)$r->input('per_page',20))->withQueryString(),
   'destinations'=>Destination::withTranslation()->withCount('tours')->get()->sortBy('name')->values(),'categories'=>TourCategory::withTranslation()->withCount('tours')->get()->sortBy('name')->values(),
   'statusLabels'=>self::STATUSES,'sort'=>in_array($sort,self::SORT_COLUMNS,true)?$sort:null,'dir'=>$dir,
   'picked'=>['status'=>$statuses->all(),'destination_id'=>$destinationIds->all(),'category_id'=>$categoryIds->all()],
   'years'=>$years?->first?range(now()->parse($years->last)->year,now()->parse($years->first)->year):[now()->year],'filtersDepartures'=>$filtersDepartures,
   'matchesDeparture'=>fn($at)=>$filtersDepartures&&(!$r->filled('year')||$at->year===$r->integer('year'))&&(!$r->filled('month')||$at->month===$r->integer('month'))&&(!$r->filled('date')||$at->isSameDay($r->date('date')))&&(!$r->filled('date_from')||$at->gte($r->date('date_from')->startOfDay()))&&(!$r->filled('date_to')||$at->lte($r->date('date_to')->endOfDay()))&&($when!=='upcoming'||$at->gte(now()))&&($when!=='past'||$at->lt(now()))]);}
 public function create():View{return $this->form(new Tour);}
 public function store(Request $r):RedirectResponse{
  // First dates can be entered with the tour; empty rows are ignored.
  $dates=collect($r->input('dates',[]))->filter(fn($d)=>!empty($d['departs_at']))->values()->all();
  $tour=\Illuminate\Support\Facades\DB::transaction(function()use($r,$dates){$tour=Tour::create($this->validated($r));$this->sync($tour,$r);if($dates)TourDepartureController::createMany($tour,['dates'=>$dates]+(array)$r->input('departure',[]));return $tour;});
  return redirect()->route('tours.edit',$tour)->with('message','Tour created'.($dates?' with '.count($dates).' '.str('date')->plural(count($dates)):'').'.');}
 public function edit(Tour $tour):View{$tour->load(['categories','transportations','pickupPoints','departures'=>fn($q)=>$q->orderBy('departs_at'),'departures.prices','departures.pickupPoints.translations','departures.staff.user','departures.vehicles','itineraryDays.items','contentItems.translations','inclusions','cruiseDetail']);return $this->form($tour);}
 public function update(Request $r,Tour $tour):RedirectResponse{$tour->update($this->validated($r,$tour));$this->sync($tour,$r);return back()->with('message','Tour updated.');}
 public function destroy(Tour $tour):RedirectResponse{$tour->delete();return back()->with('message','Tour deleted.');}
 private function form(Tour $tour):View{return view('admin.tours.form',['tour'=>$tour,'destinations'=>Destination::where('is_active',true)->withTranslation()->get(),'categories'=>self::tripTypes($tour),'transportations'=>Transportation::where('is_active',true)->withTranslation()->get(),'pickupPoints'=>PickupPoint::where('is_active',true)->withTranslation()->orderBy('sort_order')->get(),'tourFilters'=>\App\Models\TourFilter::with('options')->orderBy('sort_order')->get(),'inclusionLibrary'=>\App\Models\Inclusion::with('translations')->ordered()->get()->groupBy('type')]);}
 /**
  * Categories field (brief §1): the seven trip types, also those hidden on the website, in the brief's order;
  * then any other active category staff created, and any category the tour already has. Visa Support is not a trip.
  */
 private static function tripTypes(Tour $tour):\Illuminate\Support\Collection{
  $order=array_keys(TourCategory::TRIP_TYPES);$picked=$tour->exists?$tour->categories->pluck('id')->all():[];
  return TourCategory::withTranslation()->get()
   ->filter(fn($c)=>in_array($c->slug,$order,true)||in_array($c->id,$picked,true)||($c->is_active&&$c->slug!=='visa-support'))
   ->sortBy(fn($c)=>[($i=array_search($c->slug,$order,true))===false?99:$i,$c->sort_order])->values();
 }
 private function sync(Tour $tour,Request $r):void
 {
  $tour->categories()->sync($r->input('category_ids',[]));
  $tour->transportations()->sync($r->input('transportation_ids',[]));
  $tour->pickupPoints()->sync($r->input('pickup_point_ids',[]));
  if($r->has('filter_options_present'))$tour->filterOptions()->sync(array_map('intval',$r->input('filter_option_ids',[])));
  if($r->has('inclusions_present'))$tour->inclusions()->sync(\App\Models\Inclusion::whereIn('id',(array)$r->input('inclusion_ids',[]))->pluck('id'));
  // Cruise information stays stored when the Cruise type is switched off, so switching back loses nothing.
  if($tour->is_cruise)$this->syncCruise($tour,$r);
 }
 /** Tour settings brief: hotels, flights, room options, cruise and instalment fields. */
 private static function settingsRules():array{
  $text=fn(int $max)=>['nullable','string','max:'.$max];
  return ['tour_settings_present'=>['nullable'],'instalments_enabled'=>['nullable','boolean'],
   'hotels'=>['nullable','array','max:40'],'hotels.*.city'=>$text(120),'hotels.*.name'=>$text(255),'hotels.*.stars'=>['nullable','integer','between:1,5'],'hotels.*.address'=>$text(500),
   'flights'=>['nullable','array','max:40'],'flights.*.airline'=>$text(120),'flights.*.number'=>$text(30),'flights.*.from'=>$text(120),'flights.*.to'=>$text(120),'flights.*.departs_at'=>['nullable','date'],'flights.*.arrives_at'=>['nullable','date'],'flights.*.notes'=>$text(500),
   'room_codes'=>['nullable','array'],'room_codes.*'=>[Rule::in(array_keys(\App\Support\RoomOptions::FIXED))],'custom_rooms'=>['nullable','array','max:20'],'custom_rooms.*'=>['nullable','integer','between:1,'.\App\Support\RoomOptions::MAX_GUESTS],
   'cabins'=>['nullable','array','max:20'],'cabins.*.balcony'=>['nullable',Rule::in(['0','1'])],'cabins.*.guests'=>['nullable','integer','between:1,'.\App\Support\RoomOptions::MAX_GUESTS],
   'cruise.ship_name'=>$text(255),'cruise.embark_at'=>['nullable','date'],'cruise.arrival_port'=>$text(255),'cruise.disembark_at'=>['nullable','date','after_or_equal:cruise.embark_at'],'cruise.cruise_nights'=>['nullable','integer','between:0,365'],'cruise.sea_days'=>['nullable','integer','between:0,365'],
   'cruise.ports'=>['nullable','array','max:60'],'cruise.ports.*.country'=>$text(120),'cruise.ports.*.port'=>$text(160),'cruise.amenities'=>$text(10000),'cruise.dining'=>$text(10000),
   'cruise.itinerary'=>['nullable','array','max:120'],'cruise.itinerary.*.title'=>$text(255),'cruise.itinerary.*.at_sea'=>['nullable','boolean'],'cruise.itinerary.*.description'=>$text(5000),
   'cruise_photos'=>['nullable','array','max:30'],'cruise_photos.*'=>[\App\Services\ImageUploadService::PHOTO_RULE,'max:'.\App\Services\ImageUploadService::PHOTO_MAX_KB],'cruise_photos_keep'=>['nullable','array'],'cruise_photos_keep.*'=>['string','max:500'],
  ];
 }
 /** Turns the repeatable rows into the tour's hotels, flights and room / cabin options. Empty rows are dropped. */
 private function tourSettings(Request $r,array &$d):void{
  foreach(['tour_settings_present','hotels','flights','room_codes','custom_rooms','cabins','cruise_photos','cruise_photos_keep'] as $k)unset($d[$k]);
  $d['instalments_enabled']=$r->boolean('instalments_enabled');
  // Picking the Cruise trip type turns the cruise settings on (brief §3).
  $cruiseCategory=TourCategory::whereTranslation('slug','cruises')->value('id');
  $d['is_cruise']=$r->boolean('is_cruise')||($cruiseCategory&&in_array((string)$cruiseCategory,array_map('strval',(array)$r->input('category_ids',[])),true));
  if(!$r->has('tour_settings_present'))return;
  $clean=fn(array $row,array $keys)=>collect($keys)->mapWithKeys(fn($k)=>[$k=>is_string($row[$k]??null)?trim($row[$k]):($row[$k]??null)])->all();
  $hotels=[];$errors=[];
  foreach(array_values((array)$r->input('hotels',[])) as $i=>$row){$h=$clean((array)$row,['city','name','stars','address']);if(collect($h)->filter(fn($v)=>filled($v))->isEmpty())continue;if(!filled($h['name']))$errors["hotels.$i.name"]='Enter the full hotel name for hotel '.($i+1).'.';$h['stars']=filled($h['stars'])?(int)$h['stars']:null;$hotels[]=$h;}
  $flights=[];
  foreach(array_values((array)$r->input('flights',[])) as $row){$f=$clean((array)$row,['airline','number','from','to','departs_at','arrives_at','notes']);if(collect($f)->filter(fn($v)=>filled($v))->isEmpty())continue;$flights[]=$f;}
  if($errors)throw \Illuminate\Validation\ValidationException::withMessages($errors);
  $codes=array_merge((array)$r->input('room_codes',[]),collect((array)$r->input('custom_rooms',[]))->filter(fn($n)=>filled($n))->map(fn($n)=>\App\Support\RoomOptions::roomCode((int)$n))->all());
  if($d['is_cruise'])foreach((array)$r->input('cabins',[]) as $row){if(filled($row['guests']??null))$codes[]=\App\Support\RoomOptions::cabinCode(($row['balcony']??'1')==='1',(int)$row['guests']);}
  $d['hotels']=$hotels?:null;$d['flights']=$flights?:null;$d['room_options']=\App\Support\RoomOptions::clean($codes)?:null;
 }
 private function syncCruise(Tour $tour,Request $r):void{
  $c=fn(string $k)=>filled($v=$r->input('cruise.'.$k))?(is_string($v)?trim($v):$v):null;
  $existing=$tour->cruiseDetail;
  // Ship photos: the ones still ticked stay, new uploads are added after them.
  $photos=collect((array)$r->input('cruise_photos_keep',[]))->filter(fn($p)=>in_array($p,(array)($existing?->ship_photos??[]),true))
   ->concat(collect($r->file('cruise_photos',[]))->filter()->map(fn($file)=>$this->media()->upload($file)))->values()->all();
  $ports=collect((array)$r->input('cruise.ports',[]))->map(fn($p)=>['country'=>trim((string)($p['country']??'')),'port'=>trim((string)($p['port']??''))])->filter(fn($p)=>$p['country']!==''||$p['port']!=='')->values()->all();
  $days=collect((array)$r->input('cruise.itinerary',[]))->map(fn($p)=>['title'=>trim((string)($p['title']??'')),'at_sea'=>!empty($p['at_sea']),'description'=>trim((string)($p['description']??''))])->filter(fn($p)=>$p['title']!==''||$p['description']!==''||$p['at_sea'])->values()->all();
  $tour->cruiseDetail()->updateOrCreate([], [
   'company'=>$c('company'),'ship_name'=>$c('ship_name'),'ship_photos'=>$photos?:null,
   'departure_port'=>$c('departure_port'),'embark_at'=>$c('embark_at'),'arrival_port'=>$c('arrival_port'),'disembark_at'=>$c('disembark_at'),
   'cruise_nights'=>$c('cruise_nights'),'sea_days'=>$c('sea_days'),'ports'=>$ports?:null,'amenities'=>$c('amenities'),'dining'=>$c('dining'),'itinerary'=>$days?:null,
   'cabin_type'=>$c('cabin_type'),
   'documents'=>array_values(array_filter(array_map('trim',preg_split('/\r\n|\r|\n/',(string)$r->input('cruise.documents',''))))),
  ]);
 }
 private function validated(Request $r,?Tour $tour=null):array{
  // The URL slug is cleaned the same way the site builds it (lower case, dashes) before the unique check.
  if($r->has('en.slug'))$r->merge(['en'=>array_merge((array)$r->input('en'),['slug'=>\Illuminate\Support\Str::slug((string)$r->input('en.slug'))])]);
  $d=$r->validate($this->mediaRules('main_image')+['en.slug'=>['nullable','string','max:200',Rule::unique('tour_translations','slug')->where('locale','en')->ignore($tour?->translate('en')?->id)],'en.meta_title'=>['nullable','string','max:255'],'en.meta_description'=>['nullable','string','max:1000'],'destination_id'=>['nullable','exists:destinations,id'],'duration_days'=>['required','integer','min:1'],'duration_nights'=>['required','integer','min:0'],'age_restriction'=>['nullable','string','max:100'],'activity_level'=>['nullable','string','max:100'],'deposit_per_person'=>['nullable','numeric','min:0'],'balance_due_days'=>['nullable','integer','min:0','max:365'],'sort_order'=>['nullable','integer','min:0'],'badge'=>['nullable',Rule::in(['new','popular','limited_seats','last_seats','sold_out','coming_soon','special_price'])],'status'=>['required',Rule::in(['draft','published','archived'])],'is_private'=>['nullable','boolean'],'is_cruise'=>['nullable','boolean'],'tax_included'=>['nullable','boolean'],'infant_max_age'=>['nullable','integer','min:0','max:5'],'child_max_age'=>['nullable','integer','min:1','max:20','gt:infant_max_age'],'infant_needs_seat'=>['nullable','boolean'],'show_on_home'=>['nullable','boolean'],'show_in_carousel'=>['nullable','boolean'],'auto_draft'=>['nullable','boolean'],'category_ids'=>['nullable','array'],'category_ids.*'=>['exists:tour_categories,id'],'transportation_ids'=>['nullable','array'],'transportation_ids.*'=>['exists:transportations,id'],'pickup_point_ids'=>['nullable','array'],'pickup_point_ids.*'=>['exists:pickup_points,id'],'cruise.company'=>['nullable','required_if:is_cruise,1','string','max:255'],'cruise.departure_port'=>['nullable','required_if:is_cruise,1','string','max:255'],'cruise.cabin_type'=>['nullable','string','max:500'],'cruise.documents'=>['nullable','string'],'en.name'=>['required','string','max:255'],'filter_option_ids'=>['nullable','array'],'filter_option_ids.*'=>['integer','exists:tour_filter_options,id'],'en.short_description'=>['nullable','string'],'en.description'=>['nullable','string'],'en.cancellation_policy'=>['nullable','string'],'en.refund_policy'=>['nullable','string'],'en.deposit_policy'=>['nullable','string'],'en.boarding_rules'=>['nullable','string'],'en.baggage_rules'=>['nullable','string'],'en.important_notes'=>['nullable','string'],'en.meal_options'=>['nullable','string','max:2000'],'en.waiver_title'=>['nullable','string','max:255'],'en.waiver'=>['nullable','string']]+self::settingsRules());$this->resolveMedia($r,$d,'main_image',$tour?->getRawOriginal('main_image'));foreach(['is_private','is_cruise','show_on_home','show_in_carousel','tax_included','infant_needs_seat','auto_draft'] as $f)$d[$f]=$r->boolean($f);$d['infant_max_age']=(int)($d['infant_max_age']??1);$d['child_max_age']=(int)($d['child_max_age']??11);$d['sort_order']=$d['sort_order']??0;unset($d['category_ids'],$d['transportation_ids'],$d['pickup_point_ids'],$d['cruise'],$d['filter_option_ids']);$this->tourSettings($r,$d);return $d;}
}
