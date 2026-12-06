<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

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

    public function products()
    {
        return $this->belongsToMany(Product::class, 'whatsapp_draft_items')
            ->withPivot(['quantity', 'item_price', 'item_name']);
    }

    public function syncItems(array $items): void
    {
        DB::table('whatsapp_draft_items')->where('whatsapp_draft_id', $this->id)->delete();

        foreach ($items as $item) {
            $product = Product::findOrFail($item['product_id']);

            DB::table('whatsapp_draft_items')->insert([
                'whatsapp_draft_id' => $this->id,
                'product_id' => $product->id,
                'quantity' => (int) $item['quantity'],
                'item_price' => $product->price,
                'item_name' => $product->name,
            ]);
        }

        $this->recalculateTotal();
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
