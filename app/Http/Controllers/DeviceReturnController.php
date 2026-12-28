<?php

namespace App\Http\Controllers;

use App\Models\ServiceRequestProductReturn;
use App\Services\DeviceReturnService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;

/** Web panel: change or cancel a device return, and record the reinstallation. */
class DeviceReturnController extends Controller
{
    public function __construct(private DeviceReturnService $returns) {}

    public function change(Request $request, ServiceRequestProductReturn $return)
    {
        return $this->attempt(function () use ($request, $return) {
            // One list holds both kinds of staff: "engineer:4" or "delivery_man:7".
            $data = $request->validate([
                'person' => ['required', 'regex:/^(engineer|delivery_man):\d+$/'],
                'reinstallation' => 'nullable|boolean',
                'instructions' => 'nullable|string|max:1000',
            ], ['person.*' => 'Select who will return the device.']);
            [$type, $id] = explode(':', $data['person']);

            $this->returns->change($return, [
                'assigned_person_type' => $type,
                'assigned_person_id' => (int) $id,
                'reinstallation' => $request->boolean('reinstallation'),
                'instructions' => $data['instructions'] ?? null,
            ], Auth::id());

            return 'Return assignment changed.';
        });
    }

    public function cancel(Request $request, ServiceRequestProductReturn $return)
    {
        return $this->attempt(function () use ($request, $return) {
            $data = $request->validate(['cancel_reason' => 'required|string|max:500'], ['cancel_reason.required' => 'Enter why the return is cancelled.']);
            $this->returns->cancel($return, $data['cancel_reason'], Auth::id());

            return 'Return cancelled. The device can be assigned again.';
        });
    }

    public function installation(Request $request, ServiceRequestProductReturn $return)
    {
        return $this->attempt(function () use ($request, $return) {
            $data = $request->validate(['installation_notes' => 'required|string|max:2000'], ['installation_notes.required' => 'Describe the installation work done.']);
            $this->returns->recordInstallation($return, $data['installation_notes'], Auth::id());

            return 'Reinstallation recorded.';
        });
    }

    private function attempt(callable $action)
    {
        try {
            return back()->with('success', $action());
        } catch (ValidationException $e) {
            return back()->withErrors($e->errors())->withInput()->with('error', collect($e->errors())->flatten()->first());
        }
    }
}
