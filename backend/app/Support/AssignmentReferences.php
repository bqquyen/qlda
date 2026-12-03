<?php

namespace App\Support;

use App\Models\Position;
use App\Models\Store;
use Illuminate\Validation\ValidationException;

class AssignmentReferences
{
    // Call inside the transaction that writes the reference, in store then position order.
    public static function lockStore(?int $id): void
    {
        if (! Store::lockForUpdate()->find($id)?->is_active) {
            throw ValidationException::withMessages(['store_id' => 'Cửa hàng không tồn tại hoặc đã ngừng hoạt động.']);
        }
    }

    public static function lockPosition(?int $id): void
    {
        if ($id !== null && ! Position::lockForUpdate()->find($id)?->is_active) {
            throw ValidationException::withMessages(['position_id' => 'Chức vụ không tồn tại hoặc đã ngừng hoạt động.']);
        }
    }
}
