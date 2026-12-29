<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\Report\ReportFilterRequest;
use App\Http\Resources\Api\V1\InventoryMovementReportResource;
use App\Http\Resources\Api\V1\IssuingAuditResource;
use App\Http\Resources\Api\V1\ManufacturerReportResource;
use App\Http\Resources\Api\V1\OverviewReportResource;
use App\Http\Resources\Api\V1\ReceivablesReportResource;
use App\Services\Reports\ReportService;

class ReportController extends Controller
{
    public function overview(ReportFilterRequest $request, ReportService $reports)
    {
        $this->authorize('view-reports');

        return new OverviewReportResource($reports->overview($request->validated()));
    }

    public function manufacturers(ReportFilterRequest $request, ReportService $reports)
    {
        $this->authorize('view-reports');

        return new ManufacturerReportResource($reports->manufacturers($request->validated()));
    }

    public function receivablesPayables(ReportFilterRequest $request, ReportService $reports)
    {
        $this->authorize('view-reports');

        return new ReceivablesReportResource($reports->receivablesPayables($request->validated()));
    }

    public function inventoryMovement(ReportFilterRequest $request, ReportService $reports)
    {
        $this->authorize('view-reports');

        return new InventoryMovementReportResource($reports->inventoryMovement($request->validated()));
    }

    public function issuingAudit(ReportFilterRequest $request, ReportService $reports)
    {
        $this->authorize('view-reports');

        return new IssuingAuditResource($reports->issuingAudit($request->validated()));
    }
}
