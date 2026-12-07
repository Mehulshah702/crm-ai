<?php

namespace App\Services;

use App\Events\ContactDatasourceStageChanged;
use App\Models\Contact;
use App\Models\DataSourceStage;
use App\Models\Lead;
use App\Models\LeadHistory;
use Illuminate\Support\Facades\DB;

/**
 * A webhook call or Google Sheet row for a Data Source stage.
 *
 * - Already a lead in a sales pipeline (same mobile number or email)? The
 *   submission goes on that lead's timeline and the lead moves to the top of
 *   its column; no Data Source card is created.
 * - Still waiting anywhere in that Data Source (on the board, not yet a
 *   lead)? The existing card moves to the stage the submission came in on,
 *   at the top of the column, instead of a second "… duplicate" card.
 * - Otherwise the caller creates the contact as before.
 */
class DataSourceIntake
{
    /**
     * The unconverted contact with that phone or email that is waiting in any
     * stage of this stage's Data Source pipeline (one card per person per
     * Data Source). A card already in this stage wins; then the newest.
     *
     * Numbers match on their last 10 digits ("+91 98273 72157" is
     * "9827372157") and emails case-insensitively.
     */
    public static function findWaitingInStage(DataSourceStage $stage, int $adminId, $email, $phone): ?Contact
    {
        $phoneKey = LeadDuplicateGuard::phoneKey(self::clean($phone));
        $email    = strtolower(self::clean($email));
        if (!$phoneKey && $email === '') {
            return null;
        }

        $stageIds = DataSourceStage::where('datasource_pipeline_id', $stage->datasource_pipeline_id)->pluck('id')->all() ?: [$stage->id];

        return Contact::where('admin_id', $adminId)
            ->whereIn('datasource_stage_id', $stageIds)
            ->whereDoesntHave('leads')   // the global scope ignores the hidden Data Source leads
            ->where(function ($q) use ($phoneKey, $email) {
                if ($phoneKey) {
                    $q->orWhereHas('phones', fn ($p) => $p->whereRaw(LeadDuplicateGuard::phoneKeySql('phone') . ' = ?', [$phoneKey]));
                }
                if ($email !== '') {
                    $q->orWhereHas('emails', fn ($e) => $e->whereRaw('LOWER(TRIM(email)) = ?', [$email]));
                }
            })
            ->orderByRaw('CASE WHEN datasource_stage_id = ? THEN 0 ELSE 1 END', [$stage->id])
            ->latest('datasource_received_at')
            ->latest('id')
            ->first();
    }

    /**
     * Bring the waiting contact to the top of the stage the submission came
     * in on: moved there if it was waiting in another stage of the same Data
     * Source (e.g. Login Form → Abandoned Cart). Details it does not have yet
     * are filled in from the new submission (nothing it already has is
     * overwritten), and the latest meta detail replaces the old one.
     */
    public static function refresh(Contact $contact, array $mappedData, $email, $phone, ?array $metaDetail = null, ?DataSourceStage $stage = null): Contact
    {
        foreach ($mappedData as $field => $value) {
            if (($contact->{$field} === null || $contact->{$field} === '') && $value !== null && $value !== '') {
                $contact->{$field} = $value;
            }
        }
        if ($metaDetail !== null) {
            $contact->meta_detail = $metaDetail;
        }
        $moved = $stage && (int) $contact->datasource_stage_id !== (int) $stage->id;
        if ($moved) {
            $contact->datasource_stage_id = $stage->id;
        }
        $contact->datasource_received_at = now();
        $contact->save();

        // A new email / number in the submission is added alongside the old ones.
        $email = self::clean($email);
        $phone = self::clean($phone);
        $phoneKey = LeadDuplicateGuard::phoneKey($phone);
        if ($email !== '' && !$contact->emails()->whereRaw('LOWER(TRIM(email)) = ?', [strtolower($email)])->exists()) {
            $contact->emails()->create(['email' => $email, 'type' => 'Other']);
        }
        if ($phone !== '' && !($phoneKey && $contact->phones()->whereRaw(LeadDuplicateGuard::phoneKeySql('phone') . ' = ?', [$phoneKey])->exists())
            && !$contact->phones()->where('phone', $phone)->exists()) {
            $contact->phones()->create(['phone' => $phone, 'type' => 'Other']);
        }

        if ($moved) {
            // Its hidden Data Source lead (if it was opened) follows it, and the
            // new stage's automations run as for a card moved on the board.
            if ($dsLead = DataSourceLeads::existingLead($contact)) {
                DataSourceLeads::placeAtContactStage($dsLead, $contact);
            }
            event(new ContactDatasourceStageChanged($contact));
        }

        return $contact;
    }

    /**
     * The sales-pipeline lead (not a hidden Data Source lead) whose contact has
     * this mobile number or email. Numbers match on their last 10 digits and
     * emails case-insensitively, like LeadDuplicateGuard. An open lead wins
     * over a won / lost one; then the newest.
     */
    public static function findPipelineLead(int $adminId, $email, $phone): ?Lead
    {
        $phoneKey = LeadDuplicateGuard::phoneKey(self::clean($phone));
        $email    = strtolower(self::clean($email));
        if (!$phoneKey && $email === '') {
            return null;
        }

        return Lead::query()   // the global scope keeps Data Source mirror leads out
            ->where('admin_id', $adminId)
            ->whereHas('contact')
            ->whereIn('contact_id', function ($q) use ($adminId, $phoneKey, $email) {
                $q->select('c.id')->from('contacts as c')
                    ->where('c.admin_id', $adminId)
                    ->whereNull('c.deleted_at')
                    ->where(function ($w) use ($phoneKey, $email) {
                        if ($phoneKey) {
                            $w->orWhereExists(fn ($p) => $p->select(DB::raw(1))->from('contact_company_phones as p')
                                ->whereColumn('p.contact_id', 'c.id')->whereNull('p.company_id')
                                ->whereRaw(LeadDuplicateGuard::phoneKeySql('p.phone') . ' = ?', [$phoneKey]));
                        }
                        if ($email !== '') {
                            $w->orWhereExists(fn ($e) => $e->select(DB::raw(1))->from('contact_company_emails as e')
                                ->whereColumn('e.contact_id', 'c.id')->whereNull('e.company_id')
                                ->whereRaw('LOWER(TRIM(e.email)) = ?', [$email]));
                        }
                    });
            })
            ->orderByRaw("CASE WHEN status = 'open' THEN 0 ELSE 1 END")
            ->latest('id')
            ->first();
    }

    /**
     * Put a Data Source submission on an existing lead's timeline and move the
     * lead to the top of its pipeline column (latest activity first).
     */
    public static function logOnLead(Lead $lead, DataSourceStage $stage, string $via, $name, $email, $phone, array $mappedData = [], ?array $metaDetail = null): void
    {
        $who = array_values(array_filter([self::clean($name) !== 'Unknown' ? self::clean($name) : '', self::clean($phone), self::clean($email)]));

        LeadHistory::create([
            'lead_id'     => $lead->id,
            'user_id'     => null,
            'action'      => 'datasource_submission',
            'description' => 'Came in again via ' . $via . ' → Data Source › ' . $stage->name
                . ($who ? ' (' . implode(', ', $who) . ')' : ''),
            'meta'        => [
                'source'              => 'datasource',
                'via'                 => $via,
                'datasource_stage_id' => $stage->id,
                'stage'               => $stage->name,
                'name'                => self::clean($name),
                'phone'               => self::clean($phone),
                'email'               => self::clean($email),
                'data'                => $mappedData,
                'meta_detail'         => $metaDetail,
            ],
        ]);

        DB::table('leads')->where('id', $lead->id)->update(['last_activity_at' => now()]);
    }

    /** A phone / email value from a payload or sheet cell, as a trimmed string ('' if unusable). */
    private static function clean($value): string
    {
        return is_scalar($value) ? trim((string) $value) : '';
    }
}
