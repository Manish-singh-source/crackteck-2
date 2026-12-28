<?php

namespace App\Http\Controllers\Warehouse;

use App\Support\PanelPermission;
use Closure;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Illuminate\Support\HtmlString;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Spatie\SimpleExcel\SimpleExcelWriter;

/** Lists, Excel export, prints and small helpers shared by the warehouse module pages. */
trait Listing
{
    /**
     * $o: title, subtitle, rows (query or collection), columns [label => fn($row)], and optionally
     * actions fn($row), filters [name => [label, type, options]], buttons, cards, tabs, export (file name).
     */
    protected function listing(Request $request, array $o)
    {
        if (isset($o['export']) && $request->input('export') === 'excel') {
            return $this->excel($o['export'], $o['columns'], $o['rows'] instanceof Collection ? $o['rows'] : $o['rows']->lazy(500));
        }
        if (isset($o['export']) && in_array($request->input('export'), ['pdf', 'print'], true)) {
            return $this->paper($request, $o);
        }
        if ($o['rows'] instanceof Collection) {
            $page = LengthAwarePaginator::resolveCurrentPage();
            $o['rows'] = new LengthAwarePaginator($o['rows']->forPage($page, 25), $o['rows']->count(), 25, $page, ['path' => $request->url()]);
            $o['rows']->appends($request->query());
        } else {
            $o['rows'] = $o['rows']->paginate(25)->withQueryString();
        }
        $o['buttons'] = array_filter($o['buttons'] ?? [], fn ($b) => PanelPermission::allowsRoute($b[2]));

        return view('warehouse.module.list', $o + ['subtitle' => null, 'cards' => [], 'tabs' => [], 'filters' => [], 'actions' => null, 'export' => null]);
    }

    /** The filtered records as PDF or as a page to print. */
    private function paper(Request $request, array $o)
    {
        $pdf = $request->input('export') === 'pdf';
        $limit = $pdf ? 1500 : 5000;
        if ($o['rows']->count() > $limit) {
            return redirect($request->fullUrlWithQuery(['export' => null]))->with('error', "More than {$limit} rows. Narrow the filters, or use Excel for the full list.");
        }
        $used = collect($o['filters'] ?? [])->filter(fn ($f, $k) => is_string($request->input($k)) && $request->input($k) !== '')
            ->map(fn ($f, $k) => $f[0].': '.($f[1] === 'select' ? (collect($f[2])->all()[$request->input($k)] ?? $request->input($k)) : $request->input($k)))->implode(' · ');
        $data = ['title' => $o['title'], 'used' => $used, 'columns' => $o['columns'], 'rows' => $o['rows'] instanceof Collection ? $o['rows'] : $o['rows']->get(), 'pdf' => $pdf];

        return $pdf ? \Barryvdh\DomPDF\Facade\Pdf::loadView('warehouse.module.paper', $data)->setPaper('a4', 'landscape')->download($o['export'].'-'.now()->format('Y-m-d').'.pdf') : view('warehouse.module.paper', $data);
    }

    protected function excel(string $name, array $columns, iterable $rows)
    {
        $path = storage_path('app/'.$name.'-'.Str::random(8).'.xlsx');
        $writer = SimpleExcelWriter::create($path)->addHeader(array_keys($columns));
        foreach ($rows as $row) {
            $writer->addRow(array_map(function (Closure $value) use ($row) {
                $v = $value($row);
                $v = $v instanceof Htmlable ? trim(html_entity_decode(strip_tags(str_replace('<br>', ' ', $v->toHtml())), ENT_QUOTES)) : $v;

                // Text that starts like a formula must stay text in Excel.
                return is_string($v) && ! is_numeric($v) && preg_match('/^[=+\-@]./', $v) ? "'".$v : $v;
            }, $columns));
        }
        $writer->close();

        return response()->download($path, $name.'-'.now()->format('Y-m-d').'.xlsx')->deleteFileAfterSend(true);
    }

    /** Run a workflow step: its refusal goes back to the form as an error. */
    protected function step(Closure $action, string|Closure $done, ?Closure $to = null)
    {
        try {
            $result = $action();
        } catch (ValidationException $e) {
            return back()->withErrors($e->errors())->withInput();
        }

        return ($to ? redirect($to($result)) : back())->with('success', $done instanceof Closure ? $done($result) : $done);
    }

    /** @param  array<string,array{0:string,1:string}>  $map */
    protected static function badge(array $map, ?string $key): HtmlString
    {
        [$label, $color] = $map[$key] ?? [ucfirst(str_replace('_', ' ', (string) $key)), 'secondary'];

        return new HtmlString('<span class="badge bg-'.$color.'-subtle text-'.($color === 'light' ? 'dark' : $color).'">'.e($label).'</span>');
    }

    protected static function link(string $url, ?string $text): HtmlString
    {
        return new HtmlString('<a href="'.e($url).'">'.e($text).'</a>');
    }

    protected static function money(mixed $amount): string
    {
        return '₹'.number_format((float) $amount, 2);
    }

    protected static function person(mixed $staff): string
    {
        return $staff ? trim($staff->first_name.' '.$staff->last_name) : '—';
    }

    protected static function date(mixed $date, string $format = 'd M Y'): string
    {
        return $date ? \Illuminate\Support\Carbon::parse($date)->format($format) : '—';
    }

    /** Escaped search text for LIKE. */
    public static function like(Request $request, string $key = 'q'): ?string
    {
        $v = trim(is_string($request->input($key)) ? $request->input($key) : '');

        return $v === '' ? null : '%'.addcslashes($v, '%_\\').'%';
    }

    /** Labels for a select: [id => name]. */
    protected static function warehouses(bool $activeOnly = true): array
    {
        return \App\Models\Warehouse::with('branch')->when($activeOnly, fn ($q) => $q->where('status', 'active'))->orderBy('name')->get()->mapWithKeys(fn ($w) => [$w->id => $w->name.($w->branch ? ' · '.$w->branch->name : '')])->all();
    }

    protected static function products(): array
    {
        return \App\Models\Product::whereNull('deleted_at')->orderBy('product_name')->get(['id', 'product_name', 'sku'])->mapWithKeys(fn ($p) => [$p->id => "{$p->product_name} ({$p->sku})"])->all();
    }

    protected static function categories(): array
    {
        return \App\Models\ParentCategory::orderBy('name')->pluck('name', 'id')->all();
    }

    protected static function brands(): array
    {
        return \App\Models\Brand::orderBy('name')->pluck('name', 'id')->all();
    }

    protected static function vendors(): array
    {
        return \App\Models\Vendor::whereNull('deleted_at')->where('status', 'active')->get()->mapWithKeys(fn ($v) => [$v->id => $v->displayName()])->sort()->all();
    }

    protected static function engineers(): array
    {
        return \App\Models\Staff::where('staff_role', 'engineer')->where('status', 'active')->orderBy('first_name')->get()->mapWithKeys(fn ($s) => [$s->id => self::person($s)])->all();
    }
}
