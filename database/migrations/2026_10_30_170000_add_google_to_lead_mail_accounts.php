<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** "Connect with Google" mail accounts: Gmail API sending with an OAuth refresh token. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('lead_mail_accounts', function (Blueprint $t) {
            if (! Schema::hasColumn('lead_mail_accounts', 'oauth_refresh_token')) {
                $t->text('oauth_refresh_token')->nullable()->after('password');
                $t->text('oauth_access_token')->nullable()->after('oauth_refresh_token');
                $t->timestamp('oauth_expires_at')->nullable()->after('oauth_access_token');
                $t->string('oauth_status', 20)->nullable()->after('oauth_expires_at');   // connected | reconnect
            }
        });
    }

    public function down(): void
    {
        Schema::table('lead_mail_accounts', function (Blueprint $t) {
            $t->dropColumn(['oauth_refresh_token', 'oauth_access_token', 'oauth_expires_at', 'oauth_status']);
        });
    }
};
