<?php

namespace App\Http\Controllers\Api\V1;

use App\Application\Hait\HaitHelp;
use App\Application\Hait\ManageHaitSettings;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/** The HAIT settings (admins) and the in-app guide, which quotes the current settings, topics and rules. */
class HaitSettingsController extends Controller
{
    public function show(ManageHaitSettings $settings): JsonResponse
    {
        return response()->json(['data' => $settings->show()]);
    }

    public function update(Request $request, ManageHaitSettings $settings): Response
    {
        $settings->save($request->boolean('enabled'), (array) $request->input('values', []), $request->user()->id);

        return response()->noContent();
    }

    public function help(Request $request, HaitHelp $help): JsonResponse
    {
        return response()->json(['data' => $help->show()]);
    }
}
