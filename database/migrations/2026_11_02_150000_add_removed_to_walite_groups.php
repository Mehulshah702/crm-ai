<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** v5: a group can be removed from the CRM (stays removed even when "share all groups" is on, until someone shares it again). */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('walite_groups') && ! Schema::hasColumn('walite_groups', 'removed_at')) {
            Schema::table('walite_groups', function (Blueprint $t) {
                $t->timestamp('removed_at')->nullable()->after('meta_at');
                $t->unsignedBigInteger('removed_by')->nullable()->after('removed_at');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('walite_groups', 'removed_at')) {
            Schema::table('walite_groups', fn (Blueprint $t) => $t->dropColumn(['removed_at', 'removed_by']));
        }
    }
};
