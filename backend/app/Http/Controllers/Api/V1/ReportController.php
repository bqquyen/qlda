<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;

class ReportController extends Controller
{
    public function __construct()
    {
        $this->middleware('auth:sanctum');
    }

    public function stats() { return response()->json(['message' => 'Coming soon in Phase 5']); }
}