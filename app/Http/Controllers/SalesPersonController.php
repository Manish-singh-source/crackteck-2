<?php

namespace App\Http\Controllers;

/**
 * Legacy sales person pages. Sales people are kept in the staff table (role "Salesperson"), their tasks are
 * follow-ups and their visits are meetings, so the old routes send users to those pages. (The old SalesPerson
 * model and the task / visit pages no longer existed, so every page here crashed.)
 */
class SalesPersonController extends Controller
{
    private const ROLE_ID = 3; // Salesperson

    public function index()
    {
        return redirect()->route('staff.index', ['role' => 'Sales Person']);
    }

    public function create()
    {
        return redirect()->route('staff.create', self::ROLE_ID);
    }

    public function store()
    {
        return redirect()->route('staff.create', self::ROLE_ID)->with('error', 'Add sales people from the Staff page.');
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
        return redirect()->route('staff.edit', $id)->with('error', 'Edit sales people from the Staff page.');
    }

    public function delete($id)
    {
        return redirect()->route('staff.index')->with('error', 'Deactivate sales people from the Staff page.');
    }

    public function task()
    {
        return redirect()->route('follow-up.index');
    }

    public function visit()
    {
        return redirect()->route('meets.index');
    }

    public function visitDetail($id)
    {
        return redirect()->route('meets.index');
    }
}
