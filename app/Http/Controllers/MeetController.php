<?php

namespace App\Http\Controllers;

use App\Models\Lead;
use App\Models\Meet;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Validator;

class MeetController extends Controller
{
    //
    public function index()
    {
        // $status = request()->get('status') ?? 'all';
        // $query = FollowUp::query();
        // if ($status != 'all') {
        //     $query->where('status', $status);
        // }
        // $followup = $query->with('leadDetails.customer', 'staffDetails')->get();
        // return view('/crm/follow-up/index', compact('followup'));

        $status = request()->get('status') ?? 'all';
        $query = Meet::query();
        if ($status != 'all') {
            $query->where('status', $status);
        }
        $meet = $query->with('leadDetails.customer')->get();

        return view('/crm/meets/index', compact('meet'));
    }

    public function create()
    {
        $leads = Lead::all();

        // dd($leads);
        return view('/crm/meets/create', compact('leads'));
    }

    public function store(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'lead_id' => 'required|exists:leads,id',
            'staff_id' => 'required|exists:staff,id',
            'meet_title' => 'required|string|min:3|max:255',
            'meeting_type' => 'required|in:onsite_demo,virtual_meeting,technical_visit,business_meeting,other',
            'date' => 'required|date',
            'time' => 'required|date_format:H:i,H:i:s',
            'location' => 'nullable|string|max:255',
            'status' => 'required|in:scheduled,confirmed,completed,cancelled,rescheduled',
            'attachment' => 'nullable|file|mimes:jpg,jpeg,png,webp,pdf,doc,docx,xls,xlsx,ppt,pptx,csv,txt|max:10240',
        ]);
        // dd($request->all());

        if ($validator->fails()) {
            return back()->withErrors($validator)->withInput();
        }
        // dd($request->all());

        $meet = new Meet;
        $meet->lead_id = $request->lead_id;
        $meet->staff_id = $request->staff_id;
        $meet->meet_title = $request->meet_title;
        $meet->meeting_type = $request->meeting_type;
        $meet->date = $request->date;
        $meet->start_time = $request->time;
        $meet->location = $request->location;

        if ($request->hasFile('attachment')) {
            $file = $request->file('attachment');
            $filename = time().'.'.$file->getClientOriginalExtension();

            // Ensure "small" directory exists
            $smallDir = public_path('uploads/crm/meets');
            if (! File::exists($smallDir)) {
                File::makeDirectory($smallDir, 0755, true);
            }

            $file->move(public_path('uploads/crm/meets'), $filename);
            $meet->attachment = $filename;
        }

        $meet->meet_agenda = $request->meetAgenda;
        $meet->follow_up_action = $request->followUp;
        $meet->status = $request->status;

        $meet->save();

        if (! $meet) {
            return back()->with('error', 'Something went wrong.');
        }

        return redirect()->route('meets.index')->with('success', 'Meets added successfully.');
    }

    public function view($id)
    {
        $meet = Meet::findOrFail($id);
        $leads = Lead::all();

        return view('/crm/meets/view', compact('meet'));
    }

    public function edit($id)
    {
        $meet = Meet::findOrFail($id);

        return view('/crm/meets/edit', compact('meet'));
    }

    public function update(Request $request, $id)
    {

        $validator = Validator::make($request->all(), [
            'lead_id' => 'required|exists:leads,id',
            'meeting_type' => 'required|in:onsite_demo,virtual_meeting,technical_visit,business_meeting,other',
            'date' => 'required|date',
            'start_time' => 'required|date_format:H:i,H:i:s',
            'end_time' => 'nullable|date_format:H:i,H:i:s|after:start_time',
            'location' => 'nullable|string|max:255',
            'status' => 'required|in:scheduled,confirmed,completed,cancelled,rescheduled',
            'attachment' => 'nullable|file|mimes:jpg,jpeg,png,webp,pdf,doc,docx,xls,xlsx,ppt,pptx,csv,txt|max:10240',
        ]);

        if ($validator->fails()) {
            return back()->withErrors($validator)->withInput();
        }
        // dd($request->all());

        $meet = Meet::findOrFail($id);
        $meet->lead_id = $request->lead_id;
        $meet->meeting_type = $request->meeting_type;
        $meet->date = $request->date;
        $meet->start_time = $request->start_time;
        $meet->end_time = $request->end_time;
        $meet->location = $request->location;

        // Only if updating profile
        if ($request->attachment != '') {
            if (File::exists(public_path('uploads/crm/meets/'.$request->attachment))) {
                File::delete(public_path('uploads/crm/meets/'.$request->attachment));
            }
        }

        if ($request->hasFile('attachment')) {
            $file = $request->file('attachment');
            $filename = time().'.'.$file->getClientOriginalExtension();

            // Ensure "small" directory exists
            $smallDir = public_path('uploads/crm/meets');
            if (! File::exists($smallDir)) {
                File::makeDirectory($smallDir, 0755, true);
            }

            $file->move(public_path('uploads/crm/meets'), $filename);
            $meet->attachment = $filename;
        }

        $meet->meet_agenda = $request->meet_agenda;
        $meet->follow_up_action = $request->follow_up_action;
        $meet->meeting_notes = $request->meeting_notes;
        $meet->attendees = $request->attendees;
        $meet->status = $request->status;

        $meet->save();

        return redirect()->route('meets.index')->with('success', 'Meets updated successfully.');
    }

    public function delete($id)
    {
        $meet = Meet::findOrFail($id);
        $meet->delete();

        return redirect()->route('meets.index')->with('success', 'Meets deleted successfully.');
    }

    public function fetchClient($id)
    {
        $lead = Lead::findOrFail($id);

        return response()->json([
            'client_name' => $lead->first_name,
        ]);
    }
}
