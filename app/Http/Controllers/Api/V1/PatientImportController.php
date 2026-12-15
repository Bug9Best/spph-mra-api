<?php

namespace App\Http\Controllers\Api\V1;

use App\Application\Import\ImportPatients;
use App\Domain\Import\DraftPatient;
use App\Domain\Import\ImportBatch;
use App\Domain\Import\ImportScope;
use App\Domain\Import\PatientImportStore;
use App\Domain\Shared\Transaction;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** Patient imports from CSV and the records still waiting for their audit (admins only; see routes). */
class PatientImportController extends Controller
{
    public const PER_PAGE = 20;

    public function __construct(private PatientImportStore $store) {}

    public function index(): JsonResponse
    {
        return response()->json(['data' => array_map(fn (ImportBatch $b) => $this->batch($b), $this->store->batches())]);
    }

    /** The parsed rows of one file: { scope: ipd|opd, filename, rows: [{an|vn, hn, pt_name, ...dates, ward_name|dept_name, doctor_name}] }. */
    public function store(Request $request, ImportPatients $import): JsonResponse
    {
        $data = $request->validate([
            'scope' => ['required', Rule::enum(ImportScope::class)],
            'filename' => ['required', 'string', 'max:255'],
            'rows' => ['required', 'array', 'min:1', 'max:'.ImportPatients::MAX_ROWS],
            'rows.*' => ['array'],
        ], [
            'rows.required' => 'ไม่มีข้อมูลสำหรับนำเข้า',
            'rows.min' => 'ไม่มีข้อมูลสำหรับนำเข้า',
            'rows.max' => 'นำเข้าได้ครั้งละไม่เกิน '.number_format(ImportPatients::MAX_ROWS).' แถว',
        ]);

        $result = $import->run(ImportScope::from($data['scope']), $data['filename'], array_values($data['rows']), (int) $request->user()->id);

        return response()->json(['data' => $result], 201);
    }

    /** Deletes the batch and the rows of it still waiting; audited rows stay. */
    public function destroy(int $id, Transaction $transaction): JsonResponse
    {
        $batch = $this->store->findBatch($id);
        abort_if($batch === null, 404);

        return response()->json(['data' => $transaction->run(fn () => $this->store->removeBatch($batch))]);
    }

    /** ?scope=ipd|opd, ?start&end (both or neither), ?batch (one import's rows), ?q (AN/VN, HN or name), ?page. */
    public function drafts(Request $request): JsonResponse
    {
        $scope = ImportScope::tryFrom((string) $request->query('scope')) ?? ImportScope::Ipd;
        $date = fn (string $key) => preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) $request->query($key)) === 1 ? (string) $request->query($key) : null;
        [$from, $to] = [$date('start'), $date('end')];
        if ($from === null || $to === null) {
            [$from, $to] = [null, null];
        } elseif ($from > $to) {
            [$from, $to] = [$to, $from];
        }
        $page = max(1, (int) $request->query('page', 1));
        $batch = (int) $request->query('batch');
        $result = $this->store->drafts($scope, $from, $to, trim(mb_substr((string) $request->query('q'), 0, 50)), $page, self::PER_PAGE, $batch > 0 ? $batch : null);

        return response()->json([
            'data' => array_map(fn (DraftPatient $d) => [
                'id' => $d->id,
                'key' => $d->key,
                'hn' => $d->hn,
                'name' => $d->name,
                'admit_date' => $d->admitDate,
                'date' => $d->date,
                'unit' => $d->unitName,
                'doctor' => $d->doctorName,
                'batch' => $d->batchName,
                'created_at' => $d->createdAt,
            ], $result['rows']),
            'meta' => ['total' => $result['total'], 'page' => $page, 'per_page' => self::PER_PAGE],
        ])->header('Cache-Control', 'no-store');
    }

    /** { scope, ids }: deletes those still waiting for an audit. */
    public function destroyDrafts(Request $request): JsonResponse
    {
        $data = $request->validate([
            'scope' => ['required', Rule::enum(ImportScope::class)],
            'ids' => ['required', 'array', 'min:1', 'max:500'],
            'ids.*' => ['integer', 'min:1'],
        ]);

        return response()->json(['data' => ['deleted' => $this->store->deleteDrafts(ImportScope::from($data['scope']), array_map('intval', $data['ids']))]]);
    }

    /** @return array<string, mixed> */
    private function batch(ImportBatch $b): array
    {
        return [
            'id' => $b->id,
            'scope' => $b->scope?->value,
            'filename' => $b->filename,
            'total_rows' => $b->totalRows,
            'imported' => $b->imported,
            'duplicates' => $b->duplicates,
            'created_by' => $b->createdBy,
            'created_at' => $b->createdAt,
            'pending' => $b->pending,
            'audited' => $b->audited,
        ];
    }
}
