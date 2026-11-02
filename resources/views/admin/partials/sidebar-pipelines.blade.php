                                @can('pipeline.create')
                                    <li class="menu-heading d-flex align-items-center justify-content-between">
                                        <span class="menu-label">Pipeline</span>
                                        <a href="javascript:void(0);" id="addPipelineBtn" class="text-primary">
                                            <i class="fi fi-rr-plus"></i>
                                        </a>
                                    </li>
                                    <li class="menu-item d-none" id="addPipelineForm">
                                        <div class="px-3 pb-2">
                                            <div class="mb-2 pipeline-responsibles-wrap">
                                                <label class="form-label text-2xs text-muted mb-1 d-flex align-items-center gap-1" for="pipelineResponsibles">
                                                    <i class="fi fi-rr-user text-primary"></i>
                                                    <span>Responsible</span>
                                                </label>
                                                <select id="pipelineResponsibles" class="pipeline-responsibles-select" data-placeholder="Search & select user...">
                                                    <option value=""></option>
                                                    @isset($sidebarAssignableUsers)
                                                        @foreach ($sidebarAssignableUsers as $u)
                                                            <option value="{{ $u->id }}"
                                                                data-name="{{ $u->name }}"
                                                                data-email="{{ $u->email }}">{{ $u->name }}</option>
                                                        @endforeach
                                                    @endisset
                                                </select>
                                                <div id="pipelineResponsiblesError" class="invalid-feedback d-block"></div>
                                            </div>

                                            <input type="text"
                                                class="form-control border-0 border-bottom rounded-0 p-0 mb-2"
                                                id="pipelineName" placeholder="Pipeline Name"
                                                style="border-bottom: 2px solid var(--bs-primary) !important; background: transparent;">
                                            <div id="pipelineNameError" class="invalid-feedback d-block mb-2"></div>

                                            @if (empty($sidebarMasterPipelineExists))
                                                <div class="form-check form-switch custom-switch-primary mb-2">
                                                    <input class="form-check-input" type="checkbox" id="pipelineIsMaster">
                                                    <label class="form-check-label text-2xs" for="pipelineIsMaster">
                                                        Make this the Master Pipeline
                                                    </label>
                                                </div>
                                                <div id="pipelineIsMasterError" class="invalid-feedback d-block mb-2"></div>
                                            @endif

                                            <div class="d-flex align-items-center justify-content-end gap-2">
                                                <a href="javascript:void(0);" class="text-success fs-5"
                                                    id="createPipelineBtn">
                                                    <i class="fi fi-rr-check"></i>
                                                </a>
                                                <a href="javascript:void(0);" class="text-danger fs-5"
                                                    id="cancelPipelineBtn">
                                                    <i class="fi fi-rr-cross-small"></i>
                                                </a>
                                            </div>
                                        </div>
                                    </li>
                                @else
                                    <li class="menu-heading">
                                        <span class="menu-label">Pipeline</span>
                                    </li>
                                @endcan
                                @isset($pipelines)
                                    @php
                                        $masterPipelines = $pipelines->where('is_master', true);
                                        $nonMasterPipelines = $pipelines->where('is_master', false);
                                        // A pipeline counts as a "Sub Pipeline" once any of its stages
                                        // was defined on its own (master_stage_id null) rather than
                                        // copied from the master pipeline's stage set.
                                        $subPipelines = $nonMasterPipelines->filter(function ($p) {
                                            return $p->stages->contains(function ($s) {
                                                return is_null($s->master_stage_id);
                                            });
                                        });
                                        $subPipelineIds = $subPipelines->pluck('id');
                                        $employeePipelines = $nonMasterPipelines->reject(function ($p) use ($subPipelineIds) {
                                            return $subPipelineIds->contains($p->id);
                                        });
                                    @endphp
                                    @foreach ($masterPipelines as $p)
                                        <li class="menu-item">
                                            @php
                                                $isActive = false;
                                                if(request()->routeIs('admin.pipelines.index')) {
                                                    $activePipelineId = request('pipeline_id') ?? ($pipelines->first()->id ?? null);
                                                    if($activePipelineId == $p->id) {
                                                        $isActive = true;
                                                    }
                                                }
                                            @endphp
                                            <a class="menu-link {{ $isActive ? 'active' : '' }}"
                                                href="{{ route('admin.pipelines.index', ['pipeline_id' => $p->id]) }}">
                                                <i class="fi fi-rr-list"></i>
                                                <span class="menu-label">{{ $p->name }}</span>
                                            </a>
                                        </li>
                                    @endforeach
                                    @if(!empty($sidebarMasterPipelineExists))
                                        @if($employeePipelines->isNotEmpty())
                                            <li class="menu-heading mt-1">
                                                <span class="menu-label">Employee Pipeline</span>
                                            </li>
                                            @foreach($employeePipelines as $ep)
                                                <li class="menu-item">
                                                    @php
                                                        $isEpActive = false;
                                                        if(request()->routeIs('admin.pipelines.index')) {
                                                            $activePipelineId = request('pipeline_id') ?? ($pipelines->first()->id ?? null);
                                                            if($activePipelineId == $ep->id) {
                                                                $isEpActive = true;
                                                            }
                                                        }
                                                    @endphp
                                                    <a class="menu-link {{ $isEpActive ? 'active' : '' }}"
                                                        href="{{ route('admin.pipelines.index', ['pipeline_id' => $ep->id]) }}">
                                                        <i class="fi fi-rr-list"></i>
                                                        <span class="menu-label">{{ $ep->name }}</span>
                                                        @if ($ep->is_paused)
                                                            <i class="fi fi-rr-umbrella-beach vacation-dot"
                                                                title="Vacation mode — follow-ups frozen"></i>
                                                        @endif
                                                    </a>
                                                </li>
                                            @endforeach
                                        @endif
                                        <li class="menu-heading mt-1 d-flex align-items-center justify-content-between">
                                            <span class="menu-label">Sub Pipeline</span>
                                            @can('pipeline.create')
                                                <a href="javascript:void(0);" id="addSubPipelineSidebarBtn" class="text-primary">
                                                    <i class="fi fi-rr-plus"></i>
                                                </a>
                                            @endcan
                                        </li>
                                        @foreach($subPipelines as $sp)
                                            <li class="menu-item">
                                                @php
                                                    $isSpActive = false;
                                                    if(request()->routeIs('admin.pipelines.index')) {
                                                        $activePipelineId = request('pipeline_id') ?? ($pipelines->first()->id ?? null);
                                                        if($activePipelineId == $sp->id) {
                                                            $isSpActive = true;
                                                        }
                                                    }
                                                @endphp
                                                <a class="menu-link {{ $isSpActive ? 'active' : '' }}"
                                                    href="{{ route('admin.pipelines.index', ['pipeline_id' => $sp->id]) }}">
                                                    <i class="fi fi-rr-list"></i>
                                                    <span class="menu-label">{{ $sp->name }}</span>
                                                    @if ($sp->is_paused)
                                                        <i class="fi fi-rr-umbrella-beach vacation-dot"
                                                            title="Vacation mode — follow-ups frozen"></i>
                                                    @endif
                                                </a>
                                            </li>
                                        @endforeach
                                    @endif
                                    @if($masterPipelines->isEmpty() && $nonMasterPipelines->isEmpty())
                                        @foreach ($pipelines as $p)
                                            <li class="menu-item">
                                                @php
                                                    $isActive = false;
                                                    if(request()->routeIs('admin.pipelines.index')) {
                                                        $activePipelineId = request('pipeline_id') ?? ($pipelines->first()->id ?? null);
                                                        if($activePipelineId == $p->id) {
                                                            $isActive = true;
                                                        }
                                                    }
                                                @endphp
                                                <a class="menu-link {{ $isActive ? 'active' : '' }}"
                                                    href="{{ route('admin.pipelines.index', ['pipeline_id' => $p->id]) }}">
                                                    <i class="fi fi-rr-list"></i>
                                                    <span class="menu-label">{{ $p->name }}</span>
                                                </a>
                                            </li>
                                        @endforeach
                                    @endif
                                @else
                                    <li class="menu-item">
                                        <a class="menu-link {{ request()->routeIs('admin.pipelines.*') ? 'active' : '' }}" href="{{ route('admin.pipelines.index') }}">
                                            <i class="fi fi-rr-list"></i>
                                            <span class="menu-label">Pipeline</span>
                                        </a>
                                    </li>
                                @endisset
