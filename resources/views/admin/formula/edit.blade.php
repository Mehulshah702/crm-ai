@extends('admin.layouts.admin')

@section('title', 'Create Formula Rule')

@push('css')
<style>
/* =============================================
   BUILDER LAYOUT
============================================= */
.formula-builder-page {
    display: flex;
    flex-direction: column;
    height: calc(100vh - 70px);
    overflow: hidden;
}
.builder-toolbar {
    display: flex;
    align-items: center;
    justify-content: space-between;
    padding: 10px 20px;
    border-bottom: 1px solid var(--bs-border-color);
    background: var(--bs-body-bg);
    flex-shrink: 0;
    gap: 10px;
    flex-wrap: wrap;
    z-index: 20;
}
.canvas-wrap {
    flex: 1;
    overflow: auto;
    position: relative;
    background:
        radial-gradient(circle, rgba(var(--bs-primary-rgb),0.06) 1px, transparent 1px),
        var(--bs-body-bg);
    background-size: 26px 26px;
}
.formula-canvas {
    position: relative;
    min-width: 1200px;
    min-height: 1300px;
    padding: 60px 40px;
    transform-origin: top left;
}

/* =============================================
   NODES
============================================= */
.fnode {
    position: absolute;
    z-index: 10;
    display: flex;
    flex-direction: column;
    align-items: center;
}
.fnode-box {
    background: var(--bs-secondary-bg);
    border: 2px solid var(--bs-border-color);
    border-radius: 14px;
    padding: 14px 16px;
    width: 230px;
    box-shadow: 0 2px 12px rgba(0,0,0,0.06);
    transition: box-shadow .2s;
}
.fnode-box:hover { box-shadow: 0 6px 22px rgba(var(--bs-primary-rgb),0.12); }
.fnode-header { display:flex; align-items:center; gap:8px; margin-bottom:10px; }
.fnode-icon {
    width:32px; height:32px; border-radius:8px;
    display:flex; align-items:center; justify-content:center;
    font-size:1rem; flex-shrink:0;
}
.fnode-type-label { font-size:.72rem; font-weight:700; text-transform:uppercase; letter-spacing:.04em; }
.fnode-title { font-size:.84rem; font-weight:600; color:var(--bs-heading-color); }
.fnode-body label { font-size:.71rem; font-weight:600; color:var(--bs-secondary-color); margin-bottom:3px; display:block; }
.fnode-body .form-select,
.fnode-body .form-control { font-size:.78rem; padding:5px 8px; border-radius:8px; }
.fnode-connector { width:2px; height:26px; background:rgba(var(--bs-primary-rgb),0.2); }
.fnode-plus {
    width:28px; height:28px; border-radius:50%;
    border:2px dashed var(--bs-border-color);
    background:var(--bs-body-bg);
    display:flex; align-items:center; justify-content:center;
    color:var(--bs-secondary-color); font-size:.85rem; cursor:default;
}

/* ── Action node — wide vertical list ── */
.fnode-box.action-wide { width: 310px; }
.action-section-title {
    font-size:.65rem; font-weight:700; text-transform:uppercase;
    letter-spacing:.06em; color:var(--bs-secondary-color);
    border-bottom:1px solid var(--bs-border-color);
    padding-bottom:5px; margin-bottom:8px;
}
.action-row {
    display:flex; flex-direction:column;
    border:1px solid var(--bs-border-color);
    border-radius:9px; margin-bottom:6px;
    overflow:hidden; transition: border-color .15s;
}
.action-row.active-row { border-color:rgba(var(--bs-primary-rgb),.45); background:rgba(var(--bs-primary-rgb),.03); }
.action-row-header {
    display:flex; align-items:center; justify-content:space-between;
    padding:6px 10px; cursor:pointer; gap:8px;
}
.action-row-label {
    display:flex; align-items:center; gap:7px;
    font-size:.75rem; font-weight:600; color:var(--bs-body-color);
    flex:1;
}
.action-row-label i { font-size:.8rem; color:var(--bs-primary); width:16px; text-align:center; }
.action-row-body {
    padding:0 10px 8px;
    display:none;
}
.action-row.active-row .action-row-body { display:block; }
.action-row-body .form-select,
.action-row-body .form-control { font-size:.75rem; padding:4px 7px; border-radius:7px; }
.action-row-body label { font-size:.68rem; font-weight:600; color:var(--bs-secondary-color); margin-bottom:2px; display:block; }
.action-toggle {
    width:32px; height:18px; border-radius:9px; position:relative;
    background:#dee2e6; border:none; cursor:pointer; flex-shrink:0;
    transition:background .2s;
}
.action-toggle.on { background:var(--bs-primary); }
.action-toggle::after {
    content:''; position:absolute; top:2px; left:2px;
    width:14px; height:14px; border-radius:50%; background:#fff;
    transition:transform .2s; box-shadow:0 1px 3px rgba(0,0,0,.2);
}
.action-toggle.on::after { transform:translateX(14px); }
.priority-dir { display:flex; gap:5px; margin-top:4px; }
.priority-dir button {
    flex:1; font-size:.7rem; padding:3px 0; border-radius:6px;
    border:1px solid var(--bs-border-color);
    background:var(--bs-body-bg); color:var(--bs-body-color);
    cursor:pointer; transition:all .15s;
}
.priority-dir button.sel { background:var(--bs-primary); color:#fff; border-color:var(--bs-primary); }

/* colours per type */
.fn-trigger  .fnode-box  { border-color:rgba(245,166,35,.5); }
.fn-trigger  .fnode-icon { background:rgba(245,166,35,.15); color:#b36a00; }
.fn-trigger  .fnode-type-label { color:#b36a00; }

.fn-condition .fnode-box  { border-color:rgba(40,167,69,.5); }
.fn-condition .fnode-icon { background:rgba(40,167,69,.13); color:#1a7a30; }
.fn-condition .fnode-type-label { color:#1a7a30; }

.fn-action .fnode-box  { border-color:rgba(var(--bs-primary-rgb),.5); }
.fn-action .fnode-icon { background:rgba(var(--bs-primary-rgb),.13); color:var(--bs-primary); }
.fn-action .fnode-type-label { color:var(--bs-primary); }

.fn-false .fnode-box  { border-color:rgba(108,117,125,.45); }
.fn-false .fnode-icon { background:rgba(108,117,125,.12); color:#6c757d; }
.fn-false .fnode-type-label { color:#6c757d; }

.branch-badge {
    display:inline-block; padding:1px 7px; border-radius:10px;
    font-size:.64rem; font-weight:700; letter-spacing:.03em;
}
.bb-true  { background:rgba(40,167,69,.12); color:#1a7a30; }
.bb-false { background:rgba(220,53,69,.1); color:#a8000e; }

/* =============================================
   SVG ARROWS
============================================= */
#fsv {
    position:absolute; top:0; left:0;
    width:100%; height:100%;
    pointer-events:none; overflow:visible; z-index:1;
}
.fc { fill:none; stroke-width:2; marker-end:url(#arr); stroke-dasharray:none; }
.fc-main  { stroke:rgba(var(--bs-primary-rgb),.5); }
.fc-true  { stroke:rgba(40,167,69,.55); marker-end:url(#arr-t); }
.fc-false { stroke:rgba(108,117,125,.45); stroke-dasharray:5 3; marker-end:url(#arr-f); }

/* toolbar inputs */
.rule-name-input {
    border:1px solid var(--bs-border-color); border-radius:8px;
    padding:6px 12px; font-size:.85rem;
    background:var(--bs-body-bg); color:var(--bs-body-color);
    min-width:200px;
}
.rule-name-input:focus { outline:none; border-color:var(--bs-primary); box-shadow:0 0 0 3px rgba(var(--bs-primary-rgb),.12); }

.zoom-controls { display:flex; align-items:center; gap:5px; }
.zbtn {
    width:28px; height:28px; border-radius:6px; cursor:pointer;
    border:1px solid var(--bs-border-color); background:var(--bs-body-bg);
    color:var(--bs-body-color); display:flex; align-items:center; justify-content:center;
    font-size:.8rem; transition:all .15s;
}
.zbtn:hover { border-color:var(--bs-primary); color:var(--bs-primary); }
.zlbl { font-size:.75rem; color:var(--bs-secondary-color); min-width:36px; text-align:center; }

.builder-footer {
    border-top:1px solid var(--bs-border-color);
    background:var(--bs-secondary-bg);
    padding:10px 24px; flex-shrink:0;
    font-size:.8rem; color:var(--bs-secondary-color);
    display:flex; align-items:center; gap:12px; flex-wrap:wrap;
}
</style>
@endpush

@section('content')
<form method="POST" action="{{ route('admin.formula-rules.update', $formulaRule) }}" id="ruleForm">
@csrf
@method('PUT')

<div class="formula-builder-page">

    {{-- TOOLBAR --}}
    <div class="builder-toolbar">
        <div class="d-flex align-items-center gap-3 flex-wrap">
            <a href="{{ route('admin.formula-rules.index') }}" class="btn btn-white btn-sm btn-shadow waves-effect">
                <i class="fi fi-rr-arrow-left me-1"></i> Back
            </a>
            <input type="text" name="name" id="ruleName" class="rule-name-input"
                   placeholder="Rule name…" value="{{ old('name', $formulaRule->name) }}" required>
            <select name="status" class="form-select form-select-sm" style="width:auto;border-radius:8px;font-size:.8rem;">
                <option value="active" {{ $formulaRule->status === 'active' ? 'selected' : '' }}>Active</option>
                <option value="draft" {{ $formulaRule->status === 'draft' ? 'selected' : '' }}>Draft</option>
            </select>
        </div>
        <div class="d-flex align-items-center gap-3 flex-wrap">
            <div class="zoom-controls">
                <button type="button" class="zbtn" id="zOut"><i class="fi fi-rr-minus-small"></i></button>
                <span class="zlbl" id="zLbl">100%</span>
                <button type="button" class="zbtn" id="zIn"><i class="fi fi-rr-plus-small"></i></button>
            </div>
            <button type="submit" class="btn btn-primary btn-sm waves-effect waves-light">
                <i class="fi fi-rr-disk me-1"></i> Update Rule
            </button>
        </div>
    </div>

    {{-- CANVAS --}}
    <div class="canvas-wrap" id="canvasWrap">
        <div class="formula-canvas" id="fCanvas">

            <svg id="fsv" xmlns="http://www.w3.org/2000/svg">
                <defs>
                    <marker id="arr" markerWidth="8" markerHeight="6" refX="7" refY="3" orient="auto">
                        <polygon points="0 0,8 3,0 6" fill="rgba(89,85,209,.5)"/>
                    </marker>
                    <marker id="arr-t" markerWidth="8" markerHeight="6" refX="7" refY="3" orient="auto">
                        <polygon points="0 0,8 3,0 6" fill="rgba(40,167,69,.6)"/>
                    </marker>
                    <marker id="arr-f" markerWidth="8" markerHeight="6" refX="7" refY="3" orient="auto">
                        <polygon points="0 0,8 3,0 6" fill="rgba(108,117,125,.5)"/>
                    </marker>
                </defs>
            </svg>

            {{-- NODE 1: TRIGGER --}}
            <div class="fnode fn-trigger" id="n-trigger" style="left:30px;top:450px;">
                <div class="fnode-box">
                    <div class="fnode-header">
                        <div class="fnode-icon"><i class="fi fi-rr-bolt"></i></div>
                        <div>
                            <div class="fnode-type-label">Trigger</div>
                            <div class="fnode-title">On Pipeline Stage</div>
                        </div>
                    </div>
                    <div class="fnode-body">
                        @php
                            $triggerSelectedId = old('trigger_pipeline_id', $formulaRule->trigger_pipeline_id);
                            $triggerSelectedPipeline = $pipelines->firstWhere('id', (int) $triggerSelectedId);
                        @endphp
                        <div class="mb-2">
                            <label>Pipeline</label>
                            <select name="trigger_pipeline_id" id="tp" class="form-select form-select-sm"
                                    onchange="fetchStages(this.value,'ts')" required>
                                <option value="">— Select Pipeline —</option>
                                @foreach($pipelines as $p)
                                    <option value="{{ $p->id }}" {{ $triggerSelectedId == $p->id ? 'selected' : '' }}>{{ $p->name }}{{ $p->is_master ? ' (Master)' : '' }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div>
                            <label>Stage</label>
                            <select name="trigger_stage_id" id="ts" class="form-select form-select-sm" required>
                                <option value="">— Select Stage —</option>
                                @if($triggerSelectedPipeline)
                                    @foreach($triggerSelectedPipeline->stages as $s)
                                        <option value="{{ $s->id }}" {{ $formulaRule->trigger_stage_id == $s->id ? 'selected' : '' }}>{{ $s->name }}</option>
                                    @endforeach
                                @endif
                            </select>
                        </div>
                    </div>
                </div>
                <div class="fnode-connector"></div>
                <div class="fnode-plus"><i class="fi fi-rr-arrow-down" style="font-size:.7rem;"></i></div>
            </div>

            {{-- NODE 2: CONDITION --}}
            <div class="fnode fn-condition" id="n-cond" style="left:330px;top:430px;">
                <div class="fnode-box">
                    <div class="fnode-header">
                        <div class="fnode-icon"><i class="fi fi-rr-equals"></i></div>
                        <div>
                            <div class="fnode-type-label">Condition</div>
                            <div class="fnode-title">If Report Appears</div>
                        </div>
                    </div>
                    <div class="fnode-body">
                        <div class="mb-2">
                            <label>Report / Followup Type</label>
                            <select name="condition_followup_type" id="cft" class="form-select form-select-sm" required>
                                <option value="">— Select Type —</option>
                                @foreach($followupTypes as $ft)
                                    <option value="{{ $ft->name }}" {{ $formulaRule->condition_followup_type === $ft->name ? 'selected' : '' }}>{{ $ft->name }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div>
                            <label>Appears <strong id="cntDisp">{{ $formulaRule->condition_count }}</strong> time(s) on same lead</label>
                            <input type="range" name="condition_count" id="cntRange"
                                   class="form-range" min="1" max="20" value="{{ $formulaRule->condition_count }}"
                                   oninput="document.getElementById('cntDisp').textContent=this.value">
                            <div class="d-flex justify-content-between" style="font-size:.65rem;color:var(--bs-secondary-color);">
                                <span>1</span><span>10</span><span>20</span>
                            </div>
                        </div>
                        <div class="mt-2 d-flex gap-2">
                            <span class="branch-badge bb-true">true →</span>
                            <span class="branch-badge bb-false">false ↓</span>
                        </div>
                    </div>
                </div>
            </div>

            {{-- NODE 3: ACTION TRUE --}}
            <div class="fnode fn-action" id="n-atrue" style="left:630px;top:20px;">
                <div class="fnode-box action-wide">
                    <div class="fnode-header">
                        <div class="fnode-icon"><i class="fi fi-rr-recycle"></i></div>
                        <div>
                            <div class="fnode-type-label">Action <span class="branch-badge bb-true ms-1">true</span></div>
                            <div class="fnode-title">When Condition Met — Do</div>
                        </div>
                    </div>
                    <div class="fnode-body">
                        <div class="action-section-title">Select Actions to Perform</div>

                        {{-- 1. Move Lead To --}}
                        <div class="action-row {{ $formulaRule->action_true_pipeline_id ? 'active-row' : '' }}" id="ar-move">
                            <div class="action-row-header" onclick="toggleActionRow('ar-move')">
                                <div class="action-row-label">
                                    <i class="fi fi-rr-recycle"></i> Move Lead To Pipeline
                                </div>
                                <button type="button" class="action-toggle {{ $formulaRule->action_true_pipeline_id ? 'on' : '' }}" id="tog-move"></button>
                            </div>
                            <div class="action-row-body">
                                <div class="mb-2">
                                    <label>Target Pipeline</label>
                                    @php
                                        $actionTrueSelectedId = old('action_true_pipeline_id', $formulaRule->action_true_pipeline_id);
                                        $actionTrueSelectedPipeline = $pipelines->firstWhere('id', (int) $actionTrueSelectedId);
                                    @endphp
                                    <select name="action_true_pipeline_id" id="atp" class="form-select form-select-sm"
                                            onchange="fetchStages(this.value,'ats')">
                                        <option value="">— Select Pipeline —</option>
                                        @foreach($pipelines as $p)
                                            <option value="{{ $p->id }}" {{ $actionTrueSelectedId == $p->id ? 'selected' : '' }}>{{ $p->name }}{{ $p->is_master ? ' (Master)' : '' }}</option>
                                        @endforeach
                                    </select>
                                </div>
                                <div>
                                    <label>Target Stage</label>
                                    <select name="action_true_stage_id" id="ats" class="form-select form-select-sm">
                                        <option value="">— Select Stage —</option>
                                        @if($actionTrueSelectedPipeline)
                                            @foreach($actionTrueSelectedPipeline->stages as $s)
                                                <option value="{{ $s->id }}" {{ $formulaRule->action_true_stage_id == $s->id ? 'selected' : '' }}>{{ $s->name }}</option>
                                            @endforeach
                                        @endif
                                    </select>
                                </div>
                            </div>
                        </div>

                        {{-- 2. Label Change --}}
                        <div class="action-row {{ $formulaRule->action_true_label_id ? 'active-row' : '' }}" id="ar-label">
                            <div class="action-row-header" onclick="toggleActionRow('ar-label')">
                                <div class="action-row-label">
                                    <i class="fi fi-rr-tag"></i> Label Change
                                </div>
                                <button type="button" class="action-toggle {{ $formulaRule->action_true_label_id ? 'on' : '' }}" id="tog-label"></button>
                            </div>
                            <div class="action-row-body">
                                <label>Select Label</label>
                                <select name="action_true_label_id" class="form-select form-select-sm">
                                    <option value="">— Select Label —</option>
                                    @foreach($tags ?? [] as $t)
                                        <option value="{{ $t->id }}" {{ $formulaRule->action_true_label_id == $t->id ? 'selected' : '' }}>{{ $t->name }}</option>
                                    @endforeach
                                </select>
                            </div>
                        </div>

                        {{-- 3. Transfer to User --}}
                        <div class="action-row {{ $formulaRule->action_true_user_id ? 'active-row' : '' }}" id="ar-user">
                            <div class="action-row-header" onclick="toggleActionRow('ar-user')">
                                <div class="action-row-label">
                                    <i class="fi fi-rr-user-add"></i> Transfer to User
                                </div>
                                <button type="button" class="action-toggle {{ $formulaRule->action_true_user_id ? 'on' : '' }}" id="tog-user"></button>
                            </div>
                            <div class="action-row-body">
                                <label>Assign To</label>
                                <select name="action_true_user_id" class="form-select form-select-sm">
                                    <option value="">— Select User —</option>
                                    @foreach($users ?? [] as $u)
                                        <option value="{{ $u->id }}" {{ $formulaRule->action_true_user_id == $u->id ? 'selected' : '' }}>{{ $u->name }}</option>
                                    @endforeach
                                </select>
                            </div>
                        </div>

                        {{-- 5. Auto Set Reminder Call --}}
                        <div class="action-row" id="ar-reminder">
                            <div class="action-row-header" onclick="toggleActionRow('ar-reminder')">
                                <div class="action-row-label">
                                    <i class="fi fi-rr-alarm-clock"></i> Auto Set Reminder Call
                                </div>
                                <button type="button" class="action-toggle" id="tog-reminder"></button>
                            </div>
                            <div class="action-row-body">
                                <div class="d-flex gap-2">
                                    <div style="flex:1">
                                        <label>After (Days)</label>
                                        <input type="number" class="form-control" min="0" placeholder="0" value="1">
                                    </div>
                                    <div style="flex:1">
                                        <label>Month</label>
                                        <select class="form-select form-select-sm">
                                            <option value="0">Same month</option>
                                            <option value="1">After 1 month</option>
                                            <option value="2">After 2 months</option>
                                            <option value="3">After 3 months</option>
                                        </select>
                                    </div>
                                </div>
                            </div>
                        </div>

                        {{-- 4. Priority Change --}}
                        <div class="action-row {{ ($formulaRule->action_true_priority || $formulaRule->action_true_priority_shift) ? 'active-row' : '' }}" id="ar-priority">
                            <div class="action-row-header" onclick="toggleActionRow('ar-priority')">
                                <div class="action-row-label">
                                    <i class="fi fi-rr-flag"></i> Priority Change
                                </div>
                                <button type="button" class="action-toggle {{ ($formulaRule->action_true_priority || $formulaRule->action_true_priority_shift) ? 'on' : '' }}" id="tog-priority"></button>
                            </div>
                            <div class="action-row-body">
                                <label>Set Priority</label>
                                <select name="action_true_priority" class="form-select form-select-sm mb-2">
                                    <option value="">— Select Priority —</option>
                                    <option value="urgent_high" {{ $formulaRule->action_true_priority === 'urgent_high' ? 'selected' : '' }}>Urgent high</option>
                                    <option value="very_high" {{ $formulaRule->action_true_priority === 'very_high' ? 'selected' : '' }}>Very high</option>
                                    <option value="high" {{ $formulaRule->action_true_priority === 'high' ? 'selected' : '' }}>High</option>
                                    <option value="medium" {{ $formulaRule->action_true_priority === 'medium' ? 'selected' : '' }}>Medium</option>
                                    <option value="low" {{ $formulaRule->action_true_priority === 'low' ? 'selected' : '' }}>Low</option>
                                    <option value="very_low" {{ $formulaRule->action_true_priority === 'very_low' ? 'selected' : '' }}>Very low</option>
                                </select>
                                <label>Or Shift Priority</label>
                                <input type="hidden" name="action_true_priority_shift" id="priority_shift_val" value="{{ $formulaRule->action_true_priority_shift }}">
                                <div class="priority-dir">
                                    <button type="button" onclick="setPriorityDir(this,'up')" class="{{ $formulaRule->action_true_priority_shift === 'up' ? 'sel' : '' }}">▲ Upward</button>
                                    <button type="button" onclick="setPriorityDir(this,'down')" class="{{ $formulaRule->action_true_priority_shift === 'down' ? 'sel' : '' }}">▼ Downward</button>
                                </div>
                            </div>
                        </div>

                        {{-- 7. Email --}}
                        <div class="action-row {{ $formulaRule->action_true_email_marketing_template_id ? 'active-row' : '' }}" id="ar-email">
                            <div class="action-row-header" onclick="toggleActionRow('ar-email')">
                                <div class="action-row-label">
                                    <i class="fi fi-rr-envelope"></i> Send Email
                                </div>
                                <button type="button" class="action-toggle {{ $formulaRule->action_true_email_marketing_template_id ? 'on' : '' }}" id="tog-email"></button>
                            </div>
                            <div class="action-row-body">
                                <label>
                                    Email Template
                                    <span id="emailTplSyncStatus" style="font-size:.62rem;color:var(--bs-secondary-color);margin-left:6px;"></span>
                                </label>
                                <select class="form-select form-select-sm"
                                        name="action_true_email_marketing_template_id"
                                        id="emailTplSelect"
                                        data-sync-url="{{ route('admin.formula-rules.email-templates.sync') }}"
                                        data-selected="{{ old('action_true_email_marketing_template_id', $formulaRule->action_true_email_marketing_template_id) }}">
                                    <option value="">— Select Template —</option>
                                    @forelse($emailTemplates as $tpl)
                                        <option value="{{ $tpl->id }}" {{ (old('action_true_email_marketing_template_id', $formulaRule->action_true_email_marketing_template_id) == $tpl->id) ? 'selected' : '' }}>{{ $tpl->name }}</option>
                                    @empty
                                        <option value="" disabled>No templates available — add a URL under Email Marketing first.</option>
                                    @endforelse
                                </select>
                            </div>
                        </div>

                        {{-- 8. Courier --}}
                        {{-- <div class="action-row" id="ar-courier">
                            <div class="action-row-header" onclick="toggleActionRow('ar-courier')">
                                <div class="action-row-label">
                                    <i class="fi fi-rr-box"></i> Courier
                                </div>
                                <button type="button" class="action-toggle" id="tog-courier"></button>
                            </div>
                            <div class="action-row-body">
                                <label>Courier Service</label>
                                <select class="form-select form-select-sm">
                                    <option value="">— Select Service —</option>
                                    <option>Standard</option>
                                    <option>Express</option>
                                </select>
                            </div>
                        </div> --}}

                        {{-- 9. WhatsApp Followup --}}
                        {{-- <div class="action-row" id="ar-wa">
                            <div class="action-row-header" onclick="toggleActionRow('ar-wa')">
                                <div class="action-row-label">
                                    <i class="fi fi-brands-whatsapp"></i> WhatsApp Follow-up
                                </div>
                                <button type="button" class="action-toggle" id="tog-wa"></button>
                            </div>
                            <div class="action-row-body">
                                <label>Send After (Days)</label>
                                <input type="number" class="form-control" min="0" placeholder="e.g. 2" value="1">
                            </div>
                        </div> --}}

                        {{-- 10. WhatsApp API Automation --}}
                        {{-- <div class="action-row" id="ar-waapi">
                            <div class="action-row-header" onclick="toggleActionRow('ar-waapi')">
                                <div class="action-row-label">
                                    <i class="fi fi-brands-whatsapp"></i> WhatsApp API Automation
                                </div>
                                <button type="button" class="action-toggle" id="tog-waapi"></button>
                            </div>
                            <div class="action-row-body">
                                <label>Trigger After (Days)</label>
                                <input type="number" class="form-control" min="0" placeholder="e.g. 3" value="0">
                            </div>
                        </div> --}}

                        {{-- 11. Delete Contact --}}
                        <div class="action-row" id="ar-delete">
                            <div class="action-row-header" onclick="toggleActionRow('ar-delete')">
                                <div class="action-row-label">
                                    <i class="fi fi-rr-trash" style="color:#dc3545 !important;"></i>
                                    <span style="color:#dc3545;">Delete Contact</span>
                                </div>
                                <button type="button" class="action-toggle" id="tog-delete"></button>
                            </div>
                            <div class="action-row-body">
                                <label>Delete After (Days)</label>
                                <input type="number" class="form-control" min="0" placeholder="e.g. 30" value="30">
                                <small style="color:#dc3545;font-size:.65rem;">⚠ This action is irreversible</small>
                            </div>
                        </div>

                    </div>
                </div>
                <div class="fnode-connector"></div>
                <div class="fnode-plus"><i class="fi fi-rr-check" style="font-size:.7rem;color:#1a7a30;"></i></div>
            </div>

            {{-- NODE 4: ACTION FALSE --}}
            <div class="fnode fn-false" id="n-afalse" style="left:630px;top:1050px;">
                <div class="fnode-box">
                    <div class="fnode-header">
                        <div class="fnode-icon"><i class="fi fi-rr-ban"></i></div>
                        <div>
                            <div class="fnode-type-label">Fallback <span class="branch-badge bb-false ms-1">false</span></div>
                            <div class="fnode-title">If Condition Not Met</div>
                        </div>
                    </div>
                    <div class="fnode-body">
                        <div class="mb-2">
                            <label>Action</label>
                            <select name="action_false_type" id="aft" class="form-select form-select-sm"
                                    onchange="toggleFalsePipeline(this.value)" required>
                                <option value="skip">Skip (do nothing)</option>
                                <option value="move">Move to another stage</option>
                                <option value="notify">Notify assigned user</option>
                            </select>
                        </div>
                        <div id="falsePipelineWrap" style="display:none;">
                            @php
                                $actionFalseSelectedId = old('action_false_pipeline_id', $formulaRule->action_false_pipeline_id);
                                $actionFalseSelectedPipeline = $pipelines->firstWhere('id', (int) $actionFalseSelectedId);
                            @endphp
                            <div class="mb-2">
                                <label>Target Pipeline</label>
                                <select name="action_false_pipeline_id" id="afp" class="form-select form-select-sm"
                                        onchange="fetchStages(this.value,'afs')">
                                    <option value="">— Select Pipeline —</option>
                                    @foreach($pipelines as $p)
                                        <option value="{{ $p->id }}" {{ $actionFalseSelectedId == $p->id ? 'selected' : '' }}>{{ $p->name }}{{ $p->is_master ? ' (Master)' : '' }}</option>
                                    @endforeach
                                </select>
                            </div>
                            <div>
                                <label>Target Stage</label>
                                <select name="action_false_stage_id" id="afs" class="form-select form-select-sm">
                                    <option value="">— Select Stage —</option>
                                    @if($actionFalseSelectedPipeline)
                                        @foreach($actionFalseSelectedPipeline->stages as $s)
                                            <option value="{{ $s->id }}" {{ $formulaRule->action_false_stage_id == $s->id ? 'selected' : '' }}>{{ $s->name }}</option>
                                        @endforeach
                                    @endif
                                </select>
                            </div>
                        </div>
                    </div>
                </div>
                <div class="fnode-connector"></div>
                <div class="fnode-plus"><i class="fi fi-rr-cross-small" style="font-size:.7rem;color:#a8000e;"></i></div>
            </div>

        </div>
    </div>

    {{-- FOOTER LEGEND --}}
    <div class="builder-footer">
        <span style="font-weight:600;color:var(--bs-body-color);">Flow:</span>
        <span style="background:rgba(245,166,35,.12);color:#b36a00;padding:3px 9px;border-radius:12px;font-size:.72rem;font-weight:600;">
            <i class="fi fi-rr-bolt me-1"></i> Trigger
        </span>
        <i class="fi fi-rr-arrow-right"></i>
        <span style="background:rgba(40,167,69,.1);color:#1a7a30;padding:3px 9px;border-radius:12px;font-size:.72rem;font-weight:600;">
            <i class="fi fi-rr-equals me-1"></i> Condition
        </span>
        <i class="fi fi-rr-arrow-right"></i>
        <span style="background:rgba(var(--bs-primary-rgb),.1);color:var(--bs-primary);padding:3px 9px;border-radius:12px;font-size:.72rem;font-weight:600;">
            <i class="fi fi-rr-recycle me-1"></i> Action (true) — lead moves
        </span>
        <span class="ms-auto">
            <i class="fi fi-rr-info me-1"></i>
            Fill all fields then click <strong>Save Rule</strong>
        </span>
    </div>

</div>
</form>
@endsection

@push('scripts')
<script>
const CSRF = '{{ csrf_token() }}';

/* ── Action row toggle ── */
function toggleActionRow(rowId) {
    const row = document.getElementById(rowId);
    const togId = rowId.replace('ar-', 'tog-');
    const tog = document.getElementById(togId);
    const isOn = row.classList.contains('active-row');
    if (isOn) {
        row.classList.remove('active-row');
        tog.classList.remove('on');
    } else {
        row.classList.add('active-row');
        tog.classList.add('on');
    }
    setTimeout(drawArrows, 50);
}

/* ── Priority direction ── */
function setPriorityDir(btn, dir) {
    const wrap = btn.closest('.priority-dir');
    wrap.querySelectorAll('button').forEach(b => b.classList.remove('sel'));
    btn.classList.add('sel');
    document.getElementById('priority_shift_val').value = dir;
}

/* ── Dynamic stage loading ── */
function fetchStages(pipelineId, targetSelectId) {
    const sel = document.getElementById(targetSelectId);
    sel.innerHTML = '<option value="">Loading…</option>';
    if (!pipelineId) { sel.innerHTML = '<option value="">— Select Stage —</option>'; return; }
    fetch(`/pipelines/${pipelineId}/stages`, {
        headers: { 'Accept': 'application/json', 'X-CSRF-TOKEN': CSRF }
    })
    .then(r => r.json())
    .then(stages => {
        sel.innerHTML = '<option value="">— Select Stage —</option>';
        stages.forEach(s => {
            sel.insertAdjacentHTML('beforeend', `<option value="${s.id}">${s.name}</option>`);
        });
    });
}

/* ── Show/hide false-branch pipeline selects ── */
function toggleFalsePipeline(val) {
    document.getElementById('falsePipelineWrap').style.display = val === 'move' ? '' : 'none';
}

/* ── Zoom ── */
let zoom = 1;
const canvas = document.getElementById('fCanvas');
document.getElementById('zIn').onclick  = () => { zoom = Math.min(2, zoom + .1); applyZoom(); };
document.getElementById('zOut').onclick = () => { zoom = Math.max(.4, zoom - .1); applyZoom(); };
function applyZoom() {
    canvas.style.transform = `scale(${zoom})`;
    document.getElementById('zLbl').textContent = Math.round(zoom * 100) + '%';
    drawArrows();
}

/* ── SVG Arrows ── */
function center(nodeId) {
    const node = document.getElementById(nodeId);
    if (!node) return null;
    const box  = node.querySelector('.fnode-box');
    const cr   = canvas.getBoundingClientRect();
    const br   = box.getBoundingClientRect();
    return {
        x:  (br.left - cr.left) / zoom + (br.width  / zoom) / 2,
        y:  (br.top  - cr.top)  / zoom + (br.height / zoom) / 2,
        hw: (br.width  / zoom) / 2,
        hh: (br.height / zoom) / 2,
    };
}

function curve(x1,y1,x2,y2) {
    const cx = (x1+x2)/2;
    return `M${x1} ${y1} C${cx} ${y1},${cx} ${y2},${x2} ${y2}`;
}

function drawArrows() {
    const svg = document.getElementById('fsv');
    svg.querySelectorAll('.fc,.flbl').forEach(e => e.remove());

    const T  = center('n-trigger');
    const C  = center('n-cond');
    const AT = center('n-atrue');
    const AF = center('n-afalse');

    function arrow(x1,y1,x2,y2,cls) {
        const p = document.createElementNS('http://www.w3.org/2000/svg','path');
        p.setAttribute('class','fc '+cls);
        p.setAttribute('d', curve(x1,y1,x2,y2));
        svg.appendChild(p);
    }
    function label(x,y,text,color) {
        const fo = document.createElementNS('http://www.w3.org/2000/svg','foreignObject');
        fo.setAttribute('class','flbl');
        fo.setAttribute('x',x-20); fo.setAttribute('y',y-10);
        fo.setAttribute('width',40); fo.setAttribute('height',20);
        fo.innerHTML = `<div xmlns="http://www.w3.org/1999/xhtml"
            style="font-size:.6rem;font-weight:700;color:${color};
                   background:var(--bs-body-bg);border-radius:4px;padding:1px 5px;text-align:center;">${text}</div>`;
        svg.appendChild(fo);
    }

    if (T && C)  arrow(T.x+T.hw,  T.y,              C.x-C.hw,   C.y,           'fc-main');
    if (C && AT) { arrow(C.x+C.hw, C.y-C.hh*.4,     AT.x-AT.hw, AT.y,          'fc-true');
                   label(C.x+C.hw+22, C.y-C.hh*.4-6, 'true', '#1a7a30'); }
    if (C && AF) { arrow(C.x+C.hw, C.y+C.hh*.4,     AF.x-AF.hw, AF.y,          'fc-false');
                   label(C.x+C.hw+22, C.y+C.hh*.4+6,  'false','#a8000e'); }
}

window.addEventListener('load', () => setTimeout(drawArrows, 120));
window.addEventListener('resize', drawArrows);

/* ── Email template live sync from remote URLs ── */
(function initEmailTemplateSync() {
    const sel = document.getElementById('emailTplSelect');
    if (!sel) return;
    const url    = sel.dataset.syncUrl;
    const status = document.getElementById('emailTplSyncStatus');
    let syncing  = false;
    let lastSync = 0;

    function setStatus(text, color) {
        if (!status) return;
        status.textContent = text || '';
        status.style.color = color || 'var(--bs-secondary-color)';
    }

    function rebuildOptions(templates) {
        const preserve = sel.value || sel.dataset.selected || '';
        const frag = document.createDocumentFragment();
        const placeholder = document.createElement('option');
        placeholder.value = '';
        placeholder.textContent = '— Select Template —';
        frag.appendChild(placeholder);

        if (!templates.length) {
            const empty = document.createElement('option');
            empty.value = '';
            empty.disabled = true;
            empty.textContent = 'No templates available — add a URL under Email Marketing first.';
            frag.appendChild(empty);
        } else {
            templates.forEach(t => {
                const opt = document.createElement('option');
                opt.value = t.id;
                opt.textContent = t.name;
                if (String(t.id) === String(preserve)) opt.selected = true;
                frag.appendChild(opt);
            });
        }
        sel.innerHTML = '';
        sel.appendChild(frag);
    }

    function sync() {
        if (syncing) return;
        if (Date.now() - lastSync < 4000) return;
        syncing = true;
        setStatus('syncing…');
        fetch(url, { headers: { 'Accept': 'application/json', 'X-CSRF-TOKEN': CSRF }, credentials: 'same-origin' })
            .then(r => r.ok ? r.json() : Promise.reject(new Error('HTTP ' + r.status)))
            .then(data => {
                if (!data || !data.success) throw new Error('bad response');
                rebuildOptions(data.templates || []);
                const failed = (data.failed || []).length;
                setStatus(failed ? `synced (${failed} URL failed)` : 'synced', failed ? '#a8000e' : '#1a7a30');
            })
            .catch(err => {
                console.warn('Email template sync failed', err);
                setStatus('sync failed', '#a8000e');
            })
            .finally(() => {
                syncing  = false;
                lastSync = Date.now();
                setTimeout(() => setStatus(''), 2500);
            });
    }

    sel.addEventListener('mousedown', sync);
    sel.addEventListener('focus', sync);
})();

/* ── Validate before submit ── */
document.getElementById('ruleForm').addEventListener('submit', function(e) {
    const fields = ['ts','cft'];
    let ok = true;
    fields.forEach(id => {
        const el = document.getElementById(id);
        if (!el.value) { el.classList.add('is-invalid'); ok = false; }
        else el.classList.remove('is-invalid');
    });
    if (!ok) {
        e.preventDefault();
        alert('Please fill all required fields in the builder nodes.');
        return;
    }
    document.querySelectorAll('#n-atrue .action-row').forEach(row => {
        if (!row.classList.contains('active-row')) {
            row.querySelectorAll('input, select, textarea').forEach(el => {
                el.disabled = true;
            });
        }
    });
});
</script>
@endpush
