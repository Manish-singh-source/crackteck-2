<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Warehouse\Listing;
use App\Models\WarehouseRack;
use App\Support\PanelPermission;
use App\Support\RequestText;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** Racks and bins of the warehouses. */
class WarehouseRackController extends Controller
{
    use Listing;

    public const STATUSES = ['active' => ['Active', 'success'], 'inactive' => ['Inactive', 'secondary']];

    public function index(Request $request)
    {
        RequestText::clean($request);
        $like = self::like($request);

        return $this->listing($request, [
            'title' => 'Racks / Bins', 'subtitle' => 'Storage places inside the warehouses. They can be chosen in GRNs, transfers and stock placement.', 'export' => 'racks', 'buttons' => [['Add Rack', route('rack.create', array_filter(['warehouse_id' => $request->integer('warehouse_id')])), 'rack.create']],
            'rows' => WarehouseRack::with('warehouse')->when($request->integer('warehouse_id'), fn ($q, $v) => $q->where('warehouse_id', $v))->when(isset(self::STATUSES[$request->input('status')]), fn ($q) => $q->where('status', $request->input('status')))
                ->when($like, fn ($q) => $q->where(fn ($w) => $w->where('rack_name', 'like', $like)->orWhere('rack_no', 'like', $like)))->orderBy('warehouse_id')->orderBy('rack_no'),
            'filters' => ['q' => ['Search', 'text', 'Rack code or name'], 'warehouse_id' => ['Warehouse', 'select', self::warehouses(false)], 'status' => ['Status', 'select', ['active' => 'Active', 'inactive' => 'Inactive']]],
            'columns' => ['Rack Code' => fn ($r) => $r->rack_no, 'Rack Name' => fn ($r) => $r->rack_name, 'Warehouse' => fn ($r) => $r->warehouse?->name ?? '—', 'Floor / Room' => fn ($r) => $r->floor ?: '—', 'Row' => fn ($r) => $r->zone_area ?: '—', 'Shelf' => fn ($r) => $r->level_no ?: '—', 'Bin' => fn ($r) => $r->position_no ?: '—',
                'Capacity' => fn ($r) => (int) $r->quantity ?: 'No limit', 'Stored' => fn ($r) => (int) $r->filled_quantity, 'Status' => fn ($r) => self::badge(self::STATUSES, $r->status)],
            'actions' => fn ($r) => [PanelPermission::allowsRoute('stock.index') ? ['Stock', route('stock.index', ['rack_id' => $r->id])] : null, PanelPermission::allowsRoute('rack.edit') ? ['Edit', route('rack.edit', $r->id)] : null],
        ]);
    }

    public function create(Request $request)
    {
        return $this->form(null, $request->integer('warehouse_id') ?: null);
    }

    public function edit($id)
    {
        return $this->form(WarehouseRack::findOrFail($id), null);
    }

    private function form(?WarehouseRack $rack, ?int $warehouse)
    {
        $forms = $rack && PanelPermission::allowsRoute('rack.delete') && ! $rack->filled_quantity;

        return view('warehouse.rack.form', [
            'rack' => $rack, 'deletable' => $forms,
            'fields' => [
                'warehouse_id' => ['label' => 'Warehouse', 'type' => 'select', 'options' => self::warehouses(false), 'value' => $rack?->warehouse_id ?? $warehouse, 'required' => true, 'col' => 'col-md-4'],
                'rack_no' => ['label' => 'Rack Code', 'value' => $rack?->rack_no, 'required' => true, 'maxlength' => 50, 'col' => 'col-md-4', 'hint' => 'Unique in the warehouse, for example A-01'],
                'rack_name' => ['label' => 'Rack Name', 'value' => $rack?->rack_name, 'required' => true, 'maxlength' => 100, 'col' => 'col-md-4'],
                'floor' => ['label' => 'Floor / Room', 'value' => $rack?->floor, 'maxlength' => 50, 'col' => 'col-md-3'], 'zone_area' => ['label' => 'Row', 'value' => $rack?->zone_area, 'maxlength' => 50, 'col' => 'col-md-3'],
                'level_no' => ['label' => 'Shelf', 'value' => $rack?->level_no, 'maxlength' => 50, 'col' => 'col-md-3'], 'position_no' => ['label' => 'Bin Number', 'value' => $rack?->position_no, 'maxlength' => 50, 'col' => 'col-md-3'],
                'quantity' => ['label' => 'Capacity (units, optional)', 'type' => 'number', 'min' => 0, 'value' => (int) $rack?->quantity ?: null, 'col' => 'col-md-3', 'hint' => $rack ? "{$rack->filled_quantity} unit(s) stored now" : 'Empty = no limit'],
                'status' => ['label' => 'Status', 'type' => 'select', 'options' => ['active' => 'Active', 'inactive' => 'Inactive'], 'value' => $rack?->status ?? 'active', 'required' => true, 'col' => 'col-md-3'],
            ],
        ]);
    }

    public function store(Request $request)
    {
        $rack = WarehouseRack::create($this->data($request, null));
        $done = "Rack {$rack->rack_no} added.";

        return $request->input('then') === 'another' ? redirect()->route('rack.create', ['warehouse_id' => $rack->warehouse_id])->with('success', $done) : redirect()->route('rack.index', ['warehouse_id' => $rack->warehouse_id])->with('success', $done);
    }

    public function update(Request $request, $id)
    {
        $rack = WarehouseRack::findOrFail($id);
        $d = $this->data($request, $rack);
        if ($rack->filled_quantity && ((int) $d['warehouse_id'] !== (int) $rack->warehouse_id || ($d['quantity'] && $d['quantity'] < $rack->filled_quantity))) {
            return back()->withInput()->with('error', "{$rack->filled_quantity} unit(s) stand in this rack. Move them first, or keep the warehouse and a capacity of at least {$rack->filled_quantity}.");
        }
        $rack->update($d);

        return redirect()->route('rack.index', ['warehouse_id' => $rack->warehouse_id])->with('success', "Rack {$rack->rack_no} saved.");
    }

    private function data(Request $request, ?WarehouseRack $rack): array
    {
        $d = $request->validate([
            'warehouse_id' => 'required|exists:warehouses,id', 'rack_no' => ['required', 'string', 'max:50', Rule::unique('warehouse_racks', 'rack_no')->where('warehouse_id', $request->input('warehouse_id'))->ignore($rack?->id)], 'rack_name' => 'required|string|max:100', 'zone_area' => 'nullable|string|max:50',
            'level_no' => 'nullable|string|max:50', 'position_no' => 'nullable|string|max:50', 'floor' => 'nullable|string|max:50', 'quantity' => 'nullable|integer|min:0|max:1000000', 'status' => 'required|in:active,inactive',
        ], ['rack_no.unique' => 'This warehouse already has a rack with this code.']);

        return array_merge($d, ['zone_area' => $d['zone_area'] ?? '', 'quantity' => (int) ($d['quantity'] ?? 0)]);
    }

    public function delete($id)
    {
        $rack = WarehouseRack::findOrFail($id);
        if ($rack->filled_quantity) {
            return redirect()->route('rack.index')->with('error', "{$rack->filled_quantity} unit(s) stand in rack {$rack->rack_no}. Move them first, or set the rack to inactive.");
        }
        $rack->delete();

        return redirect()->route('rack.index')->with('success', 'Rack deleted.');
    }

    public function getDependentData(Request $request)
    {
        $type = $request->type; // rack / zone / rack_no / level / position
        $id = $request->id;   // selected parent id

        $query = WarehouseRack::query();

        if ($type == 'rack') {
            $data = $query->where('warehouse_id', $id)->pluck('rack_name', 'id');
        } elseif ($type == 'zone') {
            $data = $query->where('id', $id)->pluck('zone_area', 'id');
        } elseif ($type == 'rack_no') {
            $data = $query->where('id', $id)->pluck('rack_no', 'id');
        } elseif ($type == 'level') {
            $data = $query->where('id', $id)->pluck('level_no', 'id');
        } elseif ($type == 'position') {
            $data = $query->where('id', $id)->pluck('position_no', 'id');
        } else {
            $data = [];
        }

        return response()->json($data);
    }
}
