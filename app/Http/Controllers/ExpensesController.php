<?php

namespace App\Http\Controllers;

use App\Models\Staff;
use App\Models\StaffWallet;
use Illuminate\Http\Request;

class ExpensesController extends Controller
{
    /**
     * Display a listing of the staff wallet expenses.
     */
    public function index(Request $request)
    {
        $query = StaffWallet::with('staff')->latest();

        if ($request->filled('status')) {
            $query->where('status', $request->input('status'));
        }
        if ($request->filled('staff_id')) {
            $query->where('staff_id', $request->input('staff_id'));
        }
        if ($request->filled('from')) {
            $query->whereDate('created_at', '>=', $request->input('from'));
        }
        if ($request->filled('to')) {
            $query->whereDate('created_at', '<=', $request->input('to'));
        }

        $expenses = $query->paginate(20)->withQueryString();
        $staff = Staff::whereIn('staff_role', ['engineer', 'delivery_man'])->where('status', 'active')->orderBy('first_name')->get();

        return view('crm.accounts.expenses.index', compact('expenses', 'staff'));
    }

    /**
     * Show the form for creating a new expense.
     */
    public function create()
    {
        $staffTypes = [
            'engineer' => 'Engineer',
            'delivery_man' => 'Delivery Man',
        ];

        $staff = Staff::whereIn('staff_role', ['engineer', 'delivery_man'])
            ->where('status', 'active')
            ->get();

        return view('/crm/accounts/expenses/create', compact('staff', 'staffTypes'));
    }

    /**
     * Store a newly created expense in storage.
     */
    public function store(Request $request)
    {
        $validated = $request->validate([
            'staff_type' => 'required|string|in:engineer,delivery_man',
            'staff_id' => ['required', 'integer', \Illuminate\Validation\Rule::exists('staff', 'id')->where('staff_role', $request->input('staff_type'))],
            'amount' => 'required|numeric|min:0.01|max:99999999',
            'reason' => 'required|string',
            'receipt' => 'nullable|file|mimes:jpg,jpeg,png,pdf|max:2048',
        ]);

        // Handle receipt file upload
        $receiptPath = null;
        if ($request->hasFile('receipt')) {
            $receipt = $request->file('receipt');
            $receiptName = time().'_'.$receipt->getClientOriginalName();
            $receipt->storeAs('receipts', $receiptName, 'public');
            $receiptPath = 'receipts/'.$receiptName;
        }

        StaffWallet::create([
            'staff_type' => $validated['staff_type'],
            'staff_id' => $validated['staff_id'],
            'amount' => $validated['amount'],
            'reason' => $validated['reason'],
            'receipt' => $receiptPath,
            'status' => 'admin_approved',
        ]);

        return redirect()->route('expenses.index')->with('success', 'Expense submitted successfully');
    }

    /**
     * Display the specified expense.
     */
    public function view($id)
    {
        $expense = StaffWallet::with('staff')->findOrFail($id);

        return view('/crm/accounts/expenses/view', compact('expense'));
    }

    /**
     * Show the form for editing the specified expense.
     */
    public function edit($id)
    {
        $expense = StaffWallet::findOrFail($id);

        $staffTypes = [
            'engineer' => 'Engineer',
            'delivery_man' => 'Delivery Man',
        ];

        $staff = Staff::whereIn('staff_role', ['engineer', 'delivery_man'])
            ->where('status', 'active')
            ->get();

        return view('/crm/accounts/expenses/edit', compact('expense', 'staff', 'staffTypes'));
    }

    /**
     * Update the specified expense in storage.
     */
    public function update(Request $request, $id)
    {
        $expense = StaffWallet::findOrFail($id);

        $validated = $request->validate([
            // 'staff_type' => 'required|string|in:engineer,delivery_man',
            // 'staff_id' => 'required|integer|exists:staff,id',
            'amount' => 'required|numeric|min:0.01|max:99999999',
            // 'reason' => 'required|string',
            'receipt' => 'nullable|file|mimes:jpg,jpeg,png,pdf|max:2048',
            'status' => 'required|string|in:pending,admin_approved,admin_rejected,paid',
        ]);

        $expense->guardChange($validated['status']);

        // Handle receipt file upload
        if ($request->hasFile('receipt')) {
            $receipt = $request->file('receipt');
            $receiptName = time().'_'.$receipt->getClientOriginalName();
            $receipt->storeAs('receipts', $receiptName, 'public');
            $validated['receipt'] = 'receipts/'.$receiptName;
        } else {
            unset($validated['receipt']);
        }

        $expense->update($validated);

        return redirect()->route('expenses.index')->with('success', 'Expense updated successfully');
    }

    /**
     * Remove the specified expense from storage.
     */
    public function delete($id)
    {
        $expense = StaffWallet::findOrFail($id);
        $expense->guardChange();
        $expense->delete();

        return redirect()->route('expenses.index')->with('success', 'Expense deleted successfully');
    }

    /**
     * Update expense status (approve/reject/pay).
     */
    public function updateStatus(Request $request, $id)
    {
        $validated = $request->validate([
            'status' => 'required|string|in:pending,admin_approved,admin_rejected,paid',
        ]);

        $expense = StaffWallet::findOrFail($id);
        $expense->guardChange($validated['status']);
        $expense->update(['status' => $validated['status']]);

        if ($request->expectsJson()) {
            return response()->json(['success' => true, 'message' => 'Expense status updated successfully']);
        }

        return redirect()->route('expenses.index')->with('success', 'Expense status updated successfully');
    }
}
