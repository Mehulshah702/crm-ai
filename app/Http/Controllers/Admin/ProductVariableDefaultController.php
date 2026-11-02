<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\ProductVariableDefault;
use Illuminate\Http\Request;

/**
 * The text a {{product_*}} tag prints when its product is no longer there.
 * Edited from the Product page, applied by FollowupAutomation when follow-ups
 * are created.
 */
class ProductVariableDefaultController extends Controller
{
    public function update(Request $request)
    {
        if (! auth()->user()->can('product.edit')) {
            abort(403);
        }

        $validated = $request->validate([
            'default_name'  => 'nullable|string|max:255',
            'default_price' => 'nullable|string|max:50',
            'default_sku'   => 'nullable|string|max:100',
        ]);

        $adminId = auth()->user()->admin_id ?? auth()->id();

        ProductVariableDefault::updateOrCreate(
            ['admin_id' => $adminId],
            $validated
        );

        ProductVariableDefault::forget($adminId);

        return back()->with('success', 'Variable defaults saved.');
    }
}
