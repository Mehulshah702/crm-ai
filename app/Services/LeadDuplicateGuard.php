<?php

namespace App\Services;

use App\Exceptions\DuplicateLeadException;
use App\Models\Contact;
use App\Models\Lead;
use Illuminate\Support\Facades\DB;

/**
 * One project (admin_id) never holds two leads for the same person: a new
 * lead is refused when its contact's mobile number or email already belongs
 * to a lead in any pipeline of the project (Data Source leads included).
 *
 * Mobile numbers are compared on their last 10 digits, so "+91 98765 43210",
 * "919876543210" and "9876543210" are the same number. Emails are compared
 * case-insensitively. Deleted leads and contacts do not count.
 *
 * Enforced for every Eloquent Lead::create() through the Lead model's
 * "creating" hook; the raw-insert paths (WhatsApp Lite, Setu Pro, Social,
 * groups) call find() themselves before inserting.
 */
class LeadDuplicateGuard
{
    private static int $bypass = 0;

    /** Run $fn with the guard off (deliberate cases only, e.g. a new website journey). */
    public static function without(callable $fn)
    {
        self::$bypass++;
        try {
            return $fn();
        } finally {
            self::$bypass--;
        }
    }

    public static function active(): bool
    {
        return self::$bypass === 0;
    }

    /** Last 10 digits, or null when the number is too short to be one. */
    public static function phoneKey(?string $phone): ?string
    {
        $digits = preg_replace('/\D+/', '', (string) $phone);

        return strlen($digits) >= 7 ? substr($digits, -10) : null;
    }

    /** SQL for the last 10 digits of a phone column (MySQL and SQLite). */
    public static function phoneKeySql(string $column): string
    {
        $digits = "REPLACE(REPLACE(REPLACE(REPLACE(REPLACE(REPLACE({$column}, ' ', ''), '-', ''), '+', ''), '(', ''), ')', ''), '.', '')";

        // MySQL's SUBSTR(x, -10) is empty for strings shorter than 10; RIGHT() is not.
        return DB::connection()->getDriverName() === 'sqlite'
            ? "SUBSTR({$digits}, -10)"
            : "RIGHT({$digits}, 10)";
    }

    /**
     * The existing lead that a new lead with these details would duplicate.
     *
     * @return array{0: ?Lead, 1: string} the lead and what matched ("mobile number" / "email" / "contact")
     */
    public static function find(int $adminId, array $phones = [], array $emails = [], ?int $contactId = null, ?int $ignoreLeadId = null): array
    {
        $keys = array_values(array_unique(array_filter(array_map([self::class, 'phoneKey'], $phones))));
        $mails = array_values(array_unique(array_filter(array_map(fn ($e) => strtolower(trim((string) $e)), $emails))));

        if (! $keys && ! $mails && ! $contactId) {
            return [null, ''];
        }

        $base = fn () => Lead::query()
            ->withoutGlobalScope(Lead::DATASOURCE_SCOPE)
            ->where('admin_id', $adminId)
            ->when($ignoreLeadId, fn ($q) => $q->where('id', '!=', $ignoreLeadId))
            ->whereHas('contact')
            ->latest('id');

        if ($keys) {
            $lead = $base()->whereIn('contact_id', function ($q) use ($keys, $adminId) {
                $q->select('p.contact_id')
                    ->from('contact_company_phones as p')
                    ->join('contacts as c', 'c.id', '=', 'p.contact_id')
                    ->where('c.admin_id', $adminId)
                    ->whereNull('p.company_id')
                    ->whereIn(DB::raw(self::phoneKeySql('p.phone')), $keys);
            })->first();
            if ($lead) {
                return [$lead, 'mobile number'];
            }
        }

        if ($mails) {
            $lead = $base()->whereIn('contact_id', function ($q) use ($mails, $adminId) {
                $q->select('e.contact_id')
                    ->from('contact_company_emails as e')
                    ->join('contacts as c', 'c.id', '=', 'e.contact_id')
                    ->where('c.admin_id', $adminId)
                    ->whereNull('e.company_id')
                    ->whereIn(DB::raw('LOWER(TRIM(e.email))'), $mails);
            })->first();
            if ($lead) {
                return [$lead, 'email'];
            }
        }

        if ($contactId) {
            $lead = $base()->where('contact_id', $contactId)->first();
            if ($lead) {
                return [$lead, 'contact'];
            }
        }

        return [null, ''];
    }

    /** The lead a new lead for this contact would duplicate. */
    public static function findForContact(int $adminId, int $contactId, ?int $ignoreLeadId = null): array
    {
        $contact = Contact::withTrashed()->with(['phones', 'emails'])->find($contactId);

        return self::find(
            $adminId,
            $contact ? $contact->phones->pluck('phone')->all() : [],
            $contact ? $contact->emails->pluck('email')->all() : [],
            $contactId,
            $ignoreLeadId
        );
    }

    /**
     * For automated sources (webhooks, imports, app syncs): create the lead, or
     * — when its mobile number / email is already a lead in the project —
     * return that existing lead instead of failing.
     *
     * @return array{0: Lead, 1: bool} the lead, and whether it was created now
     */
    public static function createOrExisting(array $attributes): array
    {
        try {
            return [Lead::create($attributes), true];
        } catch (DuplicateLeadException $e) {
            return [$e->existing, false];
        }
    }

    /** Throws DuplicateLeadException when a lead for this contact already exists. */
    public static function assertUnique(Lead $lead): void
    {
        if (! self::active() || ! $lead->admin_id || ! $lead->contact_id) {
            return;
        }

        [$existing, $on] = self::findForContact((int) $lead->admin_id, (int) $lead->contact_id, $lead->id);
        if ($existing) {
            throw new DuplicateLeadException($existing, $on);
        }
    }
}
