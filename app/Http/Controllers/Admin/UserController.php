<?php
namespace App\Http\Controllers\Admin;use App\Support\Activity;use App\Http\Controllers\Controller;use App\Models\User;use Illuminate\Http\{RedirectResponse,Request};use Illuminate\Support\Facades\Hash;use Illuminate\Validation\Rule;use Illuminate\View\View;use Spatie\Permission\Models\Role;
class UserController extends Controller{
 public function __construct(){$this->middleware('permission:list-users')->only(['index','show']);$this->middleware('permission:create-users')->only(['create','store']);$this->middleware('permission:edit-users')->only(['edit','update']);$this->middleware('permission:delete-users')->only('destroy');}
 public function index(Request $r):View{$users=User::with('roles')->when($r->filled('q'),fn($q)=>$q->where(fn($x)=>$x->where('name','like','%'.$r->q.'%')->orWhere('email','like','%'.$r->q.'%')))->when($r->filled('role'),fn($q)=>$q->role($r->role))->latest()->paginate(20)->withQueryString();return view('admin.users.index',compact('users'));}
 public function create():View{return view('admin.users.create',['roles'=>Role::orderBy('name')->get()]+self::regionOptions());}
 public function store(Request $r):RedirectResponse{$d=$r->validate(['name'=>['required','string','max:255'],'email'=>['required','email','unique:users,email'],'phone'=>['nullable','string','max:50'],'password'=>['required','string','min:8'],'role'=>['required','exists:roles,name']]+self::regionRules());$user=User::create(['name'=>$d['name'],'email'=>$d['email'],'phone'=>$d['phone']??null,'password'=>Hash::make($d['password'])]);$user->syncRoles([$d['role']]);$this->syncRegions($r,$user);Activity::record('role_changed',$user,['role'=>[null,$d['role']]]);return redirect()->route('users.index')->with('message','User created.');}
 public function show(User $user):RedirectResponse{return redirect()->route('users.edit',$user);}
 public function edit(User $user):View{$this->guardSuperadmin($user);return view('admin.users.edit',['user'=>$user,'roles'=>Role::orderBy('name')->get()]+self::regionOptions());}
 public function update(Request $r,User $user):RedirectResponse{$this->guardSuperadmin($user);$d=$r->validate(['name'=>['required','string','max:255'],'email'=>['required','email',Rule::unique('users')->ignore($user)],'phone'=>['nullable','string','max:50'],'password'=>['nullable','string','min:8'],'role'=>['required','exists:roles,name']]+self::regionRules());$roleBefore=$user->getRoleNames()->implode(', ');$user->fill(['name'=>$d['name'],'email'=>$d['email'],'phone'=>$d['phone']??null]);if(!empty($d['password']))$user->password=Hash::make($d['password']);$user->save();$user->syncRoles([$d['role']]);$this->syncRegions($r,$user);
  // Roles live outside the users table and passwords are never stored in the history, so both are recorded here.
  if($roleBefore!==$d['role'])Activity::record('role_changed',$user,['role'=>[$roleBefore?:null,$d['role']]]);if(!empty($d['password']))Activity::record('password_changed',$user);return back()->with('message','User updated.');}
 public function destroy(Request $r,User $user):RedirectResponse{$this->guardSuperadmin($user);abort_if($user->id===$r->user()->id,422,'You cannot delete your own account.');$user->delete();return redirect()->route('users.index')->with('message','User deleted.');}

    /** Sprint note 47: destinations / tours a person is limited to (see ScopeToRegion). */
    private static function regionOptions(): array
    {
        return [
            'destinations' => \App\Models\Destination::withTranslation()->get()->sortBy('name'),
            'tours' => \App\Models\Tour::withoutGlobalScopes()->with('translations')->whereNull('deleted_at')->get()->sortBy('name'),
        ];
    }

    private static function regionRules(): array
    {
        return ['destination_ids' => ['nullable', 'array'], 'destination_ids.*' => ['integer', 'exists:destinations,id'], 'tour_ids' => ['nullable', 'array'], 'tour_ids.*' => ['integer', 'exists:tours,id']];
    }

    private function syncRegions(Request $r, User $user): void
    {
        $before = [\Illuminate\Support\Facades\DB::table('user_destinations')->where('user_id', $user->id)->pluck('destination_id')->sort()->values()->all(), \Illuminate\Support\Facades\DB::table('user_tours')->where('user_id', $user->id)->pluck('tour_id')->sort()->values()->all()];
        $after = [collect($r->input('destination_ids', []))->map(fn ($v) => (int) $v)->unique()->sort()->values()->all(), collect($r->input('tour_ids', []))->map(fn ($v) => (int) $v)->unique()->sort()->values()->all()];
        if ($before === $after) {
            return;
        }
        \Illuminate\Support\Facades\DB::transaction(function () use ($user, $after) {
            \Illuminate\Support\Facades\DB::table('user_destinations')->where('user_id', $user->id)->delete();
            \Illuminate\Support\Facades\DB::table('user_tours')->where('user_id', $user->id)->delete();
            \Illuminate\Support\Facades\DB::table('user_destinations')->insert(array_map(fn ($id) => ['user_id' => $user->id, 'destination_id' => $id], $after[0]));
            \Illuminate\Support\Facades\DB::table('user_tours')->insert(array_map(fn ($id) => ['user_id' => $user->id, 'tour_id' => $id], $after[1]));
        });
        Activity::record('regions_changed', $user, ['destinations' => [implode(',', $before[0]) ?: 'all', implode(',', $after[0]) ?: 'all'], 'tours' => [implode(',', $before[1]) ?: 'all', implode(',', $after[1]) ?: 'all']]);
    }

 /** The superadmin account is the recovery backstop, so it is read-only everywhere. */
 private function guardSuperadmin(User $user):void{abort_if($user->hasRole('superadmin'),403,'The superadmin account cannot be edited or deleted.');}
}
