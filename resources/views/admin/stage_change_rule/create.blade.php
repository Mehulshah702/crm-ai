@extends('admin.layouts.admin')

@section('title', 'Create Stage Change Rule')

@push('css')
<style>
.app-wrapper {
    margin-top: var(--app-header-height, 80px) !important;
    height: calc(100vh - var(--app-header-height, 80px));
    min-height: 0;
    overflow: hidden;
    padding-top: 0;
    padding-bottom: 0;
}
/* Footer would push the page past 100vh, causing a window scroll that slides the
   toolbar (z-index 20) up over the fixed header (z-index 9). Hide it on this builder
   page only — this pushed <style> is scoped to this view. */
.footer-wrapper {
    display: none;
}
.app-wrapper > .container-fluid {
    height: 100%;
}
#stageRuleForm {
    height: 100%;
}
.stage-builder-page {
    display: flex;
    flex-direction: column;
    /* Tie height to the viewport directly so it doesn't depend on the percentage-height
       chain through the <form> (whose height is otherwise auto, collapsing the layout). */
    height: calc(100vh - var(--app-header-height, 80px));
    overflow: hidden;
}
.stage-builder-toolbar {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 12px;
    flex-wrap: nowrap;
    padding: 10px 20px;
    border-bottom: 1px solid var(--bs-border-color);
    background: var(--bs-body-bg);
    flex-shrink: 0;
    z-index: 20;
}
.stage-builder-toolbar > div {
    min-width: 0;
}
.stage-builder-toolbar .stage-toolbar-actions {
    flex-shrink: 0;
}
.stage-rule-name {
    min-width: 200px;
    border: 1px solid var(--bs-border-color);
    border-radius: 8px;
    padding: 6px 12px;
    font-size: .85rem;
    background: var(--bs-body-bg);
    color: var(--bs-body-color);
}
.stage-rule-name:focus {
    outline: none;
    border-color: var(--bs-primary);
    box-shadow: 0 0 0 3px rgba(var(--bs-primary-rgb),.12);
}
.stage-canvas-wrap {
    flex: 1;
    overflow: auto;
    position: relative;
    background:
        radial-gradient(circle, rgba(var(--bs-primary-rgb),.06) 1px, transparent 1px),
        var(--bs-body-bg);
    background-size: 26px 26px;
}
.stage-canvas {
    position: relative;
    min-width: 1200px;
    min-height: 920px;
    padding: 60px 40px;
    transform-origin: top left;
}
.stage-node {
    position: absolute;
    z-index: 10;
    display: flex;
    flex-direction: column;
    align-items: center;
}
.stage-node-box {
    width: 230px;
    padding: 14px 16px;
    border: 2px solid var(--bs-border-color);
    border-radius: 14px;
    background: var(--bs-secondary-bg);
    box-shadow: 0 2px 12px rgba(0,0,0,.06);
}
.stage-node-box.action-wide { width: 310px; }
.stage-node-head {
    display: flex;
    align-items: center;
    gap: 8px;
    margin-bottom: 10px;
}
.stage-node-icon {
    width: 32px;
    height: 32px;
    border-radius: 8px;
    display: flex;
    align-items: center;
    justify-content: center;
    flex-shrink: 0;
    font-size: 1rem;
}
.stage-node-type {
    font-size: .72rem;
    font-weight: 700;
    text-transform: uppercase;
    letter-spacing: .04em;
}
.stage-node-title {
    font-size: .84rem;
    font-weight: 600;
    color: var(--bs-heading-color);
}
.stage-node-body label {
    display: block;
    margin-bottom: 3px;
    font-size: .71rem;
    font-weight: 600;
    color: var(--bs-secondary-color);
}
.stage-node-body .form-control,
.stage-node-body .form-select {
    border-radius: 8px;
    padding: 5px 8px;
    font-size: .78rem;
}
.stage-node-connector {
    width: 2px;
    height: 26px;
    background: rgba(var(--bs-primary-rgb),.2);
}
.stage-node-plus {
    width: 28px;
    height: 28px;
    border: 2px dashed var(--bs-border-color);
    border-radius: 50%;
    display: flex;
    align-items: center;
    justify-content: center;
    background: var(--bs-body-bg);
    color: var(--bs-secondary-color);
}
.stage-trigger .stage-node-box { border-color: rgba(245,166,35,.55); }
.stage-trigger .stage-node-icon { background: rgba(245,166,35,.15); color: #b36a00; }
.stage-trigger .stage-node-type { color: #b36a00; }
.stage-condition .stage-node-box { border-color: rgba(40,167,69,.55); }
.stage-condition .stage-node-icon { background: rgba(40,167,69,.13); color: #1a7a30; }
.stage-condition .stage-node-type { color: #1a7a30; }
.stage-action .stage-node-box { border-color: rgba(var(--bs-primary-rgb),.55); }
.stage-action .stage-node-icon { background: rgba(var(--bs-primary-rgb),.13); color: var(--bs-primary); }
.stage-action .stage-node-type { color: var(--bs-primary); }
.stage-false .stage-node-box { border-color: rgba(108,117,125,.45); }
.stage-false .stage-node-icon { background: rgba(108,117,125,.12); color: #6c757d; }
.stage-false .stage-node-type { color: #6c757d; }
.branch-badge {
    display: inline-block;
    padding: 1px 7px;
    border-radius: 10px;
    font-size: .64rem;
    font-weight: 700;
    letter-spacing: .03em;
}
.bb-true { background: rgba(40,167,69,.12); color: #1a7a30; }
.bb-false { background: rgba(220,53,69,.1); color: #a8000e; }
.default-pipeline-note {
    display: none;
    margin-top: 6px;
    padding: 6px 8px;
    border: 1px solid rgba(245,166,35,.28);
    border-radius: 8px;
    background: rgba(245,166,35,.08);
    color: #8a5700;
    font-size: .68rem;
    line-height: 1.35;
}
.default-pipeline-note.show { display: block; }
.stage-action-title {
    padding-bottom: 5px;
    margin-bottom: 8px;
    border-bottom: 1px solid var(--bs-border-color);
    color: var(--bs-secondary-color);
    font-size: .65rem;
    font-weight: 700;
    letter-spacing: .06em;
    text-transform: uppercase;
}
.stage-action-row {
    overflow: hidden;
    margin-bottom: 6px;
    border: 1px solid var(--bs-border-color);
    border-radius: 9px;
}
.stage-action-row.active {
    border-color: rgba(var(--bs-primary-rgb),.45);
    background: rgba(var(--bs-primary-rgb),.03);
}
.stage-action-row-head {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 8px;
    padding: 6px 10px;
}
.stage-action-label {
    display: flex;
    align-items: center;
    gap: 7px;
    min-width: 0;
    font-size: .75rem;
    font-weight: 600;
    color: var(--bs-body-color);
}
.stage-action-label i {
    width: 16px;
    text-align: center;
    color: var(--bs-primary);
}
.stage-action-body {
    display: none;
    padding: 0 10px 8px;
}
.stage-action-row.active .stage-action-body { display: block; }
.stage-toggle {
    width: 32px;
    height: 18px;
    border: none;
    border-radius: 9px;
    position: relative;
    flex-shrink: 0;
    background: #dee2e6;
}
.stage-toggle.on { background: var(--bs-primary); }
.stage-toggle::after {
    content: "";
    position: absolute;
    top: 2px;
    left: 2px;
    width: 14px;
    height: 14px;
    border-radius: 50%;
    background: #fff;
    box-shadow: 0 1px 3px rgba(0,0,0,.2);
}
.stage-toggle.on::after { transform: translateX(14px); }
.stage-action-edit-btn {
    width: 24px;
    height: 24px;
    border: 1px solid var(--bs-border-color);
    border-radius: 6px;
    background: var(--bs-body-bg);
    color: var(--bs-primary);
    display: flex;
    align-items: center;
    justify-content: center;
    cursor: pointer;
    font-size: .7rem;
    padding: 0;
    transition: background .15s, border-color .15s;
}
.stage-action-edit-btn:hover {
    background: rgba(var(--bs-primary-rgb),.1);
    border-color: var(--bs-primary);
}
.priority-pills {
    display: flex;
    gap: 5px;
    margin-top: 4px;
}
.priority-pills button {
    flex: 1;
    padding: 3px 0;
    border: 1px solid var(--bs-border-color);
    border-radius: 6px;
    background: var(--bs-body-bg);
    color: var(--bs-body-color);
    font-size: .7rem;
}
.priority-pills .selected {
    background: var(--bs-primary);
    border-color: var(--bs-primary);
    color: #fff;
}
#stageFlowSvg {
    position: absolute;
    inset: 0;
    width: 100%;
    height: 100%;
    pointer-events: none;
    overflow: visible;
    z-index: 1;
}
.flow-line {
    fill: none;
    stroke-width: 2;
}
.flow-main { stroke: rgba(var(--bs-primary-rgb),.5); marker-end: url(#stageArr); }
.flow-true { stroke: rgba(40,167,69,.6); marker-end: url(#stageArrTrue); }
.flow-false { stroke: rgba(108,117,125,.45); stroke-dasharray: 5 3; marker-end: url(#stageArrFalse); }
.zoom-controls {
    display: flex;
    align-items: center;
    gap: 5px;
}
.zoom-btn {
    width: 28px;
    height: 28px;
    border: 1px solid var(--bs-border-color);
    border-radius: 6px;
    background: var(--bs-body-bg);
    color: var(--bs-body-color);
    display: flex;
    align-items: center;
    justify-content: center;
}
.zoom-label {
    min-width: 36px;
    text-align: center;
    color: var(--bs-secondary-color);
    font-size: .75rem;
}
</style>
@endpush

@section('content')
@php $isEdit = isset($rule); 
    $oldTriggerType = old('trigger_pipeline_type', $isEdit ? $rule->trigger_pipeline_type : '');
    $oldTriggerId = old('trigger_pipeline_id', $isEdit ? $rule->trigger_pipeline_id : '');
    $selectedTriggerVal = $oldTriggerType && $oldTriggerId ? $oldTriggerType.':'.$oldTriggerId : ($masterPipeline ? 'sales:'.$masterPipeline->id : '');

    $oldActionMovePipelineId = old('action_move_pipeline_id', $isEdit ? $rule->action_move_pipeline_id : '');
@endphp
<form id="stageRuleForm"
      method="POST"
      action="{{ $isEdit ? route('admin.stage-change-rules.update', $rule) : route('admin.stage-change-rules.store') }}">
    @csrf
    @if($isEdit) @method('PUT') @endif

    <input type="hidden" name="name"                     id="hiddenName"              value="{{ old('name', $isEdit ? $rule->name : 'Untitled Rule') }}">
    <input type="hidden" name="status"                   id="hiddenStatus"            value="{{ old('status', $isEdit ? $rule->status : 'active') }}">
    <input type="hidden" name="trigger_pipeline_type"    id="hiddenTriggerType"       value="{{ old('trigger_pipeline_type', $isEdit ? $rule->trigger_pipeline_type : '') }}">
    <input type="hidden" name="trigger_pipeline_id"      id="hiddenTriggerPipelineId" value="{{ old('trigger_pipeline_id', $isEdit ? $rule->trigger_pipeline_id : '') }}">
    <input type="hidden" name="trigger_stage_id"         id="hiddenTriggerStageId"    value="{{ old('trigger_stage_id', $isEdit ? $rule->trigger_stage_id : '') }}">
    <input type="hidden" name="action_move_lead"         id="hiddenMoveLead"          value="{{ old('action_move_lead', $isEdit && $rule->action_move_lead ? '1' : '0') }}">
    <input type="hidden" name="action_move_pipeline_id"  id="hiddenMovePipelineId"    value="{{ old('action_move_pipeline_id', $isEdit ? $rule->action_move_pipeline_id : '') }}">
    <input type="hidden" name="action_move_stage_id"     id="hiddenMoveStageId"       value="{{ old('action_move_stage_id', $isEdit ? $rule->action_move_stage_id : '') }}">
    <input type="hidden" name="action_label_change"      id="hiddenLabelChange"       value="{{ old('action_label_change', $isEdit && $rule->action_label_change ? '1' : '0') }}">
    <input type="hidden" name="action_label_id"          id="hiddenLabelId"           value="{{ old('action_label_id', $isEdit ? $rule->action_label_id : '') }}">
    <input type="hidden" name="action_transfer_user"     id="hiddenTransferUser"      value="{{ old('action_transfer_user', $isEdit && $rule->action_transfer_user ? '1' : '0') }}">
    <input type="hidden" name="action_user_id"           id="hiddenUserId"            value="{{ old('action_user_id', $isEdit ? $rule->action_user_id : '') }}">
    <input type="hidden" name="action_reminder"          id="hiddenReminder"          value="{{ old('action_reminder', $isEdit && $rule->action_reminder ? '1' : '0') }}">
    <input type="hidden" name="action_priority_change"   id="hiddenPriorityChange"    value="{{ old('action_priority_change', $isEdit && $rule->action_priority_change ? '1' : '0') }}">
    <input type="hidden" name="action_priority"          id="hiddenPriority"          value="{{ old('action_priority', $isEdit ? $rule->action_priority : '') }}">
    <input type="hidden" name="action_priority_shift"    id="hiddenPriorityShift"     value="{{ old('action_priority_shift', $isEdit ? $rule->action_priority_shift : '') }}">
    <input type="hidden" name="action_send_email"        id="hiddenSendEmail"         value="{{ old('action_send_email', $isEdit && $rule->action_send_email ? '1' : '0') }}">
    <input type="hidden" name="action_courier"           id="hiddenCourier"           value="{{ old('action_courier', $isEdit && $rule->action_courier ? '1' : '0') }}">
    <input type="hidden" name="action_whatsapp_followup" id="hiddenWaFollowup"        value="{{ old('action_whatsapp_followup', $isEdit && $rule->action_whatsapp_followup ? '1' : '0') }}">
    <input type="hidden" name="action_whatsapp_api"      id="hiddenWaApi"             value="{{ old('action_whatsapp_api', $isEdit && $rule->action_whatsapp_api ? '1' : '0') }}">
    <input type="hidden" name="action_sms"               id="hiddenSms"               value="{{ old('action_sms', $isEdit && $rule->action_sms ? '1' : '0') }}">
    <input type="hidden" name="action_delete_contact"    id="hiddenDeleteContact"     value="{{ old('action_delete_contact', $isEdit && $rule->action_delete_contact ? '1' : '0') }}">
    <input type="hidden" name="action_false_type"        id="hiddenFalseType"         value="{{ old('action_false_type', $isEdit ? $rule->action_false_type : 'skip') }}">
    <input type="hidden" name="action_false_pipeline_id" id="hiddenFalsePipelineId"   value="{{ old('action_false_pipeline_id', $isEdit ? $rule->action_false_pipeline_id : '') }}">
    <input type="hidden" name="action_false_stage_id"    id="hiddenFalseStageId"      value="{{ old('action_false_stage_id', $isEdit ? $rule->action_false_stage_id : '') }}">
    <input type="hidden" name="email_steps"              id="hiddenEmailSteps"        value="{{ old('email_steps', $isEdit ? $rule->emailSteps->map(fn($s) => ['delay_value' => $s->delay_value, 'delay_unit' => $s->delay_unit, 'email_template' => $s->email_template_id])->toJson() : '') }}">
    <input type="hidden" name="whatsapp_steps"          id="hiddenWhatsappSteps"     value="{{ old('whatsapp_steps', $isEdit ? $rule->whatsappSteps->map(fn($s) => ['delay_value' => $s->delay_value, 'delay_unit' => $s->delay_unit, 'whatsapp_template' => $s->whatsapp_template_id, 'variable_mappings' => $s->whatsapp_variable_mappings, 'header_media_url' => $s->whatsapp_header_media_url, 'header_media_name' => $s->whatsapp_header_media_name])->toJson() : '') }}">
    <input type="hidden" name="sms_steps"               id="hiddenSmsSteps"          value="{{ old('sms_steps', $isEdit ? $rule->smsSteps->map(fn($s) => ['delay_value' => $s->delay_value, 'delay_unit' => $s->delay_unit, 'sms_template' => $s->sms_template_id])->toJson() : '') }}">
    <input type="hidden" name="reminder_details"       id="hiddenReminderConfig"    value="{{ old('reminder_details', $isEdit && $rule->reminder_details ? $rule->reminder_details : '') }}">

<div class="stage-builder-page">
    <div class="stage-builder-toolbar">
        <div class="stage-toolbar-actions d-flex align-items-center gap-3">
            <a href="{{ route('admin.stage-change-rules.index') }}" class="btn btn-white btn-sm btn-shadow waves-effect">
                <i class="fi fi-rr-arrow-left me-1"></i> Back
            </a>
            <input type="text" class="stage-rule-name" id="ruleNameInput"
                   value="{{ $isEdit ? $rule->name : 'Untitled Rule' }}" aria-label="Rule name">
            <select class="form-select form-select-sm" id="ruleStatusSelect" style="width:auto;border-radius:8px;font-size:.8rem;" aria-label="Rule status">
                <option value="active" {{ (!$isEdit || $rule->status === 'active') ? 'selected' : '' }}>Active</option>
                <option value="draft"  {{ ($isEdit && $rule->status === 'draft') ? 'selected' : '' }}>Draft</option>
            </select>
        </div>

        <div class="d-flex align-items-center gap-3 flex-wrap">
            <div class="zoom-controls">
                <button type="button" class="zoom-btn" id="stageZoomOut" aria-label="Zoom out">
                    <i class="fi fi-rr-minus-small"></i>
                </button>
                <span class="zoom-label" id="stageZoomLabel">100%</span>
                <button type="button" class="zoom-btn" id="stageZoomIn" aria-label="Zoom in">
                    <i class="fi fi-rr-plus-small"></i>
                </button>
            </div>
            <button type="submit" class="btn btn-primary btn-sm waves-effect waves-light" id="saveRuleBtn">
                <i class="fi fi-rr-disk me-1"></i> Save Rule
            </button>
        </div>
    </div>

    <div class="stage-canvas-wrap">
        <div class="stage-canvas" id="stageCanvas">
            <svg id="stageFlowSvg" xmlns="http://www.w3.org/2000/svg">
                <defs>
                    <marker id="stageArr" markerWidth="8" markerHeight="6" refX="7" refY="3" orient="auto">
                        <polygon points="0 0,8 3,0 6" fill="rgba(89,85,209,.5)" />
                    </marker>
                    <marker id="stageArrTrue" markerWidth="8" markerHeight="6" refX="7" refY="3" orient="auto">
                        <polygon points="0 0,8 3,0 6" fill="rgba(40,167,69,.6)" />
                    </marker>
                    <marker id="stageArrFalse" markerWidth="8" markerHeight="6" refX="7" refY="3" orient="auto">
                        <polygon points="0 0,8 3,0 6" fill="rgba(108,117,125,.45)" />
                    </marker>
                </defs>
            </svg>

            <div class="stage-node stage-trigger" id="stageTriggerNode" style="left:30px;top:450px;">
                <div class="stage-node-box">
                    <div class="stage-node-head">
                        <div class="stage-node-icon"><i class="fi fi-rr-bolt"></i></div>
                        <div>
                            <div class="stage-node-type">Trigger</div>
                            <div class="stage-node-title">On Pipeline</div>
                        </div>
                    </div>
                    <div class="stage-node-body">
                        <div class="mb-2">
                            <label>Pipeline</label>
                            <select class="form-select form-select-sm" id="triggerPipelineSelect">
                                <option value="">- Select Pipeline -</option>
                                <optgroup label="Sales Pipelines">
                                    @foreach($pipelines as $pipeline)
                                        <option value="sales:{{ $pipeline->id }}" {{ $selectedTriggerVal === 'sales:'.$pipeline->id ? 'selected' : '' }}>
                                            {{ $pipeline->name }}
                                        </option>
                                    @endforeach
                                </optgroup>
                                @if($dsPipelines->isNotEmpty())
                                    <optgroup label="Data Source Pipelines">
                                        @foreach($dsPipelines as $pipeline)
                                            <option value="datasource:{{ $pipeline->id }}" {{ $selectedTriggerVal === 'datasource:'.$pipeline->id ? 'selected' : '' }}>
                                                {{ $pipeline->name }}
                                            </option>
                                        @endforeach
                                    </optgroup>
                                @endif
                            </select>
                            <div class="default-pipeline-note" id="defaultPipelineNote">
                                If a rule is applied to the default pipeline, it applies to all pipelines.
                            </div>
                        </div>
                    </div>
                </div>
                <div class="stage-node-connector"></div>
                <div class="stage-node-plus"><i class="fi fi-rr-arrow-down" style="font-size:.7rem;"></i></div>
            </div>

            <div class="stage-node stage-condition" id="stageConditionNode" style="left:330px;top:430px;">
                <div class="stage-node-box">
                    <div class="stage-node-head">
                        <div class="stage-node-icon"><i class="fi fi-rr-equals"></i></div>
                        <div>
                            <div class="stage-node-type">Condition</div>
                            <div class="stage-node-title">On Stage</div>
                        </div>
                    </div>
                    <div class="stage-node-body">
                        <div class="mb-2">
                            <label>Stage</label>
                            <select class="form-select form-select-sm" id="conditionStageSelect">
                                <option>- Select Stage -</option>
                            </select>
                        </div>
                        <div class="mt-2 d-flex gap-2">
                            <span class="branch-badge bb-true">true -></span>
                            <span class="branch-badge bb-false">false down</span>
                        </div>
                    </div>
                </div>
            </div>

            <div class="stage-node stage-action" id="stageActionNode" style="left:630px;top:20px;">
                <div class="stage-node-box action-wide">
                    <div class="stage-node-head">
                        <div class="stage-node-icon"><i class="fi fi-rr-recycle"></i></div>
                        <div>
                            <div class="stage-node-type">Action <span class="branch-badge bb-true ms-1">true</span></div>
                            <div class="stage-node-title">When Condition Met - Do</div>
                        </div>
                    </div>
                    <div class="stage-node-body">
                        <div class="stage-action-title">Select Actions to Perform</div>

                        <div class="stage-action-row" id="actionRow_move_lead">
                            <div class="stage-action-row-head">
                                <div class="stage-action-label"><i class="fi fi-rr-recycle"></i> Move Lead To Pipeline</div>
                                <button type="button" class="stage-toggle action-toggle" data-action="move_lead" data-hidden="hiddenMoveLead" aria-label="Move lead toggle"></button>
                            </div>
                            <div class="stage-action-body">
                                <div class="mb-2">
                                    <label>Target Pipeline</label>
                                    <select class="form-select form-select-sm" id="actionPipelineSelect">
                                        <option value="">- Select Pipeline -</option>
                                        @foreach($pipelines as $pipeline)
                                            <option value="{{ $pipeline->id }}" {{ $oldActionMovePipelineId == $pipeline->id ? 'selected' : '' }}>
                                                {{ $pipeline->name }}
                                            </option>
                                        @endforeach
                                    </select>
                                </div>
                                <div>
                                    <label>Target Stage</label>
                                    <select class="form-select form-select-sm" id="actionStageSelect">
                                        <option>- Select Stage -</option>
                                    </select>
                                </div>
                            </div>
                        </div>

                        <div class="stage-action-row" id="actionRow_label_change">
                            <div class="stage-action-row-head">
                                <div class="stage-action-label"><i class="fi fi-rr-bookmark"></i> Label Change</div>
                                <button type="button" class="stage-toggle action-toggle" data-action="label_change" data-hidden="hiddenLabelChange" aria-label="Label change toggle"></button>
                            </div>
                            <div class="stage-action-body">
                                <div class="mb-2">
                                    <label>Select Label</label>
                                    <select class="form-select form-select-sm" id="actionLabelSelect">
                                        <option value="">- Select Label -</option>
                                        @foreach($tags as $tag)
                                            <option value="{{ $tag->id }}" {{ old('action_label_id', isset($rule) ? $rule->action_label_id : '') == $tag->id ? 'selected' : '' }}>
                                                {{ $tag->name }}
                                            </option>
                                        @endforeach
                                    </select>
                                </div>
                            </div>
                        </div>
                        <div class="stage-action-row" id="actionRow_transfer_user">
                            <div class="stage-action-row-head">
                                <div class="stage-action-label"><i class="fi fi-rr-user-add"></i> Transfer to User</div>
                                <button type="button" disabled class="stage-toggle action-toggle" data-action="transfer_user" data-hidden="hiddenTransferUser" aria-label="Transfer toggle"></button>
                            </div>
                        </div>
                        <div class="stage-action-row" id="actionRow_reminder">
                            <div class="stage-action-row-head">
                                <div class="stage-action-label"><i class="fi fi-rr-alarm-clock"></i> Auto Set Reminder Call</div>
                                <div class="d-flex align-items-center gap-2">
                                    <button type="button" class="stage-action-edit-btn" id="reminderConfigBtn" title="Configure Reminder" style="display:none!important;">
                                        <i class="fi fi-rr-pencil"></i>
                                    </button>
                                    <button type="button" class="stage-toggle action-toggle" data-action="reminder" data-hidden="hiddenReminder" aria-label="Reminder toggle"></button>
                                </div>
                            </div>
                        </div>
                        <div class="stage-action-row" id="actionRow_priority_change">
                            <div class="stage-action-row-head">
                                <div class="stage-action-label"><i class="fi fi-rr-flag"></i> Priority Change</div>
                                <button type="button" disabled class="stage-toggle action-toggle" data-action="priority_change" data-hidden="hiddenPriorityChange" aria-label="Priority toggle"></button>
                            </div>
                            <div class="stage-action-body">
                                <div class="priority-pills">
                                    <button type="button" class="selected">Upward</button>
                                    <button type="button">Downward</button>
                                </div>
                            </div>
                        </div>
                        <div class="stage-action-row" id="sendEmailActionRow">
                            <div class="stage-action-row-head">
                                <div class="stage-action-label"><i class="fi fi-rr-envelope"></i> Send Email</div>
                                <div class="d-flex align-items-center gap-2">
                                    <button type="button" class="stage-action-edit-btn" id="sendEmailEditBtn" title="View / Edit" style="display:none!important;">
                                        <i class="fi fi-rr-pencil"></i>
                                    </button>
                                    <button type="button" class="stage-toggle" id="sendEmailToggle" aria-label="Email toggle"></button>
                                </div>
                            </div>
                        </div>
                        {{-- <div class="stage-action-row" id="actionRow_courier">
                            <div class="stage-action-row-head">
                                <div class="stage-action-label"><i class="fi fi-rr-box"></i> Courier</div>
                                <button type="button" class="stage-toggle action-toggle" data-action="courier" data-hidden="hiddenCourier" aria-label="Courier toggle"></button>
                            </div>
                        </div> --}}
                        {{-- <div class="stage-action-row" id="actionRow_whatsapp_followup">
                            <div class="stage-action-row-head">
                                <div class="stage-action-label"><i class="fi fi-brands-whatsapp"></i> WhatsApp Follow-up</div>
                                <button type="button" class="stage-toggle action-toggle" data-action="whatsapp_followup" data-hidden="hiddenWaFollowup" aria-label="WA follow-up toggle"></button>
                            </div>
                        </div> --}}
                        <div class="stage-action-row" id="sendWhatsappActionRow">
                            <div class="stage-action-row-head">
                                <div class="stage-action-label"><i class="fi fi-rr-comment"></i> WhatsApp API Automation</div>
                                <div class="d-flex align-items-center gap-2">
                                    <button type="button" class="stage-action-edit-btn" id="sendWhatsappEditBtn" title="View / Edit" style="display:none!important;" {{ !$hasWhatsappAccount ? 'disabled' : '' }}>
                                        <i class="fi fi-rr-pencil"></i>
                                    </button>
                                    <button type="button" class="stage-toggle" id="sendWhatsappToggle" aria-label="WhatsApp API toggle" {{ !$hasWhatsappAccount ? 'disabled' : '' }}></button>
                                </div>
                            </div>
                            @if (!$hasWhatsappAccount)
                            <div class="alert alert-warning alert-sm mb-2" role="alert">
                                <i class="fi fi-rr-exclamation me-2"></i>
                                <small>WhatsApp credentials not configured. <a href="{{ route('admin.whatsapp-accounts.index') }}" target="_blank">Add WhatsApp Account</a> to enable this action.</small>
                            </div>
                            @endif
                        </div>
                        <div class="stage-action-row" id="sendSmsActionRow">
                            <div class="stage-action-row-head">
                                <div class="stage-action-label"><i class="fi fi-rr-comment-alt"></i> SMS Automation</div>
                                <div class="d-flex align-items-center gap-2">
                                    <button type="button" class="stage-action-edit-btn" id="sendSmsEditBtn" title="View / Edit" style="display:none!important;" {{ !$hasSmsProvider ? 'disabled' : '' }}>
                                        <i class="fi fi-rr-pencil"></i>
                                    </button>
                                    <button type="button" class="stage-toggle" id="sendSmsToggle" aria-label="SMS toggle" {{ !$hasSmsProvider ? 'disabled' : '' }}></button>
                                </div>
                            </div>
                            @if (!$hasSmsProvider)
                            <div class="alert alert-warning alert-sm mb-2" role="alert">
                                <i class="fi fi-rr-exclamation me-2"></i>
                                <small>SMS provider not configured. <a href="{{ route('admin.sms-provider.index') }}" target="_blank">Add SMS Provider</a> to enable this action.</small>
                            </div>
                            @endif
                        </div>
                        {{-- <div class="stage-action-row" id="actionRow_delete_contact">
                            <div class="stage-action-row-head">
                                <div class="stage-action-label"><i class="fi fi-rr-trash" style="color:#dc3545;"></i> <span style="color:#dc3545;">Delete Contact</span></div>
                                <button disabled type="button" class="stage-toggle action-toggle" data-action="delete_contact" data-hidden="hiddenDeleteContact" aria-label="Delete toggle"></button>
                            </div>
                        </div> --}}
                    </div>
                </div>
                <div class="stage-node-connector"></div>
                <div class="stage-node-plus"><i class="fi fi-rr-check" style="font-size:.7rem;color:#1a7a30;"></i></div>
            </div>

            <div class="stage-node stage-false" id="stageFalseNode" style="left:630px;top:720px;">
                <div class="stage-node-box">
                    <div class="stage-node-head">
                        <div class="stage-node-icon"><i class="fi fi-rr-ban"></i></div>
                        <div>
                            <div class="stage-node-type">Fallback <span class="branch-badge bb-false ms-1">false</span></div>
                            <div class="stage-node-title">If Condition Not Met</div>
                        </div>
                    </div>
                    <div class="stage-node-body">
                        <div>
                            <label>Action</label>
                            <select class="form-select form-select-sm" id="falseTypeSelect">
                                <option value="skip">Skip (do nothing)</option>
                                <option value="move">Move to another stage</option>
                                <option value="notify">Notify assigned user</option>
                            </select>
                        </div>
                        <div id="falseMoveFields" class="mt-2" style="display:none;">
                            <div class="mb-2">
                                <label>Target Pipeline</label>
                                <select class="form-select form-select-sm" id="falsePipelineSelect">
                                    <option value="">- Select Pipeline -</option>
                                    @foreach($pipelines as $pipeline)
                                        <option value="{{ $pipeline->id }}">{{ $pipeline->name }}</option>
                                    @endforeach
                                </select>
                            </div>
                            <div>
                                <label>Target Stage</label>
                                <select class="form-select form-select-sm" id="falseStageSelect">
                                    <option value="">- Select Stage -</option>
                                </select>
                            </div>
                        </div>
                    </div>
                </div>
                <div class="stage-node-connector"></div>
                <div class="stage-node-plus"><i class="fi fi-rr-cross-small" style="font-size:.7rem;color:#a8000e;"></i></div>
            </div>
        </div>
    </div>
</div>
</form>

@include('admin.partials.stage_change_send_email_modal')
@include('admin.partials.stage_change_send_whatsapp_modal')
@include('admin.partials.stage_change_send_sms_modal')
@include('admin.partials.stage_change_reminder_modal')
@endsection

@push('scripts')
@if($errors->any())
<script>
document.addEventListener('DOMContentLoaded', function () {
    const messages = @json($errors->all());
    Swal.fire({
        icon: 'error',
        title: 'Validation Error',
        html: messages.map(m => `<div style="text-align:left;font-size:.85rem;padding:2px 0">• ${m}</div>`).join(''),
        confirmButtonColor: '#5955d1',
    });
    @if($errors->has('email_steps'))
    const emailToggle = document.getElementById('sendEmailToggle');
    if (emailToggle && !emailToggle.classList.contains('on')) {
        emailToggle.click();
    } else {
        const editBtn = document.getElementById('sendEmailEditBtn');
        if (editBtn) editBtn.click();
    }
    @endif
    @if($errors->has('sms_steps'))
    const smsToggle = document.getElementById('sendSmsToggle');
    if (smsToggle && !smsToggle.classList.contains('on')) {
        smsToggle.click();
    } else {
        const smsEditBtn = document.getElementById('sendSmsEditBtn');
        if (smsEditBtn) smsEditBtn.click();
    }
    @endif
});
</script>
@endif
@php
    $stageRuleSalesPipelines = $pipelines->map(function ($pipeline) {
        return [
            'id' => 'sales:' . $pipeline->id,
            'name' => $pipeline->name,
            'type' => 'sales',
            'stages' => $pipeline->stages->map(function ($stage) {
                return [
                    'id' => $stage->id,
                    'name' => $stage->name,
                ];
            })->values(),
        ];
    })->values();

    $stageRuleDataSourcePipelines = $dsPipelines->map(function ($pipeline) {
        return [
            'id' => 'datasource:' . $pipeline->id,
            'name' => $pipeline->name,
            'type' => 'datasource',
            'stages' => $pipeline->stages->map(function ($stage) {
                return [
                    'id' => $stage->id,
                    'name' => $stage->name,
                ];
            })->values(),
        ];
    })->values();

    $stageRuleTriggerPipelines = $stageRuleSalesPipelines->concat($stageRuleDataSourcePipelines)->values();
    $stageRuleActionPipelines = $pipelines->map(function ($pipeline) {
        return [
            'id' => $pipeline->id,
            'name' => $pipeline->name,
            'stages' => $pipeline->stages->map(function ($stage) {
                return [
                    'id' => $stage->id,
                    'name' => $stage->name,
                ];
            })->values(),
        ];
    })->values();
@endphp
<script>
(function () {
    const triggerPipelines = {{ Illuminate\Support\Js::from($stageRuleTriggerPipelines) }};
    const actionPipelines = {{ Illuminate\Support\Js::from($stageRuleActionPipelines) }};
    const defaultPipelineValue = {{ Illuminate\Support\Js::from($masterPipeline ? 'sales:' . $masterPipeline->id : null) }};
    const canvas = document.getElementById('stageCanvas');
    const label = document.getElementById('stageZoomLabel');
    const zoomIn = document.getElementById('stageZoomIn');
    const zoomOut = document.getElementById('stageZoomOut');
    const triggerPipelineSelect = document.getElementById('triggerPipelineSelect');
    const defaultPipelineNote = document.getElementById('defaultPipelineNote');
    const conditionStageSelect = document.getElementById('conditionStageSelect');
    const actionPipelineSelect = document.getElementById('actionPipelineSelect');
    const actionStageSelect = document.getElementById('actionStageSelect');
    let zoom = 1;

    function stagesForPipeline(pipelines, pipelineId) {
        const pipeline = pipelines.find((item) => String(item.id) === String(pipelineId));
        return pipeline ? pipeline.stages : [];
    }

    function populateStages(select, pipelineId, pipelines) {
        const stages = stagesForPipeline(pipelines, pipelineId);
        select.innerHTML = '<option value="">- Select Stage -</option>';
        stages.forEach((stage) => {
            select.add(new Option(stage.name, stage.id));
        });
        select.disabled = !pipelineId || stages.length === 0;
    }

    function syncConditionStages() {
        populateStages(conditionStageSelect, triggerPipelineSelect.value, triggerPipelines);
        defaultPipelineNote.classList.toggle('show', triggerPipelineSelect.value === defaultPipelineValue);
    }

    function nodeCenter(id) {
        const node = document.getElementById(id);
        const box = node ? node.querySelector('.stage-node-box') : null;
        if (!box) return null;

        const canvasRect = canvas.getBoundingClientRect();
        const boxRect = box.getBoundingClientRect();

        return {
            x: (boxRect.left - canvasRect.left) / zoom + (boxRect.width / zoom) / 2,
            y: (boxRect.top - canvasRect.top) / zoom + (boxRect.height / zoom) / 2,
            hw: (boxRect.width / zoom) / 2,
            hh: (boxRect.height / zoom) / 2
        };
    }

    function curve(x1, y1, x2, y2) {
        const cx = (x1 + x2) / 2;
        return `M${x1} ${y1} C${cx} ${y1},${cx} ${y2},${x2} ${y2}`;
    }

    function drawFlow() {
        const svg = document.getElementById('stageFlowSvg');
        svg.querySelectorAll('.flow-line,.flow-label').forEach((item) => item.remove());

        const trigger = nodeCenter('stageTriggerNode');
        const condition = nodeCenter('stageConditionNode');
        const action = nodeCenter('stageActionNode');
        const falseAction = nodeCenter('stageFalseNode');

        function line(x1, y1, x2, y2, className) {
            const path = document.createElementNS('http://www.w3.org/2000/svg', 'path');
            path.setAttribute('class', `flow-line ${className}`);
            path.setAttribute('d', curve(x1, y1, x2, y2));
            svg.appendChild(path);
        }

        function flowLabel(x, y, textValue, color) {
            const text = document.createElementNS('http://www.w3.org/2000/svg', 'foreignObject');
            text.setAttribute('class', 'flow-label');
            text.setAttribute('x', x - 18);
            text.setAttribute('y', y - 10);
            text.setAttribute('width', 40);
            text.setAttribute('height', 20);
            text.innerHTML = `<div xmlns="http://www.w3.org/1999/xhtml" style="font-size:.6rem;font-weight:700;color:${color};background:var(--bs-body-bg);border-radius:4px;padding:1px 5px;text-align:center;">${textValue}</div>`;
            svg.appendChild(text);
        }

        if (trigger && condition) {
            line(trigger.x + trigger.hw, trigger.y, condition.x - condition.hw, condition.y, 'flow-main');
        }

        if (condition && action) {
            const startY = condition.y - condition.hh * .35;
            line(condition.x + condition.hw, startY, action.x - action.hw, action.y, 'flow-true');
            flowLabel(condition.x + condition.hw + 22, startY - 6, 'true', '#1a7a30');
        }

        if (condition && falseAction) {
            const startY = condition.y + condition.hh * .35;
            line(condition.x + condition.hw, startY, falseAction.x - falseAction.hw, falseAction.y, 'flow-false');
            flowLabel(condition.x + condition.hw + 22, startY + 6, 'false', '#a8000e');
        }
    }

    function applyZoom(nextZoom) {
        zoom = Math.max(.4, Math.min(2, nextZoom));
        canvas.style.transform = `scale(${zoom})`;
        label.textContent = `${Math.round(zoom * 100)}%`;
        drawFlow();
    }

    zoomIn.addEventListener('click', () => applyZoom(zoom + .1));
    zoomOut.addEventListener('click', () => applyZoom(zoom - .1));
    triggerPipelineSelect.addEventListener('change', syncConditionStages);
    actionPipelineSelect.addEventListener('change', () => populateStages(actionStageSelect, actionPipelineSelect.value, actionPipelines));

    const sendEmailToggle = document.getElementById('sendEmailToggle');
    const sendEmailEditBtn = document.getElementById('sendEmailEditBtn');

    function openSendEmailModal() {
        const modal = new bootstrap.Modal(document.getElementById('sendEmailModal'));
        modal.show();
    }

    if (sendEmailToggle) {
        sendEmailToggle.addEventListener('click', function () {
            const isOn = this.classList.contains('on');
            const hiddenSendEmail = document.getElementById('hiddenSendEmail');
            if (!isOn) {
                this.classList.add('on');
                this.setAttribute('aria-label', 'Email enabled');
                document.getElementById('sendEmailActionRow').classList.add('active');
                sendEmailEditBtn.style.removeProperty('display');
                if (hiddenSendEmail) hiddenSendEmail.value = '1';
                openSendEmailModal();
            } else {
                this.classList.remove('on');
                this.setAttribute('aria-label', 'Email disabled');
                document.getElementById('sendEmailActionRow').classList.remove('active');
                sendEmailEditBtn.style.setProperty('display', 'none', 'important');
                if (hiddenSendEmail) hiddenSendEmail.value = '0';
            }
        });
    }

    if (sendEmailEditBtn) {
        sendEmailEditBtn.addEventListener('click', openSendEmailModal);
    }

    const sendWhatsappToggle = document.getElementById('sendWhatsappToggle');
    const sendWhatsappEditBtn = document.getElementById('sendWhatsappEditBtn');

    function openSendWhatsappModal() {
        new bootstrap.Modal(document.getElementById('sendWhatsappModal')).show();
    }

    if (sendWhatsappToggle) {
        sendWhatsappToggle.addEventListener('click', function () {
            const isOn = this.classList.contains('on');
            const hiddenWaApi = document.getElementById('hiddenWaApi');
            if (!isOn) {
                this.classList.add('on');
                document.getElementById('sendWhatsappActionRow').classList.add('active');
                sendWhatsappEditBtn.style.removeProperty('display');
                if (hiddenWaApi) hiddenWaApi.value = '1';
                openSendWhatsappModal();
            } else {
                this.classList.remove('on');
                document.getElementById('sendWhatsappActionRow').classList.remove('active');
                sendWhatsappEditBtn.style.setProperty('display', 'none', 'important');
                if (hiddenWaApi) hiddenWaApi.value = '0';
            }
        });
    }

    if (sendWhatsappEditBtn) {
        sendWhatsappEditBtn.addEventListener('click', openSendWhatsappModal);
    }

    const sendSmsToggle = document.getElementById('sendSmsToggle');
    const sendSmsEditBtn = document.getElementById('sendSmsEditBtn');

    function openSendSmsModal() {
        new bootstrap.Modal(document.getElementById('sendSmsModal')).show();
    }

    if (sendSmsToggle) {
        sendSmsToggle.addEventListener('click', function () {
            const isOn = this.classList.contains('on');
            const hiddenSms = document.getElementById('hiddenSms');
            if (!isOn) {
                this.classList.add('on');
                document.getElementById('sendSmsActionRow').classList.add('active');
                sendSmsEditBtn.style.removeProperty('display');
                if (hiddenSms) hiddenSms.value = '1';
                openSendSmsModal();
            } else {
                this.classList.remove('on');
                document.getElementById('sendSmsActionRow').classList.remove('active');
                sendSmsEditBtn.style.setProperty('display', 'none', 'important');
                if (hiddenSms) hiddenSms.value = '0';
            }
        });
    }

    if (sendSmsEditBtn) {
        sendSmsEditBtn.addEventListener('click', openSendSmsModal);
    }

    // Reminder Configuration (Today Only)
    const reminderConfigBtn = document.getElementById('reminderConfigBtn');
    const saveReminderConfigBtn = document.getElementById('saveReminderConfigBtn');
    window._reminderDetails = '';

    function openReminderModal() {
        document.getElementById('reminderDetails').value = window._reminderDetails || '';
        new bootstrap.Modal(document.getElementById('reminderModal')).show();
    }

    if (reminderConfigBtn) {
        reminderConfigBtn.addEventListener('click', openReminderModal);
    }

    if (saveReminderConfigBtn) {
        saveReminderConfigBtn.addEventListener('click', function () {
            window._reminderDetails = document.getElementById('reminderDetails').value || '';
            document.getElementById('hiddenReminderConfig').value = window._reminderDetails;
            bootstrap.Modal.getInstance(document.getElementById('reminderModal')).hide();
        });
    }

    document.querySelectorAll('.action-toggle').forEach(function (btn) {
        btn.addEventListener('click', function () {
            const row    = this.closest('.stage-action-row');
            const hidden = document.getElementById(this.dataset.hidden);
            const isOn   = this.classList.contains('on');
            const action = this.dataset.action;

            if (!isOn) {
                this.classList.add('on');
                if (row) row.classList.add('active');
                if (hidden) hidden.value = '1';

                // Show config button for reminder action
                if (action === 'reminder') {
                    const configBtn = document.getElementById('reminderConfigBtn');
                    if (configBtn) configBtn.style.removeProperty('display');
                }
            } else {
                this.classList.remove('on');
                if (row) row.classList.remove('active');
                if (hidden) hidden.value = '0';

                // Hide config button for reminder action
                if (action === 'reminder') {
                    const configBtn = document.getElementById('reminderConfigBtn');
                    if (configBtn) configBtn.style.setProperty('display', 'none', 'important');
                }
            }
        });
    });

    document.getElementById('ruleNameInput').addEventListener('input', function () {
        document.getElementById('hiddenName').value = this.value;
    });
    document.getElementById('ruleStatusSelect').addEventListener('change', function () {
        document.getElementById('hiddenStatus').value = this.value;
    });

    triggerPipelineSelect.addEventListener('change', function () {
        const val = this.value;
        const parts = val ? val.split(':') : [];
        document.getElementById('hiddenTriggerType').value       = parts[0] || '';
        document.getElementById('hiddenTriggerPipelineId').value = parts[1] || '';
    });
    conditionStageSelect.addEventListener('change', function () {
        document.getElementById('hiddenTriggerStageId').value = this.value;
    });
    actionPipelineSelect.addEventListener('change', function () {
        document.getElementById('hiddenMovePipelineId').value = this.value;
        populateStages(actionStageSelect, this.value, actionPipelines);
    });
    actionStageSelect.addEventListener('change', function () {
        document.getElementById('hiddenMoveStageId').value = this.value;
    });

    // Fallback (condition not met): what the rule really does is kept in the
    // hidden action_false_* inputs; these controls show and edit it.
    const falseTypeSelect     = document.getElementById('falseTypeSelect');
    const falseMoveFields     = document.getElementById('falseMoveFields');
    const falsePipelineSelect = document.getElementById('falsePipelineSelect');
    const falseStageSelect    = document.getElementById('falseStageSelect');

    function syncFalseMoveFields() {
        const isMove = falseTypeSelect.value === 'move';
        falseMoveFields.style.display = isMove ? '' : 'none';
        if (!isMove) {
            document.getElementById('hiddenFalsePipelineId').value = '';
            document.getElementById('hiddenFalseStageId').value = '';
        }
        drawFlow();
    }

    falseTypeSelect.addEventListener('change', function () {
        document.getElementById('hiddenFalseType').value = this.value;
        if (this.value === 'move') {
            document.getElementById('hiddenFalsePipelineId').value = falsePipelineSelect.value;
            document.getElementById('hiddenFalseStageId').value = falseStageSelect.value;
        }
        syncFalseMoveFields();
    });
    falsePipelineSelect.addEventListener('change', function () {
        document.getElementById('hiddenFalsePipelineId').value = this.value;
        document.getElementById('hiddenFalseStageId').value = '';
        populateStages(falseStageSelect, this.value, actionPipelines);
    });
    falseStageSelect.addEventListener('change', function () {
        document.getElementById('hiddenFalseStageId').value = this.value;
    });

    const actionLabelSelect = document.getElementById('actionLabelSelect');
    if (actionLabelSelect) {
        actionLabelSelect.addEventListener('change', function () {
            document.getElementById('hiddenLabelId').value = this.value;
        });
    }

    document.getElementById('stageRuleForm').addEventListener('submit', function (e) {
        const errors = [];

        const nameVal = document.getElementById('ruleNameInput').value.trim();
        if (!nameVal) {
            errors.push('Rule title is required.');
        }

        // A move with no target used to save as a rule that silently did nothing.
        if (document.getElementById('hiddenMoveLead').value === '1'
            && (!document.getElementById('hiddenMovePipelineId').value || !document.getElementById('hiddenMoveStageId').value)) {
            errors.push('Move Lead To Pipeline: choose the target pipeline and stage, or switch the action off.');
        }
        if (document.getElementById('hiddenFalseType').value === 'move'
            && (!document.getElementById('hiddenFalsePipelineId').value || !document.getElementById('hiddenFalseStageId').value)) {
            errors.push('If Condition Not Met: choose the pipeline and stage to move the lead to.');
        }

        const sendEmailOn = document.getElementById('sendEmailToggle').classList.contains('on');
        const emailSteps  = window._sendEmailSteps || [];

        if (sendEmailOn) {
            if (!emailSteps.length) {
                errors.push('At least one email step is required when Send Email is enabled.');
            } else {
                emailSteps.forEach(function (step, i) {
                    const num = i + 1;
                    if (step.delay_unit !== 'instant' && (step.delay_value === '' || step.delay_value === null || step.delay_value === undefined)) {
                        errors.push(`Email Step ${num}: Time delay value is required.`);
                    }
                    if (!step.email_template) {
                        errors.push(`Email Step ${num}: Email template is required.`);
                    }
                });
            }
        }

        const sendWaOn   = document.getElementById('sendWhatsappToggle').classList.contains('on');
        const waSteps    = window._sendWhatsappSteps || [];

        if (sendWaOn) {
            if (!waSteps.length) {
                errors.push('At least one WhatsApp step is required when WhatsApp API Automation is enabled.');
            } else {
                waSteps.forEach(function (step, i) {
                    const num = i + 1;
                    if (step.delay_unit !== 'instant' && (step.delay_value === '' || step.delay_value === null || step.delay_value === undefined)) {
                        errors.push(`WhatsApp Step ${num}: Time delay value is required.`);
                    }
                    if (!step.whatsapp_template) {
                        errors.push(`WhatsApp Step ${num}: WhatsApp template is required.`);
                    }
                });
            }
        }

        const sendSmsToggleEl = document.getElementById('sendSmsToggle');
        const sendSmsOn  = sendSmsToggleEl ? sendSmsToggleEl.classList.contains('on') : false;
        const smsSteps   = window._sendSmsSteps || [];

        if (sendSmsOn) {
            if (!smsSteps.length) {
                errors.push('At least one SMS step is required when SMS is enabled.');
            } else {
                smsSteps.forEach(function (step, i) {
                    const num = i + 1;
                    if (step.delay_unit !== 'instant' && (step.delay_value === '' || step.delay_value === null || step.delay_value === undefined)) {
                        errors.push(`SMS Step ${num}: Time delay value is required.`);
                    }
                    if (!step.sms_template) {
                        errors.push(`SMS Step ${num}: SMS template is required.`);
                    }
                });
            }
        }

        if (errors.length) {
            e.preventDefault();
            Swal.fire({
                icon: 'error',
                title: 'Validation Error',
                html: errors.map(m => `<div style="text-align:left;font-size:.85rem;padding:2px 0">• ${m}</div>`).join(''),
                confirmButtonColor: '#5955d1',
            }).then(function () {
                if (sendEmailOn && errors.some(m => m.includes('Email Step') || m.includes('email step'))) {
                    document.getElementById('sendEmailEditBtn')?.click();
                }
                if (sendWaOn && errors.some(m => m.includes('WhatsApp Step'))) {
                    document.getElementById('sendWhatsappEditBtn')?.click();
                }
                if (sendSmsOn && errors.some(m => m.includes('SMS Step'))) {
                    document.getElementById('sendSmsEditBtn')?.click();
                }
            });
            return;
        }

        const hiddenSendEmailField = document.getElementById('hiddenSendEmail');
        if (hiddenSendEmailField) hiddenSendEmailField.value = sendEmailOn ? '1' : '0';
        document.getElementById('hiddenEmailSteps').value    = JSON.stringify(emailSteps);

        const hiddenWaApiField = document.getElementById('hiddenWaApi');
        if (hiddenWaApiField) hiddenWaApiField.value = sendWaOn ? '1' : '0';
        document.getElementById('hiddenWhatsappSteps').value = JSON.stringify(waSteps);

        const hiddenSmsField = document.getElementById('hiddenSms');
        if (hiddenSmsField) hiddenSmsField.value = sendSmsOn ? '1' : '0';
        const hiddenSmsStepsField = document.getElementById('hiddenSmsSteps');
        if (hiddenSmsStepsField) hiddenSmsStepsField.value = JSON.stringify(smsSteps);
    });

    window.addEventListener('resize', drawFlow);
    window.addEventListener('load', () => {
        const triggerVal   = triggerPipelineSelect.value;
        const triggerParts = triggerVal ? triggerVal.split(':') : [];
        document.getElementById('hiddenTriggerType').value       = triggerParts[0] || '';
        document.getElementById('hiddenTriggerPipelineId').value = triggerParts[1] || '';

        if (actionPipelineSelect.value) {
            document.getElementById('hiddenMovePipelineId').value = actionPipelineSelect.value;
        }

        syncConditionStages();
        const hiddenTriggerStageId = document.getElementById('hiddenTriggerStageId');
        if (hiddenTriggerStageId && hiddenTriggerStageId.value) {
            conditionStageSelect.value = hiddenTriggerStageId.value;
        }

        populateStages(actionStageSelect, actionPipelineSelect.value, actionPipelines);
        const hiddenMoveStageId = document.getElementById('hiddenMoveStageId');
        if (hiddenMoveStageId && hiddenMoveStageId.value) {
            actionStageSelect.value = hiddenMoveStageId.value;
        }

        falseTypeSelect.value = document.getElementById('hiddenFalseType').value || 'skip';
        falsePipelineSelect.value = document.getElementById('hiddenFalsePipelineId').value;
        populateStages(falseStageSelect, falsePipelineSelect.value, actionPipelines);
        falseStageSelect.value = document.getElementById('hiddenFalseStageId').value;
        syncFalseMoveFields();

        const hiddenLabelId = document.getElementById('hiddenLabelId');
        if (hiddenLabelId && hiddenLabelId.value && actionLabelSelect) {
            actionLabelSelect.value = hiddenLabelId.value;
        }

        document.querySelectorAll('.action-toggle').forEach(function (btn) {
            const hidden = document.getElementById(btn.dataset.hidden);
            if (hidden && hidden.value === '1') {
                btn.classList.add('on');
                const row = btn.closest('.stage-action-row');
                if (row) row.classList.add('active');
            }
        });

        const hiddenSendEmail = document.getElementById('hiddenSendEmail');
        // Toggle state must follow the saved action flag only — not the mere presence of
        // steps — otherwise turning the action off never sticks (lingering steps re-enable it).
        const emailEnabled    = hiddenSendEmail && hiddenSendEmail.value === '1';

        if (emailEnabled) {
            if (hiddenSendEmail) hiddenSendEmail.value = '1';
            if (sendEmailToggle && !sendEmailToggle.classList.contains('on')) {
                sendEmailToggle.classList.add('on');
                sendEmailToggle.setAttribute('aria-label', 'Email enabled');
                const row = document.getElementById('sendEmailActionRow');
                if (row) row.classList.add('active');
            }
            if (sendEmailEditBtn) sendEmailEditBtn.style.removeProperty('display');
        }

        const hiddenWaApi   = document.getElementById('hiddenWaApi');
        const waEnabled     = hiddenWaApi && hiddenWaApi.value === '1';

        if (waEnabled) {
            if (hiddenWaApi) hiddenWaApi.value = '1';
            if (sendWhatsappToggle && !sendWhatsappToggle.classList.contains('on')) {
                sendWhatsappToggle.classList.add('on');
                const row = document.getElementById('sendWhatsappActionRow');
                if (row) row.classList.add('active');
            }
            if (sendWhatsappEditBtn) sendWhatsappEditBtn.style.removeProperty('display');
        }

        const hiddenSms     = document.getElementById('hiddenSms');
        const smsEnabled    = hiddenSms && hiddenSms.value === '1';

        if (smsEnabled) {
            if (hiddenSms) hiddenSms.value = '1';
            if (sendSmsToggle && !sendSmsToggle.classList.contains('on')) {
                sendSmsToggle.classList.add('on');
                const row = document.getElementById('sendSmsActionRow');
                if (row) row.classList.add('active');
            }
            if (sendSmsEditBtn) sendSmsEditBtn.style.removeProperty('display');
        }

        const hiddenReminderConfig = document.getElementById('hiddenReminderConfig');
        if (hiddenReminderConfig && hiddenReminderConfig.value) {
            window._reminderDetails = hiddenReminderConfig.value;
            const reminderToggle = document.querySelector('[data-action="reminder"]');
            if (reminderToggle && reminderToggle.classList.contains('on')) {
                const reminderConfigBtn = document.getElementById('reminderConfigBtn');
                if (reminderConfigBtn) reminderConfigBtn.style.removeProperty('display');
            }
        }

        setTimeout(drawFlow, 120);
    });
})();
</script>
@endpush
