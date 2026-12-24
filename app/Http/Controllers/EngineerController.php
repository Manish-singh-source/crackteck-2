<?php

namespace App\Http\Controllers;

use Spatie\Permission\Models\Role;

/**
 * Legacy engineer pages. Engineers are kept in the staff table and managed from Access Control > Staff,
 * so the old routes send users to the matching staff page. (The old Engineer / AmcServiceVisit /
 * assignment models these pages used no longer exist, so every page here crashed.)
 */
class EngineerController extends Controller
{
    public function index()
    {
        return redirect()->route('staff.index', ['role' => 'Engineer']);
    }

    public function create()
    {
        $roles = Role::where('name', '!=', 'Customer')->get();

        return view('/crm/access-control/staff/create', compact('roles'));
    }

    public function store()
    {
        return redirect()->route('staff.create')->with('error', 'Add engineers from the Staff page.');
    }

    public function view($id)
    {
        // The staff profile shows the engineer's details and service history.
        return redirect()->route('staff.view', $id);
    }

    public function visitDetail($id)
    {
        // AMC visits are now shown on the AMC service page.
        return redirect()->route('amc-services.index');
    }

    public function edit($id)
    {
        return redirect()->route('staff.edit', $id);
    }

    public function update($id)
    {
        return redirect()->route('staff.edit', $id)->with('error', 'Edit engineers from the Staff page.');
    }

    public function delete($id)
    {
        return redirect()->route('staff.index')->with('error', 'Deactivate engineers from the Staff page.');
    }
}
