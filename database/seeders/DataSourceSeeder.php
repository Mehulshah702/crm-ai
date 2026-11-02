<?php

namespace Database\Seeders;

use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;

class DataSourceSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        $pipeline = \App\Models\DataSourcePipeline::firstOrCreate(
            ['name' => 'Datasourcepipeline'],
            ['admin_id' => null] // Default global pipeline
        );

        $stages = [
            'contact form',
            'call back request',
            'login form',
            'Registration form'
        ];

        foreach ($stages as $index => $stageName) {
            \App\Models\DataSourceStage::firstOrCreate([
                'datasource_pipeline_id' => $pipeline->id,
                'name' => $stageName,
            ], [
                'position' => $index
            ]);
        }
    }
}
