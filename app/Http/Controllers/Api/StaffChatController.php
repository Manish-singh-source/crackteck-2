<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Api\Customer\CustomerController;
use App\Models\AssignedEngineer;
use App\Models\SupportChat;
use App\Services\SupportChatService;
use Illuminate\Http\Request;

/** Engineer app: chats with the customers of the cases assigned to the engineer. */
class StaffChatController extends CustomerController
{
    public function __construct(private SupportChatService $chats) {}

    public function index(Request $request)
    {
        $chats = $this->mine($request)->with(['customer', 'serviceRequest'])
            ->withCount(['messages as unread' => fn ($q) => $q->where('sender_type', 'customer')->whereNull('read_at')])
            ->orderByDesc('last_message_at')->get();

        return $this->ok($chats->map(fn ($c) => [
            'id' => $c->id,
            'service_request_id' => $c->service_request_id,
            'request_id' => $c->serviceRequest?->request_id,
            'customer_name' => trim($c->customer->first_name.' '.$c->customer->last_name),
            'unread' => (int) $c->unread,
            'last_message_at' => $c->last_message_at?->toIso8601String(),
        ])->values());
    }

    public function messages(Request $request, $id)
    {
        $chat = $this->mine($request)->findOrFail($id);

        return $this->ok($this->chats->messages($chat, 'staff', (int) $request->input('after_id', 0)));
    }

    public function send(Request $request, $id)
    {
        $chat = $this->mine($request)->findOrFail($id);
        $data = $this->check($request, ['message' => 'required|string|max:2000']);
        $this->chats->post($chat, 'staff', (int) $request->input('user_id'), $data['message']);

        return $this->ok($this->chats->messages($chat, 'staff', (int) $request->input('after_id', 0)), 'Message sent.', 201);
    }

    private function mine(Request $request)
    {
        // jwt.verify checks user_id against the signed-in staff member for every role except 4.
        $data = $this->check($request, ['role_id' => 'required|in:1', 'user_id' => 'required|integer|exists:staff,id']);
        $cases = AssignedEngineer::where('engineer_id', $data['user_id'])->where('status', 'active')->pluck('service_request_id');

        return SupportChat::where('type', 'technician')->whereIn('service_request_id', $cases);
    }
}
