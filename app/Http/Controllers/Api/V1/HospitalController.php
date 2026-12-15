<?php

namespace App\Http\Controllers\Api\V1;

use App\Application\Hospital\SaveHospitalSettings;
use App\Domain\Hospital\HospitalSettingsStore;
use App\Domain\Hospital\LogoStorage;
use App\Http\Controllers\Controller;
use App\Http\Requests\HospitalSettingsRequest;
use App\Http\Resources\HospitalSettingsResource;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class HospitalController extends Controller
{
    /** Name and logo only: the sign-in page shows them before anyone signs in. */
    public function brand(HospitalSettingsStore $store): array
    {
        $resource = (new HospitalSettingsResource($store->get()))->resolve();

        return ['data' => ['name' => $resource['name'], 'logo_url' => $resource['logo_url']]];
    }

    public function logo(HospitalSettingsStore $store, LogoStorage $logos): BinaryFileResponse
    {
        $path = $logos->absolutePath($store->get()->logoPath) ?? abort(404);

        return response()->file($path, ['Cache-Control' => 'public, max-age=86400']);
    }

    public function show(HospitalSettingsStore $store): HospitalSettingsResource
    {
        return new HospitalSettingsResource($store->get());
    }

    public function update(HospitalSettingsRequest $request, SaveHospitalSettings $save): HospitalSettingsResource
    {
        $file = $request->file('logo');
        $logo = $file ? ['contents' => $file->get(), 'extension' => $file->guessExtension() ?? $file->extension()] : null;

        return new HospitalSettingsResource($save->execute($request->safe()->except('logo'), $logo));
    }
}
