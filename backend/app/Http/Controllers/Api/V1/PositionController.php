<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;

class PositionController extends Controller
{
    public function __construct()
    {
        $this->middleware('auth:sanctum');
    }

    public function index() { return response()->json(['message' => 'Coming soon in Phase 3']); }
    public function store() { return response()->json(['message' => 'Coming soon in Phase 3'], 501); }
    public function show($id) { return response()->json(['message' => 'Coming soon in Phase 3']); }
    public function update($id) { return response()->json(['message' => 'Coming soon in Phase 3'], 501); }
    public function destroy($id) { return response()->json(['message' => 'Coming soon in Phase 3'], 501); }
}