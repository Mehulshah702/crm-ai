<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\ProductRequest;
use App\Models\Product;
use App\Models\ProductApiSource;
use App\Models\ProductVariableDefault;
use App\Models\Category;
use Illuminate\Http\Request;

class ProductController extends Controller
{
    public function index()
    {
        if (!auth()->user()->can('product.view')) {
            abort(403);
        }
        $adminId = auth()->user()->admin_id ?? auth()->id();
        $products = Product::with('creator', 'apiSource')->where('admin_id', $adminId)->latest()->get();
        $apiSources = ProductApiSource::where('admin_id', $adminId)->orderBy('name')->get();
        $variableDefaults = ProductVariableDefault::forAdmin($adminId);

        return view('admin.product.index', compact('products', 'apiSources', 'variableDefaults'));
    }

    public function create()
    {
        if (!auth()->user()->can('product.create')) {
            abort(403);
        }
        $adminId = auth()->user()->admin_id ?? auth()->id();
        $categories = Category::where('admin_id', $adminId)->orderBy('name')->get();
        return view('admin.product.create', compact('categories'));
    }

    public function store(ProductRequest $request)
    {
        if (!auth()->user()->can('product.create')) {
            abort(403);
        }

        $currentUser = auth()->user();
        $data = [
            'category_id' => $request->category_id,
            'sku' => $request->sku,
            'name' => $request->name,
            'description' => $request->description,
            'mrp' => $request->mrp,
            'sale_price' => $request->sale_price,
            'created_by' => $currentUser->id,
        ];
        $data['admin_id'] = $currentUser->admin_id ?? $currentUser->id;

        Product::create($data);

        return redirect()->route('admin.product.index')->with('success', 'Product created successfully.');
    }

    public function edit(Product $product)
    {
        if (!auth()->user()->can('product.edit')) {
            abort(403);
        }
        $adminId = auth()->user()->admin_id ?? auth()->id();
        if ($product->admin_id !== $adminId) {
            abort(403);
        }

        $categories = Category::where('admin_id', $adminId)->orderBy('name')->get();
        return view('admin.product.edit', compact('product', 'categories'));
    }

    public function update(ProductRequest $request, Product $product)
    {
        if (!auth()->user()->can('product.edit')) {
            abort(403);
        }
        
        $adminId = auth()->user()->admin_id ?? auth()->id();
        if ($product->admin_id !== $adminId) {
            abort(403);
        }

        $product->update([
            'category_id' => $request->category_id,
            'sku' => $request->sku,
            'name' => $request->name,
            'description' => $request->description,
            'mrp' => $request->mrp,
            'sale_price' => $request->sale_price,
        ]);

        return redirect()->route('admin.product.index')->with('success', 'Product updated successfully.');
    }

    public function destroy(Product $product)
    {
        if (!auth()->user()->can('product.delete')) {
            abort(403);
        }

        $adminId = auth()->user()->admin_id ?? auth()->id();
        if ($product->admin_id !== $adminId) {
            abort(403);
        }

        $product->delete();
        return redirect()->route('admin.product.index')->with('success', 'Product deleted successfully.');
    }
}
