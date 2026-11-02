{{--
    Kommo-style advanced search for the pipeline page (board + list).
    Opened from the search box. Applied values travel with every board/list/
    select-all/export request through leadQueryParams() → App\SetuUi\Search\LeadSearch.
    Included by resources/views/admin/pipeline/index.blade.php (install-setu-ui.php).
--}}
@if (isset($pipeline) && $pipeline)
@php
    $sxUsers = ($users ?? collect())->sortBy('name');
    $sxCanCards = auth()->user()->can('pipeline.manage') || auth()->user()->can('pipeline.edit');
    // lead count per tag in this pipeline (Kommo shows it beside each tag)
    $sxTagCounts = \Illuminate\Support\Facades\DB::table('taggables')->join('leads', 'leads.id', '=', 'taggables.taggable_id')
        ->where('taggables.taggable_type', \App\Models\Lead::class)->where('leads.pipeline_id', $pipeline->id)->whereNull('leads.deleted_at')
        ->groupBy('taggables.tag_id')->selectRaw('taggables.tag_id, COUNT(*) n')->pluck('n', 'tag_id');
    $sxDates = ['' => 'Any time', 'today' => 'Today', 'yesterday' => 'Yesterday', 'week' => 'This week', 'last_week' => 'Last week',
                'month' => 'This month', 'last_month' => 'Last month', '7d' => 'Last 7 days', '30d' => 'Last 30 days', 'custom' => 'Custom range…'];
@endphp
<div id="suiSearch" class="sx-panel" hidden
     data-pipeline="{{ $pipeline->id }}"
     data-ids-url="{{ url('pipelines/'.$pipeline->id.'/lead-ids') }}"
     data-searches-url="{{ route('setu-ui.searches') }}"
     data-card-url="{{ route('setu-ui.card-layout', $pipeline->id) }}"
     data-can-cards="{{ $sxCanCards ? 1 : 0 }}"
     data-me="{{ auth()->id() }}"
     role="dialog" aria-label="Search and filter leads">
    <div class="sx-side">
        <div class="sx-side-title">Quick filters</div>
        <button type="button" class="sx-preset" data-preset="">All leads</button>
        <button type="button" class="sx-preset" data-preset="mine">My leads</button>
        <button type="button" class="sx-preset" data-preset="open">Open leads</button>
        <button type="button" class="sx-preset" data-preset="won">Won</button>
        <button type="button" class="sx-preset" data-preset="lost">Lost</button>
        <button type="button" class="sx-preset" data-preset="no_tasks">Without tasks</button>
        <button type="button" class="sx-preset" data-preset="overdue">Overdue tasks</button>
        <button type="button" class="sx-preset" data-preset="today">Tasks for today</button>
        <button type="button" class="sx-preset" data-preset="whatsapp">Came from WhatsApp</button>
        <button type="button" class="sx-preset" data-preset="unassigned">Unassigned</button>
        <div class="sx-side-title mt-3">Saved searches</div>
        <div id="sxSaved" class="sx-saved"><span class="sx-empty">None yet. Set filters and press <b>Save search</b>.</span></div>
    </div>

    <form class="sx-main" id="sxForm" autocomplete="off" onsubmit="return false">
        <div class="sx-grid">
            <div class="sx-field">
                <label>Created</label>
                <select class="form-select form-select-sm" name="x_created" data-date="created">
                    @foreach ($sxDates as $k => $v)<option value="{{ $k }}">{{ $v }}</option>@endforeach
                </select>
                <div class="sx-range" data-range="created" hidden>
                    <input type="date" class="form-control form-control-sm" name="x_created_from" aria-label="Created from">
                    <span>to</span>
                    <input type="date" class="form-control form-control-sm" name="x_created_to" aria-label="Created to">
                </div>
            </div>
            <div class="sx-field">
                <label>Last updated</label>
                <select class="form-select form-select-sm" name="x_updated" data-date="updated">
                    @foreach ($sxDates as $k => $v)<option value="{{ $k }}">{{ $v }}</option>@endforeach
                </select>
                <div class="sx-range" data-range="updated" hidden>
                    <input type="date" class="form-control form-control-sm" name="x_updated_from" aria-label="Updated from">
                    <span>to</span>
                    <input type="date" class="form-control form-control-sm" name="x_updated_to" aria-label="Updated to">
                </div>
            </div>

            <div class="sx-field sx-wide">
                <label>Stages</label>
                <div class="sx-chips" data-multi="x_stages">
                    @foreach ($pipeline->stages as $st)
                        <button type="button" class="sx-chip" data-value="{{ $st->id }}">{{ $st->name }}</button>
                    @endforeach
                </div>
            </div>

            <div class="sx-field">
                <label>Responsible user</label>
                <select class="form-select form-select-sm sx-select2" name="x_users" multiple data-placeholder="Anyone">
                    @foreach ($sxUsers as $u)<option value="{{ $u->id }}">{{ $u->name }}</option>@endforeach
                </select>
            </div>
            <div class="sx-field">
                <label>Tasks</label>
                <select class="form-select form-select-sm" name="x_tasks">
                    <option value="">Any</option>
                    <option value="none">No open tasks</option>
                    <option value="any">Has open tasks</option>
                    <option value="overdue">Overdue</option>
                    <option value="today">Due today</option>
                    <option value="tomorrow">Due tomorrow</option>
                    <option value="week">Due this week</option>
                </select>
            </div>

            <div class="sx-field sx-field-tags">
                <label class="d-flex align-items-center">Tags
                    <span class="sx-toggle ms-auto" role="group" aria-label="Tag match">
                        <button type="button" class="is-on" data-tagmode="any">Any</button><button type="button" data-tagmode="all">All</button>
                    </span>
                </label>
                <select class="form-select form-select-sm sx-select2" name="x_tags" multiple data-placeholder="Any tag">
                    @foreach (($tags ?? collect())->sortBy('name') as $t)<option value="{{ $t->id }}" data-color="{{ $t->color }}" data-count="{{ $sxTagCounts[$t->id] ?? 0 }}">{{ $t->name }}</option>@endforeach
                </select>
                <label class="sx-check"><input type="checkbox" name="x_no_tags" value="1"> Only leads without tags</label>
            </div>
            <div class="sx-field">
                <label>Sale value (₹)</label>
                <div class="sx-range">
                    <input type="number" min="0" class="form-control form-control-sm" name="x_value_min" placeholder="From">
                    <span>to</span>
                    <input type="number" min="0" class="form-control form-control-sm" name="x_value_max" placeholder="To">
                </div>
            </div>

            <div class="sx-field">
                <label>Priority</label>
                <div class="sx-chips" data-multi="x_priority">
                    @foreach (['urgent_high' => 'Urgent', 'very_high' => 'Very high', 'high' => 'High', 'medium' => 'Medium', 'low' => 'Low', 'very_low' => 'Very low'] as $k => $v)
                        <button type="button" class="sx-chip" data-value="{{ $k }}">{{ $v }}</button>
                    @endforeach
                </div>
            </div>
            <div class="sx-field">
                <label>Lead status</label>
                <div class="sx-chips" data-multi="x_status">
                    <button type="button" class="sx-chip" data-value="open">Open</button>
                    <button type="button" class="sx-chip" data-value="won">Won</button>
                    <button type="button" class="sx-chip" data-value="lost">Lost</button>
                </div>
            </div>

            <div class="sx-field">
                <label>Source</label>
                <select class="form-select form-select-sm sx-select2" name="x_sources" multiple data-placeholder="Any source">
                    @foreach (($sources ?? collect()) as $s)<option value="{{ $s->id }}">{{ $s->name }}</option>@endforeach
                </select>
            </div>
            <div class="sx-field">
                <label>Contact type</label>
                <select class="form-select form-select-sm sx-select2" name="x_contact_types" multiple data-placeholder="Any type">
                    @foreach (($contact_types ?? collect()) as $ct)<option value="{{ $ct->id }}">{{ $ct->name }}</option>@endforeach
                </select>
            </div>

            <div class="sx-section sx-wide">Contact and company</div>
            <div class="sx-field"><label>Contact name</label><input class="form-control form-control-sm" name="x_contact" placeholder="Any"></div>
            <div class="sx-field"><label>Phone number</label><input class="form-control form-control-sm" name="x_phone" inputmode="tel" placeholder="Any part of the number"></div>
            <div class="sx-field"><label>Email</label><input class="form-control form-control-sm" name="x_email" placeholder="Any"></div>
            <div class="sx-field"><label>Company</label><input class="form-control form-control-sm" name="x_company" placeholder="Any"></div>
            <div class="sx-field"><label>City</label><input class="form-control form-control-sm" name="x_city" placeholder="Any"></div>
            <div class="sx-field"><label>State</label><input class="form-control form-control-sm" name="x_state" placeholder="Any"></div>
            <div class="sx-field"><label>District</label><input class="form-control form-control-sm" name="x_district" placeholder="Any"></div>
            <div class="sx-field"><label>Zip code</label><input class="form-control form-control-sm" name="x_zip" placeholder="Any"></div>
        </div>

        <div class="sx-foot">
            <button type="button" class="btn btn-sm btn-link px-0" id="sxMore" title="Country, taluka, transport, branding, destination">More contact filters</button>
            <span class="sx-count" id="sxCount" aria-live="polite"></span>
            <button type="button" class="btn btn-sm btn-light border ms-auto" id="sxReset">Reset</button>
            <button type="button" class="btn btn-sm btn-light border" id="sxSave">Save search</button>
            <button type="button" class="btn btn-sm btn-primary" id="sxApply">Apply</button>
        </div>
    </form>
</div>

<div class="sx-chipbar" id="sxChipbar" hidden>
    <span class="sx-chipbar-count" id="sxChipCount"></span>
    <span id="sxChipList"></span>
    <button type="button" class="sx-chipbar-clear" id="sxClearAll">Clear all</button>
    @if (Route::has('walite.broadcasts.create') && auth()->user()->can('pipeline.view'))
        <a class="sx-chipbar-action" id="sxBroadcast" data-href="{{ route('walite.broadcasts.create', ['pipeline_id' => $pipeline->id]) }}" href="#"><i class="fab fa-whatsapp"></i> WhatsApp broadcast to these leads</a>
    @endif
</div>

{{-- Board card fields (Kommo: what a lead card shows in the pipeline) --}}
@if ($sxCanCards)
<div class="modal fade" id="suiCardModal" tabindex="-1" aria-labelledby="suiCardTitle" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-lg modal-dialog-scrollable">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title" id="suiCardTitle">Card fields</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <p class="text-muted small mb-3">Choose what each lead card on the board shows, and in what order. Drag to reorder. The lead name is always shown.</p>
                <div class="d-flex align-items-center gap-2 mb-3">
                    <label class="small fw-bold mb-0" for="cfScope">Apply to</label>
                    <select class="form-select form-select-sm" id="cfScope" style="max-width:280px"></select>
                    <label class="sx-check ms-2 mb-0" id="cfInheritWrap" hidden><input type="checkbox" id="cfInherit"> Same as all stages</label>
                </div>
                <div class="cf-wrap">
                    <ul class="cf-list" id="cfList" aria-label="Card fields"></ul>
                    <div class="cf-preview">
                        <div class="cf-preview-label">Preview</div>
                        <div class="cf-card" id="cfPreview"></div>
                    </div>
                </div>
            </div>
            <div class="modal-footer">
                <span class="me-auto small text-muted" id="cfStatus"></span>
                <button type="button" class="btn btn-light border" data-bs-dismiss="modal">Cancel</button>
                <button type="button" class="btn btn-primary" id="cfSave">Save</button>
            </div>
        </div>
    </div>
</div>
@endif
@endif
