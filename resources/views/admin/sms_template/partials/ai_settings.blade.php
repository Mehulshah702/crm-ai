{{--
    "AI replies by SMS": what the AI may do in the lead panel's Messenger tab (Setu-SMS). Shown on the SMS Template list when the Setu-SMS link is set up.
    $ai = ['settings' => SmsAiSettings, 'library' => number of templates the AI may send, 'configured' => AI_REPLY_ENABLED, 'recent' => latest events, 'titles' => lead id => title]
--}}
@php
    $s = $ai['settings'];
    $outcomeText = function ($o) {
        if ($o === 'sent') { return ['Replied', 'success']; }
        if ($o === 'pending') { return ['Waiting', 'info']; }
        if ($o === 'failed') { return ['Failed', 'danger']; }
        $why = [
            'auto_off' => 'Auto-reply was off', 'ai_not_configured' => 'AI not set up on the server', 'link_off' => 'Setu-SMS link off', 'lead_gone' => 'Lead deleted',
            'ai_off' => "AI is off for this lead", 'opted_out' => 'Customer texted STOP', 'newer_message' => 'A newer text came in', 'human_replied' => 'A person had replied',
            'daily_cap' => 'Daily limit for this customer', 'no_templates' => 'No AI-sendable template', 'no_match' => 'No template fitted', 'empty_template' => 'Template empty for this lead',
        ];
        $key = (string) \Illuminate\Support\Str::after((string) $o, 'skipped:');

        return [$why[$key] ?? ('Not sent: '.$key), 'secondary'];
    };
@endphp
<div class="card overflow-hidden mb-3">
    <div class="card-header d-flex align-items-center justify-content-between">
        <h6 class="card-title mb-0"><i class="fi fi-rr-magic-wand me-1"></i> AI replies by SMS <span class="text-muted fw-normal small">· Messenger tab (Setu-SMS)</span></h6>
        <button class="btn btn-sm btn-light" type="button" data-bs-toggle="collapse" data-bs-target="#aiSmsBody">Show / hide</button>
    </div>
    <div class="collapse {{ $s->exists ? '' : 'show' }}" id="aiSmsBody">
        <div class="card-body">
            @unless ($ai['configured'])
                <div class="alert alert-warning py-2 small">AI is not set up on this server (<code>AI_REPLY_ENABLED</code> and the <code>AI_REPLY_*</code> settings in <code>.env</code>), so the AI draft and the auto-reply cannot run yet.</div>
            @endunless
            <form method="POST" action="{{ route('admin.sms-template.ai-settings') }}">
                @csrf
                <div class="row g-3">
                    <div class="col-lg-6">
                        <div class="form-check form-switch mb-1">
                            <input class="form-check-input" type="checkbox" role="switch" id="aiDraft" name="draft_enabled" value="1" @checked(old('draft_enabled', $s->draft_enabled))>
                            <label class="form-check-label fw-semibold" for="aiDraft">AI draft button</label>
                        </div>
                        <div class="text-muted small mb-3">In a lead's Messenger tab the AI writes a short SMS into the box; a person reads, edits and sends it. Nothing is sent by itself.</div>

                        <div class="form-check form-switch mb-1">
                            <input class="form-check-input" type="checkbox" role="switch" id="aiAuto" name="auto_reply" value="1" @checked(old('auto_reply', $s->auto_reply))>
                            <label class="form-check-label fw-semibold" for="aiAuto">Answer customers' texts automatically</label>
                        </div>
                        <div class="text-muted small">When a customer texts a lead, the AI picks <b>one of your approved templates</b> that fits and sends it from the employee's phone. It never writes text of its own.
                            Only templates whose provider is <b>{{ \App\SetuSms\SetuSms::PROVIDER }}</b> can be sent
                            (<b>{{ $ai['library'] }}</b> now). It does nothing for a lead whose AI switch is off, a customer who texted STOP, or when a person has just replied.
                            It uses the employee's own SIM and airtime, so keep the limits low.</div>
                    </div>
                    <div class="col-lg-6">
                        <div class="row g-2">
                            <div class="col-sm-4">
                                <label class="form-label small text-muted fw-bold">Most per customer / day</label>
                                <input type="number" class="form-control form-control-sm" name="auto_max_per_day" min="0" max="10" value="{{ old('auto_max_per_day', $s->auto_max_per_day) }}">
                            </div>
                            <div class="col-sm-4">
                                <label class="form-label small text-muted fw-bold">Wait before replying (sec)</label>
                                <input type="number" class="form-control form-control-sm" name="auto_delay_seconds" min="10" max="900" value="{{ old('auto_delay_seconds', $s->auto_delay_seconds) }}">
                            </div>
                            <div class="col-sm-4">
                                <label class="form-label small text-muted fw-bold">Quiet after a person's SMS (min)</label>
                                <input type="number" class="form-control form-control-sm" name="human_cooldown_minutes" min="0" max="1440" value="{{ old('human_cooldown_minutes', $s->human_cooldown_minutes) }}">
                            </div>
                            <div class="col-12">
                                <label class="form-label small text-muted fw-bold mt-1">Instructions for the AI <span class="fw-normal">(optional)</span></label>
                                <textarea class="form-control form-control-sm" name="instructions" rows="3" maxlength="2000" placeholder="e.g. Never send a price template to a customer who has not told us their crop.">{{ old('instructions', $s->instructions) }}</textarea>
                            </div>
                        </div>
                    </div>
                </div>
                @can('sms.edit')
                    <div class="text-end mt-3"><button type="submit" class="btn btn-primary btn-sm">Save</button></div>
                @endcan
            </form>

            @if ($ai['recent']->isNotEmpty())
                <hr>
                <div class="small fw-bold text-muted mb-1">What the AI did with the latest texts</div>
                <div class="table-responsive">
                    <table class="table table-sm align-middle mb-0">
                        <tbody>
                            @foreach ($ai['recent'] as $ev)
                                @php([$label, $tone] = $outcomeText($ev->ai_outcome))
                                <tr>
                                    <td class="text-muted small" style="white-space:nowrap;">{{ $ev->created_at->diffForHumans() }}</td>
                                    <td class="small">{{ $ai['titles'][$ev->lead_id] ?? ('Lead #'.$ev->lead_id) }} <span class="text-muted">{{ $ev->phone }}</span></td>
                                    <td><span class="badge bg-{{ $tone }}-subtle text-{{ $tone }}">{{ $label }}</span></td>
                                    <td class="text-muted small">{{ $ev->ai_detail }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </div>
    </div>
</div>
