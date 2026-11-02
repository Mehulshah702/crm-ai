<?php

namespace App\SetuGroups\Http;

use App\Http\Controllers\Controller;
use App\SetuGroups\Services\Groups;
use App\WaLite\Models\WaLiteAccount;
use App\WaLite\Models\WaLiteChat;
use App\WaLite\Services\Access;
use App\WaLite\Services\GatewayClient;
use Illuminate\Support\Facades\Storage;

/** WhatsApp profile pictures of chats and groups, fetched through the gateway and kept for 3 days (people without one: 1 day). */
class AvatarController extends Controller
{
    private function serve(?WaLiteAccount $account, string $jid, GatewayClient $gateway)
    {
        $disk = Storage::disk(config('walite.media_disk', 'local'));
        $file = 'walite/avatars/'.md5($jid).'.jpg';
        $none = 'walite/avatars/'.md5($jid).'.none';
        $fresh = fn ($p, $days) => $disk->exists($p) && $disk->lastModified($p) > time() - $days * 86400;
        if (! $fresh($file, 3) && ! $fresh($none, 1) && $account && $account->status === 'connected') {
            $bytes = $gateway->avatar($account, $jid);
            if ($bytes) {
                $disk->put($file, $bytes);
                $disk->delete($none);
            } else {
                $disk->put($none, '');
            }
        }
        abort_unless($disk->exists($file) && ! $fresh($none, 1), 404);

        return response($disk->get($file), 200, ['Content-Type' => 'image/jpeg', 'Cache-Control' => 'private, max-age=86400']);
    }

    public function chat(int $chat, GatewayClient $gateway)
    {
        $c = WaLiteChat::with('account')->findOrFail($chat);
        Access::abortUnlessChat($c);
        $jid = $c->phone ? $c->phone.'@s.whatsapp.net' : $c->jid;

        return $this->serve($c->account, $jid, $gateway);
    }

    public function group(int $group, GatewayClient $gateway)
    {
        $g = Groups::find($group);

        return $this->serve(Groups::anyMemberAccount($g), $g->jid, $gateway);
    }
}
