<?php

namespace App\WaLite\Automation\Http;

use App\WaLite\Automation\Models\Template;
use App\WaLite\Automation\Outbox;
use App\WaLite\Services\Access;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/** WhatsApp Lite → Templates: reusable messages with placeholders and an optional attachment. */
class TemplateController extends Controller
{
    public function index()
    {
        return view('walite.studio.templates', [
            'templates' => Template::where('admin_id', Access::adminId())->orderBy('category')->orderBy('name')->get(),
            'placeholders' => Outbox::PLACEHOLDERS,
            'categories' => Template::CATEGORIES,
            'aiReady' => $this->aiClient() !== null,
            'isAdmin' => Access::canTemplates(),
        ]);
    }

    /** For composers: every template, small payload. */
    public function list()
    {
        return response()->json(['templates' => Template::where('admin_id', Access::adminId())->orderBy('name')
            ->get(['id', 'name', 'category', 'body', 'media_name'])]);
    }

    /** Text with placeholders filled for one lead (composers insert this). */
    public function render(Request $request, Template $template)
    {
        $this->own($template);
        $leadId = $request->integer('lead_id') ?: null;
        if ($leadId && ! \App\WaLite\Services\CrmBridge::lead($leadId, Access::adminId())) {
            $leadId = null;
        }
        $account = $request->integer('account_id') ? Access::accounts()->find($request->integer('account_id')) : null;

        return response()->json(['text' => Outbox::fill($template->body, $leadId, $account), 'media_name' => $template->media_name, 'id' => $template->id]);
    }

    public function store(Request $request)
    {
        abort_unless(Access::canTemplates(), 403);
        $t = new Template(['admin_id' => Access::adminId(), 'created_by' => auth()->id()]);

        return $this->save($request, $t);
    }

    public function update(Request $request, Template $template)
    {
        abort_unless(Access::canTemplates(), 403);
        $this->own($template);

        return $this->save($request, $template);
    }

    public function destroy(Template $template)
    {
        abort_unless(Access::canTemplates(), 403);
        $this->own($template);
        if ($template->media_path) {
            Storage::disk(config('walite.media_disk', 'local'))->delete($template->media_path);
        }
        $template->delete();

        return response()->json(['ok' => true]);
    }

    public function media(Template $template)
    {
        $this->own($template);
        abort_unless($template->media_path, 404);

        return Storage::disk(config('walite.media_disk', 'local'))->response($template->media_path, $template->media_name);
    }

    /** "Write with AI": a draft from a short brief, using SetuCRM's AI provider when one is configured. */
    public function ai(Request $request)
    {
        $d = $request->validate(['brief' => 'required|string|max:600', 'tone' => 'nullable|string|max:30']);
        $client = $this->aiClient();
        abort_unless($client, 422, 'AI is not set up on this server (AI_REPLY_* in .env).');
        $system = 'You write short WhatsApp messages for an Indian B2B agri-inputs company\'s sales team. '
            .'Write ONE message, 2–6 short lines, plain text, WhatsApp formatting only (*bold*, _italic_), at most 2 emoji. '
            .'You may use these placeholders exactly as written: {contact_name} {first_name} {company_name} {lead_title} {my_name} {my_phone} {today}. '
            .'No subject line, no quotes around the message, no explanation. Reply with the message text only.';
        $text = $client->ask($system, 'Tone: '.($d['tone'] ?? 'friendly, professional').". Brief: ".$d['brief']);
        abort_unless($text, 502, 'The AI did not answer. Try again.');
        $text = trim(preg_replace('/^```\w*|```$/m', '', $text));
        if (($j = json_decode($text, true)) && is_array($j)) {
            $text = (string) ($j['message'] ?? $j['text'] ?? reset($j));
        }

        return response()->json(['text' => trim($text, " \n\"")]);
    }

    private function save(Request $request, Template $t)
    {
        $d = $request->validate([
            'name' => 'required|string|max:120',
            'category' => 'nullable|in:'.implode(',', array_keys(Template::CATEGORIES)),
            'body' => 'nullable|string|max:4096',
            'file' => 'nullable|file|max:'.(int) config('walite.max_upload_mb', 16) * 1024,
            'remove_file' => 'nullable|boolean',
        ]);
        if (trim((string) ($d['body'] ?? '')) === '' && ! $request->hasFile('file') && ! ($t->media_path && ! $request->boolean('remove_file'))) {
            abort(response()->json(['message' => 'Write a message or attach a file.'], 422));
        }
        $disk = Storage::disk(config('walite.media_disk', 'local'));
        if (($request->boolean('remove_file') || $request->hasFile('file')) && $t->media_path) {
            $disk->delete($t->media_path);
            $t->media_path = $t->media_mime = $t->media_name = null;
        }
        if ($file = $request->file('file')) {
            $name = $file->getClientOriginalName() ?: 'file';
            $path = 'walite/templates/'.Access::adminId().'/'.Str::random(8).'-'.preg_replace('/[^A-Za-z0-9._-]/', '_', $name);
            $disk->put($path, file_get_contents($file->getRealPath()));
            $t->media_path = $path;
            $t->media_mime = $file->getMimeType() ?: 'application/octet-stream';
            $t->media_name = mb_substr($name, 0, 250);
        }
        $t->fill(['name' => $d['name'], 'category' => $d['category'] ?? 'other', 'body' => $d['body'] ?? null])->save();

        return response()->json(['template' => $t]);
    }

    private function own(Template $t): void
    {
        abort_unless((int) $t->admin_id === Access::adminId(), 404);
    }

    private function aiClient(): ?object
    {
        try {
            if (! class_exists(\App\Services\Ai\OpenAiCompatibleClient::class) || ! config('services.ai_reply.key')) {
                return null;
            }
            $c = \App\Services\Ai\OpenAiCompatibleClient::fromConfig();

            return $c->isReady() ? $c : null;
        } catch (\Throwable $e) {
            return null;
        }
    }
}
