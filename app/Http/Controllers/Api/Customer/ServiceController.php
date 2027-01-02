<?php

namespace App\Http\Controllers\Api\Customer;

use App\Models\ServiceRequest;
use App\Models\StaffLocation;
use App\Services\CustomerServiceReport;
use App\Services\StaffAlert;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;

/** Customer side of a service case: booking preferences, reschedule, issue videos, technician and report. */
class ServiceController extends CustomerController
{
    /** The customer can still move the visit while the work has not started. */
    private const RESCHEDULABLE = ['pending', 'admin_approved', 'assigned_engineer', 'engineer_approved'];

    /** The technician's position is shared only while a visit is under way. */
    private const TRACKABLE = ['engineer_approved', 'in_progress', 'picking'];

    private const TIME_SLOTS = ['10:00 AM - 12:00 PM', '12:00 PM - 2:00 PM', '2:00 PM - 4:00 PM', '4:00 PM - 6:00 PM'];

    public function slots(Request $request)
    {
        $this->customer($request);

        return $this->ok(['time_slots' => self::TIME_SLOTS, 'visit_modes' => ['home' => 'Home visit', 'office' => 'Office visit']]);
    }

    public function booking(Request $request, $id)
    {
        return $this->ok($this->present($this->case($request, $id)));
    }

    public function reschedule(Request $request, $id)
    {
        $case = $this->case($request, $id);
        $data = $this->check($request, [
            'date' => 'required|date|after_or_equal:today|before_or_equal:'.now()->addMonths(3)->toDateString(),
            'time' => 'required|string|in:'.implode(',', self::TIME_SLOTS),
            'visit_mode' => 'nullable|in:home,office',
            'reason' => 'nullable|string|max:500',
        ]);
        if (! in_array($case->status, self::RESCHEDULABLE, true)) {
            $this->abortWith('This request can no longer be rescheduled. Please contact support.');
        }
        if ($this->slotStart($data['date'], $data['time'])->lt(now()->addHours(2))) {
            $this->abortWith('Choose a slot at least 2 hours from now.');
        }

        $case->forceFill([
            'preferred_start_date' => $data['date'],
            'preferred_time' => $data['time'],
            'reschedule_date' => $data['date'],
            'visit_mode' => $data['visit_mode'] ?? $case->visit_mode,
        ])->save();

        $when = Carbon::parse($data['date'])->format('d M Y').', '.$data['time'];
        StaffAlert::send('Visit rescheduled by customer', "Case {$case->request_id} moved to {$when}".(! empty($data['reason']) ? ": {$data['reason']}" : '.'), 'service', 'service-request.view-quick-service-request', ['id' => $case->id]);
        $this->tellEngineer($case, "Case {$case->request_id} was moved by the customer to {$when}.");

        return $this->ok($this->present($case), 'Visit rescheduled.');
    }

    public function uploadVideo(Request $request, $id)
    {
        $case = $this->case($request, $id);
        $this->check($request, [
            'product_id' => 'required|integer',
            'video' => 'required|file|mimetypes:video/mp4,video/quicktime,video/3gpp,video/webm,video/x-matroska|max:36000',
        ], ['video.max' => 'The video must be 35 MB or smaller.', 'video.uploaded' => 'The video is too large to upload (35 MB maximum).']);
        $product = $case->products()->findOrFail($request->input('product_id'));

        $videos = (array) $product->videos;
        if (count($videos) >= 3) {
            $this->abortWith('Up to 3 videos can be added for a device.');
        }
        $file = $request->file('video');
        $name = time().'_'.uniqid().'.'.($file->guessExtension() ?: 'mp4');
        $file->move(public_path('uploads/crm/service-request/videos'), $name);
        $videos[] = 'uploads/crm/service-request/videos/'.$name;
        $product->forceFill(['videos' => $videos])->save();

        return $this->ok($this->present($case->refresh()), 'Video uploaded.', 201);
    }

    public function technician(Request $request, $id)
    {
        $case = $this->case($request, $id);
        $assignment = $case->activeAssignment()->with('engineer')->first();
        $engineer = $assignment?->engineer;
        if (! $engineer) {
            return $this->ok(['assigned' => false, 'status' => $case->status], 'A technician is not assigned yet.');
        }

        $location = null;
        if (in_array($case->status, self::TRACKABLE, true)) {
            $point = StaffLocation::where('staff_id', $engineer->id)->where('recorded_at', '>=', now()->subMinutes(30))->latest('recorded_at')->first();
            $location = $point ? ['latitude' => (float) $point->latitude, 'longitude' => (float) $point->longitude, 'recorded_at' => $point->recorded_at] : null;
        }

        return $this->ok([
            'assigned' => true,
            'status' => $case->status,
            'name' => trim($engineer->first_name.' '.$engineer->last_name),
            'phone' => $engineer->phone,
            'accepted' => (bool) $assignment->is_approved_by_engineer,
            'trackable' => in_array($case->status, self::TRACKABLE, true),
            'location' => $location,
        ]);
    }

    public function report(Request $request, $id, CustomerServiceReport $report)
    {
        $case = $this->case($request, $id);
        if (! in_array($case->status, ['completed', 'closed'], true)) {
            $this->abortWith('The service report is available once the work is completed.');
        }

        return $report->download($case);
    }

    private function case(Request $request, $id): ServiceRequest
    {
        $customer = $this->customer($request);

        return ServiceRequest::where('customer_id', $customer->id)->findOrFail($id);
    }

    private function slotStart(string $date, string $slot): Carbon
    {
        return Carbon::parse($date.' '.trim(explode('-', $slot)[0]));
    }

    private function present(ServiceRequest $case): array
    {
        return [
            'id' => $case->id,
            'request_id' => $case->request_id,
            'status' => $case->status,
            'preferred_date' => $case->reschedule_date ?: $case->preferred_start_date,
            'preferred_time' => $case->preferred_time,
            'visit_mode' => $case->visit_mode,
            'can_reschedule' => in_array($case->status, self::RESCHEDULABLE, true),
            'report_available' => in_array($case->status, ['completed', 'closed'], true),
            'time_slots' => self::TIME_SLOTS,
            'devices' => $case->products()->get()->map(fn ($p) => [
                'id' => $p->id,
                'name' => $p->name,
                'videos' => array_map(fn ($v) => $this->mediaUrl($v), (array) $p->videos),
            ])->values(),
        ];
    }

    private function tellEngineer(ServiceRequest $case, string $message): void
    {
        if ($engineerId = $case->activeAssignment()->value('engineer_id')) {
            \App\Jobs\SendFcmNotification::dispatch([$engineerId], 'Visit rescheduled', $message, ['type' => 'service_request', 'service_request_id' => (string) $case->id], []);
        }
    }
}
