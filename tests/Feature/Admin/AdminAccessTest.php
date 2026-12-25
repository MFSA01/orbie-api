<?php

namespace Tests\Feature\Admin;

use App\Enums\UserRole;
use App\Models\User;
use Filament\Auth\Pages\Login;
use Illuminate\Support\Facades\Route;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Feature\Catalog\CatalogTestCase;

class AdminAccessTest extends CatalogTestCase
{
    public function test_guests_are_sent_to_the_login_page(): void
    {
        foreach ($this->pages() as $page) {
            $this->get($page)->assertRedirect('/admin/login');
        }

        $this->get('/admin/login')->assertOk();
    }

    public function test_the_login_page_links_to_the_site_icon(): void
    {
        $this->get('/admin/login')->assertOk()->assertSee('<link rel="icon" href="'.asset('favicon.svg').'"', false);
        $this->assertFileExists(public_path('favicon.svg'));
    }

    #[DataProvider('environments')]
    public function test_only_admins_can_open_the_panel(string $environment): void
    {
        $this->app['env'] = $environment;
        config(['app.env' => $environment]);

        foreach ([[UserRole::Customer, 403], [UserRole::Artisan, 403], [UserRole::Admin, 200]] as [$role, $status]) {
            $user = User::factory()->create()->forceFill(['role' => $role]);
            $user->save();

            foreach ($this->pages() as $page) {
                $this->actingAs($user)->get($page)->assertStatus($status);
            }
        }
    }

    public static function environments(): array
    {
        return ['local' => ['local'], 'production' => ['production']];
    }

    public function test_customers_cannot_log_in_with_a_valid_password(): void
    {
        $user = User::factory()->create(['password' => 'correct horse battery']);
        $login = fn () => Livewire::test(Login::class)
            ->fillForm(['email' => $user->email, 'password' => 'correct horse battery'])->call('authenticate');

        $login()->assertHasFormErrors(['email']);
        $this->assertGuest();

        $user->forceFill(['role' => UserRole::Admin])->save();
        $login()->assertHasNoFormErrors();
        $this->assertAuthenticatedAs($user);
    }

    public function test_the_panel_offers_no_registration_or_password_reset(): void
    {
        $this->assertSame([], array_values(array_filter(
            array_map(fn ($route) => $route->uri(), Route::getRoutes()->getRoutes()),
            fn (string $uri) => str_starts_with($uri, 'admin') && preg_match('/register|password/', $uri),
        )));
    }

    private function pages(): array
    {
        return array_values(array_filter(
            array_map(fn ($route) => '/'.$route->uri(), array_filter(
                Route::getRoutes()->getRoutes(),
                fn ($route) => in_array('GET', $route->methods(), true),
            )),
            fn (string $uri) => preg_match('#^/admin(/|$)#', $uri) && $uri !== '/admin/login' && ! str_contains($uri, '{'),
        ));
    }
}
