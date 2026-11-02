<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        if (DB::getDriverName() !== 'mysql') {
            return;
        }

        // connect_websites
        DB::statement("ALTER TABLE `connect_websites`
            MODIFY `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT COMMENT 'PK',
            MODIFY `url` VARCHAR(500) NOT NULL COMMENT 'Email marketing API URL (must include ?company_id=<number>)',
            MODIFY `admin_id` BIGINT UNSIGNED NOT NULL COMMENT 'FK users.id (owner admin)',
            MODIFY `created_by` BIGINT UNSIGNED NOT NULL COMMENT 'FK users.id (creator)',
            MODIFY `deleted_at` TIMESTAMP NULL DEFAULT NULL COMMENT 'Soft delete',
            MODIFY `created_at` TIMESTAMP NULL DEFAULT NULL COMMENT 'Created at',
            MODIFY `updated_at` TIMESTAMP NULL DEFAULT NULL COMMENT 'Updated at'");

        DB::statement("ALTER TABLE `connect_websites`
            COMMENT = 'Email marketing URLs per admin'");

        // email_marketing_templates
        DB::statement("ALTER TABLE `email_marketing_templates`
            MODIFY `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT COMMENT 'PK',
            MODIFY `connect_website_id` BIGINT UNSIGNED NOT NULL COMMENT 'FK connect_websites.id',
            MODIFY `admin_id` BIGINT UNSIGNED NOT NULL COMMENT 'FK users.id (owner admin)',
            MODIFY `external_id` BIGINT UNSIGNED NULL COMMENT 'Remote template id (data[].id)',
            MODIFY `name` VARCHAR(255) NOT NULL COMMENT 'Remote template name (data[].name)',
            MODIFY `created_at` TIMESTAMP NULL DEFAULT NULL COMMENT 'Created at',
            MODIFY `updated_at` TIMESTAMP NULL DEFAULT NULL COMMENT 'Updated at'");

        DB::statement("ALTER TABLE `email_marketing_templates`
            COMMENT = 'Templates synced from connect_websites URL'");
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        if (DB::getDriverName() !== 'mysql') {
            return;
        }

        DB::statement("ALTER TABLE `connect_websites`
            MODIFY `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT COMMENT '',
            MODIFY `url` VARCHAR(500) NOT NULL COMMENT '',
            MODIFY `admin_id` BIGINT UNSIGNED NOT NULL COMMENT '',
            MODIFY `created_by` BIGINT UNSIGNED NOT NULL COMMENT '',
            MODIFY `deleted_at` TIMESTAMP NULL DEFAULT NULL COMMENT '',
            MODIFY `created_at` TIMESTAMP NULL DEFAULT NULL COMMENT '',
            MODIFY `updated_at` TIMESTAMP NULL DEFAULT NULL COMMENT ''");

        DB::statement("ALTER TABLE `connect_websites` COMMENT = ''");

        DB::statement("ALTER TABLE `email_marketing_templates`
            MODIFY `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT COMMENT '',
            MODIFY `connect_website_id` BIGINT UNSIGNED NOT NULL COMMENT '',
            MODIFY `admin_id` BIGINT UNSIGNED NOT NULL COMMENT '',
            MODIFY `external_id` BIGINT UNSIGNED NULL COMMENT '',
            MODIFY `name` VARCHAR(255) NOT NULL COMMENT '',
            MODIFY `created_at` TIMESTAMP NULL DEFAULT NULL COMMENT '',
            MODIFY `updated_at` TIMESTAMP NULL DEFAULT NULL COMMENT ''");

        DB::statement("ALTER TABLE `email_marketing_templates` COMMENT = ''");
    }
};
