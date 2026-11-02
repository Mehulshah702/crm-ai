<?php

namespace Database\Seeders;

use App\Models\Contact;
use App\Models\Lead;
use App\Models\LeadHistory;
use App\Models\Pipeline;
use App\Models\PipelineResponsible;
use App\Models\PiplelineStages;
use App\Models\Source;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * A ready-to-use workspace for one admin, so a fresh database doesn't start
 * empty: a master "Sales" pipeline with the default stages, a team
 * sub-pipeline per pair of the admin's users (stages linked back to the
 * master, users made responsibles), and 15 contacts each with one lead,
 * spread over stages, owners and the last few weeks so the board and the
 * dashboard charts have something to show.
 *
 * Safe to run again: pipelines, stages, contacts and leads are matched
 * before anything is created. Seeds admin@gamil.com unless SEED_ADMIN_EMAIL
 * names another admin.
 *
 *   php artisan db:seed --class=DemoWorkspaceSeeder
 */
class DemoWorkspaceSeeder extends Seeder
{
    private const TEAMS = ['Team A', 'Team B'];

    /**
     * [contact, company, city, state, source, team (index into TEAMS, null = master), stage, priority, value, days ago]
     */
    private const LEADS = [
        ['Rajesh Patel', 'Patel Agro Traders', 'Rajkot', 'Gujarat', 'Google', null, 'DATABASE', 'low', 0, 0],
        ['Sunita Sharma', 'Sharma Krishi Kendra', 'Jaipur', 'Rajasthan', 'Facebook', null, 'INITIAL CONTACT', 'medium', 25000, 3],
        ['Mohammed Irfan', 'Irfan Fertilizers', 'Hyderabad', 'Telangana', 'Reference', null, 'DISCUSSION', 'high', 80000, 8],
        ['Anita Deshmukh', 'Deshmukh Agri Inputs', 'Nashik', 'Maharashtra', 'LinkedIn', null, 'PI GENERATED', 'very_high', 150000, 15],
        ['Gurpreet Singh', 'Singh Seeds & Pesticides', 'Ludhiana', 'Punjab', 'Google', null, 'REGULAR CUSTOMER', 'medium', 220000, 24],
        ['Vikram Reddy', 'Reddy Crop Care', 'Guntur', 'Andhra Pradesh', 'Google', 0, 'DATABASE', 'medium', 0, 0],
        ['Kavita Joshi', 'Joshi Kisan Seva', 'Indore', 'Madhya Pradesh', 'Self', 0, 'CNR', 'low', 0, 1],
        ['Arjun Nair', 'Nair Plantation Supplies', 'Kochi', 'Kerala', 'Facebook', 0, 'DISCUSSION', 'high', 60000, 5],
        ['Pooja Chaudhary', 'Chaudhary Beej Bhandar', 'Meerut', 'Uttar Pradesh', 'Reference', 0, 'SAMPLE REQUEST', 'high', 45000, 10],
        ['Suresh Yadav', 'Yadav Agro Agency', 'Patna', 'Bihar', 'Walking', 0, 'NOT INTERESTED', 'low', 0, 20],
        ['Lakshmi Iyer', 'Iyer Agritech', 'Coimbatore', 'Tamil Nadu', 'LinkedIn', 1, 'DATABASE', 'medium', 0, 2],
        ['Harish Gowda', 'Gowda Farm Solutions', 'Mysuru', 'Karnataka', 'Google', 1, 'INITIAL CONTACT', 'medium', 30000, 4],
        ['Ritu Agarwal', 'Agarwal Trading Co', 'Kolkata', 'West Bengal', 'Self', 1, 'CNR', 'medium', 0, 6],
        ['Neha Bhatt', 'Bhatt Organic Inputs', 'Vadodara', 'Gujarat', 'Facebook', 1, 'ORDER STARTED', 'very_high', 175000, 12],
        ['Sanjay Kulkarni', 'Kulkarni Agro Chem', 'Pune', 'Maharashtra', 'Reference', 1, 'PURCHASE LATER', 'low', 20000, 18],
    ];

    public function run(): void
    {
        if (app()->environment('production')) {
            $this->command?->warn('DemoWorkspaceSeeder skipped: demo data is never seeded in production.');

            return;
        }

        $email = env('SEED_ADMIN_EMAIL', 'admin@gamil.com');
        $admin = User::where('email', $email)->first();

        if (! $admin) {
            $this->command?->warn("DemoWorkspaceSeeder skipped: no user with email {$email}.");

            return;
        }

        $adminId = $admin->admin_id ?? $admin->id;

        $created = DB::transaction(function () use ($admin, $adminId) {
            $master = $this->masterPipeline($admin, $adminId);
            $teams = $this->teamPipelines($admin, $adminId, $master);

            return $this->leads($admin, $adminId, $master, $teams);
        });

        $this->command?->info("Demo workspace for {$email}: {$created} new leads.");
    }

    private function masterPipeline(User $admin, int $adminId): Pipeline
    {
        $master = Pipeline::firstOrCreate(
            ['admin_id' => $adminId, 'is_master' => true],
            ['name' => 'Sales', 'created_by' => $admin->id]
        );

        if ($master->stages()->doesntExist()) {
            foreach (config('pipeline.default_stages') as $position => $name) {
                $master->stages()->create(['name' => $name, 'position' => $position]);
            }
        }

        return $master->load('stages');
    }

    /**
     * One sub-pipeline per pair of the admin's users, with a child stage for
     * every master stage, the links PipelineController::store makes. Keyed by
     * index into TEAMS; fewer teams, or none, when the admin has fewer users.
     *
     * @return array<int, array{pipeline: Pipeline, members: Collection}>
     */
    private function teamPipelines(User $admin, int $adminId, Pipeline $master): array
    {
        $memberGroups = User::where('admin_id', $adminId)
            ->whereKeyNot($adminId)
            ->orderBy('id')
            ->take(count(self::TEAMS) * 2)
            ->get()
            ->chunk(2)
            ->values();

        $teams = [];

        foreach ($memberGroups as $index => $members) {
            $pipeline = Pipeline::firstOrCreate(
                ['admin_id' => $adminId, 'name' => self::TEAMS[$index], 'is_master' => false],
                ['created_by' => $admin->id]
            );

            foreach ($master->stages as $masterStage) {
                PiplelineStages::firstOrCreate(
                    ['pipeline_id' => $pipeline->id, 'master_stage_id' => $masterStage->id],
                    ['name' => $masterStage->name, 'position' => $masterStage->position]
                );
            }

            foreach ($members as $member) {
                PipelineResponsible::firstOrCreate(
                    ['pipeline_id' => $pipeline->id, 'responsible_id' => $member->id],
                    ['assigned_by' => $admin->id]
                );
            }

            $teams[$index] = ['pipeline' => $pipeline->load('stages'), 'members' => $members->values()];
        }

        return $teams;
    }

    /**
     * A contact and a lead per LEADS row. No LeadStageChanged event: demo
     * leads must not start follow-up automations or send real messages.
     */
    private function leads(User $admin, int $adminId, Pipeline $master, array $teams): int
    {
        $sourceIds = [];
        $created = 0;

        foreach (self::LEADS as $n => [$name, $company, $city, $state, $source, $team, $stageName, $priority, $value, $daysAgo]) {
            // 0 after the country code is never a real Indian number, so bulk
            // SMS/WhatsApp tests against demo leads can't reach anyone.
            $phone = sprintf('9100000000%02d', $n + 1);

            $sourceIds[$source] ??= Source::firstOrCreate(
                ['name' => $source, 'admin_id' => $adminId],
                ['created_by' => $admin->id]
            )->id;

            $contact = Contact::where('admin_id', $adminId)
                ->whereHas('phones', fn ($q) => $q->where('phone', $phone))
                ->first();

            if (! $contact) {
                $contact = Contact::create([
                    'name' => $name,
                    'source_id' => $sourceIds[$source],
                    'city' => $city,
                    'state' => $state,
                    'country' => 'India',
                    'admin_id' => $adminId,
                    'created_by' => $admin->id,
                ]);
                $contact->phones()->create(['phone' => $phone, 'type' => 'Work']);
                $contact->emails()->create(['email' => Str::slug($name, '.').'@example.com', 'type' => 'Work']);
                $contact->companies()->create(['name' => $company, 'city' => $city, 'state' => $state, 'country' => 'India']);
            }

            if (Lead::where('admin_id', $adminId)->where('contact_id', $contact->id)->exists()) {
                continue;
            }

            $target = $teams[$team] ?? null;
            $pipeline = $target['pipeline'] ?? $master;
            $assignee = $target ? $target['members'][$n % $target['members']->count()] : $admin;
            $stage = $pipeline->stages->first(fn ($s) => strcasecmp($s->name, $stageName) === 0)
                ?? $pipeline->stages->first();

            $createdAt = now()->subDays($daysAgo)->subHours($n % 6);

            $lead = new Lead([
                'contact_id' => $contact->id,
                'source_id' => $contact->source_id,
                'title' => $company,
                'assigned_to' => $assignee->id,
                'pipeline_id' => $pipeline->id,
                'stage_id' => $stage->id,
                'status' => 'open',
                'value' => $value,
                'priority' => $priority,
                'admin_id' => $adminId,
            ]);
            $lead->created_at = $lead->updated_at = $createdAt;
            $lead->save();

            $history = new LeadHistory([
                'lead_id' => $lead->id,
                'user_id' => $admin->id,
                'action' => 'created',
                'description' => 'Lead created',
            ]);
            $history->created_at = $history->updated_at = $createdAt;
            $history->save();

            $created++;
        }

        return $created;
    }
}
