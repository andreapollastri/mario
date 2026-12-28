<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\Database;
use App\Models\User;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Notifications\DatabaseNotification;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

/**
 * Settings → Users: admins add, change and remove accounts, and give people a role in databases.
 */
class UsersTest extends TestCase
{
    use RefreshDatabase;

    private Database $media;

    private Database $acme;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->media = Database::query()->create(['name' => 'media', 'access' => 'none']);
        $this->acme = Database::query()->create(['name' => 'acme', 'access' => 'none']);
        $this->admin = User::factory()->create(['email' => 'admin@example.org']);
        $this->actingAs($this->admin)->withSession(['auth.password_confirmed_at' => time()]);
    }

    public function test_the_list_shows_roles_and_databases(): void
    {
        User::factory()->asUser([$this->media->id => 'viewer'])->create(['name' => 'Ugo', 'email' => 'ugo@example.org']);

        $this->get('/settings/users')->assertOk()
            ->assertSee('admin@example.org')->assertSee('you')
            ->assertSee('ugo@example.org')->assertSee('media')
            ->assertSee('Add a user');
        $this->get('/settings')->assertSee(route('users.index'), false);
    }

    public function test_an_admin_adds_a_user_with_databases(): void
    {
        $this->get('/settings/users/new')->assertOk()->assertSee('media')->assertSee('acme')->assertSee('Viewer, anonymized data');

        $input = ['name' => 'Ugo', 'email' => 'Ugo@Example.org', 'role' => 'user', 'password' => 'a-long-password-1', 'password_confirmation' => 'a-long-password-1'];
        $this->post('/settings/users', $input + ['databases' => ['media' => 'king']])->assertSessionHasErrors('databases.media');
        $this->post('/settings/users', $input + ['databases' => ['media' => 'editor', 'acme' => '', 'nowhere' => 'viewer']])->assertSessionHasNoErrors();

        $ugo = User::query()->where('email', 'ugo@example.org')->sole();
        $this->assertFalse($ugo->isAdmin());
        $this->assertSame(['media' => 'editor'], $this->roles($ugo));
        $this->assertTrue(Hash::check('a-long-password-1', $ugo->password));
        $this->assertSame(1, AuditLog::query()->where('event', 'users.created')->count());

        // The bell of every admin says so.
        $this->assertSame('user.created', DatabaseNotification::query()->where('notifiable_id', $this->admin->id)->sole()->data['event']);
    }

    public function test_a_link_by_email_instead_of_a_password(): void
    {
        Notification::fake();

        $this->post('/settings/users', ['name' => 'Eva', 'email' => 'eva@example.org', 'role' => 'admin', 'send_link' => '1'])
            ->assertSessionHasNoErrors()
            ->assertSessionHas('status', fn ($status) => str_contains($status, 'sent a link'));

        Notification::assertSentTo(User::query()->where('email', 'eva@example.org')->sole(), ResetPassword::class);
        $this->post('/settings/users', ['name' => 'Noa', 'email' => 'noa@example.org', 'role' => 'user'])->assertSessionHasErrors('password');
    }

    public function test_changing_what_a_user_reaches_works_at_once(): void
    {
        $ugo = User::factory()->asUser([$this->media->id => 'manager', $this->acme->id => 'viewer'])->create();
        $this->actingAs($ugo)->get('/databases')->assertSee('media')->assertSee('acme');

        $this->actingAs($this->admin)->put("/settings/users/{$ugo->id}", ['name' => $ugo->name, 'email' => $ugo->email, 'role' => 'user', 'databases' => ['media' => 'viewer']])
            ->assertSessionHasNoErrors();

        $this->assertSame(['media' => 'viewer'], $this->roles($ugo));
        $this->assertSame(1, AuditLog::query()->where('event', 'like', 'users.%')->where('subject_id', $ugo->id)->where('properties', 'like', '%acme%')->count());
        $this->actingAs($ugo->fresh())->get('/databases')->assertSee('media')->assertDontSee('acme');
        $this->get('/databases/acme')->assertNotFound();
        $this->get('/databases/media/settings')->assertForbidden();
    }

    public function test_an_admin_cannot_change_their_own_role_or_delete_themselves(): void
    {
        $this->put("/settings/users/{$this->admin->id}", ['name' => 'Me', 'email' => 'admin@example.org', 'role' => 'user'])->assertSessionHasErrors('role');
        $this->assertTrue($this->admin->fresh()->isAdmin());

        $this->delete("/settings/users/{$this->admin->id}")->assertSessionHasErrors('user');
        $this->assertModelExists($this->admin);
        $this->get("/settings/users/{$this->admin->id}")->assertOk()->assertDontSee('Delete the user');
    }

    public function test_an_admin_deletes_another_account(): void
    {
        $ugo = User::factory()->asUser([$this->media->id => 'viewer'])->create();
        $ugo->createToken('laptop');

        $this->delete("/settings/users/{$ugo->id}")->assertRedirect('/settings/users')->assertSessionHas('status', fn (string $status): bool => str_contains($status, 'can no longer sign in'));

        $this->assertModelMissing($ugo);
        $this->assertSame(0, DB::table('database_members')->count());
        $this->assertSame(0, DB::table('personal_access_tokens')->count());
        $this->assertModelExists($this->media);
    }

    public function test_promoting_a_user_and_the_admin_command(): void
    {
        $ugo = User::factory()->asUser()->create();
        $this->put("/settings/users/{$ugo->id}", ['name' => $ugo->name, 'email' => $ugo->email, 'role' => 'admin'])->assertSessionHasNoErrors();
        $this->assertTrue($ugo->fresh()->isAdmin());

        $eva = User::factory()->asUser()->create(['email' => 'eva@example.org']);
        $this->artisan('mario:admin', ['email' => 'eva@example.org', 'password' => 'new-password-1'])->assertSuccessful();
        $this->assertTrue($eva->fresh()->isAdmin());
    }

    /** @return array<string, string> database => role */
    private function roles(User $user): array
    {
        return DB::table('database_members')->join('databases', 'databases.id', '=', 'database_id')->where('user_id', $user->id)->pluck('role', 'databases.name')->all();
    }
}
