<?php

namespace App\Http\Controllers\Settings;

use App\Helpers\ListingHelper;
use App\Http\Requests\UserRequest;
use App\Mail\AddNewUserMail;
use App\Models\Permission;
use App\Http\Controllers\Controller;
use App\Helpers\Webfocus\Setting;
use Illuminate\Http\Request;
use App\Http\Requests;
use Illuminate\Support\Facades\Auth;

use App\Mail\UpdatePasswordMail;
use App\Models\Role;
use App\Models\User;
use App\Models\AuditEvent;
use Illuminate\Foundation\Auth\SendsPasswordResetEmails;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Support\Str;

class CustomerController extends Controller
{
    use SendsPasswordResetEmails;

    private $searchFields = ['name', 'email'];

    public function __construct()
    {
        Permission::module_init($this, 'customer');
//        $this->middleware('checkRole:cms|branch|staff|customer');
        // $this->middleware('checkPermission:admin/customers', ['only' => ['index']]);
        // $this->middleware('checkPermission:admin/customer/create', ['only' => ['create','store']]);
        // $this->middleware('checkPermission:admin/customer/edit', ['only' => ['edit','update']]);
        // $this->middleware('checkPermission:admin/user/delete', ['only' => ['destroy']]);
    }

    public function index($param = null)
    {
        $customConditions = [
            [
                'field' => 'user_type',
                'operator' => '=',
                'value' => 'customer',
                'apply_to_deleted_data' => true
            ],
            [
                'field' => 'is_active',
                'operator' => '=',
                'value' => 1,
                'apply_to_deleted_data' => false
            ]
        ];

        $listing = new ListingHelper('desc', 10, 'updated_at', $customConditions);

        $users = $listing->simple_search(User::class, $this->searchFields);

        // Simple search init data
        $filter = $listing->get_filter($this->searchFields);

        $searchType = 'simple_search';

        return view('admin.customers.index',compact('users','filter', 'searchType'));
    }

    public function create()
    {
        $roles = Role::get();
        return view('admin.customers.create',compact('roles'));
    }

    public function store(Request $request)
    {
        $request->validate([
            'email' => 'nullable|email|max:191|unique:users,email',
            'contact_mobile' => 'required|max:15',
            'fname' => 'required_if:is_org,0|max:191',
            'lname' => 'required_if:is_org,0|max:191',
            'organization' => 'required_if:is_org,1|max:191',
        ]);
        
        $email = $request->email ?? '';

        $fname = '';

        if($request->is_org =='1') {
            $fname = $request->organization;
            $lname = '' ;
        } else {
            $fname = $request->fname;
            $lname = $request->lname;
        }

        $user = User::create([
            'firstname'             => $fname,
            'lastname'              => $lname,
            'name'                  => $fname.' '.$lname,
            'password'              => Hash::make('password'),
            'email'                 => $email,
            'valid_email'           => $email,
            'role_id'               => 6,
            'is_active'             => 1,
            'user_id'               => NULL,
            'remember_token'        => Str::random(10),
            'is_org'                => $request->is_org,
            'user_type'             => 'customer',
            'birthday'              => $request->birthday,
            'address_street'        => $request->address_street ?? '',
            'address_municipality'  => $request->address_municipality ?? '',
            'address_city'          => $request->address_city ?? '',
            'address_region'        => $request->address_region ?? '',
            'contact_person'        => $request->contact_person,
            'organization'          => $request->organization,
            'contact_tel'           => $request->contact_tel,
            'contact_mobile'        => $request->contact_mobile,
            'contact_fax'           => $request->contact_fax,
            'registration_source'   => $request->registration_source,
            'agent_code'            => $request->agent_code
        ]);

        try {
            $user->send_reset_temporary_password_email();
        } catch (\Exception $e) {
            return redirect()->route('customers.index')->with('error', 'Failed to send email. Please contact the administrator.');
        }

        return redirect()->route('customers.index')->with('success', 'Pending for activation. Please remind the user to check the email and activate the account.');
    }

    public function edit($id)
    {
        $customer_type='';

        $roles = Role::get();
        $user = User::where('id',$id)->first();

        $collection= collect($user)->only([
           'id'
          ,'is_org'
        ]);

        if($collection['is_org']=='0')
        {
            $customer_type='Individual';
        }
        else
        {
            $customer_type='Organization';
        }

        return view('admin.customers.edit',compact('user','roles','collection','customer_type'));
    }

    public function update(Request $request, User $customer)
    {
        $request->validate([
            'email' => [
                'nullable',
                'email:rfc,dns',
                'max:191',
            ],
            'contact_mobile' => 'required|max:15',
            'fname' => 'required_if:is_org,0|max:191',
            'lname' => 'required_if:is_org,0|max:191',
            'organization' => 'required_if:is_org,1|max:191',
            'address_street' => 'nullable|max:191',
            'address_municipality' => 'nullable|max:191',
            'address_city' => 'nullable|max:191',
            'address_region' => 'nullable|max:191',
        ]);

       $fname = '';
        if($request->is_org =='1')
        {
            $fname = explode("@",$request->email);
            $fname = $fname[0];
        }
        else
        {
            $fname = $request->fname;
        }

       $customer->update([
            'firstname'             => $fname,
            'lastname'              => $request->lname,
            'name'                  => $fname.' '.$request->lname,
            'email'                 => $request->email,
            'is_org'                => $request->is_org,
            'user_type'             => 'customer',
            'birthday'              => $request->birthday,
            'address_street'        => $request->address_street,
            'address_municipality'  => $request->address_municipality,
            'address_city'          => $request->address_city,
            'address_region'        => $request->address_region,
            'contact_person'        => $request->contact_person,
            'organization'          => $request->organization,
            'contact_tel'           => $request->contact_tel,
            'contact_mobile'        => $request->contact_mobile,
            'contact_fax'           => $request->contact_fax,
            'valid_email'           => $request->email,
            'registration_source'   => $request->registration_source,
            'agent_code'            => $request->agent_code,
            'role_id'               => 6,

        ]);

        return redirect()->route('customers.index')->with('success', 'Record successfully updated');
    }

    public function deactivate(Request $request)
    {
    	User::find($request->user_id)->update([
            'is_active' => 0,
            'user_id'   => Auth::id(),
        ]);

        return back()->with('success', __('standard.customers.status_success', ['status' => 'deactivated']));
    }

    public function activate(Request $request)
    {
    	User::find($request->user_id)->update([
            'is_active' => 1,
            'user_id'   => Auth::id(),
        ]);

        return back()->with('success', __('standard.customers.status_success', ['status' => 'activated']));
    }


    public function show($id, $param = null)
    {
        return $this->apply_filter(['id' => $id]);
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

        return view('admin.customers.profile',compact('user','logs','param'));
    }

    public function bulkDeactivate(Request $request)
    {
        $ids = explode('|', $request->users);
        $ids = array_filter($ids);

        $status = $request->status;

        User::whereIn('id', $ids)->get()
            ->each(function ($user) use ($status) {
                $user->update([
                    'is_active' => $status,
                    'user_id'   => Auth::id(),
                ]);
            });

        return back()->with('success', __('standard.customers.status_success', ['status' => $status == 1 ? 'activated' : 'deactivated']));
    }
}
