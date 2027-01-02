<?php

namespace App\Http\Controllers;

use App\Models\AmcChangeRequest;
use App\Models\AmcPlan;
use App\Models\Customer;
use App\Models\CustomerEnquiry;
use App\Models\SupportChat;
use App\Services\AmcChangeRequestService;
use App\Services\CustomerNotifier;
use App\Services\SupportChatService;
use Illuminate\Http\Request;

/** CRM screens for what customers send from the app. */
class CustomerAppDeskController extends Controller
{
    public function enquiries()
    {
        return view('crm.app-desk.enquiries', ['enquiries' => CustomerEnquiry::with(['customer', 'lead'])->latest('id')->paginate(25)]);
    }

    public function updateEnquiry(Request $request, CustomerEnquiry $enquiry)
    {
        $data = $request->validate(['status' => 'required|in:'.implode(',', array_keys(CustomerEnquiry::STATUSES)), 'staff_note' => 'nullable|string|max:2000']);
        $changed = $enquiry->status !== $data['status'];
        $enquiry->update($data);
        if ($changed) {
            CustomerNotifier::send($enquiry->customer_id, "Enquiry {$enquiry->enquiry_number}", 'Status: '.CustomerEnquiry::STATUSES[$enquiry->status].'.', 'enquiry', ['enquiry_id' => $enquiry->id]);
        }

        return back()->with('success', 'Enquiry updated.');
    }

    public function changes()
    {
        return view('crm.app-desk.changes', [
            'changes' => AmcChangeRequest::with(['customer', 'amc.amcPlan', 'plan'])->orderByRaw("FIELD(status,'requested','quoted') DESC")->latest('id')->paginate(25),
            'plans' => AmcPlan::where('status', 'active')->orderBy('plan_name')->get(),
        ]);
    }

    public function updateChange(Request $request, AmcChangeRequest $change, AmcChangeRequestService $service)
    {
        $data = $request->validate([
            'action' => 'required|in:quote,reject',
            'amc_plan_id' => 'nullable|integer|exists:amc_plans,id',
            'charge' => [$change->type === 'add_device' && $request->input('action') === 'quote' ? 'required' : 'nullable', 'numeric', 'min:0', 'max:10000000'],
            'staff_note' => 'required_if:action,reject|nullable|string|max:2000',
        ]);
        $data['action'] === 'quote'
            ? $service->quote($change, $data['amc_plan_id'] ?? null, isset($data['charge']) ? (float) $data['charge'] : null, $data['staff_note'] ?? null, auth('staff_web')->id())
            : $service->reject($change, $data['staff_note']);

        return back()->with('success', $data['action'] === 'quote' ? 'Quotation sent to the customer.' : 'Request rejected.');
    }

    public function chats()
    {
        $chats = SupportChat::with(['customer', 'serviceRequest'])
            ->withCount(['messages as unread' => fn ($q) => $q->where('sender_type', 'customer')->whereNull('read_at')])
            ->orderByDesc('last_message_at')->paginate(30);

        return view('crm.app-desk.chats', compact('chats'));
    }

    public function showChat(SupportChat $chat, SupportChatService $service)
    {
        return view('crm.app-desk.chat', ['chat' => $chat->load(['customer', 'serviceRequest']), 'messages' => $service->messages($chat, 'staff')]);
    }

    public function replyChat(Request $request, SupportChat $chat, SupportChatService $service)
    {
        $data = $request->validate(['message' => 'required|string|max:2000']);
        $service->post($chat, 'staff', auth('staff_web')->id(), $data['message']);

        return redirect()->route('app-desk.chats.show', $chat);
    }

    public function offers()
    {
        return view('crm.app-desk.offers', ['customers' => Customer::count()]);
    }

    public function sendOffer(Request $request)
    {
        $data = $request->validate(['title' => 'required|string|max:100', 'message' => 'required|string|max:500']);
        $count = 0;
        Customer::query()->select('id')->chunkById(200, function ($customers) use ($data, &$count) {
            foreach ($customers as $customer) {
                CustomerNotifier::send($customer->id, $data['title'], $data['message'], 'offer');
                $count++;
            }
        });

        return back()->with('success', "Offer sent to {$count} customer(s).");
    }
}
