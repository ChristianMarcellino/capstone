<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class WhatsappDraft extends Model
{
    protected $fillable = [
        'customer_name',
        'customer_phone',
        'notes',
        'date',
        'total',
        'status',
        'client_token',
    ];

    protected static function booted()
    {
        static::creating(function (WhatsappDraft $draft) {
            $draft->tracking_token ??= (string) Str::uuid();
        });

        static::saving(function (WhatsappDraft $draft) {
            $draft->total = (int) DB::table('whatsapp_draft_items')
                ->where('whatsapp_draft_id', $draft->id)
                ->selectRaw('COALESCE(SUM(quantity * item_price), 0) as aggregate')
                ->value('aggregate');
        });

        static::deleting(function (WhatsappDraft $draft) {
            DB::table('whatsapp_draft_items')->where('whatsapp_draft_id', $draft->id)->delete();
        });
    }

    public function order()
    {
        return $this->hasOne(Order::class);
    }

    public function products()
    {
        return $this->belongsToMany(Product::class, 'whatsapp_draft_items')
            ->withPivot(['quantity', 'item_price', 'item_name'])
            ->withTrashed();
    }

    public function syncItems(array $items): void
    {
        // draft is a quote — keep the originally snapshotted price/name for
        // products already on it; only new products get the current price
        $quoted = DB::table('whatsapp_draft_items')
            ->where('whatsapp_draft_id', $this->id)
            ->get()
            ->keyBy('product_id');

        DB::table('whatsapp_draft_items')->where('whatsapp_draft_id', $this->id)->delete();

        foreach ($items as $item) {
            $product = Product::withTrashed()->findOrFail($item['product_id']);
            $prev = $quoted->get($product->id);

            DB::table('whatsapp_draft_items')->insert([
                'whatsapp_draft_id' => $this->id,
                'product_id' => $product->id,
                'quantity' => (int) $item['quantity'],
                'item_price' => $prev->item_price ?? $product->price,
                'item_name' => $prev->item_name ?? $product->name,
            ]);
        }

        $this->recalculateTotal();
    }

    /**
     * Drafts don't hold stock, but creation is rejected when requested
     * quantities exceed what's available. Only enforced on store — updates
     * (reject/expire/edit) must always succeed.
     */
    public function assertStockAvailable(array $items): void
    {
        $requested = [];
        foreach ($items as $item) {
            $requested[$item['product_id']] = ($requested[$item['product_id']] ?? 0) + (int) $item['quantity'];
        }

        foreach ($requested as $productId => $quantity) {
            $product = Product::withTrashed()->findOrFail($productId);

            if ($product->stock < $quantity) {
                throw ValidationException::withMessages([
                    'whatsapp_draft_items' => "Insufficient stock for {$product->name}. Available: {$product->stock}",
                ]);
            }
        }
    }

    public function recalculateTotal(): void
    {
        $this->total = (int) DB::table('whatsapp_draft_items')
            ->where('whatsapp_draft_id', $this->id)
            ->selectRaw('COALESCE(SUM(quantity * item_price), 0) as aggregate')
            ->value('aggregate');

        $this->save();
    }
}
