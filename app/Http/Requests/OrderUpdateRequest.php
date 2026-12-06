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
        return [
            "customer_name" => "required|string",
            "customer_phone" => "required|string",
            "notes" => "nullable|string",
            "pickup_date" => "required|date",
            "status" => "required|string|in:complete,cancelled,on_progress",
            "order_items" => "required|array|max:50",
            "order_items.*.product_id" => ["required", Rule::exists("products", "id")->whereNull("deleted_at")],
            "order_items.*.quantity" => "required|integer|min:1|max:999",
        ];
    }
}
