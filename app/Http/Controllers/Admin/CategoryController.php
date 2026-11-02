<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Category;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class CategoryController extends Controller
{
    public function index()
    {
        if (!auth()->user()->can('category.view')) {
            abort(403);
        }
        $adminId = auth()->user()->admin_id ?? auth()->id();
        $categories = Category::with('creator')->where('admin_id', $adminId)->latest()->get();
        return view('admin.category.index', compact('categories'));
    }

    public function create()
    {
        if (!auth()->user()->can('category.create')) {
            abort(403);
        }
        return view('admin.category.create');
    }

    public function store(Request $request)
    {
        if (!auth()->user()->can('category.create')) {
            abort(403);
        }

        $currentUser = auth()->user();
        $adminId = $currentUser->admin_id ?? $currentUser->id;

        $request->validate([
            'name' => ['required', 'string', 'max:255', Rule::unique('categories', 'name')->where('admin_id', $adminId)]
        ]);

        $data = [
            'name' => $request->name,
            'created_by' => $currentUser->id,
            'admin_id' => $adminId,
        ];

        Category::create($data);

        return redirect()->route('admin.category.index')->with('success', 'Category created successfully.');
    }

    public function edit(Category $category)
    {
        if (!auth()->user()->can('category.edit')) {
            abort(403);
        }

        $adminId = auth()->user()->admin_id ?? auth()->id();
        if ($category->admin_id !== $adminId) {
            abort(403);
        }

        return view('admin.category.edit', compact('category'));
    }

    public function update(Request $request, Category $category)
    {
        if (!auth()->user()->can('category.edit')) {
            abort(403);
        }

        $currentUser = auth()->user();
        $adminId = $currentUser->admin_id ?? $currentUser->id;

        if ($category->admin_id !== $adminId) {
            abort(403);
        }

        $request->validate([
            'name' => ['required', 'string', 'max:255', Rule::unique('categories', 'name')->ignore($category->id)->where('admin_id', $adminId)]
        ]);

        $category->update([
            'name' => $request->name
        ]);

        return redirect()->route('admin.category.index')->with('success', 'Category updated successfully.');
    }

    public function destroy(Category $category)
    {
        if (!auth()->user()->can('category.delete')) {
            abort(403);
        }

        $adminId = auth()->user()->admin_id ?? auth()->id();
        if ($category->admin_id !== $adminId) {
            abort(403);
        }

        $category->delete();

        return redirect()->route('admin.category.index')->with('success', 'Category deleted successfully.');
    }
}
