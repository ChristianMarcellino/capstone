<?php

namespace App\Http\Requests;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class OrderUpdateRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        // resubmitting the stored pickup date is always allowed — otherwise
        // every edit to an order whose pickup date passed would 422.
        // Compare by day so datetime input formats still match.
        $stored = $this->route('order')?->pickup_date;
        $submitted = $this->input('pickup_date');
        try {
            $sameDay = $stored && $submitted
                && \Carbon\Carbon::parse($submitted)->isSameDay(\Carbon\Carbon::parse($stored));
        } catch (\Throwable) {
            $sameDay = false;
        }
        $pickupDateRule = $sameDay
            ? 'required|date'
            : 'required|date|after_or_equal:today';

        // products already on this order may be soft-deleted — they must stay
        // editable (complete/cancel/etc). Only NEW lines require active products.
        $existingIds = $this->route('order')?->products()->pluck('products.id')->all() ?? [];

        return [
            "customer_name" => "required|string|max:255",
            "customer_phone" => "required|string|max:20",
            "notes" => "nullable|string|max:1000",
            "pickup_date" => $pickupDateRule,
            "status" => "required|string|in:complete,cancelled,on_progress",
            "order_items" => "required|array|max:50",
            "order_items.*.product_id" => [
                "required",
                Rule::exists("products", "id")->where(function ($q) use ($existingIds) {
                    $q->whereNull("deleted_at")->orWhereIn("id", $existingIds);
                }),
            ],
            "order_items.*.quantity" => "required|integer|min:1|max:999",
        ];
    }
}
