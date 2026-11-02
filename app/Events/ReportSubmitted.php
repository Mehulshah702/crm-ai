<?php

namespace App\Events;

use App\Models\FollowupReport;
use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

/**
 * A report logged straight against a lead, with no followup behind it
 * (the Report option in the lead timeline's note dropdown).
 *
 * Completing a followup fires FollowupCompleted instead; both feed the same
 * submission-rule evaluation, since both write a row to followup_reports.
 */
class ReportSubmitted
{
    use Dispatchable, InteractsWithSockets, SerializesModels;

    public $report;
    public $outcome;

    public function __construct(FollowupReport $report)
    {
        $this->report = $report;
        $this->outcome = $report->outcome_type;
    }
}
