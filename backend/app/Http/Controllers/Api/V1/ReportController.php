<?php

namespace App\Http\Controllers\Api\V1;

use App\Actions\Expertise\CreateReport;
use App\Actions\Expertise\RejectReport;
use App\Actions\Expertise\SubmitReport;
use App\Actions\Expertise\UpdateReport;
use App\Actions\Expertise\ValidateReport;
use App\Enums\UserRole;
use App\Http\Controllers\Controller;
use App\Http\Requests\Expertise\RejectReportRequest;
use App\Http\Requests\Expertise\StoreReportRequest;
use App\Http\Requests\Expertise\UpdateReportRequest;
use App\Http\Resources\ExpertReportResource;
use App\Models\Claim;
use App\Models\ExpertReport;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\Gate;

class ReportController extends Controller
{
    private const RELATIONS = ['expert.user:id,first_name,last_name', 'validator:id,first_name,last_name'];

    /** Rapports d'un dossier ; un expert ne voit que les siens. */
    public function index(Request $request, Claim $claim): AnonymousResourceCollection
    {
        Gate::authorize('view', $claim);

        $user = $request->user();

        $reports = $claim->reports()
            ->with(self::RELATIONS)
            ->when(
                $user->hasRole(UserRole::Expert),
                fn (Builder $q) => $q->where('expert_id', $user->expert?->id),
            )
            ->oldest('id')
            ->get();

        return ExpertReportResource::collection($reports);
    }

    public function store(StoreReportRequest $request, Claim $claim, CreateReport $action): ExpertReportResource
    {
        $report = $action->handle($claim, $request->validated(), $request->user());

        return new ExpertReportResource($report->load(self::RELATIONS));
    }

    public function show(ExpertReport $report): ExpertReportResource
    {
        Gate::authorize('view', $report);

        return new ExpertReportResource($report->load(self::RELATIONS));
    }

    public function update(UpdateReportRequest $request, ExpertReport $report, UpdateReport $action): ExpertReportResource
    {
        $report = $action->handle($report, $request->validated(), $request->user());

        return new ExpertReportResource($report->load(self::RELATIONS));
    }

    public function submit(Request $request, ExpertReport $report, SubmitReport $action): ExpertReportResource
    {
        Gate::authorize('submit', $report);

        return new ExpertReportResource($action->handle($report, $request->user())->load(self::RELATIONS));
    }

    public function approve(Request $request, ExpertReport $report, ValidateReport $action): ExpertReportResource
    {
        Gate::authorize('validate', $report);

        return new ExpertReportResource($action->handle($report, $request->user())->load(self::RELATIONS));
    }

    public function reject(RejectReportRequest $request, ExpertReport $report, RejectReport $action): ExpertReportResource
    {
        $report = $action->handle($report, $request->validated('reason'), $request->user());

        return new ExpertReportResource($report->load(self::RELATIONS));
    }
}
