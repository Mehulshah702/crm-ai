<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use App\Models\User;
use App\Models\Pipeline;
use App\Models\PiplelineStages;
use App\Models\CallFollowupTemplate;
use App\Models\CallFollowupTemplateItem;
use App\Models\StageFollowupSetting;

class CustomFollowupSeeder extends Seeder
{
    public function run(): void
    {
        $admin = User::where('email', 'admin@gamil.com')->first();

        if (!$admin) {
            $this->command->warn('Admin user not found. Run UserSeeder first.');
            return;
        }

        $stages = PiplelineStages::whereHas('pipeline', function ($q) use ($admin) {
            $q->where('admin_id', $admin->id);
        })->take(5)->get();

        if ($stages->isEmpty()) {
            $this->command->warn('No pipeline stages found. Please create pipelines and stages first.');
            return;
        }

        $customFollowups = [
            [
                'name'  => 'New Lead Followup',
                'steps' => [
                    ['day_offset' => 1,  'title' => 'Initial Call',        'priority' => 'high'],
                    ['day_offset' => 3,  'title' => 'Send Brochure',       'priority' => 'medium'],
                    ['day_offset' => 7,  'title' => 'Follow Up Call',      'priority' => 'medium'],
                ],
            ],
            [
                'name'  => 'Interested Lead Followup',
                'steps' => [
                    ['day_offset' => 1,  'title' => 'Send Proposal',       'priority' => 'very_high'],
                    ['day_offset' => 3,  'title' => 'Proposal Discussion', 'priority' => 'high'],
                    ['day_offset' => 5,  'title' => 'Negotiation Call',    'priority' => 'high'],
                    ['day_offset' => 10, 'title' => 'Closing Call',        'priority' => 'urgent_high'],
                ],
            ],
            [
                'name'  => 'Site Visit Followup',
                'steps' => [
                    ['day_offset' => 1,  'title' => 'Visit Confirmation',  'priority' => 'high'],
                    ['day_offset' => 2,  'title' => 'Post Visit Call',     'priority' => 'very_high'],
                    ['day_offset' => 5,  'title' => 'Feedback Collection', 'priority' => 'medium'],
                ],
            ],
            [
                'name'  => 'Negotiation Followup',
                'steps' => [
                    ['day_offset' => 1,  'title' => 'Price Discussion',    'priority' => 'urgent_high'],
                    ['day_offset' => 2,  'title' => 'Final Offer Call',    'priority' => 'urgent_high'],
                    ['day_offset' => 4,  'title' => 'Decision Follow Up',  'priority' => 'very_high'],
                ],
            ],
            [
                'name'  => 'Lost Lead Re-engagement',
                'steps' => [
                    ['day_offset' => 30, 'title' => 'Re-engagement Call',  'priority' => 'low'],
                    ['day_offset' => 45, 'title' => 'New Offer Sharing',   'priority' => 'medium'],
                    ['day_offset' => 60, 'title' => 'Final Check-in',      'priority' => 'low'],
                ],
            ],
        ];

        foreach ($customFollowups as $index => $followup) {
            $template = CallFollowupTemplate::create([
                'name'       => $followup['name'],
                'is_default' => 0,
                'created_by' => $admin->id,
                'admin_id'   => $admin->id,
            ]);

            foreach ($followup['steps'] as $step) {
                CallFollowupTemplateItem::create([
                    'call_followup_template_id' => $template->id,
                    'day_offset'                => $step['day_offset'],
                    'title'                     => $step['title'],
                    'priority'                  => $step['priority'],
                ]);
            }

            $stage = $stages->get($index);

            if ($stage) {
                StageFollowupSetting::updateOrCreate(
                    ['stage_id' => $stage->id],
                    [
                        'call_followup_template_id' => $template->id,
                        'created_by'                => $admin->id,
                        'admin_id'                  => $admin->id,
                    ]
                );
            }
        }

        $this->command->info('5 custom followup templates created successfully.');
    }
}
