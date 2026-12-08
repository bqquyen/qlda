<?php

namespace App\Http\Controllers\Api\V1;

use App\Models\PayrollPeriod;
use App\Models\Role;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class PayrollPeriodController extends BaseController
{
    public function index(Request $request)
    {
        abort_unless($request->user()->isAdmin(), 403);

        return $this->paginatedResponse(PayrollPeriod::orderByDesc('start_date')->orderByDesc('id')->paginate(25));
    }

    public function store(Request $request)
    {
        abort_unless($request->user()->isAdmin(), 403);
        $data = $request->validate([
            'name' => ['required', 'string', 'max:100'],
            'start_date' => ['required', 'date_format:Y-m-d'],
            'end_date' => ['required', 'date_format:Y-m-d', 'after_or_equal:start_date'],
        ]);

        $period = DB::transaction(function () use ($data) {
            // Serialize period creation so two requests cannot insert overlapping dates.
            Role::where('slug', 'admin')->lockForUpdate()->firstOrFail();
            abort_if(PayrollPeriod::whereDate('start_date', '<=', $data['end_date'])
                ->whereDate('end_date', '>=', $data['start_date'])->exists(), 422, 'Kỳ lương bị trùng ngày.');

            return PayrollPeriod::create([...$data, 'status' => 'open']);
        }, 3);

        return $this->successResponse($period, 201);
    }

    public function update(Request $request, int $period)
    {
        abort_unless($request->user()->isAdmin(), 403);
        $status = $request->validate(['status' => ['required', Rule::in(['closed', 'locked'])]])['status'];

        return $this->successResponse(DB::transaction(function () use ($period, $status) {
            $record = PayrollPeriod::lockForUpdate()->findOrFail($period);
            if ($record->status === $status) {
                return $record;
            }

            $previous = $status === 'closed' ? 'open' : 'closed';
            $incomplete = $status === 'closed' ? ['draft'] : ['draft', 'confirmed'];
            abort_if($record->status !== $previous || ! $record->payrolls()->exists()
                || $record->payrolls()->whereIn('status', $incomplete)->exists(),
                422, 'Kỳ lương chưa đủ điều kiện chuyển trạng thái.');
            $record->update(['status' => $status]);

            return $record;
        }, 3));
    }
}
