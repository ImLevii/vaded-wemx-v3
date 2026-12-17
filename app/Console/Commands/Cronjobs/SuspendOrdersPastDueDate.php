<?php

namespace App\Console\Commands\Cronjobs;

use App\Models\AppTaskLog;
use App\Models\Email;
use App\Models\Order;
use App\Models\User;
use Illuminate\Console\Command;

class SuspendOrdersPastDueDate extends Command
{
    protected $signature = 'cronjobs:orders:suspend-expired';

    protected $description = 'Suspends active orders that are past their due date';

    public function handle(): void
    {
        $gracePeriodInDays = settings('suspend_period', 3);
        $orders = Order::getOrdersPastDueDate($gracePeriodInDays)->where('status', 'active')->with('user')->get();

        // Partner accounts are never suspendd automatically.
        [$partnerOrders, $orders] = $orders->partition(fn (Order $order) => (bool) $order->user?->isPartner());
        $orders = $orders->values();
        foreach ($partnerOrders as $order) {
            $this->info("Order #{$order->id} skipped: owner is a Partner.");
        }

        if ($orders->isEmpty()) {
            $this->info('No orders to suspend.');

            return;
        } else {
            $this->info("Found {$orders->count()} orders to suspend.");
        }

        foreach ($orders as $order) {
            $order->suspendServer();

            $order->log([
                'user_id' => null,
                'action' => 'order_suspended',
                'description' => 'Order has been suspended by system scheduler for being past due date.',
            ]);

            $this->info("Order #{$order->id} has been suspended.");
        }

        // log suspension event to application
        AppTaskLog::create([
            'task' => 'suspend_orders_past_due_date',
            'status' => 'completed',
            'message' => "{$orders->count()} orders were suspended for being past due date by {$gracePeriodInDays} days.",
            'show' => true,
            'data' => ['orders' => $orders->pluck('id')->toArray()],
        ]);

        $adminEmail = User::first()->email;

        Email::create([
            'to' => $adminEmail,
            'subject' => "{$orders->count()} Orders were suspended by the system",
            'lines' => [
                "**{$orders->count()} Orders** were suspended because they were **{$gracePeriodInDays} days** past their due date:",
            ],
            'table' => [
                'columns' => [
                    'Order ID',
                    'User',
                    'Package',
                    'Due Date',
                ],
                'rows' => $orders->map(fn ($order) => [
                    $order->id,
                    "{$order->user->email} (ID: {$order->user->id})",
                    $order->package->name,
                    $order->due_date?->toDateString(),
                ])->toArray(),
            ],
            'button_text' => 'View Suspended Orders',
            'button_url' => route('admin.orders.index', ['status' => 'suspended']),
        ]);

        $this->info('Order suspension process completed.');
    }
}
