<?php

namespace Tests\Feature;

use App\MariaDb\Databases;
use App\Models\Database;
use App\Models\NotificationChannel;
use App\Models\Task;
use App\Models\User;
use App\Notify\Alert;
use App\Notify\Notifier;
use App\Services\MarioUpdates;
use App\Tasks\Tasks;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Tests\Concerns\UsesMariaDb;
use Tests\TestCase;

/**
 * The bell, the channels (email, webhook, Slack, Discord, Telegram) and the events that reach them.
 */
class NotificationsTest extends TestCase
{
    use RefreshDatabase, UsesMariaDb;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->admin = User::factory()->create(['email' => 'admin@example.org']);
    }

    private function channel(string $type, array $settings, array $events = ['disk.low']): NotificationChannel
    {
        return NotificationChannel::query()->create(['type' => $type, 'name' => ucfirst($type), 'settings' => $settings, 'events' => $events, 'enabled' => true]);
    }

    public function test_the_bell_tells_admins_and_the_people_of_the_database(): void
    {
        [$media, $acme] = [Database::query()->create(['name' => 'media', 'access' => 'none']), Database::query()->create(['name' => 'acme', 'access' => 'none'])];
        $ugo = User::factory()->asUser([$media->id => 'manager'])->create();
        // The ones who manage it; somebody who only looks at the data cannot do anything about it.
        $other = User::factory()->asUser([$media->id => 'viewer', $acme->id => 'manager'])->create();

        Notifier::send(new Alert('database.limit', 'media is at 95% of its size limit', '', null, [], 'media'));
        Notifier::send(new Alert('disk.low', 'The disk is 93% full'));

        $this->assertSame(2, $this->admin->notifications()->count());
        $this->assertSame(['media is at 95% of its size limit'], $ugo->notifications()->get()->pluck('data.title')->all());
        $this->assertSame(0, $other->notifications()->count());

        $this->actingAs($ugo)->get('/dashboard')->assertSee('1 unread notifications');
        $this->get('/notifications')->assertOk()->assertSee('media is at 95% of its size limit')->assertDontSee('The disk is');
    }

    public function test_the_bell_keeps_the_events_it_is_set_to(): void
    {
        NotificationChannel::bell()->forceFill(['events' => ['task.failed']])->save();

        Notifier::send(new Alert('disk.low', 'Full'));
        Notifier::send(new Alert('db-user.created', 'Key'));

        $this->assertSame(0, $this->admin->notifications()->count());
    }

    public function test_opening_a_notification_reads_it_and_stays_in_the_panel(): void
    {
        Notifier::send(new Alert('disk.low', 'Full', '', route('dashboard')));
        Notifier::send(new Alert('disk.low', 'Elsewhere', '', 'https://evil.example/'));
        [$elsewhere, $full] = $this->admin->notifications()->orderBy('created_at')->get()->sortBy(fn ($n) => $n->data['title'])->values()->all();

        $this->actingAs($this->admin);
        $this->get("/notifications/{$full->id}")->assertRedirect(route('dashboard'));
        $this->get("/notifications/{$elsewhere->id}")->assertRedirect(route('notifications.index'));
        $this->assertSame(0, $this->admin->unreadNotifications()->count());

        $other = User::factory()->create();
        $this->actingAs($other)->get("/notifications/{$full->id}")->assertNotFound();
    }

    public function test_channels_get_the_events_they_want(): void
    {
        Http::fake(['*' => Http::response('ok')]);
        Mail::fake();

        $this->channel('email', ['to' => 'ops@example.org, cto@example.org']);
        $this->channel('webhook', ['url' => 'https://hooks.example.org/mario', 'secret' => 's3cret']);
        $this->channel('slack', ['url' => 'https://hooks.slack.com/services/T/B/x']);
        $this->channel('discord', ['url' => 'https://discord.com/api/webhooks/1/x']);
        $this->channel('telegram', ['token' => '123456789:ABCDEFGHIJKLMNOPQRSTUVWXYZ', 'chat_id' => '-1001']);
        $this->channel('webhook', ['url' => 'https://other.example.org/'], ['task.failed']);

        Notifier::send(new Alert('disk.low', 'The disk is 93% full', '12 GB free', route('dashboard')));

        Http::assertSentCount(4);
        Http::assertSent(function (HttpRequest $request) {
            if ($request->url() !== 'https://hooks.example.org/mario') {
                return false;
            }
            $expected = 'sha256='.hash_hmac('sha256', $request->header('X-Mario-Timestamp')[0].'.'.$request->body(), 's3cret');

            return $request->header('X-Mario-Signature')[0] === $expected
                && $request['event'] === 'disk.low' && $request['level'] === 'warning' && $request['title'] === 'The disk is 93% full';
        });
        Http::assertSent(fn (HttpRequest $r) => str_starts_with($r->url(), 'https://hooks.slack.com/') && str_contains($r['text'], 'The disk is 93% full'));
        Http::assertSent(fn (HttpRequest $r) => str_starts_with($r->url(), 'https://discord.com/') && $r['allowed_mentions'] === ['parse' => []]);
        Http::assertSent(fn (HttpRequest $r) => $r->url() === 'https://api.telegram.org/bot123456789:ABCDEFGHIJKLMNOPQRSTUVWXYZ/sendMessage' && $r['chat_id'] === '-1001');
        Http::assertNotSent(fn (HttpRequest $r) => str_starts_with($r->url(), 'https://other.example.org'));
        Mail::assertSentCount(0); // Mail::raw is not a mailable: check the channel state instead
        $this->assertNull(NotificationChannel::query()->where('type', 'email')->sole()->last_error);
        $this->assertNotNull(NotificationChannel::query()->where('type', 'email')->sole()->last_sent_at);
    }

    public function test_a_channel_that_fails_keeps_the_error_and_nothing_breaks(): void
    {
        Http::fake(['*' => Http::response('nope', 500)]);
        $channel = $this->channel('webhook', ['url' => 'https://hooks.example.org/mario']);

        Notifier::send(new Alert('disk.low', 'Full'));

        $this->assertStringContainsString('answered 500', $channel->fresh()->last_error);
    }

    public function test_once_says_a_condition_once_until_it_is_over(): void
    {
        Notifier::once('disk.low', 3600, new Alert('disk.low', 'Full'));
        Notifier::once('disk.low', 3600, new Alert('disk.low', 'Full'));
        $this->assertSame(1, $this->admin->notifications()->count());

        Notifier::clear('disk.low');
        Notifier::once('disk.low', 3600, new Alert('disk.low', 'Full'));
        $this->assertSame(2, $this->admin->notifications()->count());
    }

    public function test_a_task_says_how_it_went(): void
    {
        $this->setUpMariaDb();
        $shop = $this->shop();
        $ugo = User::factory()->asUser([$shop->id => 'manager'])->create();
        $other = User::factory()->asUser()->create();
        NotificationChannel::bell()->forceFill(['events' => ['backup.completed', 'backup.failed', 'task.completed', 'task.failed']])->save();

        $tasks = app(Tasks::class);
        $this->assertSame(Task::COMPLETED, $tasks->backup($shop)->status);
        config(['mario.backups.min_free_bytes' => PHP_INT_MAX]);
        $this->assertSame(Task::FAILED, $tasks->backup($shop)->status);

        $events = fn (User $user): array => $user->notifications()->get()->pluck('data.event')->sort()->values()->all();
        $this->assertSame(['backup.completed', 'backup.failed'], $events($this->admin));
        $this->assertSame(['backup.completed', 'backup.failed'], $events($ugo));
        $this->assertSame([], $events($other));
        $this->assertStringContainsString('not enough room', $this->admin->notifications()->get()->pluck('data')->firstWhere('event', 'backup.failed')['body']);
    }

    public function test_settings_add_test_and_remove_a_channel(): void
    {
        Http::fake(['*' => Http::response('ok')]);
        $this->actingAs($this->admin);

        $this->get('/settings/notifications')->assertOk()->assertSee('In the panel')->assertSee('A backup did not pass its restore test');

        $this->post('/settings/notifications', ['type' => 'slack', 'name' => 'Ops', 'url' => 'not a url', 'events' => ['disk.low']])->assertSessionHasErrors('url');
        $this->post('/settings/notifications', ['type' => 'telegram', 'name' => 'TG', 'token' => 'bad', 'chat_id' => '1', 'events' => ['disk.low']])->assertSessionHasErrors('token');
        $this->post('/settings/notifications', ['type' => 'email', 'name' => 'Mail', 'to' => 'ops@example.org, nope', 'events' => ['disk.low']])->assertSessionHasErrors('to');
        $this->post('/settings/notifications', ['type' => 'slack', 'name' => 'Ops', 'url' => 'https://hooks.slack.com/services/T/B/x'])->assertSessionHasErrors('events');

        $this->post('/settings/notifications', ['type' => 'slack', 'name' => 'Ops', 'url' => 'https://hooks.slack.com/services/T/B/x', 'events' => ['disk.low', 'backup.failed']])
            ->assertSessionHasNoErrors();
        $channel = NotificationChannel::query()->where('name', 'Ops')->sole();
        $this->assertSame(['disk.low', 'backup.failed'], $channel->events);

        // The URL is a secret: never on the page, and an empty field keeps it.
        $this->get('/settings/notifications')->assertDontSee('services/T/B/x');
        $this->put("/settings/notifications/{$channel->id}", ['name' => 'Ops team', 'url' => '', 'events' => ['disk.low'], 'enabled' => '1'])->assertSessionHasNoErrors();
        $this->assertSame('https://hooks.slack.com/services/T/B/x', $channel->fresh()->settings['url']);

        $this->post("/settings/notifications/{$channel->id}/test")->assertSessionHas('status', 'Test sent to Ops team.');
        Http::assertSent(fn (HttpRequest $r) => str_contains($r['text'], 'Test notification'));

        $this->delete("/settings/notifications/{$channel->id}")->assertRedirect();
        $this->assertModelMissing($channel);

        $bell = NotificationChannel::bell();
        $this->delete("/settings/notifications/{$bell->id}")->assertNotFound();
        $this->put("/settings/notifications/{$bell->id}", ['events' => ['backup.failed']])->assertSessionHasNoErrors();
        $this->assertSame(['backup.failed'], $bell->fresh()->events);
    }

    public function test_a_users_cannot_configure_notifications(): void
    {
        $this->actingAs(User::factory()->asUser()->create());

        $this->get('/settings/notifications')->assertForbidden();
        $this->get('/notifications')->assertOk();
    }

    public function test_the_check_command_notices_a_database_near_its_limit_once(): void
    {
        $this->setUpMariaDb();
        $shop = $this->shop();
        $shop->forceFill(['size_limit' => (int) ($shop->fresh()->size / 0.95)])->save();
        $this->mock(MarioUpdates::class)->shouldIgnoreMissing()->shouldReceive('available')->andReturn(null)
            ->getMock()->shouldReceive('state')->andReturn([])->getMock()->shouldReceive('systemState')->andReturn([]);
        $told = fn (): array => $this->admin->notifications()->where('data->event', 'database.limit')->get()->pluck('data.title')->all();

        $this->artisan('mario:notifications:check')->assertSuccessful();
        $this->artisan('mario:notifications:check')->assertSuccessful();
        $this->assertSame(['mt_shop is at 95% of its size limit'], $told());

        // Below it and near it again: worth a word again.
        app(Databases::class)->measure($shop->forceFill(['size_limit' => 1024 ** 3]));
        $this->artisan('mario:notifications:check')->assertSuccessful();
        $shop->forceFill(['size_limit' => 1])->save();
        $this->artisan('mario:notifications:check')->assertSuccessful();
        $this->assertContains('mt_shop is over its size limit', $told());
    }
}
