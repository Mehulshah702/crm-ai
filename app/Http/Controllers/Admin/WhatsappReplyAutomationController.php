<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\DataSourcePipeline;
use App\Models\DataSourceStage;
use App\Models\Pipeline;
use App\Models\PiplelineStages;
use App\Models\WhatsappApiTemplate;
use App\Models\WhatsAppAccount;
use App\Models\WhatsappReplyAutomation;
use App\Models\WhatsappReplyAutomationLog;
use App\Models\WhatsappReplyMessage;
use App\Models\WhatsappReplyRule;
use App\Models\WhatsappReplyRuleStep;
use App\Services\WhatsappApiService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Reply Automation — the conversation side of WhatsApp.
 *
 * Stage Change Rules answer "the lead moved, send something". This answers "the
 * customer said something, send something back", which is why it is a separate
 * module rather than another action on a stage rule: the trigger is an inbound
 * message and the configuration is a set of branches over what they wrote.
 */
class WhatsappReplyAutomationController extends Controller
{
    private function adminId(): int
    {
        $user = auth()->user();
        return $user->admin_id ?? $user->id;
    }

    public function index()
    {
        $adminId = $this->adminId();

        $automations = WhatsappReplyAutomation::with([
                'rules.replyTemplate', 'rules.replyMessage', 'activeRules',
                'triggerTemplate', 'fallbackTemplate', 'fallbackMessage',
            ])
            ->where('admin_id', $adminId)
            ->latest()
            ->get();

        // An AI rule has no branches of its own — it answers from the library, so
        // the card describes the library rather than counting branches that will
        // never exist.
        $libraryCounts = [
            'messages'  => WhatsappReplyMessage::where('admin_id', $adminId)->forChannel()->count(),
            'templates' => WhatsappApiTemplate::where('admin_id', $adminId)->count(),
        ];
        $defaultMessage = WhatsappReplyMessage::defaultFor($adminId);

        // Headline counts for the last 24 hours, so the page shows whether the
        // automations are actually answering anyone.
        $recentLogs = WhatsappReplyAutomationLog::where('admin_id', $adminId)
            ->where('created_at', '>=', now()->subDay())
            ->get();

        $stats = [
            // Several rules can answer one reply, so a row count would overstate
            // how many customers actually wrote in — count the messages instead.
            'replies_handled' => $recentLogs->pluck('whatsapp_message_id')->unique()->count(),
            'answers_sent'    => $recentLogs->whereIn('status', ['sent', 'queued'])->count(),
            'unmatched'       => $recentLogs->where('matched_by', 'none')->count(),
        ];

        $hasWhatsappAccount = WhatsAppAccount::where('admin_id', $adminId)
            ->where('is_active', true)
            ->exists();

        return view('admin.reply_automation.index', compact(
            'automations', 'stats', 'hasWhatsappAccount', 'libraryCounts', 'defaultMessage'
        ));
    }

    public function create()
    {
        return view('admin.reply_automation.create', $this->formData());
    }

    public function store(Request $request)
    {
        $this->validateRequest($request);

        if ($redirect = $this->assertWhatsappAccount()) {
            return $redirect;
        }

        $automation = DB::transaction(function () use ($request) {
            $automation = WhatsappReplyAutomation::create($this->automationAttributes($request) + [
                'admin_id' => $this->adminId(),
                'channel'  => 'whatsapp',
            ]);

            $this->syncRules($automation, $request->reply_rules);

            return $automation;
        });

        return redirect()->route('admin.reply-automations.index')
            ->with('success', "Reply automation \"{$automation->name}\" created.");
    }

    public function edit(WhatsappReplyAutomation $replyAutomation)
    {
        abort_if($replyAutomation->admin_id !== $this->adminId(), 403);

        return view('admin.reply_automation.create', $this->formData() + [
            'automation' => $replyAutomation->load('rules.steps'),
        ]);
    }

    public function update(Request $request, WhatsappReplyAutomation $replyAutomation)
    {
        abort_if($replyAutomation->admin_id !== $this->adminId(), 403);

        $this->validateRequest($request);

        if ($redirect = $this->assertWhatsappAccount()) {
            return $redirect;
        }

        DB::transaction(function () use ($request, $replyAutomation) {
            $replyAutomation->update($this->automationAttributes($request));
            $this->syncRules($replyAutomation, $request->reply_rules);
        });

        return redirect()->route('admin.reply-automations.index')
            ->with('success', "Reply automation \"{$replyAutomation->name}\" updated.");
    }

    public function toggleStatus(WhatsappReplyAutomation $replyAutomation)
    {
        abort_if($replyAutomation->admin_id !== $this->adminId(), 403);

        $replyAutomation->status = $replyAutomation->status === 'active' ? 'draft' : 'active';
        $replyAutomation->save();

        return response()->json(['status' => $replyAutomation->status]);
    }

    public function destroy(WhatsappReplyAutomation $replyAutomation)
    {
        abort_if($replyAutomation->admin_id !== $this->adminId(), 403);

        DB::transaction(function () use ($replyAutomation) {
            WhatsappReplyRuleStep::whereIn('whatsapp_reply_rule_id', $replyAutomation->rules()->pluck('id'))->delete();
            $replyAutomation->rules()->delete();
            // Logs deliberately survive: they are the record of what was sent to
            // real customers, and deleting the rule does not un-send it.
            $replyAutomation->logs()->update(['whatsapp_reply_automation_id' => null]);
            $replyAutomation->delete();
        });

        if (request()->wantsJson()) {
            return response()->json(['success' => true]);
        }

        return redirect()->route('admin.reply-automations.index')
            ->with('success', 'Reply automation deleted.');
    }

    /**
     * Recent decisions, newest first — what customers wrote, which branch caught
     * it, and what went out. This is the page to open when a rule "isn't
     * working": an unmatched reply here is a keyword to add.
     */
    public function logs(Request $request)
    {
        $adminId = $this->adminId();

        $logs = WhatsappReplyAutomationLog::with(['automation', 'rule', 'step'])
            ->where('admin_id', $adminId)
            ->when($request->automation, fn ($q) => $q->where('whatsapp_reply_automation_id', $request->automation))
            ->when($request->status, fn ($q) => $q->where('status', $request->status))
            ->latest()
            ->paginate(50)
            ->withQueryString();

        $automations = WhatsappReplyAutomation::where('admin_id', $adminId)
            ->orderBy('name')
            ->get(['id', 'name']);

        return view('admin.reply_automation.logs', compact('logs', 'automations'));
    }

    /**
     * Upload a header image for a media-header template.
     *
     * Meta fetches the media itself when the message is sent, so the file has to
     * be publicly reachable — hence public/ rather than storage/, matching the
     * bulk composer and the stage rules.
     */
    public function whatsappMediaUpload(Request $request)
    {
        $request->validate([
            'file' => 'required|file|image|mimes:jpg,jpeg,png|max:5120',
        ], [
            'file.mimes' => 'WhatsApp image headers accept JPG and PNG files only.',
            'file.max'   => 'The image must be 5 MB or smaller.',
        ]);

        $file    = $request->file('file');
        $destDir = public_path('whatsapp-media');

        if (! file_exists($destDir)) {
            mkdir($destDir, 0755, true);
        }

        $origName = $file->getClientOriginalName();
        $fileName = time() . '_' . mt_rand(1000, 9999) . '_' . preg_replace('/[^a-zA-Z0-9._-]/', '_', $origName);
        $file->move($destDir, $fileName);

        return response()->json([
            'url'  => asset('whatsapp-media/' . $fileName),
            'name' => $origName,
        ]);
    }

    /**
     * Upload the image or PDF a library message attaches, capped at 2 MB —
     * the same limit the 24-hour chat composer enforces, since both end up
     * sent through the same free-form session message.
     */
    public function messageMediaUpload(Request $request)
    {
        $request->validate([
            'file' => 'required|file|mimes:jpg,jpeg,png,pdf|max:2048',
        ], [
            'file.mimes' => 'WhatsApp accepts JPG, PNG images or PDF documents only.',
            'file.max'   => 'The file must be 2 MB or smaller.',
        ]);

        $file    = $request->file('file');
        $destDir = public_path('whatsapp-media');

        if (! file_exists($destDir)) {
            mkdir($destDir, 0755, true);
        }

        $origName = $file->getClientOriginalName();
        $fileName = time() . '_' . mt_rand(1000, 9999) . '_' . preg_replace('/[^a-zA-Z0-9._-]/', '_', $origName);
        $file->move($destDir, $fileName);

        $isPdf = strtolower($file->getClientOriginalExtension()) === 'pdf'
            || $file->getClientMimeType() === 'application/pdf';

        return response()->json([
            'url'  => asset('whatsapp-media/' . $fileName),
            'name' => $origName,
            'type' => $isPdf ? 'document' : 'image',
        ]);
    }

    /* ═══════════════ shared message library ═══════════════
     *
     * One place to write the answers, so the same wording is not re-typed into
     * every rule and left to drift. Approved WhatsApp templates are the other
     * half of the library, but MSG91 owns those, so they are listed read-only
     * alongside rather than copied in.
     */

    public function messages()
    {
        $adminId = $this->adminId();

        // The uses are loaded, not counted: a card that only says "used by 1"
        // leaves the user hunting for the rule holding it.
        $messages = WhatsappReplyMessage::with(['rules.automation', 'fallbackFor'])
            ->where('admin_id', $adminId)
            ->forChannel()
            ->orderBy('name')
            ->get();

        $parser    = new WhatsappApiService('', '');
        $templates = WhatsappApiTemplate::where('admin_id', $adminId)
            ->orderBy('name')
            ->get()
            ->map(function ($t) use ($parser) {
                $components = is_array($t->template_components) ? $t->template_components : [];

                return [
                    'id'            => $t->id,
                    'name'          => $t->name,
                    'template_name' => $t->template_name,
                    'header_format' => $components ? $parser->headerMediaFormat($components) : null,
                    'preview'       => $components ? $parser->renderBody($components) : '',
                    'ai_hint'       => $t->ai_hint,
                ];
            });

        return view('admin.reply_automation.messages', compact('messages', 'templates'));
    }

    /**
     * Create one message, or several in one go.
     *
     * The library page posts messages[] so a whole set can be written in a single
     * sitting; the rule builder's inline "+ New" posts a single flat message and
     * wants it back as JSON. Both land here.
     */
    public function storeMessage(Request $request)
    {
        if (is_array($request->messages)) {
            return $this->storeManyMessages($request);
        }

        $data = $request->validate([
            'name'       => 'required|string|max:255',
            'body'       => ['required_without:media_url', 'nullable', 'string', 'max:4000'],
            'ai_hint'    => 'nullable|string|max:500',
            'media_type' => 'nullable|in:image,document',
            'media_url'  => 'nullable|url|max:2048',
            'media_name' => 'nullable|string|max:255',
        ], [
            'name.required'         => 'Give the message a short name so you can find it later.',
            'body.required_without' => 'Write the message or attach a file.',
            'media_url.url'         => 'Paste a full link, starting with https://.',
        ]);

        $message = WhatsappReplyMessage::create([
            'admin_id' => $this->adminId(),
            'channel'  => WhatsappReplyMessage::CHANNEL_WHATSAPP,
            'name'     => $data['name'],
            'body'     => trim((string) ($data['body'] ?? '')),
            'ai_hint'  => $data['ai_hint'] ?? null,
        ] + $this->mediaFieldsFromArray($data));

        // The rule builder creates messages inline and needs the new row back to
        // select it without a reload.
        if ($request->wantsJson()) {
            return response()->json([
                'id'         => $message->id,
                'name'       => $message->name,
                'body'       => $message->body,
                'preview'    => $message->preview(),
                'media_type' => $message->media_type,
                'media_url'  => $message->media_url,
                'media_name' => $message->media_name,
            ]);
        }

        return redirect()->route('admin.reply-automations.messages')
            ->with('success', "Message \"{$message->name}\" saved.");
    }

    /**
     * The media_type/media_url/media_name triple, normalised: all three or
     * none. An attachment is only as real as its URL — a type or name left
     * over from a removed attachment must not be saved on its own.
     */
    private function mediaFieldsFromArray(array $row): array
    {
        $url = trim((string) ($row['media_url'] ?? ''));
        if ($url === '') {
            return ['media_type' => null, 'media_url' => null, 'media_name' => null];
        }

        return [
            'media_type' => ($row['media_type'] ?? '') === 'document' ? 'document' : 'image',
            'media_url'  => $url,
            'media_name' => $this->nullIfBlank($row['media_name'] ?? null),
        ];
    }

    /**
     * Several messages from one submission.
     *
     * Rows are numbered in the error messages, because "the message is required"
     * is useless when five of them are on screen. Written in a transaction so a
     * bad row cannot leave half a batch behind.
     */
    private function storeManyMessages(Request $request)
    {
        $rows = array_values(array_filter($request->messages, function ($row) {
            // A row the user added and left completely blank is not an error,
            // it is just an unused row.
            return trim((string) ($row['name'] ?? '')) !== ''
                || trim((string) ($row['body'] ?? '')) !== ''
                || trim((string) ($row['media_url'] ?? '')) !== '';
        }));

        if (empty($rows)) {
            throw ValidationException::withMessages([
                'messages' => ['Write at least one message.'],
            ]);
        }

        $errors = [];

        foreach ($rows as $i => $row) {
            $num = $i + 1;

            if (trim((string) ($row['name'] ?? '')) === '') {
                $errors[] = "Message {$num}: give it a short name so you can find it later.";
            }
            if (trim((string) ($row['body'] ?? '')) === '' && trim((string) ($row['media_url'] ?? '')) === '') {
                $errors[] = "Message {$num}: write the message or attach a file.";
            }
            if (mb_strlen((string) ($row['body'] ?? '')) > 4000) {
                $errors[] = "Message {$num}: the message is too long (4000 characters max).";
            }
        }

        if ($errors) {
            throw ValidationException::withMessages(['messages' => $errors]);
        }

        DB::transaction(function () use ($rows) {
            foreach ($rows as $row) {
                WhatsappReplyMessage::create([
                    'admin_id' => $this->adminId(),
                    'channel'  => WhatsappReplyMessage::CHANNEL_WHATSAPP,
                    'name'     => trim($row['name']),
                    'body'     => trim((string) ($row['body'] ?? '')),
                    'ai_hint'  => $this->nullIfBlank($row['ai_hint'] ?? null),
                ] + $this->mediaFieldsFromArray($row));
            }
        });

        $count = count($rows);

        return redirect()->route('admin.reply-automations.messages')
            ->with('success', $count === 1
                ? "Message \"{$rows[0]['name']}\" saved."
                : "{$count} messages saved.");
    }

    public function updateMessage(Request $request, WhatsappReplyMessage $replyMessage)
    {
        $this->assertOwnsWhatsappMessage($replyMessage);

        // The library page edits through the same multi-row form, so a single
        // edit arrives as row zero.
        $request->merge($request->messages[0] ?? []);

        $data = $request->validate([
            'name'       => 'required|string|max:255',
            'body'       => ['required_without:media_url', 'nullable', 'string', 'max:4000'],
            'ai_hint'    => 'nullable|string|max:500',
            'media_type' => 'nullable|in:image,document',
            'media_url'  => 'nullable|url|max:2048',
            'media_name' => 'nullable|string|max:255',
        ], [
            'body.required_without' => 'Write the message or attach a file.',
        ]);

        $replyMessage->update([
            'name'    => $data['name'],
            'body'    => trim((string) ($data['body'] ?? '')),
            'ai_hint' => $data['ai_hint'] ?? null,
        ] + $this->mediaFieldsFromArray($data));

        return redirect()->route('admin.reply-automations.messages')
            ->with('success', "Message \"{$replyMessage->name}\" updated. Every rule using it now sends the new wording.");
    }

    /**
     * Guard for a route-bound library message.
     *
     * Ownership is the obvious half; the channel is the other — this controller
     * is the WhatsApp library, so an email message must not be editable through
     * it even by the tenant that owns it.
     */
    private function assertOwnsWhatsappMessage(WhatsappReplyMessage $message): void
    {
        abort_if(
            $message->admin_id !== $this->adminId()
                || $message->channel !== WhatsappReplyMessage::CHANNEL_WHATSAPP,
            403
        );
    }

    /**
     * Deleting a message a rule still points at would leave that rule unable to
     * answer, so it is refused rather than silently breaking the automation.
     */
    public function destroyMessage(WhatsappReplyMessage $replyMessage)
    {
        $this->assertOwnsWhatsappMessage($replyMessage);

        if (($uses = $replyMessage->usedBy()) !== []) {
            $where = collect($uses)
                ->map(fn ($use) => "\"{$use['automation_name']}\" ({$use['via']})")
                ->unique()
                ->implode(', ');

            return redirect()->route('admin.reply-automations.messages')->with(
                'error',
                "\"{$replyMessage->name}\" is still used by {$where}. Point "
                . (count($uses) === 1 ? 'that answer' : 'those answers') . ' at another message first.'
            );
        }

        $replyMessage->delete();

        return redirect()->route('admin.reply-automations.messages')
            ->with('success', 'Message deleted.');
    }

    /** Mark one library message as the tenant's fallback reply. */
    public function setDefaultMessage(WhatsappReplyMessage $replyMessage)
    {
        $this->assertOwnsWhatsappMessage($replyMessage);

        $replyMessage->makeDefault();

        return redirect()->route('admin.reply-automations.messages')
            ->with('success', "\"{$replyMessage->name}\" is now the default reply.");
    }

    public function clearDefaultMessage(WhatsappReplyMessage $replyMessage)
    {
        $this->assertOwnsWhatsappMessage($replyMessage);

        $replyMessage->update(['is_default' => false]);

        return redirect()->route('admin.reply-automations.messages')
            ->with('success', 'Default reply cleared. Replies the AI cannot place will go unanswered unless the rule has its own fallback.');
    }

    /**
     * A template's "use this when" note. Local to us — MSG91 owns everything else
     * about the template, and the sync only writes the columns it fetches, so this
     * survives a resync.
     */
    public function updateTemplateHint(Request $request, WhatsappApiTemplate $whatsappApiTemplate)
    {
        abort_if($whatsappApiTemplate->admin_id !== $this->adminId(), 403);

        $request->merge($request->messages[0] ?? []);

        $whatsappApiTemplate->update($request->validate([
            'ai_hint' => 'nullable|string|max:500',
        ]));

        return redirect()->route('admin.reply-automations.messages')
            ->with('success', "Note saved for \"{$whatsappApiTemplate->name}\".");
    }

    /* ------------------------------------------------------------------ */

    /**
     * Shared payload for the builder page.
     *
     * Template variables and header formats are parsed here rather than fetched
     * over the wire on page load: they come from components already stored
     * locally, so the builder opens instantly and the Sync button stays an
     * explicit "go ask MSG91 for new templates" action.
     */
    private function formData(): array
    {
        $adminId = $this->adminId();
        $parser  = new WhatsappApiService('', '');

        $templates = WhatsappApiTemplate::where('admin_id', $adminId)
            ->orderBy('name')
            ->get()
            ->map(function ($t) use ($parser) {
                $components = is_array($t->template_components) ? $t->template_components : [];

                return [
                    'id'            => $t->id,
                    'name'          => $t->name,
                    'template_name' => $t->template_name,
                    'variables'     => $components ? $parser->parseTemplateVariables($components) : [],
                    'header_format' => $components ? $parser->headerMediaFormat($components) : null,
                ];
            })
            ->values();

        // Scopes the trigger to leads or data-source contacts in one pipeline
        // (and, optionally, one or more of its stages) — a reply can be
        // attributed to either, see WhatsappReplyAutomation::appliesTo(). Ids
        // are prefixed by kind ("sales:5" / "datasource:3") in one combined
        // list, matching the convention StageChangeRuleController already
        // uses for its trigger pipeline picker.
        $salesPipelines = Pipeline::with('stages')
            ->where('admin_id', $adminId)
            ->orderBy('name')
            ->get()
            ->map(fn ($p) => [
                'id'     => 'sales:' . $p->id,
                'name'   => $p->name,
                'type'   => 'sales',
                'stages' => $p->stages->map(fn ($s) => ['id' => $s->id, 'name' => $s->name])->values(),
            ]);

        $dataSourcePipelines = DataSourcePipeline::with('stages')
            ->where('admin_id', $adminId)
            ->orderBy('name')
            ->get()
            ->map(fn ($p) => [
                'id'     => 'datasource:' . $p->id,
                'name'   => $p->name,
                'type'   => 'datasource',
                'stages' => $p->stages->map(fn ($s) => ['id' => $s->id, 'name' => $s->name])->values(),
            ]);

        return [
            'whatsappTemplates'   => $templates,
            'pipelines'           => $salesPipelines->values(),
            'dataSourcePipelines' => $dataSourcePipelines->values(),
            // The answer dropdown in the builder picks from the shared library.
            'replyMessages'       => WhatsappReplyMessage::where('admin_id', $adminId)
                ->forChannel()
                ->orderBy('name')
                ->get()
                ->map(fn ($m) => [
                    'id'         => $m->id,
                    'name'       => $m->name,
                    'body'       => $m->body,
                    'media_type' => $m->media_type,
                    'media_url'  => $m->media_url,
                    'media_name' => $m->media_name,
                ])
                ->values(),
            'hasWhatsappAccount'  => WhatsAppAccount::where('admin_id', $adminId)->where('is_active', true)->exists(),
            // Drives the honest "AI is / is not connected" notice in the builder,
            // so nobody configures an AI rule expecting it to be choosing yet.
            'aiReplyConfigured'   => \App\Services\AiReplyResolver::isConfigured(),
            // AI mode answers from the library, so the builder shows how big it is
            // rather than asking the user to pick answers per rule.
            'libraryCounts'      => [
                'messages'  => WhatsappReplyMessage::where('admin_id', $adminId)->forChannel()->count(),
                'templates' => WhatsappApiTemplate::where('admin_id', $adminId)->count(),
            ],
        ];
    }

    /** Attributes shared by store() and update(). */
    private function automationAttributes(Request $request): array
    {
        $fallback     = $request->fallback_action ?: 'none';
        $pipelineType = in_array($request->pipeline_type, ['sales', 'datasource'], true) ? $request->pipeline_type : null;
        $pipelineId   = $pipelineType && $request->pipeline_id ? (int) $request->pipeline_id : null;

        // Only the chosen fallback keeps its configuration, so switching from a
        // template to a message cannot leave a stale template id behind that the
        // sender would later pick up.
        return [
            'name'                       => $request->name,
            'status'                     => $request->status,
            'trigger_template_id'        => $request->trigger_template_id ?: null,
            'pipeline_type'              => $pipelineId ? $pipelineType : null,
            'pipeline_id'                => $pipelineId,
            // Stage ids only mean anything with a pipeline chosen; dropped
            // otherwise so a leftover selection from an earlier edit cannot
            // silently scope the automation to stages the UI no longer shows.
            'stage_ids'                  => $pipelineId ? $this->cleanStageIds($request->stage_ids, $pipelineType, $pipelineId) : null,
            'match_mode'                 => $request->match_mode ?: 'keyword',
            'ai_instructions'            => $request->ai_instructions ?: null,
            'fallback_action'            => $fallback,
            'fallback_template_id'       => $fallback === 'template' ? ($request->fallback_template_id ?: null) : null,
            'fallback_variable_mappings' => $fallback === 'template' ? $this->decodeJson($request->fallback_variable_mappings) : null,
            'fallback_header_media_type' => $fallback === 'template' ? $this->headerFormatFor($request->fallback_template_id) : null,
            'fallback_header_media_url'  => $fallback === 'template' ? ($request->fallback_header_media_url ?: null) : null,
            'fallback_header_media_name' => $fallback === 'template' ? ($request->fallback_header_media_name ?: null) : null,
            'fallback_message_id'        => $fallback === 'text' ? ($request->fallback_message_id ?: null) : null,
            'fallback_text'              => null,
            // 0 is a meaningful value here, not an empty one: it switches the
            // guard off. New rules default to an unlimited cap.
            'cooldown_minutes'           => max(0, (int) $request->cooldown_minutes),
            'max_replies_per_contact'    => max(0, (int) $request->max_replies_per_contact),
        ];
    }

    /**
     * Replace the branch list wholesale. Rules carry no state worth preserving
     * across an edit — the logs hold the history — so a clean rewrite keeps
     * sort_order honest without reconciling ids.
     */
    private function syncRules(WhatsappReplyAutomation $automation, ?string $rulesJson): void
    {
        // No DB-level cascade anywhere in this app — a mass relation delete
        // fires no Eloquent events either — so steps have to be cleaned up
        // explicitly before their parent rules disappear underneath them.
        WhatsappReplyRuleStep::whereIn('whatsapp_reply_rule_id', $automation->rules()->pluck('id'))->delete();
        $automation->rules()->delete();

        $rules = json_decode((string) $rulesJson, true);
        if (!is_array($rules)) {
            return;
        }

        foreach (array_values($rules) as $i => $rule) {
            $isTemplate = ($rule['action_type'] ?? 'text') === 'template';
            $templateId = $isTemplate && !empty($rule['reply_template']) ? (int) $rule['reply_template'] : null;

            // Header media type comes from the template itself, never from the
            // client — the same rule the stage-change steps follow.
            $headerFormat = $templateId ? $this->headerFormatFor($templateId) : null;
            $mediaUrl     = trim((string) ($rule['header_media_url'] ?? ''));

            $isInstant = ($rule['delay_unit'] ?? 'instant') === 'instant';

            $created = WhatsappReplyRule::create([
                'whatsapp_reply_automation_id' => $automation->id,
                'sort_order'                   => $i,
                'label'                        => $this->nullIfBlank($rule['label'] ?? null),
                'ai_hint'                      => $this->nullIfBlank($rule['ai_hint'] ?? null),
                'match_type'                   => $rule['match_type'] ?? 'contains',
                'keywords'                     => $this->cleanKeywords($rule['keywords'] ?? []),
                'action_type'                  => $isTemplate ? 'template' : 'text',
                'reply_template_id'            => $templateId,
                'variable_mappings'            => $isTemplate && isset($rule['variable_mappings']) && is_array($rule['variable_mappings'])
                    ? $rule['variable_mappings']
                    : null,
                'header_media_type'            => $headerFormat,
                'header_media_url'             => $headerFormat && $mediaUrl !== '' ? $mediaUrl : null,
                'header_media_name'            => $headerFormat && $mediaUrl !== '' ? ($rule['header_media_name'] ?? null) : null,
                // The library holds the wording now; reply_text stays null for
                // anything saved from here on.
                'reply_message_id'             => $isTemplate ? null : ($rule['reply_message'] ?? null ?: null),
                'reply_text'                   => null,
                'delay_value'                  => $isInstant ? null : (int) ($rule['delay_value'] ?? 0),
                'delay_unit'                   => $rule['delay_unit'] ?? 'instant',
                'is_active'                    => ($rule['is_active'] ?? true) ? true : false,
            ]);

            $this->syncSteps($created, $rule['steps'] ?? []);
        }
    }

    /**
     * A branch's scheduled follow-ups — same shape as its own answer, minus
     * the matcher fields, plus their own delay. Bulk-inserted after a
     * delete-all, same pattern as the rules above (and as
     * StageChangeRuleController::syncWhatsappSteps()): simplest option since
     * sort_order needs rewriting on every save regardless.
     */
    private function syncSteps(WhatsappReplyRule $rule, array $steps): void
    {
        if (empty($steps)) {
            return;
        }

        $rows = [];

        foreach (array_values($steps) as $i => $step) {
            $isTemplate = ($step['action_type'] ?? 'text') === 'template';
            $templateId = $isTemplate && !empty($step['reply_template']) ? (int) $step['reply_template'] : null;

            // Re-derived from the template server-side, never trusted from
            // the client — same rule as the rule/branch sync above.
            $headerFormat = $templateId ? $this->headerFormatFor($templateId) : null;
            $mediaUrl     = trim((string) ($step['header_media_url'] ?? ''));

            $isInstant = ($step['delay_unit'] ?? 'instant') === 'instant';

            $rows[] = [
                'whatsapp_reply_rule_id' => $rule->id,
                'sort_order'             => $i,
                'action_type'            => $isTemplate ? 'template' : 'text',
                'reply_template_id'      => $templateId,
                'reply_message_id'       => $isTemplate ? null : ($step['reply_message'] ?? null ?: null),
                'variable_mappings'      => $isTemplate && isset($step['variable_mappings']) && is_array($step['variable_mappings'])
                    ? json_encode($step['variable_mappings'])
                    : null,
                'header_media_type'      => $headerFormat,
                'header_media_url'       => $headerFormat && $mediaUrl !== '' ? $mediaUrl : null,
                'header_media_name'      => $headerFormat && $mediaUrl !== '' ? ($step['header_media_name'] ?? null) : null,
                'delay_value'            => $isInstant ? null : (int) ($step['delay_value'] ?? 0),
                'delay_unit'             => $step['delay_unit'] ?? 'instant',
                'created_at'             => now(),
                'updated_at'             => now(),
            ];
        }

        WhatsappReplyRuleStep::insert($rows);
    }

    private function validateRequest(Request $request): void
    {
        $request->validate([
            'name'                     => 'required|string|max:255',
            'status'                   => 'required|in:active,draft',
            'trigger_template_id'      => 'nullable|integer',
            'pipeline_type'            => 'nullable|in:sales,datasource',
            'pipeline_id'              => 'nullable|integer',
            'stage_ids'                => 'nullable|string',
            'match_mode'               => 'nullable|in:keyword,ai',
            'ai_instructions'          => 'nullable|string|max:2000',
            'fallback_action'          => 'nullable|in:none,template,text',
            'fallback_template_id'     => 'nullable|integer',
            'fallback_message_id'      => 'nullable|integer',
            'cooldown_minutes'         => 'nullable|integer|min:0|max:10080',
            'max_replies_per_contact'  => 'nullable|integer|min:0|max:100',
            'reply_rules'              => 'nullable|string',
        ]);

        $this->assertTemplateBelongsToAdmin($request->trigger_template_id, 'trigger_template_id', 'The trigger template is not available on this account.');

        if ($request->pipeline_id) {
            $pipelineType = $request->pipeline_type === 'datasource' ? 'datasource' : 'sales';
            $owns = $pipelineType === 'datasource'
                ? DataSourcePipeline::where('id', $request->pipeline_id)->where('admin_id', $this->adminId())->exists()
                : Pipeline::where('id', $request->pipeline_id)->where('admin_id', $this->adminId())->exists();

            if (!$owns) {
                throw ValidationException::withMessages([
                    'pipeline_id' => ['That pipeline is not available on this account.'],
                ]);
            }
        }

        $isAi  = ($request->match_mode ?: 'keyword') === 'ai';
        $rules = json_decode((string) $request->reply_rules, true);

        // AI mode carries no branches at all — the model is shown the whole
        // message library and names the answer itself, so there is nothing here
        // to configure and nothing to validate.
        if ($isAi) {
            return;
        }

        if (empty($rules) || !is_array($rules)) {
            throw ValidationException::withMessages([
                'reply_rules' => ['Add at least one reply rule — that is what decides the answer.'],
            ]);
        }

        $errors = [];

        foreach (array_values($rules) as $i => $rule) {
            $num  = $i + 1;
            $type = $rule['match_type'] ?? 'contains';

            if (!in_array($type, ['contains', 'equals', 'starts_with', 'regex', 'any'], true)) {
                $errors[] = "Rule {$num}: unknown match type.";
                continue;
            }

            if ($type !== 'any' && empty($this->cleanKeywords($rule['keywords'] ?? []))) {
                $errors[] = "Rule {$num}: add at least one keyword, or set it to match any reply.";
            }

            if ($type === 'regex') {
                foreach ($this->cleanKeywords($rule['keywords'] ?? []) as $pattern) {
                    if (@preg_match('/' . str_replace('/', '\/', $pattern) . '/iu', '') === false) {
                        $errors[] = "Rule {$num}: \"{$pattern}\" is not a valid pattern.";
                    }
                }
            }

            $unit = $rule['delay_unit'] ?? 'instant';
            if ($unit !== 'instant' && (trim((string) ($rule['delay_value'] ?? '')) === '' || (int) ($rule['delay_value'] ?? -1) < 0)) {
                $errors[] = "Rule {$num}: enter how long to wait before replying.";
            }

            if (($rule['action_type'] ?? 'text') === 'template') {
                if (empty($rule['reply_template'])) {
                    $errors[] = "Rule {$num}: choose the template to reply with.";
                    continue;
                }

                if ($problem = $this->templateMediaProblem((int) $rule['reply_template'], $rule['header_media_url'] ?? null)) {
                    $errors[] = "Rule {$num}: {$problem}";
                }
            } elseif (empty($rule['reply_message'])) {
                $errors[] = "Rule {$num}: choose the message to send back, or write a new one.";
            } elseif (!$this->ownsMessage($rule['reply_message'])) {
                $errors[] = "Rule {$num}: that message is not available on this account.";
            }

            foreach (array_values($rule['steps'] ?? []) as $si => $step) {
                $stepNum  = $si + 1;
                $stepUnit = $step['delay_unit'] ?? 'instant';

                if ($stepUnit !== 'instant' && (trim((string) ($step['delay_value'] ?? '')) === '' || (int) ($step['delay_value'] ?? -1) < 0)) {
                    $errors[] = "Rule {$num}, follow-up {$stepNum}: enter how long to wait before sending it.";
                }

                if (($step['action_type'] ?? 'text') === 'template') {
                    if (empty($step['reply_template'])) {
                        $errors[] = "Rule {$num}, follow-up {$stepNum}: choose the template to send.";
                        continue;
                    }

                    if ($problem = $this->templateMediaProblem((int) $step['reply_template'], $step['header_media_url'] ?? null)) {
                        $errors[] = "Rule {$num}, follow-up {$stepNum}: {$problem}";
                    }
                } elseif (empty($step['reply_message'])) {
                    $errors[] = "Rule {$num}, follow-up {$stepNum}: choose the message to send, or write a new one.";
                } elseif (!$this->ownsMessage($step['reply_message'])) {
                    $errors[] = "Rule {$num}, follow-up {$stepNum}: that message is not available on this account.";
                }
            }
        }

        if ($errors) {
            throw ValidationException::withMessages(['reply_rules' => $errors]);
        }

        if ($request->fallback_action === 'template') {
            $this->assertTemplateBelongsToAdmin($request->fallback_template_id, 'fallback_template_id', 'Choose the template to send when nothing matches.');

            if ($problem = $this->templateMediaProblem((int) $request->fallback_template_id, $request->fallback_header_media_url)) {
                throw ValidationException::withMessages(['fallback_template_id' => ["Fallback: {$problem}"]]);
            }
        }

        if ($request->fallback_action === 'text'
            && (empty($request->fallback_message_id) || !$this->ownsMessage($request->fallback_message_id))) {
            throw ValidationException::withMessages([
                'fallback_message_id' => ['Choose the message to send when nothing matches.'],
            ]);
        }
    }

    /**
     * A library message from another tenant — or from another channel's library
     * — must never be selectable by a WhatsApp rule.
     */
    private function ownsMessage($messageId): bool
    {
        return $messageId && WhatsappReplyMessage::where('id', $messageId)
            ->where('admin_id', $this->adminId())
            ->forChannel()
            ->exists();
    }

    /** Templates from another tenant must never be selectable. */
    private function assertTemplateBelongsToAdmin($templateId, string $field, string $message): void
    {
        if (!$templateId) {
            if ($field === 'fallback_template_id') {
                throw ValidationException::withMessages([$field => [$message]]);
            }
            return;   // a null trigger template is the valid "any reply" case
        }

        $exists = WhatsappApiTemplate::where('id', $templateId)
            ->where('admin_id', $this->adminId())
            ->exists();

        if (!$exists) {
            throw ValidationException::withMessages([$field => [$message]]);
        }
    }

    /**
     * Why this template cannot be sent with the given media, or null when it is
     * fine. A media-header template is rejected outright by MSG91 without its
     * media, so the URL is mandatory for those and preflighted the way Meta will
     * fetch it.
     */
    private function templateMediaProblem(int $templateId, ?string $mediaUrl): ?string
    {
        $template = WhatsappApiTemplate::where('id', $templateId)
            ->where('admin_id', $this->adminId())
            ->first();

        if (!$template) {
            return 'that template is not available on this account.';
        }

        $service = new WhatsappApiService('', '');
        $format  = $service->headerMediaFormat(is_array($template->template_components) ? $template->template_components : []);

        if (!$format) {
            return null;
        }

        $url = trim((string) $mediaUrl);
        if ($url === '') {
            $label   = strtolower($format);
            $article = $format === 'IMAGE' ? 'an' : 'a';
            return "this template starts with {$article} {$label} header — add {$article} {$label} to send with it.";
        }

        return $service->verifyMediaUrl($url, strtolower($format));
    }

    /** The stored media-header type for a template, or null when it has none. */
    private function headerFormatFor($templateId): ?string
    {
        if (!$templateId) {
            return null;
        }

        $template = WhatsappApiTemplate::where('id', $templateId)
            ->where('admin_id', $this->adminId())
            ->first();

        if (!$template) {
            return null;
        }

        $format = (new WhatsappApiService('', ''))
            ->headerMediaFormat(is_array($template->template_components) ? $template->template_components : []);

        return $format ? strtolower($format) : null;
    }

    /**
     * Stage ids from the builder's JSON-encoded selection, kept only when they
     * actually belong to the chosen pipeline (and this admin) — a stale
     * selection left over from switching pipelines client-side must not slip
     * through. An empty result means "every stage in the pipeline".
     */
    private function cleanStageIds($stageIdsJson, string $pipelineType, int $pipelineId): ?array
    {
        $ids = json_decode((string) $stageIdsJson, true);
        if (!is_array($ids) || empty($ids)) {
            return null;
        }

        $ids = array_values(array_unique(array_map('intval', $ids)));

        $valid = $pipelineType === 'datasource'
            ? DataSourceStage::whereIn('id', $ids)
                ->where('datasource_pipeline_id', $pipelineId)
                ->whereHas('pipeline', fn ($q) => $q->where('admin_id', $this->adminId()))
                ->pluck('id')
                ->all()
            : PiplelineStages::whereIn('id', $ids)
                ->where('pipeline_id', $pipelineId)
                ->whereHas('pipeline', fn ($q) => $q->where('admin_id', $this->adminId()))
                ->pluck('id')
                ->all();

        return $valid ?: null;
    }

    /** Trimmed, de-duplicated, blank-free keyword list. */
    private function cleanKeywords($keywords): array
    {
        if (is_string($keywords)) {
            $keywords = explode(',', $keywords);
        }

        if (!is_array($keywords)) {
            return [];
        }

        return array_values(array_unique(array_filter(
            array_map(fn ($k) => trim((string) $k), $keywords),
            fn ($k) => $k !== ''
        )));
    }

    private function assertWhatsappAccount()
    {
        $hasAccount = WhatsAppAccount::where('admin_id', $this->adminId())
            ->where('is_active', true)
            ->exists();

        if ($hasAccount) {
            return null;
        }

        return redirect()->back()->withInput()->with(
            'error',
            'No active WhatsApp account is configured. Add your WhatsApp credentials from Connect Website > WhatsApp Accounts before setting up reply automation.'
        );
    }

    private function decodeJson($value): ?array
    {
        if (is_array($value)) {
            return $value;
        }

        $decoded = json_decode((string) $value, true);

        return is_array($decoded) ? $decoded : null;
    }

    private function nullIfBlank($value): ?string
    {
        $value = trim((string) $value);
        return $value !== '' ? $value : null;
    }
}
