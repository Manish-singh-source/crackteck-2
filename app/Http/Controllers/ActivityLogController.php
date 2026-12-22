<?php

namespace App\Http\Controllers;

use App\Models\Customer;
use App\Models\Staff;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Spatie\Activitylog\Models\Activity;

class ActivityLogController extends Controller
{
    /**
     * Activity log with filters: user, action, module, date range and free-text search.
     */
    public function index(Request $request)
    {
        $query = Activity::with(['causer', 'subject'])->latest('id');

        if ($search = trim((string) $request->input('search'))) {
            $query->where(function (Builder $q) use ($search) {
                $q->where('description', 'like', "%{$search}%")
                    ->orWhere('log_name', 'like', "%{$search}%")
                    ->orWhere('properties', 'like', "%{$search}%")
                    ->orWhereHasMorph('causer', [Staff::class, Customer::class], function (Builder $c) use ($search) {
                        $c->where('first_name', 'like', "%{$search}%")
                            ->orWhere('last_name', 'like', "%{$search}%")
                            ->orWhere('email', 'like', "%{$search}%")
                            ->orWhere('phone', 'like', "%{$search}%");
                    });
            });
        }

        if ($user = $request->input('user')) {
            if ($user === 'system') {
                $query->whereNull('causer_id');
            } elseif (str_contains($user, ':')) {
                [$type, $id] = explode(':', $user, 2);
                $query->where('causer_type', $type)->where('causer_id', $id);
            }
        }

        if ($event = $request->input('event')) {
            $query->where('event', $event);
        }

        if ($module = $request->input('module')) {
            $query->where('log_name', $module);
        }

        if ($from = $request->input('from')) {
            $query->where('created_at', '>=', $from.' 00:00:00');
        }

        if ($to = $request->input('to')) {
            $query->where('created_at', '<=', $to.' 23:59:59');
        }

        $activities = $query->paginate(min(max((int) $request->input('per_page', 25), 10), 100))->withQueryString();

        return view('/crm/activity-logs/index', [
            'activities' => $activities,
            'users' => $this->userOptions(),
            'modules' => Activity::query()->distinct()->orderBy('log_name')->pluck('log_name')->filter()->values(),
            'events' => Activity::query()->distinct()->orderBy('event')->pluck('event')->filter()->values(),
        ]);
    }

    /** "Name" for whoever performed an action (staff, customer or admin user). */
    public static function causerName(?Model $causer): string
    {
        if (! $causer) {
            return 'System';
        }

        $name = trim(($causer->first_name ?? '').' '.($causer->last_name ?? ''));

        return $name !== '' ? $name : ($causer->name ?? $causer->email ?? ('#'.$causer->getKey()));
    }

    /** Role shown next to the user: web-panel access role, else job role / account type. */
    public static function causerRole(?Model $causer): string
    {
        if (! $causer) {
            return '';
        }

        if ($causer instanceof Staff) {
            $panelRole = $causer->roles->first()?->name;
            $jobRole = $causer->staff_role ? Str::headline($causer->staff_role) : null;

            return collect([$panelRole, $jobRole])->filter()->unique()->join(' · ');
        }

        if ($causer instanceof Customer) {
            return 'Customer';
        }

        return method_exists($causer, 'getRoleNames') ? $causer->getRoleNames()->join(', ') : class_basename($causer);
    }

    /** Readable label for the record an action was done on. */
    public static function subjectLabel(Activity $activity): string
    {
        if (! $activity->subject_type) {
            return '—';
        }

        $type = Str::headline(class_basename($activity->subject_type));
        $subject = $activity->subject;
        $name = null;

        if ($subject) {
            foreach (['name', 'title', 'plan_name', 'lead_number', 'request_id', 'order_number', 'quote_number', 'invoice_number', 'staff_code', 'ticket_no', 'sku'] as $field) {
                if (! empty($subject->{$field}) && is_scalar($subject->{$field})) {
                    $name = $subject->{$field};
                    break;
                }
            }
            if (! $name && (isset($subject->first_name) || isset($subject->last_name))) {
                $name = trim(($subject->first_name ?? '').' '.($subject->last_name ?? ''));
            }
        }

        return trim("{$type} #{$activity->subject_id}".($name ? " ({$name})" : ''));
    }

    private function userOptions(): array
    {
        $rows = DB::table('activity_log')
            ->select('causer_type', 'causer_id')
            ->whereNotNull('causer_id')
            ->distinct()
            ->get()
            ->groupBy('causer_type');

        $options = [];
        foreach ($rows as $type => $items) {
            if (! class_exists($type)) {
                continue;
            }
            $label = class_basename($type);
            foreach ($type::whereIn('id', $items->pluck('causer_id'))->get() as $model) {
                $options["{$type}:{$model->getKey()}"] = self::causerName($model)." ({$label})";
            }
        }
        asort($options);

        return $options;
    }
}
