<?php

namespace App\Http\Controllers\Api\V1;

use App\Domain\Hait\HaitSettings;
use App\Domain\Hait\IcdCatalog;
use App\Domain\Hait\IcdCode;
use App\Domain\Hait\IcdHinter;
use App\Domain\Hait\IcdType;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** The HAIT module switch, and the ICD code help the ICD forms use while typing. */
class HaitController extends Controller
{
    /** Whether HAIT is open to everyone; admins may use it either way. */
    public function status(Request $request, HaitSettings $settings): JsonResponse
    {
        $enabled = $settings->enabled();

        return response()->json(['data' => ['enabled' => $enabled, 'can_use' => $enabled || $request->user()->role === 'admin']]);
    }

    /** What the code tables say about a code (a suggestion only: the auditor decides). */
    public function icdHint(Request $request, IcdHinter $hinter): JsonResponse
    {
        $v = $request->validate([
            'code' => ['nullable', 'string', 'max:30'],
            'type' => ['required', Rule::enum(IcdType::class)],
        ], ['type.*' => 'ชนิดรหัสไม่ถูกต้อง', 'code.max' => 'รหัสยาวเกินไป']);
        $h = $hinter->hint((string) ($v['code'] ?? ''), IcdType::from($v['type']));

        return response()->json(['data' => [
            'code' => $h->code,
            'status' => $h->status,
            'hint' => $h->hint,
            'message' => $h->message,
            'description' => $h->description,
            'suggest' => $h->suggest,
        ]]);
    }

    /** Up to 15 ICD-10 (or ICD-9 procedure) codes matching a code start or a title word; ICD-10 codes are shown with their dot. */
    public function icdSearch(Request $request, IcdCatalog $catalog): JsonResponse
    {
        $q = trim((string) $request->query('q', ''));
        $procedures = $request->query('kind') === 'icd9';
        if (mb_strlen($q) < 2 || mb_strlen($q) > 60) {
            return response()->json(['data' => []]);
        }

        return response()->json(['data' => array_map(fn (array $r) => [
            'code' => ! $procedures && strlen($r['code']) > 3 ? substr($r['code'], 0, 3).'.'.substr($r['code'], 3) : $r['code'],
            'raw' => IcdCode::normalize($r['code']),
            'description' => $r['description'],
        ], $catalog->search($q, $procedures, 15))]);
    }
}
