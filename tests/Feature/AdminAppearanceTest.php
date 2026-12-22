<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AdminAppearanceTest extends TestCase
{
    use RefreshDatabase;

    public function test_staff_member_saves_their_own_appearance(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->postJson(route('admin.appearance'), ['theme' => 'dark'])->assertOk()->assertJson(['theme' => 'dark']);
        $this->assertSame('dark', $user->fresh()->admin_theme);

        $this->actingAs($user)->postJson(route('admin.appearance'), ['theme' => 'purple'])->assertStatus(422);
        $this->assertSame('dark', $user->fresh()->admin_theme);
    }

    public function test_guests_cannot_change_appearance(): void
    {
        $this->postJson(route('admin.appearance'), ['theme' => 'dark'])->assertStatus(401);
    }

    public function test_dark_choice_is_rendered_before_the_page_paints(): void
    {
        $this->seed(\Database\Seeders\CmsPermissionSeeder::class);
        $user = User::factory()->create();
        $user->assignRole(\Spatie\Permission\Models\Role::firstOrCreate(['name' => 'superadmin', 'guard_name' => 'web']));
        $this->actingAs($user)->withSession(['2fa_passed' => true]);

        $light = $this->get(route('customers.index'))->assertOk()->getContent();
        $this->assertStringContainsString('data-admin-theme="light"', $light);
        $this->assertMatchesRegularExpression('/id="admin-dark-bootstrap"[^>]*media="not all"/', $light);

        $user->forceFill(['admin_theme' => 'dark'])->save();
        $dark = $this->get(route('customers.index'))->assertOk()->getContent();
        $this->assertStringContainsString('class="admin-dark"', $dark);
        $this->assertMatchesRegularExpression('/id="admin-dark-bootstrap"[^>]*media="all"/', $dark);

        $user->forceFill(['admin_theme' => 'system'])->save();
        $system = $this->get(route('customers.index'))->assertOk()->getContent();
        $this->assertMatchesRegularExpression('/id="admin-dark-app"[^>]*media="\(prefers-color-scheme: dark\)"/', $system);
    }
}
