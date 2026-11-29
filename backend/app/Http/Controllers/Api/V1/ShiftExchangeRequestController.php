<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;

class ShiftExchangeRequestController extends Controller
{
    public function __construct()
    {
        $this->middleware('auth:sanctum');
    }

    public function index() { return response()->json(['message' => 'Coming soon in Phase 4']); }
    public function store() { return response()->json(['message' => 'Coming soon in Phase 4'], 501); }
    public function show($id) { return response()->json(['message' => 'Coming soon in Phase 4']); }
    public function update($id) { return response()->json(['message' => 'Coming soon in Phase 4'], 501); }
    public function destroy($id) { return response()->json(['message' => 'Coming soon in Phase 4'], 501); }
}