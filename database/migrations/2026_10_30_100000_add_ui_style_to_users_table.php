<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Per-user UI style (Classic / Kommo-style / Compact) and pipeline board background. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            if (! Schema::hasColumn('users', 'ui_style')) {
                $table->string('ui_style', 20)->nullable();
            }
            if (! Schema::hasColumn('users', 'ui_board')) {
                $table->string('ui_board', 20)->nullable();
            }
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn(['ui_style', 'ui_board']);
        });
    }
};
