<?php

namespace App\Http\Requests;

use App\Models\Product;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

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
            "image" => "nullable|file|mimes:jpg,jpeg,png,webp|max:2048",
            "category_id" => "required|exists:categories,id",
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator) {
            if ($validator->errors()->has('name')) {
                return;
            }

            $name = $this->input('name');
            if (!is_string($name) || $name === '') {
                return;
            }

            $deleted = Product::onlyTrashed()->where('name', $name)->first();
            if ($deleted) {
                $validator->errors()->add(
                    'name',
                    "A deleted product with this name already exists. Restore it instead: POST /api/products/{$deleted->id}/restore"
                );
            }
        });
    }
}
