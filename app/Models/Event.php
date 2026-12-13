<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Facades\DB;

class Event extends Model
{
    use SoftDeletes;

    protected $fillable = [
        'name',
        'description',
        'start_date',
        'end_date',
    ];

    protected static function booted()
    {
        static::forceDeleting(function (Event $event) {
            DB::table('event_items')->where('event_id', $event->id)->delete();
        });
    }

    public function products()
    {
        return $this->belongsToMany(Product::class, 'event_items')
            ->withPivot(['item_price', 'item_name'])
            ->withTrashed();
    }

    public function syncItems(array $items): void
    {
        $quoted = DB::table('event_items')
            ->where('event_id', $this->id)
            ->get()
            ->keyBy('product_id');

        DB::table('event_items')->where('event_id', $this->id)->delete();

        foreach ($items as $item) {
            $product = Product::withTrashed()->findOrFail($item['product_id']);
            $prev = $quoted->get($product->id);

            DB::table('event_items')->insert([
                'event_id' => $this->id,
                'product_id' => $product->id,
                'item_price' => $prev->item_price ?? $product->price,
                'item_name' => $prev->item_name ?? $product->name,
            ]);
        }
    }
}
