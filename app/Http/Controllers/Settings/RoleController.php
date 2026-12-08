<?php

namespace App\Http\Controllers\Settings;

use App\Services\AuditTrail;
use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

use App\Models\Role;

class RoleController extends Controller
{

    /**
     * Display a listing of the resource.
     *
     * @return \Illuminate\Http\Response
     */
    public function __construct()
    {
        $this->middleware('checkPermission:admin/role', ['only' => ['index']]);
        $this->middleware('checkPermission:admin/role/create', ['only' => ['create','store']]);
        $this->middleware('checkPermission:admin/role/edit', ['only' => ['show','edit','update']]);
        $this->middleware('checkPermission:admin/role/delete', ['only' => ['destroy']]);
    }

    public function index()
    {
        $roles = Role::orderby('updated_at', 'desc')->paginate(10);

        return view('admin.settings.role.index', compact('roles'));
    }

    /**
     * Show the form for creating a new resource.
     *
     * @return \Illuminate\Http\Response
     */
    public function create()
    {
        return view('admin.settings.role.create');
    }

    /**
     * Store a newly created resource in storage.
     *
     * @param  \Illuminate\Http\Request  $request
     * @return \Illuminate\Http\Response
     */
    public function store(Request $request)
    {
        $has_branches = $request->has('has_branches') ? 1 : 0;
        $can_approve_payment = $request->has('can_approve_payment') ? 1 : 0;
        $has_production_branch = $request->has('has_production_branch') ? 1 : 0;

        if(Role::where('name',$request->role)->exists()){
            app(AuditTrail::class)->record(
                'role_creation_rejected',
                'rejected duplicate role creation for ' . $request->role,
                [
                    'new_values' => json_encode([
                        'role_name' => $request->role,
                        'reason' => 'duplicate_name',
                    ], JSON_INVALID_UTF8_SUBSTITUTE),
                ]
            );

            return back()->with('duplicate', __('standard.account_management.roles.duplicate_role'));
        } else {
            $role = Role::create([
                'name' 		  => $request->role,
                'description' => $request->description,
                'created_by'  => Auth::user()->id,
                'has_branches' => $has_branches,
                'can_approve_payment' => $can_approve_payment,
                'has_production_branch' => $has_production_branch
            ]);
            $this->recordRoleAction(
                'admin_role_created',
                'created role ' . $role->name,
                $role,
                null,
                $this->roleSnapshot($role)
            );

            return redirect()->route('role.index')->with('success', __('standard.account_management.roles.create_success'));
        }
    }

    /**
     * Display the specified resource.
     *
     * @param  int  $id
     * @return \Illuminate\Http\Response
     */
    public function show($id)
    {
        //
    }

    /**
     * Show the form for editing the specified resource.
     *
     * @param  int  $id
     * @return \Illuminate\Http\Response
     */
    public function edit($id)
    {
        $role = Role::where('id',$id)->first();

        return view('admin.settings.role.edit',compact('role'));
    }

    /**
     * Update the specified resource in storage.
     *
     * @param  \Illuminate\Http\Request  $request
     * @param  int  $id
     * @return \Illuminate\Http\Response
     */
    public function update(Request $request, $id)
    {
        $has_branches = $request->has('has_branches') ? 1 : 0;
        $can_approve_payment = $request->has('can_approve_payment') ? 1 : 0;
        $has_production_branch = $request->has('has_production_branch') ? 1 : 0;

        $role = Role::findOrFail($id);
        $oldValues = $this->roleSnapshot($role);
        $role->update([
            'name'        => $request->role,
            'description' => $request->description,
            'created_by'  => Auth::user()->id,
            'has_branches' => $has_branches,
            'can_approve_payment' => $can_approve_payment,
            'has_production_branch' => $has_production_branch

        ]);

        $this->recordRoleAction(
            'admin_role_updated',
            'updated role ' . $role->name,
            $role,
            $oldValues,
            $this->roleSnapshot($role->refresh())
        );

        return redirect()->route('role.index')->with('success', __('standard.account_management.roles.update_success'));
    }

    /**
     * Remove the specified resource from storage.
     *
     * @param  int  $id
     * @return \Illuminate\Http\Response
     */
    public function destroy(Request $request)
    {
        $role = Role::findOrFail($request->role_id);
        $oldValues = $this->roleSnapshot($role);

        if ((int) $role->id === 1) {
            app(AuditTrail::class)->record(
                'role_deletion_rejected',
                'rejected deletion of the protected administrator role',
                [
                    'subject_type' => Role::class,
                    'subject_id' => (string) $role->id,
                    'reference' => (string) $role->id,
                    'old_values' => json_encode($oldValues, JSON_INVALID_UTF8_SUBSTITUTE),
                    'new_values' => json_encode(['result' => 'protected_role'], JSON_INVALID_UTF8_SUBSTITUTE),
                ]
            );
        } else {
            $role->delete();
            $this->recordRoleAction(
                'admin_role_deleted',
                'deleted role ' . $role->name,
                $role,
                $oldValues,
                null
            );
        }

        return back()->with('success',  __('standard.account_management.roles.delete_success'));
    }

    private function roleSnapshot(Role $role): array
    {
        return [
            'name' => $role->name,
            'description' => $role->description,
            'has_branches' => (bool) $role->has_branches,
            'can_approve_payment' => (bool) $role->can_approve_payment,
            'has_production_branch' => (bool) $role->has_production_branch,
        ];
    }

    private function recordRoleAction(
        string $type,
        string $description,
        Role $role,
        $oldValues,
        $newValues
    ): void {
        app(AuditTrail::class)->record($type, $description, [
            'subject_type' => Role::class,
            'subject_id' => (string) $role->id,
            'reference' => $role->name,
            'old_values' => $oldValues === null
                ? null
                : json_encode($oldValues, JSON_INVALID_UTF8_SUBSTITUTE),
            'new_values' => $newValues === null
                ? null
                : json_encode($newValues, JSON_INVALID_UTF8_SUBSTITUTE),
        ]);
    }
}
