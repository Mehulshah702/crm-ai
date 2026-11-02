@extends('admin.layouts.admin')

@section('content')
    <div class="app-page-head d-flex flex-wrap gap-3 align-items-center justify-content-between">
        <nav aria-label="breadcrumb">
            <ol class="breadcrumb mb-0">
                <li class="breadcrumb-item"><a href="{{ route('admin.dashboard') }}"><i class="fi fi-rr-home"></i> Home</a></li>
                <li class="breadcrumb-item active" aria-current="page">Website Integrations</li>
            </ol>
        </nav>
        @can('website_integration.create')
            <a href="{{ route('admin.website-integrations.create') }}" class="btn btn-primary">
                <i class="fi fi-rr-plus me-1"></i> Add Website
            </a>
        @endcan
    </div>

    @include('admin.website_integration.partials.flash')

    <div class="card">
        <div class="card-header">
            <h6 class="card-title mb-0">Connected Websites</h6>
        </div>
        <div class="card-body p-0 pb-2">
            <table class="table align-middle mb-0">
                <thead class="table-light">
                    <tr>
                        <th class="ps-3">Website</th>
                        <th>Pipeline</th>
                        <th>Status</th>
                        <th>Last Event</th>
                        <th class="text-end pe-3">Action</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($websites as $site)
                        <tr>
                            <td class="ps-3 fw-semibold">
                                <a href="{{ route('admin.website-integrations.show', $site->id) }}">{{ $site->name }}</a>
                            </td>
                            <td>{{ $site->pipeline->name ?? '—' }}</td>
                            <td>
                                @if (!$site->is_active)
                                    <span class="badge bg-secondary">Disabled</span>
                                @elseif ($site->hasEverReceived())
                                    <span class="badge bg-success">Connected</span>
                                @else
                                    <span class="badge bg-warning text-dark">Waiting</span>
                                @endif
                            </td>
                            <td class="small text-muted">
                                {{ $site->last_event_at ? $site->last_event_at->diffForHumans() : 'never' }}
                            </td>
                            <td class="text-end pe-3">
                                <a href="{{ route('admin.website-integrations.show', $site->id) }}" class="btn btn-sm btn-outline-primary">
                                    <i class="fi fi-rr-settings-sliders"></i> Setup
                                </a>
                                @can('website_integration.delete')
                                    <form action="{{ route('admin.website-integrations.destroy', $site->id) }}" method="POST"
                                          class="d-inline" onsubmit="return confirm('Remove {{ $site->name }}? Its webhook URL will stop working immediately.');">
                                        @csrf @method('DELETE')
                                        <button class="btn btn-sm btn-outline-danger"><i class="fi fi-rr-trash"></i></button>
                                    </form>
                                @endcan
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="5" class="text-center text-muted py-5">
                                <i class="fi fi-rr-shopping-cart" style="font-size:2rem;"></i>
                                <p class="mt-2 mb-0">No websites connected yet.</p>
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
@endsection
