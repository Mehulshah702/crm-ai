<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\Helper\HelperSync;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * Header → SetuCRM Helper button for employees: opens the Helper logged in as this employee of their company.
 *
 * The link carries no password or token: it is ?helper_employee=<email>&company_name=<name>&expires=<unix time>
 * &signature=<HMAC-SHA256 of "employee|<name>|<email>|<expires>" keyed with the company's helper token>, valid for a
 * few minutes. The Helper checks it against the company's login token (Employee::findBySignedLink in setu-helper), so
 * an employee never sees the company's own login link. The employee must have been sent to the Helper (Helper sync).
 */
class HelperLinkController extends Controller
{
    /** Seconds the link is valid for (the Helper accepts at most 600). */
    private const TTL = 300;

    public function __invoke(Request $request): RedirectResponse
    {
        $user = $request->user();
        $link = self::employeeLink($user);
        abort_if($link === null, 404, 'SetuCRM Helper is not set up for your company.');

        // The signed link must not stay in the history of this page or be sent on as a referrer.
        return redirect()->away($link)->withHeaders(['Referrer-Policy' => 'no-referrer', 'Cache-Control' => 'no-store']);
    }

    /** The employee's company when it has a Helper token, else null (also null for a company login itself). */
    public static function companyFor(?User $user): ?User
    {
        if (! $user || $user->is_super_admin || ! $user->admin_id || $user->hasRole('Admin')) {
            return null;
        }
        $company = $user->admin;

        return $company && trim((string) $company->helper_token) !== '' && trim((string) $user->email) !== '' ? $company : null;
    }

    public static function employeeLink(?User $user, ?int $now = null): ?string
    {
        $company = self::companyFor($user);
        if (! $company) {
            return null;
        }

        $email = strtolower(trim((string) $user->email));
        $name = trim((string) $company->name);
        $expires = ($now ?? time()) + self::TTL;
        $payload = 'employee|'.mb_strtolower($name).'|'.$email.'|'.$expires;

        return HelperSync::url().'/?'.http_build_query([
            'helper_employee' => $email,
            'company_name' => $name,
            'expires' => $expires,
            'signature' => hash_hmac('sha256', $payload, trim((string) $company->helper_token)),
        ], '', '&', PHP_QUERY_RFC3986);
    }
}
