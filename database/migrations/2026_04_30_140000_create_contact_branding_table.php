<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('contact_branding', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('contact_id');
            $table->unsignedBigInteger('branding_id');
            $table->timestamps();

            $table->foreign('contact_id')->references('id')->on('contacts')->onDelete('cascade');
            $table->foreign('branding_id')->references('id')->on('brandings')->onDelete('cascade');
            $table->unique(['contact_id', 'branding_id']);
        });

        // Migrate existing branding_id data to pivot table
        DB::statement('
            INSERT INTO contact_branding (contact_id, branding_id, created_at, updated_at)
            SELECT id, branding_id, NOW(), NOW()
            FROM contacts
            WHERE branding_id IS NOT NULL
        ');
    }

    public function down(): void
    {
        // Restore single branding_id from pivot (first branding per contact)
        DB::statement('
            UPDATE contacts c
            JOIN contact_branding cb ON cb.contact_id = c.id
            SET c.branding_id = cb.branding_id
            WHERE c.branding_id IS NULL
        ');

        Schema::dropIfExists('contact_branding');
    }
};
