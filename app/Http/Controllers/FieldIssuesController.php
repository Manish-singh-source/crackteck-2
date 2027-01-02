<?php

namespace App\Http\Controllers;

use App\Models\FieldIssue;
use App\Models\Staff;
use Illuminate\Http\Request;

class FieldIssuesController extends Controller
{
    //
    public function index()
    {
        $fieldIssues = FieldIssue::with(['staff', 'serviceRequest.customer'])->get();
        return view('/crm/field-issues/index', compact('fieldIssues'));
    }

    public function view($id)
    {
        $issue = FieldIssue::with(['staff', 'serviceRequest.customer', 'serviceRequestProduct'])->findOrFail($id);
        $engineer = $issue->staff;
        $customer = $issue->serviceRequest?->customer ?? null; 
        $customerAddress = $issue->serviceRequest?->customer?->primaryAddress ?? null;
        $productData = $issue->serviceRequestProduct ?? null;
        $remoteEngineers = Staff::where('staff_role', 'engineer')->where('id', '!=', $issue->field_executive_id)->get();

        return view('/crm/field-issues/view', compact('issue', 'engineer', 'customer', 'customerAddress', 'productData', 'remoteEngineers', 'id'));
    }

    /** Replying and changing the status happen on the issue page itself. */
    public function edit($id)
    {
        return redirect()->to(route('field-issues.view', $id).'#respond');
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'job_id' => 'required',
            'engineer_id' => 'required',
            'customer_name' => 'required',
            'location' => 'required',
            'issue_type' => 'required',
            'priority' => 'required',
            'status' => 'required',
        ]);
        \App\Models\FieldIssue::create($data);

        return redirect()->route('field-issues.index')->with('success', 'Field issue created successfully.');
    }

    public function update(Request $request, $id)
    {
        $data = $request->validate([
            'status' => 'required|in:pending,in_progress,resolved,closed',
            'priority' => 'required|in:low,medium,high,critical',
            'assigned_remote_engineer_id' => 'nullable|exists:staff,id',
            'resolution_notes' => 'nullable|required_if:status,resolved|string|max:2000',
        ], ['resolution_notes.required_if' => 'Describe the solution before marking the issue resolved.']);

        $issue = FieldIssue::findOrFail($id);
        $done = in_array($data['status'], ['resolved', 'closed'], true);
        $issue->update($data + ['resolved_at' => $done ? ($issue->resolved_at ?? now()) : null]);

        return redirect()->route('field-issues.view', $issue->id)->with('success', 'Reply saved.');
    }

    public function destroy($id)
    {
        $issue = \App\Models\FieldIssue::findOrFail($id);
        $issue->delete();

        return redirect()->route('field-issues.index')->with('success', 'Field issue deleted successfully.');
    }

    public function fieldIssueSolution(Request $request) {
        $data = $request->validate([
            'field_issue_id' => 'required',
            'field_engineer' => 'required',
            'remote_tool' => 'required',
            'issueDescription' => 'nullable|string',
            'remarks' => 'nullable|string',
        ]);

        $issue = FieldIssue::find($request->field_issue_id);
        $issue->resolution_notes = $data['issueDescription'];
        $issue->attachments = $data['remarks'];
        $issue->status = 'resolved';
        $issue->save();

        return redirect()->route('field-issues.index')->with('success', 'Field issue updated successfully.');
    }
}
