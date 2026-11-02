@extends('superadmin.layouts.superadmin')

@section('content')
<div class="app-page-head d-flex flex-wrap gap-3 align-items-center justify-content-between">
    <div class="clearfix">
        <nav aria-label="breadcrumb">
            <ol class="breadcrumb mb-0">
                <li class="breadcrumb-item">
                    <a href="{{ route('superadmin.dashboard') }}">
                        <i class="fi fi-rr-home"></i> Home
                    </a>
                </li>
                <li class="breadcrumb-item active" aria-current="page">Profile</li>
            </ol>
        </nav>
        <h3 class="mb-0 mt-2">My Profile</h3>
    </div>
</div>

<div class="row">
    <div class="col-xl-8">
        @if (session('success'))
            <div class="alert alert-success alert-dismissible fade show" role="alert">
                {{ session('success') }}
                <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
            </div>
        @endif

        @if ($errors->any())
            <div class="alert alert-danger alert-dismissible fade show" role="alert">
                <ul class="mb-0">
                    @foreach ($errors->all() as $error)
                        <li>{{ $error }}</li>
                    @endforeach
                </ul>
                <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
            </div>
        @endif

        <div class="card overflow-hidden">
            <div class="card-header d-flex align-items-center justify-content-between border-0 pb-0">
                <h5 class="mb-0">Profile Information</h5>
            </div>
            <div class="card-body">
                <form action="{{ route('superadmin.profile.update') }}" method="POST" enctype="multipart/form-data">
                    @csrf
                    <div class="row">
                        <div class="col-12 mb-4">
                            <label class="form-label d-block">Profile Picture</label>
                            <div class="d-flex align-items-center gap-3 flex-wrap">
                                <div>
                                    <img id="profile_pic_preview"
                                         src="{{ $user->profile_pic ? asset($user->profile_pic) : asset('assets/images/avatar/avatar2.webp') }}"
                                         alt="Profile Picture"
                                         class="rounded-circle border"
                                         style="width: 96px; height: 96px; object-fit: cover;">
                                </div>
                                <div class="flex-grow-1">
                                    <input type="file" class="form-control @error('profile_pic') is-invalid @enderror"
                                           id="profile_pic" name="profile_pic" accept="image/jpeg,image/png,image/webp,image/jpg"
                                           onchange="previewProfilePic(event)">
                                    <small class="text-muted">Allowed: JPG, JPEG, PNG, WEBP. Max size: 2MB. Image will be cropped to a square thumbnail.</small>
                                    @error('profile_pic')
                                        <div class="invalid-feedback d-block">{{ $message }}</div>
                                    @enderror
                                    @if ($user->profile_pic)
                                        <button type="button" class="btn btn-sm btn-outline-danger mt-2"
                                                onclick="document.getElementById('delete-profile-pic-form').submit();">
                                            <i class="fi fi-rr-trash me-1"></i> Remove Profile Picture
                                        </button>
                                    @endif
                                </div>
                            </div>
                        </div>

                        <div class="col-md-6 mb-3">
                            <label for="name" class="form-label">Name <span class="text-danger">*</span></label>
                            <input type="text" class="form-control @error('name') is-invalid @enderror" id="name" name="name" value="{{ old('name', $user->name) }}" placeholder="Enter name">
                            @error('name')
                                <div class="invalid-feedback">{{ $message }}</div>
                            @enderror
                        </div>

                        <div class="col-md-6 mb-3">
                            <label for="email" class="form-label">Email <span class="text-danger">*</span></label>
                            <input type="email" class="form-control @error('email') is-invalid @enderror" id="email" name="email" value="{{ old('email', $user->email) }}" placeholder="Enter email">
                            @error('email')
                                <div class="invalid-feedback">{{ $message }}</div>
                            @enderror
                        </div>

                        <div class="col-md-6 mb-3">
                            <label for="phone" class="form-label">Phone</label>
                            <input type="text" class="form-control @error('phone') is-invalid @enderror" id="phone" name="phone" value="{{ old('phone', $user->phone ?? '') }}" placeholder="Enter phone">
                            @error('phone')
                                <div class="invalid-feedback">{{ $message }}</div>
                            @enderror
                        </div>

                        <div class="col-md-6 mb-3">
                            <label for="password" class="form-label">Password</label>
                            <input type="password" class="form-control @error('password') is-invalid @enderror" id="password" name="password" placeholder="Leave blank to keep current password">
                            @error('password')
                                <div class="invalid-feedback">{{ $message }}</div>
                            @enderror
                        </div>

                        <div class="col-md-6 mb-3">
                            <label for="password_confirmation" class="form-label">Confirm Password</label>
                            <input type="password" class="form-control" id="password_confirmation" name="password_confirmation" placeholder="Confirm password">
                        </div>
                    </div>

                    <div class="text-end mt-4">
                        <a href="{{ route('superadmin.dashboard') }}" class="btn btn-light me-2">Cancel</a>
                        <button type="submit" class="btn btn-primary px-4"><i class="fi fi-rr-disk me-1"></i> Save Changes</button>
                    </div>
                </form>

                @if ($user->profile_pic)
                    <form id="delete-profile-pic-form" action="{{ route('superadmin.profile.pic.delete') }}" method="POST" class="d-none"
                          onsubmit="return confirm('Are you sure you want to remove your profile picture?');">
                        @csrf
                        @method('DELETE')
                    </form>
                @endif
            </div>
        </div>
    </div>
</div>

<script>
    function previewProfilePic(event) {
        const file = event.target.files && event.target.files[0];
        if (!file) return;
        const reader = new FileReader();
        reader.onload = function (e) {
            document.getElementById('profile_pic_preview').src = e.target.result;
        };
        reader.readAsDataURL(file);
    }
</script>
@endsection
