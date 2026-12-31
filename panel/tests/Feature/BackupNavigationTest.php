<?php

namespace Tests\Feature;

use App\Copies\RemoteServers;
use App\Models\BackupPlan;
use App\Models\Connection;
use App\Models\Database;
use App\Models\Sync;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class BackupNavigationTest extends TestCase
{
    use RefreshDatabase;

    private Database $shop;

    protected function setUp(): void
    {
        parent::setUp();
        $this->actingAs(User::factory()->create());
        $this->shop = Database::create(['name' => 'shop']);
    }

    public function test_admins_can_find_unplanned_databases_and_both_destination_types_before_the_first_backup(): void
    {
        Database::create(['name' => 'shop_mirror', 'kind' => Database::KIND_MIRROR]);
        $this->get('/backups')->assertOk()
            ->assertSee('/databases/shop/backups#schedule')
            ->assertDontSee('/databases/shop_mirror/backups')
            ->assertSee('Set schedule')->assertSee('provider=aws')->assertSee('provider=sftp');
        $this->get('/databases/shop/backups')->assertOk()
            ->assertSeeInOrder(['Automatic backups', 'Backup destination', 'Frequency and retention', 'Save schedule', 'No backups yet'])
            ->assertSee('Every 6 hours')->assertSee('Add SFTP server');
        $this->get('/connections/new?provider=aws')->assertOk()->assertSee('Johnny / Garage');
        $this->get('/connections/new?provider=sftp')->assertOk()->assertSee('SFTP server');
    }

    public function test_schedules_show_the_saved_frequency_and_destination_separately_from_history(): void
    {
        $bucket = Connection::create(['name' => 'Offsite', 'provider' => 'aws', 'path' => 'shop-copies']);
        $bucket->forceFill(['checked_at' => now()])->save();
        $this->shop->plan()->create(['enabled' => true, 'rules' => BackupPlan::DEFAULT_RULES, 'connection_id' => $bucket->id]);
        $this->get('/backups')->assertOk()->assertSee('Every day at 03:00')->assertSee('Offsite')->assertSee('1 active schedule');
        $this->get('/databases/shop/backups')->assertOk()->assertSee('Next backup')->assertSee('Remote retention')->assertSee('shop-copies');
        $this->get('/connections/'.$bucket->id)->assertOk()->assertSee('Choose database');
        $this->put('/databases/shop/plan', [
            'enabled' => '1', 'connection_id' => $bucket->id, 'keep_local' => '0', 'remote_keep_days' => 30,
            'rules' => [['every' => '6h', 'at' => '02:30', 'keep_days' => 7], ['every' => '']],
        ])->assertSessionHasNoErrors();
        $this->get('/backups')->assertSee('Every 6 hours from 02:30')->assertDontSee('+ local');
    }

    public function test_a_manager_sees_the_assigned_destination_without_admin_controls(): void
    {
        $store = Connection::create(['name' => 'Storage box', 'provider' => 'sftp', 'endpoint' => 'sftp://example.org']);
        $this->shop->plan()->create(['enabled' => false, 'rules' => BackupPlan::DEFAULT_RULES, 'connection_id' => $store->id]);
        $this->actingAs(User::factory()->asUser([$this->shop->id => 'manager'])->create());
        $this->get('/databases/shop/backups')->assertOk()->assertSee('Paused')->assertSee('Storage box')
            ->assertDontSee('Add S3 bucket')->assertDontSee('All schedules');
        $this->get('/tasks')->assertOk()->assertDontSee('Backups and transfers');
    }

    public function test_transfer_controls_use_existing_routes_and_distinguish_the_source_from_the_target(): void
    {
        $server = Connection::create(['name' => 'Warehouse', 'provider' => 'mariadb', 'endpoint' => 'mysql://db.test']);
        $server->forceFill(['checked_at' => now()])->save();
        $sync = Sync::create([
            'database_id' => $this->shop->id, 'connection_id' => $server->id, 'direction' => 'export',
            'remote_database' => 'shop_replica', 'interval_minutes' => 15, 'next_run_at' => now()->addMinutes(15),
        ]);
        $this->get('/connections')->assertOk()->assertSee('Backup destinations');
        $this->get('/connections/'.$server->id)->assertOk()->assertSee('Export to this server');
        $this->get('/transfers')->assertOk()->assertSee('shop → shop_replica on Warehouse')
            ->assertSee('Every 15 minutes')->assertSee('Edit frequency')->assertSee(route('syncs.update', $sync));
        $this->mock(RemoteServers::class)->shouldReceive('databases')->andReturn([['name' => 'shop_replica', 'tables' => 5, 'size' => 42]]);
        $this->get('/transfers/new?direction=export&connection='.$server->id)->assertOk()
            ->assertSee('Destination server')->assertSee('Repeat this transfer')->assertSee('will be overwritten');
        $this->get('/transfers/new?connection='.$server->id)->assertOk()->assertSee('Source server')->assertSee('safety copy');
    }
}
