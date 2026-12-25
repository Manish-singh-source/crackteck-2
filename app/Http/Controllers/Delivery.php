<?php

namespace App\Http\Controllers;

use Spatie\Permission\Models\Role;

/**
 * Delivery men are kept in the staff table; these old addresses lead to the Staff pages.
 */
class Delivery extends Controller
{
    public function index()
    {
        return redirect()->route('staff.index', ['role' => 'Delivery Man']);
    }

    public function create()
    {
        return redirect()->route('staff.create', Role::where('name', 'Delivery Man')->value('id'));
    }

    public function store()
    {
        return $this->create()->with('error', 'Add delivery men from the Staff page.');
    }

    public function view($id)
    {
        return redirect()->route('staff.view', $id);
    }

    public function edit($id)
    {
        return redirect()->route('staff.edit', $id);
    }

    public function update($id)
    {
        return redirect()->route('staff.edit', $id)->with('error', 'Edit delivery men from the Staff page.');
    }

    public function delete($id)
    {
        return redirect()->route('staff.index')->with('error', 'Deactivate delivery men from the Staff page.');
    }
}
