<?php

namespace App\Services\Mcp\Tools;

use App\Exceptions\McpToolException;
use App\Models\Contact;
use App\Models\Notes;
use App\Models\User;

class ContactTools
{
    public function find(User $admin, array $args): array
    {
        $adminId = $admin->admin_id ?? $admin->id;
        $phone   = trim((string) ($args['phone'] ?? ''));
        $email   = trim((string) ($args['email'] ?? ''));

        if ($phone === '' && $email === '') {
            throw new McpToolException('Provide a phone or an email to search by.');
        }

        $query = Contact::where('admin_id', $adminId)
            ->with(['phones', 'emails', 'leads.pipeline', 'leads.stage']);

        if ($phone !== '') {
            $query->whereHas('phones', fn ($q) => $q->where('phone', 'like', '%' . $phone . '%'));
        } else {
            $query->whereHas('emails', fn ($q) => $q->where('email', $email));
        }

        $contacts = $query->limit(10)->get();

        return [
            'contacts' => $contacts->map(fn (Contact $c) => [
                'id'     => $c->id,
                'name'   => $c->name,
                'phones' => $c->phones->pluck('phone')->values(),
                'emails' => $c->emails->pluck('email')->values(),
                'leads'  => $c->leads->map(fn ($l) => [
                    'id'          => $l->id,
                    'title'       => $l->title,
                    'pipeline_id' => $l->pipeline_id,
                    'pipeline'    => $l->pipeline?->name,
                    'stage_id'    => $l->stage_id,
                    'stage'       => $l->stage?->name,
                ])->values(),
            ])->values(),
        ];
    }

    public function create(User $admin, array $args): array
    {
        $adminId = $admin->admin_id ?? $admin->id;
        $name    = trim((string) ($args['name'] ?? ''));

        if ($name === '') {
            throw new McpToolException('name is required.');
        }

        $contact = Contact::create([
            'name'       => $name,
            'city'       => $args['city'] ?? null,
            'state'      => $args['state'] ?? null,
            'country'    => $args['country'] ?? null,
            'admin_id'   => $adminId,
            'created_by' => $admin->id,
        ]);

        $phone = trim((string) ($args['phone'] ?? ''));
        if ($phone !== '') {
            $contact->phones()->create(['phone' => $phone, 'type' => 'Other']);
        }

        $email = trim((string) ($args['email'] ?? ''));
        if ($email !== '') {
            $contact->emails()->create(['email' => $email, 'type' => 'Other']);
        }

        $note = trim((string) ($args['note'] ?? ''));
        if ($note !== '') {
            Notes::create([
                'contact_id' => $contact->id,
                'created_by' => $admin->id,
                'note'       => $note,
            ]);
        }

        return [
            'contact_id' => $contact->id,
            'name'       => $contact->name,
        ];
    }
}
