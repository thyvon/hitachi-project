<?php

namespace App\Http\Controllers;

use App\Http\Resources\ApprovalSettingResource;
use App\Models\ApprovalSetting;
use App\Support\Http\ApiResponse;
use Illuminate\Http\JsonResponse;

class ApprovalSettingController extends Controller
{
    /**
     * Settings are seeded per subject type and read-only; the configuration
     * screens need them as their vocabulary (which document types can be
     * configured) and to anchor the flows beneath each one.
     */
    public function index(): JsonResponse
    {
        $this->authorize('viewAny', ApprovalSetting::class);

        $settings = ApprovalSetting::query()
            ->orderBy('subject_type')
            ->get();

        return ApiResponse::success(ApprovalSettingResource::collection($settings));
    }
}
