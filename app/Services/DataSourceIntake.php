<?php

namespace App\Services;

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
 * - Still waiting in that same stage (on the board, not yet a lead)? The
 *   existing card is brought back to the top of the column.
 * - Otherwise the caller creates the contact as before.
 */
class DataSourceIntake
{
    /** The unconverted contact of this stage with that phone or email, newest first. */
    public static function findWaitingInStage(DataSourceStage $stage, int $adminId, $email, $phone): ?Contact
    {
        $email = self::clean($email);
        $phone = self::clean($phone);
        if ($email === '' && $phone === '') {
            return null;
        }

        return Contact::where('admin_id', $adminId)
            ->where('datasource_stage_id', $stage->id)
            ->whereDoesntHave('leads')
            ->where(function ($q) use ($email, $phone) {
                if ($phone !== '') {
                    $q->orWhereHas('phones', fn ($p) => $p->where('phone', $phone));
                }
                if ($email !== '') {
                    $q->orWhereHas('emails', fn ($e) => $e->where('email', $email));
                }
            })
            ->latest('datasource_received_at')
            ->first();
    }

    /**
     * Bring the waiting contact to the top of its column. Details it does not
     * have yet are filled in from the new submission (nothing it already has
     * is overwritten), and the latest meta detail replaces the old one.
     */
    public static function refresh(Contact $contact, array $mappedData, $email, $phone, ?array $metaDetail = null): Contact
    {
        foreach ($mappedData as $field => $value) {
            if (($contact->{$field} === null || $contact->{$field} === '') && $value !== null && $value !== '') {
                $contact->{$field} = $value;
            }
        }
        if ($metaDetail !== null) {
            $contact->meta_detail = $metaDetail;
        }
        $contact->datasource_received_at = now();
        $contact->save();

        // A new email / number in the submission is added alongside the old ones.
        $email = self::clean($email);
        $phone = self::clean($phone);
        if ($email !== '' && !$contact->emails()->where('email', $email)->exists()) {
            $contact->emails()->create(['email' => $email, 'type' => 'Other']);
        }
        if ($phone !== '' && !$contact->phones()->where('phone', $phone)->exists()) {
            $contact->phones()->create(['phone' => $phone, 'type' => 'Other']);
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
