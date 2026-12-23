<?php

namespace App\Http\Controllers;

/**
 * The old "Client Receipts" pages were static mock-ups (sample rows, a form that saved nothing).
 * Customer payments are recorded by CustomerPaymentController and listed on the Payments page,
 * so the old URLs (still used in bookmarks and the functionality checklist) lead there.
 */
class ClientReceiptController extends Controller
{
    public function index()
    {
        return redirect()->route('payments');
    }

    public function create()
    {
        return redirect()->route('payments.create');
    }

    public function view()
    {
        return redirect()->route('payments');
    }

    public function edit()
    {
        return redirect()->route('payments');
    }
}
