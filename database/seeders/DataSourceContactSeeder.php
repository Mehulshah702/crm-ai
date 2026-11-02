<?php

namespace Database\Seeders;

use App\Models\Contact;
use App\Models\DataSourceStage;
use App\Models\Source;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;

class DataSourceContactSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        // Find an admin user
        $admin = User::role('Admin')->first();
        if (!$admin) {
            return;
        }

        // Find a source for this admin
        $source = Source::where('admin_id', $admin->id)->first();
        if (!$source) {
            $source = Source::create([
                'name' => 'Demo Source',
                'admin_id' => $admin->id,
                'created_by' => $admin->id
            ]);
        }

        // Find some stages for this admin
        $stages = DataSourceStage::whereHas('pipeline', function($q) use ($admin) {
            $q->where('admin_id', $admin->id)->orWhereNull('admin_id');
        })->get();

        if ($stages->isEmpty()) {
            return;
        }

        for ($i = 1; $i <= 10; $i++) {
            Contact::create([
                'name' => "Sample Contact $i " . Str::random(5),
                'source_id' => $source->id,
                'datasource_stage_id' => $stages->random()->id,
                'admin_id' => $admin->id,
                'created_by' => $admin->id,
            ]);
        }
    }
}
