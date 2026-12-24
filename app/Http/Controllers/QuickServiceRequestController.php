<?php

namespace App\Http\Controllers;

/**
 * Legacy quick-service-request pages. Quick service requests are now service requests with service type
 * "quick_service" (Services > Service Request), so the old routes send users to those pages. (The old
 * QuickServiceRequest and assignment models no longer exist, so every page here crashed.)
 */
class QuickServiceRequestController extends Controller
{
    public function index()
    {
        return redirect()->route('service-request.index');
    }

    public function view($id)
    {
        return redirect()->route('service-request.view-quick-service-request', $id);
    }

    public function edit($id)
    {
        return redirect()->route('service-request.edit-quick-service-request', [$id, 'quick_service']);
    }

    public function update($id)
    {
        return redirect()->route('service-request.edit-quick-service-request', [$id, 'quick_service'])
            ->with('error', 'Edit quick service requests from the Service Request page.');
    }

    public function destroy($id)
    {
        return redirect()->route('service-request.index')->with('error', 'Manage quick service requests from the Service Request page.');
    }

    public function assignEngineer()
    {
        return redirect()->route('service-request.index')->with('error', 'Assign engineers from the service request page.');
    }
}
