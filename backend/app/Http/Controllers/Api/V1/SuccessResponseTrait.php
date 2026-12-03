<?php

namespace App\Http\Controllers\Api\V1;

use Illuminate\Pagination\LengthAwarePaginator;

trait SuccessResponseTrait
{
    protected function successResponse($data, int $status = 200, ?string $message = null)
    {
        $response = [
            'success' => true,
            'status' => $status,
            'data' => $data,
        ];

        if ($message) {
            $response['message'] = $message;
        }

        return response()->json($response, $status);
    }

    protected function paginatedResponse(LengthAwarePaginator $page, ?callable $transform = null)
    {
        return response()->json([
            'success' => true,
            'status' => 200,
            'data' => $transform ? $page->getCollection()->map($transform) : $page->items(),
            'meta' => [
                'total' => $page->total(),
                'per_page' => $page->perPage(),
                'current_page' => $page->currentPage(),
                'last_page' => $page->lastPage(),
                'from' => $page->firstItem(),
                'to' => $page->lastItem(),
                'next_page_url' => $page->nextPageUrl(),
                'prev_page_url' => $page->previousPageUrl(),
            ],
        ]);
    }

    protected function errorResponse($message, $status = 422, $errors = null)
    {
        $response = [
            'success' => false,
            'status' => $status,
            'message' => $message,
        ];

        if ($errors) {
            $response['errors'] = $errors;
        }

        return response()->json($response, $status);
    }
}
