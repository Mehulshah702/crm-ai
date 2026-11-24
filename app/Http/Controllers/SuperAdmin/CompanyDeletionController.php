<?php

namespace App\Http\Controllers\SuperAdmin;

use App\Http\Controllers\Controller;
use App\Models\CompanyDeletionRequest;
use App\Models\User;
use App\Services\CompanyBackup;
use App\Services\CompanyDeletion;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;

/**
 * Super Admin → Companies → Delete. A company is never deleted in one click:
 * request (type DELETE) → backup + warning email → review & approve → final delete (type DELETE).
 */
class CompanyDeletionController extends Controller
{
    public function __construct(private CompanyDeletion $deletions) {}

    /** Step 1: "Delete" in the company list, after typing DELETE. */
    public function store(Request $request, string $company)
    {
        $data = $request->validate([
            'confirm' => 'required|string',
            'reason' => 'nullable|string|max:1000',
        ]);
        if ($data['confirm'] !== 'DELETE') {
            return back()->with('error', 'Type DELETE (in capital letters) to request the delete.');
        }
        $companyUser = User::role('Admin')->findOrFail($company);

        $d = $this->deletions->request($companyUser, auth()->user(), $data['reason'] ?? null);

        if ($d->status === CompanyDeletionRequest::FAILED) {
            return redirect()->route('superadmin.company.index')->with('error', 'The backup of "'.$d->company_name.'" failed, so the delete request was stopped: '.$d->error);
        }

        $msg = 'Delete request created for "'.$d->company_name.'". Its data was backed up ('.number_format((int) ($d->summary['rows'] ?? 0)).' records). ';
        $msg .= $d->emailed_to
            ? 'A warning email with the approval link was sent to '.implode(', ', $d->emailed_to).'. The company is NOT deleted yet.'
            : 'The warning email could not be sent — use "Review" in the list to approve. The company is NOT deleted yet.';

        return redirect()->route('superadmin.company.index')->with('success', $msg);
    }

    /** Step 3: the review page (the link in the email). */
    public function show(Request $request, CompanyDeletionRequest $deletion)
    {
        $this->checkToken($request, $deletion);

        $company = User::with('roles')->find($deletion->company_id);
        $employees = $company && Schema::hasColumn('users', 'admin_id')
            ? User::where('admin_id', $company->id)->orderBy('name')->get(['id', 'name', 'email', 'created_at']) : collect();
        $live = $company ? CompanyBackup::quickCounts((int) $company->id) : [];

        return view('superadmin.company.deletion', [
            'd' => $deletion->load('requester', 'approver'),
            'company' => $company,
            'employees' => $employees,
            'live' => $live,
            'token' => $deletion->token,
            'expired' => $this->expired($deletion),
        ]);
    }

    public function approve(Request $request, CompanyDeletionRequest $deletion)
    {
        $this->checkToken($request, $deletion);
        abort_if($this->expired($deletion), 422, 'This review link has expired. Cancel the request and make a new one.');
        $this->deletions->approve($deletion, auth()->user());

        return redirect()->route('superadmin.company.index')
            ->with('success', 'Delete of "'.$deletion->company_name.'" approved. To finish, press "Final delete" next to the company and type DELETE.');
    }

    public function cancel(Request $request, CompanyDeletionRequest $deletion)
    {
        $this->checkToken($request, $deletion);
        $this->deletions->cancel($deletion, auth()->user());

        return redirect()->route('superadmin.company.index')->with('success', 'Delete request for "'.$deletion->company_name.'" cancelled. The company stays.');
    }

    public function resend(CompanyDeletionRequest $deletion)
    {
        abort_unless($deletion->status === CompanyDeletionRequest::PENDING, 422, 'Only a request waiting for approval can be re-sent.');
        $to = $this->deletions->email($deletion, auth()->user());

        return back()->with($to ? 'success' : 'error', $to ? 'Warning email sent again to '.implode(', ', $to).'.' : 'The email could not be sent. Check the mail settings (MAIL_*) in .env.');
    }

    /** The backup file (gzip JSON lines). */
    public function download(Request $request, CompanyDeletionRequest $deletion)
    {
        $this->checkToken($request, $deletion);
        abort_unless($deletion->backup_path && Storage::disk('local')->exists($deletion->backup_path), 404, 'Backup file not found.');

        return Storage::disk('local')->download($deletion->backup_path, basename($deletion->backup_path));
    }

    /** Step 4: "Final delete" in the company list, after typing DELETE again. */
    public function finalDelete(Request $request, CompanyDeletionRequest $deletion)
    {
        $data = $request->validate(['confirm' => 'required|string']);
        if ($data['confirm'] !== 'DELETE') {
            return back()->with('error', 'Type DELETE (in capital letters) to delete the company.');
        }
        $this->deletions->finalDelete($deletion, auth()->user());

        return redirect()->route('superadmin.company.index')
            ->with('success', 'Company "'.$deletion->company_name.'" deleted. Its backup is kept at storage/app/'.$deletion->backup_path.'.');
    }

    private function checkToken(Request $request, CompanyDeletionRequest $deletion): void
    {
        $token = (string) ($request->input('token') ?? $request->query('token', ''));
        abort_unless($token !== '' && hash_equals($deletion->token, $token), 403, 'This review link is not valid.');
    }

    private function expired(CompanyDeletionRequest $deletion): bool
    {
        return $deletion->status === CompanyDeletionRequest::PENDING
            && $deletion->created_at->lt(now()->subDays(max(1, (int) config('company_deletion.link_days', 14))));
    }
}
