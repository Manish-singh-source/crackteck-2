<?php

namespace App\Http\Controllers;

class InHandProductController extends Controller
{
    /** Stock held by engineers is managed in the warehouse panel; the old pages only had sample data. */
    public function index()
    {
        return redirect()->route('engineer-stock.index');
    }

    public function view()
    {
        return redirect()->route('engineer-stock.index');
    }
}
