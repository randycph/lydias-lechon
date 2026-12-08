<?php

namespace App\Http\Controllers\EcommerceControllers;

use App\Services\AuditTrail;

use App\Models\Permission;
use Illuminate\Http\Request;
use App\Http\Controllers\Controller;
use Illuminate\Support\Facades\Validator;

use App\EcommerceModel\ProductionBranch;
use App\EcommerceModel\Branch;
use App\EcommerceModel\ProductionOrder;
use App\EcommerceModel\SalesDetail;
use App\EcommerceModel\SalesHeader;
use App\EcommerceModel\JobOrder;
use App\Helpers\Webfocus\Setting;
use App\Models\Product;
use Carbon\Carbon;
use App\Mail\ManualOrderCancelledByAdminMail;
use Illuminate\Support\Facades\Mail;

class ForecasterController extends Controller
{

    public function __construct()
    {
        Permission::module_init($this, 'forecaster');
    }


    /**
     * Display a listing of the resource.
     *
     * @return \Illuminate\Http\Response
     */

    public function show_deliveries(Request $request)
    {
        $params = $request->all();

        return $this->index($params);
    }

    public function index($param = null)
    {
        $branches = ProductionBranch::orderBy('name','asc')->get();
        //$orders = SalesDetail::whereIN('product_id', function($query){ $query->select('id')->from('products')->where('production_item',1); } )
        
        $sorting = $param['sorting'] ?? 'desc';
        
        $orders = SalesDetail::whereIN('sales_header_id', function($query){ $query->select('id')->from('ecommerce_sales_headers')->where('status','active')->where('has_sub', 0)->where('isConfirm','1')->whereNull('deleted_at'); } )          
            ->where('Joborder_id',0)
            ->where('delivery_date','>=',date('Y-m-d', strtotime(' - 2 days')))
            ->orderBy('delivery_date', $sorting)
            ->paginate();

            //->where('delivery_date','>=',date('Y-m-d 00:00:00'))
        return view('admin.forecaster.index',compact('branches','orders','param'));
    }

    /**
     * Show the form for creating a new resource.
     *
     * @return \Illuminate\Http\Response
     */
    public function create()
    {
        //
    }

    /**
     * Store a newly created resource in storage.
     *
     * @param  \Illuminate\Http\Request  $request
     * @return \Illuminate\Http\Response
     */
    public function store(Request $request)
    {
        try {
            Validator::make($request->all(), [
                'branch_id' => 'required',
                'schedule_type' => 'required',
                'delivery_date' => 'required',
                'delivery_time' => 'required'
            ],
            [
                'branch_id.required' => 'Production Branch field is required',
                'schedule_type.required' => 'Order Type field is required',
                'delivery_date.required' => 'Schedule Date field is required',
                'delivery_time.required' => 'Schedule Time field is required'
            ])->validate();
            
            //$header = SalesHeader::find($request->header_id);
            $salesdetail = SalesDetail::find($request->sales_id);

            $current_total_order = JobOrder::whereDate('date_needed',$request->delivery_date)->count();
            $insertID = $current_total_order+1;
            //dd($current_total_order." aa ".$insertID." bb ".'JO'.date('Ymd',strtotime($request->delivery_date)).sprintf('%04d', $insertID));

            $existingJo = JobOrder::where('sales_detail_id', $salesdetail->id)
                ->where('sales_number', $salesdetail->header->order_number)
                ->where('date_needed', $request->delivery_date.' '.$request->delivery_time)
                ->where('qty', $salesdetail->qty)
                // ->where('pickup_branch', $request->receiver)
                ->where('jo_category', 'Order')
                ->where('jo_order_type', $salesdetail->header->order_type ?? ' ')
                ->first();

            if ($request->has('branch_id')) {
                if(Carbon::now()->format('H:i') > Setting::info()->cutoff){
                    $forecast_date = date('Y-m-d', strtotime('+1 days'));
                } else {
                    $forecast_date = date('Y-m-d');
                }

                $salesdetail->header->temp_prod_branch = $request->branch_id;
                $salesdetail->header->forecast_date = $forecast_date;
                $salesdetail->header->save();
            }

            if ($existingJo) {
                $existingPo = ProductionOrder::where('branch_id', $request->branch_id)
                    ->where('joborder_id', $existingJo->id)
                    ->where('delivery_date', $request->delivery_date.' '.$request->delivery_time)
                    ->where('schedule_type', $request->schedule_type)
                    ->first();

                if ($existingPo) {
                    return redirect()->route('forecaster.index')->with('error', 'This sales detail already has an existing production order for the specified date and time.');
                } else {
                    $this->assign_to_production_branch($existingJo->id,$request);
                    return redirect()->route('forecaster.index')->with('success', __('standard.forecaster.create_success'));
                }
            } else {
                $jo = JobOrder::create([
                    'user_id' => auth()->id(),
                    'jo_number' => 'JO'.date('Ymd',strtotime($request->delivery_date)).sprintf('%04d', $insertID),
                    'sales_number' => $salesdetail->header->order_number,
                    'sales_detail_id' => $salesdetail->id,
                    'order_source' => $salesdetail->header->order_source,
                    'product_id' => $salesdetail->product_id,
                    'product_name' => $salesdetail->product->name,
                    'product_size' => $salesdetail->product->size,
                    'product_weight' => $salesdetail->product->weight,
                    'product_category' => $salesdetail->product->category_id,
                    'price' => $salesdetail->price,
                    'paella_qty' => $salesdetail->paella_qty,
                    'qty' => $salesdetail->qty,
                    'paella_price' => $salesdetail->paella_price,
                    'customer_name' => $salesdetail->header->customer_name,
                    'date_needed' => $request->delivery_date.' '.$request->delivery_time,
                    'customer_mobile_number' => $salesdetail->header->customer_contact_number,
                    'customer_tel_number' => $salesdetail->user->contact_tel,
                    'customer_address' => $salesdetail->header->customer_address,
                    'customer_delivery_adress' => $salesdetail->header->customer_delivery_adress,
                    'delivery_tracking_number' => '',
                    'delivery_method' => $salesdetail->header->delivery_type,
                    'pickup_branch' => $request->receiver,
                    'delivery_status' => 'On Processed',
                    'status' => 'Active',
                    'jo_category' => 'Order',
                    'jo_order_type' => $salesdetail->header->order_type ?? ' '
                ]);

                if($jo){
                    $this->assign_to_production_branch($jo->id,$request);
                }
                return redirect()->route('forecaster.index')->with('success', __('standard.forecaster.create_success'));
            }

            return redirect()->back()->with('error', 'An unexpected error occurred. Please try again.');
        } catch (\Throwable $th) {
            throw $th;
        }
    }

    public function assign_to_production_branch($joId,$request)
    {
        $productionOrder = ProductionOrder::create([
            'branch_id' => $request->branch_id,
            'joborder_id' => $joId,
            'delivery_date' => $request->delivery_date.' '.$request->delivery_time,
            'schedule_type' => $request->schedule_type
        ]);

        app(AuditTrail::class)->updateWhere(
            SalesDetail::where('id', $request->sales_id),
            ['Joborder_id' => $joId]
        );

        $jobOrder = JobOrder::find($joId);
        app(AuditTrail::class)->record(
            'order_forecast',
            'forecast order #' . ($jobOrder->sales_number ?? $request->sales_id)
                . ' to production branch #' . $request->branch_id,
            [
                'subject_type' => ProductionOrder::class,
                'subject_id' => (string) $productionOrder->id,
                'reference' => $jobOrder->sales_number ?? (string) $request->sales_id,
            ]
        );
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
        //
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
        //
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

    public function assign($id){
        $branches = ProductionBranch::orderBy('name','asc')->get();
        $receivers = Branch::where('status', 1)->orderBy('name','asc')->get();
        $sales_detail = SalesDetail::find($id);

        $sales_detail->header->is_new_order = 0;
        $sales_detail->header->save();

        $joborder = JobOrder::where('sales_detail_id', $sales_detail->id)->where('status', 'Active')->first();
        $productionOrder = ProductionOrder::where('joborder_id', $joborder->id)->first();

        return view('admin.forecaster.assign',compact('sales_detail','branches','receivers', 'productionOrder'));
    }







    public function cancel(Request $request)
    {
        Validator::make($request->all(), [
            'reason' => 'required'
        ])->validate();
        $sales_data = SalesHeader::whereId($request->order_id)->first();
        $update = app(AuditTrail::class)->updateWhere(SalesHeader::whereId($request->order_id), [
            'instruction' => $sales_data->instruction.' TRANSACTION CANCELLED ('.$request->reason.')',
            'status' => 'CANCELLED'
        ]);

        if ($update > 0) {
            app(AuditTrail::class)->record(
                'forecast_order_cancelled',
                'cancelled forecast transaction #' . $sales_data->order_number,
                [
                    'subject_type' => SalesHeader::class,
                    'subject_id' => (string) $sales_data->id,
                    'reference' => (string) $sales_data->order_number,
                    'old_values' => json_encode([
                        'status' => $sales_data->status,
                    ], JSON_INVALID_UTF8_SUBSTITUTE),
                    'new_values' => json_encode([
                        'status' => 'CANCELLED',
                        'cancel_reason' => $request->reason,
                    ], JSON_INVALID_UTF8_SUBSTITUTE),
                ]
            );
        }

        if ($sales_data?->user?->email) {
            Mail::to($sales_data?->user?->email)->send(new ManualOrderCancelledByAdminMail($sales_data));
        }

        $delete = app(AuditTrail::class)->deleteWhere(SalesHeader::whereId($request->order_id));
        // $data = JobOrder::where('id',$request->order_id)->update([
        //     'status' => 'Cancelled',
        // ]);
        //$data = JobOrder::where('id',$request->order_id)->delete();

        return back()->with('success', __('standard.forecaster.cancel_success'));
    }

    public function show_orders($branch, $date)
    {
        $branch_data = ProductionBranch::where('id',$branch)->first();
        $branch_name = $branch_data->name;
        $orders = ProductionOrder::where('branch_id',$branch)->whereDate('delivery_date',$date)->get();

        return view('admin.forecaster.orders',compact('orders','branch_name'));

    }

    public function update_orders(Request $request)
    {
        Validator::make($request->all(), [
            'qty' => 'required'
        ])->validate();

        $productionOrder = ProductionOrder::find($request->order_id);
        $oldQuantity = $productionOrder?->qty;
        $affected = app(AuditTrail::class)->updateWhere(
            ProductionOrder::where('id', $request->order_id),
            ['qty' => $request->qty]
        );

        if ($affected > 0) {
            app(AuditTrail::class)->record(
                'forecast_quantity_updated',
                'updated forecast quantity for production order #' . $productionOrder->id,
                [
                    'subject_type' => ProductionOrder::class,
                    'subject_id' => (string) $productionOrder->id,
                    'reference' => (string) $productionOrder->id,
                    'old_values' => json_encode(['qty' => $oldQuantity], JSON_INVALID_UTF8_SUBSTITUTE),
                    'new_values' => json_encode(['qty' => $request->qty], JSON_INVALID_UTF8_SUBSTITUTE),
                ]
            );
        }

        return back()->with('success', __('standard.forecaster.order_update_success'));
    }

    public function branch_cancel_order(Request $request)
    {
        $productionOrder = ProductionOrder::with('jobOrder_details')->find($request->order_id);
        $affected = app(AuditTrail::class)->deleteWhere(ProductionOrder::where('id', $request->order_id));

        if ($affected > 0) {
            $reference = $productionOrder?->jobOrder_details?->sales_number
                ?? (string) $productionOrder->id;
            app(AuditTrail::class)->record(
                'forecast_assignment_cancelled',
                'cancelled forecast assignment for transaction #' . $reference,
                [
                    'subject_type' => ProductionOrder::class,
                    'subject_id' => (string) $productionOrder->id,
                    'reference' => (string) $reference,
                    'old_values' => json_encode([
                        'branch_id' => $productionOrder->branch_id,
                        'delivery_date' => $productionOrder->delivery_date,
                        'deleted_at' => null,
                    ], JSON_INVALID_UTF8_SUBSTITUTE),
                    'new_values' => json_encode([
                        'deleted_at' => now(),
                    ], JSON_INVALID_UTF8_SUBSTITUTE),
                ]
            );
        }

        return back()->with('success', __('standard.forecaster.branch_cancel_order_success'));
    }

    public function display_orders(Request $request){
        $input = $request->all();

        $orders = ProductionOrder::where('branch_id', $request->branch_id)->whereDate('delivery_date', $request->date_needed)
            ->where(function ($q) {
                $q->whereHas('jobOrder_details', function ($q) {
                    $q->where(function ($q) {
                        $q->where('sales_detail_id', 0)
                        ->orWhereNull('sales_detail_id');
                    });
                })
                ->orWhereHas('jobOrder_details.sales_detail.header', function ($q) {
                    $q->where('delivery_status', '!=', 'Delivered/Picked Up');
                });
            })->get();

        return view('admin.forecaster.display-assigned-orders',compact('orders'));
    }

    public function remove($id){
        $production_order = ProductionOrder::with('jobOrder_details')->find($id);
        $jobOrder = JobOrder::find($production_order->joborder_id);
        $previousJobOrderStatus = $jobOrder->status;
        $reference = $jobOrder->sales_number ?: $jobOrder->jo_number;

        if($production_order->jobOrder_details->jo_category == 'Order'){
            app(AuditTrail::class)->updateWhere(
                SalesDetail::where('joborder_id', $production_order->joborder_id),
                ['joborder_id' => 0]
            );
        }

        $jobOrder->update(['status' => 'Cancelled']);
        $production_order->delete();
        $jobOrder->delete();

        app(AuditTrail::class)->record(
            'forecast_order_removed',
            'removed forecast order #' . $reference,
            [
                'subject_type' => ProductionOrder::class,
                'subject_id' => (string) $production_order->id,
                'reference' => (string) $reference,
                'old_values' => json_encode([
                    'production_order_deleted_at' => null,
                    'job_order_status' => $previousJobOrderStatus,
                ], JSON_INVALID_UTF8_SUBSTITUTE),
                'new_values' => json_encode([
                    'production_order_deleted_at' => $production_order->deleted_at,
                    'job_order_status' => $jobOrder->status,
                    'job_order_deleted_at' => $jobOrder->deleted_at,
                ], JSON_INVALID_UTF8_SUBSTITUTE),
            ]
        );

        return back()->with('success', __('standard.forecaster.remove_order_success'));
    }

    public function multiple_cancel(Request $request)
    {
        $orders = explode("|",$request->orders);

        foreach($orders as $order){
            $jobOrder = JobOrder::find($order);
            if (!$jobOrder) {
                continue;
            }

            $previousStatus = $jobOrder->status;
            $affected = app(AuditTrail::class)->updateWhere(
                JobOrder::whereId($order),
                ['status' => 'Cancelled']
            );

            if ($affected > 0) {
                app(AuditTrail::class)->record(
                    'forecast_job_order_cancelled',
                    'cancelled forecast job order #' . $jobOrder->jo_number,
                    [
                        'subject_type' => JobOrder::class,
                        'subject_id' => (string) $jobOrder->id,
                        'reference' => (string) $jobOrder->jo_number,
                        'old_values' => json_encode(['status' => $previousStatus], JSON_INVALID_UTF8_SUBSTITUTE),
                        'new_values' => json_encode(['status' => 'Cancelled'], JSON_INVALID_UTF8_SUBSTITUTE),
                    ]
                );
            }
        }

        return back()->with('success', __('standard.forecaster.multiple_remove_order_success'));
    }
}
