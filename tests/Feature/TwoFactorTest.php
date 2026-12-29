<?php

namespace Tests\Feature;

use App\Models\User;
use App\Support\TwoFactor;
use Database\Seeders\CmsPermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/** CRM §24: two-factor sign-in for high-privilege roles (authenticator app codes, RFC 6238). */
class TwoFactorTest extends TestCase
{
    use RefreshDatabase;

    private User $accountant;

    protected function setUp(): void
    {
        parent::setUp();
        config(['auth.two_factor_enforced' => true]);
        $this->seed(CmsPermissionSeeder::class);
        Role::firstOrCreate(['name' => 'superadmin', 'guard_name' => 'web']);
        $this->accountant = User::factory()->create(['email' => 'acc@example.com', 'password' => Hash::make('secret-password')]);
        $this->accountant->assignRole('Accountant');
    }

    private function login(User $user): void
    {
        $this->post(route('login_submit'), ['email' => $user->email, 'password' => 'secret-password']);
    }

    private function codeFor(User $user, int $offset = 0): string
    {
        return TwoFactor::code(TwoFactor::secret($user->fresh()), intdiv(time(), 30) + $offset);
    }

    /** Set up two-factor for the user and return the recovery codes. */
    private function enrol(User $user): array
    {
        TwoFactor::begin($user);

        return TwoFactor::confirm($user->fresh(), $this->codeFor($user));
    }

    public function test_codes_match_the_rfc_6238_test_vectors(): void
    {
        $secret = 'GEZDGNBVGY3TQOJQGEZDGNBVGY3TQOJQ'; // "12345678901234567890"
        $this->assertSame(['287082', '081804', '005924'], [TwoFactor::code($secret, 1), TwoFactor::code($secret, intdiv(1111111109, 30)), TwoFactor::code($secret, intdiv(1234567890, 30))]);
        $this->assertSame(32, strlen(TwoFactor::newSecret()));
    }

    public function test_a_required_role_sets_it_up_at_first_sign_in_and_gets_recovery_codes(): void
    {
        $this->login($this->accountant);
        $this->get(route('home'))->assertRedirect(route('two-factor.setup'));
        $this->get(route('two-factor.setup'))->assertOk()->assertSee('Protect your account')->assertSee('otpauth:', false)->assertSee(substr(TwoFactor::secret($this->accountant->fresh()), 0, 4));
        $this->post(route('two-factor.confirm'), ['code' => '000000'])->assertSessionHasErrors('code');
        $this->post(route('two-factor.confirm'), ['code' => $this->codeFor($this->accountant)])->assertRedirect(route('security.manage'));
        $this->assertTrue(TwoFactor::enabled($this->accountant->fresh()));
        $this->get(route('security.manage'))->assertOk()->assertSee('Save these recovery codes now.');
        $this->assertSame(8, TwoFactor::recoveryLeft($this->accountant->fresh()));
        $this->get(route('home'))->assertOk();
    }

    public function test_every_sign_in_needs_a_fresh_code_and_a_code_never_works_twice(): void
    {
        $this->enrol($this->accountant);
        $this->login($this->accountant);
        $this->get(route('expenses.index'))->assertRedirect(route('two-factor.challenge'));
        $this->post(route('two-factor.verify'), ['code' => '123456'])->assertSessionHasErrors('code');

        $code = $this->codeFor($this->accountant, 1); // the next step: not used at enrolment
        $this->post(route('two-factor.verify'), ['code' => $code])->assertRedirect(route('expenses.index'));
        $this->get(route('expenses.index'))->assertOk();

        $this->get(route('logout'));
        $this->login($this->accountant);
        $this->post(route('two-factor.verify'), ['code' => $code])->assertSessionHasErrors('code'); // replay
    }

    public function test_a_recovery_code_works_once_and_too_many_wrong_codes_lock_for_a_while(): void
    {
        $codes = $this->enrol($this->accountant);
        $this->login($this->accountant);
        $this->post(route('two-factor.verify'), ['code' => strtoupper($codes[0])])->assertRedirect();
        $this->assertSame(7, TwoFactor::recoveryLeft($this->accountant->fresh()));
        $this->get(route('logout'));
        $this->login($this->accountant);
        $this->post(route('two-factor.verify'), ['code' => $codes[0]])->assertSessionHasErrors('code');

        for ($i = 0; $i < 5; $i++) {
            $this->post(route('two-factor.verify'), ['code' => '111111']);
        }
        $this->post(route('two-factor.verify'), ['code' => $codes[1]])->assertSessionHasErrors('code');
        $this->assertStringStartsWith('Too many tries.', session('errors')->first('code'));
        $this->assertSame(7, TwoFactor::recoveryLeft($this->accountant->fresh()), 'a locked attempt does not use up a code');
    }

    public function test_the_security_page_cannot_be_used_to_skip_the_code_and_logout_ends_the_pass(): void
    {
        $other = User::factory()->create(['email' => 'other@example.com', 'password' => Hash::make('secret-password')]);
        $other->assignRole('Accountant');
        $this->enrol($this->accountant);
        $this->enrol($other);

        $this->login($this->accountant);
        $this->get(route('security.manage'))->assertRedirect(route('two-factor.challenge'));
        $this->post(route('security.disable'))->assertRedirect(route('two-factor.challenge'));
        $this->postJson(route('security.codes'))->assertForbidden();
        $this->post(route('two-factor.verify'), ['code' => $this->codeFor($this->accountant, 1)]);
        $this->get(route('home'))->assertOk();
        $this->post(route('security.disable'))->assertForbidden(); // the role requires it

        $this->get(route('logout'));
        $this->login($other);
        $this->get(route('home'))->assertRedirect(route('two-factor.challenge'));
    }

    public function test_roles_without_the_requirement_are_not_asked_and_superadmin_resets_a_lost_phone(): void
    {
        $leader = User::factory()->create(['password' => Hash::make('secret-password')]);
        $leader->assignRole('Tour Leader');
        $this->login($leader);
        $this->get(route('my-trips.index'))->assertOk();
        $this->get(route('logout'));

        $this->enrol($this->accountant);
        $boss = User::factory()->create(['password' => Hash::make('secret-password')]);
        $boss->assignRole('superadmin');
        $this->enrol($boss);
        $this->login($boss);
        $this->post(route('two-factor.verify'), ['code' => $this->codeFor($boss, 1)]);
        $this->get(route('users.edit', $this->accountant))->assertOk()->assertSee('Reset two-factor');
        $this->post(route('security.reset', $this->accountant))->assertRedirect();
        $this->assertFalse(TwoFactor::enabled($this->accountant->fresh()));
        $this->assertDatabaseHas('activity_logs', ['action' => 'two_factor_reset']);
        $this->post(route('security.reset', $boss))->assertForbidden();

        $this->post(route('security.roles'), ['roles' => ['Sales Manager']])->assertRedirect();
        $this->assertSame(['superadmin', 'Sales Manager'], TwoFactor::requiredRoles());
        $this->assertFalse(TwoFactor::required($this->accountant->fresh()));
    }

    public function test_only_an_account_exempted_in_the_config_skips_two_factor(): void
    {
        $role = \Spatie\Permission\Models\Role::firstOrCreate(['name' => 'superadmin', 'guard_name' => 'web']);
        $exempt = \App\Models\User::factory()->create(['email' => 'Excused@example.com']);
        $other = \App\Models\User::factory()->create();
        $exempt->assignRole($role);
        $other->assignRole($role);
        config(['auth.two_factor_exempt_emails' => ['excused@example.com']]);

        $this->actingAs($exempt)->get(route('tours.index'))->assertOk();
        $this->actingAs($other)->get(route('tours.index'))->assertRedirect(route('two-factor.setup'));
    }
}
