<?php

namespace App\Http\Controllers\Api\Customer;

use App\Models\ServiceRequest;
use App\Models\SupportChat;
use App\Services\SupportChatService;
use Illuminate\Http\Request;

class ChatController extends CustomerController
{
    public function __construct(private SupportChatService $chats) {}

    public function index(Request $request)
    {
        $customer = $this->customer($request);
        $chats = SupportChat::with('serviceRequest')->where('customer_id', $customer->id)
            ->withCount(['messages as unread' => fn ($q) => $q->where('sender_type', 'staff')->whereNull('read_at')])
            ->orderByDesc('last_message_at')->get();

        return $this->ok($chats->map(fn ($c) => $this->present($c))->values());
    }

    /** Opens (or returns) the support chat, or the technician chat of a service request. */
    public function open(Request $request)
    {
        $customer = $this->customer($request);
        $data = $this->check($request, ['type' => 'required|in:support,technician', 'service_request_id' => 'required_if:type,technician|integer']);

        $key = ['customer_id' => $customer->id, 'type' => $data['type']];
        $subject = 'Customer support';
        if ($data['type'] === 'technician') {
            $case = ServiceRequest::where('customer_id', $customer->id)->findOrFail($data['service_request_id']);
            if (! $case->activeAssignment()->exists()) {
                $this->abortWith('A technician is not assigned to this request yet.');
            }
            $key['service_request_id'] = $case->id;
            $subject = 'Technician · '.$case->request_id;
        }
        $chat = SupportChat::firstOrCreate($key, ['subject' => $subject, 'status' => 'open', 'last_message_at' => now()]);

        return $this->ok($this->present($chat));
    }

    public function messages(Request $request, $id)
    {
        $chat = $this->chat($request, $id);

        return $this->ok($this->chats->messages($chat, 'customer', (int) $request->input('after_id', 0)));
    }

    public function send(Request $request, $id)
    {
        $chat = $this->chat($request, $id);
        $data = $this->check($request, ['message' => 'required|string|max:2000']);
        $this->chats->post($chat, 'customer', $chat->customer_id, $data['message']);

        return $this->ok($this->chats->messages($chat, 'customer', (int) $request->input('after_id', 0)), 'Message sent.', 201);
    }

    private function chat(Request $request, $id): SupportChat
    {
        $customer = $this->customer($request);

        return SupportChat::where('customer_id', $customer->id)->findOrFail($id);
    }

    private function present(SupportChat $chat): array
    {
        return [
            'id' => $chat->id,
            'type' => $chat->type,
            'subject' => $chat->subject,
            'service_request_id' => $chat->service_request_id,
            'status' => $chat->status,
            'unread' => (int) ($chat->unread ?? 0),
            'last_message_at' => $chat->last_message_at?->toIso8601String(),
        ];
    }
}
