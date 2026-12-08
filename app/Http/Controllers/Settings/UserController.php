<?php

namespace App\Http\Controllers\Settings;

use App\Services\AuditTrail;

use App\Helpers\ListingHelper;
use App\Http\Requests\UserRequest;
use App\Mail\AddNewUserMail;
use App\Models\Permission;
use App\Http\Controllers\Controller;
use App\Helpers\Webfocus\Setting;
use Illuminate\Http\Request;
use App\Http\Requests;
use Illuminate\Support\Facades\Auth;

use App\EcommerceModel\ProductionBranch;
use App\EcommerceModel\Branch;
use App\Mail\UpdatePasswordMail;
use App\Models\UserBranch;
use App\Models\Role;
use App\Models\User;
use App\Models\AuditEvent;
use Illuminate\Foundation\Auth\SendsPasswordResetEmails;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class UserController extends Controller
{
    use SendsPasswordResetEmails;

    private $searchFields = ['name', 'email'];

    public function __construct()
    {
        Permission::module_init($this, 'user');
    }

    public function index($param = null)
    {
        $customConditions = [
            [
                'field' => 'is_active',
                'operator' => '=',
                'value' => 1,
                'apply_to_deleted_data' => false
            ],
            [
                'field' => 'user_type',
                'operator' => '=',
                'value' => 'cms',
                'apply_to_deleted_data' => false
            ]
        ];

        $listing = new ListingHelper('desc', 10, 'updated_at', $customConditions);

        $users = $listing->simple_search(User::class, $this->searchFields);

        // Simple search init data
        $filter = $listing->get_filter($this->searchFields);

        $searchType = 'simple_search';

        return view('admin.users.index',compact('users','filter', 'searchType'));
    }

    public function create()
    {
        $branches = Branch::where('status', 1)->orderBy('name','asc')->get();
        $roles = Role::orderBy('name','asc')->get();
        $production_branches = ProductionBranch::orderBy('name','asc')->get();

        return view('admin.users.create',compact('roles','branches', 'production_branches'));
    }

    public function store(UserRequest $request)
    {
        $validated = $request->validate([
            'fname' => ['required','string','regex:/^[\p{L}\s\-]+$/u'],
            'lname' => ['required','string','regex:/^[\p{L}\s\-]+$/u'],
            'email' => 'required|email|max:191|unique:users,email',
            'role' => 'required|exists:role,id',
        ]);

        $request->merge([
            'payment_types'        => is_array($request->payment_types) ? $request->payment_types : [],
            'production_branch_id' => is_array($request->production_branch_id) ? $request->production_branch_id : [],
            'branches'             => is_array($request->branches) ? $request->branches : [],
        ]);

        $request->merge([
            'payment_types'        => array_filter($request->payment_types),
            'production_branch_id' => array_filter($request->production_branch_id),
            'branches'             => array_filter($request->branches),
        ]);

        $data = $request->all();

        $role = Role::where('id',$request->role)->first();

        if ($role->has_production_branch == 1) {
            $request->validate([
                'production_branch_id'   => 'required|array|min:1',
                'production_branch_id.*' => 'required|exists:production_branches,id',
            ]);
        } 

        if ($role->has_branches == 1) {
            $request->validate([
                'branches'   => 'required|array|min:1',
                'branches.*' => 'integer|exists:branches,id',
            ]);
        }

        $paytypes='';
        if(isset($request->payment_types) && $role->can_approve_payment == 1){
            $paytypes= implode(",",$request->payment_types ?? []);
        }

        $productionBranches = [];
        if(isset($request->production_branch_id)){
            $productionBranches = implode(",",$request->production_branch_id ?? []);
        }
    
        $user = User::create([
            'firstname'      => $request->fname,
            'lastname'       => $request->lname,
            'name'           => $request->fname.' '.$request->lname,
            'password'       => Hash::make('password'),
            'email'          => $request->email,
            'valid_email'       => $request->email,
            'role_id'        => $request->role,
            'user_type'      => 'cms',
            'is_active'      => 1,
            'user_id'        => Auth::id(),
            'allowed_payments'  => $paytypes,
            'remember_token' => Str::random(10),

            'address_street' => '',
            'address_municipality' => '',
            'address_city' => '',
            'address_region' => '',

            'production_branch_id' => $productionBranches,
        ]);

        if($user){
            if($role->has_branches == 1){
                $branches = $data['branches'] ?? [];

                foreach ($branches as $id) {
                    UserBranch::create([
                        'user_id' => $user->id,
                        'branch_id' => $id
                    ]);
                }
            }
        }

        app(AuditTrail::class)->record(
            'admin_user_created',
            'created an admin user account',
            [
                'subject_type' => User::class,
                'subject_id' => (string) $user->id,
                'reference' => (string) $user->id,
                'new_values' => json_encode([
                    'role_id' => $user->role_id,
                    'production_branch_ids' => $request->production_branch_id ?? [],
                    'branch_ids' => $request->branches ?? [],
                ], JSON_INVALID_UTF8_SUBSTITUTE),
            ]
        );

        try {
            $user->send_reset_temporary_password_email();
        } catch (\Exception $e) {
            app(AuditTrail::class)->record(
                'user_activation_email_failed',
                'failed to submit the new user activation email',
                [
                    'subject_type' => User::class,
                    'subject_id' => (string) $user->id,
                    'reference' => (string) $user->id,
                    'new_values' => json_encode([
                        'error_type' => class_basename($e),
                    ], JSON_INVALID_UTF8_SUBSTITUTE),
                ]
            );

            return redirect()->route('users.index')->with('error', 'Failed to send email. Please contact the administrator.');
        }

        return redirect()->route('users.index')->with('success', 'Pending for activation. Please remind the user to check the email and activate the account.');
    }

    public function edit($id)
    {
        $branches = Branch::where('status', 1)->orderBy('name','asc')->get();
        $userbranch=UserBranch::where('user_id',$id)->get();
        $roles    = Role::orderBy('name','asc')->get();
        $user     = User::where('id',$id)->first();
        $production_branches = ProductionBranch::orderBy('name','asc')->get();

        return view('admin.users.edit',compact('user','roles','branches','userbranch', 'production_branches'));
    }

    public function update(Request $request, User $user)
    {
        $validated = $request->validate([
            'fname' => ['required','string','regex:/^[\p{L}\s\-]+$/u'],
            'lname' => ['required','string','regex:/^[\p{L}\s\-]+$/u'],
            'email' => 'required|email|max:191|unique:users,email,'.$user->id,

            'email' => [
                'required',
                'email:rfc,dns',
                'max:191',
                Rule::unique('users', 'email')
                    ->where(fn ($q) => $q->where('registration_type', 'registered'))
                    ->ignore($user->id)
            ],
            'role' => 'required|exists:role,id',
        ]);

        $request->merge([
            'payment_types'        => is_array($request->payment_types) ? $request->payment_types : [],
            'production_branch_id' => is_array($request->production_branch_id) ? $request->production_branch_id : [],
            'branches'             => is_array($request->branches) ? $request->branches : [],
        ]);

        $request->merge([
            'payment_types'        => array_filter($request->payment_types),
            'production_branch_id' => array_filter($request->production_branch_id),
            'branches'             => array_filter($request->branches),
        ]);

        $role = Role::where('id',$request->role)->first();

        if ($role->has_production_branch == 1) {
            $request->validate([
                'production_branch_id'   => 'required|array|min:1',
                'production_branch_id.*' => 'required|exists:production_branches,id',
            ]);
        }

        if ($role->has_branches == 1) {
            $request->validate([
                'branches'   => 'required|array|min:1',
                'branches.*' => 'integer|exists:branches,id',
            ]);
        }

        $paytypes='';
        if(isset($request->payment_types)){
            $paytypes= implode(",",$request->payment_types ?? []);
        }

        $productionBranches = [];
        if(isset($request->production_branch_id)){
            $productionBranches = implode(",",$request->production_branch_id ?? []);
        }

        $productionBranches = [];
        if(isset($request->production_branch_id)){
            $productionBranches = implode(",",$request->production_branch_id);
        }

        $oldValues = [
            'role_id' => $user->role_id,
            'allowed_payments' => $user->allowed_payments,
            'production_branch_ids' => $this->integerListFromCsv($user->production_branch_id),
            'branch_ids' => UserBranch::where('user_id', $user->id)
                ->orderBy('branch_id')
                ->pluck('branch_id')
                ->all(),
        ];

        $user->update([
            'firstname'=> $request->fname,
            'lastname' => $request->lname,
            'name'     => $request->fname.' '.$request->lname,
            'email'    => $request->email,
            'valid_email'    => $request->email,
            'role_id'  => $request->role,
            'allowed_payments'  => $paytypes,
            'user_id'  => Auth::id(),
            'user_type'      => 'cms',
            'production_branch_id' => $productionBranches,
        ]);
        app(AuditTrail::class)->deleteWhere(UserBranch::where('user_id', $user->id));
        if($user){
            if($role->has_branches == 1){
                $data = $request->all();
                $branches = $data['branches'] ?? [];

                foreach ($branches as $id) {
                    UserBranch::create([
                        'user_id' => $user->id,
                        'branch_id' => $id
                    ]);
                }
            } 
        }

        app(AuditTrail::class)->record(
            'admin_user_access_updated',
            'updated role and access assignments for admin user #' . $user->id,
            [
                'subject_type' => User::class,
                'subject_id' => (string) $user->id,
                'reference' => (string) $user->id,
                'old_values' => json_encode($oldValues, JSON_INVALID_UTF8_SUBSTITUTE),
                'new_values' => json_encode([
                    'role_id' => $user->role_id,
                    'allowed_payments' => $user->allowed_payments,
                    'production_branch_ids' => $this->integerListFromCsv($user->production_branch_id),
                    'branch_ids' => UserBranch::where('user_id', $user->id)
                        ->orderBy('branch_id')
                        ->pluck('branch_id')
                        ->all(),
                ], JSON_INVALID_UTF8_SUBSTITUTE),
            ]
        );

        return back()->with('success', __('standard.users.update_success'));

        return redirect()->route('users.index')->with('success', __('standard.users.update_success'));
    }

    public function deactivate(Request $request)
    {
        $user = User::findOrFail($request->user_id);
        $this->setUserActiveStatus($user, 0);

        return back()->with('success', __('standard.users.status_success', ['status' => 'deactivated']));
    }

    public function activate(Request $request)
    {
        $user = User::findOrFail($request->user_id);
        $this->setUserActiveStatus($user, 1);

        return back()->with('success', __('standard.users.status_success', ['status' => 'activated']));
    }


    public function show($id, $param = null)
    {
        return $this->apply_filter(['id' => $id]);
    }

    public function destroy(User $user)
    {
        abort_unless(
            Auth::user()->is_an_admin()
                || Auth::user()->has_access_to_route('users.destroy'),
            403
        );

        if ($user->user_type !== 'cms') {
            $this->recordUserDeletionRejection($user, 'target_is_not_an_admin_user');

            abort(404);
        }

        if ((int) $user->id === (int) Auth::id()) {
            $this->recordUserDeletionRejection($user, 'cannot_delete_current_user');

            return back()->with('error', 'You cannot delete your own account.');
        }

        if ((int) $user->role_id === 1
            && User::where('user_type', 'cms')->where('role_id', 1)->count() <= 1) {
            $this->recordUserDeletionRejection($user, 'cannot_delete_last_administrator');

            return back()->with('error', 'The last administrator account cannot be deleted.');
        }

        $oldValues = [
            'deleted_at' => $user->deleted_at,
            'is_active' => $user->is_active,
            'role_id' => $user->role_id,
            'user_type' => $user->user_type,
        ];

        if ($user->delete()) {
            app(AuditTrail::class)->record(
                'admin_user_deleted',
                'deleted admin user #' . $user->id,
                [
                    'subject_type' => User::class,
                    'subject_id' => (string) $user->id,
                    'reference' => (string) $user->id,
                    'old_values' => json_encode($oldValues, JSON_INVALID_UTF8_SUBSTITUTE),
                    'new_values' => json_encode([
                        'deleted_at' => $user->deleted_at,
                    ], JSON_INVALID_UTF8_SUBSTITUTE),
                ]
            );
        }

        return redirect()->route('users.index')->with('success', 'Admin user was deleted.');
    }

    private function recordUserDeletionRejection(User $user, string $reason): void
    {
        app(AuditTrail::class)->record(
            'admin_user_deletion_rejected',
            'rejected deletion of admin user #' . $user->id,
            [
                'subject_type' => User::class,
                'subject_id' => (string) $user->id,
                'reference' => (string) $user->id,
                'new_values' => json_encode([
                    'result' => 'rejected',
                    'reason' => $reason,
                ], JSON_INVALID_UTF8_SUBSTITUTE),
            ]
        );
    }

    public function filter(Request $request)
    {
        $params = $request->all();

        return $this->apply_filter($params);
    }

    public function apply_filter($param = null)
    {
        abort_unless(auth()->user()->has_access_to_audit_logs_module(), 403);

        $user = User::findOrFail($param['id']);
        $order = ($param['order'] ?? '') === 'asc' ? 'asc' : 'desc';
        $pageLimit = min(100, max(10, (int) ($param['pageLimit'] ?? 10)));
        $logs = AuditEvent::where(function ($query) use ($user) {
            $query->where('actor_id', $user->id)
                ->orWhere('session_owner_id', $user->id);
        })->orderBy('occurred_at', $order)->paginate($pageLimit);

        return view('admin.users.profile',compact('user','logs','param'));
    }

    public function bulkDeactivate(Request $request)
    {
        $ids = explode('|', $request->users);
        $ids = array_filter($ids);

        User::whereIn('id', $ids)->get()
            ->each(function (User $user) use ($request) {
                $this->setUserActiveStatus($user, intval($request->status));
            });

        $status = $request->status == 1 ? 'activated' : 'deactivated';

        return back()->with('success', __('standard.users.status_success', ['status' => $status]));
    }    

    private function integerListFromCsv($value): array
    {
        $values = array_filter(explode(',', (string) $value));

        return array_map('intval', $values);
    }

    private function setUserActiveStatus(User $user, int $status): void
    {
        $oldStatus = (int) $user->is_active;
        $user->update([
            'is_active' => $status,
            'user_id' => Auth::id(),
        ]);

        if ($oldStatus === $status) {
            return;
        }

        $action = $status === 1 ? 'activated' : 'deactivated';
        app(AuditTrail::class)->record(
            'admin_user_' . $action,
            $action . ' admin user #' . $user->id,
            [
                'subject_type' => User::class,
                'subject_id' => (string) $user->id,
                'reference' => (string) $user->id,
                'old_values' => json_encode(['is_active' => $oldStatus]),
                'new_values' => json_encode(['is_active' => $status]),
            ]
        );
    }

}
