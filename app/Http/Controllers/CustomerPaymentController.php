<?php

namespace App\Http\Controllers;

use App\Services\CustomerPaymentService;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class CustomerPaymentController extends Controller
{
    public function create(CustomerPaymentService $payments)
    {
        return view('crm.accounts.payment-entry', ['targets' => $payments->targets()]);
    }

    public function store(Request $request, CustomerPaymentService $payments)
    {
        $data = $request->validate([
            'target' => ['required', 'regex:/^(service|order|amc|invoice):\d+$/'],
            'amount' => 'required|numeric|min:0.01|max:20000000',
            'method' => ['required', Rule::in(array_keys(CustomerPaymentService::METHODS))],
            'reference' => ['nullable', 'string', 'max:100', 'required_if:method,cheque,bank_transfer'],
            'paid_on' => 'required|date|before_or_equal:today',
        ]);
        [$type, $id] = explode(':', $data['target']);

        $payments->record([
            'type' => $type,
            'id' => (int) $id,
            'amount' => (float) $data['amount'],
            'method' => $data['method'],
            'reference' => $data['reference'] ?? null,
            'paid_on' => $data['paid_on'],
        ]);

        return redirect()->route('payments')->with('success', 'Payment recorded.');
    }
}
