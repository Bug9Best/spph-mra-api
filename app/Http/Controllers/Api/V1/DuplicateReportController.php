<?php

namespace App\Http\Controllers\Api\V1;

use App\Application\Mra\DuplicateOverview;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;

/** The duplicate records across every audit system (HN, AN / VN and names: admins only). */
class DuplicateReportController extends Controller
{
    public function index(DuplicateOverview $overview): JsonResponse
    {
        return response()->json(['data' => $overview->build()])->header('Cache-Control', 'no-store');
    }
}
