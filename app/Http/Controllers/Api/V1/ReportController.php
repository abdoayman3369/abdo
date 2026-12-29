<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Services\Reports\ReportService;
use Illuminate\Http\Request;

class ReportController extends Controller
{
    public function overview(Request $request, ReportService $reports)
    {
        return $reports->overview($request->query());
    }

    public function manufacturers(Request $request, ReportService $reports)
    {
        return $reports->manufacturers($request->query());
    }

    public function receivablesPayables(Request $request, ReportService $reports)
    {
        return $reports->receivablesPayables($request->query());
    }

    public function inventoryMovement(Request $request, ReportService $reports)
    {
        return $reports->inventoryMovement($request->query());
    }

    public function issuingAudit(Request $request, ReportService $reports)
    {
        return $reports->issuingAudit($request->query());
    }
}
