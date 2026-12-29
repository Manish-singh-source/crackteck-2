<?php

namespace App\Http\Controllers;

use App\Models\Customer;
use App\Models\CustomerInteraction;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** Emails, messages, meetings and notes that staff record on the customer page. */
class CustomerInteractionController extends Controller
{
    public function store(Request $request, Customer $customer)
    {
        $data = $request->validateWithBag('interaction', [
            'channel' => ['required', Rule::in(array_keys(CustomerInteraction::CHANNELS))],
            'direction' => ['required', Rule::in(array_keys(CustomerInteraction::DIRECTIONS))],
            'subject' => ['required', 'string', 'max:255'],
            'details' => ['nullable', 'string', 'max:5000'],
            'happened_at' => ['required', 'date', 'before_or_equal:now'],
        ], ['happened_at.before_or_equal' => 'The date and time cannot be in the future.']);

        CustomerInteraction::create($data + ['customer_id' => $customer->id, 'staff_id' => auth('staff_web')->id()]);

        return redirect()->back()->with('success', 'Interaction recorded.');
    }

    public function destroy(CustomerInteraction $interaction)
    {
        $interaction->delete();

        return redirect()->back()->with('success', 'Interaction deleted.');
    }
}
