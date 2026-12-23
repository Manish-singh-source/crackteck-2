<?php

namespace App\Services;

use App\Models\Customer;
use App\Models\CustomerComplaint;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;

/**
 * One timeline of every interaction with a customer: calls, complaints and their
 * updates, feedback, service requests, leads, follow-ups, quotations and the
 * messages (app / push notifications) sent to the customer.
 */
class CustomerTimelineService
{
    public const TYPES = [
        'call' => ['Calls', 'mdi-phone', 'primary'],
        'complaint' => ['Complaints', 'mdi-alert-circle-outline', 'danger'],
        'feedback' => ['Feedback', 'mdi-star-outline', 'warning'],
        'service' => ['Service', 'mdi-tools', 'info'],
        'sales' => ['Leads & Quotes', 'mdi-briefcase-outline', 'success'],
        'message' => ['Messages', 'mdi-message-text-outline', 'secondary'],
    ];

    public function for(Customer $customer, int $limit = 150): Collection
    {
        $events = collect()
            ->merge($this->calls($customer))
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
        return DB::table('feedback')->where('customer_id', $c->id)->get()->map(fn ($f) => $this->event(
            'feedback', $f->created_at,
            str_repeat('★', (int) $f->rating).str_repeat('☆', 5 - (int) $f->rating).' feedback on '.ucwords(str_replace('_', ' ', $f->service_type)).' #'.$f->service_id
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
