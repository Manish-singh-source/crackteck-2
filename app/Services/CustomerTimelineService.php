<?php

namespace App\Services;

use App\Models\Customer;
use App\Models\CustomerComplaint;
use App\Models\CustomerInteraction;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;

/**
 * One timeline of every interaction with a customer: calls, contacts written down by staff
 * (email, WhatsApp, meeting ...), complaints and their updates, feedback, service requests,
 * AMC contracts and visits, orders, leads, meetings, follow-ups, quotations and their chat,
 * support tickets and the messages (app / push notifications) sent to the customer.
 */
class CustomerTimelineService
{
    public const TYPES = [
        'call' => ['Calls', 'mdi-phone', 'primary'],
        'interaction' => ['Interactions', 'mdi-account-voice', 'dark'],
        'complaint' => ['Complaints', 'mdi-alert-circle-outline', 'danger'],
        'feedback' => ['Feedback', 'mdi-star-outline', 'warning'],
        'service' => ['Service', 'mdi-tools', 'info'],
        'order' => ['Orders', 'mdi-cart-outline', 'primary'],
        'sales' => ['Leads & Quotes', 'mdi-briefcase-outline', 'success'],
        'message' => ['Messages', 'mdi-message-text-outline', 'secondary'],
    ];

    public function for(Customer $customer, int $limit = 300): Collection
    {
        $events = collect()
            ->merge($this->calls($customer))
            ->merge($this->interactions($customer))
            ->merge($this->amcs($customer))
            ->merge($this->orders($customer))
            ->merge($this->tickets($customer))
            ->merge($this->complaints($customer))
            ->merge($this->feedback($customer))
            ->merge($this->services($customer))
            ->merge($this->sales($customer))
            ->merge($this->messages($customer));

        return $events->filter(fn ($e) => $e['at'])->sortByDesc(fn ($e) => $e['at']->timestamp)->values()->take($limit);
    }

    private function event(string $type, $at, string $title, ?string $detail = null, ?string $url = null, ?string $by = null): array
    {
        return ['type' => $type, 'at' => $at ? Carbon::parse($at) : null, 'title' => $title, 'detail' => $detail, 'url' => $url, 'by' => $by];
    }

    private function staffNames(): Collection
    {
        static $names;

        return $names ??= DB::table('staff')->get(['id', 'first_name', 'last_name'])->mapWithKeys(fn ($s) => [$s->id => trim($s->first_name.' '.$s->last_name)]);
    }

    private function link(string $route, $param): ?string
    {
        return Route::has($route) ? route($route, $param) : null;
    }

    private function calls(Customer $c): Collection
    {
        return DB::table('call_logs')->where('customer_id', $c->id)->get()->map(fn ($l) => $this->event(
            'call', $l->called_at ?? $l->created_at,
            ucfirst($l->direction ?? 'Call').' call'.($l->subject ? ': '.$l->subject : '').' · '.ucwords(str_replace('_', ' ', $l->status ?? '')),
            trim(($l->notes ?? '').($l->duration_minutes ? " ({$l->duration_minutes} min)" : '')),
            $this->link('call-logs.view', $l->id),
            $this->staffNames()[$l->staff_id] ?? null,
        ));
    }

    /** Emails, WhatsApp messages, meetings and notes written down by staff. */
    private function interactions(Customer $c): Collection
    {
        return CustomerInteraction::where('customer_id', $c->id)->get()->map(fn ($i) => $this->event(
            'interaction', $i->happened_at,
            (CustomerInteraction::CHANNELS[$i->channel] ?? $i->channel).($i->channel === 'note' ? '' : ' ('.strtolower(CustomerInteraction::DIRECTIONS[$i->direction] ?? '').')').': '.$i->subject,
            $i->details, null, $this->staffNames()[$i->staff_id] ?? null,
        ) + ['delete' => route('customer.interactions.destroy', $i->id)]);
    }

    private function amcs(Customer $c): Collection
    {
        $out = collect();
        foreach (DB::table('amcs')->where('customer_id', $c->id)->whereNull('deleted_at')->get() as $amc) {
            $url = $this->link('amcs-request.view', $amc->id);
            $out->push($this->event('service', $amc->created_at, "AMC contract #{$amc->request_id} created", null, $url, $this->staffNames()[$amc->created_by] ?? null));
            foreach (DB::table('amc_schedule_meetings')->where('amc_id', $amc->id)->where('status', 'completed')->get() as $v) {
                $out->push($this->event('service', $v->completed_at ?? $v->updated_at, "AMC #{$amc->request_id} visit {$v->visits_count} completed", $v->remarks, $url));
            }
        }

        return $out;
    }

    private function orders(Customer $c): Collection
    {
        return DB::table('orders')->where('customer_id', $c->id)->whereNull('deleted_at')->get()->map(fn ($o) => $this->event(
            'order', $o->created_at, "Order #{$o->order_number} placed · ₹".number_format((float) $o->total_amount, 2),
            'Status: '.ucwords(str_replace('_', ' ', (string) $o->status)), $this->link('order.view', $o->id),
        ));
    }

    /** Support and AMC tickets raised by the customer, with the replies. */
    private function tickets(Customer $c): Collection
    {
        $out = DB::table('amc_tickets')->where('customer_id', $c->id)->get()->map(fn ($t) => $this->event(
            'service', $t->created_at, "Ticket {$t->ticket_no} raised: {$t->subject}", $t->description, $t->amc_id ? $this->link('amcs-request.view', $t->amc_id) : null,
        ));
        foreach (DB::table('tickets')->where('customer_id', $c->id)->whereNull('deleted_at')->get() as $t) {
            $url = $this->link('support-ticket.view', $t->id);
            $out->push($this->event('service', $t->created_at, "Ticket {$t->ticket_number} raised: {$t->title}", $t->description, $url));
            foreach (DB::table('ticket_comments')->where('ticket_id', $t->id)->whereNull('deleted_at')->get() as $r) {
                $out->push($this->event('message', $r->created_at, "Ticket {$t->ticket_number}: ".($r->is_internal ? 'internal note' : 'reply'), $r->comment, $url));
            }
        }

        return $out;
    }

    private function complaints(Customer $c): Collection
    {
        $complaints = CustomerComplaint::where('customer_id', $c->id)->with('updates')->get();
        $out = collect();

        foreach ($complaints as $cmp) {
            $url = $this->link('complaints.show', $cmp->id);
            foreach ($cmp->updates as $u) {
                $title = match ($u->type) {
                    'created' => "Complaint {$cmp->complaint_no} registered: {$cmp->subject}",
                    'status_change' => "Complaint {$cmp->complaint_no}: ".(CustomerComplaint::STATUSES[$u->from_status] ?? $u->from_status).' → '.(CustomerComplaint::STATUSES[$u->to_status] ?? $u->to_status),
                    'escalation' => "Complaint {$cmp->complaint_no} escalated",
                    'resolution' => "Complaint {$cmp->complaint_no} resolution recorded",
                    'assignment' => "Complaint {$cmp->complaint_no} assignment",
                    default => "Complaint {$cmp->complaint_no} note",
                };
                $out->push($this->event('complaint', $u->created_at, $title, $u->note, $url, $this->staffNames()[$u->staff_id] ?? null));
            }
            if ($cmp->updates->isEmpty()) {
                $out->push($this->event('complaint', $cmp->created_at, "Complaint {$cmp->complaint_no} registered: {$cmp->subject}", $cmp->description, $url));
            }
        }

        return $out;
    }

    private function feedback(Customer $c): Collection
    {
        $cases = DB::table('service_requests')->where('customer_id', $c->id)->pluck('request_id', 'id');

        return DB::table('feedback')->where('customer_id', $c->id)->get()->map(fn ($f) => $this->event(
            'feedback', $f->created_at,
            str_repeat('★', (int) $f->rating).str_repeat('☆', 5 - (int) $f->rating).' feedback'.($f->service_type ? ' on '.ucwords(str_replace('_', ' ', $f->service_type)) : '').(isset($cases[$f->service_id]) ? ' #'.$cases[$f->service_id] : '')
                .' (via '.($f->source === 'app' ? 'app' : 'staff').')',
            $f->comments,
            $this->link('customer-feedback.index', ['search' => $c->phone]),
        ));
    }

    private function services(Customer $c): Collection
    {
        return DB::table('service_requests')->where('customer_id', $c->id)->whereNull('deleted_at')->get()
            ->flatMap(function ($s) {
                $url = $s->service_type === 'amc'
                    ? $this->link('service-request.view-amc-service-request', $s->id)
                    : $this->link('service-request.view-quick-service-request', $s->id);
                $type = ucwords(str_replace('_', ' ', $s->service_type));
                $rows = [$this->event('service', $s->created_at, "{$type} request #{$s->request_id} raised", 'Source: '.ucwords(str_replace('_', ' ', $s->request_source ?? 'crm')), $url, $this->staffNames()[$s->created_by] ?? null)];
                if ($s->status === 'completed') {
                    $rows[] = $this->event('service', $s->updated_at, "{$type} request #{$s->request_id} completed", null, $url);
                }

                return $rows;
            });
    }

    private function sales(Customer $c): Collection
    {
        $leads = DB::table('leads')->where('customer_id', $c->id)->whereNull('deleted_at')->get();
        $out = collect();
        foreach ($leads as $l) {
            $url = $this->link('leads.view', $l->id);
            // Notes are sometimes stored as JSON (lead form extras); show the free-text part.
            $notes = json_decode((string) $l->notes, true);
            $notes = is_array($notes) ? ($notes['additional_notes'] ?? null) : $l->notes;
            $out->push($this->event('sales', $l->created_at, "Lead {$l->lead_number} created (".str_replace('_', ' ', $l->requirement_type).')', $notes, $url, $this->staffNames()[$l->staff_id] ?? null));

            foreach (DB::table('follow_ups')->where('lead_id', $l->id)->whereNull('deleted_at')->get() as $f) {
                $at = trim($f->followup_date.' '.($f->followup_time ?? ''));
                $out->push($this->event('sales', $at, ucfirst($f->followup_type ?? 'Follow-up').' follow-up · '.ucfirst($f->status), $f->remarks, $this->link('follow-up.view-page', $f->id), $this->staffNames()[$f->staff_id] ?? null));
            }

            foreach (DB::table('meets')->where('lead_id', $l->id)->whereNull('deleted_at')->get() as $m) {
                $out->push($this->event('sales', trim($m->date.' '.($m->start_time ?? '')), 'Meeting: '.$m->meet_title.' · '.ucfirst((string) $m->status), $m->meeting_notes ?: $m->meet_agenda, $url, $this->staffNames()[$m->staff_id] ?? null));
            }

            foreach (DB::table('quotations')->where('lead_id', $l->id)->whereNull('deleted_at')->get() as $q) {
                $qUrl = $this->link('quotation.view', $q->id);
                $no = $q->quote_number ?: $q->quote_id;
                $out->push($this->event('sales', $q->created_at, "Quotation {$no} created · ₹".number_format((float) $q->total_amount, 2), null, $qUrl, $this->staffNames()[$q->staff_id] ?? null));
                if ($q->sent_at) {
                    $out->push($this->event('sales', $q->sent_at, "Quotation {$no} sent to customer", null, $qUrl));
                }
                if ($q->accepted_at) {
                    $out->push($this->event('sales', $q->accepted_at, "Quotation {$no} accepted", null, $qUrl));
                }
                foreach (DB::table('quotation_messages')->where('quotation_id', $q->id)->get() as $m) {
                    $out->push($this->event('message', $m->created_at, "Quotation {$no}: message from ".($m->sender_type === 'customer' ? 'customer' : 'staff'), $m->message, $qUrl, $m->sender_name));
                }
            }
        }

        return $out;
    }

    /** App / push notifications sent to the customer. */
    private function messages(Customer $c): Collection
    {
        if (! Schema::hasTable('notifications')) {
            return collect();
        }

        return DB::table('notifications')->where('notifiable_type', Customer::class)->where('notifiable_id', $c->id)
            ->latest()->limit(100)->get()
            ->map(function ($n) {
                $d = json_decode($n->data, true) ?: [];

                return $this->event('message', $n->created_at, 'Message sent: '.($d['title'] ?? 'Notification'), $d['message'] ?? $d['body'] ?? null);
            });
    }
}
