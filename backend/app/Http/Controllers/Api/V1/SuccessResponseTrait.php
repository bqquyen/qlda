<?php

namespace App\Http\Controllers\Api\V1;

trait SuccessResponseTrait
{
    protected function successResponse($data, $status = 200, $message = null)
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
