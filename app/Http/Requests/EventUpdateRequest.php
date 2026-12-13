<?php

namespace App\Http\Requests;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class EventUpdateRequest extends FormRequest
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
        // products already on this event may be soft-deleted — they must stay
        // editable. Only NEW lines require active products.
        $existingIds = $this->route('event')?->products()->pluck('products.id')->all() ?? [];

        return [
            "name" => "required|string|max:255",
            "description" => "required|string|max:5000",
            "start_date" => "required|date",
            "end_date" => "required|date|after:start_date",
            "event_items" => "required|array|max:50",
            "event_items.*.product_id" => [
                "required",
                Rule::exists("products", "id")->where(function ($q) use ($existingIds) {
                    $q->whereNull("deleted_at")->orWhereIn("id", $existingIds);
                }),
            ],
        ];
    }
}
