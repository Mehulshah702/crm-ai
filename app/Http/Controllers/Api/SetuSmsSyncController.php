<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\SetuSms\Sync\AuthCheck;
use App\SetuSms\Sync\Changes;
use App\SetuSms\Sync\Companies;
use App\SetuSms\Sync\Directory;
use App\SetuSms\Sync\Fingerprint;
use App\SetuSms\Sync\Render;
use App\SetuSms\Sync\Rows;
use App\SetuSms\Sync\Status;
use App\SetuSms\Sync\Tables;
use App\SetuSms\Sync\Timeline;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;

/**
 * What Setu-SMS asks SetuCRM for, server to server, to keep its own copy of the data in step (docs/setu-sms-sync.md). POST /api/setusms/v1/...
 * Signed by VerifySetuSmsSignature (the same secret and scheme as Setu-SMS's events): 503 while the link is off, 401 for a bad signature.
 * Every call except companies and auth/check names its company (admin_id = the owner's user id): 404 no_company for an id that is not an owner account,
 * 403 company_off for a company switched off (setu_settings setusms.sync = 0).
 */
class SetuSmsSyncController extends Controller
{
    /** Validate the body; a failure is a plain 422 JSON answer, whatever the Accept header says. @return array|JsonResponse */
    private function input(Request $request, array $rules, bool $company = true)
    {
        $v = Validator::make($request->all(), $rules);
        if ($v->fails()) {
            return response()->json(['message' => $v->errors()->first(), 'code' => 'invalid', 'errors' => $v->errors()], 422);
        }
        $data = $v->validated();
        if ($company && ($why = Companies::problem((int) $data['admin_id']))) {
            return response()->json(['message' => $why === 'no_company' ? 'That is not a company.' : 'This company is not synced with Setu-SMS.', 'code' => $why], $why === 'no_company' ? 404 : 403);
        }

        return $data;
    }

    public function companies(): JsonResponse
    {
        return response()->json(['companies' => Companies::list()]);
    }

    public function authCheck(Request $request): JsonResponse
    {
        $d = $this->input($request, ['login' => 'required|string|max:190', 'password' => 'required|string|max:200', 'ip' => 'nullable|string|max:60'], false);
        if ($d instanceof JsonResponse) {
            return $d;
        }
        [$status, $answer] = AuthCheck::check($d['login'], $d['password']);
        if ($status === 200) {
            Status::called('auth/check', (int) $answer['user']['company_id']);
        }

        return response()->json($answer, $status);
    }

    public function directory(Request $request): JsonResponse
    {
        $d = $this->input($request, ['admin_id' => 'required|integer', 'hash' => 'nullable|string|max:64']);
        if ($d instanceof JsonResponse) {
            return $d;
        }
        Status::called('directory', (int) $d['admin_id']);

        return response()->json(Directory::answer((int) $d['admin_id'], $d['hash'] ?? null));
    }

    public function rows(Request $request): JsonResponse
    {
        $d = $this->input($request, ['admin_id' => 'required|integer', 'table' => 'required|in:'.implode(',', Tables::BIG), 'after_id' => 'nullable|integer|min:0', 'limit' => 'nullable|integer|min:1|max:'.Rows::MAX_LIMIT]);
        if ($d instanceof JsonResponse) {
            return $d;
        }
        Status::called('rows', (int) $d['admin_id']);
        $page = Rows::page($d['table'], (int) $d['admin_id'], (int) ($d['after_id'] ?? 0), (int) ($d['limit'] ?? 0));

        return response()->json(['table' => $d['table'], 'rows' => $page['rows'], 'next_after_id' => $page['next_after_id']]);
    }

    public function changes(Request $request): JsonResponse
    {
        $d = $this->input($request, ['admin_id' => 'required|integer', 'cursor' => 'nullable|integer|min:0', 'limit' => 'nullable|integer|min:1|max:'.Rows::MAX_LIMIT]);
        if ($d instanceof JsonResponse) {
            return $d;
        }
        $cursor = isset($d['cursor']) ? (int) $d['cursor'] : null;   // null / absent = from now; a number (0 too) = after that sequence
        $answer = Changes::read((int) $d['admin_id'], $cursor, isset($d['limit']) ? (int) $d['limit'] : null);
        // the card compares the cursor Setu-SMS sent with the log; "from now" counts as being where the answer says, a reset leaves the last one
        Status::called('changes', (int) $d['admin_id'], ['cursor' => $answer['reset'] ? null : ($cursor ?? $answer['next_cursor'])]);

        return response()->json($answer);
    }

    public function fingerprint(Request $request): JsonResponse
    {
        $d = $this->input($request, ['admin_id' => 'required|integer']);
        if ($d instanceof JsonResponse) {
            return $d;
        }
        Status::called('fingerprint', (int) $d['admin_id']);

        return response()->json(Fingerprint::of((int) $d['admin_id']));
    }

    public function render(Request $request): JsonResponse
    {
        $d = $this->input($request, ['admin_id' => 'required|integer', 'template_id' => 'nullable|integer', 'message' => 'nullable|string|max:5000', 'lead_id' => 'nullable|integer',
            'phone' => 'nullable|string|max:40', 'name' => 'nullable|string|max:190']);
        if ($d instanceof JsonResponse) {
            return $d;
        }
        [$status, $answer] = Render::make((int) $d['admin_id'], isset($d['template_id']) ? (int) $d['template_id'] : null, $d['message'] ?? null,
            isset($d['lead_id']) ? (int) $d['lead_id'] : null, $d['phone'] ?? null, $d['name'] ?? null);
        Status::called('render', (int) $d['admin_id']);

        return response()->json($answer, $status);
    }

    public function timeline(Request $request): JsonResponse
    {
        $d = $this->input($request, ['admin_id' => 'required|integer', 'key' => 'required|string|max:120', 'lead_id' => 'required|integer', 'user_id' => 'nullable|integer', 'action' => 'required|string|max:60',
            'description' => 'required|string', 'meta' => 'nullable|array', 'at' => 'nullable|string|max:40']);
        if ($d instanceof JsonResponse) {
            return $d;
        }
        [$status, $answer] = Timeline::write((int) $d['admin_id'], $d['key'], (int) $d['lead_id'], isset($d['user_id']) ? (int) $d['user_id'] : null, $d['action'], $d['description'], $d['meta'] ?? null, $d['at'] ?? null);
        Status::called('timeline', (int) $d['admin_id']);

        return response()->json($answer, $status);
    }
}
