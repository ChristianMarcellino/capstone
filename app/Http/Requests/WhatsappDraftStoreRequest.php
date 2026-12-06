<?php

namespace App\Http\Requests;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class WhatsappDraftStoreRequest extends FormRequest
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
        return [
            "customer_name" => "required|string",
            "customer_phone" => "required|string",
            "notes" => "nullable|string",
            "date" => "required|date",
            "status" => "nullable|string|in:pending",
            "client_token" => "nullable|string|max:64",
            "whatsapp_draft_items" => "required|array|max:50",
            "whatsapp_draft_items.*.product_id" => ["required", Rule::exists("products", "id")->whereNull("deleted_at")],
            "whatsapp_draft_items.*.quantity" => "required|integer|min:1|max:999",
        ];
    }
}
