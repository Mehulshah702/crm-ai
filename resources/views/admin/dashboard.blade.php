@extends('admin.layouts.admin')

@push('css')
<style>
  .pipeline-overview-card .card-title,
  .pipeline-overview-card .pipeline-stage-name,
  .pipeline-overview-card .pipeline-stage-count {
    color: #071b3a;
  }

  .pipeline-overview-card .pipeline-stage-name {
    font-weight: 600;
    letter-spacing: 0;
  }

  .pipeline-overview-card .pipeline-stage-count {
    min-width: 24px;
    text-align: right;
  }

  .pipeline-overview-card .pipeline-stage-percent {
    background: #eef2ff;
    color: #334155;
    min-width: 42px;
  }

  .pipeline-overview-card .apexcharts-datalabel-label,
  .pipeline-overview-card .apexcharts-datalabel-value {
    fill: #071b3a;
  }

  .pipeline-overview-card .apexcharts-tooltip {
    color: #071b3a;
  }

  .lead-activity-card {
    height: auto !important;
    align-self: flex-start;
  }

  .lead-activity-card .card-body {
    flex: 0 0 auto;
  }

  #AdminLeadChart {
    min-height: 330px;
  }

  .pipeline-stage-grid {
    display: grid;
    grid-template-columns: repeat(2, minmax(0, 1fr));
    gap: 8px 18px;
  }

  .pipeline-stage-item {
    display: grid !important;
    grid-template-columns: minmax(0, 1fr) 28px 44px;
    align-items: center;
    column-gap: 8px;
    min-width: 0;
  }

  .pipeline-stage-label {
    min-width: 0;
  }

  .pipeline-stage-item .pipeline-stage-name {
    display: block;
    position: relative;
    overflow: hidden;
    text-overflow: ellipsis;
    white-space: nowrap;
  }

  .pipeline-stage-label {
    position: relative;
  }

  .pipeline-stage-label:hover::after {
    content: attr(data-stage-name);
    position: absolute;
    left: 20px;
    bottom: calc(100% + 6px);
    z-index: 20;
    max-width: 240px;
    padding: 5px 8px;
    border-radius: 6px;
    background: #071b3a;
    color: #ffffff;
    font-size: 12px;
    font-weight: 600;
    line-height: 1.25;
    white-space: normal;
    box-shadow: 0 8px 22px rgba(15, 23, 42, 0.18);
    pointer-events: none;
  }

  [data-bs-theme="dark"] .pipeline-overview-card .card-title,
  [data-bs-theme="dark"] .pipeline-overview-card .pipeline-stage-name,
  [data-bs-theme="dark"] .pipeline-overview-card .pipeline-stage-count {
    color: #f8fafc;
  }

  [data-bs-theme="dark"] .pipeline-overview-card .pipeline-stage-percent {
    background: rgba(148, 163, 184, 0.18);
    color: #e2e8f0;
  }

  @media (max-width: 575.98px) {
    .pipeline-stage-grid {
      grid-template-columns: 1fr;
    }
  }

  /* Lets a flex child shrink so its text-truncate can work (no such utility in the theme) */
  .min-w-0 {
    min-width: 0;
  }

  /* Admin dashboard: long team lists scroll inside their card */
  .admin-team-table {
    max-height: 420px;
    overflow-y: auto;
  }

  .admin-team-table thead th {
    position: sticky;
    top: 0;
    z-index: 1;
  }

  .admin-activity-list {
    max-height: 300px;
    overflow-y: auto;
  }

  /* Employee dashboard: today's follow-ups */
  .emp-followup-item {
    background: var(--bs-tertiary-bg);
    text-decoration: none;
    transition: border-color 0.15s ease, box-shadow 0.15s ease;
  }

  a.emp-followup-item:hover {
    border-color: var(--bs-primary) !important;
    box-shadow: 0 2px 10px rgba(var(--bs-primary-rgb), 0.12);
  }

  .emp-followup-item.is-done {
    background: var(--bs-success-bg-subtle);
    border-color: var(--bs-success-border-subtle) !important;
  }

  .emp-followup-item.is-done .emp-followup-lead {
    text-decoration: line-through;
    color: var(--bs-secondary-color);
  }

  .emp-followup-item.is-overdue {
    background: var(--bs-danger-bg-subtle);
    border-color: var(--bs-danger-border-subtle) !important;
  }
 </style>
@endpush

@section('content')
@php
  $user = auth()->user();
  $isAdmin = method_exists($user, 'hasAnyRole') && $user->hasAnyRole(['Admin', 'Manager']);
  $priorityBadge = [
    'urgent_high' => ['bg-danger text-white', 'Urgent'],
    'very_high'   => ['bg-danger-subtle text-danger', 'Very High'],
    'high'        => ['bg-warning-subtle text-warning', 'High'],
    'medium'      => ['bg-info-subtle text-info', 'Medium'],
    'low'         => ['bg-secondary-subtle text-secondary', 'Low'],
    'very_low'    => ['bg-light text-muted', 'Very Low'],
  ];
  $statusBadgeMap = [
    'open' => ['bg-primary-subtle text-primary', 'Open'],
    'won'  => ['bg-success-subtle text-success', 'Won'],
    'lost' => ['bg-danger-subtle text-danger', 'Lost'],
  ];
@endphp

<div class="app-page-head d-flex align-items-center justify-content-between">
  <div class="clearfix">
    <nav aria-label="breadcrumb">
      <ol class="breadcrumb mb-0">
        <li class="breadcrumb-item">
          <a href="{{ route('admin.dashboard') }}">
            <i class="fi fi-rr-home"></i> Home
          </a>
        </li>
        <li class="breadcrumb-item active" aria-current="page">
          {{ $isAdmin ? 'Admin Dashboard' : 'My Dashboard' }}
        </li>
      </ol>
    </nav>
  </div>
  <div class="text-muted small">
    <i class="fi fi-rr-calendar me-1"></i> {{ now()->format('l, d M Y') }}
  </div>
</div>

{{-- ======================================================
     ADMIN DASHBOARD
     ====================================================== --}}
@if($isAdmin)

@include('admin.partials.team_notes_dashboard')

<div class="row g-3">

  {{-- Stat Cards --}}
  <div class="col-lg-3 col-sm-6">
    <div class="card h-100">
      <div class="card-header pb-0 border-0">
        <div class="avatar bg-primary-subtle text-primary rounded-circle">
          <i class="fi fi-rr-users"></i>
        </div>
      </div>
      <div class="card-body d-flex align-items-end">
        <div class="clearfix me-auto">
          <p class="mb-1 text-muted">Total Leads</p>
          <h2 class="mb-0">{{ number_format($totalLeadCount ?? 0) }}</h2>
        </div>
        <span class="badge bg-primary-subtle text-primary">+{{ number_format($adminDashboard['leads_this_month']) }} this month</span>
      </div>
    </div>
  </div>

  <div class="col-lg-3 col-sm-6">
    <div class="card h-100">
      <div class="card-header pb-0 border-0">
        <div class="avatar bg-warning-subtle text-warning rounded-circle">
          <i class="fi fi-rr-user-add"></i>
        </div>
      </div>
      <div class="card-body d-flex align-items-end">
        <div class="clearfix me-auto">
          <p class="mb-1 text-muted">New Leads <small>(last 7 days)</small></p>
          <h2 class="mb-0">{{ number_format($newLeadCount ?? 0) }}</h2>
        </div>
        <span class="badge bg-warning-subtle text-warning">{{ number_format($adminDashboard['leads_today']) }} today</span>
      </div>
    </div>
  </div>

  <div class="col-lg-3 col-sm-6">
    <div class="card h-100">
      <div class="card-header pb-0 border-0">
        <div class="avatar bg-success-subtle text-success rounded-circle">
          <i class="fi fi-rr-diagram-project"></i>
        </div>
      </div>
      <div class="card-body d-flex align-items-end">
        <div class="clearfix me-auto">
          <p class="mb-1 text-muted">Total Pipelines</p>
          <h2 class="mb-0">{{ number_format($totalPipelineCount ?? 0) }}</h2>
        </div>
        @if($adminDashboard['paused_pipelines'] > 0)
          <span class="badge bg-warning-subtle text-warning">{{ number_format($adminDashboard['paused_pipelines']) }} paused</span>
        @else
          <span class="badge bg-success-subtle text-success">All active</span>
        @endif
      </div>
    </div>
  </div>

  <div class="col-lg-3 col-sm-6">
    <div class="card h-100">
      <div class="card-header pb-0 border-0">
        <div class="avatar bg-danger-subtle text-danger rounded-circle">
          <i class="fi fi-rr-user-headset"></i>
        </div>
      </div>
      <div class="card-body d-flex align-items-end">
        <div class="clearfix me-auto">
          <p class="mb-1 text-muted">Total Contacts</p>
          <h2 class="mb-0">{{ number_format($totalContactCount ?? 0) }}</h2>
        </div>
        <span class="badge bg-danger-subtle text-danger">+{{ number_format($adminDashboard['contacts_this_month']) }} this month</span>
      </div>
    </div>
  </div>

  {{-- Lead Activity Chart --}}
  <div class="col-xxl-8 col-lg-7">
    <div class="card lead-activity-card">
      <div class="card-header pb-0 border-0 d-flex flex-wrap gap-2 align-items-center justify-content-between">
        <div>
          <h6 class="card-title mb-0">Lead Activity Overview</h6>
          <p class="text-muted small mb-0">Total leads vs completed follow-ups</p>
        </div>
        <ul class="nav nav-pills nav-pills-custom nav-fill p-1 bg-light rounded-5" role="tablist">
          <li class="nav-item">
            <button class="nav-link rounded-5 active" data-chart-range="day" id="adminTodayTab" data-bs-toggle="tab" type="button" role="tab">Day</button>
          </li>
          <li class="nav-item">
            <button class="nav-link rounded-5" data-chart-range="week" id="adminWeekTab" data-bs-toggle="tab" type="button" role="tab">Week</button>
          </li>
          <li class="nav-item">
            <button class="nav-link rounded-5" data-chart-range="month" id="adminMonthTab" data-bs-toggle="tab" type="button" role="tab">Month</button>
          </li>
          <li class="nav-item">
            <button class="nav-link rounded-5" data-chart-range="year" id="adminYearTab" data-bs-toggle="tab" type="button" role="tab">Year</button>
          </li>
        </ul>
      </div>
      <div class="card-body pb-0">
        <div class="d-flex gap-4 mb-3">
          <div>
            <span class="d-inline-block rounded-circle me-1" style="width:10px;height:10px;background:var(--bs-primary);"></span>
            <small class="text-muted">Total Leads</small>
            <h5 class="mb-0 mt-1" id="chartTotalLeads">0</h5>
          </div>
          <div>
            <span class="d-inline-block rounded-circle me-1" style="width:10px;height:10px;background:#22C55E;"></span>
            <small class="text-muted">Call Followups</small>
            <h5 class="mb-0 mt-1" id="chartCallFollowups">0</h5>
          </div>
          <div>
            <span class="d-inline-block rounded-circle me-1" style="width:10px;height:10px;background:#F59E0B;"></span>
            <small class="text-muted">WhatsApp Followups</small>
            <h5 class="mb-0 mt-1" id="chartWhatsappFollowups">0</h5>
          </div>
        </div>
        <div id="AdminLeadChart" class="mx-n3"></div>
      </div>
    </div>
  </div>

  {{-- Pipeline Status --}}
  <div class="col-xxl-4 col-lg-5">
    <div class="card h-100 pipeline-overview-card">
      <div class="card-header pb-0 border-0 d-flex align-items-center justify-content-between gap-2">
        <h6 class="card-title mb-0">Pipeline Overview</h6>
        {{-- "All pipelines" plus one entry per pipeline; with a single pipeline there is nothing to pick. --}}
        @if(count($pipelineOverview) > 2)
          <select class="form-select form-select-sm w-auto" id="pipelineOverviewSelect" aria-label="Pipeline" style="max-width:170px;">
            @foreach($pipelineOverview as $option)
              <option value="{{ $option['key'] }}">{{ $option['label'] }}</option>
            @endforeach
          </select>
        @endif
      </div>
      <div class="card-body pt-2">
        <div id="PipelineDonutChart" class="mx-auto" style="max-width:220px;"></div>
        @forelse($pipelineOverview as $option)
        <div class="mt-3 pipeline-stage-grid {{ $loop->first ? '' : 'd-none' }}" data-overview="{{ $option['key'] }}">
          @forelse($option['stages'] as $stage)
          <div class="pipeline-stage-item px-1">
            <div class="pipeline-stage-label d-flex align-items-center gap-2" data-stage-name="{{ $stage['name'] }}">
              <span class="d-inline-block rounded-1" style="width:12px;height:12px;background:{{ $stage['color'] }};"></span>
              <span class="small pipeline-stage-name">{{ $stage['name'] }}</span>
            </div>
            <span class="fw-semibold pipeline-stage-count">{{ number_format($stage['count']) }}</span>
            <span class="badge badge-sm pipeline-stage-percent">{{ $stage['percentage'] }}%</span>
          </div>
          @empty
          <div class="text-muted small px-1">No pipeline stages found.</div>
          @endforelse
        </div>
        @empty
        <div class="text-muted small px-1 mt-3">No pipelines yet.</div>
        @endforelse
      </div>
    </div>
  </div>

  @php
    $teamFollowups = $adminDashboard['team_followups'];
    $todayTotals = $adminDashboard['followups_today'];
    // Lead links open the pipeline board, so only for users who can open it.
    $canOpenLeads = auth()->user()->can('pipeline.view');
    $activityStyle = function (string $action): array {
        $action = strtolower($action);
        return match (true) {
            str_contains($action, 'call') || $action === 'incoming_missed' => ['fi fi-rr-phone-call', 'primary'],
            str_contains($action, 'whatsapp') => ['fab fa-whatsapp', 'success'],
            str_contains($action, 'email') => ['fi fi-rr-envelope', 'info'],
            str_contains($action, 'sms') => ['fi fi-rr-comment', 'info'],
            str_contains($action, 'follow') => ['fi fi-rr-calendar-check', 'success'],
            str_contains($action, 'stage') || str_contains($action, 'pipeline') => ['fi fi-rr-diagram-project', 'warning'],
            str_contains($action, 'note') => ['fi fi-rr-document', 'secondary'],
            str_contains($action, 'reminder') => ['fi fi-rr-bell', 'warning'],
            str_contains($action, 'delete') => ['fi fi-rr-trash', 'danger'],
            $action === 'created' => ['fi fi-rr-user-add', 'primary'],
            default => ['fi fi-rr-time-past', 'secondary'],
        };
    };
  @endphp

  {{-- Team Follow-up Performance --}}
  <div class="col-12">
    <div class="card overflow-hidden">
      <div class="card-header d-flex flex-wrap gap-3 align-items-center justify-content-between border-0 pb-0">
        <div>
          <h6 class="card-title mb-0">Team Follow-up Performance</h6>
          <p class="text-muted small mb-0">Today's follow-ups for each team member, by who the lead is assigned to</p>
        </div>
        <a href="{{ route('admin.followup.scheduled') }}" class="btn btn-sm btn-outline-primary waves-effect">
          <i class="fi fi-rr-calendar me-1"></i> Follow-up Calendar
        </a>
      </div>
      <div class="card-body px-1 pt-2 pb-2">
        <div class="table-responsive admin-team-table">
          <table class="table table-sm table-row-rounded align-middle mb-0">
            <thead class="table-light">
              <tr>
                <th class="minw-180px">Team Member</th>
                <th class="minw-150px">Pipelines</th>
                <th class="minw-80px text-center">Assigned</th>
                <th class="minw-80px text-center">Completed</th>
                <th class="minw-80px text-center">Pending</th>
                <th class="minw-80px text-center">Overdue</th>
                <th class="minw-120px">Progress</th>
                <th class="minw-100px text-center">Status</th>
              </tr>
            </thead>
            <tbody>
              @foreach($teamFollowups as $member)
              @php
                $pct = $member['percent'];
                $barClass = $pct >= 80 ? 'bg-success' : ($pct >= 50 ? 'bg-warning' : 'bg-danger');
                $memberStatus = match (true) {
                    $member['total'] === 0 => ['bg-secondary-subtle text-secondary', 'No follow-ups'],
                    $member['overdue'] > 0 => ['bg-danger-subtle text-danger', 'At Risk'],
                    $pct >= 80 => ['bg-success-subtle text-success', 'On Track'],
                    default => ['bg-warning-subtle text-warning', 'In Progress'],
                };
              @endphp
              <tr class="{{ $member['total'] === 0 ? 'text-muted' : '' }}">
                <td>
                  <div class="d-flex align-items-center">
                    <div class="avatar avatar-xxs rounded-circle me-2 bg-primary-subtle text-primary d-flex align-items-center justify-content-center flex-shrink-0 overflow-hidden" style="width:28px;height:28px;font-size:12px;">
                      @if($member['profile_pic'])
                        <img src="{{ asset($member['profile_pic']) }}" alt="" style="width:100%;height:100%;object-fit:cover;">
                      @else
                        {{ mb_strtoupper(mb_substr($member['name'], 0, 1)) }}
                      @endif
                    </div>
                    <span class="fw-medium">{{ $member['name'] }}</span>
                  </div>
                </td>
                <td>
                  @forelse(array_slice($member['pipelines'], 0, 2) as $pipelineName)
                    <span class="badge bg-primary-subtle text-primary">{{ $pipelineName }}</span>
                  @empty
                    <span class="small">—</span>
                  @endforelse
                  @if(count($member['pipelines']) > 2)
                    <span class="badge bg-light text-muted" title="{{ implode(', ', array_slice($member['pipelines'], 2)) }}">+{{ count($member['pipelines']) - 2 }}</span>
                  @endif
                </td>
                <td class="text-center fw-semibold">{{ $member['total'] }}</td>
                <td class="text-center"><span class="{{ $member['done'] > 0 ? 'text-success' : '' }} fw-semibold">{{ $member['done'] }}</span></td>
                <td class="text-center"><span class="{{ $member['pending'] > 0 ? 'text-warning' : '' }} fw-semibold">{{ $member['pending'] }}</span></td>
                <td class="text-center"><span class="{{ $member['overdue'] > 0 ? 'text-danger' : '' }} fw-semibold">{{ $member['overdue'] }}</span></td>
                <td>
                  @if($pct === null)
                    <span class="small">—</span>
                  @else
                  <div class="d-flex align-items-center gap-2">
                    <div class="progress flex-grow-1" style="height:6px;">
                      <div class="progress-bar {{ $barClass }}" role="progressbar" style="width:{{ $pct }}%" aria-valuenow="{{ $pct }}" aria-valuemin="0" aria-valuemax="100"></div>
                    </div>
                    <small class="text-muted" style="min-width:32px;">{{ $pct }}%</small>
                  </div>
                  @endif
                </td>
                <td class="text-center"><span class="badge badge-sm {{ $memberStatus[0] }}">{{ $memberStatus[1] }}</span></td>
              </tr>
              @endforeach
            </tbody>
          </table>
        </div>
      </div>
    </div>
  </div>

  {{-- Recent Leads --}}
  <div class="col-xxl-8 col-lg-7">
    <div class="card h-100 overflow-hidden">
      <div class="card-header d-flex flex-wrap gap-3 align-items-center justify-content-between border-0 pb-0">
        <div>
          <h6 class="card-title mb-0">Recent Leads</h6>
          <p class="text-muted small mb-0">The newest leads across all pipelines</p>
        </div>
        @if($canOpenLeads)
          <a href="{{ route('admin.pipelines.index') }}" class="btn-link small">View All</a>
        @endif
      </div>
      <div class="card-body px-1 pt-2 pb-2">
        @if($adminDashboard['recent_leads']->isEmpty())
          <div class="text-center text-muted py-4">
            <i class="fi fi-rr-users fs-3 d-block mb-2"></i>
            <small>No leads yet.</small>
          </div>
        @else
        <div class="table-responsive">
          <table class="table table-sm table-row-rounded align-middle mb-0">
            <thead class="table-light">
              <tr>
                <th class="minw-200px">Lead</th>
                <th class="minw-120px">Pipeline</th>
                <th class="minw-120px text-nowrap">Assigned To</th>
                <th class="minw-80px">Priority</th>
                <th class="minw-80px">Status</th>
                <th class="minw-100px">Added</th>
              </tr>
            </thead>
            <tbody>
              @foreach($adminDashboard['recent_leads'] as $lead)
              <tr>
                <td>
                  <div class="d-flex align-items-center">
                    <div class="avatar avatar-xxs rounded-circle me-2 bg-primary-subtle text-primary d-flex align-items-center justify-content-center flex-shrink-0" style="width:28px;height:28px;font-size:12px;">
                      {{ mb_strtoupper(mb_substr($lead['contact'] ?: $lead['title'], 0, 1)) }}
                    </div>
                    <div class="min-w-0">
                      <div class="fw-medium">@if($canOpenLeads)<a href="{{ $lead['url'] }}" class="text-reset">{{ $lead['title'] }}</a>@else{{ $lead['title'] }}@endif</div>
                      @if($lead['contact'])<small class="text-muted">{{ $lead['contact'] }}</small>@endif
                    </div>
                  </div>
                </td>
                <td>
                  @if($lead['pipeline'])<span class="badge bg-primary-subtle text-primary">{{ $lead['pipeline'] }}</span>@else — @endif
                  @if($lead['stage'])<small class="d-block text-muted mt-1">{{ $lead['stage'] }}</small>@endif
                </td>
                <td>{!! $lead['assignee'] ? e($lead['assignee']) : '<span class="text-muted small">Unassigned</span>' !!}</td>
                <td>
                  @if(isset($priorityBadge[$lead['priority']]))
                    <span class="badge {{ $priorityBadge[$lead['priority']][0] }}">{{ $priorityBadge[$lead['priority']][1] }}</span>
                  @else
                    <span class="text-muted small">—</span>
                  @endif
                </td>
                <td>
                  @if(isset($statusBadgeMap[$lead['status']]))
                    <span class="badge {{ $statusBadgeMap[$lead['status']][0] }}">{{ $statusBadgeMap[$lead['status']][1] }}</span>
                  @else
                    <span class="text-muted small">{{ $lead['status'] ?: '—' }}</span>
                  @endif
                </td>
                <td><small class="text-muted" title="{{ $lead['created_at']?->format('d M Y, h:i A') }}">{{ $lead['created_at']?->diffForHumans() }}</small></td>
              </tr>
              @endforeach
            </tbody>
          </table>
        </div>
        @endif
      </div>
    </div>
  </div>

  {{-- Today's Follow-up Summary + team activity --}}
  <div class="col-xxl-4 col-lg-5">
    <div class="card h-100">
      <div class="card-header border-0 pb-0">
        <h6 class="card-title mb-0">Today's Followup Summary</h6>
        <p class="text-muted small mb-0">Every follow-up due today across the team</p>
      </div>
      <div class="card-body pt-2 pb-2">
        <div class="row g-2 mb-3">
          <div class="col-6">
            <div class="p-3 rounded bg-primary-subtle text-center">
              <h3 class="mb-0 text-primary">{{ number_format($todayTotals['total']) }}</h3>
              <small class="text-muted">Total Due</small>
            </div>
          </div>
          <div class="col-6">
            <div class="p-3 rounded bg-success-subtle text-center">
              <h3 class="mb-0 text-success">{{ number_format($todayTotals['done']) }}</h3>
              <small class="text-muted">Completed</small>
            </div>
          </div>
          <div class="col-6">
            <div class="p-3 rounded bg-warning-subtle text-center">
              <h3 class="mb-0 text-warning">{{ number_format($todayTotals['pending']) }}</h3>
              <small class="text-muted">Pending</small>
            </div>
          </div>
          <div class="col-6">
            <div class="p-3 rounded bg-danger-subtle text-center">
              <h3 class="mb-0 text-danger">{{ number_format($todayTotals['overdue']) }}</h3>
              <small class="text-muted">Overdue</small>
            </div>
          </div>
        </div>

        <h6 class="fw-semibold mb-2 text-muted small text-uppercase">Recent Team Activity</h6>
        <div class="admin-activity-list">
          @forelse($adminDashboard['recent_activity'] as $activity)
          @php [$activityIcon, $activityColor] = $activityStyle((string) $activity['action']); @endphp
          <div class="d-flex align-items-start gap-2 py-2 border-bottom">
            <div class="avatar avatar-xxs rounded-circle bg-{{ $activityColor }}-subtle text-{{ $activityColor }} flex-shrink-0 mt-1 d-flex align-items-center justify-content-center" style="width:26px;height:26px;">
              <i class="{{ $activityIcon }} small"></i>
            </div>
            <div class="flex-grow-1 min-w-0">
              <p class="mb-0 small fw-medium">{{ $activity['user'] }}</p>
              <p class="mb-0 small text-muted text-truncate" title="{{ $activity['description'] }}">{{ $activity['description'] }}@if($activity['lead']) · <em>{{ $activity['lead'] }}</em>@endif</p>
            </div>
            <small class="text-muted text-nowrap" title="{{ $activity['at']?->format('d M Y, h:i A') }}">{{ $activity['at']?->diffForHumans(null, true, true) }}</small>
          </div>
          @empty
          <div class="text-center text-muted py-3">
            <small>No team activity yet.</small>
          </div>
          @endforelse
        </div>
      </div>
    </div>
  </div>

  {{-- ── Callyzer Call Activity Report ── --}}
  @php
    $fmtDur = function(int $s): string {
        $h   = intdiv($s, 3600);
        $m   = intdiv($s % 3600, 60);
        $sec = $s % 60;
        return ($h > 0 ? "{$h}h " : '') . ($m > 0 ? "{$m}m " : '') . "{$sec}s";
    };

    $periods = [
        'today'     => ['label' => 'Today',     'date' => now()->format('d M Y')],
        'yesterday' => ['label' => 'Yesterday',  'date' => now()->subDay()->format('d M Y')],
        'last_week' => ['label' => 'Last Week',  'date' => now()->subWeek()->startOfWeek()->format('d M') . ' to ' . now()->subWeek()->endOfWeek()->format('d M Y')],
    ];
  @endphp

  <div class="col-12">
    <div class="card border-0 bg-transparent shadow-none">
      <div class="card-header border-0 px-0 pb-2 pt-0">
        <div>
          <h6 class="card-title mb-0"><i class="fi fi-rr-phone-call me-2 text-primary"></i>Call Activity Report</h6>
          <p class="text-muted small mb-0">Callyzer call statistics — Today, Yesterday &amp; Last Week</p>
        </div>
      </div>
    </div>
  </div>

  @foreach($periods as $key => $period)
  @php $s = $callStats[$key]; @endphp
  <div class="col-xl-4 col-md-6">
    <div class="card h-100">
      <div class="card-header border-bottom-0 pb-2">
        <h6 class="card-title mb-0 fw-semibold">{{ $period['label'] }} <small class="text-muted fw-normal ms-1">{{ $period['date'] }}</small></h6>
      </div>
      <div class="card-body pt-2">
        <div class="row g-2">

          <div class="col-6">
            <div class="p-2 rounded bg-light">
              <h5 class="mb-0 fw-bold">{{ $s['total_calls'] }}</h5>
              <small class="text-muted"><i class="fi fi-rr-phone-call me-1"></i>Total Calls</small>
            </div>
          </div>
          <div class="col-6">
            <div class="p-2 rounded bg-light">
              <h5 class="mb-0 fw-bold">{{ $fmtDur($s['call_duration']) }}</h5>
              <small class="text-muted"><i class="fi fi-rr-clock me-1"></i>Call Duration</small>
            </div>
          </div>

          <div class="col-6">
            <div class="p-2 rounded bg-success-subtle">
              <h5 class="mb-0 fw-bold text-success">{{ $s['incoming'] }}</h5>
              <small class="text-success"><i class="fi fi-rr-arrow-down me-1"></i>Incoming</small>
            </div>
          </div>
          <div class="col-6">
            <div class="p-2 rounded bg-success-subtle">
              <h5 class="mb-0 fw-bold text-success">{{ $fmtDur($s['incoming_duration']) }}</h5>
              <small class="text-success"><i class="fi fi-rr-arrow-down me-1"></i>Incoming Duration</small>
            </div>
          </div>

          <div class="col-6">
            <div class="p-2 rounded bg-warning-subtle">
              <h5 class="mb-0 fw-bold text-warning">{{ $s['outgoing'] }}</h5>
              <small class="text-warning"><i class="fi fi-rr-arrow-up me-1"></i>Outgoing</small>
            </div>
          </div>
          <div class="col-6">
            <div class="p-2 rounded bg-warning-subtle">
              <h5 class="mb-0 fw-bold text-warning">{{ $fmtDur($s['outgoing_duration']) }}</h5>
              <small class="text-warning"><i class="fi fi-rr-arrow-up me-1"></i>Outgoing Duration</small>
            </div>
          </div>

          <div class="col-6">
            <div class="p-2 rounded bg-danger-subtle">
              <h5 class="mb-0 fw-bold text-danger">{{ $s['missed'] }}</h5>
              <small class="text-danger"><i class="fi fi-rr-undo me-1"></i>Missed</small>
            </div>
          </div>
          <div class="col-6">
            <div class="p-2 rounded bg-danger-subtle">
              <h5 class="mb-0 fw-bold text-danger">{{ $s['incoming_missed'] }}</h5>
              <small class="text-danger"><i class="fi fi-rr-phone-slash me-1"></i>Not Attended</small>
            </div>
          </div>

          <div class="col-6">
            <div class="p-2 rounded bg-primary-subtle">
              <h5 class="mb-0 fw-bold text-primary">{{ $s['unique_clients'] }}</h5>
              <small class="text-primary"><i class="fi fi-rr-user me-1"></i>Unique Clients</small>
            </div>
          </div>
          <div class="col-6">
            <div class="p-2 rounded bg-primary-subtle">
              <h5 class="mb-0 fw-bold text-primary">{{ $s['connected'] }}</h5>
              <small class="text-primary"><i class="fi fi-rr-link me-1"></i>Connected Calls</small>
            </div>
          </div>

        </div>
      </div>
    </div>
  </div>
  @endforeach

</div>{{-- end admin row --}}

{{-- ======================================================
     EMPLOYEE DASHBOARD
     ====================================================== --}}
@else

@include('admin.partials.team_notes_dashboard')

@php
  $emp = $employeeDashboard;
  $followupTypeStyle = [
    'call'     => ['fi fi-rr-phone-call', 'primary', 'Call'],
    'whatsapp' => ['fab fa-whatsapp', 'success', 'WhatsApp'],
  ];
  $followupStateBadge = [
    'done'    => ['bg-success-subtle text-success', 'Done'],
    'overdue' => ['bg-danger-subtle text-danger', 'Overdue'],
    'pending' => ['bg-warning-subtle text-warning', 'Pending'],
  ];
  $completedChange = $emp['completed_change'];
  // Items link to the lead on the pipeline board, so only for users who can open it.
  $canOpenLeads = auth()->user()->can('pipeline.view');
  $linkTag = $canOpenLeads ? 'a' : 'div';
@endphp

<div class="row g-3">

  {{-- Greeting --}}
  <div class="col-12">
    <div class="card border-0" style="background: linear-gradient(135deg, var(--bs-primary) 0%, #7c78e0 100%);">
      <div class="card-body py-3 px-4 d-flex align-items-center justify-content-between">
        <div>
          <h5 class="text-white mb-1">Good {{ now()->hour < 12 ? 'Morning' : (now()->hour < 17 ? 'Afternoon' : 'Evening') }}, {{ auth()->user()->name }}! 👋</h5>
          <p class="text-white-50 mb-0 small">
            @if($emp['today_remaining'] > 0)
              You have {{ $emp['today_remaining'] }} {{ Str::plural('follow-up', $emp['today_remaining']) }} left for today.
            @elseif($emp['today_total'] > 0)
              All of today's follow-ups are done. Great work!
            @else
              No follow-ups scheduled for today.
            @endif
          </p>
        </div>
        <div class="d-none d-md-flex gap-3">
          <div class="text-center text-white">
            <h3 class="mb-0">{{ now()->format('d') }}</h3>
            <small class="text-white-50">{{ now()->format('M Y') }}</small>
          </div>
        </div>
      </div>
    </div>
  </div>

  {{-- Employee Stat Cards --}}
  <div class="col-lg-3 col-sm-6">
    <div class="card h-100">
      <div class="card-header pb-0 border-0">
        <div class="avatar bg-primary-subtle text-primary rounded-circle">
          <i class="fi fi-rr-users"></i>
        </div>
      </div>
      <div class="card-body d-flex align-items-end">
        <div class="clearfix me-auto">
          <p class="mb-1 text-muted">My Leads</p>
          <h2 class="mb-0">{{ number_format($emp['open_leads']) }}</h2>
        </div>
        <span class="badge bg-primary-subtle text-primary">Open</span>
      </div>
    </div>
  </div>

  <div class="col-lg-3 col-sm-6">
    <div class="card h-100">
      <div class="card-header pb-0 border-0">
        <div class="avatar bg-warning-subtle text-warning rounded-circle">
          <i class="fi fi-rr-calendar-clock"></i>
        </div>
      </div>
      <div class="card-body d-flex align-items-end">
        <div class="clearfix me-auto">
          <p class="mb-1 text-muted">Today's Followups</p>
          <h2 class="mb-0">{{ number_format($emp['today_total']) }}</h2>
        </div>
        @if($emp['today_total'] > 0 && $emp['today_remaining'] === 0)
          <span class="badge bg-success-subtle text-success">All done</span>
        @else
          <span class="badge bg-warning-subtle text-warning">{{ number_format($emp['today_remaining']) }} pending</span>
        @endif
      </div>
    </div>
  </div>

  <div class="col-lg-3 col-sm-6">
    <div class="card h-100">
      <div class="card-header pb-0 border-0">
        <div class="avatar bg-danger-subtle text-danger rounded-circle">
          <i class="fi fi-rr-triangle-warning"></i>
        </div>
      </div>
      <div class="card-body d-flex align-items-end">
        <div class="clearfix me-auto">
          <p class="mb-1 text-muted">Overdue Followups</p>
          <h2 class="mb-0">{{ number_format($emp['overdue']) }}</h2>
        </div>
        @if($emp['overdue'] > 0)
          <span class="badge bg-danger-subtle text-danger">Action needed</span>
        @else
          <span class="badge bg-success-subtle text-success">All clear</span>
        @endif
      </div>
    </div>
  </div>

  <div class="col-lg-3 col-sm-6">
    <div class="card h-100">
      <div class="card-header pb-0 border-0">
        <div class="avatar bg-success-subtle text-success rounded-circle">
          <i class="fi fi-rr-check-circle"></i>
        </div>
      </div>
      <div class="card-body d-flex align-items-end">
        <div class="clearfix me-auto">
          <p class="mb-1 text-muted">Completed This Month</p>
          <h2 class="mb-0">{{ number_format($emp['completed_this_month']) }}</h2>
        </div>
        @if($completedChange !== null)
          <span class="badge {{ $completedChange >= 0 ? 'bg-success-subtle text-success' : 'bg-danger-subtle text-danger' }}"
            title="Compared with the same days of last month">{{ $completedChange >= 0 ? '+' : '' }}{{ $completedChange }}%</span>
        @else
          <span class="badge bg-success-subtle text-success">This month</span>
        @endif
      </div>
    </div>
  </div>

  {{-- Today's Followups List --}}
  <div class="col-xxl-7 col-lg-6">
    <div class="card h-100">
      <div class="card-header border-0 pb-0">
        <h6 class="card-title mb-0">Today's Followups</h6>
        <p class="text-muted small mb-0">{{ now()->format('l, d M Y') }}</p>
      </div>
      <div class="card-body pt-3 pb-1" data-simplebar style="max-height:420px;">
        <div class="d-grid gap-2">
          @forelse($emp['today_followups'] as $fu)
          @php
            [$typeIcon, $typeColor, $typeLabel] = $followupTypeStyle[$fu['type']] ?? ['fi fi-rr-calendar-clock', 'primary', ucfirst((string) $fu['type'])];
            [$stateClass, $stateLabel] = $followupStateBadge[$fu['state']];
          @endphp
          <{{ $linkTag }} @if($canOpenLeads) href="{{ $fu['url'] }}" @endif class="emp-followup-item is-{{ $fu['state'] }} d-flex align-items-start gap-3 p-3 rounded border text-reset">
            <div class="avatar avatar-sm rounded-circle bg-{{ $typeColor }}-subtle text-{{ $typeColor }} flex-shrink-0">
              <i class="{{ $typeIcon }}"></i>
            </div>
            <div class="flex-grow-1 min-w-0">
              <div class="d-flex align-items-start justify-content-between gap-2">
                <div class="min-w-0">
                  <p class="mb-0 fw-medium text-truncate emp-followup-lead">{{ $fu['lead_title'] }}</p>
                  <p class="mb-0 small text-muted text-truncate">{{ $fu['title'] }}</p>
                  <p class="mb-0 small text-muted text-truncate">
                    @if($fu['contact'])<i class="fi fi-rr-user me-1"></i>{{ $fu['contact'] }}@endif
                    @if($fu['pipeline'])<span class="badge badge-sm bg-primary-subtle text-primary ms-1">{{ $fu['pipeline'] }}</span>@endif
                  </p>
                </div>
                <div class="text-end flex-shrink-0">
                  <small class="text-muted d-block">{{ $fu['time'] }}</small>
                  <span class="badge badge-sm {{ $stateClass }} mt-1">{{ $stateLabel }}</span>
                  <span class="badge badge-sm bg-{{ $typeColor }}-subtle text-{{ $typeColor }} d-block mt-1">{{ $typeLabel }}</span>
                </div>
              </div>
            </div>
          </{{ $linkTag }}>
          @empty
          <div class="text-center text-muted py-5">
            <i class="fi fi-rr-calendar-check fs-2 d-block mb-2"></i>
            <p class="mb-0 fw-medium">No follow-ups for today</p>
            <small>You're all caught up.</small>
          </div>
          @endforelse
        </div>
      </div>
    </div>
  </div>

  {{-- Right panel: Week progress + Upcoming --}}
  <div class="col-xxl-5 col-lg-6 d-flex flex-column gap-3">

    {{-- Completion Progress --}}
    <div class="card">
      <div class="card-header border-0 pb-0">
        <h6 class="card-title mb-0">This Week's Progress</h6>
        <p class="text-muted small mb-0">Follow-ups scheduled each day, and how many are done</p>
      </div>
      <div class="card-body pt-2">
        <div id="EmployeeWeekChart"></div>
        <div class="row g-2 mt-2">
          <div class="col-4 text-center">
            <h5 class="mb-0 text-primary">{{ $emp['week']['total_scheduled'] }}</h5>
            <small class="text-muted">Scheduled</small>
          </div>
          <div class="col-4 text-center">
            <h5 class="mb-0 text-success">{{ $emp['week']['total_completed'] }}</h5>
            <small class="text-muted">Completed</small>
          </div>
          <div class="col-4 text-center">
            <h5 class="mb-0 text-warning">{{ $emp['week']['total_scheduled'] - $emp['week']['total_completed'] }}</h5>
            <small class="text-muted">Remaining</small>
          </div>
        </div>
      </div>
    </div>

    {{-- Upcoming Followups --}}
    <div class="card flex-grow-1">
      <div class="card-header border-0 pb-0 d-flex align-items-center justify-content-between">
        <h6 class="card-title mb-0">Upcoming Followups</h6>
        <span class="badge bg-primary-subtle text-primary">Next 7 Days</span>
      </div>
      <div class="card-body pt-2" data-simplebar style="max-height:260px;">
        @forelse($emp['upcoming_followups'] as $date => $items)
        @php $day = \Carbon\Carbon::parse($date); @endphp
        <div class="mb-3">
          <div class="d-flex align-items-center gap-2 mb-2">
            <span class="badge bg-primary text-white px-2">{{ $day->format('d M') }}</span>
            <small class="text-muted">{{ $day->isTomorrow() ? 'Tomorrow' : $day->format('l') }}</small>
          </div>
          @foreach($items as $item)
          @php [$typeIcon, $typeColor, $typeLabel] = $followupTypeStyle[$item['type']] ?? ['fi fi-rr-calendar-clock', 'primary', ucfirst((string) $item['type'])]; @endphp
          <{{ $linkTag }} @if($canOpenLeads) href="{{ $item['url'] }}" @endif class="d-flex align-items-center gap-3 py-2 border-bottom text-reset">
            <div class="avatar avatar-xxs rounded-circle bg-{{ $typeColor }}-subtle text-{{ $typeColor }} flex-shrink-0">
              <i class="{{ $typeIcon }} small"></i>
            </div>
            <div class="flex-grow-1 min-w-0">
              <p class="mb-0 small fw-medium text-truncate">{{ $item['lead_title'] }}</p>
              <p class="mb-0 small text-muted text-truncate">{{ $item['contact'] ?: $item['title'] }}</p>
            </div>
            <div class="text-end flex-shrink-0">
              <small class="text-muted">{{ $item['time'] }}</small>
              <span class="badge badge-sm bg-{{ $typeColor }}-subtle text-{{ $typeColor }} d-block mt-1">{{ $typeLabel }}</span>
            </div>
          </{{ $linkTag }}>
          @endforeach
        </div>
        @empty
        <div class="text-center text-muted py-4">
          <i class="fi fi-rr-calendar fs-3 d-block mb-2"></i>
          <small>Nothing scheduled for the next 7 days.</small>
        </div>
        @endforelse
      </div>
    </div>

  </div>

  {{-- My Recent Leads --}}
  <div class="col-12">
    <div class="card overflow-hidden">
      <div class="card-header d-flex flex-wrap gap-3 align-items-center justify-content-between border-0 pb-0">
        <div>
          <h6 class="card-title mb-0">My Recent Leads</h6>
          <p class="text-muted small mb-0">Your open leads with the latest activity</p>
        </div>
        @if($canOpenLeads)
          <a href="{{ route('admin.pipelines.index') }}" class="btn-link small">Open Pipeline</a>
        @endif
      </div>
      <div class="card-body px-1 pt-2 pb-2">
        @if($emp['recent_leads']->isEmpty())
          <div class="text-center text-muted py-4">
            <i class="fi fi-rr-users fs-3 d-block mb-2"></i>
            <small>No open leads assigned to you yet.</small>
          </div>
        @else
        <div class="table-responsive">
          <table class="table table-sm table-row-rounded align-middle mb-0">
            <thead class="table-light">
              <tr>
                <th class="minw-160px">Contact</th>
                <th class="minw-180px">Lead Title</th>
                <th class="minw-120px">Pipeline</th>
                <th class="minw-120px">Stage</th>
                <th class="minw-80px">Priority</th>
                <th class="minw-120px">Next Followup</th>
              </tr>
            </thead>
            <tbody>
              @foreach($emp['recent_leads'] as $lead)
              <tr>
                <td>
                  <div class="d-flex align-items-center">
                    <div class="avatar avatar-xxs rounded-circle me-2 bg-primary-subtle text-primary d-flex align-items-center justify-content-center" style="width:28px;height:28px;font-size:12px;">
                      {{ mb_strtoupper(mb_substr($lead['contact'] ?: $lead['title'], 0, 1)) }}
                    </div>
                    <span>{{ $lead['contact'] ?: '—' }}</span>
                  </div>
                </td>
                <td class="fw-medium">@if($canOpenLeads)<a href="{{ $lead['url'] }}" class="text-reset">{{ $lead['title'] }}</a>@else{{ $lead['title'] }}@endif</td>
                <td>@if($lead['pipeline'])<span class="badge bg-primary-subtle text-primary">{{ $lead['pipeline'] }}</span>@else — @endif</td>
                <td>{{ $lead['stage'] ?: '—' }}</td>
                <td>
                  @if(isset($priorityBadge[$lead['priority']]))
                    <span class="badge {{ $priorityBadge[$lead['priority']][0] }}">{{ $priorityBadge[$lead['priority']][1] }}</span>
                  @else
                    <span class="text-muted small">—</span>
                  @endif
                </td>
                <td>
                  @if(! $lead['next_at'])
                    <span class="text-muted small">None scheduled</span>
                  @elseif($lead['next_at']->isPast())
                    <span class="text-danger small fw-semibold"><i class="fi fi-rr-triangle-warning me-1"></i>Overdue · {{ $lead['next_at']->format('d M, h:i A') }}</span>
                  @elseif($lead['next_at']->isToday())
                    <small>Today {{ $lead['next_at']->format('h:i A') }}</small>
                  @elseif($lead['next_at']->isTomorrow())
                    <small>Tomorrow {{ $lead['next_at']->format('h:i A') }}</small>
                  @else
                    <small>{{ $lead['next_at']->format('d M, h:i A') }}</small>
                  @endif
                </td>
              </tr>
              @endforeach
            </tbody>
          </table>
        </div>
        @endif
      </div>
    </div>
  </div>

  {{-- ── Callyzer Call Activity Report (Employee) ── --}}
  @php
    $fmtDur = function(int $s): string {
        $h   = intdiv($s, 3600);
        $m   = intdiv($s % 3600, 60);
        $sec = $s % 60;
        return ($h > 0 ? "{$h}h " : '') . ($m > 0 ? "{$m}m " : '') . "{$sec}s";
    };

    $periods = [
        'today'     => ['label' => 'Today',     'date' => now()->format('d M Y')],
        'yesterday' => ['label' => 'Yesterday',  'date' => now()->subDay()->format('d M Y')],
        'last_week' => ['label' => 'Last Week',  'date' => now()->subWeek()->startOfWeek()->format('d M') . ' to ' . now()->subWeek()->endOfWeek()->format('d M Y')],
    ];
  @endphp

  <div class="col-12">
    <div class="card border-0 bg-transparent shadow-none">
      <div class="card-header border-0 px-0 pb-2 pt-0">
        <div>
          <h6 class="card-title mb-0"><i class="fi fi-rr-phone-call me-2 text-primary"></i>My Call Activity</h6>
          <p class="text-muted small mb-0">Calls from your number logged by Callyzer — Today, Yesterday &amp; Last Week</p>
        </div>
      </div>
    </div>
  </div>

  @foreach($periods as $key => $period)
  @php $s = $callStats[$key]; @endphp
  <div class="col-xl-4 col-md-6">
    <div class="card h-100">
      <div class="card-header border-bottom-0 pb-2">
        <h6 class="card-title mb-0 fw-semibold">{{ $period['label'] }} <small class="text-muted fw-normal ms-1">{{ $period['date'] }}</small></h6>
      </div>
      <div class="card-body pt-2">
        <div class="row g-2">

          <div class="col-6">
            <div class="p-2 rounded bg-light">
              <h5 class="mb-0 fw-bold">{{ $s['total_calls'] }}</h5>
              <small class="text-muted"><i class="fi fi-rr-phone-call me-1"></i>Total Calls</small>
            </div>
          </div>
          <div class="col-6">
            <div class="p-2 rounded bg-light">
              <h5 class="mb-0 fw-bold">{{ $fmtDur($s['call_duration']) }}</h5>
              <small class="text-muted"><i class="fi fi-rr-clock me-1"></i>Call Duration</small>
            </div>
          </div>

          <div class="col-6">
            <div class="p-2 rounded bg-success-subtle">
              <h5 class="mb-0 fw-bold text-success">{{ $s['incoming'] }}</h5>
              <small class="text-success"><i class="fi fi-rr-arrow-down me-1"></i>Incoming</small>
            </div>
          </div>
          <div class="col-6">
            <div class="p-2 rounded bg-success-subtle">
              <h5 class="mb-0 fw-bold text-success">{{ $fmtDur($s['incoming_duration']) }}</h5>
              <small class="text-success"><i class="fi fi-rr-arrow-down me-1"></i>Incoming Duration</small>
            </div>
          </div>

          <div class="col-6">
            <div class="p-2 rounded bg-warning-subtle">
              <h5 class="mb-0 fw-bold text-warning">{{ $s['outgoing'] }}</h5>
              <small class="text-warning"><i class="fi fi-rr-arrow-up me-1"></i>Outgoing</small>
            </div>
          </div>
          <div class="col-6">
            <div class="p-2 rounded bg-warning-subtle">
              <h5 class="mb-0 fw-bold text-warning">{{ $fmtDur($s['outgoing_duration']) }}</h5>
              <small class="text-warning"><i class="fi fi-rr-arrow-up me-1"></i>Outgoing Duration</small>
            </div>
          </div>

          <div class="col-6">
            <div class="p-2 rounded bg-danger-subtle">
              <h5 class="mb-0 fw-bold text-danger">{{ $s['missed'] }}</h5>
              <small class="text-danger"><i class="fi fi-rr-undo me-1"></i>Missed</small>
            </div>
          </div>
          <div class="col-6">
            <div class="p-2 rounded bg-danger-subtle">
              <h5 class="mb-0 fw-bold text-danger">{{ $s['incoming_missed'] }}</h5>
              <small class="text-danger"><i class="fi fi-rr-phone-slash me-1"></i>Not Attended</small>
            </div>
          </div>

          <div class="col-6">
            <div class="p-2 rounded bg-primary-subtle">
              <h5 class="mb-0 fw-bold text-primary">{{ $s['unique_clients'] }}</h5>
              <small class="text-primary"><i class="fi fi-rr-user me-1"></i>Unique Clients</small>
            </div>
          </div>
          <div class="col-6">
            <div class="p-2 rounded bg-primary-subtle">
              <h5 class="mb-0 fw-bold text-primary">{{ $s['connected'] }}</h5>
              <small class="text-primary"><i class="fi fi-rr-link me-1"></i>Connected Calls</small>
            </div>
          </div>

        </div>
      </div>
    </div>
  </div>
  @endforeach






</div>{{-- end employee row --}}
@endif

@endsection

@push('scripts')
<script>
document.addEventListener('DOMContentLoaded', function () {
  var isDark = document.documentElement.getAttribute('data-bs-theme') === 'dark';
  var textColor = isDark ? '#adb5bd' : '#6c757d';
  var gridColor = isDark ? '#2d3748' : '#f0f0f0';
  var primaryColor = '#5955D1';
  var successColor = '#22C55E';
  var warningColor = '#F59E0B';
  var dangerColor = '#EF4444';

  @if($isAdmin)
  // Admin: Lead Activity Chart
  var adminLeadChartEl = document.querySelector('#AdminLeadChart');
  if (adminLeadChartEl) {
    var leadActivityChartData = @json($leadActivityChart);
    var activeLeadActivityRange = 'day';
    var chartTotalLeadsEl = document.querySelector('#chartTotalLeads');
    var chartCallFollowupsEl = document.querySelector('#chartCallFollowups');
    var chartWhatsappFollowupsEl = document.querySelector('#chartWhatsappFollowups');
    var sumSeries = function (items) {
      return (items || []).reduce(function (total, value) {
        return total + Number(value || 0);
      }, 0);
    };
    var getLeadActivitySeries = function (range) {
      var chartData = leadActivityChartData[range] || leadActivityChartData.day || {
        labels: [],
        series: { totalLeads: [], callFollowups: [], whatsappFollowups: [] }
      };

      return {
        labels: chartData.labels || [],
        series: [
          { name: 'Total Leads', data: chartData.series.totalLeads || [] },
          { name: 'Call Followups Completed', data: chartData.series.callFollowups || [] },
          { name: 'WhatsApp Followups Completed', data: chartData.series.whatsappFollowups || [] }
        ]
      };
    };
    var updateLeadActivityTotals = function (range) {
      var chartData = leadActivityChartData[range] || leadActivityChartData.day || {};
      chartData.series = chartData.series || { totalLeads: [], callFollowups: [], whatsappFollowups: [] };

      if (chartTotalLeadsEl) chartTotalLeadsEl.textContent = sumSeries(chartData.series.totalLeads).toLocaleString();
      if (chartCallFollowupsEl) chartCallFollowupsEl.textContent = sumSeries(chartData.series.callFollowups).toLocaleString();
      if (chartWhatsappFollowupsEl) chartWhatsappFollowupsEl.textContent = sumSeries(chartData.series.whatsappFollowups).toLocaleString();
    };
    var initialLeadActivity = getLeadActivitySeries(activeLeadActivityRange);
    var adminLeadChart = new ApexCharts(adminLeadChartEl, {
      series: initialLeadActivity.series,
      chart: { type: 'area', height: 330, toolbar: { show: false }, sparkline: { enabled: false } },
      dataLabels: { enabled: false },
      stroke: { curve: 'smooth', width: 2 },
      fill: { type: 'gradient', gradient: { opacityFrom: 0.4, opacityTo: 0.05 } },
      colors: [primaryColor, successColor, warningColor],
      xaxis: { categories: initialLeadActivity.labels, labels: { style: { colors: textColor, fontSize: '11px' } }, axisBorder: { show: false }, axisTicks: { show: false } },
      yaxis: { labels: { style: { colors: textColor } } },
      grid: { borderColor: gridColor, strokeDashArray: 4 },
      legend: { show: false },
      tooltip: { theme: isDark ? 'dark' : 'light' }
    });
    adminLeadChart.render();
    updateLeadActivityTotals(activeLeadActivityRange);

    document.querySelectorAll('[data-chart-range]').forEach(function (button) {
      button.addEventListener('click', function () {
        activeLeadActivityRange = button.getAttribute('data-chart-range') || 'day';
        var nextLeadActivity = getLeadActivitySeries(activeLeadActivityRange);

        document.querySelectorAll('[data-chart-range]').forEach(function (rangeButton) {
          rangeButton.classList.toggle('active', rangeButton === button);
        });
        adminLeadChart.updateOptions({
          xaxis: { categories: nextLeadActivity.labels }
        });
        adminLeadChart.updateSeries(nextLeadActivity.series);
        updateLeadActivityTotals(activeLeadActivityRange);
      });
    });
  }

  // Admin: Pipeline Donut Chart
  var pipelineDonutEl = document.querySelector('#PipelineDonutChart');
  if (pipelineDonutEl) {
    var pipelineOverview = @json($pipelineOverview);
    var pipelineStages = (pipelineOverview[0] || {}).stages || [];
    var pipelineDonut = new ApexCharts(pipelineDonutEl, {
      series: pipelineStages.map(function (stage) { return Number(stage.count || 0); }),
      chart: { type: 'donut', height: 200 },
      labels: pipelineStages.map(function (stage) { return stage.name; }),
      colors: pipelineStages.map(function (stage) { return stage.color; }),
      noData: { text: 'No leads yet', style: { color: textColor } },
      legend: { show: false },
      dataLabels: { enabled: false },
      plotOptions: {
        pie: {
          donut: {
            size: '65%',
            labels: {
              show: true,
              name: { color: isDark ? '#f8fafc' : '#334155', fontSize: '12px', fontWeight: 600 },
              value: { color: isDark ? '#ffffff' : '#071b3a', fontSize: '22px', fontWeight: 700 },
              total: {
                show: true,
                label: 'Total Leads',
                color: isDark ? '#cbd5e1' : '#475569',
                fontSize: '12px',
                formatter: function(w) { return w.globals.seriesTotals.reduce((a,b) => a+b, 0); }
              }
            }
          }
        }
      },
      tooltip: {
        theme: isDark ? 'dark' : 'light',
        style: { fontSize: '12px' },
        y: { formatter: function(value) { return Number(value || 0).toLocaleString() + ' leads'; } }
      }
    });
    pipelineDonut.render();

    // Switch the donut and its legend between "All pipelines" and one pipeline.
    var pipelineOverviewSelect = document.querySelector('#pipelineOverviewSelect');
    if (pipelineOverviewSelect) {
      pipelineOverviewSelect.addEventListener('change', function () {
        var key = pipelineOverviewSelect.value;
        var option = pipelineOverview.find(function (item) { return item.key === key; }) || { stages: [] };
        pipelineDonut.updateOptions({
          series: option.stages.map(function (stage) { return Number(stage.count || 0); }),
          labels: option.stages.map(function (stage) { return stage.name; }),
          colors: option.stages.map(function (stage) { return stage.color; })
        });
        document.querySelectorAll('[data-overview]').forEach(function (legend) {
          legend.classList.toggle('d-none', legend.getAttribute('data-overview') !== key);
        });
      });
    }
  }

  @else
  // Employee: Week Progress Chart
  var weekChartEl = document.querySelector('#EmployeeWeekChart');
  if (weekChartEl) {
    var weekData = @json($employeeDashboard['week']);
    // Whole-number ticks: with only a few follow-ups a day Apex would
    // otherwise draw 0.5 steps that round to repeated labels.
    var weekMax = Math.max.apply(null, weekData.scheduled.concat([1]));
    var weekChart = new ApexCharts(weekChartEl, {
      series: [
        { name: 'Completed', data: weekData.completed },
        { name: 'Scheduled', data: weekData.scheduled }
      ],
      chart: { type: 'bar', height: 150, toolbar: { show: false }, stacked: false },
      plotOptions: { bar: { borderRadius: 4, columnWidth: '55%' } },
      dataLabels: { enabled: false },
      colors: [successColor, primaryColor + '40'],
      xaxis: { categories: weekData.labels, labels: { style: { colors: textColor, fontSize: '11px' } }, axisBorder: { show: false }, axisTicks: { show: false } },
      yaxis: { min: 0, max: weekMax < 4 ? weekMax : undefined, tickAmount: Math.min(weekMax, 4), labels: { style: { colors: textColor }, formatter: v => Math.round(v) } },
      grid: { borderColor: gridColor, strokeDashArray: 4 },
      legend: { show: false },
      tooltip: { theme: isDark ? 'dark' : 'light' }
    });
    weekChart.render();
  }
  @endif
});
</script>
@endpush
