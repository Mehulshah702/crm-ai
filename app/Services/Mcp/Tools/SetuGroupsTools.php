<?php

namespace App\Services\Mcp\Tools;

use App\Exceptions\McpToolException;
use App\Models\User;
use App\Services\Mcp\ToolModule;
use App\Services\Mcp\Tools\Concerns\ActsAsAdmin;
use App\SetuGroups\Http\GroupsController;
use App\SetuGroups\Http\SharesController;
use App\SetuGroups\Services\Groups;
use App\WaLite\Models\WaLiteAccount;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpKernel\Exception\HttpException;

/**
 * WhatsApp groups as CRM objects (WhatsApp Lite → Groups) and shared leads.
 *
 * Complements WhatsappLiteTools (walite_list_groups / walite_send_group_message /
 * walite_list_group_messages / edit / delete): here you choose which groups of a number the
 * CRM may see, read a group's members and settings, link it to a lead, turn a member into a
 * lead, remove a group from the CRM, manage office / company numbers (never leads), the
 * company's group and sharing settings, and share leads with colleagues.
 *
 * Everything runs through the real GroupsController / SharesController as the tenant admin
 * (or, with as_user_id, one of the tenant's users), so visibility rules and history match the UI.
 */
class SetuGroupsTools implements ToolModule
{
    use ActsAsAdmin;

    /** Company settings: tool field => [settings key, kind] */
    private const SETTINGS = [
        'auto_share_all'      => ['groups.auto_share_all', 'bool', 'Every group of every linked number is visible in the CRM (otherwise only groups a member shared).'],
        'match_profile_phone' => ['groups.match_profile_phone', 'bool', 'A user whose profile phone is a group member sees that group.'],
        'post_mode'           => ['groups.post_mode', 'mode', '"own": members post from their own number; "company": also through the group\'s posting number.'],
        'prefix_name'         => ['groups.prefix_name', 'bool', 'A company number puts "Name:" in front of the text.'],
        'download_media'      => ['groups.download_media', 'bool', 'Download group photos and files.'],
        'create_leads'        => ['groups.create_leads', 'bool', 'Every shared group gets its own lead on the board.'],
        'lead_stage_id'       => ['groups.lead_stage_id', 'stage', 'Stage for group leads (from list_pipelines); 0 = automatic.'],
        'shares_enabled'      => ['shares.enabled', 'bool', 'Leads can be shared with colleagues.'],
        'shares_auto_from_groups' => ['shares.auto_from_groups', 'bool', 'Linking a group to a lead shares the lead with the group\'s CRM members.'],
        'shares_allow_edit'   => ['shares.allow_edit', 'bool', 'People a lead is shared with may change its fields, stage and owner.'],
        'shares_default_stage_id' => ['shares.default_stage_id', 'stage', 'Where shared leads land when a person has not chosen (from list_pipelines); 0 = automatic.'],
    ];

    public function tools(): array
    {
        $int  = fn (string $d) => ['type' => 'integer', 'description' => $d];
        $str  = fn (string $d) => ['type' => 'string', 'description' => $d];
        $bool = fn (string $d) => ['type' => 'boolean', 'description' => $d];
        $obj  = fn (array $props, array $required = []) => array_filter([
            'type'                 => 'object',
            'properties'           => $props ?: (object) [],
            'required'             => $required,
            'additionalProperties' => false,
        ], fn ($v) => $v !== []);

        $group  = $int('A group shared into the CRM, from walite_list_groups.');
        $lead   = $int('From list_leads, search_pipeline_leads or find_contact.');
        $asUser = $int('Optional: act as this user of the tenant (from list_users) instead of the company admin.');

        $settingProps = [];
        foreach (self::SETTINGS as $field => [$key, $kind, $desc]) {
            $settingProps[$field] = match ($kind) {
                'bool'  => $bool($desc),
                'mode'  => ['type' => 'string', 'enum' => ['own', 'company'], 'description' => $desc],
                'stage' => $int($desc),
            };
        }

        return [
            // --- Groups of a number / sharing into the CRM
            'groups_list_number_groups' => [
                'description' => 'All WhatsApp groups one of our WhatsApp Lite numbers is in ("Choose groups"), refreshed from the phone when it is connected, with whether each is shared into the CRM. Private groups are listed here but their messages are not stored until shared with groups_set_shared.',
                'schema'      => $obj(['account_id' => $int('From walite_list_accounts.')], ['account_id']),
                'handler'     => fn (User $admin, array $args) => $this->controller($admin, GroupsController::class, 'numberGroups', [], 'GET', $this->accountId($admin, $args)),
            ],
            'groups_set_shared' => [
                'description' => 'Share one of a number\'s groups into the CRM (its CRM members can then read it and its messages are stored; a group lead may be created), or make it private again (messages already saved stay).',
                'schema'      => $obj([
                    'account_id' => $int('The number that is in the group, from walite_list_accounts.'),
                    'group_id'   => $int('From groups_list_number_groups.'),
                    'shared'     => $bool('true to share into the CRM, false to make it private.'),
                ], ['account_id', 'group_id', 'shared']),
                'handler'     => fn (User $admin, array $args) => $this->setShared($admin, $args),
            ],

            // --- One shared group
            'groups_get' => [
                'description' => 'Details of a shared group: description, admins-only flag, the linked lead, members (with colleague / office / lead tags), which of our numbers are in it, who it is shared with, posting number and media setting.',
                'schema'      => $obj(['group_id' => $group], ['group_id']),
                'handler'     => fn (User $admin, array $args) => $this->controller($admin, GroupsController::class, 'info', [], 'GET', $this->groupId($admin, $args)),
            ],
            'groups_update' => [
                'description' => 'Group settings (admin): the company number that posts in this group for colleagues without their own number, and whether photos/files are downloaded. Only the fields you send change.',
                'schema'      => $obj([
                    'group_id'           => $group,
                    'posting_account_id' => $int('One of our numbers that is a member of the group (see groups_get numbers); 0 to clear.'),
                    'download_media'     => $bool('Download photos and files from this group.'),
                ], ['group_id']),
                'handler'     => fn (User $admin, array $args) => $this->updateGroup($admin, $args),
            ],
            'groups_link_lead' => [
                'description' => 'Link a shared group to a lead (its CRM members then share that lead), or unlink it with lead_id 0.',
                'schema'      => $obj(['group_id' => $group, 'lead_id' => $int('The lead to link; 0 to unlink.')], ['group_id', 'lead_id']),
                'handler'     => fn (User $admin, array $args) => $this->linkLead($admin, $args),
            ],
            'groups_create_member_lead' => [
                'description' => 'Create a lead for a group member who is not in the CRM yet (in the acting user\'s pipeline). Office / company numbers cannot become leads.',
                'schema'      => $obj(['group_id' => $group, 'member_id' => $int('The member id from groups_get members.'), 'as_user_id' => $asUser], ['group_id', 'member_id']),
                'handler'     => fn (User $admin, array $args) => $this->memberLead($admin, $args),
            ],
            'groups_remove' => [
                'description' => 'Remove a group from the CRM: nobody sees it, no more messages are saved, its shared leads go. Optionally also delete its saved messages and files, and the group\'s lead. Without confirm:true this only previews the impact. Sharing it again (groups_set_shared) brings it back.',
                'schema'      => $obj([
                    'group_id'        => $group,
                    'delete_messages' => $bool('Also delete the saved messages and files of the group.'),
                    'delete_lead'     => $bool('Also delete the group\'s lead.'),
                    'confirm'         => $bool('true to remove; leave out to preview.'),
                ], ['group_id']),
                'handler'     => fn (User $admin, array $args) => $this->remove($admin, $args),
            ],

            // --- Company settings
            'groups_get_settings' => [
                'description' => 'Company settings for WhatsApp groups and shared leads (Groups → Settings).',
                'schema'      => $obj([]),
                'handler'     => fn (User $admin, array $args) => $this->getSettings($admin),
            ],
            'groups_update_settings' => [
                'description' => 'Change company settings for WhatsApp groups and shared leads. Only the fields you send change. Turning on group leads creates the missing group leads straight away.',
                'schema'      => $obj($settingProps),
                'handler'     => fn (User $admin, array $args) => $this->updateSettings($admin, $args),
            ],

            // --- Office / company numbers
            'groups_list_office_numbers' => [
                'description' => 'Office / company numbers: colleagues, suppliers etc. whose WhatsApp chats and group memberships are never turned into leads.',
                'schema'      => $obj([]),
                'handler'     => fn (User $admin, array $args) => $this->controller($admin, GroupsController::class, 'officeList', [], 'GET'),
            ],
            'groups_add_office_number' => [
                'description' => 'Mark a number as office / company so it is never a lead. Give phone (with country code) or member_id of a group member. Existing chats and group members with that number are unlinked from their leads (the leads themselves stay).',
                'schema'      => $obj([
                    'phone'     => $str('Mobile number with country code, e.g. 919876543210.'),
                    'name'      => $str('Optional label, e.g. "Accounts office".'),
                    'member_id' => $int('Instead of phone: a member id from groups_get.'),
                ]),
                'handler'     => fn (User $admin, array $args) => $this->addOffice($admin, $args),
            ],
            'groups_remove_office_number' => [
                'description' => 'Stop treating a number as office / company (its future chats can become leads again).',
                'schema'      => $obj(['office_id' => $int('From groups_list_office_numbers.')], ['office_id']),
                'handler'     => fn (User $admin, array $args) => $this->removeOffice($admin, $args),
            ],

            // --- Shared leads
            'groups_lead_shares' => [
                'description' => 'Who has a lead and who it is shared with (each person\'s own pipeline and stage), the WhatsApp groups linked to it with their members, and colleagues it can still be shared with.',
                'schema'      => $obj(['lead_id' => $lead, 'as_user_id' => $asUser], ['lead_id']),
                'handler'     => fn (User $admin, array $args) => $this->controller($this->actor($admin, $args), SharesController::class, 'info', [], 'GET', $this->leadId($admin, $args)),
            ],
            'groups_share_lead' => [
                'description' => 'Share a lead with a colleague: it appears in their pipeline too (in their chosen stage), while the owner keeps it.',
                'schema'      => $obj(['lead_id' => $lead, 'user_id' => $int('The colleague, from list_users.'), 'as_user_id' => $asUser], ['lead_id', 'user_id']),
                'handler'     => fn (User $admin, array $args) => $this->shareLead($admin, $args),
            ],
            'groups_unshare_lead' => [
                'description' => 'Stop sharing a lead with one person (the share id is in groups_lead_shares people[].id). The lead stays with its owner.',
                'schema'      => $obj(['share_id' => $int('From groups_lead_shares people[].id.'), 'as_user_id' => $asUser], ['share_id']),
                'handler'     => fn (User $admin, array $args) => $this->unshare($admin, $args),
            ],
            'groups_move_shared_lead' => [
                'description' => 'Move a shared lead to another stage in the pipeline of the person it is shared with (their own place only; the owner\'s stage is unchanged).',
                'schema'      => $obj([
                    'share_id' => $int('From groups_lead_shares people[].id.'),
                    'stage_id' => $int('Target stage, from list_pipelines.'),
                ], ['share_id', 'stage_id']),
                'handler'     => fn (User $admin, array $args) => $this->moveShare($admin, $args),
            ],
            'groups_set_share_destination' => [
                'description' => 'Where leads shared with a user land (a stage of one of their pipelines), optionally moving the shared leads they already have there. stage_id 0 resets to the default place.',
                'schema'      => $obj([
                    'stage_id'      => $int('From list_pipelines; 0 = default.'),
                    'move_existing' => $bool('Also move the user\'s existing shared leads there.'),
                    'as_user_id'    => $int('Whose destination (from list_users). Default the company admin.'),
                ], ['stage_id']),
                'handler'     => fn (User $admin, array $args) => $this->shareDestination($admin, $args),
            ],
            'groups_create_share_stage' => [
                'description' => 'Add a "Group leads" stage (or another name) at the end of a pipeline and make it where shared leads land for the user.',
                'schema'      => $obj([
                    'pipeline_id' => $int('From list_pipelines.'),
                    'name'        => $str('Stage name, default "Group leads".'),
                    'as_user_id'  => $int('For which user (from list_users). Default the company admin.'),
                ], ['pipeline_id']),
                'handler'     => fn (User $admin, array $args) => $this->createShareStage($admin, $args),
            ],
            'groups_lead_group_messages' => [
                'description' => 'Messages of the WhatsApp groups linked to a lead (as on the lead timeline), newest first, up to 300.',
                'schema'      => $obj(['lead_id' => $lead], ['lead_id']),
                'handler'     => fn (User $admin, array $args) => $this->controller($admin, SharesController::class, 'groupMessages', [], 'GET', $this->leadId($admin, $args)),
            ],
        ];
    }

    /* ------------------------------------------------------------ helpers */

    /**
     * The user to act as. These permissions are normally checked by the route middleware
     * (SetuPro PermissionGate), which a direct controller call skips, so they are checked here.
     */
    private function actor(User $admin, array $args, string $field = 'as_user_id', ?string $permission = null): User
    {
        if (empty($args[$field])) {
            return $admin;
        }
        $this->assertTenantUser($this->adminIdOf($admin), $args[$field], $field);
        $user = User::findOrFail((int) $args[$field]);
        if ($permission && class_exists(\App\SetuPro\Services\Perm::class) && ! \App\SetuPro\Services\Perm::allows($permission, $user)) {
            throw new McpToolException("{$user->name}'s role does not allow this (".str_replace(['.', '_'], [': ', ' '], $permission).'). Tick it in Users → Roles, or leave out as_user_id to act as the admin.');
        }

        return $user;
    }

    /** Run a controller action as $user and return its JSON; aborts and error responses become tool errors. */
    private function controller(User $user, string $class, string $method, array $input = [], string $http = 'POST', mixed ...$extra): array
    {
        $request = Request::create('/mcp', $http, $input);
        $request->headers->set('Accept', 'application/json');
        $request->setUserResolver(fn () => $user);
        $params = (new \ReflectionMethod($class, $method))->getParameters();
        $args = [];
        foreach ($params as $p) {
            $type = (string) $p->getType();
            if ($type === Request::class) {
                $args[] = $request;
            } elseif (in_array($type, ['int', 'string'], true)) {
                $args[] = array_shift($extra);
            } else {
                $args[] = app($type);      // services such as GatewayClient / GroupIngestor
            }
        }

        return $this->actingAs($user, function () use ($class, $method, $args) {
            try {
                $response = app($class)->{$method}(...$args);
            } catch (ModelNotFoundException $e) {
                throw new McpToolException('Not found for this tenant.');
            } catch (HttpException $e) {
                throw new McpToolException($e->getMessage() ?: ($e->getStatusCode() === 404 ? 'Not found for this tenant (or not visible to this user).' : 'Request failed with HTTP '.$e->getStatusCode().'.'));
            }
            if (! $response instanceof JsonResponse) {
                return ['ok' => true];
            }
            $data = $response->getData(true);
            if ($response->getStatusCode() >= 400) {
                throw new McpToolException((string) ($data['error'] ?? $data['message'] ?? 'Request failed with HTTP '.$response->getStatusCode().'.'));
            }

            return is_array($data) ? $data : ['result' => $data];
        });
    }

    private function accountId(User $admin, array $args): int
    {
        $id = (int) ($args['account_id'] ?? 0);
        if (! WaLiteAccount::where('admin_id', $this->adminIdOf($admin))->where('id', $id)->exists()) {
            throw new McpToolException("account_id {$id} is not a WhatsApp Lite number of this tenant. Use walite_list_accounts.");
        }

        return $id;
    }

    /** A group of this tenant that is shared into the CRM. */
    private function groupId(User $admin, array $args): int
    {
        $id = (int) ($args['group_id'] ?? 0);
        $g = DB::table('walite_groups')->where('admin_id', $this->adminIdOf($admin))->where('id', $id)->first();
        if (! $g || ! $this->actingAs($admin, fn () => Groups::canSee($g, $admin))) {
            throw new McpToolException("group_id {$id} was not found, or the group is not shared into the CRM. Use walite_list_groups (or groups_list_number_groups + groups_set_shared).");
        }

        return $id;
    }

    private function leadId(User $admin, array $args): int
    {
        $id = (int) ($args['lead_id'] ?? 0);
        if (! DB::table('leads')->where('id', $id)->where('admin_id', $this->adminIdOf($admin))->whereNull('deleted_at')->exists()) {
            throw new McpToolException("lead_id {$id} was not found for this tenant. Use list_leads.");
        }

        return $id;
    }

    /* -------------------------------------------------------------- tools */

    private function setShared(User $admin, array $args): array
    {
        $accountId = $this->accountId($admin, $args);
        $groupId = (int) ($args['group_id'] ?? 0);
        if (! DB::table('walite_groups')->where('admin_id', $this->adminIdOf($admin))->where('id', $groupId)->exists()) {
            throw new McpToolException("group_id {$groupId} is not a group of this tenant. Use groups_list_number_groups.");
        }
        // With "share every group" on, the per-number switch is ignored, so "private" would not stick.
        if (empty($args['shared']) && Groups::on($this->adminIdOf($admin), 'groups.auto_share_all')) {
            throw new McpToolException('Every group is shared automatically for this company (groups.auto_share_all), so it cannot be made private on its own. Turn that off with groups_update_settings, or take the group out with groups_remove.');
        }

        return $this->controller($admin, GroupsController::class, 'share',
            ['account_id' => $accountId, 'group_id' => $groupId, 'shared' => ! empty($args['shared']) ? 1 : 0], 'POST');
    }

    private function updateGroup(User $admin, array $args): array
    {
        $id = $this->groupId($admin, $args);
        $g = DB::table('walite_groups')->where('id', $id)->first();
        if (array_key_exists('posting_account_id', $args)) {
            $posting = (int) $args['posting_account_id'] ?: null;
        } else {
            // keep the current posting number, unless it has left the group (the controller would refuse it)
            $posting = $g->posting_account_id && DB::table('walite_group_accounts')->where('group_id', $id)
                ->where('account_id', $g->posting_account_id)->where('is_member', 1)->exists() ? (int) $g->posting_account_id : null;
        }
        $download = array_key_exists('download_media', $args) ? (bool) $args['download_media'] : (bool) $g->download_media;
        $out = $this->controller($admin, GroupsController::class, 'posting', ['posting_account_id' => $posting, 'download_media' => $download ? 1 : 0], 'POST', $id);

        return $out + ['group_id' => $id, 'posting_account_id' => $posting, 'download_media' => $download];
    }

    private function linkLead(User $admin, array $args): array
    {
        $id = $this->groupId($admin, $args);
        $leadId = (int) ($args['lead_id'] ?? 0);
        if ($leadId) {
            $this->leadId($admin, $args);
        }

        return $this->controller($admin, GroupsController::class, 'link', $leadId ? ['lead_id' => $leadId] : [], 'POST', $id);
    }

    private function memberLead(User $admin, array $args): array
    {
        $id = $this->groupId($admin, $args);
        $user = $this->actor($admin, $args, 'as_user_id', 'whatsapp_lite.groups');

        return $this->controller($user, GroupsController::class, 'memberLead', [], 'POST', $id, (int) ($args['member_id'] ?? 0));
    }

    private function shareDestination(User $admin, array $args): array
    {
        $stageId = (int) ($args['stage_id'] ?? 0);
        if ($stageId) {
            // the controller would quietly treat a stage of another company as "default place"
            $this->ownedStage($this->adminIdOf($admin), $stageId);
        }

        return $this->controller($this->actor($admin, $args), SharesController::class, 'destination',
            ['stage_id' => $stageId, 'move_existing' => ! empty($args['move_existing']) ? 1 : 0], 'POST');
    }

    private function remove(User $admin, array $args): array
    {
        $id = $this->groupId($admin, $args);
        $g = DB::table('walite_groups')->where('id', $id)->first();
        if (($args['confirm'] ?? false) !== true) {
            return [
                'preview' => [
                    'group_id'        => $id,
                    'name'            => $g->subject ?: 'Group',
                    'saved_messages'  => DB::table('walite_group_messages')->where('group_id', $id)->count(),
                    'shared_leads'    => DB::table('setu_lead_shares')->where('group_id', $id)->where('source', 'group')->count(),
                    'lead_id'         => $g->lead_id ? (int) $g->lead_id : null,
                    'delete_messages' => ! empty($args['delete_messages']),
                    'delete_lead'     => ! empty($args['delete_lead']) && $g->lead_id,
                ],
                'message' => 'Nothing was changed. Call groups_remove again with confirm: true to remove this group from the CRM.',
            ];
        }

        return $this->controller($admin, GroupsController::class, 'remove',
            ['delete_messages' => ! empty($args['delete_messages']) ? 1 : 0, 'delete_lead' => ! empty($args['delete_lead']) ? 1 : 0], 'POST', $id);
    }

    private function getSettings(User $admin): array
    {
        $adminId = $this->adminIdOf($admin);
        $cur = Groups::settings($adminId);
        $out = [];
        foreach (self::SETTINGS as $field => [$key, $kind]) {
            $v = $cur[$key] ?? '';
            $out[$field] = match ($kind) {
                'bool'  => $v === '1',
                'mode'  => $v ?: 'own',
                'stage' => $v !== '' ? (int) $v : null,
            };
        }

        return ['settings' => $out];
    }

    private function updateSettings(User $admin, array $args): array
    {
        $adminId = $this->adminIdOf($admin);
        $cur = $this->getSettings($admin)['settings'];
        $input = [];
        foreach (self::SETTINGS as $field => [$key, $kind]) {
            $v = array_key_exists($field, $args) ? $args[$field] : $cur[$field];
            if ($kind === 'stage' && array_key_exists($field, $args) && (int) $v) {
                $this->ownedStage($adminId, $v, $field);
            }
            // saveSettings reads the settings key with dots turned into underscores.
            $name = str_replace('.', '_', $key);
            $input[$kind === 'mode' ? 'groups_post_mode' : $name] = match ($kind) {
                'bool'  => $v ? 1 : 0,
                'mode'  => in_array($v, ['own', 'company'], true) ? $v : 'own',
                'stage' => (int) $v,
            };
        }
        $out = $this->controller($admin, GroupsController::class, 'saveSettings', $input, 'POST');

        return $out + $this->getSettings($admin);
    }

    private function addOffice(User $admin, array $args): array
    {
        if (empty($args['phone']) && empty($args['member_id'])) {
            throw new McpToolException('Give phone or member_id.');
        }

        return $this->controller($admin, GroupsController::class, 'officeAdd', array_filter([
            'phone' => $args['phone'] ?? null, 'name' => $args['name'] ?? null, 'member_id' => $args['member_id'] ?? null,
        ], fn ($v) => $v !== null && $v !== ''), 'POST');
    }

    private function removeOffice(User $admin, array $args): array
    {
        $id = (int) ($args['office_id'] ?? 0);
        if (! DB::table('setu_office_contacts')->where('admin_id', $this->adminIdOf($admin))->where('id', $id)->exists()) {
            throw new McpToolException("office_id {$id} was not found for this tenant. Use groups_list_office_numbers.");
        }

        return $this->controller($admin, GroupsController::class, 'officeRemove', [], 'DELETE', $id);
    }

    private function shareLead(User $admin, array $args): array
    {
        $adminId = $this->adminIdOf($admin);
        $leadId = $this->leadId($admin, $args);
        $this->assertTenantUser($adminId, $args['user_id'] ?? 0);
        $out = $this->controller($this->actor($admin, $args, 'as_user_id', 'lead_shares.manage'), SharesController::class, 'store', ['lead_id' => $leadId, 'user_id' => (int) $args['user_id']], 'POST');
        $share = DB::table('setu_lead_shares')->where('lead_id', $leadId)->where('user_id', (int) $args['user_id'])->first();

        return $out + ['share_id' => $share ? (int) $share->id : null];
    }

    private function share(User $admin, mixed $id): object
    {
        return DB::table('setu_lead_shares')->where('admin_id', $this->adminIdOf($admin))->where('id', (int) $id)->first()
            ?? throw new McpToolException("share_id {$id} was not found for this tenant. Use groups_lead_shares.");
    }

    private function unshare(User $admin, array $args): array
    {
        $s = $this->share($admin, $args['share_id'] ?? 0);

        return $this->controller($this->actor($admin, $args, 'as_user_id', 'lead_shares.manage'), SharesController::class, 'destroy', [], 'DELETE', (int) $s->id);
    }

    private function moveShare(User $admin, array $args): array
    {
        $s = $this->share($admin, $args['share_id'] ?? 0);
        $this->ownedStage($this->adminIdOf($admin), $args['stage_id'] ?? 0);
        // The controller only lets the person the lead is shared with move their own place.
        $owner = User::find((int) $s->user_id) ?? throw new McpToolException('The user this lead is shared with no longer exists.');

        return $this->controller($owner, SharesController::class, 'stage', ['stage_id' => (int) $args['stage_id']], 'POST', (int) $s->id);
    }

    private function createShareStage(User $admin, array $args): array
    {
        $this->ownedPipeline($this->adminIdOf($admin), $args['pipeline_id'] ?? 0);

        return $this->controller($this->actor($admin, $args), SharesController::class, 'createStage',
            array_filter(['pipeline_id' => (int) $args['pipeline_id'], 'name' => $args['name'] ?? null]), 'POST');
    }
}
