<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** A broadcast can carry more files (photo + PDF...): the first one goes with the message, these follow it. */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('walite_broadcasts', 'extra_media')) {
            Schema::table('walite_broadcasts', function (Blueprint $t) {
                $t->json('extra_media')->nullable()->after('media_name');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('walite_broadcasts', 'extra_media')) {
            Schema::table('walite_broadcasts', function (Blueprint $t) {
                $t->dropColumn('extra_media');
            });
        }
    }
};
