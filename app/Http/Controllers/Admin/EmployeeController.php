<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;

class EmployeeController extends Controller
{
    public function index()
    {
        if (!auth()->user()->can('employee.view')) {
            abort(403);
        }

        return view('admin.employee');
    }
}
