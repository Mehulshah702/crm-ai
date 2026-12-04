<?php

namespace Tests\Unit;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * The migration that gives Setu-SMS templates their own table (2026_12_06_100000_setusms_own_templates), run against a throwaway in-memory database
 * shaped like the live one before the change: Setu-SMS templates are copied out WITH their ids and hints, MSG91's stay exactly as they are, a stage-rule step
 * that used a moved template loses it, and the ai_hint column goes. (The real test database is never touched: DDL would commit its transactions.)
 */
class SetuSmsTemplateMigrationTest extends TestCase
{
    private string $before;

    protected function setUp(): void
    {
        parent::setUp();
        $this->before = config('database.default');
        config(['database.connections.migtest' => ['driver' => 'sqlite', 'database' => ':memory:', 'prefix' => '', 'foreign_key_constraints' => true]]);
        DB::purge('migtest');
        config(['database.default' => 'migtest']);
        DB::setDefaultConnection('migtest');

        Schema::create('users', function ($t) {
            $t->id();
        });
        DB::table('users')->insert([['id' => 1], ['id' => 2]]);
        Schema::create('sms_templates', function ($t) {
            $t->id();
            $t->unsignedBigInteger('admin_id');
            $t->string('name');
            $t->string('provider')->nullable();
            $t->string('template_id')->nullable();
            $t->text('message');
            $t->string('ai_hint', 300)->nullable();
            $t->timestamps();
        });
        Schema::create('stage_change_rule_steps', function ($t) {
            $t->id();
            $t->unsignedBigInteger('stage_change_rule_id');
            $t->foreignId('sms_template_id')->nullable()->constrained('sms_templates')->nullOnDelete();
        });
    }

    protected function tearDown(): void
    {
        DB::setDefaultConnection($this->before);
        config(['database.default' => $this->before]);
        DB::purge('migtest');
        parent::tearDown();
    }

    private function migration(): object
    {
        return require base_path('database/migrations/2026_12_06_100000_setusms_own_templates.php');
    }

    private function row(int $id, int $admin, string $name, ?string $provider, ?string $tplId, string $message, ?string $hint = null): void
    {
        DB::table('sms_templates')->insert(['id' => $id, 'admin_id' => $admin, 'name' => $name, 'provider' => $provider, 'template_id' => $tplId, 'message' => $message,
            'ai_hint' => $hint, 'created_at' => '2026-12-01 10:00:00', 'updated_at' => '2026-12-02 11:00:00']);
    }

    public function test_setu_sms_templates_move_with_their_ids_and_msg91s_stay_put(): void
    {
        $this->row(3, 1, 'Gateway', 'MSG91', 'abc123', 'Dear ##contact_name##');
        $this->row(7, 1, 'Price', 'Setu-SMS (employee phones)', null, 'Rs ##lead_value##', 'asks the price');
        $this->row(9, 2, 'Other company', 'Setu-SMS (employee phones)', null, 'Hello');
        $this->row(10, 2, 'Other gateway', 'Another provider', 'zzz', 'Hi');
        DB::table('stage_change_rule_steps')->insert([['id' => 1, 'stage_change_rule_id' => 5, 'sms_template_id' => 7], ['id' => 2, 'stage_change_rule_id' => 5, 'sms_template_id' => 3]]);

        $this->migration()->up();

        $moved = DB::table('setusms_templates')->orderBy('id')->get();
        $this->assertSame([7, 9], $moved->pluck('id')->map(fn ($i) => (int) $i)->all(), 'the same ids');
        $this->assertSame(['Price', 'Other company'], $moved->pluck('name')->all());
        $this->assertSame(['asks the price', null], $moved->pluck('ai_hint')->all());
        $this->assertSame(['Rs ##lead_value##', 'Hello'], $moved->pluck('message')->all());
        $this->assertSame(['2026-12-01 10:00:00', '2026-12-01 10:00:00'], $moved->pluck('created_at')->all());

        $left = DB::table('sms_templates')->orderBy('id')->get();
        $this->assertSame([3, 10], $left->pluck('id')->map(fn ($i) => (int) $i)->all(), 'MSG91 rows are untouched');
        $this->assertSame(['abc123', 'zzz'], $left->pluck('template_id')->all());
        $this->assertFalse(Schema::hasColumn('sms_templates', 'ai_hint'), 'MSG91 templates no longer carry an AI column');

        $steps = DB::table('stage_change_rule_steps')->orderBy('id')->pluck('sms_template_id', 'id')->all();
        $this->assertNull($steps[1], 'a step that used a moved template loses it');
        $this->assertEquals(3, $steps[2], 'a step that used an MSG91 template keeps it');
    }

    public function test_a_new_id_in_the_new_table_never_collides_and_running_twice_changes_nothing(): void
    {
        $this->row(7, 1, 'Price', 'Setu-SMS (employee phones)', null, 'Rs 1');
        $this->migration()->up();
        $this->migration()->up();

        $this->assertSame(1, DB::table('setusms_templates')->count());
        $id = DB::table('setusms_templates')->insertGetId(['admin_id' => 1, 'name' => 'Next', 'message' => 'x']);
        $this->assertGreaterThan(7, $id);
        $this->assertSame(0, DB::table('sms_templates')->count());
    }

    public function test_with_nothing_to_move_it_just_creates_the_table(): void
    {
        $this->row(1, 1, 'Gateway', 'MSG91', 't1', 'x');
        $this->migration()->up();
        $this->assertTrue(Schema::hasTable('setusms_templates'));
        $this->assertSame(0, DB::table('setusms_templates')->count());
        $this->assertSame(1, DB::table('sms_templates')->count());
    }
}
