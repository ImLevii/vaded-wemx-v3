<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Log;

class CartOrderItem extends Model
{
    protected $table = 'cart_order_items';

    protected $fillable = [
        'user_id',
        'cartable_type',
        'cartable_id',
        'basket_identifier',
        'name',
        'icon',
        'price',
        'quantity',
        'handler',
        'data',
        'is_paid',
    ];

    protected $casts = [
        'price' => 'decimal:8',
        'data' => 'array',
        'is_paid' => 'boolean',
    ];

    public function user()
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function cartable()
    {
        return $this->morphTo();
    }

    public function options()
    {
        return $this->hasMany(CartOrderItemOption::class, 'cart_order_item_id');
    }

    public function completed(): void
    {
        $handler = $this->handler ?? null;

        try {
            if ($handler && class_exists($handler)) {
                $handler = new $handler;
                $handler->handle($this);
            }
        } catch (\Throwable $e) {
            // The payment is already marked as paid, so a failure here must never
            // be silent: log it with enough context to fulfil the item by hand.
            Log::error('Cart item fulfilment failed after payment', [
                'cart_order_item_id' => $this->id,
                'user_id' => $this->user_id,
                'handler' => $this->handler,
                'cartable' => $this->cartable_type.'#'.$this->cartable_id,
                'exception' => $e::class,
                'message' => $e->getMessage(),
                'file' => $e->getFile().':'.$e->getLine(),
            ]);

            report($e);
        }
    }
}
