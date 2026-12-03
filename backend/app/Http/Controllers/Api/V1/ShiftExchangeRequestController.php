<?php

namespace App\Http\Controllers\Api\V1;

use App\Models\ShiftExchangeRequest;
use Illuminate\Http\Request;

class ShiftExchangeRequestController extends WorkforceRequestController
{
    protected const MODEL = ShiftExchangeRequest::class;

    public function options(Request $request)
    {
        $user = $request->user();
        abort_unless($user->isEmployee(), 403);
        $filters = $request->validate(['source_schedule_id' => ['nullable', 'integer', 'min:1'], 'page' => ['nullable', 'integer', 'min:1']]);
        $id = $user->employee->id;
        $query = $this->optionsQuery($user->employee->store_id);
        $describe = fn ($row) => [
            ...$this->service->snapshot($row),
            'employee_name' => $row->employee->user->name,
            'employee_code' => $row->employee->employee_code,
        ];
        $personal = (clone $query)->where('employee_id', $id)->get();
        $source = isset($filters['source_schedule_id']) ? $personal->find((int) $filters['source_schedule_id']) : null;
        abort_if(isset($filters['source_schedule_id']) && ! $source, 422, 'Ca của bạn không còn đủ điều kiện.');
        $candidates = $query->where('employee_id', '!=', $id)->paginate(50)->withQueryString();

        return $this->successResponse([
            'personal' => $personal->map($describe),
            'candidates' => ($source
                ? $this->service->compatibleCandidates($source, $candidates->getCollection())
                : $candidates->getCollection())->map($describe),
            'page' => $candidates->currentPage(), 'last_page' => $candidates->lastPage(),
        ]);
    }
}
