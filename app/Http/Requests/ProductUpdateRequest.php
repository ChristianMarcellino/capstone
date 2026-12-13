<?php

namespace App\Http\Requests;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ProductUpdateRequest extends FormRequest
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
            "name" => [
                "required",
                "string",
                "max:255",
                Rule::unique('products', 'name')->whereNull('deleted_at')->ignore($this->route('product')),
            ],
            "description" => "required|string|max:5000",
            "price" => "required|integer|min:0|max:2147483647",
            // stock intentionally absent — orders change it; absolute writes
            // here would overwrite concurrent deductions (use /stock endpoint)
            "image" => "nullable|file|mimes:jpg,jpeg,png,webp|max:2048",
            "category_id" => "required|exists:categories,id",
        ];
    }
}
