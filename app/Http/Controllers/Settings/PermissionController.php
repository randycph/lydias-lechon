<?php

namespace App\Http\Controllers\Settings;

use App\Services\AuditTrail;

use App\Helpers\PanelHelper;
use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Auth;

use App\Models\Permission;

class PermissionController extends Controller
{
    /**
     * Display a listing of the resource.
     *
     * @return \Illuminate\Http\Response
     */

    public function __construct()
    {
        $this->middleware('checkPermission:admin/permission', ['only' => ['index']]);
        $this->middleware('checkPermission:admin/permission/create', ['only' => ['create','store']]);
        $this->middleware('checkPermission:admin/permission/edit', ['only' => ['show','edit','update']]);
        $this->middleware('checkPermission:admin/permission/delete', ['only' => ['destroy']]);
    }

    public function search(Request $request){

        $params = $request->all();

        return $this->index($params);

    }

    public function index($param = null)
    {
        $permissions = Permission::whereNotNull('id')->orderByDesc('updated_at');

        $pageLimit = 10;
        /*## Search Function##*/
        if(isset($param)){

            $order = 'desc';
            $sort = 'updated_at';

            if(isset($param['order'])){
                $order = $param['order'];
            }
            if(isset($param['sort'])){
                $sort = $param['sort'];
            }

            $permissions->orderBy($sort,$order);

            if(isset($param['showDeleted'])){
                $permissions->withTrashed();
            }

            if(isset($param['search'])){
                $permissions->where('module', 'like', '%'.$param['search'].'%');
            }

            if(isset($param['pageLimit'])){
                $pageLimit = $param['pageLimit'];
            }

        }
        else{
            $param = [];
            $permissions->orderBy('updated_at','desc');
        }
        /** End Search ***/

        $permissions = $permissions->paginate($pageLimit);

        return view('admin.settings.permission.index', compact('permissions','param'));
    }
    /**
     * Show the form for creating a new resource.
     *
     * @return \Illuminate\Http\Response
     */
    public function create()
    {
        $panelRoutes = PanelHelper::get_routes();
        $modules = Permission::modules();

        return view('admin.settings.permission.create', compact('panelRoutes', 'modules'));
    }

    /**
     * Store a newly created resource in storage.
     *
     * @param  \Illuminate\Http\Request  $request
     * @return \Illuminate\Http\Response
     */
    public function store(Request $request)
    {
        $newData = $request->validate([
            'name' => 'required',
            'module' => 'required',
            'routes' => 'required|array',
            'methods' => 'required|array',
            'description' => 'required',
            'is_view_page' => ''
        ]);

        $newData['is_view_page'] = ($request->has('is_view_page')) ? 1 : 0;
        $newData['user_id'] = auth()->id();

        $permission = Permission::create($newData);
        $this->recordPermissionAction(
            'permission_created',
            'created permission ' . $permission->name,
            $permission,
            null,
            $this->permissionSnapshot($permission)
        );

        return redirect()->route('permission.index')->with('success', __('standard.account_management.permissions.create_success'));

//        if(Permission::where('name',$request->permission)->orWhere('description',$request->description)->exists()){
//            return back()->with('duplicate', __('standard.account_management.permissions.duplicate_permission'));
//        } else {
//            $data = Permission::create([
//                'name'        => $request->permission,
//                'module'        => $request->module,
//                'description' => $request->description,
//                'user_id'     => Auth::id(),
//                'is_view_page' => ($request->is_view_page == 'on') ? 1 : 0
//            ]);
//            return redirect()->route('permission.index')->with('success', __('standard.account_management.permissions.create_success'));
//        }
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
     * @param Permission $permission
     * @return \Illuminate\Http\Response
     */
    public function edit(Permission $permission)
    {
        $panelRoutes = PanelHelper::get_routes();
        $modules = Permission::modules();

        return view('admin.settings.permission.edit', compact('permission', 'panelRoutes', 'modules'));
    }

    /**
     * Update the specified resource in storage.
     *
     * @param \Illuminate\Http\Request $request
     * @param Permission $permission
     * @return \Illuminate\Http\Response
     */
    public function update(Request $request, Permission $permission)
    {
        $oldValues = $this->permissionSnapshot($permission);
        $updateData = $request->validate([
            'name' => 'required',
            'module' => 'required',
            'routes' => 'required|array',
            'methods' => 'required|array',
            'description' => 'required',
            'is_view_page' => ''
        ]);

        $updateData['is_view_page'] = ($request->has('is_view_page')) ? 1 : 0;
        $updateData['user_id'] = auth()->id();

        $permission->update($updateData);

        $this->recordPermissionAction(
            'permission_updated',
            'updated permission ' . $permission->name,
            $permission,
            $oldValues,
            $this->permissionSnapshot($permission->refresh())
        );

        return redirect()->route('permission.index')->with('success', __('standard.account_management.permissions.update_success'));
    }

    /**
     * Remove the specified resource from storage.
     *
     * @param  int  $id
     * @return \Illuminate\Http\Response
     */
    // public function destroy($id)
    // {
    //     //
    // }

    public function destroy(Request $request){

        $permission = Permission::findOrFail($request->permission_id);
        $oldValues = $this->permissionSnapshot($permission);
        $permission->update([ 'user_id' => Auth::id() ]);
        $permission->delete();

        $this->recordPermissionAction(
            'permission_deleted',
            'deleted permission ' . $permission->name,
            $permission,
            $oldValues,
            null
        );

        return back()->with('success', __('standard.account_management.permissions.delete_success'));
    }

    public function restore($id){
        $permission = Permission::withTrashed()->findOrFail($id);
        $oldValues = [
            'deleted_at' => $permission->deleted_at,
        ];
        Permission::withTrashed()->find($id)->update(['user_id' => Auth::id() ]);
        app(AuditTrail::class)->restoreWhere(Permission::whereId($id));

        $permission->refresh();
        $this->recordPermissionAction(
            'permission_restored',
            'restored permission ' . $permission->name,
            $permission,
            $oldValues,
            ['deleted_at' => $permission->deleted_at]
        );

        return back()->with('success', __('standard.account_management.permissions.restore_success'));
    }

    private function permissionSnapshot(Permission $permission): array
    {
        return [
            'name' => $permission->name,
            'module' => $permission->module,
            'description' => $permission->description,
            'routes' => $permission->routes,
            'methods' => $permission->methods,
            'is_view_page' => (bool) $permission->is_view_page,
        ];
    }

    private function recordPermissionAction(
        string $type,
        string $description,
        Permission $permission,
        $oldValues,
        $newValues
    ): void {
        app(AuditTrail::class)->record($type, $description, [
            'subject_type' => Permission::class,
            'subject_id' => (string) $permission->id,
            'reference' => $permission->name,
            'old_values' => $oldValues === null
                ? null
                : json_encode($oldValues, JSON_INVALID_UTF8_SUBSTITUTE),
            'new_values' => $newValues === null
                ? null
                : json_encode($newValues, JSON_INVALID_UTF8_SUBSTITUTE),
        ]);
    }
}
