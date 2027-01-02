<?php

namespace App\Http\Controllers\Api\Customer;

use App\Http\Controllers\Controller;
use App\Models\Customer;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;

/**
 * Base of the Customer App APIs (role_id=4, user_id = customer id).
 * jwt.verify already checks that user_id is the signed-in customer when role_id is 4,
 * so every endpoint must insist on role_id 4.
 */
abstract class CustomerController extends Controller
{
    protected function customer(Request $request): Customer
    {
        $this->check($request, ['role_id' => 'required|in:4', 'user_id' => 'required|integer|exists:customers,id']);

        return Customer::findOrFail($request->input('user_id'));
    }

    protected function check(Request $request, array $rules, array $messages = []): array
    {
        $validator = Validator::make($request->all(), $rules, $messages);
        if ($validator->fails()) {
            $this->abortWith($validator->errors()->first(), 422, $validator->errors()->toArray());
        }

        return $validator->validated();
    }

    protected function ok($data = null, string $message = 'Request successful.', int $status = 200)
    {
        return response()->json(['success' => true, 'message' => $message, 'data' => $data], $status);
    }

    protected function abortWith(string $message, int $status = 422, ?array $errors = null): never
    {
        throw new HttpResponseException(response()->json(['success' => false, 'message' => $message, 'errors' => $errors], $status));
    }

    protected function mediaUrl(?string $path): ?string
    {
        if (! $path) {
            return null;
        }

        return preg_match('#^https?://#i', $path) ? $path : url($path);
    }
}
