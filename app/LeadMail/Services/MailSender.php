<?php

namespace App\LeadMail\Services;

use App\LeadMail\Models\MailAccount;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;

/** Sends one email through a company mail account (SMTP, Gmail via "Connect with Google", or "test" = logged, not delivered). */
class MailSender
{
    /**
     * @param  array  $attachments  [['path' => storage path on local disk, 'name' => ..., 'mime' => ...]]
     */
    public static function send(MailAccount $account, array $to, array $cc, string $subject, string $html, array $attachments = []): void
    {
        if ($account->isGoogle()) {
            self::sendGmail($account, $to, $cc, $subject, $html, $attachments);

            return;
        }
        $name = 'leadmail_'.$account->id;
        config(["mail.mailers.$name" => $account->isTest()
            ? ['transport' => 'log', 'channel' => null]
            : [
                'transport' => 'smtp',
                'host' => $account->host,
                'port' => $account->port ?: 587,
                'encryption' => $account->encryption ?: null,
                'username' => $account->username,
                'password' => $account->password,
                'timeout' => 20,
            ]]);
        app('mail.manager')->purge($name);

        $wrapped = '<div style="font-family:Arial,Helvetica,sans-serif;font-size:14px;line-height:1.5;color:#222">'.$html.'</div>';

        Mail::mailer($name)->html($wrapped, function ($m) use ($account, $to, $cc, $subject, $attachments) {
            $m->from($account->from_email, $account->from_name ?: $account->name)->to($to)->subject($subject);
            if ($cc) {
                $m->cc($cc);
            }
            foreach ($attachments as $a) {
                $m->attach(Storage::disk('local')->path($a['path']), ['as' => $a['name'], 'mime' => $a['mime'] ?? null]);
            }
        });
        if ($account->isTest()) {
            Log::info("[LeadMail] TEST MODE — not delivered. To: ".implode(', ', $to)." Subject: $subject");
        }
    }

    protected static function sendGmail(MailAccount $account, array $to, array $cc, string $subject, string $html, array $attachments): void
    {
        $email = (new \Symfony\Component\Mime\Email())
            ->from(new \Symfony\Component\Mime\Address($account->from_email, $account->from_name ?: $account->name))
            ->to(...$to)
            ->subject($subject)
            ->html('<div style="font-family:Arial,Helvetica,sans-serif;font-size:14px;line-height:1.5;color:#222">'.$html.'</div>');
        if ($cc) {
            $email->cc(...$cc);
        }
        foreach ($attachments as $a) {
            $email->attachFromPath(Storage::disk('local')->path($a['path']), $a['name'], $a['mime'] ?? null);
        }
        GmailApi::send($account, $email);
    }
}
