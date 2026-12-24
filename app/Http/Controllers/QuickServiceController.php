<?php

namespace App\Http\Controllers;

/**
 * Legacy quick-service catalogue. Quick services are now covered items with service type "quick_service"
 * (Operation Managers > Covered Items), so the old routes send users there. (The old QuickService model and
 * its table no longer exist, so every page here crashed.)
 */
class QuickServiceController extends Controller
{
    public function index()
    {
        return redirect()->route('covered-items.index');
    }

    public function create()
    {
        return redirect()->route('covered-items.create');
    }

    public function store()
    {
        return redirect()->route('covered-items.create')->with('error', 'Add quick services as covered items.');
    }

    public function edit($id)
    {
        return redirect()->route('covered-items.index');
    }

    public function update($id)
    {
        return redirect()->route('covered-items.index')->with('error', 'Edit quick services from Covered Items.');
    }

    public function destroy($id)
    {
        return redirect()->route('covered-items.index')->with('error', 'Delete quick services from Covered Items.');
    }
}
