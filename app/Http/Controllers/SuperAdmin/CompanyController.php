<?php

namespace App\Http\Controllers\SuperAdmin;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\Request;
use Spatie\Permission\Models\Role;
use Illuminate\Support\Facades\Hash;
use App\Http\Requests\Superadmin\StoreCompanyRequest;
use App\Http\Requests\Superadmin\UpdateCompanyRequest;
use Illuminate\Support\Facades\Auth;

class CompanyController extends Controller
{
    /**
     * Display a listing of the resource.
     */
    public function index()
    {
        $companies = User::role('Admin')->get();
        // Open delete requests, shown on each company's row (status + Review / Final delete).
        $deletions = \App\Models\CompanyDeletionRequest::whereIn('company_id', $companies->pluck('id'))
            ->whereIn('status', [...\App\Models\CompanyDeletionRequest::OPEN, \App\Models\CompanyDeletionRequest::FAILED])
            ->latest('id')->get()->unique('company_id')->keyBy('company_id');

        return view('superadmin.company.index', compact('companies', 'deletions'));
    }

    /**
     * Show the form for creating a new resource.
     */
    public function create()
    {
        return view('superadmin.company.create');
    }

    /**
     * Store a newly created resource in storage.
     */
    public function store(StoreCompanyRequest $request)
    {
        // The Helper company (created after the response) gets the same password.
        \App\Services\Helper\HelperSync::rememberPassword($request->email, $request->password);

        $user = User::create([
            'name' => $request->name,
            'email' => $request->email,
            'phone' => $request->phone,
            'helper_token' => $request->filled('helper_token') ? trim($request->helper_token) : null,
            'password' => Hash::make($request->password),
            'created_by' => $request->created_by,
        ]);

        $user->assignRole('Admin');

        return redirect()->route('superadmin.company.index')->with('success', 'Company created successfully.');
    }

    /**
     * Display the specified resource.
     */
    public function show(string $id)
    {
        $company = User::role('Admin')->findOrFail($id);
        return view('superadmin.company.show', compact('company'));
    }

    /**
     * Show the form for editing the specified resource.
     */
    public function edit(string $id)
    {
        $company = User::role('Admin')->findOrFail($id);
        return view('superadmin.company.edit', compact('company'));
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(UpdateCompanyRequest $request, string $id)
    {
        $company = User::role('Admin')->findOrFail($id);

        $data = [
            'name' => $request->name,
            'email' => $request->email,
            'phone' => $request->phone,
            'helper_token' => $request->filled('helper_token') ? trim($request->helper_token) : null,
            'created_by' => $request->created_by,
        ];

        if ($request->filled('password')) {
            $data['password'] = Hash::make($request->password);
        }

        $company->update($data);

        return redirect()->route('superadmin.company.index')->with('success', 'Company updated successfully.');
    }

    /**
     * Log the super admin in as the given company's admin user.
     */
    public function loginAs(string $id)
    {
        $company = User::role('Admin')->findOrFail($id);

        session(['impersonator_id' => Auth::id()]);
        Auth::login($company);

        return redirect()->route('admin.dashboard')->with('success', 'You are now logged in as ' . $company->name . '.');
    }

    /**
     * Remove the specified resource from storage.
     */
    /**
     * A company is never deleted in one step any more: Delete → type DELETE → backup + warning
     * email → super admin approves from the email link → "Final delete" (see CompanyDeletionController).
     */
    public function destroy(string $id)
    {
        User::role('Admin')->findOrFail($id);

        return redirect()->route('superadmin.company.index')
            ->with('error', 'Companies are deleted in steps: press Delete, type DELETE, approve from the warning email, then use Final delete.');
    }
}
