<?php

namespace App\Http\Controllers\EcommerceControllers;

use App\Services\AuditTrail;

use App\Models\Permission;
use Illuminate\Http\Request;
use App\Http\Controllers\Controller;
use App\Helpers\ListingHelper;
use Carbon\Carbon;
use App\EcommerceModel\GiftCertificate;
use App\EcommerceModel\ProductionBranch;
use App\EcommerceModel\ProductionOrder;
use App\EcommerceModel\SalesPayment;
use App\EcommerceModel\SalesHeader;
use App\EcommerceModel\SalesDetail;
use App\EcommerceModel\JobOrder;
use App\EcommerceModel\Branch;
use App\Imports\JobOrdersImport;
use App\Models\Deliverablecities;
use App\Models\User;
use App\Models\Product;
use App\Models\Sms;
use App\Models\UserBranch;
use Illuminate\Support\Facades\Auth;
use DateTime;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;
use Maatwebsite\Excel\Facades\Excel;
use Illuminate\Validation\ValidationException;
use Illuminate\Validation\Rule;


class JoborderController extends Controller
{
    public function __construct()
    {
        Permission::module_init($this, 'job_order');
    }

    private $searchFields = ['jo_number','customer_name'];

    /**
     * Display a listing of the resource.
     *
     * @return \Illuminate\Http\Response
     */
    public function check_dateneeded(Request $request)
    {
        $rem = 0;
        $err = '';

        $dateNeeded = $request->input('dateneeded');
        $hasExpectedFormat = is_string($dateNeeded)
            && preg_match('/\A\d{4}-\d{2}-\d{2} - \d{2}:\d{2}\z/', $dateNeeded) === 1;
        $selectedDate = $hasExpectedFormat
            ? DateTime::createFromFormat('!Y-m-d - H:i', $dateNeeded)
            : false;

        if ($selectedDate === false || $selectedDate->format('Y-m-d - H:i') !== $dateNeeded) {
            return response()->json([
                'err' => '<li>Please select a valid delivery date and time.</li>',
                'remark' => 1,
            ]);
        }

        $x = explode(' - ', $dateNeeded);
        $tym24 = $selectedDate->format('H:i');

        //check if time is between the operation time
        $open = "04:59";
        $close = "21:01";
        $date1 = new DateTime($tym24);
        $date2 = new DateTime($open);
        $date3 = new DateTime($close);
        if ($date1 > $date2 && $date1 < $date3){

        }
        else{
            $rem = 1;
            $err .= "<li>The time you've selected (".$x[1].") is beyond our operation time which is between 5AM - 9PM.</li>";
        }

        $date = $selectedDate->getTimestamp();


        //logger($request);

        if($request->has_lechon == 2){
            if($date < time() + 259200) {
                $rem = 1;
                $err .= "<li>The date and time you've selected (".$request->dateneeded.") is less than 72 hours from now. Our standard processing time for lechon baka is atleast 72 hours. However, you can still proceed with your order by clicking the close button.</li>";
            }
        }
        if($request->has_lechon == 1){
            if($date < time() + 86400) {
                $rem = 1;
                $err .= "<li>The date and time you've selected (".$request->dateneeded.") is less than 24 hours from now. Our standard processing time is atleast 24 hours. However, you can still proceed with your order by clicking the close button.</li>";
            }
        }
        if($request->has_lechon == 0){
            if($date < time()) {
                $rem = 1;
                $err .= "<li>The date and time you've selected (".$request->dateneeded.") is invalid. Selecting past dates is not allowed.</li>";
            }
            if($date < time() + 7200) {
                $rem = 1;
                $err .= "<li>The date and time you've selected (".$request->dateneeded.") is less than 2 hours from now. Our standard processing time is atleast 2 hours. However, you can still proceed with your order by clicking the close button.</li>";
            }
        }



        return response()->json([
            'err' => $err,
            'remark' => $rem
        ]);

    }
    public function index()
    {
        

        $customConditions = [
                [
                    'field' => 'status',
                    'operator' => '=',
                    'value' => 'active',
                    'apply_to_deleted_data' => true
                ]
            ];

     
        if(auth()->user()->role_id == 1 || auth()->user()->role_id == 3){
            $model = Joborder::query()
                ->where('id', '>', 0)
                ->where(function ($q) {
                    $q->where('sales_detail_id', 0) 
                    ->orWhereNull('sales_detail_id')
                    ->orWhereHas('sales_detail.header', function ($q) {
                        $q->where('has_sub', 0);
                    });
                });
        }else{
            $branches = UserBranch::accessBranch();

            $locations = [];
            foreach($branches as $branch){
                array_push($locations, $branch->branch->name);
            }
            $model = Joborder::where('id','>',0)
                                ->where(function ($query) use($locations) {
                                    $query->whereIn('customer_address', $locations)
                                          ->orWhereIn('order_source', $locations);
                                })
                                ->where(function ($q) {
                                    $q->where('sales_detail_id', 0) 
                                    ->orWhereNull('sales_detail_id')
                                    ->orWhereHas('sales_detail.header', function ($q) {
                                        $q->where('has_sub', 0);
                                    });
                                });
        }
        $model = $this->additional_filters($model);

        $listing = new ListingHelper('desc', 10, 'updated_at', $customConditions);

        $joborders = $listing->simple_search_using_collection($model, $this->searchFields);

        // Simple search init data
        $filter = $listing->get_filter($this->searchFields);
        $searchType = 'simple_search';
        
        return view('admin.joborder.index',compact('joborders', 'filter', 'searchType'));
    }

    public function additional_filters($model){
    
        if(isset($_GET['order_source']) && strlen($_GET['order_source']) > 1){
            $model = $model->where('customer_address','=',$_GET['order_source']);        
        }       
        if(isset($_GET['start_date']) && strlen($_GET['start_date']) > 1){
            $model = $model->where('created_at','>=',$_GET['start_date'].' 00:00:00');        
        }
        if(isset($_GET['end_date']) && strlen($_GET['end_date']) > 1){
            $model = $model->where('created_at','<=',$_GET['end_date'].' 23:59:59');        
        }
        if(isset($_GET['dn_start_date']) && strlen($_GET['dn_start_date']) > 1){
            $model = $model->where('date_needed','>=',$_GET['dn_start_date'].' 00:00:00');
        }
        if(isset($_GET['dn_end_date']) && strlen($_GET['dn_end_date']) > 1){
            $model= $model->where('date_needed','<=',$_GET['dn_end_date'].' 23:59:59');
        }

        if(isset($_GET['delivery_method']) && strlen($_GET['delivery_method']) > 0){
            $model = $model->where('delivery_method','=',$_GET['delivery_method']);        
        }

        return $model;
    }
    /**
     * Show the form for creating a new resource.
     *
     * @return \Illuminate\Http\Response
     */
    public function create()
    {
        try {
            $specialId = 270;

            $miscelaneous = Product::where(function ($q) use ($specialId) {
                    $q->where('is_misc', 1)->where('status', 'PUBLISHED')
                    ->orWhere('id', $specialId);
                })
                ->orderBy('name')
                ->get();

            $products = Product::where('production_item',1)->where('status','PUBLISHED')->orderBy('name','asc')->get();
            $branches_store = Branch::where('status', 1)->where('jo_select_branch', 1)->orderBy('name','asc')->get();
            $pbs = ProductionBranch::orderBy('name','asc')->get();
            $branches  = Deliverablecities::distinct()->where('is_active', 1)->orderBy('name')->get(['name']);
            
            $userBranches = Auth::user()
                ->branches()
                ->whereHas('branch', function ($q) {
                    $q->where('status', 1)
                    ->where('jo_select_branch', 1);
                })
                ->with('branch')
                ->get()
                ->sortBy(fn($b) => $b->branch->name);

            $provinces = Deliverablecities::query()
                ->select('province', 'region')
                ->where('is_active', 1)
                ->whereNotNull('province')->where('province', '!=', '')
                ->distinct()
                ->orderBy('province')
                ->get();

            $cities = Deliverablecities::query()
                ->select('city', 'province')
                ->where('is_active', 1)
                ->whereNotNull('city')->where('city', '!=', '')
                ->distinct()
                ->orderBy('city')->get();

            $customersData = User::customer_lookup();

            return view('admin.joborder.create',compact('products','miscelaneous','branches','branches_store','pbs','provinces','cities', 'customersData', 'userBranches'));
        } catch (\Throwable $th) {
            throw $th;
            return back()->with('error', 'An error occurred while loading the create job order form. Please try again later.');
        }
    }

    /**
     * Store a newly created resource in storage.
     *
     * @param  \Illuminate\Http\Request  $request
     * @return \Illuminate\Http\Response
     */
    public function use_coupon($code,$sales_id){

        $coupon = GiftCertificate::whereCode($code)->whereStatus('Unused')->first();

        if(empty($coupon)){
            return false;
        }

        $use_coupon = $coupon->update([
            'status' => 'Used',
            'sales_header_id' => $sales_id,
            'isApproved' => '1',
            'approved_by' => Auth::user()->name,
            'approved_on' => date('Y-m-d')
        ]);

        return $coupon;
    }

    public function verify_coupon($code){

        $coupon = GiftCertificate::whereCode($code)->whereStatus('Unused')->first();

        if(empty($coupon)){
            return 0;
        }

        return 1;
    }

    public function store(Request $request)
    {
        $request->validate([
            'customer_type' => ['required', 'in:cs-new,cs-exist'],
            'customer_id' => [
                'exclude_unless:customer_type,cs-exist',
                'required',
                'integer',
                Rule::exists('users', 'id')->whereNull('deleted_at'),
            ],
            'couponcode' => ['nullable', 'array'],
            'couponcode.*' => ['required', 'string'],
            'coupondiscount' => ['nullable', 'array'],
            'coupondiscount.*' => ['required', 'numeric', 'min:0'],
        ], [
            'customer_type.required' => 'Please select New Customer or Existing Customer.',
            'customer_type.in' => 'Please select New Customer or Existing Customer.',
            'customer_id.required' => 'Please select an existing customer and wait for their details to load.',
            'customer_id.integer' => 'Please select a valid customer from the customer search.',
            'customer_id.exists' => 'The selected customer is no longer available. Please select another customer.',
        ]);

        $couponCodes = $request->input('couponcode', []) ?? [];
        $couponDiscounts = $request->input('coupondiscount', []) ?? [];

        if (array_keys($couponCodes) !== array_keys($couponDiscounts)) {
            return back()->withErrors([
                'couponcode' => 'The applied gift certificates are incomplete. Please remove and apply them again.',
            ])->withInput();
        }

        foreach ($couponCodes as $coupon) {
            if ($this->verify_coupon($coupon) == 0) {
                return back()->with('error', 'Coupon Code: '.$coupon.' has been used already')->withInput();
            }
        }

        $payments = collect($request->payments ?? []);

        if ($payments->isEmpty()) {
            return back()->withErrors(['payments' => 'Please add at least one payment method with a valid amount.'])->withInput();
        }

        $errors = [];
        $hasValidPayment = false;

        foreach ($payments as $index => $payment) {

            $method = trim($payment['method'] ?? '');
            $amount = isset($payment['amount']) ? floatval($payment['amount']) : 0;

            $row = $index + 1;

            if ($method === '' && $amount <= 0) {
                continue;
            }

            if ($method === '' || $amount <= 0) {

                if ($method === '') {
                    $errors["payments.$index.method"] = "Row {$row}: Please select a payment method.";
                }

                if ($amount <= 0) {
                    $errors["payments.$index.amount"] = "Row {$row}: Please enter a valid amount.";
                }

                continue;
            }

            $hasValidPayment = true;
        }

        if (!$hasValidPayment) {
            $errors['payments'] = 'Please add at least one valid payment.';
        }

        if (!empty($errors)) {
            return back()->withErrors($errors)->withInput();
        }
        
        $ran   = microtime();
        $today = getdate();
        $order_number = $today[0].substr($ran, 2,6);

        $bs = explode('|', $request->branch_source);

        if ($request->delivery_type == 1 && $request->region != 'OTHER') {
            $request->validate([
                'delivery_branch' => 'required',
                'add_ress' => 'required|string',
                'province' => 'required|string',
                'city' => 'required|string',
            ], [
                'delivery_branch.required' => 'The delivery branch field is required when delivery type is Door to door delivery.',
                'add_ress.required' => 'The delivery address field is required when delivery type is Door to door delivery.',
                'province.required' => 'The province field is required when delivery type is Door to door delivery.',
                'city.required' => 'The city field is required when delivery type is Door to door delivery.',
            ]);
        }

        if ($request->has('open_date') && $request->open_date == 'on') {
            $request->validate([
                'delivery_date' => 'nullable|date',
                'delivery_time' => 'nullable',
            ]);
        } else {
            $request->validate([
                'delivery_date' => 'required|date',
                'delivery_time' => 'required',
            ], [
                'delivery_date.required' => 'The delivery date field is required unless open date is checked.',
                'delivery_time.required' => 'The delivery time field is required unless open date is checked.',
            ]);
        }

        if ($request->delivery_type == 2) {
            $request->validate([
                'outlet_pickup' => 'required',
            ], [
                'outlet_pickup.required' => 'The outlet field is required when delivery type is Store Pickup.',
            ]);
        }

        $contact_pers = '';
        if($request->customer_type == 'cs-new'){
            $validated = $request->validate([
                'fname' => [
                    'required',
                    'regex:/^[A-Za-z\s\-]+$/'
                ],
                'lname' => [
                    'required',
                    'regex:/^[A-Za-z\s\-]+$/'
                ],
                'mobile' => 'required|string',
            ]);

            $todayd = getdate();
            $email_cs = $request->email ?? 'lydtmp_'.$todayd[0].substr(microtime(), 2,6).'@lydias.com';
            $check_if_exist = User::where('email', '=', $email_cs)->first();
            if($check_if_exist === null){
                $customer = User::create([
                    'name' => $request->fname.' '.$request->lname,
                    'firstname' => $request->fname,
                    'lastname' => $request->lname,
                    'email' => $email_cs,
                    'valid_email' => $request->email ?? null,
                    'user_type' => 'customer',
                    'address_street' => $request->house_no.' '.$request->street,
                    'address_municipality' => $request->barangay ?? '',
                    'address_city' => $request->city ?? '',
                    'registration_source' => $request->branch_source,
                    'contact_mobile' => $request->mobile,
                    'password' => \Hash::make('password', array('rounds'=>12)),
                    'is_active' => 1,
                    'role_id' => 6
                ]);
                $id  = $customer->id;
            }
            else{
                $id = $check_if_exist->id;
            }

            $contact_pers = $request->fname.' '.$request->lname;
            $name   = $request->fname.' '.$request->lname;
            $mobile = $request->mobile;
            $address= $request->house_no.' '.$request->street.' '.$request->barangay.' '.$request->city;
        } else {

            $name = $request->customer_name;
            $contact_pers = $request->customer_name;
            if(strlen($request->ex_contact_person) > 2){
                $contact_pers = $request->ex_contact_person; 
            }

            $id     = $request->customer_id;            
            $mobile = $request->customer_mobile;
            $address= $request->customer_address;
        }

        if($request->delivery_type == 1){
            $outlet = explode('|',$request->outlet_d2d);
            $delivery_add = $request->add_ress;
            $pickup_store = '';
            $customer_location = $outlet[0];
        }
        else{
            $outlet = explode('|',$request->outlet_pickup);
            $delivery_add = $outlet[0];
            $pickup_store = $outlet[0];
            $customer_location = '';
        }

        $new_gross = $request->gross;
        $discount_amount = 0;
        $totalCouponDiscount = 0;

        if (!empty($couponCodes)) {
            foreach ($couponDiscounts as $discount) {
                $totalCouponDiscount += $discount;
            }

            $new_gross = $request->gross + $totalCouponDiscount;
            $discount_amount = $totalCouponDiscount;
        }

        $salesHeader = SalesHeader::create([
            'user_id' => $id,
            'order_number' => $order_number,
            'response_code' => 'success',
            'order_source' => $bs[0] ?? 'Forecaster',
            'customer_name' => $name,
            'customer_contact_number' => $mobile,
            'customer_address' => $address,
            'customer_delivery_adress' => $delivery_add,
            'delivery_tracking_number' => '',
            'delivery_fee_amount' => $request->delivery_charge,
            'gross_amount' => $new_gross,
            'tax_amount' => 0,
            'discount_amount' => $discount_amount,
            'net_amount' => $request->gross,
            'payment_status' => 'UNPAID',
            'delivery_status' => $request->has('open_date') && $request->open_date == 'on' ? 'Open Date' : '',
            'status' => 'active',
            'payment_date' => Carbon::today(),
            'delivery_type' => $request->delivery_type == 1 ? 'Door to door delivery' : 'Store Pickup',
            'outlet' => $pickup_store,
            'order_type' => $request->order_type,
            'currency' => 'PHP',
            'instruction' => $request->instruction,
            'payment_used' => $request->payment_method,
            'payment_remarks' => $request->payment_remarks,
            'customer_location' => $customer_location,
            'agent' => $request->agent ?? Auth::user()->name,
            'delivery_branch' => $request->delivery_type == 1 ? $request->delivery_branch : NULL,
            'contact_person' => $contact_pers,
            'temp_prod_branch' => $request->pb ?? 0,
            'is_new_order' => 1,
        ]);


        if($salesHeader){

            $lastOrder = SalesHeader::withTrashed()->whereNull('parent_sales_header_id')
                ->whereRaw('order_number REGEXP "^[0-9]{7}$"')
                ->max('order_number');

            $nextOrder = $lastOrder ? intval($lastOrder) + 1 : 1;

            $orderNumber = sprintf('%07d', $nextOrder);

            $salesHeader->update([
                'order_number' => $orderNumber
            ]);
            //dd($request);
            $data = $request->all();
            if(!empty($data['product_id'])){
                $product_id = $data['product_id'];
                $order_qty  = $data['order_qty'];
                $paella_qty = $data['paella_qty'];
                foreach($product_id as $key => $id){
                   // logger($palla_qty[$key]);
                    $product = Product::find($id);
                    $this->save_product_to_sales_detail($salesHeader->id,$product,$order_qty[$key],$paella_qty[$key],$request);
                }
            }

            // if($request->total_misc > 0){
            //     $misc_id    = $data['misc_id'];
            //     $misc_qty   = $data['misc_qty'];

            //     foreach($misc_id as $key => $id){
            //         $product = Product::find($id);

            //         $this->save_product_to_sales_detail($salesHeader->id,$product,$misc_qty[$key],0,$request);
            //     }
            // }

            if ($request->total_misc > 0) {
                // 1) Base map from misc_id + misc_qty
                $productIds = (array) $request->input('misc_id', []); 
                $baseQtys   = (array) $request->input('misc_qty', []);

                $qtyById = [];
                foreach ($productIds as $i => $pid) {
                    $pid = (int) $pid;
                    $qtyById[$pid] = isset($baseQtys[$i]) ? (int) $baseQtys[$i] : 0;
                }

                // 2) If has miscellaneous, override qty by PRODUCT ID
                $miscRaw = $request->input('miscellaneous');
                if (is_string($miscRaw) && trim($miscRaw) !== '') {
                    $items = json_decode($miscRaw, true);
                    if (json_last_error() === JSON_ERROR_NONE && is_array($items)) {
                        $latestById = [];
                        foreach ($items as $it) {
                            if (!isset($it['id'])) continue;
                            $pid = (int) $it['id'];
                            $q   = isset($it['qty']) ? (int) $it['qty'] : null;
                            if ($q !== null) $latestById[$pid] = $q;
                        }

                        // Only override existing products
                        foreach ($latestById as $pid => $q) {
                            if (array_key_exists($pid, $qtyById)) {
                                $qtyById[$pid] = max(0, (int)$q);
                            }
                        }
                    }
                }

                // 3) Save
                foreach ($qtyById as $productId => $qty) {
                    if ($qty <= 0) continue;
                    if (!$product = Product::find($productId)) continue;

                    $this->save_product_to_sales_detail($salesHeader->id, $product, $qty, 0, $request);
                }
            }

            $payments = collect($request->payments ?? [])
                ->filter(function ($payment) {
                    return !empty($payment['method'])
                        && isset($payment['amount'])
                        && floatval($payment['amount']) > 0;
                });

            foreach ($payments as $payment) {

                $image_url = null;

                // Handle per-row file upload
                if (isset($payment['file']) && $payment['file'] instanceof \Illuminate\Http\UploadedFile) {
                    $newFile = $this->upload_file_to_storage('payments', $payment['file']);
                    $image_url = $newFile['url'] ?? null;
                }

                // COD
                // $is_cod = ($payment['method'] === 'COD') ? 'PENDING' : 'PAID';

                $is_cod = 'PENDING';

                $isDiscount = str_starts_with($payment['method'], 'Discount');

                SalesPayment::create([
                    'sales_header_id' => $salesHeader->id,
                    'payment_type'    => $payment['method'],
                    'amount'          => (float) $payment['amount'],
                    'status'          => $is_cod,
                    'payment_date'    => now()->toDateString(),
                    'receipt_number'  => $payment['remarks'] ?? null,
                    'created_by'      => $salesHeader->user_id,
                    'file_url'        => $image_url,
                    'order_number'    => $salesHeader->order_number,
                    'is_discount'    => $isDiscount ? 1 : 0,
                ]);
            }

            if (!empty($couponCodes)) {
                foreach ($couponCodes as $key => $coupon) {
                    $use_coupon = $this->use_coupon($coupon,$salesHeader->id);
                    $payment_coupon = SalesPayment::create([
                        'sales_header_id' => $salesHeader->id,
                        'payment_type' => 'Gift Cert',
                        'amount' => $couponDiscounts[$key],
                        'status' => 'PAID',
                        'payment_date' => date('Y-m-d'),
                        'receipt_number' => $coupon,
                        'created_by' => Auth::id()
                    ]);
                } 
            }

        }
        $sales = SalesHeader::whereId($salesHeader->id)->first();
        $total_payments = SalesPayment::where('sales_header_id',$salesHeader->id)->where('status','PAID')->sum('amount');
        if($total_payments >= $sales->gross_amount){
            $confirm_sales = app(AuditTrail::class)->updateWhere(SalesHeader::whereId($salesHeader->id), [
                'isConfirm' => 1,
                'confirmed_by' => Auth::user()->name,
                'confirm_remarks' => 'Auto confirm after payment completion',
                'confirmed_on' => date('Y-m-d H:i:s')
            ]);

            if (auth()->user()->user_role->name != 'Cashier') {
                $sh = new SalesHeader();
                $sh->assign_to_production_branch($sales, $request->pb);
            }
        }

        app(AuditTrail::class)->record(
            'job_order_created',
            'created a job order for transaction #' . $salesHeader->order_number,
            [
                'subject_type' => SalesHeader::class,
                'subject_id' => (string) $salesHeader->id,
                'reference' => $salesHeader->order_number,
            ]
        );

        //$sms = new Sms();
        //$sms->send_sms($salesHeader->customer_contact_number, 'new_order', $salesHeader);
        if(auth()->user()->role_id == 3)
            return redirect()->route('joborders.index')->with('success', __('standard.joborders.create_success'));        
        else
            return redirect()->route('sales-transaction.index')->with('success', __('standard.joborders.create_success'));
    }

    public function upload_file_to_storage($folder, $file, $key = '')
    {
        $filename = pathinfo($file->getClientOriginalName(), PATHINFO_FILENAME);
        $extension = $file->getClientOriginalExtension();

        $filename = preg_replace('/[^A-Za-z0-9 _.-]/', '', $filename);

        $filename = preg_replace('/\s+/', '_', trim($filename));

        if (empty($filename)) {
            $filename = 'file';
        }

        $fileName = $filename . '.' . $extension;

        if (Storage::disk('public')->exists($folder . '/' . $fileName)) {
            $count = 2;
            do {
                $fileName = $filename . ' (' . $count . ').' . $extension;
                $count++;
            } while (Storage::disk('public')->exists($folder . '/' . $fileName));
        }

        $path = Storage::disk('public')->putFileAs($folder, $file, $fileName);

        $returnArr = [
            'name' => $fileName,
            'url'  => Storage::disk('public')->url($path),
        ];

        return $key === '' ? $returnArr : $returnArr[$key];
    }

    public function staff_edit_payment($id)
    {
        $details = SalesHeader::find($id);

        return view('admin.joborder.staff-update-payment',compact('details'));
    }

    public function staff_update_payment(Request $request)
    {
        $header = SalesHeader::find($request->header_id)->update([
            'payment_type' => $request->payment_type,
            'discount_amount' => $request->discount
        ]);

        if($header){
            SalesPayment::create([
                'sales_header_id' => $request->header_id,
                'payment_type' => $request->payment_type,
                'amount' => $request->deposit,
                'status' => 'posted',
                'payment_date' => Carbon::today(),
                'receipt_number' => '',
                'created_by' => auth()->id()
            ]);
        }

        return redirect(route('sales-transaction.index'));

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
        $details = SalesHeader::find($id);

        $miscelaneous = Product::where('is_misc',1)->orderBy('name','asc')->get();
        $products = Product::where('production_item',1)->orderBy('name','asc')->get();

        $ordered_products = SalesDetail::where('sales_header_id',$id)->get();
        $branches  = Deliverablecities::where('is_active', 1)->orderBy('name','asc')->get();

        return view('admin.joborder.edit',compact('products','miscelaneous','details','ordered_products','branches'));
    }

    public function delete_product(Request $request)
    {
        app(AuditTrail::class)->deleteWhere(SalesDetail::where('sales_header_id',$request->header_id)->where('product_id',$request->product_id));

        return back()->with('success', __('standard.joborders.delete_product_success'));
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
        $outlet = explode('|',$request->outlet);
        $sales = SalesHeader::find($id);

        $update = $sales->update([
            'delivery_fee_amount' => $request->delivery_charge,
            'delivery_type' => $request->delivery_type == 1 ? 'door-to-door' : 'pick-up at store',
            'outlet' => $outlet[0] == 'others' ? $request->other_outlet : $outlet[0],
            'order_type' => $request->order_type,
            'instruction' => $request->instruction

        ]);

        if($update){
            $data = $request->all();
            $order_type = $data['ordertype'];
            $product_id = $data['product_id'];
            $order_qty  = $data['order_qty'];
            $paella_qty = $data['paella_qty'];

            foreach ($order_type as $key => $type) {
                if($type == 'old'){
                    app(AuditTrail::class)->updateWhere(SalesDetail::where('sales_header_id',$id)->where('product_id',$product_id[$key]), [
                        'qty' => $order_qty[$key],
                        'paella_qty' => $paella_qty[$key]
                    ]);
                } else {
                    $product = Product::find($product_id[$key]);
                    $this->save_product_to_sales_detail($id,$product,$order_qty[$key],$paella_qty[$key],$request);
                }
            }

            if($request->total_misc > 0){
                $misc_id    = $data['misc_id'];
                $misc_qty   = $data['misc_qty'];

                foreach($misc_id as $key => $prod_id){
                    $product = Product::find($prod_id);

                    $this->save_product_to_sales_detail($id,$product,$misc_qty[$key],0,$request);
                }
            }
        }

        return redirect()->route('joborders.index')->with('success', __('standard.joborders.jo_update_success'));
    }

    public function save_product_to_sales_detail($salesHeaderID,$product,$qty,$paella_qty,$request)
    {
        //save_product_to_sales_detail($salesHeader->id,$id,$product,$order_qty[$key],$paella_qty[$key],$request)
        SalesDetail::create([
            'sales_header_id' => $salesHeaderID,
            'product_id' => $product->id,
            'product_name' => $paella_qty > 0 ? $product->name . " Boneless with Paella" : $product->name,
            'product_category' => $product->category_id,
            'price' => $product->price,
            'paella_price' => $paella_qty > 0 ? ($product->paella_price*$paella_qty) : 0,
            'cost' => 0,
            'tax_amount' => 0,
            'promo_id' => 0,
            'promo_description' => '',
            'discount_amount' => 0,
            'gross_amount' => ($product->price*$qty) + ($product->paella_price*$paella_qty), // need further clarification about paella qty
            'net_amount' => ($product->price*$qty) + ($product->paella_price*$paella_qty),
            'qty' => $qty,
            'uom' => 'PC',
            'penalty' => 0,
            'status' => '',
            'delivery_date' => $request->delivery_date.' '.$request->delivery_time,
            'size' => 0,
            'no_of_pax' => 0,
            'paella_qty' => $paella_qty,
            'joborder_id' => 0,
            'created_by' => auth()->id()
        ]);
    }

    /**
     * Remove the specified resource from storage.
     *
     * @param  int  $id
     * @return \Illuminate\Http\Response
     */
    public function destroy($id)
    {
        //
    }

    public function display_customer_details(Request $request){
        $input = $request->all();
        
        //$details = SalesHeader::where('customer_name',$request->name)->orderBy('id','desc')->first();
        $details = User::findOrFail($request->id);

        return view('admin.joborder.display-customer-details',compact('details'));

    }

    public function delete(Request $request){
        //dd($request);
        //SalesHeader::find($request->jo_id)->delete();
        //SalesDetail::where('sales_header_id',$request->jo_id)->delete();
        $del_jo = app(AuditTrail::class)->deleteWhere(JobOrder::whereId($request->jo_id));
        app(AuditTrail::class)->deleteWhere(ProductionOrder::where('joborder_id',$request->jo_id));
        return back()->with('success', __('standard.joborders.delete_success'));
    }

    public function create_pantaga_or_display()
    {
        $products = Product::where('production_item',1)->orderBy('name','asc')->get();
        $prod_branches = ProductionBranch::orderBy('name','asc')->get();
        $prod_stores   = Branch::where('status', 1)->orderBy('name','asc')->get();

        return view('admin.joborder.create-pantaga-or-display',compact('products','prod_branches','prod_stores'));
    }



    public function edit_pantaga_or_display($id)
    {
        $jo = Joborder::whereId($id)->first();
        $po = ProductionOrder::where('joborder_id',$id)->first();
        $products = Product::where('production_item',1)->orderBy('name','asc')->get();
        $prod_branches = ProductionBranch::orderBy('name','asc')->get();
        $prod_stores   = Branch::where('status', 1)->orderBy('name','asc')->get();

        return view('admin.joborder.update-pantaga-or-display',compact('products','prod_branches','prod_stores','jo','po'));
    }

    public function update_pantaga(Request $request)
    {
        
        $prodstore  = Branch::find($request->branch_id);
        $jo = app(AuditTrail::class)->updateWhere(JobOrder::whereId($request->jo_id), [
            'date_needed' => $request->date_needed.' '.$request->time_needed,
            'customer_address' => $prodstore->name,
            'customer_delivery_adress' => $prodstore->address,
            'pickup_branch' => $request->branch_id,
            'jo_category' => $request->jo_category,
            'jo_order_type' => $request->order_type,
            'qty' => $request->qty,
            'remarks' => $request->remarks
        ]);

        app(AuditTrail::class)->updateWhere(ProductionOrder::whereId($request->po_id), [
            'branch_id' => $request->prodbranch_id,
            'delivery_date' => $request->production_date.' '.$request->production_time
        ]);

        return redirect()->route('joborders.index')->with('success','Successfully updated Joborder');
    }

    public function store_pantaga_or_display(Request $request)
    {

        $validator = Validator::make($request->all(), [
            'jo_category'     => ['required'],
            'prodbranch_id'   => ['required'],

            // basic date/time formats only
            'production_date' => ['required','date','date_format:Y-m-d'],
            'production_time' => ['required','date_format:H:i'],

            'date_needed'     => ['required','date','date_format:Y-m-d'],
            'time_needed'     => ['required','date_format:H:i'],
        ], [
            'production_date.required' => 'Production Date is required.',
            'production_time.required' => 'Production Time is required.',
            'date_needed.required'     => 'Date Needed is required.',
            'time_needed.required'     => 'Time Needed is required.',
        ]);

        $validator->after(function ($v) use ($request) {
            // Only run if basic rules passed for these fields
            if ($v->errors()->isEmpty()) {
                try {
                    $prodAt = Carbon::createFromFormat('Y-m-d H:i', $request->production_date.' '.$request->production_time);
                    $needAt = Carbon::createFromFormat('Y-m-d H:i', $request->date_needed.' '.$request->time_needed);

                    // Disallow "before": need_at must be same or after prod_at
                    if ($needAt->lt($prodAt)) {
                        // attach the error to the time_needed field (or both if you prefer)
                        $v->errors()->add('time_needed', 'Date Needed must be the same as, or after, the Production Date & Time.');
                    }
                } catch (\Exception $e) {
                    // fallback if parsing fails (optional)
                    $v->errors()->add('time_needed', 'Invalid date/time combination.');
                }
            }
        });

        $validator->validate();
      
        $product = Product::whereId($request->product_id)->withTrashed()->first();
        $x=0;
        $current_total_order = JobOrder::whereDate('date_needed',$request->production_date)->count();

        if ($request->branch_id == null) {
            return back()->with('error', 'Please select at least one branch.')->withInput();
        }

        foreach($request->branch_id as $br){
            $x++;
            $insertID = $current_total_order+$x;
            $prodstore  = Branch::find($br);
            $jo = JobOrder::create([
                'user_id' => auth()->id(),
                'jo_number' => 'JO'.date('Ymd',strtotime($request->production_date)).sprintf('%04d', $insertID),
                'sales_detail_id' => 0,
                'order_source' => 'forecaster',
                'product_id' => $product->id,
                'product_name' => $product->name,
                'product_size' => $request->size ?? $product->size,
                'product_weight' => $product->weight,
                'product_category' => $product->category_id,
                'date_needed' => $request->date_needed.' '.$request->time_needed,
                'customer_name' => '',
                'customer_address' => $prodstore->name,
                'customer_delivery_adress' => $prodstore->address,
                'customer_mobile_number' => '',
                'delivery_tracking_number' => '',
                'delivery_method' => $request->delivery_type,
                'pickup_branch' => $br,
                'delivery_status' => 'On Processed',
                'status' => 'Active',
                'jo_category' => $request->jo_category,
                'jo_order_type' => $request->order_type,
                'qty' => $request->qty,
                'remarks' => $request->remarks

            ]);
            // $jo->update([
            //     'jo_number' => 'JO'.sprintf('%07d', $jo->id)
            // ]);

            if($jo){
                $this->assign_to_production_branch($jo->id,$request);
            }
        }

        return redirect()->route('joborders.index')->with('success', __('standard.joborders.create_success'));
    }

    public function assign_to_production_branch($joId,$request)
    {
        ProductionOrder::create([
            'branch_id' => $request->prodbranch_id,
            'joborder_id' => $joId,
            'delivery_date' => $request->production_date.' '.$request->production_time,
            'schedule_type' => $request->order_type
        ]);
    }

    public function get_shipping_fee(Request $request)
    {

        $province = $request->province;
        $city = $request->city;

        $rate=0;
        //$baka_with_fee = ['Imus Cavite','Molino'];
        // $location_lechon = Deliverablecities::whereName($request->location)->where('item_type','lechon')->first();
        // $location_misc = Deliverablecities::whereName($request->location)->where('item_type','misc')->first();

        $location_lechon = Deliverablecities::where('province', $province)->where('is_active', 1)->where('city', $city)->where('item_type','lechon')->first();
        $location_misc = Deliverablecities::where('province', $province)->where('is_active', 1)->where('city', $city)->where('item_type','misc')->first();

        if($request->has_lechon == '1' || $request->has_lechon == '2'){
            if(!empty($location_lechon)){
                $rate = $location_lechon->rate;
            }
        }
        else{
            if(!empty($location_misc)){
                $rate = $location_misc->rate;
            }
        }

        if($request->has_lechon == '2'){
            $rate = 0;
        }

        if($request->has_lechon == '2' && $location_lechon->outside_manila == 1){
             $rate = 3000;
        }

        if(!isset($rate)){
            $rate = 0 ;
        }

        return response()->json([
            'fee' => $rate
        ]);
    }

    public function import(Request $request)
    {
        $request->validate([
            'file' => 'required|mimes:csv,xlsx,xls',
        ]);

        try {
            Excel::import(new JobOrdersImport, $request->file('file'));

            app(AuditTrail::class)->record(
                'job_order_import_processed',
                'processed a job order import file',
                [
                    'reference' => 'job order import',
                    'new_values' => json_encode([
                        'result' => 'success',
                    ], JSON_INVALID_UTF8_SUBSTITUTE),
                ]
            );

            return back()->with('success', 'Job Orders imported successfully.');
        } catch (ValidationException $e) {
            $errorCount = array_sum(array_map('count', $e->errors()));
            app(AuditTrail::class)->record(
                'job_order_import_failed',
                'job order import failed validation',
                [
                    'reference' => 'job order import',
                    'new_values' => json_encode([
                        'result' => 'validation_failed',
                        'error_count' => $errorCount,
                    ], JSON_INVALID_UTF8_SUBSTITUTE),
                ]
            );

            return back()->withErrors($e->errors())->withInput();
        } catch (\Exception $e) {
            logger($e);
            app(AuditTrail::class)->record(
                'job_order_import_failed',
                'job order import failed',
                [
                    'reference' => 'job order import',
                    'new_values' => json_encode([
                        'result' => 'failed',
                        'error_type' => class_basename($e),
                    ], JSON_INVALID_UTF8_SUBSTITUTE),
                ]
            );

            return back()->withErrors(['import_error' => $e->getMessage()])->withInput();
        }
    }
}
