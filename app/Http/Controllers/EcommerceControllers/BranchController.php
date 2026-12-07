<?php

namespace App\Http\Controllers\EcommerceControllers;

use App\Services\AuditTrail;

use App\Models\Permission;
use Illuminate\Http\Request;
use App\Http\Controllers\Controller;
use App\EcommerceModel\Branch;
use App\Helpers\ListingHelper;
use App\Models\BranchNumbers;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

class BranchController extends Controller
{
    private $searchFields = ['name','code', 'address', 'contact_person'];

    public function __construct()
    {
        Permission::module_init($this, 'branch');
    }


    public function index()
    {
        $listing = new ListingHelper();
        $branches = $listing->simple_search(Branch::class, $this->searchFields);
        $filter = $listing->get_filter($this->searchFields);
        $searchType = 'simple_search';

        return view('admin.branches.index',  compact('branches', 'filter','searchType'));

    }

    public function create()
    {
        return view('admin.branches.create');
    }

    public function store(Request $request)
    {
        $status = $request->has('status') ? 1 : 0;

        $branch = Branch::create([
            'name' => $request->name,
            'code' => $request->code,
            'address' => $request->address,
            'contact_nos' => $request->contact_nos,
            'contact_person' => $request->contact_person ?? ' ',
            'email_address' => $request->email_address,
            'hotline' => $request->hotline,
            'branch_type' => $request->branch_type,
            'pickup_branch' => (isset($request->pickup_branch) ? 1 : 0),
            'delivery_branch' => (isset($request->delivery_branch) ? 1 : 0),
            'token' => $request->token,
            'user_id' => Auth::id(),
            'commissary' => $request->commissary,
            'direction_link' => $request->direction_link ?? '',
            'google_map_link' => $request->google_map_link ?? '',
            'is_head_office' => $request->has('is_head_office') ? 1 : 0,
            'jo_select_branch' => $request->has('jo_select_branch') ? 1 : 0,
            'status' => $status,
        ]);

        if ($request->has('branches')) {
            foreach ($request->branches as $b) {
                if (!empty($b['type']) && !empty($b['number'])) {
                    BranchNumbers::create([
                        'branch_id' => $branch->id,
                        'type' => $b['type'],
                        'number' => $b['number'],
                        'name' => $b['name'] ?? '',
                    ]);
                }
            }
        }

        return redirect()->route('branch.index')->with('success','Successfully saved new branch!');
    }

    public function show($id)
    {
        //
    }


    public function edit($id)
    {
        $branches = Branch::with('numbers')->findOrFail($id);
        return view('admin.branches.edit',compact('branches'));
    }


    public function update(Request $request, $id)
    {
        $branch = Branch::with('numbers')->findOrFail($id);

        $status = $request->has('status') ? 1 : 0;

        DB::transaction(function () use ($branch, $request, $status) {
            $branch->update([
                'name' => $request->name,
                'code' => $request->code,
                'address' => $request->address,
                'contact_nos' => $request->contact_nos,
                'contact_person' => $request->contact_person ?? ' ',
                'email_address' => $request->email_address,
                'hotline' => $request->hotline,
                'branch_type' => $request->branch_type,
                'pickup_branch' => (isset($request->pickup_branch) ? 1 : 0),
                'delivery_branch' => (isset($request->delivery_branch) ? 1 : 0),
                'token' => $request->token,
                'user_id' => Auth::id(),
                'commissary' => $request->commissary,
                'direction_link' => $request->direction_link ?? '',
                'google_map_link' => $request->google_map_link ?? '',
                'is_head_office' => $request->has('is_head_office') ? 1 : 0,
                'jo_select_branch' => $request->has('jo_select_branch') ? 1 : 0,
                'status' => $status,
            ]);

            $incoming = collect($request->input('branches', []))
                ->filter(fn ($b) => !empty($b['type']) && !empty($b['number']))
                ->map(function ($b) use ($branch) {
                    return [
                        'branch_id'  => $branch->id,
                        'type'       => $b['type'],
                        'number'     => trim($b['number']),
                        'name'       => $b['name'] ?? '',
                    ];
                })

                ->unique(fn ($b) => $b['type'].'|'.$b['number'].'|'.$b['name'])
                ->values();

            $previousNumbers = $branch->numbers->map(function ($number) {
                return [
                    'type' => $number->type,
                    'number' => $number->number,
                    'name' => $number->name,
                ];
            })->values()->all();
            $newNumbers = $incoming->map(function ($number) {
                return [
                    'type' => $number['type'],
                    'number' => $number['number'],
                    'name' => $number['name'],
                ];
            })->values()->all();

            $branch->numbers()->delete();

            if ($incoming->isNotEmpty()) {
                $branch->numbers()->insert($incoming->all());
            }

            if ($previousNumbers !== $newNumbers) {
                app(AuditTrail::class)->record(
                    'branch_numbers_updated',
                    'updated contact numbers for branch ' . $branch->name,
                    [
                        'subject_type' => Branch::class,
                        'subject_id' => (string) $branch->id,
                        'reference' => (string) $branch->id,
                        'old_values' => json_encode($previousNumbers, JSON_INVALID_UTF8_SUBSTITUTE),
                        'new_values' => json_encode($newNumbers, JSON_INVALID_UTF8_SUBSTITUTE),
                    ]
                );
            }
        });

        return redirect()->route('branch.index')->with('success','Successfully updated branch!');
    }

    public function destroy(Request $request)
    {
        //
    }

    public function single_delete(Request $request)
    {
        $branch = Branch::findOrFail($request->pages);
        $branch->update([ 'user_id' => Auth::id() ]);
        $branch->delete();


        return back()->with('success','Successfully deleted branch!');
    }

    public function multiple_delete(Request $request)
    {
        $branches = explode("|",$request->pages);

        foreach($branches as $branch){
            app(AuditTrail::class)->updateWhere(Branch::whereId($branch), ['user_id' => Auth::id() ]);
            app(AuditTrail::class)->deleteWhere(Branch::whereId($branch));
        }

        return back()->with('success','Successfully deleted branch!');
    }

    public function restore($id)
    {
        Branch::withTrashed()->find($id)->update(['user_id' => Auth::id() ]);
        app(AuditTrail::class)->restoreWhere(Branch::whereId($id));

        return back()->with('success','Successfully restored branch!');
    }
}
