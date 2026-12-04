<?php

namespace Tests\Unit;

use Tests\TestCase;

/**
 * MSG91 and Setu-SMS share nothing. Two source-level guards, so a later change cannot quietly join them again:
 *  1. no MSG91 file (jobs, listeners, controllers, models, views, MCP tools) mentions Setu-SMS;
 *  2. no Setu-SMS file reaches MSG91's tables or classes (sms_templates, sms_providers, SmsTemplate, SmsProvider, SmsService, the MSG91 jobs).
 * Plain file reads: no database needed.
 */
class SetuSmsIsolationTest extends TestCase
{
    /** MSG91's own files: its SMS templates, providers, Bulk SMS, stage-rule SMS steps and their MCP tools. */
    private const MSG91_FILES = [
        'app/Jobs/SendStageChangeSmsJob.php', 'app/Jobs/SendBulkSmsJob.php', 'app/Jobs/SendDatasourceStageChangeSmsJob.php',
        'app/Listeners/EvaluateStageChangeRules.php', 'app/Listeners/EvaluateDatasourceStageChangeRules.php',
        'app/Http/Controllers/Admin/SmsTemplateController.php', 'app/Http/Controllers/Admin/BulkActionController.php', 'app/Http/Controllers/Admin/StageChangeRuleController.php',
        'app/Models/SmsTemplate.php', 'app/Models/SmsProvider.php', 'app/Models/BulkSmsBatch.php', 'app/Services/SmsService.php',
        'app/Services/Mcp/Tools/MessagingTools.php', 'app/Services/Mcp/Tools/BulkTools.php', 'app/Services/Mcp/Tools/StageChangeRuleTools.php',
        'resources/views/admin/bulk_action/sms.blade.php', 'resources/views/admin/stage_change_rule/create.blade.php', 'resources/views/admin/partials/stage_change_send_sms_modal.blade.php',
    ];

    /** Setu-SMS's own folders and files in this repo. */
    private const SETUSMS_PATHS = [
        'app/SetuSms', 'app/Services/Mcp/Tools/SetuSmsTools.php', 'app/Services/Mcp/Tools/SmsMessengerTools.php', 'app/Http/Controllers/Admin/LeadSmsController.php',
        'app/Http/Controllers/Admin/SetuSmsSettingsController.php', 'resources/views/setusms',
    ];

    /** Where the hand-over key `sms_templates` may still be named: the directory snapshot's temporary legacy answer (remove with it). */
    private const HAND_OVER = ['app/SetuSms/Sync/Directory.php', 'app/SetuSms/Sync/Tables.php'];

    private function files(string $path): array
    {
        $full = base_path($path);
        if (is_file($full)) {
            return [$path];
        }
        $out = [];
        foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($full, \FilesystemIterator::SKIP_DOTS)) as $f) {
            if ($f->isFile() && preg_match('/\.php$/', $f->getFilename())) {
                $out[] = str_replace('\\', '/', substr($f->getPathname(), strlen(base_path()) + 1));
            }
        }

        return $out;
    }

    public function test_no_msg91_file_mentions_setu_sms(): void
    {
        foreach (self::MSG91_FILES as $file) {
            $this->assertFileExists(base_path($file));
            $this->assertDoesNotMatchRegularExpression('/setu[-_ ]?sms|setusms/i', file_get_contents(base_path($file)), "$file is MSG91's and must know nothing of Setu-SMS");
        }
        foreach (glob(base_path('resources/views/admin/sms_template/*.php')) as $view) {
            $this->assertDoesNotMatchRegularExpression('/setu[-_ ]?sms|setusms/i', file_get_contents($view), basename($view).' is MSG91\'s SMS template screen');
        }
    }

    public function test_no_setu_sms_file_touches_msg91(): void
    {
        $checked = 0;
        foreach (self::SETUSMS_PATHS as $path) {
            foreach ($this->files($path) as $file) {
                $src = file_get_contents(base_path($file));
                // code, not prose: a mention of MSG91 in a comment or on a screen ("never MSG91's") is fine, a class, table or config key is not
                $code = preg_replace(['#/\*.*?\*/#s', '#^\s*//.*$#m', '#\s//\s.*$#m', '#^\s*\*.*$#m', '/\{\{--.*?--\}\}/s'], '', $src);
                $this->assertDoesNotMatchRegularExpression('/\bSmsTemplate\b|\bSmsProvider\b|\bSmsService\b|SendStageChangeSmsJob|SendBulkSmsJob|sms_providers|services\.msg91|msg91_/i', $code, "$file reaches MSG91");
                if (! in_array($file, self::HAND_OVER, true)) {
                    $this->assertDoesNotMatchRegularExpression('/[\'"]sms_templates[\'"]/', $code, "$file names MSG91's template table");
                }
                $checked++;
            }
        }
        foreach (glob(base_path('resources/views/setusms/*.php')) ?: [] as $view) {
            $this->assertDoesNotMatchRegularExpression('/sms_templates|sms_providers/', file_get_contents($view), $view);
        }
        $this->assertGreaterThan(20, $checked, 'the guard must really look at the Setu-SMS code');
    }

    public function test_the_two_template_tables_are_separate_and_msg91s_has_no_ai_column_left(): void
    {
        $this->assertSame('setusms_templates', (new \App\SetuSms\SetuSmsTemplate())->getTable());
        $this->assertSame('sms_templates', (new \App\Models\SmsTemplate())->getTable());
        $this->assertNotContains('ai_hint', (new \App\Models\SmsTemplate())->getFillable());
    }
}
