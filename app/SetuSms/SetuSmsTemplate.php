<?php

namespace App\SetuSms;

use Illuminate\Database\Eloquent\Model;

/**
 * A Setu-SMS template: the text an employee's phone sends, with ##placeholders## SetuCRM fills in for the customer (table setusms_templates).
 *
 * Deliberately NOT the MSG91 `sms_templates` table: Setu-SMS and MSG91 share no template, no screen and no sync. These are written only through
 * the MCP tools (create/update/delete_setusms_template); the Messenger tab, Setu-SMS (read-only copy) and the AI auto-reply read them.
 * `ai_hint` = "use this when…": what the AI auto-reply reads to choose this template (it picks one, it never writes text of its own).
 */
class SetuSmsTemplate extends Model
{
    protected $table = 'setusms_templates';

    protected $fillable = ['admin_id', 'name', 'message', 'ai_hint'];

    /** The company's templates, by name. */
    public static function forCompany(int $adminId)
    {
        return static::where('admin_id', $adminId)->orderBy('name');
    }
}
