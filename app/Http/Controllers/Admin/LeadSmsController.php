<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Lead;
use App\SetuSms\SetuSms;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * The SMS tab of a lead (pipelines → lead): the conversation with the customer and a box to text them.
 * The SMS themselves belong to Setu-SMS (the separate SMS website and app); this asks it, signed (app/SetuSms/SetuSms.php), and passes the answer on.
 * Who may open the lead is SetuCRM's own rule (Lead::visibleTo); the role permissions sms_chat.view / sms_chat.send are enforced by PermissionGate.
 */
class LeadSmsController extends Controller
{
    private function lead(int $id): Lead
    {
        return Lead::visibleTo(auth()->user())->where('leads.id', $id)->firstOrFail();
    }

    private function answer(bool $ok, array $r, int $okStatus = 200): JsonResponse
    {
        if ($ok) {
            return response()->json($r, $okStatus);
        }

        return response()->json(['error' => $r['message'], 'message' => $r['message'], 'code' => $r['code'] ?? null], (int) ($r['status'] ?? 502));
    }

    /** GET setusms/lead/{lead}/messages?after_id=&mark_read=1 */
    public function messages(Request $request, int $lead): JsonResponse
    {
        [$ok, $r] = SetuSms::leadMessages($request->user(), $this->lead($lead), max(0, (int) $request->query('after_id')), $request->boolean('mark_read'));

        return $this->answer($ok, $r);
    }

    /** POST setusms/lead/{lead}/send {text, ref, phone?} */
    public function send(Request $request, int $lead): JsonResponse
    {
        $v = $request->validate(['text' => 'required|string|max:1600', 'ref' => 'required|string|max:120', 'phone' => 'nullable|string|max:30']);
        [$ok, $r] = SetuSms::leadSend($request->user(), $this->lead($lead), trim($v['text']), $v['ref'], $v['phone'] ?? null);

        return $this->answer($ok, $r, ! empty($r['duplicate']) ? 200 : 201);
    }
}
