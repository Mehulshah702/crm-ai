<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Leads that were created by a first WhatsApp Lite message. Used to colour
 * their card on the pipeline board while they sit in the stage they came in at.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('walite_lead_origins', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('lead_id')->unique();
            $table->unsignedBigInteger('admin_id')->index();
            $table->unsignedBigInteger('account_id')->nullable();
            $table->unsignedBigInteger('pipeline_id')->nullable()->index();
            $table->unsignedBigInteger('stage_id')->nullable();   // stage the lead was created in
            $table->timestamps();
        });

        // Leads auto-created before this table existed.
        $rows = DB::table('lead_histories as h')
            ->join('leads as l', 'l.id', '=', 'h.lead_id')
            ->where('h.action', 'Lead Created')
            ->where('h.description', 'like', 'Lead created from a new WhatsApp chat%')
            ->get(['l.id', 'l.admin_id', 'l.pipeline_id', 'l.stage_id', 'h.created_at']);
        foreach ($rows as $r) {
            DB::table('walite_lead_origins')->insertOrIgnore([
                'lead_id' => $r->id, 'admin_id' => $r->admin_id, 'pipeline_id' => $r->pipeline_id,
                'stage_id' => $r->stage_id, 'created_at' => $r->created_at, 'updated_at' => now(),
            ]);
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('walite_lead_origins');
    }
};
