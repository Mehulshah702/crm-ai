<?php

namespace App\WaLite\Automation;

use App\WaLite\Automation\Models\Bot;
use App\WaLite\Automation\Models\BotRun;
use App\WaLite\Automation\Models\Template;
use App\WaLite\Models\WaLiteAccount;
use App\WaLite\Models\WaLiteChat;
use App\WaLite\Models\WaLiteMessage;
use App\WaLite\Services\CrmBridge;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Salesbot (Kommo-style) for WhatsApp Lite.
 *
 * A bot is an ordered list of steps. "Ask and wait for a reply" steps branch on
 * keywords (or a time-out) to "next", "end" or a step number, so simple
 * conversations — qualify, send the catalogue, hand over to a person — fit in a list.
 *
 * Step shapes (JSON in walite_bots.steps):
 *   message  {text?, template_id?}
 *   question {text?, template_id?, branches:[{keywords:"price,rate", to:"next|end|N"}], else_to, timeout_minutes, timeout_to}
 *   wait     {minutes}
 *   tag      {tags:"Hot, Gujarat"}
 *   stage    {stage_id}
 *   assign   {user_id}
 *   task     {text, due_minutes}
 *   note     {text}
 *   goto     {to}
 *   stop     {}
 */
class Engine
{
    public const STEP_TYPES = [
        'message' => 'Send a message',
        'question' => 'Ask and wait for a reply',
        'wait' => 'Wait',
        'tag' => 'Add tags to the lead',
        'stage' => 'Move the lead to a stage',
        'assign' => 'Assign the lead to',
        'task' => 'Create a task',
        'note' => 'Add a note to the timeline',
        'goto' => 'Go to step',
        'stop' => 'Stop the bot',
    ];

    private const MAX_STEPS_PER_PASS = 25;

    /* ------------------------------------------------------------ triggers */

    /** Every incoming (non-history) message. Runs after the message is stored. */
    public static function onInbound(WaLiteAccount $account, WaLiteChat $chat, WaLiteMessage $message): void
    {
        try {
            Broadcaster::markReply($account, $chat);
            $text = trim((string) $message->body);

            // "STOP" opts the lead out of broadcasts.
            if ($chat->lead_id && preg_match('/^\s*(stop|unsubscribe)\s*[.!]?\s*$/i', $text)) {
                self::tagLead((int) $chat->lead_id, [Broadcaster::optOutTag()], (int) $account->admin_id, 0);
            }

            $run = BotRun::where('chat_id', $chat->id)->whereIn('status', BotRun::ACTIVE)->latest('id')->first();
            if ($run) {
                if ($run->status === 'waiting_reply') {
                    self::advance($run, $text !== '' ? $text : '['.$message->type.']');
                }

                return;
            }
            if ($bot = self::matchBot($account, $chat, $text)) {
                self::start($bot, $account, self::phoneOf($chat), $chat->id, $chat->lead_id ? (int) $chat->lead_id : null, 'incoming message');
            }
        } catch (\Throwable $e) {
            Log::error('[WaLite bot] inbound: '.$e->getMessage());
        }
    }

    /** An employee wrote in the chat: bots set to step aside for people stop here. */
    public static function onHumanReply(?WaLiteChat $chat): void
    {
        if (! $chat) {
            return;
        }
        foreach (BotRun::with('bot')->where('chat_id', $chat->id)->whereIn('status', BotRun::ACTIVE)->get() as $run) {
            if (! $run->bot || $run->bot->stop_on_human_reply) {
                $run->status = 'stopped';
                $run->resume_at = null;
                $run->note('Stopped: a team member replied');
                $run->save();
            }
        }
    }

    /** A lead moved into a stage. */
    public static function onStageChange(int $leadId, int $stageId, int $adminId): void
    {
        try {
            $bots = Bot::where('admin_id', $adminId)->where('is_active', true)->where('trigger', 'stage')->get()
                ->filter(fn (Bot $b) => in_array($stageId, array_map('intval', (array) ($b->trigger_config['stage_ids'] ?? [])), true));
            foreach ($bots as $bot) {
                if (BotRun::where('bot_id', $bot->id)->where('lead_id', $leadId)->whereIn('status', BotRun::ACTIVE)->exists()) {
                    continue;
                }
                [$account, $phone, $chatId] = self::reachLead($bot, $leadId, $adminId);
                if ($account && $phone) {
                    self::start($bot, $account, $phone, $chatId, $leadId, 'lead moved to a stage');
                }
            }
        } catch (\Throwable $e) {
            Log::error('[WaLite bot] stage: '.$e->getMessage());
        }
    }

    /** Started by hand from a lead (or a test). */
    public static function startForLead(Bot $bot, int $leadId): BotRun
    {
        [$account, $phone, $chatId] = self::reachLead($bot, $leadId, (int) $bot->admin_id);
        if (! $account) {
            throw new \RuntimeException('No connected WhatsApp number can reach this lead.');
        }
        if (! $phone) {
            throw new \RuntimeException('This lead has no phone number.');
        }

        return self::start($bot, $account, $phone, $chatId, $leadId, 'started by '.CrmBridge::userName(auth()->id()));
    }

    /* ------------------------------------------------------------ runner */

    public static function start(Bot $bot, WaLiteAccount $account, string $phone, ?int $chatId, ?int $leadId, string $why): BotRun
    {
        $run = BotRun::create([
            'bot_id' => $bot->id, 'admin_id' => $bot->admin_id, 'account_id' => $account->id,
            'chat_id' => $chatId, 'lead_id' => $leadId, 'phone' => $phone, 'step' => 0, 'status' => 'running',
        ]);
        $run->note('Started — '.$why);
        $run->save();
        $bot->increment('runs_count');
        self::advance($run, null);

        return $run;
    }

    /** Called every few seconds by walite:automation-tick: waits that have run out. */
    public static function tick(): int
    {
        $n = 0;
        foreach (BotRun::whereIn('status', ['waiting_reply', 'waiting_time'])->where('resume_at', '<=', now())->orderBy('resume_at')->limit(50)->get() as $run) {
            self::advance($run, null);   // for a question this is the time-out branch
            $n++;
        }

        return $n;
    }

    public static function advance(BotRun $run, ?string $reply): void
    {
        $bot = Bot::find($run->bot_id);
        if (! $bot || ! $bot->is_active) {
            $run->status = 'stopped';
            $run->note($bot ? 'Stopped: the bot was switched off' : 'Stopped: the bot was deleted');
            $run->save();

            return;
        }
        $steps = array_values((array) $bot->steps);
        $n = count($steps);
        $account = WaLiteAccount::withTrashed()->find($run->account_id);
        $i = (int) $run->step;

        if ($run->status === 'waiting_reply') {
            $cur = $steps[$i] ?? [];
            if ($reply === null) {
                $run->note('No reply in time');
                $i = self::target($cur['timeout_to'] ?? 'end', $i, $n);
            } else {
                $i = self::branch($cur, $reply, $i, $n);
                $run->note('Reply: "'.mb_substr($reply, 0, 60).'"');
            }
        } elseif ($run->status === 'waiting_time') {
            $i++;
        }
        $run->status = 'running';
        $run->resume_at = null;

        if (! $run->lead_id && $run->chat_id) {
            $run->lead_id = WaLiteChat::whereKey($run->chat_id)->value('lead_id');
        }

        $guard = 0;
        while ($i >= 0 && $i < $n && $guard++ < self::MAX_STEPS_PER_PASS) {
            $s = (array) $steps[$i];
            $type = $s['type'] ?? '';
            try {
                switch ($type) {
                    case 'message':
                        self::send($run, $account, $bot, $s);
                        $i++;
                        break;
                    case 'question':
                        if (! empty($s['text']) || ! empty($s['template_id'])) {
                            self::send($run, $account, $bot, $s);
                        }
                        $run->step = $i;
                        $run->status = 'waiting_reply';
                        $run->resume_at = now()->addMinutes(max(1, (int) ($s['timeout_minutes'] ?? 1440)));
                        $run->note('Waiting for a reply (step '.($i + 1).')');
                        $run->save();

                        return;
                    case 'wait':
                        $run->step = $i;
                        $run->status = 'waiting_time';
                        $run->resume_at = now()->addMinutes(max(1, (int) ($s['minutes'] ?? 60)));
                        $run->note('Waiting '.self::minutesLabel((int) ($s['minutes'] ?? 60)));
                        $run->save();

                        return;
                    case 'tag':
                        $tags = array_filter(array_map('trim', explode(',', (string) ($s['tags'] ?? ''))));
                        if ($run->lead_id && $tags) {
                            self::tagLead((int) $run->lead_id, $tags, (int) $bot->admin_id, (int) $bot->created_by);
                            $run->note('Tagged: '.implode(', ', $tags));
                        }
                        $i++;
                        break;
                    case 'stage':
                        if ($run->lead_id && ! empty($s['stage_id'])) {
                            $run->note(self::moveStage((int) $run->lead_id, (int) $s['stage_id'], (int) $bot->created_by, $bot->name));
                        }
                        $i++;
                        break;
                    case 'assign':
                        if ($run->lead_id && ! empty($s['user_id'])) {
                            $run->note(self::assign((int) $run->lead_id, (int) $s['user_id'], (int) $bot->admin_id, $bot->name));
                        }
                        $i++;
                        break;
                    case 'task':
                        if ($run->lead_id && trim((string) ($s['text'] ?? '')) !== '') {
                            self::task((int) $run->lead_id, Outbox::fill($s['text'], (int) $run->lead_id, $account), (int) ($s['due_minutes'] ?? 60), (int) $bot->created_by);
                            $run->note('Task created');
                        }
                        $i++;
                        break;
                    case 'note':
                        if ($run->lead_id && trim((string) ($s['text'] ?? '')) !== '') {
                            self::history((int) $run->lead_id, (int) $bot->created_by, 'bot_note', 'Salesbot "'.$bot->name.'": '.Outbox::fill($s['text'], (int) $run->lead_id, $account));
                        }
                        $i++;
                        break;
                    case 'goto':
                        $i = self::target($s['to'] ?? 'end', $i, $n);
                        break;
                    case 'stop':
                        $i = -1;
                        break;
                    default:
                        $i++;
                }
            } catch (\Throwable $e) {
                $run->step = $i;
                $run->status = 'failed';
                $run->last_error = mb_substr($e->getMessage(), 0, 250);
                $run->note('Failed at step '.($i + 1).': '.$e->getMessage());
                $run->save();

                return;
            }
        }
        $run->step = max(0, $i);
        $run->status = 'done';
        $run->note($guard > self::MAX_STEPS_PER_PASS ? 'Stopped: too many steps in a row (check "Go to step" loops)' : 'Finished');
        $run->save();
    }

    /* ------------------------------------------------------------ helpers */

    private static function matchBot(WaLiteAccount $account, WaLiteChat $chat, string $text): ?Bot
    {
        $bots = Bot::where('admin_id', $account->admin_id)->where('is_active', true)
            ->whereIn('trigger', ['keyword', 'first_message', 'any_message'])->orderBy('id')->get()
            ->filter(fn (Bot $b) => $b->usesAccount((int) $account->id));
        if ($bots->isEmpty()) {
            return null;
        }
        $lower = mb_strtolower($text);
        foreach ($bots->where('trigger', 'keyword') as $b) {
            $cfg = (array) $b->trigger_config;
            $words = array_filter(array_map(fn ($w) => mb_strtolower(trim($w)), explode(',', (string) ($cfg['keywords'] ?? ''))));
            foreach ($words as $w) {
                if (($cfg['match'] ?? 'contains') === 'exact' ? $lower === $w : ($w !== '' && str_contains($lower, $w))) {
                    return $b;
                }
            }
        }
        $first = WaLiteMessage::where('chat_id', $chat->id)->where('from_me', false)->where('is_history', false)->count() <= 1
            && ! WaLiteMessage::where('chat_id', $chat->id)->where('from_me', true)->exists();
        if ($first && ($b = $bots->firstWhere('trigger', 'first_message'))) {
            return $b;
        }
        foreach ($bots->where('trigger', 'any_message') as $b) {
            $hours = max(1, (int) (($b->trigger_config['cooldown_hours'] ?? 24)));
            if (! BotRun::where('bot_id', $b->id)->where('chat_id', $chat->id)->where('created_at', '>=', now()->subHours($hours))->exists()) {
                return $b;
            }
        }

        return null;
    }

    /** [account, phone, chat id] for reaching a lead from a bot's numbers. */
    private static function reachLead(Bot $bot, int $leadId, int $adminId): array
    {
        $accounts = WaLiteAccount::where('admin_id', $adminId)->where('is_active', true)->get()
            ->filter(fn ($a) => $bot->usesAccount((int) $a->id) && $a->isConnected());
        if ($accounts->isEmpty()) {
            return [null, null, null];
        }
        $chat = WaLiteChat::whereIn('account_id', $accounts->pluck('id'))->where('lead_id', $leadId)->orderByDesc('last_message_at')->first();
        if ($chat) {
            return [$accounts->firstWhere('id', $chat->account_id), self::phoneOf($chat), $chat->id];
        }
        $owner = DB::table('leads')->where('id', $leadId)->value('assigned_to');
        $account = $accounts->firstWhere('user_id', $owner) ?: $accounts->first();

        return [$account, CrmBridge::primaryPhoneForLead($leadId), null];
    }

    private static function send(BotRun $run, ?WaLiteAccount $account, Bot $bot, array $s): void
    {
        if (! $account) {
            throw new \RuntimeException('The WhatsApp number for this conversation no longer exists.');
        }
        $text = $s['text'] ?? '';
        $media = null;
        if (! empty($s['template_id']) && ($tpl = Template::where('admin_id', $bot->admin_id)->find($s['template_id']))) {
            $text = $tpl->body;
            $media = $tpl->media();
            $tpl->increment('used_count');
        }
        $chatName = $run->chat_id ? WaLiteChat::whereKey($run->chat_id)->value('name') : null;
        $msg = Outbox::send($account, $run->phone, Outbox::fill($text, $run->lead_id ? (int) $run->lead_id : null, $account, $chatName), $media,
            'bot:'.$bot->id, $run->lead_id ? (int) $run->lead_id : null);
        if (! $run->chat_id) {
            $run->chat_id = $msg->chat_id;
        }
        $run->note('Sent: "'.mb_substr((string) $msg->body ?: ($msg->media_name ?: 'attachment'), 0, 60).'"');
    }

    private static function branch(array $cur, string $reply, int $i, int $n): int
    {
        $lower = mb_strtolower($reply);
        foreach ((array) ($cur['branches'] ?? []) as $b) {
            foreach (array_filter(array_map(fn ($w) => mb_strtolower(trim($w)), explode(',', (string) ($b['keywords'] ?? '')))) as $w) {
                if ($w !== '' && str_contains($lower, $w)) {
                    return self::target($b['to'] ?? 'next', $i, $n);
                }
            }
        }

        return self::target($cur['else_to'] ?? 'next', $i, $n);
    }

    /** "next" | "end" | step number (1-based) → index (-1 = end). */
    private static function target($to, int $i, int $n): int
    {
        if ($to === 'next' || $to === null || $to === '') {
            return $i + 1;
        }
        if ($to === 'end') {
            return -1;
        }
        $k = (int) $to - 1;

        return ($k >= 0 && $k < $n) ? $k : -1;
    }

    public static function tagLead(int $leadId, array $names, int $adminId, int $userId): void
    {
        $palette = ['#3D8AF7', '#2FB67C', '#F2994A', '#EB5757', '#9B51E0', '#00A3BF'];
        foreach ($names as $name) {
            $name = mb_substr(trim($name), 0, 50);
            if ($name === '') {
                continue;
            }
            $tagId = DB::table('tags')->where('admin_id', $adminId)->whereRaw('LOWER(name) = ?', [mb_strtolower($name)])->value('id');
            if (! $tagId) {
                $tagId = DB::table('tags')->insertGetId(['name' => $name, 'color' => $palette[crc32($name) % count($palette)], 'admin_id' => $adminId,
                    'created_by' => $userId ?: $adminId, 'created_at' => now(), 'updated_at' => now()]);
            }
            $exists = DB::table('taggables')->where('tag_id', $tagId)->where('taggable_type', \App\Models\Lead::class)->where('taggable_id', $leadId)->exists();
            if (! $exists) {
                DB::table('taggables')->insert(['tag_id' => $tagId, 'taggable_type' => \App\Models\Lead::class, 'taggable_id' => $leadId, 'created_at' => now(), 'updated_at' => now()]);
            }
        }
    }

    private static function moveStage(int $leadId, int $stageId, int $userId, string $botName): string
    {
        $lead = DB::table('leads')->where('id', $leadId)->first();
        $stage = DB::table(config('walite.crm.stages_table', 'pipleline_stages'))->where('id', $stageId)->first();
        if (! $lead || ! $stage) {
            return 'Stage step skipped: stage not found';
        }
        if ((int) $stage->pipeline_id !== (int) $lead->pipeline_id) {
            return 'Stage step skipped: "'.$stage->name.'" is in another pipeline';
        }
        if ((int) $lead->stage_id === $stageId) {
            return 'Already in '.$stage->name;
        }
        \App\BulkGate\Changes\Raw::update(\App\Models\Lead::class, [$leadId],
            fn () => DB::table('leads')->where('id', $leadId)->update(['stage_id' => $stageId, 'updated_at' => now()]));
        self::history($leadId, $userId ?: (int) $lead->admin_id, 'stage_changed', 'Moved to '.$stage->name.' by Salesbot "'.$botName.'"');

        return 'Moved to '.$stage->name;
    }

    private static function assign(int $leadId, int $userId, int $adminId, string $botName): string
    {
        $user = DB::table('users')->where('id', $userId)->where(fn ($q) => $q->where('id', $adminId)->orWhere('admin_id', $adminId))->first();
        if (! $user) {
            return 'Assign step skipped: user not found';
        }
        \App\BulkGate\Changes\Raw::update(\App\Models\Lead::class, [$leadId],
            fn () => DB::table('leads')->where('id', $leadId)->update(['assigned_to' => $userId, 'updated_at' => now()]));
        self::history($leadId, $userId, 'assigned', 'Assigned to '.$user->name.' by Salesbot "'.$botName.'"');

        return 'Assigned to '.$user->name;
    }

    private static function task(int $leadId, string $text, int $dueMinutes, int $userId): void
    {
        $lead = DB::table('leads')->where('id', $leadId)->first();
        DB::table('lead_reminders')->insert([
            'lead_id' => $leadId, 'pipeline_id' => $lead->pipeline_id ?? null, 'created_by' => $userId ?: ($lead->admin_id ?? null),
            'remind_at' => now()->addMinutes(max(0, $dueMinutes)), 'details' => mb_substr($text, 0, 2000), 'status' => 'pending',
            'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private static function history(int $leadId, int $userId, string $action, string $text): void
    {
        DB::table('lead_histories')->insert(['lead_id' => $leadId, 'user_id' => $userId, 'action' => $action,
            'description' => mb_substr($text, 0, 2000), 'meta' => json_encode(['source' => 'walite_bot']), 'created_at' => now(), 'updated_at' => now()]);
    }

    private static function phoneOf(WaLiteChat $chat): string
    {
        return $chat->phone ?: explode('@', (string) $chat->jid)[0];
    }

    public static function minutesLabel(int $m): string
    {
        if ($m % 1440 === 0) {
            return ($m / 1440).' day'.($m === 1440 ? '' : 's');
        }
        if ($m % 60 === 0) {
            return ($m / 60).' hour'.($m === 60 ? '' : 's');
        }

        return $m.' min';
    }
}
