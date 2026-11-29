<?php

namespace App\Http\Controllers\Events;

use App\Actions\Closeout\RemoveReportPhoto;
use App\Actions\Closeout\SaveDivisionReport;
use App\Actions\Closeout\SaveEventReport;
use App\Actions\Closeout\SaveSessionReport;
use App\Http\Controllers\Controller;
use App\Http\Requests\Closeout\SaveDivisionReportRequest;
use App\Http\Requests\Closeout\SaveEventReportRequest;
use App\Http\Requests\Closeout\SaveSessionReportRequest;
use App\Models\Division;
use App\Models\DivisionReport;
use App\Models\Document;
use App\Models\Event;
use App\Models\EventSession;
use App\Models\SessionReport;
use App\Services\CloseoutAuthority;
use App\Services\CloseoutReport;
use App\Services\LpjDocx;
use App\Services\LpjPdf;
use Illuminate\Contracts\View\View;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * The Penutupan tab: the laporan umum, the laporan per acara, the laporan seksi, the evaluation
 * and the LPJ (PDF and Word) of an event in its evaluation phase (and after it is completed).
 * {division} and {session} resolve through the event; {photo} must be a photo of that report.
 */
class CloseoutController extends Controller
{
    public function __construct(private CloseoutAuthority $authority) {}

    public function index(Request $request, Event $event, CloseoutReport $report): View
    {
        Gate::authorize('viewCloseout', $event);

        return view('events.closeout', [
            'event' => $event,
            'closeout' => $report->build($request->user(), $event),
            'maxPhotos' => SaveDivisionReportRequest::MAX_PHOTOS,
        ]);
    }

    public function saveEventReport(SaveEventReportRequest $request, Event $event, SaveEventReport $save): JsonResponse
    {
        $report = $save->handle($event, $request->reportAttributes(), $request->user());

        return $this->jsonSuccess(['id' => $report->getKey()], $report->wasRecentlyCreated ? 201 : 200);
    }

    public function saveSessionReport(SaveSessionReportRequest $request, Event $event, EventSession $session, SaveSessionReport $save): JsonResponse
    {
        $report = $save->handle($event, $session, $request->reportAttributes(), $request->photos(), $request->user());

        return $this->jsonSuccess(['id' => $report->getKey()], $report->wasRecentlyCreated ? 201 : 200);
    }

    public function sessionPhoto(Event $event, EventSession $session, int $photo): StreamedResponse
    {
        Gate::authorize('viewCloseout', $event);

        return $this->stream($this->sessionReportOf($session)->photos()->whereKey($photo)->firstOrFail());
    }

    public function removeSessionPhoto(Request $request, Event $event, EventSession $session, int $photo, RemoveReportPhoto $remove): JsonResponse
    {
        abort_unless($this->authority->canWriteGlobal($request->user(), $event), 403);

        $report = $this->sessionReportOf($session);
        $remove->handle($report, $report->photos()->whereKey($photo)->firstOrFail(), $request->user());

        return $this->jsonSuccess();
    }

    public function saveReport(SaveDivisionReportRequest $request, Event $event, Division $division, SaveDivisionReport $save): JsonResponse
    {
        $report = $save->handle($event, $division, $request->reportAttributes(), $request->photos(), $request->user());

        return $this->jsonSuccess(['id' => $report->getKey()], $report->wasRecentlyCreated ? 201 : 200);
    }

    public function photo(Event $event, Division $division, int $photo): StreamedResponse
    {
        Gate::authorize('viewCloseout', $event);

        return $this->stream($this->divisionReportOf($event, $division)->photos()->whereKey($photo)->firstOrFail());
    }

    public function removePhoto(Request $request, Event $event, Division $division, int $photo, RemoveReportPhoto $remove): JsonResponse
    {
        abort_unless($this->authority->canWrite($request->user(), $division->setRelation('event', $event)), 403);

        $report = $this->divisionReportOf($event, $division);
        $remove->handle($report, $report->photos()->whereKey($photo)->firstOrFail(), $request->user());

        return $this->jsonSuccess();
    }

    public function lpj(Request $request, Event $event, LpjPdf $pdf): Response
    {
        Gate::authorize('viewCloseout', $event);

        return response($pdf->render($request->user(), $event), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'attachment; filename="'.$pdf->filename($event).'"',
        ]);
    }

    public function lpjDocx(Request $request, Event $event, LpjDocx $docx): BinaryFileResponse
    {
        Gate::authorize('viewCloseout', $event);

        return response()->download($docx->write($request->user(), $event), $docx->filename($event), [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
        ])->deleteFileAfterSend();
    }

    private function divisionReportOf(Event $event, Division $division): DivisionReport
    {
        return $event->divisionReports()->where('division_id', $division->getKey())->firstOrFail();
    }

    private function sessionReportOf(EventSession $session): SessionReport
    {
        return SessionReport::query()->where('event_session_id', $session->getKey())->firstOrFail();
    }

    private function stream(Document $document): StreamedResponse
    {
        $version = $document->latestVersion;
        abort_if($version === null || ! Storage::disk($version->disk)->exists($version->path), 404);

        return Storage::disk($version->disk)->response($version->path, $version->original_name, ['X-Content-Type-Options' => 'nosniff']);
    }
}
