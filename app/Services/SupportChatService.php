<?php

namespace App\Services;

use App\Jobs\SendFcmNotification;
use App\Models\Staff;
use App\Models\SupportChat;
use App\Models\SupportChatMessage;

/** Messages between a customer and the support team or the assigned technician. */
class SupportChatService
{
    /** Messages after `$afterId`, marking the other side's messages as read. */
    public function messages(SupportChat $chat, string $reader, int $afterId = 0): array
    {
        $chat->messages()->where('sender_type', '!=', $reader)->whereNull('read_at')->update(['read_at' => now()]);
        $rows = $chat->messages()->where('id', '>', $afterId)->get();
        $names = Staff::whereIn('id', $rows->where('sender_type', 'staff')->pluck('sender_id'))->get()->keyBy('id');

        return $rows->map(fn (SupportChatMessage $m) => [
            'id' => $m->id,
            'sender_type' => $m->sender_type,
            'sender_name' => $m->sender_type === 'staff'
                ? (trim(($names->get($m->sender_id)?->first_name ?? '').' '.($names->get($m->sender_id)?->last_name ?? '')) ?: 'Support')
                : trim($chat->customer->first_name.' '.$chat->customer->last_name),
            'message' => $m->message,
            'created_at' => $m->created_at->toIso8601String(),
        ])->values()->all();
    }

    public function post(SupportChat $chat, string $senderType, int $senderId, string $message): SupportChatMessage
    {
        $row = $chat->messages()->create(['sender_type' => $senderType, 'sender_id' => $senderId, 'message' => $message]);
        $chat->update(['last_message_at' => now(), 'status' => 'open']);
        $preview = \Illuminate\Support\Str::limit($message, 100);

        if ($senderType === 'staff') {
            CustomerNotifier::send($chat->customer_id, $chat->type === 'technician' ? 'Message from your technician' : 'Message from support', $preview, 'chat', ['chat_id' => $chat->id]);
        } elseif ($chat->type === 'technician') {
            $engineerId = $chat->serviceRequest?->activeAssignment()->value('engineer_id');
            if ($engineerId) {
                SendFcmNotification::dispatch([$engineerId], 'Message from customer', $preview, ['type' => 'chat', 'chat_id' => (string) $chat->id], []);
            }
        } else {
            StaffAlert::send('Support chat', trim($chat->customer->first_name.' '.$chat->customer->last_name).': '.$preview, 'support', 'app-desk.chats.show', ['chat' => $chat->id]);
        }

        return $row;
    }
}
