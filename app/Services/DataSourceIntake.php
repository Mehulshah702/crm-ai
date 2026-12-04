<?php

namespace App\Services;

use App\Models\Contact;
use App\Models\DataSourceStage;

/**
 * A webhook call or Google Sheet row for a Data Source stage.
 *
 * If the same person (mobile number or email) is still waiting in that stage —
 * on the board, not yet a lead — the existing card is brought back to the top
 * of the column instead of creating a second "… duplicate" contact. Otherwise
 * the caller creates the contact as before.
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

    /** A phone / email value from a payload or sheet cell, as a trimmed string ('' if unusable). */
    private static function clean($value): string
    {
        return is_scalar($value) ? trim((string) $value) : '';
    }
}
