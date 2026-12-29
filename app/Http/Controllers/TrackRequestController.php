<?php

namespace App\Http\Controllers;

use App\Models\Feedback;
use App\Models\ServiceRequest;
use App\Services\CaseHistory;
use Illuminate\Http\Request;

class TrackRequestController extends Controller
{
    public function index()
    {
        return view('/crm/track-request/index');
    }

    public function track(Request $request, CaseHistory $history)
    {
        $serviceId = ltrim(trim($request->validate(['service_id' => 'required|string|max:100'])['service_id']), '#');
        $serviceRequest = ServiceRequest::where('request_id', $serviceId)
            ->with(['customer.companyDetails', 'customer.panCardDetails', 'customer.primaryAddress', 'addressDetail', 'assignedEngineers.engineer', 'products.diagnosisDetails', 'amcPlan', 'amcScheduleMeetings.amc.amcPlan'])
            ->first();

        if (! $serviceRequest) {
            return back()->withInput()->withErrors(['service_id' => 'No service request found with this ID.']);
        }

        return view('/crm/track-request/index', [
            'serviceRequest' => $serviceRequest,
            'feedback' => Feedback::where('service_id', $serviceRequest->id)->where('customer_id', $serviceRequest->customer_id)->latest('id')->first(),
            'caseHistory' => $history->for($serviceRequest)->take(5),
        ]);
    }
}
