<?php

namespace App\SetuPro\Http;

use App\Models\User;
use App\SetuPro\Services\Calls;
use App\SetuPro\Services\Duplicates;
use App\SetuPro\Services\Pro;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

/**
 * API for the telecaller app. Auth: "Authorization: Bearer setu_…" (a token made on the Calls settings page).
 * Each token acts as one employee.
 */
class ApiController extends Controller
{
    private function user(Request $request): User
    {
        $plain = (string) $request->bearerToken();
        $t = $plain !== '' ? DB::table('setu_api_tokens')->where('token_hash', hash('sha256', $plain))->first() : null;
        abort_unless($t, 401, 'Invalid or missing API token.');
        $u = User::find($t->user_id);
        abort_unless($u, 401, 'The token\'s user no longer exists.');
        DB::table('setu_api_tokens')->where('id', $t->id)->update(['last_used_at' => now()]);
        Auth::setUser($u);

        return $u;
    }

    public function me(Request $request)
    {
        $u = $this->user($request);
        $r = Calls::route($u);

        return response()->json(['id' => $u->id, 'name' => $u->name, 'company_id' => Pro::adminId($u),
            'new_leads_go_to' => $r ? ['pipeline' => DB::table('pipelines')->where('id', $r[0])->value('name'), 'stage' => DB::table('pipleline_stages')->where('id', $r[1])->value('name')] : null]);
    }

    /** Caller ID: who is calling, whose lead, which stage. */
    public function lookup(Request $request)
    {
        $u = $this->user($request);
        $phone = (string) $request->input('phone', '');
        abort_unless(Pro::phoneKey($phone), 422, 'phone is required');

        return response()->json(['leads' => Duplicates::find(Pro::adminId($u), $phone, $u, 5)]);
    }

    /**
     * Log a call. Body (JSON): phone*, direction* (in|out), status (answered|missed|rejected|busy|failed|no_answer),
     * started_at (ISO 8601), duration (seconds), external_id (the app's own id: sending it again updates the same call),
     * name (caller name from the phone's contacts), transcript (optional, if the app transcribes itself).
     */
    public function storeCall(Request $request)
    {
        $u = $this->user($request);
        $d = $request->validate(['phone' => 'required|string|max:30', 'direction' => 'required|string|in:in,out,incoming,outgoing,inbound,outbound',
            'status' => 'nullable|string|max:20', 'started_at' => 'nullable|date', 'duration' => 'nullable|integer|min:0|max:86400',
            'external_id' => 'nullable|string|max:120', 'name' => 'nullable|string|max:120', 'transcript' => 'nullable|string|max:200000']);
        [$call, $leadId, $result] = Calls::log($u, $d);
        if (! empty($d['transcript'])) {
            Calls::analyse($call->id);
        }

        return response()->json(['call_id' => $call->id, 'lead_id' => $leadId, 'lead' => $result, 'lead_url' => $leadId ? Pro::leadUrl($leadId) : null], $result === 'created' ? 201 : 200);
    }

    /** Upload the recording (multipart field "file"). AI analysis runs in the background within a minute. */
    public function storeRecording(Request $request, int $id)
    {
        $u = $this->user($request);
        $call = DB::table('setu_calls')->where('id', $id)->where('admin_id', Pro::adminId($u))->first();
        abort_unless($call, 404, 'Unknown call');
        $request->validate(['file' => 'required|file|max:'.(config('setupro.recording_max_mb') * 1024)]);
        Calls::storeRecording($call, $request->file('file'));

        return response()->json(['ok' => true, 'call_id' => $call->id, 'analysis' => 'queued']);
    }
}
