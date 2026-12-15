<?php

namespace App\Http\Controllers\Api\V1;

use App\Application\Hait\HaitRwReference;
use App\Domain\Hait\Rw\RwImport;
use App\Http\Controllers\Controller;
use App\Infrastructure\Spreadsheet\XlsxToCsv;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/** The RW reference, the payment per RW and the financial-impact estimate (admins only). */
class HaitRwController extends Controller
{
    public function __construct(private HaitRwReference $rw) {}

    public function show(): JsonResponse
    {
        return response()->json(['data' => $this->rw->overview()]);
    }

    public function import(Request $request): JsonResponse
    {
        $request->validate(['file' => ['required', 'file']], [
            'file.required' => 'กรุณาเลือกไฟล์ (.csv หรือ .xlsx)',
            'file.file' => 'กรุณาเลือกไฟล์ (.csv หรือ .xlsx)',
        ]);
        $path = (string) $request->file('file')->getRealPath();
        $text = (string) file_get_contents($path);
        if (XlsxToCsv::looksLike($text)) {
            $text = XlsxToCsv::convert($path);
        }

        return response()->json(['data' => $this->rw->import($text, $request->user()->id)]);
    }

    public function clear(Request $request): JsonResponse
    {
        return response()->json(['data' => ['deleted' => $this->rw->clear($request->user()->id)]]);
    }

    public function rate(Request $request): Response
    {
        $v = $request->validate(['rate' => ['required', 'numeric']], ['rate.required' => 'อัตราจ่ายต่อ RW ไม่ถูกต้อง', 'rate.numeric' => 'อัตราจ่ายต่อ RW ไม่ถูกต้อง']);
        $this->rw->saveRate((float) $v['rate'], $request->user()->id);

        return response()->noContent();
    }

    public function template(): Response
    {
        return response(RwImport::template(), 200, [
            'Content-Type' => 'text/csv; charset=utf-8',
            'Content-Disposition' => 'attachment; filename="hait_rw_template.csv"',
        ]);
    }

    public function impact(Request $request): JsonResponse
    {
        $v = $request->validate([
            'start' => ['required', 'date_format:Y-m-d'],
            'end' => ['required', 'date_format:Y-m-d', 'after_or_equal:start'],
        ]);

        return response()->json(['data' => $this->rw->impact($v['start'], $v['end'])]);
    }
}
