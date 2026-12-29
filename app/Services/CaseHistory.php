<?php

namespace App\Services;

use App\Models\ServiceRequest;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Every dated event of a service request, gathered from the case tables, newest first.
 * OTP values are never included.
 */
class CaseHistory
{
    private const HIDDEN_FIELDS = ['otp', 'otp_expiry', 'customer_id', 'customer_address_id', 'created_by', 'request_id', 'amc_plan_id'];

    private array $events = [];

    private array $staff = [];

    public function for(ServiceRequest $case): Collection
    {
        $this->events = [];
        $this->staff = DB::table('staff')->get(['id', 'first_name', 'last_name'])
            ->mapWithKeys(fn ($s) => [$s->id => trim("{$s->first_name} {$s->last_name}")])
            ->all();

        $products = DB::table('service_request_products')->where('service_requests_id', $case->id)->pluck('name', 'id');

        $this->add($case->created_at, 'Case created', "{$case->request_id} ({$this->label($case->service_type)}), source: {$this->label($case->request_source)}");
        $this->changes($case);
        $this->reschedules($case->id);
        $this->assignments($case->id);
        $this->workPerformed($case->id);
        $this->diagnoses($case->id, $products);
        $this->pickupsAndReturns($case->id, $products);
        $this->parts($case->id, $products);
        $this->transfersAndIssues($case->id);
        $this->visits($case->id);
        $this->money($case->id);

        return collect($this->events)->sortByDesc(fn ($event) => $event['at']->getTimestamp())->values();
    }

    private function add($at, string $title, ?string $detail = null, ?string $by = null): void
    {
        if (! $at) {
            return;
        }

        $this->events[] = ['at' => Carbon::parse($at), 'title' => $title, 'detail' => trim((string) $detail), 'by' => $by];
    }

    /** One event for each filled timestamp column of a row. */
    private function stamps(object $row, array $columns, string $detail): void
    {
        foreach ($columns as $column => $title) {
            $this->add($row->{$column} ?? null, $title, $detail);
        }
    }

    private function rows(string $table, string $column, $value): Collection
    {
        $query = DB::table($table)->whereIn($column, (array) $value);

        if (\Illuminate\Support\Facades\Schema::hasColumn($table, 'deleted_at')) {
            $query->whereNull('deleted_at');
        }

        return $query->get();
    }

    private function name($id): string
    {
        return $id === null ? 'Unknown staff' : ($this->staff[$id] ?? 'Unknown staff');
    }

    private function label($value): string
    {
        return $value === null || $value === '' ? 'N/A' : ucwords(str_replace('_', ' ', (string) $value));
    }

    /** Field changes recorded in the activity log. */
    private function changes(ServiceRequest $case): void
    {
        $logs = DB::table('activity_log')
            ->where('subject_type', ServiceRequest::class)
            ->where('subject_id', $case->id)
            ->where('event', 'updated')
            ->get();

        foreach ($logs as $log) {
            $properties = json_decode($log->properties, true) ?: [];
            $changes = [];

            foreach ($properties['attributes'] ?? [] as $field => $new) {
                if (in_array($field, self::HIDDEN_FIELDS, true)) {
                    continue;
                }

                $old = $properties['old'][$field] ?? null;
                $changes[] = $this->label($field).': '.$this->label($old).' → '.$this->label($new);
            }

            if ($changes) {
                $by = $log->causer_type === \App\Models\Staff::class ? ($this->staff[$log->causer_id] ?? null) : null;
                $this->add($log->created_at, 'Case updated', implode(', ', $changes), $by);
            }
        }
    }

    /** Visits moved by the engineer, with the reason given in the app. */
    private function reschedules(int $caseId): void
    {
        $logs = DB::table('activity_log')->where('subject_type', ServiceRequest::class)->where('subject_id', $caseId)->where('event', 'rescheduled')->get();

        foreach ($logs as $log) {
            $p = json_decode($log->properties, true) ?: [];
            $this->add($log->created_at, 'Visit rescheduled', 'New date '.Carbon::parse($p['date'] ?? null)->format('d M Y').' - Reason: '.($p['reason'] ?? 'N/A'), $this->staff[$log->causer_id] ?? null);
        }
    }

    private function assignments(int $caseId): void
    {
        foreach ($this->rows('assigned_engineers', 'service_request_id', $caseId) as $row) {
            $this->add($row->assigned_at ?? $row->created_at, 'Engineer assigned', $this->name($row->engineer_id).($row->notes ? " - {$row->notes}" : ''));
            $this->add($row->engineer_approved_at, 'Engineer accepted the case', $this->name($row->engineer_id));
            $this->add($row->transferred_at, 'Case transferred', $this->name($row->engineer_id).' → '.$this->name($row->transferred_to));
        }

        foreach ($this->rows('remote_support_jobs', 'service_request_id', $caseId) as $job) {
            $this->add($job->assigned_at ?? $job->created_at, 'Remote support assigned', $this->name($job->staff_id));
            $this->add($job->escalate_at, 'Remote support escalated', $job->notes);

            foreach ($this->rows('remote_support_diagnoses', 'remote_support_job_id', $job->id) as $diagnosis) {
                $this->add($diagnosis->created_at, 'Remote diagnosis recorded', $diagnosis->diagnosis_notes ?: $diagnosis->fix_description);
            }
        }
    }

    private function workPerformed(int $caseId): void
    {
        foreach ($this->rows('service_request_products', 'service_requests_id', $caseId) as $row) {
            $this->add($row->work_performed_at ?? null, 'Work performed recorded', "{$row->name} - ".($row->work_performed ?? ''), $this->staff[$row->work_performed_by ?? 0] ?? null);
            $advice = \App\Models\ServiceRequestProduct::RECOMMENDATIONS[$row->recommendation_type ?? ''] ?? '';
            $this->add($row->recommendation_at ?? null, 'Engineer recommendation recorded', "{$row->name} - {$advice}".(($row->recommendation ?? '') ? ": {$row->recommendation}" : ''), $this->staff[$row->recommendation_by ?? 0] ?? null);
        }
    }

    private function diagnoses(int $caseId, Collection $products): void
    {
        foreach ($this->rows('engineer_diagnosis_details', 'service_request_id', $caseId) as $row) {
            $product = $products[$row->service_request_product_id] ?? 'Product';
            $this->add($row->created_at, 'Diagnosis recorded', $product.($row->diagnosis_notes ? " - {$row->diagnosis_notes}" : ''));
            $this->add($row->completed_at, 'Diagnosis completed', $product);
        }
    }

    private function pickupsAndReturns(int $caseId, Collection $products): void
    {
        foreach ($this->rows('service_request_product_pickups', 'request_id', $caseId) as $row) {
            $detail = ($products[$row->product_id] ?? 'Product').($row->assigned_person_id ? ' - '.$this->name($row->assigned_person_id) : '');
            $this->add($row->created_at, 'Pickup requested', $detail.($row->reason ? " ({$row->reason})" : ''));
            $this->stamps($row, [
                'assigned_at' => 'Pickup assigned', 'admin_approved_at' => 'Pickup approved by admin',
                'customer_approved_at' => 'Pickup approved by customer', 'customer_rejected_at' => 'Pickup rejected by customer',
                'approved_at' => 'Pickup approved', 'picked_at' => 'Product picked up', 'received_at' => 'Product received',
                'cancelled_at' => 'Pickup cancelled', 'returned_at' => 'Product returned',
            ], $detail);
        }

        foreach ($this->rows('service_request_product_returns', 'request_id', $caseId) as $row) {
            $detail = ($products[$row->product_id] ?? 'Product').($row->assigned_person_id ? ' - '.$this->name($row->assigned_person_id) : '');
            $this->stamps($row, [
                'assigned_at' => $row->reinstallation ? 'Return and reinstallation assigned' : 'Return assigned',
                'accepted_at' => 'Return accepted', 'picked_at' => 'Return picked up', 'delivered_at' => 'Return delivered',
            ], $detail);
            $this->add($row->cancelled_at, 'Return cancelled', $detail.($row->cancel_reason ? " ({$row->cancel_reason})" : ''), $this->staff[$row->cancelled_by ?? 0] ?? null);
            $this->add($row->installed_at, 'Device reinstalled', ($products[$row->product_id] ?? 'Product')." - {$row->installation_notes}", $this->staff[$row->installed_by ?? 0] ?? null);
        }
    }

    private function parts(int $caseId, Collection $products): void
    {
        $requests = $this->rows('service_request_product_request_parts', 'request_id', $caseId);
        $parts = DB::table('products')->whereIn('id', $requests->pluck('part_id')->filter())->pluck('product_name', 'id');

        foreach ($requests as $row) {
            $detail = ($parts[$row->part_id] ?? 'Part')." × {$row->requested_quantity} for ".($products[$row->product_id] ?? 'product');
            $this->add($row->created_at, 'Part requested', $detail.($row->reason ? " ({$row->reason})" : ''));
            $this->stamps($row, [
                'admin_approved_at' => 'Part approved by admin', 'admin_rejected_at' => 'Part rejected by admin',
                'quote_sent_at' => 'Part quotation sent to customer', 'paid_at' => 'Part payment received', 'issued_at' => 'Part issued from warehouse (stock deducted)',
                'customer_approved_at' => 'Part approved by customer', 'customer_rejected_at' => 'Part rejected by customer',
                'warehouse_approved_at' => 'Part approved by warehouse', 'warehouse_rejected_at' => 'Part rejected by warehouse',
                'assigned_at' => 'Part assigned', 'assigned_approved_at' => 'Part assignment accepted',
                'assigned_rejected_at' => 'Part assignment rejected', 'picked_at' => 'Part picked', 'in_transit_at' => 'Part in transit',
                'delivered_at' => 'Part delivered', 'used_at' => 'Part used', 'cancelled_at' => 'Part request cancelled',
            ], $detail);
        }
    }

    private function transfersAndIssues(int $caseId): void
    {
        foreach ($this->rows('case_transfer_requests', 'service_request_id', $caseId) as $row) {
            $detail = $this->name($row->requesting_engineer_id).($row->new_engineer_id ? ' → '.$this->name($row->new_engineer_id) : '');
            $this->add($row->created_at, 'Case transfer requested', $detail.($row->engineer_reason ? " ({$row->engineer_reason})" : ''));
            $this->stamps($row, ['approved_at' => 'Case transfer approved', 'rejected_at' => 'Case transfer rejected'], $detail);
        }

        foreach ($this->rows('field_issues', 'service_request_id', $caseId) as $row) {
            $this->add($row->created_at, 'Field issue reported', $this->label($row->issue_type)." - {$row->issue_description}");
            $this->add($row->resolved_at, 'Field issue resolved', $row->resolution_notes);
        }
    }

    private function visits(int $caseId): void
    {
        foreach ($this->rows('amc_schedule_meetings', 'service_request_id', $caseId) as $row) {
            $this->add($row->rescheduled_at, "Visit {$row->visits_count} rescheduled", $row->remarks);
            $this->add($row->completed_at, "Visit {$row->visits_count} completed", $row->remarks);
        }
    }

    private function money(int $caseId): void
    {
        foreach ($this->rows('service_request_quotations', 'request_id', $caseId) as $row) {
            $this->add($row->created_at, 'Quotation created', 'Total ₹'.number_format((float) $row->grand_total, 2));
            $this->add($row->paid_at, 'Quotation paid', '₹'.number_format((float) $row->paid_amount, 2));
        }

        if (\Illuminate\Support\Facades\Schema::hasTable('repair_estimates')) {
            foreach (\App\Models\RepairEstimate::where('service_request_id', $caseId)->get() as $row) {
                $detail = "{$row->estimate_number} - ₹".number_format((float) $row->grand_total, 2);
                $this->add($row->created_at, 'Repair estimate created', $detail);
                $this->add($row->sent_at, 'Repair estimate sent to customer', $detail);
                $this->add($row->responded_at, 'Repair estimate '.(['approved' => 'approved', 'rejected' => 'rejected'][$row->status] ?? 'answered').' by customer', $detail.($row->response_note ? " ({$row->response_note})" : ''));
                $this->add($row->parts_deducted_at, 'Repair parts taken from stock', $row->estimate_number);
                $this->add($row->repair_completed_at, 'Repair completed', $detail.($row->repair_notes ? " - {$row->repair_notes}" : ''), $this->staff[$row->repair_completed_by ?? 0] ?? null);
                foreach ($row->qcAttempts() as $check) {
                    $failed = $check['result'] === 'failed';
                    if ($failed) { // the estimate itself only keeps the last completion
                        $this->add($check['repaired_at'] ?? null, 'Repair completed', $row->estimate_number.' - '.($check['repair_notes'] ?? ''), $this->staff[$check['repaired_by'] ?? 0] ?? null);
                    }
                    $this->add($check['at'], $failed ? 'Quality check failed' : 'Quality check passed', "{$row->estimate_number} - {$check['notes']}", $this->staff[$check['by'] ?? 0] ?? null);
                }
            }
        }

        foreach ($this->rows('service_request_payments', 'service_request_id', $caseId) as $row) {
            $this->add($row->payment_date ?? $row->created_at, 'Payment recorded', '₹'.number_format((float) $row->total_amount, 2).' - '.$this->label($row->payment_status));
        }

        foreach ($this->rows('cash_received', 'service_request_id', $caseId) as $row) {
            $this->add($row->created_at, 'Cash received', '₹'.number_format((float) $row->amount, 2).' by '.$this->name($row->staff_id));
        }
    }
}
