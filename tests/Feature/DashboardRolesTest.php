<?php

namespace Tests\Feature;

use App\Models\User;
use App\Support\DashboardStudio\Access;
use Database\Seeders\CmsPermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/** Customizable dashboard, phase 4: Roles & Visibility matrix and the owner's "preview as role". */
class DashboardRolesTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;
    private User $admin;
    private User $accountant;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(CmsPermissionSeeder::class);
        $this->owner = User::factory()->create();
        $this->owner->assignRole(Role::firstOrCreate(['name' => 'superadmin', 'guard_name' => 'web']));

        $admin = Role::firstOrCreate(['name' => 'admin', 'guard_name' => 'web']);
        $admin->syncPermissions(Permission::all());
        $this->admin = User::factory()->create();
        $this->admin->assignRole($admin);

        $acc = Role::firstOrCreate(['name' => 'Accountant', 'guard_name' => 'web']);
        $acc->syncPermissions(Permission::whereIn('name', ['list-bookings', 'list-customers', 'view-financial-info', 'view-finance-dashboard'])->get());
        $this->accountant = User::factory()->create();
        $this->accountant->assignRole($acc);
        Access::forget();
    }

    private function figures(User $user, array $keys, array $extra = []): array
    {
        return $this->actingAs($user)->postJson(route('dashboard-studio.query'), [
            'widgets' => array_map(fn ($k) => ['ref' => $k, 'type_key' => $k], $keys),
            'global' => ['date_range' => 'this_month'],
        ] + $extra)->assertOk()->json('results');
    }

    public function test_the_recommended_matrix_is_in_force_without_saving_it(): void
    {
        // Accountant: the guide hides passenger lists even though the role may list bookings.
        $this->assertSame('none', Access::level($this->accountant, 'passenger_lists'));
        $this->assertSame('limited', Access::level($this->accountant, 'customers'));
        $this->assertSame('allow', Access::level($this->accountant, 'profit'));
        // A role without the permission stays hidden whatever the matrix says.
        $this->assertSame('none', Access::level($this->accountant, 'marketing'));
    }

    public function test_only_the_owner_sees_and_changes_the_matrix(): void
    {
        $boot = $this->actingAs($this->admin)->get(route('home'))->assertOk()->viewData('boot');
        $this->assertNull($boot['access']);
        $this->actingAs($this->admin)->putJson(route('dashboard-studio.access.update'), ['matrix' => ['admin' => ['revenue' => 'none']]])->assertForbidden();

        $boot = $this->actingAs($this->owner)->get(route('home'))->assertOk()->viewData('boot');
        $this->assertNotNull($boot['access']);
        $this->assertSame('none', $boot['access']['matrix']['Accountant']['passenger_lists']);
    }

    public function test_hiding_a_domain_takes_money_off_that_roles_dashboard_at_once(): void
    {
        $this->assertArrayHasKey('value', $this->figures($this->admin, ['fin_total_sales_value'])['fin_total_sales_value']);

        $res = $this->actingAs($this->owner)->putJson(route('dashboard-studio.access.update'), ['matrix' => [
            'admin' => ['revenue' => 'none', 'payments' => 'bogus'],
            'nope' => ['revenue' => 'none'],
        ]])->assertOk();
        $this->assertSame(['admin · Revenue: Optional → Hidden'], $res->json('changes'), 'unknown roles and levels are ignored');
        $this->assertSame(1, DB::table('dashboard_role_access')->count());
        $this->assertDatabaseHas('activity_logs', ['action' => 'dashboard_access_changed']);

        Access::forget();
        $this->assertSame(['restricted' => true], $this->figures($this->admin, ['fin_total_sales_value'])['fin_total_sales_value']);

        $this->actingAs($this->owner)->postJson(route('dashboard-studio.access.reset'), ['role' => 'admin'])->assertOk();
        Access::forget();
        $this->assertArrayHasKey('value', $this->figures($this->admin, ['fin_total_sales_value'])['fin_total_sales_value']);
    }

    public function test_the_owner_can_preview_a_role_read_only(): void
    {
        $boot = $this->actingAs($this->owner)->get(route('home', ['as_role' => 'Accountant']))->assertOk()->viewData('boot');
        $this->assertSame('Accountant', $boot['preview']);
        $this->assertFalse($boot['can']['manage']);
        $this->assertNull($boot['access']);
        $keys = array_column($boot['catalog'], 'key');
        $this->assertContains('fin_net_profit', $keys);
        $this->assertNotContains('mkt_leads_by_source', $keys);

        $r = $this->figures($this->owner, ['mkt_leads_by_source', 'fin_net_profit'], ['as_role' => 'Accountant']);
        $this->assertSame(['restricted' => true], $r['mkt_leads_by_source']);
        $this->assertArrayHasKey('value', $r['fin_net_profit']);

        // Nobody else can preview: the parameter is ignored.
        $boot = $this->actingAs($this->accountant)->get(route('home', ['as_role' => 'admin']))->assertOk()->viewData('boot');
        $this->assertNull($boot['preview']);
    }
}
