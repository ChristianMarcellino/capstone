<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class Product extends Model
{
    use SoftDeletes;

    protected $fillable = [
        'name',
        'description',
        'price',
        'stock',
        'image_url',
        'image_id',
        'category_id',
    ];

    // generated column backing the active-name unique index — never exposed
    protected $hidden = ['name_active'];

    public function category()
    {
        return $this->belongsTo(Category::class);
    }

    public function orders()
    {
        return $this->belongsToMany(Order::class, 'order_items')
            ->withPivot(['quantity', 'item_price', 'item_name']);
    }

    public function events()
    {
        return $this->belongsToMany(Event::class, 'event_items')
            ->withPivot(['item_price', 'item_name']);
    }

    public function whatsappDrafts()
    {
        return $this->belongsToMany(WhatsappDraft::class, 'whatsapp_draft_items')
            ->withPivot(['quantity', 'item_price', 'item_name']);
    }
}
