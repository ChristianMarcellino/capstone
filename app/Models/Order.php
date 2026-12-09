<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class Order extends Model
{
    protected $fillable = [
        'customer_name',
        'customer_phone',
        'notes',
        'pickup_date',
        'total',
        'status',
        'tracking_token',
        'whatsapp_draft_id',
    ];

    protected static function booted()
    {
        static::creating(function (Order $order) {
            $order->tracking_token ??= (string) Str::uuid();
        });

        static::saving(function (Order $order) {
            $order->total = (int) DB::table('order_items')
                ->where('order_id', $order->id)
                ->selectRaw('COALESCE(SUM(quantity * item_price), 0) as aggregate')
                ->value('aggregate');
        });

        static::deleting(function (Order $order) {
            // only on_progress orders still hold restorable stock:
            // complete = fulfilled (never restock), cancelled = already released
            if ($order->status === 'on_progress') {
                $order->restoreItemsStock();
            }

            DB::table('order_items')->where('order_id', $order->id)->delete();
        });
    }

    public function draft()
    {
        return $this->belongsTo(WhatsappDraft::class, 'whatsapp_draft_id');
    }

    public function products()
    {
        return $this->belongsToMany(Product::class, 'order_items')
            ->withPivot(['quantity', 'item_price', 'item_name'])
            ->withTrashed();
    }

    public function restoreItemsStock(): void
    {
        $items = DB::table('order_items')->where('order_id', $this->id)->get();

        foreach ($items as $item) {
            Product::whereKey($item->product_id)->increment('stock', $item->quantity);
        }
    }

    public function syncItems(array $items, $quoted = null): void
    {
        // cancelled orders hold no stock — skip all stock movement
        $adjustStock = $this->status !== 'cancelled';

        $existing = DB::table('order_items')->where('order_id', $this->id)->get();
        // $quoted may be supplied by the caller when pivot rows were already
        // cleared (cancelled -> active) but their price snapshot must survive
        $quoted ??= $existing->keyBy('product_id');

        if ($adjustStock) {
            foreach ($existing as $item) {
                Product::whereKey($item->product_id)->increment('stock', $item->quantity);
            }
        }

        DB::table('order_items')->where('order_id', $this->id)->delete();

        foreach ($items as $item) {
            $product = Product::withTrashed()->whereKey($item['product_id'])->lockForUpdate()->firstOrFail();
            $quantity = (int) $item['quantity'];
            $prev = $quoted->get($product->id);

            if ($adjustStock) {
                if ($product->stock < $quantity) {
                    throw ValidationException::withMessages([
                        'order_items' => "Insufficient stock for {$product->name}. Available: {$product->stock}",
                    ]);
                }

                $product->decrement('stock', $quantity);
            }

            DB::table('order_items')->insert([
                'order_id' => $this->id,
                'product_id' => $product->id,
                'quantity' => $quantity,
                // keep the originally quoted price/name for products already on
                // the order; incoming overrides only apply to new lines
                'item_price' => $prev->item_price ?? $item['item_price'] ?? $product->price,
                'item_name' => $prev->item_name ?? $item['item_name'] ?? $product->name,
            ]);
        }

        $this->recalculateTotal();
    }

    public function recalculateTotal(): void
    {
        $this->total = (int) DB::table('order_items')
            ->where('order_id', $this->id)
            ->selectRaw('COALESCE(SUM(quantity * item_price), 0) as aggregate')
            ->value('aggregate');

        $this->save();
    }
}
