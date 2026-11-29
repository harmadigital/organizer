<?php

namespace App\Actions\Closeout;

use App\Models\DivisionReport;
use App\Models\Document;
use App\Models\SessionReport;
use App\Models\User;
use App\Services\AuditLogger;
use Illuminate\Support\Facades\DB;

class RemoveReportPhoto
{
    public function __construct(private AuditLogger $audit) {}

    /**
     * Take one photo off a laporan seksi or laporan acara; the document goes to the trash and the
     * audit log keeps which file it was.
     */
    public function handle(DivisionReport|SessionReport $report, Document $photo, User $actor): void
    {
        DB::transaction(function () use ($report, $photo, $actor): void {
            $this->audit->record(
                action: ($report instanceof SessionReport ? 'session-reports' : 'division-reports').'.photo-removed',
                auditable: $report,
                before: ['photo' => $photo->title, 'document_id' => $photo->getKey()],
                eventId: $report->event_id,
                organizationId: $report->event->organization_id,
                actor: $actor,
            );

            $report->photos()->detach($photo->getKey());
            $photo->delete();
        });
    }
}
