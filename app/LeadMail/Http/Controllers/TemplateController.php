<?php

namespace App\LeadMail\Http\Controllers;

use App\LeadMail\Models\EmailTemplate;
use App\LeadMail\Services\HtmlSanitizer;
use App\LeadMail\Services\Placeholders;
use App\LeadMail\Support;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;

/** Company email templates. Everyone can create one (also from the composer); owners/admins can edit or delete any. */
class TemplateController extends Controller
{
    public function index()
    {
        return view('leadmail.settings.templates', [
            'templates' => EmailTemplate::where('admin_id', Support::adminId())->orderBy('name')->get(),
            'placeholders' => Placeholders::KEYS,
            'isAdmin' => Support::allows('lead_mail.templates'),
        ]);
    }

    public function store(Request $request)
    {
        $t = EmailTemplate::create($this->validated($request) + ['admin_id' => Support::adminId(), 'created_by' => auth()->id()]);

        return response()->json(['template' => $t]);
    }

    public function update(Request $request, EmailTemplate $template)
    {
        $this->authorizeEdit($template);
        $template->update($this->validated($request));

        return response()->json(['template' => $template]);
    }

    public function destroy(EmailTemplate $template)
    {
        $this->authorizeEdit($template);
        $template->delete();

        return response()->json(['ok' => true]);
    }

    protected function validated(Request $request): array
    {
        $d = $request->validate(['name' => 'required|string|max:120', 'subject' => 'nullable|string|max:250', 'body' => 'nullable|string|max:500000']);
        $d['body'] = HtmlSanitizer::clean($d['body'] ?? '');

        return $d;
    }

    protected function authorizeEdit(EmailTemplate $t): void
    {
        abort_unless((int) $t->admin_id === Support::adminId() && (Support::allows('lead_mail.templates') || (int) $t->created_by === (int) auth()->id()), 403);
    }
}
