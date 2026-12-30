<?php

namespace Tests\Feature;

use App\Actions\CartActions;
use App\Handlers\Cart\PackagePurchasedHandler;
use App\Handlers\CartCompletedHandler;
use App\Models\Cart;
use App\Models\CartOrderItem;
use App\Models\Category;
use App\Models\Currency;
use App\Models\GatewayConfig;
use App\Models\Order;
use App\Models\Package;
use App\Models\Payment;
use App\Models\ServerConnection;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class GuestCheckoutFulfilmentTest extends TestCase
{
    use RefreshDatabase;

    private Package $package;

    protected function setUp(): void
    {
        parent::setUp();
        config(['app.installed' => true, 'app.license_key' => 'WMX-TESTING-KEY']);
        Cache::put('lcs_checked_at', now(), 21600);
        Currency::query()->updateOrCreate(['currency' => 'USD'], ['display_name' => 'US Dollar', 'format' => '$1,0.00', 'market_rate' => 1, 'is_active' => true]);
        $category = Category::query()->create(['name' => 'VPS Hosting', 'slug' => 'vps-hosting', 'status' => 'active', 'icon' => '']);
        $connection = ServerConnection::query()->create(['alias' => 'guest-checkout-test', 'extension_identifier' => 'server-universal']);
        $this->package = Package::query()->create(['category_id' => $category->id, 'connection_id' => $connection->id, 'name' => 'Basic', 'slug' => 'basic', 'status' => 'active']);
    }

    private function guestCartWithItem(): Cart
    {
        $price = $this->package->prices()->create(['period_in_days' => 30, 'price' => 10, 'setup_fee' => 0, 'is_active' => true]);
        $cart = Cart::create(['session_id' => 'guest-session']);
        $cart->items()->create([
            'cartable_type' => $price::class,
            'cartable_id' => $price->id,
            'name' => 'Basic | VPS Hosting',
            'price' => 10,
            'quantity' => 1,
            'handler' => PackagePurchasedHandler::class,
        ]);

        return $cart;
    }

    public function test_guest_checkout_attaches_the_new_account_to_the_cart_and_order_items(): void
    {
        $cart = $this->guestCartWithItem();
        $gateway = GatewayConfig::create(['extension_identifier' => 'test', 'display_name' => 'Test', 'type' => 'redirect', 'namespace' => 'Test', 'config' => [], 'is_active' => true]);

        $payment = (new CartActions)->checkoutAsClient([
            'cart_id' => $cart->id,
            'gateway_config_id' => $gateway->id,
            'first_name' => 'Guest',
            'last_name' => 'Buyer',
            'username' => 'guestbuyer',
            'email' => 'guest.buyer@example.com',
            'password' => 'password123',
            'password_confirmation' => 'password123',
            'country' => 'HK',
            'zip_code' => '999087',
        ]);

        $user = User::where('email', 'guest.buyer@example.com')->firstOrFail();
        $this->assertSame($user->id, $payment->user_id);
        $this->assertSame($user->id, $cart->fresh()->user_id);

        $item = CartOrderItem::findOrFail($payment->data('order_items')[0]);
        $this->assertSame($user->id, $item->user_id);
    }

    public function test_completed_payment_creates_the_order_even_when_the_item_has_no_user_id(): void
    {
        Queue::fake();
        $user = User::factory()->create();
        $price = $this->package->prices()->create(['period_in_days' => 30, 'price' => 10, 'setup_fee' => 0, 'is_active' => true]);
        // What production payment 22 looked like: an order item without an owner.
        $item = CartOrderItem::create([
            'user_id' => null,
            'cartable_type' => $price::class,
            'cartable_id' => $price->id,
            'basket_identifier' => 'abc',
            'name' => 'Basic | VPS Hosting',
            'price' => 10,
            'quantity' => 1,
            'handler' => PackagePurchasedHandler::class,
        ]);
        $payment = Payment::create([
            'user_id' => $user->id,
            'description' => 'Payment for cart #1',
            'subtotal' => 10,
            'total' => 10,
            'currency' => 'USD',
            'data' => ['cart_id' => 0, 'order_items' => [$item->id]],
            'handler' => CartCompletedHandler::class,
        ]);

        (new CartCompletedHandler)->onPaymentCompleted($payment);

        $order = Order::where('user_id', $user->id)->first();
        $this->assertNotNull($order);
        $this->assertSame($price->id, $order->package_price_id);
        $this->assertSame($user->id, $item->fresh()->user_id);
    }

    public function test_a_failed_fulfilment_is_logged_instead_of_swallowed(): void
    {
        Log::spy();
        $item = CartOrderItem::create([
            'user_id' => null,
            'cartable_type' => PackagePriceMissing::class,
            'cartable_id' => 999,
            'basket_identifier' => 'abc',
            'name' => 'Broken',
            'price' => 1,
            'quantity' => 1,
            'handler' => PackagePurchasedHandler::class,
        ]);

        $item->completed();

        Log::shouldHaveReceived('error')->withArgs(fn ($message, $context) => $message === 'Cart item fulfilment failed after payment' && is_array($context) && ($context['cart_order_item_id'] ?? null) === $item->id);
    }
}
