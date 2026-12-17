<?php

namespace Tests\Feature;

use App\Actions\UserActions;
use App\Events\Orders\OrderCreated;
use App\Jobs\Orders\OrderSuspendServer;
use App\Jobs\Orders\OrderTerminateServer;
use App\Models\Category;
use App\Models\Order;
use App\Models\Package;
use App\Models\PackagePrice;
use App\Models\ServerConnection;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use Illuminate\Validation\ValidationException;
use Livewire\Volt\Volt;
use Tests\TestCase;

class PartnerAccountTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private Package $package;

    private PackagePrice $price;

    protected function setUp(): void
    {
        parent::setUp();
        config(['app.installed' => true, 'app.license_key' => 'WMX-TESTING-KEY']);
        Cache::put('lcs_checked_at', now(), 21600);
        Queue::fake();
        Mail::fake();
        Http::preventStrayRequests();
        Event::fake([OrderCreated::class]);

        $this->admin = User::factory()->create(['status' => 'active', 'email_verified_at' => now()]); // first user = admin
        $category = Category::query()->create(['name' => 'Games', 'slug' => 'games', 'status' => 'active', 'icon' => 'server']);
        $connection = ServerConnection::query()->create(['alias' => 'test', 'extension_identifier' => 'server-universal']);
        $this->package = Package::query()->create(['category_id' => $category->id, 'connection_id' => $connection->id, 'name' => 'Minecraft', 'slug' => 'minecraft', 'status' => 'active']);
        $this->price = PackagePrice::query()->create(['package_id' => $this->package->id, 'price' => 30, 'period_in_days' => 30, 'is_active' => true]);
    }

    private function order(User $user, string $status, int $daysPastDue): Order
    {
        return Order::query()->create([
            'user_id' => $user->id, 'package_id' => $this->package->id, 'package_price_id' => $this->price->id,
            'status' => $status, 'cycle_price' => 30, 'period_in_days' => 30,
            'due_date' => now()->subDays($daysPastDue), 'last_renewed_at' => now()->subDays(30 + $daysPastDue),
            'auto_balance_renew' => false, 'data' => ['name' => 'SMP'],
        ]);
    }

    private function makePartner(User $user, bool $partner = true): User
    {
        $this->actingAs($this->admin);

        return UserActions::setPartnerAsAdmin(['user_id' => $user->id, 'partner' => $partner, 'note' => 'YouTube partner']);
    }

    public function test_admin_can_grant_and_remove_partner_status_with_activity_log(): void
    {
        $user = User::factory()->create(['data' => ['keep' => 'me']]);

        $user = $this->makePartner($user);
        $this->assertTrue($user->fresh()->isPartner());
        $this->assertSame('YouTube partner', $user->fresh()->partnerInfo()['note']);
        $this->assertSame($this->admin->id, $user->fresh()->partnerInfo()['by']);
        $this->assertSame('me', $user->fresh()->data['keep']);

        $this->makePartner($user, false);
        $this->assertFalse($user->fresh()->isPartner());
        $this->assertSame('me', $user->fresh()->data['keep']);
        $this->assertDatabaseHas('activity_logs', ['model_id' => $user->id, 'event' => 'user.updated.partner', 'new_value' => 'Customer']);
    }

    public function test_scheduler_skips_partner_orders_but_still_handles_customers(): void
    {
        $partner = $this->makePartner(User::factory()->create());
        $customer = User::factory()->create();

        $partnerActive = $this->order($partner, 'active', 5);
        $customerActive = $this->order($customer, 'active', 5);
        $partnerSuspended = $this->order($partner, 'suspended', 10);
        $customerSuspended = $this->order($customer, 'suspended', 10);

        $this->artisan('cronjobs:orders:suspend-expired')->expectsOutputToContain("Order #{$partnerActive->id} skipped")->assertSuccessful();
        $this->artisan('cronjobs:orders:terminate-expired')->expectsOutputToContain("Order #{$partnerSuspended->id} skipped")->assertSuccessful();

        Queue::assertPushed(OrderSuspendServer::class, 1);
        Queue::assertPushed(OrderSuspendServer::class, fn ($job) => $job->order->is($customerActive));
        Queue::assertPushed(OrderTerminateServer::class, 1);
        Queue::assertPushed(OrderTerminateServer::class, fn ($job) => $job->order->is($customerSuspended));
    }

    public function test_admin_cannot_suspend_or_terminate_partner_orders_or_suspend_the_account(): void
    {
        $partner = $this->makePartner(User::factory()->create());
        $order = $this->order($partner, 'active', 0);

        foreach (['suspendOrderAsAdmin', 'terminateOrderAsAdmin'] as $action) {
            try {
                $order->actions()->{$action}(['order_id' => $order->id]);
                $this->fail("{$action} was allowed on a partner order");
            } catch (ValidationException $e) {
                $this->assertStringContainsString('Partner', $e->errors()['order_id'][0]);
            }
        }
        $this->assertSame('active', $order->fresh()->status);

        $this->expectException(ValidationException::class);
        UserActions::updateUserAsAdmin(['user_id' => $partner->id, 'status' => 'suspended']);
    }

    public function test_admin_pages_show_partner_card_badge_and_protected_order_actions(): void
    {
        $partner = $this->makePartner(User::factory()->create());
        $order = $this->order($partner, 'active', 0);
        $session = ['admin_reauthenticated_at' => now()->toDateTimeString()];

        $this->actingAs($this->admin)->withSession($session)->get(route('admin.users.edit', $partner))
            ->assertOk()->assertSee('Remove Partner')->assertSee('Partner since');
        $this->actingAs($this->admin)->withSession($session)->get(route('admin.users.index'))
            ->assertOk()->assertSee('Protected from suspension and termination');
        $this->actingAs($this->admin)->withSession($session)->get(route('admin.orders.edit', $order))
            ->assertOk()->assertSee("can't be suspended or terminated", false);

        Volt::test(admin_view_path('users.livewire.user-partner-card'), ['user' => $partner])
            ->call('setPartner', false)->assertHasNoErrors();
        $this->assertFalse($partner->fresh()->isPartner());
    }
}
