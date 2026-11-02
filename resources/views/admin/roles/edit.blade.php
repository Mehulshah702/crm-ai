@extends('admin.layouts.admin')

@section('content')
<div class="app-page-head d-flex flex-wrap gap-3 align-items-center justify-content-between">
    <div class="clearfix">
        <nav aria-label="breadcrumb">
            <ol class="breadcrumb mb-0">
                <li class="breadcrumb-item">
                    <a href="{{ route('admin.dashboard') }}">
                        <i class="fi fi-rr-home"></i> Home
                    </a>
                </li>
                <li class="breadcrumb-item">
                    <a href="{{ route('admin.roles.index') }}">Roles</a>
                </li>
                <li class="breadcrumb-item active" aria-current="page">Edit</li>
            </ol>
        </nav>
    </div>
</div>

<div class="row">
    <div class="col-12">
        <div class="card overflow-hidden">
            <div class="card-header d-flex align-items-center justify-content-between border-0 pb-0">
                <h5 class="mb-0">Edit Role: {{ $role->name }}</h5>
            </div>
            <div class="card-body">
                @if($errors->any())
                    <div class="alert alert-danger alert-dismissible fade show" role="alert">
                        <ul class="mb-0">
                            @foreach($errors->all() as $error)
                                <li>{{ $error }}</li>
                            @endforeach
                        </ul>
                        <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
                    </div>
                @endif

                <form action="{{ route('admin.roles.update', $role->id) }}" method="POST" novalidate>
                    @csrf
                    @method('PUT')
                    
                    <div class="mb-4">
                        <label for="name" class="form-label fw-bold">Role Name</label>
                        <input type="text" class="form-control @error('name') is-invalid @enderror" id="name" name="name" value="{{ old('name', $role->name) }}" placeholder="Enter role name">
                        @error('name')
                            <div class="invalid-feedback">{{ $message }}</div>
                        @enderror
                    </div>

                    <h5 class="fw-bold mb-3 d-flex justify-content-between align-items-center">
                        Assign Permissions
                        <div class="form-check form-switch fs-6 fw-normal">
                            <input class="form-check-input" type="checkbox" id="selectAllGlobal">
                            <label class="form-check-label" for="selectAllGlobal">Select All</label>
                        </div>
                    </h5>
                    
                    <div class="row">
                        @foreach($permissionsGrouped as $module => $permissions)
                            <div class="col-md-6 col-lg-4 mb-4">
                                <div class="card border border-light h-100 shadow-none bg-light">
                                    <div class="card-header border-bottom border-light bg-transparent d-flex justify-content-between align-items-center py-2">
                                        <h6 class="mb-0 text-capitalize text-primary">{{ str_replace('_', ' ', $module) }} Module</h6>
                                        <div class="form-check">
                                            <input class="form-check-input module-checkbox" type="checkbox" data-module="{{ $module }}" id="selectModule_{{ $module }}">
                                            <label class="form-check-label small" for="selectModule_{{ $module }}">All</label>
                                        </div>
                                    </div>
                                    <div class="card-body py-2">
                                        @foreach($permissions as $permission)
                                            <div class="form-check mb-2">
                                                <input class="form-check-input permission-checkbox module-{{ $module }}" type="checkbox" name="permissions[]" value="{{ $permission['name'] }}" id="perm_{{ $permission['id'] }}" {{ in_array($permission['name'], $rolePermissions) ? 'checked' : '' }}>
                                                <label class="form-check-label text-capitalize" for="perm_{{ $permission['id'] }}">
                                                    {{ str_replace('_', ' ', $permission['action']) }}
                                                </label>
                                            </div>
                                        @endforeach
                                    </div>
                                </div>
                            </div>
                        @endforeach
                    </div>

                    <div class="text-end mt-4">
                        <a href="{{ route('admin.roles.index') }}" class="btn btn-light me-2">Cancel</a>
                        <button type="submit" class="btn btn-primary"><i class="fi fi-rr-disk text-white me-2"></i> Update Role</button>
                    </div>
                </form>
            </div>
        </div>
    </div>
</div>

@push('scripts')
<script>
    document.addEventListener('DOMContentLoaded', function() {
        // Global Select All
        const selectAllGlobal = document.getElementById('selectAllGlobal');
        const allCheckboxes = document.querySelectorAll('.permission-checkbox');
        const allModuleCheckboxes = document.querySelectorAll('.module-checkbox');

        if(selectAllGlobal) {
            selectAllGlobal.addEventListener('change', function() {
                const isChecked = this.checked;
                allCheckboxes.forEach(cb => cb.checked = isChecked);
                allModuleCheckboxes.forEach(cb => cb.checked = isChecked);
            });
        }

        // Module Select All
        allModuleCheckboxes.forEach(moduleCb => {
            moduleCb.addEventListener('change', function() {
                const moduleName = this.getAttribute('data-module');
                const moduleCheckboxes = document.querySelectorAll('.module-' + moduleName);
                moduleCheckboxes.forEach(cb => cb.checked = this.checked);
                
                checkGlobalState();
            });
        });

        // Individual Permission Checkbox changes
        allCheckboxes.forEach(cb => {
            cb.addEventListener('change', function() {
                const classList = Array.from(this.classList);
                const moduleClass = classList.find(c => c.startsWith('module-'));
                
                if (moduleClass) {
                    const moduleName = moduleClass.replace('module-', '');
                    checkModuleState(moduleName);
                }
                
                checkGlobalState();
            });
        });

        function checkModuleState(moduleName) {
            const moduleCheckboxes = document.querySelectorAll('.module-' + moduleName);
            const moduleSelectAll = document.getElementById('selectModule_' + moduleName);
            
            if (moduleCheckboxes.length > 0 && moduleSelectAll) {
                const allChecked = Array.from(moduleCheckboxes).every(cb => cb.checked);
                moduleSelectAll.checked = allChecked;
            }
        }

        function checkGlobalState() {
            if(selectAllGlobal && allCheckboxes.length > 0) {
                const allChecked = Array.from(allCheckboxes).every(cb => cb.checked);
                selectAllGlobal.checked = allChecked;
            }
        }

        // Initial checks on page load
        if(allModuleCheckboxes.length > 0) {
            allModuleCheckboxes.forEach(moduleCb => {
                const moduleName = moduleCb.getAttribute('data-module');
                checkModuleState(moduleName);
            });
            checkGlobalState();
        }
    });
</script>
@endpush
@endsection
