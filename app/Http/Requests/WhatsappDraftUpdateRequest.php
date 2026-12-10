<?php

namespace App\Http\Requests;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class WhatsappDraftUpdateRequest extends FormRequest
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
        // products already on this draft may be soft-deleted — reject/expire/
        // accept must still work. Only NEW lines require active products.
        $existingIds = $this->route('whatsappDraft')?->products()->pluck('products.id')->all() ?? [];

        return [
            "customer_name" => "required|string|max:255",
            "customer_phone" => "required|string|max:20",
            "notes" => "nullable|string|max:1000",
            "date" => "required|date",
            "status" => "required|string|in:accepted,rejected,expired,pending",
            "whatsapp_draft_items" => "required|array|max:50",
            "whatsapp_draft_items.*.product_id" => [
                "required",
                Rule::exists("products", "id")->where(function ($q) use ($existingIds) {
                    $q->whereNull("deleted_at")->orWhereIn("id", $existingIds);
                }),
            ],
            "whatsapp_draft_items.*.quantity" => "required|integer|min:1|max:999",
        ];
    }
}
