<?php

namespace App\Http\Requests\Admin;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ProductRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        $currentUser = auth()->user();
        $adminId = $currentUser->hasRole('Admin') ? $currentUser->id : $currentUser->admin_id;
        $productId = $this->route('product') ? $this->route('product')->id : null;

        return [
            'category_id' => ['required', Rule::exists('categories', 'id')->where('admin_id', $adminId)],
            'sku'         => ['nullable', Rule::unique('products', 'sku')->ignore($productId)->where('admin_id', $adminId)],
            'name'        => 'required|string|max:255',
            'mrp'         => 'nullable|numeric',
            'sale_price'  => 'nullable|numeric',
        ];
    }
}
