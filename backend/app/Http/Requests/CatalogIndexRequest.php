<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

class CatalogIndexRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'q' => ['nullable', 'string', 'max:100'],
            'platform' => ['nullable', 'string', 'max:32'],
            'region' => ['nullable', 'string', 'max:16', 'regex:/^[A-Za-z0-9_-]+$/'],
            'min_price' => ['nullable', 'numeric', 'min:0', 'decimal:0,2'],
            'max_price' => ['nullable', 'numeric', 'min:0', 'decimal:0,2'],
            'sort' => ['nullable', 'in:price_asc,price_desc,name,newest'],
            'page' => ['nullable', 'integer', 'min:1'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
        ];
    }

    public function after(): array
    {
        return [
            function (Validator $validator): void {
                $minimum = $this->input('min_price');
                $maximum = $this->input('max_price');

                if (is_numeric($minimum) && is_numeric($maximum) && (float) $minimum > (float) $maximum) {
                    $validator->errors()->add('min_price', 'The minimum price must not exceed the maximum price.');
                }
            },
        ];
    }
}
