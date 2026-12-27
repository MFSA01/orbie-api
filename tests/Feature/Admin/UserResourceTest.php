<?php

namespace Tests\Feature\Admin;

use App\Auth\AccountRemover;
use App\Enums\UserRole;
use App\Filament\Resources\Users\Pages\ListUsers;
use App\Filament\Resources\Users\Pages\ViewUser;
use App\Filament\Resources\Users\RelationManagers\SavedDesignsRelationManager;
use App\Filament\Resources\Users\UserResource;
use App\Models\SavedDesign;
use App\Models\User;
use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use Mockery;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;

class UserResourceTest extends AdminPanelTestCase
{
    private const NEW_PASSWORD = 'a brand new password';

    public function test_the_list_can_be_searched_and_filtered(): void
    {
        $budi = $this->user(['name' => 'Budi Santoso', 'email' => 'first@example.test']);
        $sari = $this->user(['name' => 'Sari Dewi', 'email' => 'second@example.test'], UserRole::Artisan);
        $list = fn () => Livewire::test(ListUsers::class)->loadTable();

        $list()->assertCanSeeTableRecords([$budi, $sari, auth()->user()])->assertCountTableRecords(3)
            ->assertSee(['Pelanggan', 'Artisan', 'Admin']);
        $list()->searchTable('santoso')->assertCanSeeTableRecords([$budi])->assertCountTableRecords(1);
        $list()->searchTable('second@example')->assertCanSeeTableRecords([$sari])->assertCountTableRecords(1);
        $list()->filterTable('role', 'customer')->assertCanSeeTableRecords([$budi])->assertCountTableRecords(1);
        $list()->filterTable('role', 'admin')->assertCanSeeTableRecords([auth()->user()])->assertCountTableRecords(1);
    }

    public function test_the_newest_users_come_first(): void
    {
        $old = $this->user(['created_at' => now()->subYear()]);
        $new = $this->user(['created_at' => now()->addMinute()]);

        Livewire::test(ListUsers::class)->loadTable()->assertCanSeeTableRecords([$new, auth()->user(), $old], inOrder: true);
    }

    public function test_deleted_designs_are_left_out_of_the_count_and_the_last_save(): void
    {
        $user = $this->user();
        $never = $this->user();
        foreach (['2026-03-01 10:00', '2026-03-02 20:30'] as $savedAt) {
            SavedDesign::factory()->for($user)->create(['last_saved_at' => $savedAt]);
        }
        SavedDesign::factory()->for($user)->create(['last_saved_at' => '2026-04-05 10:00'])->delete();

        // 20:30 UTC is 03:30 the next day in Jakarta.
        Livewire::test(ListUsers::class)->loadTable()
            ->assertTableColumnStateSet('saved_designs_count', 2, $user)
            ->assertTableColumnFormattedStateSet('saved_designs_max_last_saved_at', '03 Mar 2026 03:30', $user)
            ->assertTableColumnStateSet('saved_designs_count', 0, $never)
            ->assertTableColumnStateSet('saved_designs_max_last_saved_at', null, $never)
            ->assertSee('Belum pernah');

        $this->page($user)->assertSchemaComponentStateSet('designs', 2, 'infolist')->assertSee('03 Mar 2026 03:30')->assertDontSee('Belum pernah');
        $this->page($never)->assertSchemaComponentStateSet('designs', 0, 'infolist')->assertSee('Belum pernah');
    }

    public function test_the_number_of_queries_does_not_grow_with_the_number_of_users(): void
    {
        $count = function (int $expectedUsers): int {
            DB::flushQueryLog();
            DB::enableQueryLog();
            Livewire::test(ListUsers::class)->loadTable()->assertCountTableRecords($expectedUsers);
            DB::disableQueryLog();

            return count(DB::getQueryLog());
        };
        SavedDesign::factory()->for($this->user())->create();
        $few = $count(2);

        // Still one page: the table shows 10 rows by default.
        SavedDesign::factory()->count(7)->create();

        $this->assertSame($few, $count(9));
    }

    public function test_the_detail_page_shows_only_this_users_designs(): void
    {
        $user = $this->user(['name' => 'Budi Santoso']);
        $private = SavedDesign::factory()->for($user)->create(['display_name' => 'Desain biasa']);
        $shared = SavedDesign::factory()->for($user)->shared()->create(['display_name' => 'Desain dibagikan']);
        $other = SavedDesign::factory()->create(['display_name' => 'Milik orang lain']);
        $deleted = SavedDesign::factory()->for($user)->create();
        $deleted->delete();

        $this->get(UserResource::getUrl('view', ['record' => $user]))->assertOk()->assertSee(['Budi Santoso', $user->email, 'Pelanggan']);

        $designs = Livewire::test(SavedDesignsRelationManager::class, ['ownerRecord' => $user, 'pageClass' => ViewUser::class])->loadTable()
            ->assertCanSeeTableRecords([$private, $shared])->assertCanNotSeeTableRecords([$other, $deleted])
            ->assertTableColumnFormattedStateSet('is_public_share', 'Tidak', $private)
            ->assertTableColumnFormattedStateSet('is_public_share', 'Ya', $shared)
            ->assertSee('1.5.0');
        $this->assertSame([], $designs->instance()->getTable()->getFlatActions());
    }

    public function test_secrets_never_reach_the_browser(): void
    {
        $user = $this->user(['password' => 'the old password'], UserRole::Admin);
        $user->forceFill(['google_id' => 'google-id-987654', 'phone_wa' => '6281234567890', 'remember_token' => 'remember-abc'])->save();
        $secrets = [$user->password, 'google-id-987654', '6281234567890', 'remember-abc'];

        $this->get(UserResource::getUrl('view', ['record' => $user]))->assertOk()->assertDontSee($secrets, false);
        $this->page($user)->assertSchemaComponentStateSet('google', 'Ya', 'infolist');
        $this->page(auth()->user())->assertSchemaComponentStateSet('google', 'Tidak', 'infolist');

        foreach ([
            Livewire::test(ListUsers::class)->loadTable(),
            $this->page($user)->mountAction('edit')->assertActionDataSet(['name' => $user->name]),
            $this->page($user)->mountAction('setPassword'),
            Livewire::test(SavedDesignsRelationManager::class, ['ownerRecord' => $user, 'pageClass' => ViewUser::class])->loadTable(),
        ] as $component) {
            // The snapshot is what Livewire sends to the browser next to the HTML.
            $sent = $component->html().json_encode($component->snapshot, JSON_UNESCAPED_SLASHES);
            foreach ($secrets as $secret) {
                $this->assertStringNotContainsString($secret, $sent);
            }
        }
    }

    #[DataProvider('otherRoles')]
    public function test_other_roles_cannot_open_the_detail_page(UserRole $role): void
    {
        $user = $this->user(role: $role);

        $this->actingAs($user)->get(UserResource::getUrl('view', ['record' => $user]))->assertForbidden();
    }

    public static function otherRoles(): array
    {
        return ['customer' => [UserRole::Customer], 'artisan' => [UserRole::Artisan]];
    }

    public function test_renaming_changes_only_the_name(): void
    {
        $user = $this->user();
        $before = $user->refresh()->getRawOriginal();

        $this->page($user)->callAction('edit', [
            'name' => 'Nama Baru', 'email' => 'other@example.test', 'phone_wa' => '628999', 'role' => 'admin', 'password' => self::NEW_PASSWORD,
        ])->assertHasNoActionErrors();

        $after = $user->refresh()->getRawOriginal();
        $this->assertSame('Nama Baru', $after['name']);
        unset($before['name'], $before['updated_at'], $after['name'], $after['updated_at']);
        $this->assertSame($before, $after);
    }

    public function test_a_name_needs_1_to_100_characters(): void
    {
        $user = $this->user(['name' => 'Tetap']);

        $this->page($user)->callAction('edit', ['name' => ''])->assertHasActionErrors(['name' => 'Nama wajib diisi.']);
        $this->page($user)->callAction('edit', ['name' => str_repeat('é', 101)])->assertHasActionErrors(['name' => 'Nama maksimal 100 karakter.']);
        $this->assertSame('Tetap', $user->refresh()->name);

        $this->page($user)->callAction('edit', ['name' => str_repeat('é', 100)])->assertHasNoActionErrors();
        $this->assertSame(str_repeat('é', 100), $user->refresh()->name);
    }

    public function test_another_admin_gets_a_new_password(): void
    {
        $admin = $this->user(['password' => 'the old password'], UserRole::Admin);

        $page = $this->setPassword($admin, self::NEW_PASSWORD)->assertHasNoActionErrors()->assertNotified('Password diganti');

        $this->assertTrue(Hash::check(self::NEW_PASSWORD, $admin->refresh()->password));
        $this->assertFalse(Hash::check('the old password', $admin->password));
        $this->assertStringNotContainsString(self::NEW_PASSWORD, $page->html().json_encode([$page->snapshot, $page->effects, session()->all()]));
    }

    public function test_weak_or_mistyped_passwords_change_nothing(): void
    {
        $admin = $this->user(['password' => 'the old password'], UserRole::Admin);

        $this->setPassword($admin, 'elevenchars')->assertHasActionErrors(['password' => 'Password minimal 12 karakter.']);
        $this->setPassword($admin, self::NEW_PASSWORD, 'a brand new passwort')->assertHasActionErrors(['password' => 'Kedua password tidak sama.']);
        $this->setPassword($admin, '')->assertHasActionErrors([
            'password' => 'Password wajib diisi.', 'password_confirmation' => 'Ulangi password barunya.',
        ]);
        $this->assertTrue(Hash::check('the old password', $admin->refresh()->password));

        $this->setPassword($admin, 'twelve chars')->assertHasNoActionErrors();
    }

    public function test_passwords_can_only_be_set_for_other_admins(): void
    {
        $this->page($this->user(role: UserRole::Admin))->assertActionVisible('setPassword');

        foreach ([$this->user(), $this->user(role: UserRole::Artisan), auth()->user()] as $user) {
            $hash = $user->password;
            // Straight to the Livewire method, as a forged request would do.
            $this->page($user)->assertActionHidden('setPassword')->call('mountAction', 'setPassword')->assertActionNotMounted();
            $this->assertSame($hash, $user->refresh()->password);
        }
    }

    public function test_the_role_is_checked_again_when_the_password_is_submitted(): void
    {
        $admin = $this->user(role: UserRole::Admin);
        $page = $this->page($admin)->mountAction('setPassword')
            ->setActionData(['password' => self::NEW_PASSWORD, 'password_confirmation' => self::NEW_PASSWORD]);
        $admin->forceFill(['role' => UserRole::Customer])->save();

        $page->call('callMountedAction');

        $this->assertFalse(Hash::check(self::NEW_PASSWORD, $admin->refresh()->password));
    }

    #[DataProvider('otherRoles')]
    public function test_deleting_a_user_removes_everything_they_own(UserRole $role): void
    {
        Storage::fake('r2');
        $user = $this->user(['email' => 'budi@example.test'], $role);
        $user->createToken('phone');
        $designs = $this->designsWithImages($user);
        $designs[1]->delete();
        $kept = collect($this->designsWithImages($this->user()));
        $this->getJson('/api/v1/shared/orb-testcode2345')->assertOk();

        $this->page($user)->assertActionVisible('delete')->callAction('delete', ['email' => ' Budi@Example.test '])
            ->assertHasNoActionErrors()->assertNotified('User dihapus')->assertRedirect('/admin/users');

        $this->assertModelMissing($user);
        $this->assertEqualsCanonicalizing($kept->pluck('id')->all(), SavedDesign::withTrashed()->pluck('id')->all());
        $this->assertDatabaseCount('personal_access_tokens', 0);
        $this->assertEqualsCanonicalizing($kept->pluck('thumbnail_r2_key')->all(), Storage::disk('r2')->allFiles());
        $this->getJson('/api/v1/shared/orb-testcode2345')->assertNotFound();
    }

    public function test_deleting_needs_the_email_of_the_user(): void
    {
        $user = $this->user(['email' => 'budi@example.test']);
        SavedDesign::factory()->count(2)->for($user)->create();

        $this->page($user)->mountAction('delete')->assertMountedActionModalSee('2 desainnya dihapus permanen');
        $this->page($user)->callAction('delete', ['email' => ''])->assertHasActionErrors(['email' => 'Email wajib diisi.']);
        foreach (['budi', auth()->user()->email] as $wrong) {
            $this->page($user)->callAction('delete', ['email' => $wrong])->assertHasActionErrors(['email' => 'Email tidak cocok dengan user ini.']);
        }

        $this->assertModelExists($user);
        $this->assertDatabaseCount('saved_designs', 2);
    }

    public function test_admins_cannot_be_deleted(): void
    {
        foreach ([$this->user(role: UserRole::Admin), auth()->user()] as $admin) {
            $this->assertFalse(UserResource::canDelete($admin));
            $this->page($admin)->assertActionHidden('delete')->call('mountAction', 'delete')->assertActionNotMounted();
        }

        $promoted = $this->user();
        $page = $this->page($promoted)->mountAction('delete')->setActionData(['email' => $promoted->email]);
        $promoted->forceFill(['role' => UserRole::Admin])->save();
        $page->call('callMountedAction');
        $this->assertModelExists($promoted);

        $this->expectException(ModelNotFoundException::class);
        app(AccountRemover::class)->remove($promoted);
    }

    public function test_a_storage_failure_does_not_keep_the_account(): void
    {
        $user = $this->user();
        SavedDesign::factory()->for($user)->create(['thumbnail_r2_key' => 'user-thumbnails/a.png']);
        $disk = Mockery::mock(Filesystem::class);
        $disk->shouldReceive('delete')->once()->with('user-thumbnails/a.png')->andThrow(new RuntimeException('R2 is down'));
        Storage::set('r2', $disk);

        $this->page($user)->callAction('delete', ['email' => $user->email])->assertNotified('User dihapus');

        $this->assertModelMissing($user);
    }

    public function test_users_cannot_be_created_or_deleted_in_bulk(): void
    {
        $user = $this->user();
        $this->assertTrue(UserResource::canViewAny() && UserResource::canView($user) && UserResource::canEdit($user));

        foreach (['canCreate', 'canDeleteAny', 'canForceDeleteAny', 'canRestoreAny', 'canReorder'] as $ability) {
            $this->assertFalse(UserResource::$ability(), $ability);
        }
        foreach (['canForceDelete', 'canRestore', 'canReplicate'] as $ability) {
            $this->assertFalse(UserResource::$ability($user), $ability);
        }

        $this->get('/admin/users/create')->assertNotFound();
        $this->get("/admin/users/$user->id/edit")->assertNotFound();
        $this->page($user)->assertActionDoesNotExist('create');
        foreach (['create', 'delete'] as $action) {
            Livewire::test(ListUsers::class)->assertActionDoesNotExist($action);
        }
    }

    private function user(array $attributes = [], UserRole $role = UserRole::Customer): User
    {
        $user = User::factory()->create($attributes);
        $user->forceFill(['role' => $role])->save();

        return $user;
    }

    /**
     * @return list<SavedDesign>
     */
    private function designsWithImages(User $user): array
    {
        $designs = [];
        foreach ([1, 2] as $number) {
            $key = "user-thumbnails/$user->id-$number.png";
            Storage::disk('r2')->put($key, 'image');
            $shared = $number === 1 && ! SavedDesign::exists();
            $designs[] = SavedDesign::factory()->for($user)->when($shared, fn ($factory) => $factory->shared())->create(['thumbnail_r2_key' => $key]);
        }

        return $designs;
    }

    private function page(User $user): Testable
    {
        return Livewire::test(ViewUser::class, ['record' => $user->id]);
    }

    private function setPassword(User $user, string $password, ?string $confirmation = null): Testable
    {
        return $this->page($user)->callAction('setPassword', [
            'password' => $password, 'password_confirmation' => $confirmation ?? $password,
        ]);
    }
}
