<?php

namespace App\Http\Controllers\Events;

use App\Actions\Finance\DeleteBudgetItem;
use App\Actions\Finance\DeleteFinanceTransaction;
use App\Actions\Finance\RemoveFinanceReceipt;
use App\Actions\Finance\SaveBudgetItem;
use App\Actions\Finance\SaveFinanceTransaction;
use App\Http\Controllers\Controller;
use App\Http\Requests\Finance\SaveBudgetItemRequest;
use App\Http\Requests\Finance\SaveFinanceTransactionRequest;
use App\Http\Requests\Work\UploadTaskDocumentRequest;
use App\Models\BudgetItem;
use App\Models\Document;
use App\Models\Event;
use App\Models\FinanceTransaction;
use App\Services\DisplayTime;
use App\Services\FinanceAuthority;
use App\Services\FinanceExport;
use App\Services\FinanceReport;
use Illuminate\Contracts\View\View;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * The "Keuangan" tab: the budget per division with its pos and rincian, income and expenses,
 * and anggaran against realisasi. Everyone in the committee reads it; the Bendahara keeps it.
 */
class FinanceController extends Controller
{
    public function __construct(
        private FinanceAuthority $authority,
        private FinanceReport $report,
    ) {}

    public function index(Request $request, Event $event, DisplayTime $time): View
    {
        Gate::authorize('viewFinance', $event);

        $report = $this->report->build($event);
        $filter = $this->divisionFilter($request, $report['divisions']);

        return view('events.finance', [
            'event' => $event,
            'report' => $report,
            'filter' => $filter,
            'cashbook' => $this->report->cashbook($event, $filter !== null, $filter['id'] ?? null, $request->integer('halaman') ?: null),
            'canManage' => $this->authority->canManage($request->user(), $event),
            'today' => now($time->timezone())->toDateString(),
            'allowedExtensions' => UploadTaskDocumentRequest::ALLOWED_EXTENSIONS,
            'maxFiles' => UploadTaskDocumentRequest::MAX_FILES,
        ]);
    }

    /**
     * "Laporan Keuangan" as an Excel file, for the chosen bidang/seksi or the whole event.
     */
    public function export(Request $request, Event $event, FinanceExport $export): StreamedResponse
    {
        Gate::authorize('viewFinance', $event);

        $filter = $this->divisionFilter($request, $this->report->build($event)['divisions']);
        $writer = $export->writer($export->workbook($event, $filter));

        return response()->streamDownload(fn () => $writer->save('php://output'), $export->filename($event, $filter), [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        ]);
    }

    /**
     * The chosen bidang/seksi (?seksi=12, or ?seksi=inti for the core team), or null for all.
     *
     * @param  list<array<string, mixed>>  $divisions
     * @return array<string, mixed>|null
     */
    private function divisionFilter(Request $request, array $divisions): ?array
    {
        $chosen = $request->query('seksi');

        if (! is_string($chosen) || $chosen === '') {
            return null;
        }

        $id = $chosen === 'inti' ? null : (ctype_digit($chosen) ? (int) $chosen : -1);

        return collect($divisions)->first(fn (array $division): bool => $division['id'] === $id);
    }

    public function storeBudget(SaveBudgetItemRequest $request, Event $event, SaveBudgetItem $save): JsonResponse
    {
        $item = $save->handle($event, new BudgetItem, $request->itemAttributes(), $request->integer('division_id') ?: null, $request->integer('parent_id') ?: null, $request->user());

        return $this->jsonSuccess(['id' => $item->getKey()], 201);
    }

    /**
     * A pos or rincian as its edit form needs it.
     */
    public function showBudget(Request $request, Event $event, BudgetItem $budgetItem): JsonResponse
    {
        abort_unless($this->authority->canManage($request->user(), $event), 403);

        return $this->jsonSuccess([
            'title' => $budgetItem->title,
            'division_id' => $budgetItem->division_id,
            'parent_id' => $budgetItem->parent_id,
            'quantity' => $budgetItem->quantity === null ? null : rtrim(rtrim(str_replace('.', ',', (string) $budgetItem->quantity), '0'), ','),
            'unit' => $budgetItem->unit,
            'unit_price' => $budgetItem->unit_price,
            'amount' => $budgetItem->amount,
            'notes' => $budgetItem->notes,
            'has_rincian' => $budgetItem->children()->exists(),
            'rincian_total' => (int) $budgetItem->children()->sum('amount'),
        ]);
    }

    public function updateBudget(SaveBudgetItemRequest $request, Event $event, BudgetItem $budgetItem, SaveBudgetItem $save): JsonResponse
    {
        $save->handle($event, $budgetItem, $request->itemAttributes(), $request->integer('division_id') ?: null, $budgetItem->parent_id, $request->user());

        return $this->jsonSuccess();
    }

    public function deleteBudget(Request $request, Event $event, BudgetItem $budgetItem, DeleteBudgetItem $delete): JsonResponse
    {
        abort_unless($this->authority->canManage($request->user(), $event), 403);

        $delete->handle($budgetItem->setRelation('event', $event), $request->user());

        return $this->jsonSuccess();
    }

    public function storeTransaction(SaveFinanceTransactionRequest $request, Event $event, SaveFinanceTransaction $save): JsonResponse
    {
        $transaction = $save->handle(
            $event,
            new FinanceTransaction,
            $request->kind(),
            $request->transactionAttributes(),
            $request->integer('budget_item_id') ?: null,
            $request->integer('division_id') ?: null,
            $request->file('files', []),
            $request->user(),
        );

        return $this->jsonSuccess(['id' => $transaction->getKey()], 201);
    }

    /**
     * A transaction as its edit form needs it.
     */
    public function showTransaction(Request $request, Event $event, FinanceTransaction $transaction): JsonResponse
    {
        abort_unless($this->authority->canManage($request->user(), $event), 403);

        return $this->jsonSuccess([
            'kind' => $transaction->kind->value,
            'occurred_on' => $transaction->occurred_on->toDateString(),
            'description' => $transaction->description,
            'amount' => $transaction->amount,
            'budget_item_id' => $transaction->budget_item_id,
            'division_id' => $transaction->division_id,
            'party' => $transaction->party,
            'notes' => $transaction->notes,
            'receipts' => $transaction->documents()->get()->map(fn (Document $document): array => [
                'title' => $document->title,
                'url' => route('events.finance.transactions.receipt', [$event, $transaction, $document]).($document->canPreview() ? '?preview=1' : ''),
                'delete_url' => route('events.finance.transactions.receipt.delete', [$event, $transaction, $document]),
            ])->all(),
        ]);
    }

    public function updateTransaction(SaveFinanceTransactionRequest $request, Event $event, FinanceTransaction $transaction, SaveFinanceTransaction $save): JsonResponse
    {
        $save->handle(
            $event,
            $transaction,
            $transaction->kind,
            $request->transactionAttributes(),
            $request->integer('budget_item_id') ?: null,
            $request->integer('division_id') ?: null,
            $request->file('files', []),
            $request->user(),
        );

        return $this->jsonSuccess();
    }

    public function deleteTransaction(Request $request, Event $event, FinanceTransaction $transaction, DeleteFinanceTransaction $delete): JsonResponse
    {
        abort_unless($this->authority->canManage($request->user(), $event), 403);

        $delete->handle($transaction->setRelation('event', $event), $request->user());

        return $this->jsonSuccess();
    }

    /**
     * Take one receipt off a transaction. The {document} parameter resolves through the
     * transaction's own receipts.
     */
    public function removeReceipt(Request $request, Event $event, FinanceTransaction $transaction, Document $document, RemoveFinanceReceipt $remove): JsonResponse
    {
        abort_unless($this->authority->canManage($request->user(), $event), 403);

        $remove->handle($transaction->setRelation('event', $event), $document, $request->user());

        return $this->jsonSuccess();
    }

    /**
     * A receipt: shown in the browser with ?preview=1 for photos and PDFs, otherwise downloaded.
     * The {document} parameter resolves through the transaction's own receipts.
     */
    public function receipt(Request $request, Event $event, FinanceTransaction $transaction, Document $document): StreamedResponse
    {
        Gate::authorize('viewFinance', $event);

        $version = $document->latestVersion;
        abort_if($version === null || ! Storage::disk($version->disk)->exists($version->path), 404);

        if ($request->boolean('preview') && $document->canPreview()) {
            return Storage::disk($version->disk)->response($version->path, $version->original_name, ['X-Content-Type-Options' => 'nosniff']);
        }

        return Storage::disk($version->disk)->download($version->path, $version->original_name);
    }
}
